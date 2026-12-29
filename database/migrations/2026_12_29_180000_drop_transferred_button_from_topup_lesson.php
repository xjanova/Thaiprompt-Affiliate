<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (เจ้าของสั่ง 2026-12-29) หน้าบิลเติมเงินเฝ้ายอดเองตั้งแต่เปิด ไม่มีปุ่ม "โอนแล้ว" ให้กดอีก
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $old = '3. กดโอนแล้ว และเปิดหน้านั้นไว้ เงินเข้าแล้วหน้าจอเปลี่ยนเอง';
        $courses = DB::table('classroom_courses')->where('seed_key', 'system-pro')->pluck('id');

        foreach (DB::table('classroom_lessons')->whereIn('course_id', $courses)->where('content', 'like', '%'.$old.'%')->get(['id', 'content']) as $lesson) {
            DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                'content' => str_replace($old, '3. โอนเสร็จแล้วกลับมาที่หน้านั้น ไม่ต้องกดอะไร เงินเข้าแล้วหน้าจอเปลี่ยนเอง', (string) $lesson->content),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * ไม่ย้อนข้อความ (ปุ่มเดิมไม่มีแล้ว)
     */
    public function down(): void
    {
        //
    }
};
