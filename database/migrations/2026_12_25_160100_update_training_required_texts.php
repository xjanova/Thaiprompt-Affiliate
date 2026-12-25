<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 (2026-12-25) บทเรียน/ข้อสอบที่ยังสอนว่า "การอบรมไม่บังคับ" → กติกาปัจจุบัน
 *
 * seeder ไม่รันบน prod และไม่ทับของเดิม จึงแก้ในฐานข้อมูลตรง ๆ
 * แก้เฉพาะแถวที่ข้อความยังตรงฉบับตั้งต้น — ของที่แอดมินเขียนใหม่ไม่แตะ · รันซ้ำได้
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->updateQuestions();
        $this->updateLessons();
    }

    public function down(): void
    {
        // ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
    }

    private function updateQuestions(): void
    {
        if (! Schema::hasTable('classroom_questions')) {
            return;
        }

        $questions = [
            ['ร้านต้องผ่านการอบรมก่อนจึงจะเปิดร้านได้หรือไม่', ['ร้านใหม่ต้องสอบผ่านคอร์สเบื้องต้นก่อน', 'ไม่บังคับ เปิดร้านได้ทันที', 'บังคับเฉพาะร้านอาหาร', 'บังคับเฉพาะร้านรถเข็น'], 0, 'ร้านใหม่ต้องเรียนและสอบผ่านคอร์สผู้ขายก่อนจึงจะเปิดร้านได้'],
            ['ไรเดอร์ต้องผ่านการอบรมก่อนจึงจะรับงานได้หรือไม่', ['ไรเดอร์ใหม่ต้องสอบผ่านคอร์สเบื้องต้นก่อน', 'ไม่บังคับ รับงานได้ทันที', 'บังคับเฉพาะวันหยุด', 'บังคับเฉพาะงานไกล'], 0, 'ไรเดอร์ใหม่ต้องเรียนและสอบผ่านคอร์สไรเดอร์ก่อนจึงจะรับงานได้'],
            ['การอบรมผู้ขายในห้องเรียนเป็นเงื่อนไขบังคับก่อนเปิดร้าน', ['ถูก', 'ผิด'], 0, 'ร้านใหม่ต้องเรียนและสอบผ่านคอร์สผู้ขายก่อนจึงจะเปิดร้านได้'],
        ];

        foreach ($questions as [$question, $choices, $correct, $explanation]) {
            DB::table('classroom_questions')->where('question', $question)->update([
                'choices' => json_encode($choices, JSON_UNESCAPED_UNICODE),
                'correct_index' => $correct,
                'explanation' => $explanation,
                'updated_at' => now(),
            ]);
        }
    }

    private function updateLessons(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_lessons', 'content')) {
            return;
        }

        $replacements = [
            'การอบรมไม่บังคับ แต่ช่วยให้ลูกค้าเชื่อใจร้านมากขึ้น' => 'ร้านใหม่ต้องสอบผ่านคอร์สนี้ก่อนจึงจะเปิดร้านได้',
            'และคะแนนความประพฤติ +10 การอบรมไม่บังคับ' => 'และคะแนนความประพฤติ +10 ไรเดอร์ใหม่ต้องสอบผ่านคอร์สนี้ก่อนจึงจะรับงานได้',
        ];

        foreach ($replacements as $old => $new) {
            DB::table('classroom_lessons')->where('content', 'like', '%'.$old.'%')->orderBy('id')->get(['id', 'content'])
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                    'content' => str_replace($old, $new, (string) $lesson->content),
                    'updated_at' => now(),
                ]));
        }
    }
};
