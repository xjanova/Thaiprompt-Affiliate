<?php

use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * แยกรายชื่อผู้จัดการเขตออกจากคีย์แมน GP (เจ้าของตัดสิน 2026-12-19 ข้อ 5)
 *
 * เดิมแผนที่เขตใช้ gp_split.keymen_user_ids เป็นรายชื่อผู้จัดการเขต → ตั้งผู้จัดการเขตเพิ่ม = หารเงินคีย์แมนไปด้วย
 * ตอนนี้ใช้ zone_map.manager_user_ids ของตัวเอง — คัดลอกรายชื่อคีย์แมนตอนนี้มาตั้งไว้ครั้งเดียว
 * (ผู้จัดการเขตที่มีอยู่ไม่หลุดจากแผนที่) · ตั้งไว้แล้ว = ไม่ทับ · ย้อนกลับ = ลบแถวที่ตั้ง (กลับไปใช้รายชื่อคีย์แมน)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        if (DB::table('settings')->where('key', ZoneMapService::KEY_MANAGER_USER_IDS)->exists()) {
            return;
        }

        $raw = DB::table('settings')->where('key', GpSplitService::KEY_KEYMEN_USER_IDS)->value('value');
        $ids = GpSplitService::normalizeUserIds($raw);

        DB::table('settings')->insertOrIgnore([
            'key' => ZoneMapService::KEY_MANAGER_USER_IDS,
            'value' => json_encode($ids),
            'type' => 'json',
            'group' => 'zone_map',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', ZoneMapService::KEY_MANAGER_USER_IDS)->delete();
        }
    }
};
