<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🧾 (เจ้าของสั่ง 2026-12-29) ภาษีตอนถอนของไรเดอร์ = 3% เท่ารายได้อื่น (เดิมไรเดอร์จ่าย 1.5% แพลตฟอร์มออกให้อีก 1.5%)
     * และบทเรียน/เฉลยที่ยังพูดกติกาเดิม รวมถึงงานช่างที่เปลี่ยนเป็นค่าเรียกต่อบิลตั้งแต่ 2026-12-28
     *
     * - ใช้ migration เพราะ prod ไม่ได้รัน seeder ตอน deploy
     * - คำขอถอนที่สร้างไว้ก่อนหน้านี้ไม่เปลี่ยน (ภาษีของแต่ละคำขอเก็บไว้ในคำขอเอง)
     * - บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')->where('key', 'tax_rate_rider')->update([
                'value' => (string) (DB::table('wallet_settings')->where('key', 'tax_percentage')->value('value') ?? '3'),
                'label' => 'ภาษีรายได้ไรเดอร์',
                'description' => 'หักจากรายได้ไรเดอร์ตอนถอน (%) เท่ากับอัตราหลัก — ถ้าตั้งต่ำกว่าอัตราหลัก แพลตฟอร์มออกส่วนต่างให้ · ตั้งได้ไม่เกินอัตราหลัก',
                'updated_at' => now(),
            ]);
            Cache::forget('wallet_settings');
        }

        if (Schema::hasTable('classroom_lessons') && Schema::hasColumn('classroom_lessons', 'content')) {
            foreach ($this->lessonTexts() as [$old, $new]) {
                DB::table('classroom_lessons')->where('content', 'like', '%'.addcslashes($old, '%_\\').'%')->orderBy('id')->get(['id', 'content'])
                    ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                        'content' => str_replace($old, $new, (string) $lesson->content),
                        'updated_at' => now(),
                    ]));
            }
        }

        if (Schema::hasTable('classroom_questions')) {
            DB::table('classroom_questions')
                ->where('question', 'ภาษีตอนถอนเงินขึ้นกับอะไร')
                ->where('explanation', 'เงินจากร้าน ไรเดอร์ และค่าแนะนำใช้อัตราภาษีต่างกัน')
                ->update([
                    'explanation' => 'อัตราดูจากที่มาของเงิน เช่น ยอดขายของร้านที่จด VAT ใช้คนละอัตรากับค่าแนะนำและงานไรเดอร์',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * คืนเฉพาะอัตราเดิม (ข้อความไม่ย้อน)
     */
    public function down(): void
    {
        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')->where('key', 'tax_rate_rider')->update(['value' => '1.5', 'updated_at' => now()]);
            Cache::forget('wallet_settings');
        }
    }

    /**
     * @return array<int, array{0: string, 1: string}> [ประโยคเดิม, ประโยคใหม่]
     */
    private function lessonTexts(): array
    {
        return [
            [
                '- ภาษีตอนถอนรายได้ไรเดอร์ **คุณจ่ายเพียงส่วนหนึ่ง อีกส่วนแพลตฟอร์มออกให้** เพราะแพลตฟอร์มหักส่วนแบ่งค่าส่งไปแล้ว ไม่มียอดขั้นต่ำ ดูอัตราได้ที่หน้าถอนเงิน',
                '- รายได้ไรเดอร์ **หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน** อัตราเดียวกับรายได้ทั่วไป ไม่มียอดขั้นต่ำ ดูอัตราได้ที่หน้าถอนเงิน',
            ],
            [
                'งานที่ลูกค้าจอง เช่น ซ่อม ทำความสะอาด สอนพิเศษ ผู้ให้บริการได้ **[[service.share]]** ของค่าบริการ',
                'งานที่ลูกค้าเรียก เช่น ซ่อม ทำความสะอาด สอนพิเศษ ลูกค้าจ่าย **ค่าเรียก [[service.fee]]** ให้ระบบ ส่วนค่างานคุณตกลงราคากับลูกค้าและรับเงินเอง **ได้เต็มจำนวน**',
            ],
        ];
    }
};
