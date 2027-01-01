<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = "ราคาหน้าปั๊มใกล้คุณอาจต่างไปเล็กน้อย\n\n## ถอนเงิน";

    private const NEW = "ราคาหน้าปั๊มใกล้คุณอาจต่างไปเล็กน้อย\n\n## ลองคิดค่าส่งล่วงหน้า\n\nอยากรู้ล่วงหน้าว่าระยะเท่านี้ได้เท่าไร เปิดเมนู **ลองคิดค่าส่ง** ในแผงไรเดอร์บนเว็บไซต์ เลื่อนระยะทาง เวลา น้ำหนักของ และชนิดรถได้ หน้านี้ใช้สูตรเดียวกับที่ระบบคิดเงินจริง ชนิดรถไม่ทำให้ค่าส่งเปลี่ยน แต่ทำให้ค่าเชื้อเพลิงต่างกัน\n\n## ถอนเงิน";

    /**
     * 🎓 บทเรียน "ดูรายได้และถอนเงิน" แนะนำเมนูลองคิดค่าส่งในแผงไรเดอร์ (2027-01-01)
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
