<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('LOCK TABLE screens, seats, bookings, showtimes IN SHARE ROW EXCLUSIVE MODE');
        $categories = [];
        foreach (DB::table('seatcategories')->get(['categoryid', 'categoryname']) as $row) {
            $key = mb_strtolower(trim($row->categoryname), 'UTF-8');
            if (isset($categories[$key])) {
                throw new RuntimeException('Trùng tên loại ghế; chưa cập nhật sơ đồ.');
            }
            $categories[$key] = $row->categoryid;
        }
        foreach (['standard', 'vip', 'ghế đôi'] as $name) {
            if (! isset($categories[$name])) {
                throw new RuntimeException('Thiếu loại ghế '.$name.'; chưa cập nhật sơ đồ.');
            }
        }
        if (DB::table('seats')->select('screenid', 'rowname', 'seatnumber')->groupBy('screenid', 'rowname', 'seatnumber')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Có vị trí ghế trùng nhau; chưa cập nhật sơ đồ.');
        }
        if (DB::table('bookings')->where('bookingstatus', 'Held')->where('paymentstatus', 'Pending')->where('expiresat', '>', now()->toIso8601String())->exists()) {
            throw new RuntimeException('Đang có đơn giữ ghế chưa hết hạn; hãy chạy lại sau khi đơn hết hạn.');
        }
        foreach (range('A', 'H') as $row) {
            $category = $row <= 'C' ? $categories['standard'] : ($row === 'H' ? $categories['ghế đôi'] : $categories['vip']);
            DB::table('seats')->where('rowname', $row)->update(['categoryid' => $category]);
            DB::statement('INSERT INTO seats (screenid, categoryid, rowname, seatnumber)
                SELECT s.screenid, ?, ?, n.number FROM screens s CROSS JOIN generate_series(1, 8) AS n(number)
                WHERE NOT EXISTS (SELECT 1 FROM seats existing WHERE existing.screenid = s.screenid AND existing.rowname = ? AND existing.seatnumber = n.number)', [$category, $row, $row]);
        }
        DB::statement('UPDATE screens SET totalseats = (SELECT count(*) FROM seats WHERE seats.screenid = screens.screenid)');
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự động xóa hoặc đổi loại ghế vì dữ liệu có thể đã được sử dụng.');
    }
};
