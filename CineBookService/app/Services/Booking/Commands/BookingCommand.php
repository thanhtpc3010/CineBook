<?php

namespace App\Services\Booking\Commands;

use App\Services\Booking\BookingMoney;
use App\Services\Booking\Queries\BookingQuery;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingCommand
{
    public function __construct(private BookingQuery $query) {}

    public function hold(int $userId, array $input, ?string $code = null): array
    {
        $showtimeId = (int) $input['showtimeId'];
        $seatIds = array_map('intval', $input['seatIds']);
        sort($seatIds);
        $items = array_map(fn (array $item): array => ['type' => $item['type'], 'itemId' => (int) $item['itemId'], 'quantity' => (int) $item['quantity']], $input['fnbItems']);
        usort($items, fn (array $a, array $b): int => [$a['type'], (int) $a['itemId']] <=> [$b['type'], (int) $b['itemId']]);
        $hash = hash('sha256', json_encode([$showtimeId, $seatIds, $items, $code], JSON_THROW_ON_ERROR));

        $bookingCode = $this->locked($showtimeId, function (object $showtime) use ($userId, $input, $seatIds, $items, $hash, $code): string {
            $user = DB::table('users')->where('userid', $userId)->lockForUpdate()->first();
            abort_unless($user && $user->isactive, 403, 'Tài khoản không thể đặt vé.');
            $this->initializeSeats($showtime);
            $this->expireLocked($showtime);

            $previous = DB::table('bookingrequests')->where('userid', $userId)->where('idempotencykey', $input['idempotencyKey'])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->requesthash, $hash), 409, 'Yêu cầu này đã được dùng cho lựa chọn khác.');

                return DB::table('bookings')->where('bookingid', $previous->bookingid)->value('bookingcode');
            }

            $startsAt = CarbonImmutable::parse($showtime->starttime, BookingQuery::TIMEZONE);
            abort_if($startsAt->lessThanOrEqualTo(now()), 409, 'Suất chiếu đã bắt đầu, không thể giữ ghế.');
            $this->query->showtime((int) $showtime->showtimeid);
            $booking = $code ? DB::table('bookings')->where('bookingcode', $code)->where('userid', $userId)
                ->where('showtimeid', $showtime->showtimeid)->lockForUpdate()->first() : null;
            if ($code) {
                abort_unless($booking, 404, 'Không tìm thấy đơn đặt vé.');
                abort_unless($booking->bookingstatus === 'Held' && $booking->paymentstatus === 'Pending'
                    && CarbonImmutable::parse($booking->expiresat)->isAfter(now()), 409, 'Đơn đã hết hạn hoặc không còn được thay đổi.');
            } else {
                abort_if(DB::table('bookings')->where('userid', $userId)->where('bookingstatus', 'Held')
                    ->where('expiresat', '>', now()->toIso8601String())->exists(), 409, 'Bạn đang có ghế được giữ. Hãy tiếp tục hoặc hủy đơn hiện tại.');
            }

            $seats = DB::table('seats as s')->join('seatcategories as c', 'c.categoryid', '=', 's.categoryid')
                ->where('s.screenid', $showtime->screenid)->whereIn('s.seatid', $seatIds)
                ->get(['s.seatid', 's.rowname', 's.seatnumber', 'c.categoryname', 'c.fixedprice'])->keyBy('seatid');
            abort_unless($seats->count() === count($seatIds), 422, 'Ghế không thuộc phòng của suất chiếu.');
            foreach ($seats as $seat) {
                if (mb_strtolower(trim($seat->categoryname), 'UTF-8') !== 'ghế đôi') {
                    continue;
                }
                $number = (int) $seat->seatnumber;
                $partner = $number % 2 ? $number + 1 : $number - 1;
                $paired = $seats->contains(fn ($other) => $other->rowname === $seat->rowname && (int) $other->seatnumber === $partner
                    && mb_strtolower(trim($other->categoryname), 'UTF-8') === 'ghế đôi');
                abort_unless($paired, 422, 'Ghế đôi phải được chọn đủ hai vị trí liền nhau.');
            }
            $slots = DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->whereIn('seatid', $seatIds)->get();
            foreach ($slots as $slot) {
                abort_if($slot->status !== 'Available' && (! $booking || (int) $slot->bookingid !== (int) $booking->bookingid),
                    409, 'Một ghế vừa được người khác giữ hoặc đã bán. Vui lòng chọn lại.');
            }

            $oldPrices = $booking ? DB::table('bookingdetails')->where('bookingid', $booking->bookingid)->pluck('price', 'seatid') : collect();
            $total = 0;
            $details = [];
            foreach ($seatIds as $seatId) {
                $price = $oldPrices->has($seatId) ? BookingMoney::cents((string) $oldPrices[$seatId])
                    : BookingMoney::cents((string) $seats[$seatId]->fixedprice);
                if (! $oldPrices->has($seatId) && mb_strtolower(trim($seats[$seatId]->categoryname), 'UTF-8') === 'ghế đôi') {
                    abort_if($price % 2 !== 0, 422, 'Giá ghế đôi không thể chia đều cho hai vị trí.');
                    $price = intdiv($price, 2);
                }
                $total += $price;
                $details[] = ['seatid' => $seatId, 'price' => BookingMoney::format($price)];
            }
            $oldItems = $booking ? DB::table('bookingfnb')->where('bookingid', $booking->bookingid)->get()
                ->mapWithKeys(fn (object $item): array => [($item->foodid ? 'food:'.$item->foodid : 'combo:'.$item->comboid) => (string) $item->unitprice])->all() : [];
            $fnb = $this->foodItems($items, $oldItems);
            foreach ($fnb as $item) {
                $total += BookingMoney::cents($item['unitprice']) * $item['quantity'];
            }

            $isNewBooking = ! $booking;
            if ($isNewBooking) {
                $expires = now()->addMinutes(10);
                if ($startsAt->isBefore($expires)) {
                    $expires = $startsAt;
                }
                $newCode = 'CB-'.Str::upper(Str::random(24));
                $bookingId = DB::table('bookings')->insertGetId([
                    'bookingcode' => $newCode, 'userid' => $userId, 'showtimeid' => $showtime->showtimeid,
                    'totalamount' => BookingMoney::format($total), 'paymentstatus' => 'Pending', 'bookingstatus' => 'Held',
                    'expiresat' => $expires->toIso8601String(), 'createdat' => now(BookingQuery::TIMEZONE)->toDateTimeString(),
                ], 'bookingid');
                $booking = (object) ['bookingid' => $bookingId, 'bookingcode' => $newCode, 'expiresat' => $expires->toIso8601String()];
            }

            $previousSeatIds = $oldPrices->keys()->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $sameReservation = ! $isNewBooking && $previousSeatIds === $seatIds && $slots->count() === count($seatIds)
                && $slots->every(fn (object $slot): bool => $slot->status === 'Held' && (int) $slot->bookingid === (int) $booking->bookingid
                    && $slot->holdexpiresat === $booking->expiresat);
            if (! $sameReservation) {
                if (! $isNewBooking) {
                    DB::table('showtimeseats')->where('bookingid', $booking->bookingid)->where('status', 'Held')
                        ->whereNotIn('seatid', $seatIds)->update(['status' => 'Available', 'bookingid' => null, 'holdexpiresat' => null]);
                    DB::table('bookingdetails')->where('bookingid', $booking->bookingid)->delete();
                }
                DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->whereIn('seatid', $seatIds)
                    ->update(['status' => 'Held', 'bookingid' => $booking->bookingid, 'holdexpiresat' => $booking->expiresat]);
                DB::table('bookingdetails')->insert(array_map(fn (array $row): array => [...$row, 'bookingid' => $booking->bookingid], $details));
            }
            if (! $isNewBooking) {
                DB::table('bookingfnb')->where('bookingid', $booking->bookingid)->delete();
            }
            if ($fnb !== []) {
                DB::table('bookingfnb')->insert(array_map(fn (array $row): array => [...$row, 'bookingid' => $booking->bookingid], $fnb));
            }
            if (! $isNewBooking) {
                DB::table('bookings')->where('bookingid', $booking->bookingid)->update(['totalamount' => BookingMoney::format($total)]);
            }
            DB::table('bookingrequests')->insert(['userid' => $userId, 'idempotencykey' => $input['idempotencyKey'],
                'requesthash' => $hash, 'bookingid' => $booking->bookingid]);

            return $booking->bookingcode;
        });

        return $this->query->booking($bookingCode, $userId);
    }

    public function confirm(string $code, int $userId): array
    {
        $booking = DB::table('bookings')->where('bookingcode', $code)->where('userid', $userId)->first();
        abort_unless($booking, 404, 'Không tìm thấy đơn đặt vé.');
        $this->locked((int) $booking->showtimeid, function (object $showtime) use ($booking, $userId): void {
            DB::table('users')->where('userid', $userId)->lockForUpdate()->first();
            $this->expireLocked($showtime);
            $current = DB::table('bookings')->where('bookingid', $booking->bookingid)->lockForUpdate()->first();
            if ($current->bookingstatus === 'Confirmed') {
                if ($current->paymentstatus === 'Paid') {
                    return;
                }
                abort_unless($current->paymentstatus === 'Pending', 409, 'Trạng thái thanh toán không hợp lệ.');
                $seatIds = DB::table('bookingdetails')->where('bookingid', $current->bookingid)->pluck('seatid');
                $soldCount = DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->where('bookingid', $current->bookingid)
                    ->where('status', 'Sold')->whereIn('seatid', $seatIds)->count();
                abort_if($seatIds->isEmpty() || $soldCount !== $seatIds->count(), 409, 'Ghế không còn thuộc đơn đặt vé.');
                DB::table('bookings')->where('bookingid', $current->bookingid)->update(['paymentstatus' => 'Paid', 'paidat' => now()->toIso8601String()]);

                return;
            }
            abort_unless($current->bookingstatus === 'Held' && $current->paymentstatus === 'Pending'
                && CarbonImmutable::parse($current->expiresat)->isAfter(now())
                && CarbonImmutable::parse($showtime->starttime, BookingQuery::TIMEZONE)->isAfter(now()), 409, 'Đơn giữ chỗ đã hết hạn hoặc không thể xác nhận.');
            $seatIds = DB::table('bookingdetails')->where('bookingid', $current->bookingid)->pluck('seatid');
            abort_if($seatIds->isEmpty(), 409, 'Đơn không có ghế để xác nhận.');
            $heldCount = DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->where('bookingid', $current->bookingid)
                ->where('status', 'Held')->whereIn('seatid', $seatIds)->count();
            abort_unless($heldCount === $seatIds->count(), 409, 'Ghế không còn được giữ đầy đủ.');
            DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->where('bookingid', $current->bookingid)
                ->where('status', 'Held')->whereIn('seatid', $seatIds)->update(['status' => 'Sold', 'holdexpiresat' => null]);
            DB::table('bookings')->where('bookingid', $current->bookingid)->update(['bookingstatus' => 'Confirmed', 'paymentstatus' => 'Paid', 'paidat' => now()->toIso8601String()]);
        });

        return $this->query->booking($code, $userId);
    }

    public function cancel(string $code, int $userId): array
    {
        $booking = DB::table('bookings')->where('bookingcode', $code)->where('userid', $userId)->first();
        abort_unless($booking, 404);
        $this->locked((int) $booking->showtimeid, function (object $showtime) use ($booking, $userId): void {
            DB::table('users')->where('userid', $userId)->lockForUpdate()->first();
            $this->expireLocked($showtime);
            $current = DB::table('bookings')->where('bookingid', $booking->bookingid)->lockForUpdate()->first();
            abort_if($current->bookingstatus === 'Confirmed' || $current->paymentstatus !== 'Pending', 409, 'Không thể hủy đơn đã thanh toán.');
            if ($current->bookingstatus === 'Held') {
                $this->release((int) $current->bookingid, 'Cancelled');
            }
        });

        return $this->query->booking($code, $userId);
    }

    public function expire(): int
    {
        $ids = DB::table('bookings as b')->join('showtimes as s', 's.showtimeid', '=', 'b.showtimeid')
            ->where('b.bookingstatus', 'Held')->where('b.paymentstatus', 'Pending')
            ->where(function ($query): void {
                $query->where('b.expiresat', '<=', now()->toIso8601String())->orWhere('s.starttime', '<=', now(BookingQuery::TIMEZONE)->toDateTimeString());
            })->distinct()->pluck('b.showtimeid');
        $count = 0;
        foreach ($ids as $id) {
            $count += $this->locked((int) $id, fn (object $showtime): int => $this->expireLocked($showtime));
        }

        return $count;
    }

    private function locked(int $showtimeId, Closure $action): mixed
    {
        return DB::transaction(function () use ($showtimeId, $action): mixed {
            $screenId = DB::table('showtimes')->where('showtimeid', $showtimeId)->value('screenid');
            abort_unless($screenId, 404, 'Không tìm thấy suất chiếu.');
            DB::table('screens')->where('screenid', $screenId)->lockForUpdate()->first();
            $showtime = DB::table('showtimes')->where('showtimeid', $showtimeId)->lockForUpdate()->first();
            abort_unless($showtime && (int) $showtime->screenid === (int) $screenId, 409, 'Suất chiếu vừa thay đổi.');

            return $action($showtime);
        }, 3);
    }

    private function initializeSeats(object $showtime): void
    {
        DB::table('showtimeseats')->insertOrIgnoreUsing(['showtimeid', 'screenid', 'seatid', 'status'],
            DB::table('seats')->where('screenid', $showtime->screenid)->orderBy('seatid')
                ->selectRaw('? AS showtimeid, screenid, seatid, ? AS status', [$showtime->showtimeid, 'Available']));
    }

    private function expireLocked(object $showtime): int
    {
        DB::table('showtimeseats')->where('showtimeid', $showtime->showtimeid)->orderBy('seatid')->lockForUpdate()->get();
        $expired = DB::table('bookings')->where('showtimeid', $showtime->showtimeid)->where('bookingstatus', 'Held')
            ->where('paymentstatus', 'Pending');
        if (CarbonImmutable::parse($showtime->starttime, BookingQuery::TIMEZONE)->isAfter(now())) {
            $expired->where('expiresat', '<=', now()->toIso8601String());
        }
        $ids = $expired->orderBy('bookingid')->lockForUpdate()->pluck('bookingid');
        foreach ($ids as $id) {
            $this->release((int) $id, 'Expired');
        }

        return $ids->count();
    }

    private function release(int $bookingId, string $status): void
    {
        DB::table('showtimeseats')->where('bookingid', $bookingId)->where('status', 'Held')
            ->update(['status' => 'Available', 'bookingid' => null, 'holdexpiresat' => null]);
        DB::table('bookings')->where('bookingid', $bookingId)->update([
            'bookingstatus' => $status, ...($status === 'Cancelled' ? ['cancelledat' => now()->toIso8601String()] : []),
        ]);
    }

    private function foodItems(array $items, array $oldPrices): array
    {
        $result = [];
        $seen = [];
        foreach ($items as $item) {
            $key = $item['type'].':'.$item['itemId'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['fnbItems' => 'Một sản phẩm chỉ được xuất hiện một lần.']);
            }
            $seen[$key] = true;
            $isFood = $item['type'] === 'food';
            $record = DB::table($isFood ? 'fooditems' : 'combos')->where($isFood ? 'foodid' : 'comboid', $item['itemId'])
                ->where('isactive', true)->first();
            abort_unless($record, 422, 'Sản phẩm bỏng nước không còn được bán.');
            if (! $isFood) {
                $parts = DB::table('comboitems as c')->join('fooditems as f', 'f.foodid', '=', 'c.foodid')
                    ->where('c.comboid', $item['itemId'])->get(['f.isactive']);
                abort_if($parts->isEmpty() || $parts->contains(fn (object $part): bool => ! $part->isactive), 422, 'Combo không còn đủ thành phần.');
            }
            $result[] = ['foodid' => $isFood ? (int) $item['itemId'] : null, 'comboid' => $isFood ? null : (int) $item['itemId'],
                'quantity' => (int) $item['quantity'], 'unitprice' => $oldPrices[$key] ?? BookingMoney::format(BookingMoney::cents((string) $record->price))];
        }

        return $result;
    }
}
