<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เพิ่มเพดานโอนระหว่างกระเป๋าต่อคนต่อวัน (ค่าเริ่มต้น 50,000 บาท · 0 = ไม่จำกัด)
     *
     * ใช้ migration (ไม่ใช่แค่ seeder) เพราะ prod ไม่ได้รัน seeder ตอน deploy · ถ้ามีแถวอยู่แล้วไม่แตะค่าเดิม
     */
    public function up(): void
    {
        if (! Schema::hasTable('wallet_settings')) {
            return;
        }

        if (DB::table('wallet_settings')->where('key', 'transfer_daily_limit')->exists()) {
            return;
        }

        DB::table('wallet_settings')->insert([
            'key' => 'transfer_daily_limit',
            'group' => 'limits',
            'value' => '50000',
            'type' => 'number',
            'label' => 'เพดานโอนต่อวัน',
            'description' => 'ยอดโอนให้สมาชิกคนอื่นรวมต่อคนต่อวัน (บาท) — 0 = ไม่จำกัด',
            'is_active' => true,
            'is_public' => true,
            'sort_order' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('wallet_settings');
    }

    /**
     * ลบค่าตั้งที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')->where('key', 'transfer_daily_limit')->delete();
            Cache::forget('wallet_settings');
        }
    }
};
