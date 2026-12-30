<?php

namespace App\Services\Sourcing;

use App\Models\ProductCategory;
use Illuminate\Support\Facades\Cache;

/**
 * หมวดบนเว็บเราของสินค้าที่นำเข้า (ใช้กับของที่ Eve หรือแอดมินหามา — คำค้นประจำหมวดรู้หมวดอยู่แล้ว)
 *
 * เจ้าของสั่ง 2026-12-30: ไม่มีหมวดไหนเหมือนของ Lazada ก็สร้างตาม โดยหมวดหลักคือ "สินค้าจาก Lazada"
 */
class SourcingCategories
{
    public const MAIN_SLUG = 'lazada-affiliate';

    public const MAIN_FIELDS = ['name' => 'สินค้าจาก Lazada', 'description' => 'สินค้าที่คัดมาจาก Lazada', 'is_active' => true, 'sort_order' => 50];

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

    /** หมวดของร้านในพื้นที่ (ของสด อาหารปรุงสุก เครื่องดื่มชง) — "กาแฟ" ของ Lazada คือกาแฟซอง ไม่ใช่กาแฟชง */
    private const COOKED_AND_FRESH = ['fresh-market', 'restaurant-food', 'desserts-drinks'];

    /** ชื่อหมวดของต้นทางมีคำพวกนี้ติดมาโดยความหมายไม่ตรง (ชุดเครื่องนอน, แท่นชาร์จ) → ใช้กับชื่อสินค้าเท่านั้น */
    private const LOOSE_WORDS = ['ผม', 'ผิว', 'ชา', 'ชุด', 'หมา'];

    /**
     * หมวดของเราที่ตรงกับสินค้านี้ โดยไม่สร้างอะไร · null = ยังไม่มีหมวดที่เหมือน
     *
     * @param  array<int, string>  $source  หมวดของต้นทาง จากกว้างไปแคบ (มีเลขหมวดปนได้)
     */
    public function match(string $name, array $source): ?int
    {
        $levels = $this->names($source);
        if ($levels === []) {
            return $this->byWords(mb_strtolower($name));
        }

        // ชื่อเหมือนกันพอดี (ชั้นแคบสุดก่อน) หรือหมวดที่เคยสร้างตามต้นทางไว้แล้ว แม้แอดมินเปลี่ยนชื่อไปแล้ว
        $same = ProductCategory::active()->whereIn('name', $levels)->whereNotIn('slug', self::COOKED_AND_FRESH)
            ->whereDoesntHave('parent', fn ($q) => $q->whereIn('slug', self::COOKED_AND_FRESH))->pluck('id', 'name');
        foreach (array_reverse($levels) as $level) {
            if (isset($same[$level])) {
                return (int) $same[$level];
            }
        }
        $made = ProductCategory::active()->where('slug', self::slugFor($levels[0]))->value('id');

        // ชื่อหมวดกว้างสุดเป็นตัวตัดสิน ชั้นแคบกว่ามีคำชวนหลง เช่น "หม้อ" ในหมวดเครื่องครัวไม่ใช่เครื่องใช้ไฟฟ้า
        return $made ? (int) $made : $this->byWords(str_replace('โต๊ะอาหาร', '', mb_strtolower($levels[0])), self::LOOSE_WORDS);
    }

    /**
     * หมวดที่จะลงขาย — ไม่มีหมวดไหนเหมือนของต้นทาง = สร้างชื่อเดียวกันไว้ใต้หมวดหลัก "สินค้าจาก Lazada"
     *
     * @param  array<int, string>  $source
     */
    public function resolve(string $name, array $source): ?int
    {
        if ($id = $this->match($name, $source)) {
            return $id;
        }
        $main = $this->main();
        if (! $main) {
            return ProductCategory::where('slug', 'home-and-garden')->value('id');
        }
        $level = $this->names($source)[0] ?? null;
        if ($level === null) {
            return $main->id;
        }

        $slug = self::slugFor($level);
        if (ProductCategory::withTrashed()->where('slug', $slug)->exists()) {
            // แอดมินปิดหรือลบหมวดนี้ไปแล้ว ไม่สร้างกลับมา
            return $main->id;
        }
        $made = ProductCategory::createOrFirst(['slug' => $slug], [
            'name' => $level, 'parent_id' => $main->id, 'is_active' => true, 'sort_order' => 100,
        ]);
        // หน้าร้านจำหมวดลูกของหมวดหลักไว้ 10 นาที
        Cache::forget('storefront_category_tree_'.md5(self::MAIN_SLUG));

        return $made->id;
    }

    /** หมวดหลัก "สินค้าจาก Lazada" · null = แอดมินปิดหรือลบไว้ */
    private function main(): ?ProductCategory
    {
        $main = ProductCategory::withTrashed()->where('slug', self::MAIN_SLUG)->first()
            ?? ProductCategory::createOrFirst(['slug' => self::MAIN_SLUG], self::MAIN_FIELDS);

        return $main->trashed() || ! $main->is_active ? null : $main;
    }

    private static function slugFor(string $level): string
    {
        return ProductCategory::LAZADA_SLUG_PREFIX.substr(md5($level), 0, 10);
    }

    /**
     * ชื่อหมวดภาษาไทยของต้นทาง (ตัดเลขหมวดทิ้ง · ชื่อภาษาอื่นไม่เอามาตั้งเป็นหมวดในร้าน)
     *
     * @param  array<int, mixed>  $source
     * @return array<int, string>
     */
    private function names(array $source): array
    {
        $names = array_map(fn ($n) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $n)))), 0, 100), $source);

        return array_values(array_filter($names, fn ($n) => preg_match('/\p{Thai}/u', $n) === 1));
    }

    /** @param  array<int, string>  $skip */
    private function byWords(string $text, array $skip = []): ?int
    {
        $ids = ProductCategory::active()->whereIn('slug', array_keys(self::WORDS))->pluck('id', 'slug');
        foreach (self::WORDS as $slug => $words) {
            foreach (array_diff($words, $skip) as $word) {
                if (isset($ids[$slug]) && str_contains($text, $word)) {
                    return (int) $ids[$slug];
                }
            }
        }

        return null;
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
