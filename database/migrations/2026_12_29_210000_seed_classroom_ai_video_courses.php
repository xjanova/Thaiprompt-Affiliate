<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🎬 (2026-12-29) หมวดใหม่ "สร้างคอนเทนต์วิดีโอด้วย AI" + คอร์ส Meta AI 3 ระดับ (เบสิก โปร แอดวานซ์) ไม่บังคับ ไม่ผูกกับการเปิดร้านหรือรับงาน
 *
 * ⚠️ deploy.sh รัน migrate แต่ไม่รัน db:seed → ต้องมี migration นี้ · ตัว seed สร้างหมวดให้เอง · หลักสูตรที่มี seed_key แล้วถูกข้าม จึงไม่ทับของที่แอดมินแก้
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classroom_categories') || ! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_modules')) {
            return;
        }

        try {
            (new \Database\Seeders\ClassroomCurriculumSeeder)->run();
        } catch (\Throwable $e) {
            Log::warning('Seed คอร์ส Meta AI ใน migration ล้มเหลว (non-blocking) — รัน php artisan db:seed --class=ClassroomCurriculumSeeder เองได้', [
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
