<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_LESSON = '- ยอดขายจากร้านค้าออนไลน์ **ไม่ถูกหักภาษีตอนถอน** เพราะแต่ละออเดอร์คิดค่า GP และ VAT ตั้งแต่ตอนขายแล้ว ระบบจึงไม่หักซ้ำ รายได้ของร้านให้ร้านยื่นภาษีเอง';

    private const NEW_LESSON = "- ร้านค้าออนไลน์ที่ **จด VAT** ไม่ถูกหักภาษีตอนถอน เพราะ VAT รวมอยู่ในราคาขายแล้ว ระบบจึงไม่หักซ้ำ รายได้ของร้านให้ร้านยื่นภาษีเอง\n"
        .'- ร้านค้าออนไลน์ที่ **ไม่ได้จด VAT** ระบบไม่คิด VAT กับลูกค้า แต่ **หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน** ไม่มียอดขั้นต่ำ';

    /** บทเรียนชุดเส้นทางเศรษฐี (migration 2026_12_25_110000) ที่ยังบอกว่าทุกร้านบวก VAT บนราคา */
    private const LESSON_LINES = [
        self::OLD_LESSON => self::NEW_LESSON,
        '2. **ราคาที่ลูกค้าเห็น** ราคาร้านบวกค่า GP และภาษีมูลค่าเพิ่ม' => '2. **ราคาที่ลูกค้าเห็น** ราคาร้านบวกค่า GP ร้านที่จด VAT รวมภาษีมูลค่าเพิ่มในราคานี้ด้วย',
        '- ร้านค้าออนไลน์หลังเดือนฟรี: ตามแพ็กเกจ และมีภาษีมูลค่าเพิ่ม [[shop.vat]]' => '- ร้านค้าออนไลน์หลังเดือนฟรี: ตามแพ็กเกจ ร้านที่จด VAT มีภาษีมูลค่าเพิ่ม [[shop.vat]] รวมอยู่ในราคาที่ลูกค้าเห็นแล้ว ร้านที่ไม่ได้จด VAT ไม่มีภาษีส่วนนี้',
        '- ราคาหน้าร้านรวมภาษีมูลค่าเพิ่มแล้ว แพลตฟอร์มนำส่งแทนโดยหักจากยอดโอนรอบถัดไป ร้านตลาดสดไม่มีภาษีส่วนนี้' => '- ร้านที่จด VAT ราคาหน้าร้านรวมภาษีมูลค่าเพิ่มแล้ว แพลตฟอร์มนำส่งแทนโดยหักจากยอดโอนรอบถัดไป ร้านที่ไม่ได้จด VAT และร้านตลาดสดไม่มีภาษีส่วนนี้',
    ];

    private const LESSON_SUMMARIES = [
        'ร้านได้ราคาที่ตั้งเต็ม ค่า GP และภาษีบวกบนราคาร้าน เข้าใจสามตัวเลขนี้แล้วจะตั้งราคาไม่พลาด' => 'ร้านได้ราคาที่ตั้งเต็ม ค่า GP บวกบนราคาร้าน และร้านที่จด VAT รวมภาษีในราคาขาย เข้าใจสามตัวเลขนี้แล้วจะตั้งราคาไม่พลาด',
    ];

    /**
     * 🧾 (2026-12-25) ข้อความที่ยังบอกว่ายอดขายร้านค้าออนไลน์ไม่ถูกหักภาษีทุกร้าน → แยกร้านจด VAT / ไม่จด VAT
     *
     * seeder ไม่รันบน prod จึงแก้ในฐานข้อมูลตรง ๆ เฉพาะข้อความตั้งต้นที่ยังตรงตัวอักษร (แอดมินเขียนใหม่ไปแล้วไม่แตะ) · รันซ้ำได้
     */
    public function up(): void
    {
        if (Schema::hasTable('classroom_lessons')) {
            foreach (self::LESSON_LINES as $old => $new) {
                DB::table('classroom_lessons')
                    ->where('content', 'like', '%'.$old.'%')
                    ->orderBy('id')
                    ->get(['id', 'content'])
                    ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                        'content' => str_replace($old, $new, $lesson->content),
                        'updated_at' => now(),
                    ]));
            }

            if (Schema::hasColumn('classroom_lessons', 'summary')) {
                foreach (self::LESSON_SUMMARIES as $old => $new) {
                    DB::table('classroom_lessons')->where('summary', $old)->update(['summary' => $new, 'updated_at' => now()]);
                }
            }
        }

        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')
                ->where('key', 'tax_rate_shop')
                ->where('label', 'ภาษียอดขายร้านค้าออนไลน์')
                ->update([
                    'label' => 'ภาษียอดขายร้านค้าออนไลน์ (จด VAT)',
                    'description' => 'หักจากยอดขายของร้านที่จด VAT ตอนถอน (%) — 0 = ไม่หัก เพราะ VAT รวมในราคาขายแล้ว · ร้านที่ไม่จด VAT หักตามอัตราหลักเสมอ · ตั้งได้ไม่เกินอัตราหลัก',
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
};
