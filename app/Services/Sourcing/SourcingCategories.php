<?php

namespace App\Services\Sourcing;

use App\Models\ProductCategory;

/**
 * เดาหมวดบนเว็บเราจากชื่อสินค้าและชื่อหมวดของต้นทาง (ใช้กับของที่ Eve หรือแอดมินหามา — คำค้นประจำหมวดรู้หมวดอยู่แล้ว)
 */
class SourcingCategories
{
    /** คำเฉพาะเจาะจงมาก่อนคำกว้าง */
    private const WORDS = [
        'mother-and-baby' => ['แม่และเด็ก', 'ทารก', 'ผ้าอ้อม', 'ขวดนม', 'เด็กอ่อน', 'แรกเกิด'],
        'pets' => ['สัตว์เลี้ยง', 'แมว', 'สุนัข', 'หมา'],
        'automotive' => ['ยานยนต์', 'รถยนต์', 'มอเตอร์ไซค์', 'รถจักรยานยนต์', 'หมวกกันน็อค'],
        'cameras-and-photography' => ['กล้อง', 'โดรน', 'เลนส์'],
        'watches-and-eyewear' => ['นาฬิกา', 'แว่น'],
        'home-appliances' => ['เครื่องใช้ไฟฟ้า', 'พัดลม', 'หม้อ', 'เตารีด', 'เครื่องดูดฝุ่น', 'กาต้มน้ำ', 'เครื่องปั่น', 'ไมโครเวฟ', 'ตู้เย็น'],
        'it-computer' => ['คอมพิวเตอร์', 'โน๊ตบุ๊ค', 'โน้ตบุ๊ก', 'แล็ปท็อป', 'คีย์บอร์ด', 'เมาส์', 'เราเตอร์', 'usb', 'ปริ้นเตอร์'],
        'electronics' => ['อิเล็กทรอนิกส์', 'มือถือ', 'หูฟัง', 'ลำโพง', 'สายชาร์จ', 'พาวเวอร์แบงค์', 'แท็บเล็ต', 'ทีวี', 'ปลั๊ก', 'ไฟฉาย'],
        'beauty-and-personal-care' => ['ความงาม', 'เครื่องสำอาง', 'แต่งหน้า', 'ผม', 'ผิว', 'น้ำหอม', 'แปรงสีฟัน', 'สบู่', 'แชมพู'],
        'health-and-supplements' => ['สุขภาพ', 'อาหารเสริม', 'วิตามิน', 'นวด', 'หน้ากากอนามัย', 'การแพทย์'],
        'toys-and-hobbies' => ['ของเล่น', 'เกม', 'โมเดล', 'ตุ๊กตา', 'ตัวต่อ'],
        'sports-and-outdoors' => ['กีฬา', 'ฟิตเนส', 'ออกกำลังกาย', 'แคมป์', 'เต็นท์', 'จักรยาน', 'โยคะ'],
        'books-and-stationery' => ['เครื่องเขียน', 'หนังสือ', 'ปากกา', 'สมุด', 'ดินสอ'],
        'food-and-beverages' => ['อาหาร', 'เครื่องดื่ม', 'ขนม', 'กาแฟ', 'ชา'],
        'fashion-and-apparel' => ['แฟชั่น', 'เสื้อ', 'กางเกง', 'รองเท้า', 'กระเป๋า', 'หมวก', 'เครื่องประดับ', 'ชุด', 'ถุงเท้า', 'เข็มขัด'],
        'home-and-garden' => ['บ้าน', 'เฟอร์นิเจอร์', 'ห้องนอน', 'ห้องครัว', 'สวน', 'หมอน', 'ผ้าม่าน', 'ชั้นวาง', 'เครื่องมือ', 'โคมไฟ'],
    ];

    /**
     * @param  array<int, string>  $texts  ชื่อสินค้าก่อน แล้วตามด้วยชื่อหมวดของต้นทาง
     */
    public function guess(array $texts): ?int
    {
        $ids = ProductCategory::whereIn('slug', array_keys(self::WORDS))->pluck('id', 'slug');
        // ชื่อหมวดของต้นทางแม่นกว่าชื่อสินค้าที่มักยัดคำค้นไว้หลายอย่าง
        foreach ([implode(' ', array_slice($texts, 1)), (string) ($texts[0] ?? '')] as $text) {
            $text = mb_strtolower($text);
            foreach (self::WORDS as $slug => $words) {
                foreach ($words as $word) {
                    if (isset($ids[$slug]) && str_contains($text, $word)) {
                        return (int) $ids[$slug];
                    }
                }
            }
        }

        return isset($ids['home-and-garden']) ? (int) $ids['home-and-garden'] : null;
    }

    /** ใส่คำค้นตั้งต้นครั้งแรก (ข้ามเมื่อมีคำค้นอยู่แล้ว) — คืนจำนวนที่ใส่ */
    public static function seedKeywords(): int
    {
        if (\App\Models\Sourcing\SourcingKeyword::exists()) {
            return 0;
        }
        $ids = ProductCategory::pluck('id', 'slug');
        $rows = [];
        foreach ((array) config('sourcing.keywords') as $slug => $words) {
            foreach (isset($ids[$slug]) ? $words : [] as $word) {
                $rows[] = ['platform' => 'lazada', 'category_id' => $ids[$slug], 'keyword' => $word, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        \App\Models\Sourcing\SourcingKeyword::insert($rows);

        return count($rows);
    }
}
