<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เริ่มใช้ระบบตรวจร้านที่ไม่รับออเดอร์ (2026-12-23)
 *
 * - shop_cases.not_accepted_minutes = ปล่อยออเดอร์ที่จ่ายเงินแล้วไว้กี่นาทีจึงเปิดเรื่อง (นับเฉพาะเวลาที่ร้านเปิด)
 * - shop_cases.started_at = เวลาเริ่มระบบ — ออเดอร์ที่เกิดก่อนหน้านี้ไม่ถูกเปิดเรื่องย้อนหลัง
 *   (ไม่มีค่านี้ = ตัวตรวจไม่ทำงาน) · รัน migration ซ้ำไม่ทับค่าเดิม
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $rows = [
            ['key' => 'shop_cases.not_accepted_minutes', 'value' => '60', 'type' => 'integer'],
            ['key' => 'shop_cases.started_at', 'value' => now()->toDateTimeString(), 'type' => 'string'],
        ];

        foreach ($rows as $row) {
            if (DB::table('settings')->where('key', $row['key'])->exists()) {
                continue;
            }

            DB::table('settings')->insert($row + [
                'group' => 'shop_cases',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', ['shop_cases.not_accepted_minutes', 'shop_cases.started_at'])->delete();
        }
    }
};
