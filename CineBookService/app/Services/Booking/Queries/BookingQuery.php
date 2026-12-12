<?php

namespace App\Services\Booking\Queries;

use App\Services\Booking\BookingMoney;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BookingQuery
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function catalog(): array
    {
        return [
            'movies' => DB::table('movies')->where('status', '<>', 0)->orderBy('title')
                ->get(['movieid as id', 'title', 'durationminutes as duration', 'posterurl as posterUrl']),
            'theaters' => DB::table('theaters as t')->join('cities as c', 'c.cityid', '=', 't.cityid')
                ->where('t.isactive', true)->where('c.isactive', true)->orderBy('t.theatername')
                ->get(['t.theaterid as id', 't.theatername as name', 't.address', 'c.cityname as city']),
            'showtimes' => $this->showtimes(),
            'serverTime' => now()->toIso8601String(),
        ];
    }

    public function showtimes(): array
    {
        return $this->schedule()->where('s.starttime', '>', now(self::TIMEZONE)->toDateTimeString())
            ->orderBy('s.starttime')->get()->map(fn (object $row): array => $this->showtimeData($row))->all();
    }

    public function showtime(int $id): array
    {
        $row = $this->schedule()->where('s.showtimeid', $id)->first();
        abort_unless($row, 404, 'Không tìm thấy suất chiếu đang bán.');

        return $this->showtimeData($row);
    }

    public function seats(int $showtimeId, ?int $userId): array
    {
        $showtime = $this->showtime($showtimeId);
        $now = now();
        $seats = DB::table('seats as s')->join('seatcategories as c', 'c.categoryid', '=', 's.categoryid')
            ->leftJoin('showtimeseats as ss', function ($join) use ($showtimeId): void {
                $join->on('ss.seatid', '=', 's.seatid')->where('ss.showtimeid', '=', $showtimeId);
            })->leftJoin('bookings as b', 'b.bookingid', '=', 'ss.bookingid')
            ->where('s.screenid', $showtime['screenId'])->orderBy('s.rowname')->orderBy('s.seatnumber')
            ->get(['s.seatid', 's.rowname', 's.seatnumber', 'c.categoryname', 'c.basepricemultiplier',
                'ss.status', 'ss.holdexpiresat', 'b.userid', 'b.paymentstatus', 'b.bookingstatus'])
            ->map(function (object $seat) use ($showtime, $userId, $now): array {
                $status = $seat->status ?? 'Available';
                if ($status === 'Held' && $seat->paymentstatus === 'Pending' && $seat->bookingstatus === 'Held'
                    && CarbonImmutable::parse($seat->holdexpiresat)->lessThanOrEqualTo($now)) {
                    $status = 'Available';
                }

                return [
                    'id' => (int) $seat->seatid, 'row' => $seat->rowname,
                    'number' => (int) $seat->seatnumber, 'label' => $seat->rowname.$seat->seatnumber,
                    'category' => $seat->categoryname,
                    'price' => BookingMoney::format(BookingMoney::seat($showtime['ticketPrice'], (string) $seat->basepricemultiplier)),
                    'status' => $status, 'isMine' => $status === 'Held' && $userId !== null && (int) $seat->userid === $userId,
                ];
            })->all();

        return ['showtime' => $showtime, 'seats' => $seats, 'serverTime' => $now->toIso8601String()];
    }

    public function active(int $userId): ?array
    {
        $booking = DB::table('bookings')->join('showtimes', 'showtimes.showtimeid', '=', 'bookings.showtimeid')
            ->where('userid', $userId)->where('bookingstatus', 'Held')->where('expiresat', '>', now()->toIso8601String())
            ->where('showtimes.starttime', '>', now(self::TIMEZONE)->toDateTimeString())
            ->orderByDesc('bookingid')->first(['bookingcode']);

        return $booking ? $this->booking($booking->bookingcode, $userId) : null;
    }

    public function booking(string $code, int $userId): array
    {
        $booking = DB::table('bookings')->where('bookingcode', $code)->where('userid', $userId)->first();
        abort_unless($booking, 404, 'Không tìm thấy đơn đặt vé.');
        $now = now();
        $status = $booking->bookingstatus;
        if ($status === 'Held' && $booking->paymentstatus === 'Pending' && CarbonImmutable::parse($booking->expiresat)->lessThanOrEqualTo($now)) {
            $status = 'Expired';
        }

        return [
            'bookingCode' => $code, 'showtimeId' => (int) $booking->showtimeid,
            'bookingStatus' => $status, 'paymentStatus' => $booking->paymentstatus,
            'expiresAt' => $booking->expiresat ? CarbonImmutable::parse($booking->expiresat)->toIso8601String() : null,
            'serverTime' => $now->toIso8601String(), 'totalAmount' => (string) $booking->totalamount, 'currency' => 'VND',
            'seats' => DB::table('bookingdetails as d')->join('seats as s', 's.seatid', '=', 'd.seatid')
                ->where('d.bookingid', $booking->bookingid)->orderBy('s.rowname')->orderBy('s.seatnumber')
                ->get(['s.seatid as id', 'd.price', 's.rowname', 's.seatnumber'])
                ->map(fn (object $seat): array => ['id' => (int) $seat->id, 'label' => $seat->rowname.$seat->seatnumber, 'price' => (string) $seat->price])->all(),
            'fnbItems' => DB::table('bookingfnb')->where('bookingid', $booking->bookingid)->orderBy('detailid')->get()
                ->map(fn (object $item): array => ['type' => $item->foodid ? 'food' : 'combo',
                    'itemId' => (int) ($item->foodid ?? $item->comboid), 'quantity' => (int) $item->quantity, 'unitPrice' => (string) $item->unitprice])->all(),
        ];
    }

    private function schedule(): Builder
    {
        return DB::table('showtimes as s')->join('movies as m', 'm.movieid', '=', 's.movieid')
            ->join('screens as sc', 'sc.screenid', '=', 's.screenid')
            ->join('theaters as t', 't.theaterid', '=', 'sc.theaterid')->join('cities as c', 'c.cityid', '=', 't.cityid')
            ->where('t.isactive', true)->where('c.isactive', true)->where('m.status', '<>', 0)
            ->select(['s.*', 'm.title', 'sc.screenname', 'sc.experience', 't.theaterid', 't.theatername', 'c.cityname']);
    }

    private function showtimeData(object $row): array
    {
        return ['id' => (int) $row->showtimeid, 'movieId' => (int) $row->movieid,
            'screenId' => (int) $row->screenid, 'theaterId' => (int) $row->theaterid,
            'movieTitle' => $row->title, 'screenName' => $row->screenname, 'experience' => $row->experience,
            'theaterName' => $row->theatername, 'city' => $row->cityname,
            'startsAt' => CarbonImmutable::parse($row->starttime, self::TIMEZONE)->toIso8601String(),
            'endsAt' => CarbonImmutable::parse($row->endtime, self::TIMEZONE)->toIso8601String(),
            'ticketPrice' => (string) $row->ticketprice];
    }
}
