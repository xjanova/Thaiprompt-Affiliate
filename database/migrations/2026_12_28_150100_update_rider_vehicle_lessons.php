<?php

use App\Models\ClassroomQuestion;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const QUESTION = 'เปลี่ยนรถคันใหม่ ต้องทำอะไร (เลือกได้หลายข้อ)';

    /** ตัวเลือกของข้อเดิมที่ผิดกับกติกาใหม่ — ไม่มีแล้ว = แอดมินแก้เองหรือรันไปแล้ว ไม่แตะ */
    private const OLD_CHOICE = 'ระหว่างรอตรวจรับงานได้ตามปกติ';

    /**
     * 🎓 (เจ้าของสั่ง 2026-12-28) ห้องเรียนไรเดอร์: เปลี่ยนรถต้องให้แอดมินอนุมัติ ข้อมูลเครื่องยนต์ และต้นทุนเที่ยวจาก GPS
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $curricula = collect(ClassroomCurriculumSeeder::curricula());

        foreach ($this->lessons() as [$seedKey, $title, $old, $new]) {
            $courseId = DB::table('classroom_courses')->where('seed_key', $seedKey)->value('id');
            if ($courseId === null) {
                continue; // ติดตั้งใหม่: seeder ใส่ฉบับล่าสุดให้เอง
            }
            DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', $title)->get(['id', 'content'])
                ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old))
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                    ->update(['content' => str_replace($old, $new, (string) $lesson->content), 'updated_at' => now()]));
        }

        $row = collect($curricula->firstWhere('seed_key', 'rider-start')['modules'] ?? [])
            ->flatMap(fn (array $module) => $module['lessons'])
            ->flatMap(fn (array $lesson) => $lesson['questions'] ?? [])
            ->firstWhere(0, self::QUESTION);
        $courseId = DB::table('classroom_courses')->where('seed_key', 'rider-start')->value('id');
        if ($row === null || $courseId === null) {
            return;
        }

        [$choices, $indexes] = ClassroomCurriculumSeeder::spreadChoices($row[0], $row[1], $row[2]);
        ClassroomQuestion::query()->where('course_id', $courseId)->where('question', self::QUESTION)->get()
            ->filter(fn (ClassroomQuestion $question) => in_array(self::OLD_CHOICE, (array) $question->choices, true))
            ->each(fn (ClassroomQuestion $question) => $question->update([
                'choices' => $choices,
                'correct_index' => $indexes[0],
                'correct_indexes' => $indexes,
                'explanation' => $row[3],
            ]));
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
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}> [หลักสูตร, ชื่อบท, ข้อความเดิม, ข้อความใหม่]
     */
    private function lessons(): array
    {
        return [
            [
                'rider-start',
                'ตั้งค่าไรเดอร์ให้ได้งานที่ใช่',
                "ร้านจะใช้ตรวจตอนส่งของให้คุณ\n- **เบอร์โทร**",
                "ร้านจะใช้ตรวจตอนส่งของให้คุณ\n- **เครื่องยนต์ ขนาด (ซีซี) และเชื้อเพลิง** เลือกให้ตรงกับเล่มทะเบียนรถ แตะรุ่นยอดนิยมแล้วระบบช่วยกรอกให้ ข้อมูลนี้ใช้คำนวณต้นทุนเที่ยววิ่งของคุณ\n- **เบอร์โทร**",
            ],
            [
                'rider-start',
                'ตั้งค่าไรเดอร์ให้ได้งานที่ใช่',
                '**เปลี่ยนรถคันใหม่:** ต้องอัปโหลดใบขับขี่และทะเบียนรถของคันใหม่ แล้วรอทีมงานตรวจเอกสารใหม่ **ระหว่างนั้นรับงานไม่ได้** และเปลี่ยนได้หลังส่งงานปัจจุบันเสร็จเท่านั้น',
                "**เลือกประเภทรถให้ถูกตั้งแต่แรก** เพราะหลังอนุมัติแล้ว การเปลี่ยนประเภทรถ ทะเบียน เครื่องยนต์ ขนาด หรือเชื้อเพลิง **ต้องให้แอดมินอนุมัติทุกครั้ง**\n\n**เปลี่ยนรถคันใหม่:** แก้ข้อมูลแล้วกดบันทึก ระบบส่งเป็น **คำขอเปลี่ยนรถ** ให้แอดมิน ถ้าระบบขอเอกสารของรถคันใหม่ ให้แนบทะเบียนรถ (และใบขับขี่ถ้าเปลี่ยนประเภทรถ) **ระหว่างรอใช้รถคันเดิมรับงานต่อได้** และยกเลิกคำขอได้เอง แอดมินอนุมัติเมื่อเอกสารครบและคุณไม่มีงานค้าง",
            ],
            [
                'rider-delivery',
                'ดูรายได้และถอนเงิน',
                "และในหน้ารายละเอียดงาน\n\n## หน้ารายได้ไรเดอร์",
                "และในหน้ารายละเอียดงาน\n\n## ระยะวิ่งจริงและต้นทุนเที่ยว\n\nหลังส่งงานเสร็จ หน้ารายละเอียดงานจะแสดงระยะที่วิ่งจริงจาก GPS เทียบกับระยะที่คำนวณไว้ เวลารถติด และค่าเชื้อเพลิงโดยประมาณตามเครื่องยนต์ ขนาด และเชื้อเพลิงของรถคุณ\n\n- ตัวเลขนี้ **แสดงให้เห็นเท่านั้น ยังไม่จ่ายจริง** เงินที่เข้ากระเป๋ายังเป็นยอดที่แจ้งก่อนรับงาน\n- ถ้าวิ่งออกนอกเส้นทางที่ระบบคำนวณ จะไม่คิดส่วนเพิ่มใด ๆ\n- เปิด GPS ไว้ตลอดงาน ถ้าสัญญาณขาดช่วง ระบบจะไม่คิดระยะที่วิ่งเพิ่ม\n\n## หน้ารายได้ไรเดอร์",
            ],
        ];
    }
};
