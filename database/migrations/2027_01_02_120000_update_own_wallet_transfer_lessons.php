<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** seed_key → [ข้อความเดิม, ข้อความใหม่] ของเนื้อหาบทเรียน */
    private const TEXTS = [
        'system-pro' => [
            '- ย้ายเงินข้ามกระเป๋าของตัวเองไม่ได้',
            '- ย้ายเงินจากกระเป๋าร้านหรือไรเดอร์เข้ากระเป๋าส่วนตัวได้ มีค่าธรรมเนียมเท่าการถอนเงินสด ย้ายกลับไม่ได้',
        ],
        'market-shop' => [
            'เงินในกระเป๋าของตัวเองย้ายหากันไม่ได้ ถอนเข้าบัญชีและเติมเงินแยกใบ แต่ละใบมีวันโอนของตัวเอง',
            'ถอนเข้าบัญชีและเติมเงินแยกใบ แต่ละใบมีวันโอนของตัวเอง ย้ายเงินจากกระเป๋าร้านเข้ากระเป๋าส่วนตัวได้ทันที มีค่าธรรมเนียมเท่าการถอนเงินสด และย้ายกลับไม่ได้',
        ],
        'path-heart' => [
            '- เงินในกระเป๋าแต่ละใบย้ายหากันไม่ได้ และมีรอบโอนของตัวเอง',
            '- กระเป๋าแต่ละใบมีรอบโอนของตัวเอง ย้ายเงินเข้ากระเป๋าส่วนตัวได้โดยเสียค่าธรรมเนียมอัตราเดียวกับการถอน แต่ย้ายกลับไม่ได้',
        ],
    ];

    private const OLD_QUESTION = 'ย้ายเงินจากกระเป๋าร้านมากระเป๋าส่วนตัวของตัวเองได้ทันที';

    /**
     * 🎓 (เจ้าของสั่ง 2027-01-02) ย้ายเงินเข้ากระเป๋าส่วนตัวได้ มีค่าธรรมเนียม — แก้บทเรียนที่เคยบอกว่าย้ายไม่ได้
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไม่แตะ · รันซ้ำได้
     * ข้อสอบเปลี่ยนเป็นถามทิศย้ายกลับ เพื่อให้ข้อถูกยังเป็นตำแหน่งเดิม (ผลสอบเก่าอ้างตามตำแหน่ง)
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasTable('classroom_questions') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        foreach (self::TEXTS as $seedKey => [$old, $new]) {
            DB::table('classroom_lessons')->whereIn('course_id', $this->courseIds($seedKey))->get(['id', 'content'])
                ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old))
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                    ->update(['content' => str_replace($old, $new, (string) $lesson->content), 'updated_at' => now()]));
        }

        DB::table('classroom_questions')->whereIn('course_id', $this->courseIds('system-pro'))->where('question', self::OLD_QUESTION)->update([
            'question' => 'ย้ายเงินจากกระเป๋าส่วนตัวกลับไปกระเป๋าร้านของตัวเองได้',
            'explanation' => 'ย้ายได้ทางเดียวคือเข้ากระเป๋าส่วนตัว และมีค่าธรรมเนียมเท่าการถอนเงินสด',
            'updated_at' => now(),
        ]);
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับระบบปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /** @return array<int, int> */
    private function courseIds(string $seedKey): array
    {
        return DB::table('classroom_courses')->where('seed_key', $seedKey)->pluck('id')->all();
    }
};
