<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (เจ้าของสั่ง 2026-12-29) จ่ายคำสั่งซื้อ: เงินเข้ากระเป๋าก่อนแล้วระบบหักจ่ายให้ · โอนแล้วไม่เข้าแนบสลิปในคำสั่งซื้อได้
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasTable('classroom_questions') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        foreach ($this->lessons() as $seedKey => [$old, $new]) {
            $courses = DB::table('classroom_courses')->where('seed_key', $seedKey)->pluck('id');
            foreach (DB::table('classroom_lessons')->whereIn('course_id', $courses)->where('content', 'like', '%'.$old.'%')->get(['id', 'content']) as $lesson) {
                DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                    'content' => str_replace($old, $new, (string) $lesson->content),
                    'updated_at' => now(),
                ]);
            }
        }

        // เปลี่ยนข้อความตัวเลือกโดยไม่ขยับลำดับ (ข้อถูกและผลสอบเก่าอ้างตามตำแหน่ง)
        $choice = 'รอระบบตรวจยอด หรือกดตรวจสอบอีกครั้ง';
        $courses = DB::table('classroom_courses')->where('seed_key', 'buyer-first-order')->pluck('id');
        $rows = DB::table('classroom_questions')->whereIn('course_id', $courses)
            ->where('question', 'โอนพร้อมเพย์ไปแล้ว แต่สถานะยังไม่เปลี่ยน ควรทำอย่างไร')->get(['id', 'choices']);
        foreach ($rows as $row) {
            $choices = json_decode((string) $row->choices, true);
            if (! is_array($choices) || ! in_array($choice, $choices, true)) {
                continue;
            }
            DB::table('classroom_questions')->where('id', $row->id)->update([
                'choices' => json_encode(
                    array_map(fn ($text) => $text === $choice ? 'รอระบบตรวจยอด ถ้ายังไม่เปลี่ยนให้แนบสลิปในคำสั่งซื้อ' : $text, $choices),
                    JSON_UNESCAPED_UNICODE
                ),
                'explanation' => 'อย่าจ่ายซ้ำ รอระบบตรวจยอด ถ้ายังไม่เปลี่ยนให้แนบสลิปในคำสั่งซื้อ',
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับหน้าจ่ายเงินปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @return array<string, array{0: string, 1: string}> [หลักสูตร => [ข้อความเดิม, ข้อความใหม่]]
     */
    private function lessons(): array
    {
        return [
            'buyer-first-order' => [
                'ถ้า **โอนพร้อมเพย์ไปแล้ว อย่ากดจ่ายด้วยกระเป๋าเงินซ้ำ** รอระบบตรวจยอดสักครู่ หรือกด **ตรวจสอบอีกครั้ง**',
                "เงินที่สแกนหรือโอนจ่าย **เข้ากระเป๋าของคุณก่อน แล้วระบบหักจ่ายคำสั่งซื้อให้เอง** เศษที่เกินเหลืออยู่ในกระเป๋า\n\n"
                    .'ถ้า **โอนไปแล้ว อย่ากดจ่ายซ้ำ** รอระบบตรวจยอดสักครู่ ถ้ายังขึ้นว่ารอชำระ เปิดคำสั่งซื้อนั้นบนเว็บแล้วกด **แนบสลิป** ตรวจผ่านแล้วระบบจ่ายให้เอง',
            ],
            'system-pro' => [
                '| รอชำระเงิน | ผู้ซื้อ | จ่ายเงิน หรือยกเลิก |',
                '| รอชำระเงิน | ผู้ซื้อ | จ่ายเงิน หรือยกเลิก โอนแล้วยังไม่เปลี่ยนให้แนบสลิปในคำสั่งซื้อ |',
            ],
        ];
    }
};
