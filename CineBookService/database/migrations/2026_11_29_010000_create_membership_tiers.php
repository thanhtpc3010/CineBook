<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('membership_tiers', function (Blueprint $table): void { $table->id(); $table->string('code', 20)->unique(); $table->string('name', 80); $table->text('benefits')->nullable(); $table->unsignedSmallInteger('sort_order')->default(0); });
        DB::table('membership_tiers')->insert([['code'=>'STANDARD','name'=>'Standard','benefits'=>null,'sort_order'=>1],['code'=>'VIP','name'=>'VIP','benefits'=>null,'sort_order'=>2],['code'=>'VVIP','name'=>'VVIP','benefits'=>null,'sort_order'=>3]]);
        Schema::table('users', function (Blueprint $table): void { $table->foreignId('membership_tier_id')->nullable()->constrained('membership_tiers')->restrictOnDelete(); });
        $standard = DB::table('membership_tiers')->where('code', 'STANDARD')->value('id');
        $customer = DB::table('roles')->where('rolename', 'customer')->value('roleid');
        if ($customer) DB::table('users')->where('roleid', $customer)->whereNull('membership_tier_id')->update(['membership_tier_id'=>$standard]);
    }
    public function down(): void { Schema::table('users', function (Blueprint $table): void { $table->dropConstrainedForeignId('membership_tier_id'); }); Schema::dropIfExists('membership_tiers'); }
};
