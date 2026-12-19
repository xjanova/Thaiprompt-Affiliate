<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) งานไรเดอร์ที่ล้มหลังรับของ → ไรเดอร์ได้ค่าวิ่งครึ่งหนึ่ง
 *
 * ตั้งวันเริ่ม = ตอนนี้ ไม่ย้อนจ่ายงานที่ล้มก่อนเปิดใช้ (ตั้งครั้งเดียว ไม่ทับค่าที่มีอยู่)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->insertOrIgnore([
            'key' => 'rider.failed_half_fee_since',
            'value' => now()->toDateTimeString(),
            'type' => 'string',
            'group' => 'rider',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'rider.failed_half_fee_since')->delete();
        }
    }
};
