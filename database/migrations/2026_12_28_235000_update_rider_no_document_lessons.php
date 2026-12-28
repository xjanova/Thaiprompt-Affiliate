<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_QUESTION = 'เอกสารใดต้องอัปโหลดตอนสมัครไรเดอร์ (เลือกได้หลายข้อ)';

    private const NEW_QUESTION = 'ไรเดอร์ที่ใช้มอเตอร์ไซค์หรือรถยนต์ ต้องอัปโหลดเอกสารใดตอนสมัคร (เลือกได้หลายข้อ)';

    /**
     * 🎓 (เจ้าของสั่ง 2026-12-28) ห้องเรียนไรเดอร์: จักรยาน/เดินเท้าไม่ต้องอัปโหลดเอกสาร ระบบอนุมัติเอง
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseId = DB::table('classroom_courses')->where('seed_key', 'rider-start')->value('id');
        if ($courseId === null) {
            return; // ติดตั้งใหม่: seeder ใส่ฉบับล่าสุดให้เอง
        }

        foreach ($this->lessons() as [, $title, $old, $new]) {
            DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', $title)->get(['id', 'content'])
                ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old))
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                    ->update(['content' => str_replace($old, $new, (string) $lesson->content), 'updated_at' => now()]));
        }

        DB::table('classroom_questions')->where('course_id', $courseId)->where('question', self::OLD_QUESTION)->update([
            'question' => self::NEW_QUESTION,
            'explanation' => 'ใช้บัตรประชาชน ใบขับขี่ เล่มทะเบียนรถ และรูปหน้าตรง ไม่ต้องใช้สลิปเงินเดือน · จักรยานหรือเดินเท้าไม่ต้องอัปโหลดเอกสาร',
            'updated_at' => now(),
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
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}> [หลักสูตร, ชื่อบท, ข้อความเดิม, ข้อความใหม่]
     */
    private function lessons(): array
    {
        return [
            [
                'rider-start',
                'เว็บใช้สมัคร แอปใช้ทำงาน',
                "แล้วอัปโหลดเอกสารให้ครบ\n4.",
                "แล้วอัปโหลดเอกสารให้ครบ (จักรยานหรือเดินเท้าไม่ต้องอัปโหลด)\n4.",
            ],
            [
                'rider-start',
                'เอกสารที่ต้องเตรียม และการตรวจใบสมัคร',
                "## เอกสารที่ต้องใช้\n\nอัปโหลดในหน้า **เอกสารไรเดอร์** ของแอป\n",
                "## เอกสารที่ต้องใช้\n\n**ใช้จักรยานหรือเดินเท้า:** ไม่ต้องมีใบขับขี่ และ **ไม่ต้องอัปโหลดเอกสาร** ยืนยันตัวตน (eKYC) ผ่านแล้ว ระบบอนุมัติใบสมัครให้อัตโนมัติ\n\n**ใช้มอเตอร์ไซค์หรือรถยนต์:** อัปโหลด 4 อย่างนี้ในหน้า **เอกสารไรเดอร์** ของแอป\n",
            ],
            [
                'rider-start',
                'ตั้งค่าไรเดอร์ให้ได้งานที่ใช่',
                "หรือเชื้อเพลิง **ต้องให้แอดมินอนุมัติทุกครั้ง**\n",
                "หรือเชื้อเพลิง **ต้องให้แอดมินอนุมัติ** ยกเว้นเปลี่ยนเป็น **จักรยานหรือเดินเท้า** ระบบอนุมัติให้เองโดยไม่ต้องใช้เอกสาร (ถ้ามีงานค้าง จะเปลี่ยนให้หลังส่งงานเสร็จ)\n",
            ],
        ];
    }
};
