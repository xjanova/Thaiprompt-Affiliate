<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (เจ้าของสั่ง 2026-12-30) สินค้าหลายสีหลายขนาดลงเป็นชิ้นเดียว · ของจาก Lazada เช็กว่ามีของก่อนรับเงิน
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        foreach ($this->lessons() as $seedKey => $rows) {
            $courses = DB::table('classroom_courses')->where('seed_key', $seedKey)->pluck('id');
            foreach ($rows as [$old, $new]) {
                foreach (DB::table('classroom_lessons')->whereIn('course_id', $courses)->where('content', 'like', '%'.$old.'%')->get(['id', 'content']) as $lesson) {
                    DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                        'content' => str_replace($old, $new, (string) $lesson->content),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับหน้าเว็บปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @return array<string, array<int, array{0: string, 1: string}>> หลักสูตร => [[ข้อความเดิม, ข้อความใหม่], ...]
     */
    private function lessons(): array
    {
        return [
            'buyer-first-order' => [
                [
                    'เลือกสินค้าจากร้าน แล้วใส่ตะกร้า ถ้าสั่งจากหลายร้านพร้อมกัน',
                    'เลือกสินค้าจากร้าน ถ้ามีหลายสีหรือหลายขนาดให้เลือกแบบที่ต้องการก่อน แล้วใส่ตะกร้า ถ้าสั่งจากหลายร้านพร้อมกัน',
                ],
                [
                    'ถ้ายอดเปลี่ยน แอปจะให้ตรวจยอดล่าสุดแล้วกดยืนยันอีกครั้ง ถ้าเน็ตหลุด',
                    'ถ้ายอดเปลี่ยน แอปจะให้ตรวจยอดล่าสุดแล้วกดยืนยันอีกครั้ง สินค้าที่สั่งมาจาก Lazada ระบบจะเช็กว่ายังมีของก่อนรับเงิน ถ้าขึ้นว่ากำลังเช็ก รอสักครู่แล้วกดยืนยันอีกครั้ง ระหว่างนั้นยังไม่ตัดเงิน ถ้าเน็ตหลุด',
                ],
            ],
            'seller-growth' => [
                [
                    '## ทดสอบ 5 วินาที',
                    "## หลายสี หลายขนาด ลงเป็นสินค้าเดียว\n\nอย่าแยกเสื้อตัวเดียวกันเป็นหลายรายการ ลูกค้าจะหาไม่เจอว่ามีสีอะไรบ้าง และรีวิวจะกระจาย\n\n- **ร้าน e-commerce** เปิด **ตัวเลือกสินค้า** ในหน้าลงสินค้า กด **+ สี** หรือ **+ ขนาด** แล้วใส่ราคาและสต็อกของแต่ละแบบ\n- **ร้านตลาดไทยพร้อม** ใช้กลุ่มตัวเลือกในหน้าลงสินค้า\n\n## ลองดูใน 5 วินาที",
                ],
            ],
        ];
    }
};
