<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Migration giá ghế yêu cầu PostgreSQL.');
        }
        DB::statement('LOCK TABLE seatcategories IN ACCESS EXCLUSIVE MODE');
        $rows = DB::table('seatcategories')->select('categoryid', 'categoryname')->get();
        $prices = ['standard' => 85000, 'vip' => 100000, 'ghế đôi' => 180000];
        $seen = [];
        foreach ($rows as $row) {
            $name = mb_strtolower(trim($row->categoryname), 'UTF-8');
            if (! isset($prices[$name]) || isset($seen[$name])) {
                throw new RuntimeException('Có hạng ghế lạ hoặc trùng tên; cần cấu hình giá trước khi migration.');
            }
            $seen[$name] = true;
        }
        if (count($seen) !== count($prices)) {
            throw new RuntimeException('Thiếu hạng Standard, VIP hoặc Ghế đôi; migration không thay đổi dữ liệu.');
        }
        Schema::table('seatcategories', function (Blueprint $table): void {
            $table->decimal('fixedprice', 12, 2)->nullable();
        });
        foreach ($rows as $row) {
            DB::table('seatcategories')->where('categoryid', $row->categoryid)->update(['fixedprice' => $prices[mb_strtolower(trim($row->categoryname), 'UTF-8')]]);
        }
        DB::statement('ALTER TABLE seatcategories ALTER COLUMN fixedprice SET NOT NULL');
        DB::statement('ALTER TABLE seatcategories ADD CONSTRAINT seatcategories_fixedprice_positive CHECK (fixedprice > 0)');
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự rollback giá ghế; cần phương án tương thích booking trước khi thay đổi.');
    }
};
