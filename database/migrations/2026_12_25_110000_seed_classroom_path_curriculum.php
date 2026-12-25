<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🧭 (2026-12-25) ใส่หลักสูตรชุดเส้นทางเศรษฐี + เครื่องมือครบทุกหน้า บน prod
 *
 * ⚠️ deploy.sh รัน migrate แต่ไม่รัน db:seed → ต้องมี migration นี้
 *    ClassroomCurriculumSeeder ข้ามหลักสูตรที่มี seed_key แล้ว จึงเพิ่มเฉพาะ 6 หลักสูตรใหม่ ไม่ทับของที่แอดมินแก้
 *    + กระจายตำแหน่งคำตอบของแบบฝึกหัดชุดเดิม (เดิมคำตอบอยู่ตัวเลือกแรกเกือบทุกข้อ)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_modules')) {
            return;
        }

        try {
            // ชุดเดิมก่อน: ข้อที่ seeder ใส่ใหม่กระจายมาแล้วตั้งแต่ต้น
            \Database\Seeders\ClassroomCurriculumSeeder::spreadExistingExercises();
            (new \Database\Seeders\ClassroomCurriculumSeeder)->run();
        } catch (\Throwable $e) {
            Log::warning('Seed หลักสูตรเส้นทางเศรษฐีใน migration ล้มเหลว (non-blocking) — รัน php artisan db:seed --class=ClassroomCurriculumSeeder เองได้', [
                'error' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 300),
            ]);
        }
    }

    public function down(): void
    {
        // ไม่ลบข้อมูล (กันลบหลักสูตรที่แอดมินแก้แล้วและผลการเรียนของสมาชิก)
    }
};
