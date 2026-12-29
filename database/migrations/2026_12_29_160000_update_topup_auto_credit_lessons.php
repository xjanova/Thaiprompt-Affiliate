<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (เจ้าของสั่ง 2026-12-29) เติมเงินด้วยการโอน: ยอดตรงทุกสตางค์ เงินเข้าเอง ไม่ต้องแนบสลิป · สลิปเป็นทางสำรอง
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasTable('classroom_questions') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        foreach (['member-tools', 'system-pro'] as $seedKey) {
            $courseId = DB::table('classroom_courses')->where('seed_key', $seedKey)->value('id');
            if ($courseId === null) {
                continue; // ติดตั้งใหม่: seeder ใส่ฉบับล่าสุดให้เอง
            }

            foreach ($this->lessons()[$seedKey] as $title => $changes) {
                foreach (DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', $title)->get(['id', 'summary', 'content']) as $lesson) {
                    $new = [
                        'summary' => strtr((string) $lesson->summary, $changes),
                        'content' => strtr((string) $lesson->content, $changes),
                    ];
                    if ($new['summary'] !== (string) $lesson->summary || $new['content'] !== (string) $lesson->content) {
                        DB::table('classroom_lessons')->where('id', $lesson->id)->update($new + ['updated_at' => now()]);
                    }
                }
            }

            [$old, $question, $explanation] = $this->questions()[$seedKey];
            DB::table('classroom_questions')->where('course_id', $courseId)->where('question', $old)
                ->update(['question' => $question, 'explanation' => $explanation, 'updated_at' => now()]);
        }

        $this->replaceChoice(
            'system-pro',
            'โอนยอดไม่ตรงกับที่แจ้งไว้ในรายการเติมเงิน ควรทำอย่างไร',
            'แจ้งทีมงานพร้อมยอดที่โอนจริงและสลิป',
            'แนบสลิปใบที่โอนจริงในรายการเดิม'
        );
    }

    /**
     * เปลี่ยนข้อความตัวเลือกโดยไม่ขยับลำดับ (ข้อถูกและผลสอบเก่าอ้างตามตำแหน่ง)
     */
    private function replaceChoice(string $seedKey, string $question, string $old, string $new): void
    {
        $courseId = DB::table('classroom_courses')->where('seed_key', $seedKey)->value('id');
        if ($courseId === null) {
            return;
        }

        foreach (DB::table('classroom_questions')->where('course_id', $courseId)->where('question', $question)->get(['id', 'choices']) as $row) {
            $choices = json_decode((string) $row->choices, true);
            if (! is_array($choices) || ! in_array($old, $choices, true)) {
                continue;
            }
            $choices = array_map(fn ($choice) => $choice === $old ? $new : $choice, $choices);
            DB::table('classroom_questions')->where('id', $row->id)
                ->update(['choices' => json_encode($choices, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับหน้าเติมเงินปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @return array<string, array<string, array<string, string>>> [หลักสูตร => [ชื่อบท => [ข้อความเดิม => ข้อความใหม่]]]
     */
    private function lessons(): array
    {
        return [
            'member-tools' => [
                'เติมเงิน โอน สแกนจ่าย และตั้ง PIN' => [
                    'โอนแล้วแนบสลิปเพื่อเติมเงิน โอนให้สมาชิกได้' => 'โอนยอดตรงเงินเข้าเอง ถ้าไม่เข้าค่อยแนบสลิป โอนให้สมาชิกได้',
                    'ต้องโอนแล้วแนบสลิปในรายการเดิม ระบบตรวจแล้วเงินจึงเข้ากระเป๋า' => 'โอนยอดตรงทุกสตางค์ เงินเข้ากระเป๋าเอง ถ้าเกิน 2 นาทียังไม่เข้า ให้แนบสลิปในรายการเดิม',
                    'สลิปหนึ่งใบใช้ได้ครั้งเดียว และต้องโอนยอดตรงกับที่แจ้ง' => 'เศษสตางค์คือตัวบอกว่าเป็นยอดของคุณ อย่าปัดเศษ และสลิปหนึ่งใบใช้ได้ครั้งเดียว',
                ],
            ],
            'system-pro' => [
                'เติมเงินแล้วยอดไม่เข้า ทำทีละขั้น' => [
                    'โอนแล้วแนบสลิป ตรวจสี่เรื่อง และรู้ว่าเมื่อไรต้องแจ้งทีมงาน' => 'โอนให้ตรงทุกสตางค์ ไม่เข้าค่อยแนบสลิป ตรวจสี่เรื่อง และรู้ว่าเมื่อไรต้องแจ้งทีมงาน',
                    '## เติมเงินด้วยการโอนมีสองขั้น' => '## โอนยอดตรง เงินเข้าเอง',
                    'โอนเงิน **แล้วแนบสลิป** คนที่ยอดไม่เข้ามักทำแค่ขั้นแรก' => 'แต่ละรายการมียอดเป็นเศษสตางค์ของตัวเอง โอนตรงแล้วระบบรู้ว่าเป็นของคุณ **ไม่ต้องแนบสลิป**',
                    '**ให้ตรงจำนวนที่แจ้ง**' => '**ให้ตรงทุกสตางค์** อย่าปัดเศษ',
                    '3. แนบรูปสลิป ไฟล์ JPG หรือ PNG ไม่เกิน 5 MB' => '3. กดโอนแล้ว และเปิดหน้านั้นไว้ เงินเข้าแล้วหน้าจอเปลี่ยนเอง',
                    '4. รอระบบตรวจ ถ้าตรวจอัตโนมัติไม่ผ่าน เรื่องจะไปที่ทีมงาน' => '4. เกิน 2 นาทียังไม่เข้า หรือโอนยอดไม่ตรง ให้แนบรูปสลิป ไฟล์ JPG หรือ PNG ไม่เกิน 5 MB ถ้าตรวจอัตโนมัติไม่ผ่าน เรื่องจะไปที่ทีมงาน',
                    '| แนบสลิปแล้วหรือยัง | กลับไปที่รายการเดิม แล้วแนบ |' => '| โอนตรงทุกสตางค์ไหม | แนบสลิปในรายการเดิม ไม่ต้องโอนใหม่ |',
                    '| ยอดในสลิปตรงกับที่แจ้งไหม | แจ้งทีมงานพร้อมยอดที่โอนจริง |' => '| แนบสลิปแล้วหรือยัง | กลับไปที่รายการเดิม แล้วแนบ |',
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> [หลักสูตร => [คำถามเดิม, คำถามใหม่, คำอธิบายใหม่]] (ตัวเลือกและข้อถูกเหมือนเดิม)
     */
    private function questions(): array
    {
        return [
            'member-tools' => [
                'โอนเงินเข้าบัญชีบริษัทเพื่อเติมเงินแล้ว ต้องทำอะไรต่อ',
                'โอนเงินเติมกระเป๋าแล้ว เกิน 2 นาทียอดยังไม่เข้า ต้องทำอะไรต่อ',
                'โอนยอดตรงเงินเข้าเอง ถ้ายังไม่เข้าให้แนบสลิปในรายการเดิม สลิปหนึ่งใบใช้ได้ครั้งเดียว',
            ],
            'system-pro' => [
                'โอนเงินแล้วยอดไม่เข้า ขั้นใดที่คนมักลืม',
                'โอนเติมเงินแล้ว เกิน 2 นาทียอดยังไม่เข้า ควรทำอะไรก่อน',
                'ยอดตรงเงินเข้าเอง ถ้ายังไม่เข้า ระบบใช้สลิปช่วยตรวจ',
            ],
        ];
    }
};
