<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = "- รายงานแบบละเอียดดูได้บนเว็บไซต์\n\n## ถอนเงิน";

    private const NEW = "- รายงานแบบละเอียดดูได้บนเว็บไซต์\n\n## ราคาน้ำมันที่ใช้คำนวณต้นทุนเที่ยว\n\nระบบอัปเดตราคาน้ำมันทุกวันจากราคาขายปลีกของ **ปตท. และบางจาก** (ราคากรุงเทพฯ) ราคาหน้าปั๊มใกล้คุณอาจต่างไปเล็กน้อย\n\n## ถอนเงิน";

    /**
     * 🎓 (เจ้าของสั่ง 2026-12-28) บทเรียน "ดูรายได้และถอนเงิน" บอกที่มาของราคาน้ำมันที่ดึงอัตโนมัติทุกวัน
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseId = DB::table('classroom_courses')->where('seed_key', 'rider-delivery')->value('id');
        if ($courseId === null) {
            return; // ติดตั้งใหม่: seeder ใส่ฉบับล่าสุดให้เอง
        }

        DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', 'ดูรายได้และถอนเงิน')->get(['id', 'content'])
            ->filter(fn ($lesson) => str_contains((string) $lesson->content, self::OLD))
            ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                ->update(['content' => str_replace(self::OLD, self::NEW, (string) $lesson->content), 'updated_at' => now()]));
    }

    /**
     * ไม่ย้อนข้อความ (เนื้อหาเพิ่มเติม ไม่กระทบโครงสร้าง)
     */
    public function down(): void
    {
        //
    }
};
