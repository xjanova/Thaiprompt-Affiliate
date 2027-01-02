<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** [ข้อความเดิม, ข้อความใหม่] ของบทเรียนหลักสูตร market-shop */
    private const TEXTS = [
        [
            'ระบบใช้ตำแหน่งของมือถือเครื่องนั้น',
            'ระบบใช้ตำแหน่งของมือถือเครื่องนั้น ถ้าเครื่องหาตำแหน่งไม่ได้ กด **ปักหมุดบนแผนที่เอง** แล้วแตะจุดที่ขาย',
        ],
        [
            '3. ใส่เวลาปิดร้าน ระบบจะปิดให้เอง กันลืม',
            '3. ใส่เวลาปิดร้าน ระบบจะปิดให้เอง กันลืม วันถัดไปต้องกดเปิดใหม่ ร้านเคลื่อนที่ที่ไม่ใส่เวลาจะปิดเองหลังเปิด 12 ชั่วโมง',
        ],
    ];

    /**
     * 🎓 (2027-01-02) เปิดร้านด้วยการปักหมุดเองได้ + บอกว่าร้านปิดเองเมื่อไร — แก้บทเรียนที่ลงเว็บแล้ว
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseIds = DB::table('classroom_courses')->where('seed_key', 'market-shop')->pluck('id')->all();

        foreach (DB::table('classroom_lessons')->whereIn('course_id', $courseIds)->get(['id', 'content']) as $lesson) {
            $content = (string) $lesson->content;

            foreach (self::TEXTS as [$old, $new]) {
                // ข้อความใหม่ขึ้นต้นด้วยข้อความเดิม → เช็คก่อน กันเติมซ้ำ
                if (! str_contains($content, $new)) {
                    $content = str_replace($old, $new, $content);
                }
            }

            if ($content !== (string) $lesson->content) {
                DB::table('classroom_lessons')->where('id', $lesson->id)->update(['content' => $content, 'updated_at' => now()]);
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับระบบปัจจุบัน)
     */
    public function down(): void
    {
        //
    }
};
