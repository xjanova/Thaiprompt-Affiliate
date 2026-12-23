<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ประโยคเดิมที่อยู่ในบทเรียนของไรเดอร์และพาร์ทเนอร์เหมือนกัน — แยกด้วยชื่อบทเรียน */
    private const OLD_LINE = '- ระบบแสดงขั้นต่ำและค่าธรรมเนียมก่อนยืนยัน';

    /**
     * ข้อความเรื่องภาษีตอนถอนที่เก็บอยู่ในฐานข้อมูลแล้ว (seeder ไม่รันบน prod และไม่ทับบทเรียนที่มีอยู่)
     *
     * - บทเรียนในห้องเรียน: แก้เฉพาะประโยคเดิมที่ยังตรงตัวอักษร — บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ
     * - สิทธิพิเศษของยศ "ไม่มีค่าธรรมเนียมถอน" และส่วนลดค่าถอนตามยศ: ปิด/ตั้งเป็น 0 เพราะระบบคิดค่าธรรมเนียมถอนเท่ากันทุกยศ
     *   (ไม่มีโค้ดใช้ส่วนลดนี้ แต่ API รายละเอียดยศยังส่งตัวเลขออกไป)
     *
     * รันซ้ำได้: แก้แล้วประโยคเดิมไม่อยู่ จึงไม่มีอะไรให้แก้อีก
     */
    public function up(): void
    {
        if (Schema::hasTable('classroom_lessons')) {
            foreach ($this->lessonTexts() as [$title, $old, $new]) {
                DB::table('classroom_lessons')
                    ->where('title', $title)
                    ->where('content', 'like', '%'.$old.'%')
                    ->orderBy('id')
                    ->get(['id', 'content'])
                    ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                        'content' => str_replace($old, $new, $lesson->content),
                        'updated_at' => now(),
                    ]));
            }
        }

        if (Schema::hasTable('rank_bonuses')) {
            DB::table('rank_bonuses')
                ->where('bonus_type', 'privilege')
                ->where('name', 'No Withdrawal Fee')
                ->where('name_th', 'ไม่มีค่าธรรมเนียมถอน')
                ->where('is_active', true)
                ->update(['is_active' => false, 'updated_at' => now()]);
        }

        if (Schema::hasTable('ranks') && Schema::hasColumn('ranks', 'withdrawal_fee_discount')) {
            DB::table('ranks')->where('withdrawal_fee_discount', '>', 0)->update(['withdrawal_fee_discount' => 0]);
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}> [ชื่อบทเรียน, ประโยคเดิม, ประโยคใหม่]
     */
    private function lessonTexts(): array
    {
        return [
            [
                'เงินพัก รอโอน และการถอนเงิน',
                'ระบบจะ **แสดงขั้นต่ำและค่าธรรมเนียมก่อนยืนยันทุกครั้ง**',
                "ระบบจะ **แสดงขั้นต่ำ ค่าธรรมเนียม และภาษีก่อนยืนยันทุกครั้ง**\n\n"
                    ."**ภาษีตอนถอนดูจากที่มาของเงิน**\n\n"
                    ."- ยอดขายจากร้านค้าออนไลน์ **ไม่ถูกหักภาษีตอนถอน** เพราะแต่ละออเดอร์คิดค่า GP และ VAT ตั้งแต่ตอนขายแล้ว ระบบจึงไม่หักซ้ำ รายได้ของร้านให้ร้านยื่นภาษีเอง\n"
                    ."- ยอดขายตลาดสด ค่าแนะนำ และเงินอื่นในกระเป๋า **หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน** ไม่มียอดขั้นต่ำ\n"
                    .'- เงินในกระเป๋ามาจากหลายทาง ระบบแยกยอดให้เอง ดูอัตราและยอดแต่ละส่วนได้ที่หน้าถอนเงิน',
            ],
            [
                'ดูรายได้และถอนเงิน',
                self::OLD_LINE,
                "- ระบบแสดงขั้นต่ำ ค่าธรรมเนียม และภาษีก่อนยืนยัน\n"
                    .'- ภาษีตอนถอนรายได้ไรเดอร์ **คุณจ่ายเพียงส่วนหนึ่ง อีกส่วนแพลตฟอร์มออกให้** เพราะแพลตฟอร์มหักส่วนแบ่งค่าส่งไปแล้ว ไม่มียอดขั้นต่ำ ดูอัตราได้ที่หน้าถอนเงิน',
            ],
            [
                'คอมมิชชั่น การเรียกคืน และการถอนเงิน',
                self::OLD_LINE,
                "- ระบบแสดงขั้นต่ำ ค่าธรรมเนียม และภาษีก่อนยืนยัน\n"
                    .'- ค่าคอมมิชชั่น **หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน** ไม่มียอดขั้นต่ำ ดูอัตราได้ที่หน้าถอนเงิน',
            ],
        ];
    }
};
