<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (2026-12-23) บทเรียนและข้อสอบที่ยังสอนกติกาเก่า "ผู้ซื้อ/ร้านตลาดสดต้องยืนยันตัวตนก่อน" → กติกาปัจจุบัน (ยืนยันเฉพาะตอนถอนเงิน)
     *
     * seeder ไม่รันบน prod และไม่ทับของที่มีอยู่ จึงต้องแก้ในฐานข้อมูลตรง ๆ
     * แก้เฉพาะแถวที่ข้อความยังตรงกับฉบับตั้งต้น — ข้อที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        $this->updateLessons();
        $this->updateQuestions();

        if (Schema::hasTable('classroom_courses')) {
            DB::table('classroom_courses')
                ->where('description', 'like', 'เตรียมบัญชีให้พร้อม ยืนยันตัวตนครั้งเดียว ปักหมุดที่อยู่%')
                ->update([
                    'description' => DB::raw("REPLACE(description, 'เตรียมบัญชีให้พร้อม ยืนยันตัวตนครั้งเดียว ปักหมุดที่อยู่', 'เตรียมบัญชีให้พร้อม ปักหมุดที่อยู่')"),
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    private function updateLessons(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_lessons', 'content')) {
            return;
        }

        // ผู้ซื้อ: ทั้งบทสอนกติกาเก่า → เปลี่ยนทั้งบท
        DB::table('classroom_lessons')
            ->where('title', 'ยืนยันตัวตนครั้งเดียว สั่งได้ทุกช่องทาง')
            ->where('content', 'like', '%## ทำไมผู้ซื้อต้องยืนยันตัวตน%')
            ->update([
                'title' => 'สั่งได้ทันที ยืนยันตัวตนเฉพาะตอนถอนเงิน',
                'summary' => 'สมัครแล้วสั่งของได้เลยทั้งแอป เว็บ และ LINE ยืนยันตัวตนแค่ตอนจะถอนเงินออกจากกระเป๋า',
                'content' => $this->buyerLesson(),
                'updated_at' => now(),
            ]);

        // ร้านค้า: เพิ่มว่าร้านตลาดสดขายได้เลย
        $oldSeller = "## ทำไมร้านค้าต้องทำ\n\n- ร้านที่ยังไม่ผ่านการยืนยันตัวตน **ถอนเงินออกจากระบบไม่ได้**";
        $newSeller = "## ร้านแบบไหนต้องทำตอนไหน\n\n"
            ."- **ร้านตลาดสด** สมัครแล้วขายได้เลย ยืนยันตัวตนเฉพาะตอนถอนเงิน\n"
            ."- **ร้านค้าออนไลน์** ยืนยันตัวตนก่อนเริ่มลงสินค้า และใช้ตอนถอนเงินด้วย\n"
            .'- ร้านที่ยังไม่ผ่านการยืนยันตัวตน **ถอนเงินออกจากระบบไม่ได้**';
        $this->replaceInLesson('ทำไมร้านต้องยืนยันตัวตนก่อน', $oldSeller, $newSeller, [
            'title' => 'ร้านต้องยืนยันตัวตนตอนไหน',
            'summary' => 'ร้านตลาดสดยืนยันแค่ตอนถอนเงิน ร้านค้าออนไลน์ยืนยันก่อนเริ่มลงสินค้า ทำครั้งเดียวใช้ได้ตลอด',
        ]);

        // พาร์ทเนอร์: วิธีช่วยสมาชิกใหม่
        $this->replaceInLesson(
            'ช่วยสมาชิกใหม่ให้เริ่มใช้งานได้จริง',
            '1. **ยืนยันตัวตน** ชวนทำ eKYC ในแอปครั้งเดียว จะสั่งของได้ทุกช่องทาง และถอนเงินได้เมื่อจำเป็น',
            '1. **เริ่มใช้งานได้เลย** สมัครแล้วสั่งของได้ทั้งแอป เว็บ และ LINE ไม่ต้องยืนยันตัวตนก่อน ส่วนคนที่จะถอนเงิน ช่วยแนะนำให้ทำ eKYC ครั้งเดียว'
        );
    }

    /**
     * แทนข้อความในบทเรียนชื่อนี้ (เฉพาะบทที่ยังมีข้อความเดิมตรงตัวอักษร)
     *
     * @param  array<string, string>  $extra  คอลัมน์อื่นที่เปลี่ยนพร้อมกัน
     */
    private function replaceInLesson(string $title, string $old, string $new, array $extra = []): void
    {
        DB::table('classroom_lessons')->where('title', $title)->orderBy('id')->get(['id', 'content'])
            ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old))
            ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update($extra + [
                'content' => str_replace($old, $new, (string) $lesson->content),
                'updated_at' => now(),
            ]));
    }

    private function updateQuestions(): void
    {
        if (! Schema::hasTable('classroom_questions')) {
            return;
        }

        $hasMultiple = Schema::hasColumn('classroom_questions', 'correct_indexes');

        foreach ($this->questions() as [$oldQuestion, $question, $choices, $correct, $explanation]) {
            $values = [
                'question' => $question,
                'choices' => json_encode($choices, JSON_UNESCAPED_UNICODE),
                'correct_index' => ((array) $correct)[0],
                'explanation' => $explanation,
                'updated_at' => now(),
            ];
            if ($hasMultiple) {
                $values['correct_indexes'] = is_array($correct) ? json_encode($correct) : null;
            }

            DB::table('classroom_questions')->where('question', $oldQuestion)->update($values);
        }
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: array<int, string>, 3: int|array<int, int>, 4: string}> [คำถามเดิม, คำถามใหม่, ตัวเลือก, ข้อถูก, คำอธิบาย]
     */
    private function questions(): array
    {
        $noKycChoices = ['ไม่ต้อง สมัครแล้วสั่งได้เลย', 'ต้องยืนยันที่ร้านทุกครั้งที่สั่ง', 'ต้องยืนยันกับไรเดอร์ก่อนรับของ', 'ต้องส่งรูปบัตรให้ร้านก่อน'];
        $channels = ['แอปเท่านั้น', 'แอป เว็บ และ LINE', 'เว็บเท่านั้น', 'โทรสั่งเท่านั้น'];
        $allChannels = 'สั่งได้ทั้งแอป เว็บ และ LINE';

        return [
            // ClassroomSeeder: ข้อสอบผู้ขาย
            ['ผู้ซื้อต้องยืนยันตัวตน eKYC ที่ไหน', 'ผู้ซื้อต้องยืนยันตัวตน (eKYC) ก่อนสั่งของไหม', $noKycChoices, 0, 'ผู้ซื้อสั่งของได้เลย ไม่ต้องยืนยันตัวตน ต้องยืนยันเฉพาะตอนถอนเงินออกจากกระเป๋า'],
            ['หลังผู้ซื้อยืนยันตัวตนในแอปแล้ว สั่งของผ่านช่องทางไหนได้บ้าง', 'ผู้ซื้อสั่งของผ่านช่องทางไหนได้บ้าง', $channels, 1, $allChannels],
            // ClassroomSeeder: ข้อสอบผู้ซื้อ
            ['ผู้ซื้อต้องยืนยันตัวตน eKYC ที่ไหน กี่ครั้ง', 'เรื่องใดต้องยืนยันตัวตน (eKYC) ก่อน', ['ถอนเงินออกจากกระเป๋า', 'สั่งของในแอป', 'สั่งของบนเว็บ', 'ดูร้านใกล้บ้าน'], 0, 'สั่งของได้เลย ไม่ต้องยืนยันตัวตน ต้องยืนยันเฉพาะตอนถอนเงินออกจากกระเป๋า'],
            ['หลังยืนยันตัวตนในแอปแล้ว สั่งของผ่านช่องทางไหนได้บ้าง', 'สั่งของผ่านช่องทางไหนได้บ้าง', $channels, 1, $allChannels],
            // ClassroomCurriculum: สั่งของครั้งแรก
            ['ผู้ซื้อต้องยืนยันตัวตนที่ไหน กี่ครั้ง', 'ผู้ซื้อต้องยืนยันตัวตนก่อนสั่งของไหม', $noKycChoices, 0, 'สั่งของได้เลย ต้องยืนยันตัวตนเฉพาะตอนถอนเงินออกจากกระเป๋า'],
            ['หลังยืนยันตัวตนในแอปแล้ว สั่งของผ่านช่องทางใดได้บ้าง (เลือกได้หลายข้อ)', 'สั่งของผ่านช่องทางใดได้บ้าง (เลือกได้หลายข้อ)', ['แอป', 'เว็บ', 'LINE', 'ฝากไรเดอร์สั่งแทน'], [0, 1, 2], $allChannels],
            ['ผู้ซื้อยืนยันตัวตนในแอปแล้ว สั่งของผ่านช่องทางใดได้', 'ผู้ซื้อสั่งของผ่านช่องทางใดได้', ['แอป เว็บ และ LINE', 'แอปเท่านั้น', 'เว็บเท่านั้น', 'โทรสั่งเท่านั้น'], 0, $allChannels],
        ];
    }

    private function buyerLesson(): string
    {
        return <<<'MD'
## สมัครแล้วสั่งได้เลย

สมัครสมาชิกเสร็จก็สั่งของได้ทันที **ไม่ต้องยืนยันตัวตนก่อน** ใช้บัญชีเดียวกันสั่งได้ทั้ง **แอป เว็บ และ LINE**

## แล้วต้องยืนยันตัวตนตอนไหน

ต้องยืนยันตัวตน (eKYC) **เฉพาะตอนถอนเงินออกจากกระเป๋า** เข้าบัญชีธนาคารหรือพร้อมเพย์ เพื่อให้แน่ใจว่าเงินไปถึงเจ้าของบัญชีตัวจริง

- **ในแอป:** แท็บ **ฉัน** แล้วเลือก **ยืนยันตัวตน**
- **บนเว็บ:** เมนู **ยืนยันตัวตน KYC**
- **ทำครั้งเดียว** ใช้ได้ตลอด

## เตรียมตัวเมื่อจะยืนยัน

- บัตรประชาชนตัวจริง
- ที่ที่มีแสงสว่างพอ
- ถ่ายรูปตามที่จอบอกให้ครบ

**ข้อควรรู้:** ร้านและไรเดอร์ไม่มีสิทธิ์ขอรูปบัตรประชาชนของคุณ ถ้ามีคนขอนอกแอปหรือนอกเว็บของเรา อย่าให้
MD;
    }
};
