<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 📚 (2026-12-20) ใส่หลักสูตรตั้งต้นบน prod — คอร์สอบรมพาร์ทเนอร์ + หลักสูตรแยกกลุ่ม ร้านค้า/ไรเดอร์/ผู้ซื้อ/พาร์ทเนอร์
 *
 * ⚠️ deploy.sh รัน migrate แต่ไม่รัน db:seed → ต้องมี migration นี้
 *    ClassroomSeeder: สร้างเฉพาะบทบาทที่ยังไม่มีคอร์ส (เพิ่มพาร์ทเนอร์) ไม่ทับคอร์สเดิม
 *    ClassroomCurriculumSeeder: ข้ามหลักสูตรที่มี seed_key แล้ว · ใส่บทความให้คอร์สอบรมที่ยังไม่มีบทเรียนเท่านั้น
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_modules')) {
            return;
        }

        try {
            (new \Database\Seeders\ClassroomSeeder)->run();
            (new \Database\Seeders\ClassroomCurriculumSeeder)->run();
        } catch (\Throwable $e) {
            Log::warning('Seed หลักสูตรห้องเรียนใน migration ล้มเหลว (non-blocking) — รัน php artisan db:seed --class=ClassroomCurriculumSeeder เองได้', [
                'error' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 300),
            ]);
        }
    }

    public function down(): void
    {
        // ไม่ลบข้อมูล (กันลบหลักสูตรที่แอดมินแก้แล้ว) — ตารางถูกลบโดย migration ก่อนหน้าอยู่แล้ว
    }
};
