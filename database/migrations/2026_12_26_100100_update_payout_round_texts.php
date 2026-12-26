<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** บทเรียน: ข้อความตั้งต้น => ข้อความใหม่ (ประโยคยาวก่อน คำสั้นทีหลัง) */
    private const LESSONS = [
        '**หนึ่งคนทำได้หลายบทบาท ใช้กระเป๋าเงินเดียว**' => '**หนึ่งคนทำได้หลายบทบาทในบัญชีเดียว**',
        'ถอนหลายครั้งเล็ก ๆ เสียค่าธรรมเนียมขั้นต่ำทุกครั้ง รวมเป็นก้อนเดียวต่อรอบคุ้มกว่า' => 'ถอนหลายครั้งในรอบเดียวกัน ระบบนับยอดรวมกัน และคิดค่าธรรมเนียมครั้งเดียวต่อรอบ',
        'ทีมงานโอนรอบ **วันที่ 2 และ 17** ส่งคำขอก่อนรอบสักสองวัน จะมีเวลาแก้ถ้าเอกสารไม่ครบ' => "[[withdraw.rounds]]\n\nส่งคำขอก่อนวันโอนอย่างน้อยหนึ่งวัน ขอในวันโอนจะได้รอบถัดไป เผื่อไว้สักสองวันจะมีเวลาแก้ถ้าเอกสารไม่ครบ",
        '- ทีมงานตรวจและโอนเป็นรอบ **วันที่ 2 และ 17 ของทุกเดือน**' => "- เงินในกระเป๋าแต่ละใบย้ายหากันไม่ได้ และมีรอบโอนของตัวเอง\n\n[[withdraw.rounds]]",
        '- โอนเป็นรอบ วันที่ 2 และ 17 ของเดือน' => '- กระเป๋าร้าน e-commerce โอนเข้าบัญชีทุกวันอาทิตย์ อังคาร พฤหัสบดี และเสาร์ ส่งคำขอก่อนวันโอน',
        'จ่ายจากกระเป๋าเงิน บางแพ็กเกจ' => 'จ่ายจากกระเป๋าร้าน e-commerce บางแพ็กเกจ',
        "## ย้ายเงินระหว่างกระเป๋าของตัวเอง\n\nย้ายได้ในหน้ากระเป๋าเงิน มีรายการเข้าและออกให้ตรวจทั้งสองฝั่ง เงินยังคงนับเป็นรายได้จากที่เดิม ภาษีตอนถอนจึงไม่เปลี่ยน" => "## แต่ละกระเป๋าใช้แยกกัน\n\nเงินในกระเป๋าของตัวเองย้ายหากันไม่ได้ ถอนเข้าบัญชีและเติมเงินแยกใบ แต่ละใบมีวันโอนของตัวเอง\n\n[[withdraw.rounds]]",
    ];

    private const SUMMARIES = [
        'เงินทุกบทบาทเข้ากระเป๋าเดียว ถอนได้ตามรอบ มีค่าธรรมเนียม และภาษีคิดตามที่มาของเงิน' => 'เงินแยกเป็นกระเป๋าส่วนตัว ร้านค้า และไรเดอร์ แต่ละใบมีรอบโอนของตัวเอง ภาษีคิดตามที่มาของเงิน',
    ];

    private const ROUND_QUESTION = [
        'question' => 'เงินที่ขอถอนจากกระเป๋าส่วนตัวโอนวันไหน',
        'explanation' => 'กระเป๋าส่วนตัวโอนเดือนละ 2 รอบ กระเป๋าร้านค้าและไรเดอร์มีรอบของตัวเอง',
    ];

    /** คำถามเดิม => คำถามใหม่ + ตัวเลือกที่เปลี่ยน (ตัวแรก = คำตอบเดิมที่ถูก) */
    private const QUESTIONS = [
        'เงินที่ขอถอนโอนวันไหน' => self::ROUND_QUESTION + ['choices' => ['วันที่ 2 และ 17' => 'วันที่ 15 และ 30', 'วันที่ 30' => 'วันที่ 1']],
        'ระบบโอนเงินที่ขอถอนวันไหน' => self::ROUND_QUESTION + ['choices' => ['วันที่ 2 และ 17 ของทุกเดือน' => 'วันที่ 15 และ 30 ของทุกเดือน', 'ทุกวันศุกร์' => 'ทุกวันจันทร์']],
        'ทำไมจึงควรถอนเป็นก้อนเดียวต่อรอบ' => [
            'question' => 'ถอนหลายครั้งในรอบเดียวกันมีผลอย่างไร',
            'explanation' => 'ระบบรวมยอดทั้งรอบแล้วคิดค่าธรรมเนียมครั้งเดียว',
            'choices' => ['ค่าธรรมเนียมมีขั้นต่ำต่อครั้ง' => 'ค่าธรรมเนียมนับรวมเป็นครั้งเดียว'],
        ],
    ];

    /** ข้อความบอท/อีเมล/แม่แบบชวนคน (ตาราง => คอลัมน์) */
    private const TEXT_COLUMNS = [
        'email_templates' => ['body_html', 'body_text'],
        'line_bot_keywords' => ['response_content', 'response', 'response_text'],
        'line_bot_knowledge_bases' => ['content'],
        'line_bot_knowledge_base' => ['content'],
        'recruit_templates' => ['pitch_message'],
    ];

    /**
     * 📅 (2026-12-25) รอบโอน "วันที่ 2 และ 17" → รอบใหม่ของแต่ละกระเป๋า
     *
     * seeder ไม่รันบน prod จึงแก้ในฐานข้อมูลตรง ๆ เฉพาะข้อความตั้งต้นที่ยังตรงตัวอักษร (แอดมินเขียนใหม่ไปแล้วไม่แตะ) · รันซ้ำได้
     */
    public function up(): void
    {
        $this->replaceIn('classroom_lessons', 'content', self::LESSONS);
        $this->replaceIn('classroom_lessons', 'summary', self::SUMMARIES);
        $this->updateQuestions();

        foreach (self::TEXT_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->replaceIn($table, $column, [
                    'ตามรอบโอน วันที่ 2 และ 17 ของทุกเดือน' => 'ตามรอบโอนของกระเป๋าที่ถอน',
                    'วันที่ 2 และ 17 ของทุกเดือน' => 'วันที่ 15 และ 30 ของทุกเดือน',
                ]);
            }
        }
    }

    /**
     * @param  array<string, string>  $pairs
     */
    private function replaceIn(string $table, string $column, array $pairs): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        foreach ($pairs as $old => $new) {
            DB::table($table)->where($column, 'like', '%'.$old.'%')->orderBy('id')->get(['id', $column])
                ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update([
                    $column => str_replace($old, $new, $row->{$column}),
                    'updated_at' => now(),
                ]));
        }
    }

    /** แก้ข้อความในตัวเลือกเดิม (ลำดับไม่เปลี่ยน — ตำแหน่งคำตอบที่ถูกยังใช้ได้) */
    private function updateQuestions(): void
    {
        if (! Schema::hasTable('classroom_questions')) {
            return;
        }

        foreach (self::QUESTIONS as $question => $new) {
            $choices = $new['choices'];
            foreach (DB::table('classroom_questions')->where('question', $question)->get(['id', 'choices']) as $row) {
                $current = json_decode((string) $row->choices, true);
                if (! is_array($current) || ! in_array(array_key_first($choices), $current, true)) {
                    continue;
                }

                DB::table('classroom_questions')->where('id', $row->id)->update([
                    'question' => $new['question'],
                    'choices' => json_encode(array_map(fn ($choice) => $choices[$choice] ?? $choice, $current), JSON_UNESCAPED_UNICODE),
                    'explanation' => $new['explanation'],
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }
};
