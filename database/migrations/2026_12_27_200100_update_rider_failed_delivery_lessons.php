<?php

use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COURSE = 'rider-delivery';

    /**
     * 🎓 (เจ้าของสั่ง 2026-12-27) ห้องเรียนไรเดอร์: ส่งไม่สำเร็จต้องมีหลักฐาน ค่าวิ่งครึ่งหนึ่งจ่ายหลังตรวจ และอัตราส่งสำเร็จที่ร้าน/ลูกค้าเห็น
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องเพิ่มในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_modules') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseId = DB::table('classroom_courses')->where('seed_key', self::COURSE)->value('id');
        if ($courseId === null) {
            return; // ติดตั้งใหม่: seeder ใส่ฉบับล่าสุดให้เอง
        }

        foreach ($this->lessons() as $title => [$old, $new]) {
            DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', $title)->get(['id', 'content'])
                ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old))
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                    ->update(['content' => str_replace($old, $new, (string) $lesson->content), 'updated_at' => now()]));
        }

        ClassroomCurriculumSeeder::addMissingLessons(self::COURSE, ['ส่งไม่สำเร็จ: หลักฐานที่ต้องมี และค่าวิ่งครึ่งหนึ่ง']);
        ClassroomCurriculumSeeder::addMissingQuestions(self::COURSE, [
            'ติดต่อลูกค้าไม่ได้ ก่อนกดส่งไม่สำเร็จต้องมีอะไรในแอป (เลือกได้หลายข้อ)',
            'กดส่งไม่สำเร็จแล้ว ค่าวิ่งครึ่งหนึ่งเข้ากระเป๋าทันที',
            'งานเก็บเงินปลายทางที่ส่งไม่สำเร็จหลังรับของแล้ว ใครตัดสินค่าวิ่งครึ่งหนึ่ง',
            'งานที่ส่งไม่สำเร็จแบบใดทำให้อัตราส่งสำเร็จของไรเดอร์ลดลง',
        ]);
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * ข้อความใหม่ต้องไม่มีข้อความเดิมอยู่ข้างใน ไม่งั้นรันซ้ำแล้วแทรกซ้ำ
     *
     * @return array<string, array{0: string, 1: string}> ชื่อบท => [ข้อความเดิม, ข้อความใหม่]
     */
    private function lessons(): array
    {
        return [
            'ลูกค้าไม่ออกมารับ และส่งไม่สำเร็จ' => [
                "เช่น การคืนสินค้า\n\n## สิ่งที่ห้ามทำ",
                "เช่น การคืนสินค้า\n\nก่อนกด ให้เก็บหลักฐานให้ครบก่อน เพราะค่าวิ่งครึ่งหนึ่งต้องผ่านการตรวจหลักฐาน อ่านวิธีในบทถัดไป\n\n## สิ่งที่ห้ามทำ",
            ],
            'หัวใจจากลูกค้า ลูกค้าประจำ และความน่าไว้ใจ' => [
                "ขอปลดคะแนนได้\n\n## ความเป็นส่วนตัวของลูกค้า",
                "ขอปลดคะแนนได้\n\n## อัตราส่งสำเร็จที่ร้านและลูกค้าเห็น\n\nร้านและลูกค้าเห็นกราฟ **อัตราส่งสำเร็จ** ของคุณย้อนหลัง 6 เดือน\n\n- งานที่ส่งไม่สำเร็จจะลดอัตรานี้ **เฉพาะงานที่ทีมงานพิจารณาแล้วไม่อนุมัติ**\n- งานที่รอพิจารณาแสดงแยกไว้ ยังไม่นับว่าไม่สำเร็จ\n- ถ้ายังไม่ถึง 5 งาน จะไม่แสดงเปอร์เซ็นต์\n\n## ความเป็นส่วนตัวของลูกค้า",
            ],
        ];
    }
};
