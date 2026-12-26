<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เพิ่มสวิตช์ topup_auto_approve_slip (ค่าเริ่มต้น = เปิด) ให้หน้า Admin → Wallet Settings
     *
     * เปิด = สลิปโอนธนาคารที่ผ่าน SlipOK ครบทุกด่าน (บัญชีปลายทาง/เลขอ้างอิงไม่ซ้ำ/อายุสลิป/ยอด) เติมเงินให้เอง
     * ปิด  = ไม่ยิง SlipOK เลย ทุกสลิปรอแอดมินอนุมัติในคิว "สลิปเติมเงินรอตรวจ"
     * ใช้ migration (ไม่ใช่แค่ seeder) เพราะ prod ไม่ได้รัน seeder ตอน deploy · ถ้ามีแถวอยู่แล้วไม่แตะค่าเดิม
     */
    public function up(): void
    {
        if (! Schema::hasTable('wallet_settings')) {
            return;
        }

        if (DB::table('wallet_settings')->where('key', 'topup_auto_approve_slip')->exists()) {
            return;
        }

        DB::table('wallet_settings')->insert([
            'key' => 'topup_auto_approve_slip',
            'group' => 'payment_methods',
            'value' => '1',
            'type' => 'boolean',
            'label' => 'อนุมัติเติมเงินอัตโนมัติด้วยสลิป (SlipOK)',
            'description' => 'สลิปโอนธนาคารที่ตรวจผ่าน SlipOK ครบทุกด่าน เติมเงินเข้ากระเป๋าทันที — ปิดแล้วทุกสลิปรอแอดมินอนุมัติ',
            'is_active' => true,
            'is_public' => false,
            'sort_order' => 13,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('wallet_settings');
    }

    /**
     * ลบสวิตช์ที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')->where('key', 'topup_auto_approve_slip')->delete();
            Cache::forget('wallet_settings');
        }
    }
};
