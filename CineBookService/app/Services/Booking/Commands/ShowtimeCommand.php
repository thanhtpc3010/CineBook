<?php

namespace App\Services\Booking\Commands;

use App\Services\Booking\Queries\BookingQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ShowtimeCommand
{
    public function create(array $data): int
    {
        return DB::transaction(function () use ($data): int {
            $screen = DB::table('screens')->where('screenid', $data['screenId'])->lockForUpdate()->first();
            abort_unless($screen, 422, 'Không tìm thấy phòng chiếu.');
            $movie = DB::table('movies')->where('movieid', $data['movieId'])->first();
            abort_unless($movie && (int) $movie->status !== 0, 422, 'Phim không còn được chiếu.');
            $theater = DB::table('theaters')->where('theaterid', $screen->theaterid)->first();
            abort_unless($theater && $theater->isactive, 422, 'Rạp đã ngừng hoạt động.');
            abort_unless(DB::table('cities')->where('cityid', $theater->cityid)->where('isactive', true)->exists(), 422, 'Địa điểm đã ngừng hoạt động.');
            $start = CarbonImmutable::parse($data['startsAt'])->setTimezone(BookingQuery::TIMEZONE);
            $end = $start->addMinutes((int) $movie->durationminutes);
            abort_unless($start->isAfter(now()), 422, 'Suất chiếu phải bắt đầu trong tương lai.');
            abort_if($movie->releasedate > $start->toDateString(), 422, 'Suất chiếu phải sau ngày khởi chiếu.');
            abort_if(DB::table('showtimes')->where('screenid', $screen->screenid)
                ->where('starttime', '<', $end->addMinutes(15)->toDateTimeString())->where('endtime', '>', $start->subMinutes(15)->toDateTimeString())->exists(),
                409, 'Phòng đã có suất chiếu trùng giờ hoặc chưa đủ 15 phút giữa các suất.');
            abort_unless(DB::table('seats')->where('screenid', $screen->screenid)->exists(), 422, 'Hãy cấu hình ghế trước khi tạo suất.');
            $startingPrice = DB::table('seats')->join('seatcategories', 'seatcategories.categoryid', '=', 'seats.categoryid')->where('seats.screenid', $screen->screenid)->min('seatcategories.fixedprice');
            abort_unless($startingPrice !== null, 422, 'Hãy cấu hình giá hạng ghế trước khi tạo suất.');
            $id = DB::table('showtimes')->insertGetId([
                'movieid' => $movie->movieid, 'screenid' => $screen->screenid, 'starttime' => $start->toDateTimeString(),
                'endtime' => $end->toDateTimeString(), 'ticketprice' => $startingPrice,
            ], 'showtimeid');
            $seats = DB::table('seats')->where('screenid', $screen->screenid)->orderBy('seatid')->pluck('seatid');
            DB::table('showtimeseats')->insert($seats->map(fn (int $seatId): array => [
                'showtimeid' => $id, 'screenid' => $screen->screenid, 'seatid' => $seatId, 'status' => 'Available',
            ])->all());

            return $id;
        }, 3);
    }
}
