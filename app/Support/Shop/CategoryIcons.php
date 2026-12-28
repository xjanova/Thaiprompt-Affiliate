<?php

namespace App\Support\Shop;

/**
 * ไอคอนหมวดหมู่สินค้า (ภาพจาก ChatGPT) — ใช้ร่วมกันทั้งหน้าร้านผู้ขาย เว็บหลัก และแอปมือถือ
 *
 * มี 3 ชุดตามเทมเพลตหน้าร้าน:
 *  - royal_night     ทองคำ 3D ลายกนก (เข้ากับเว็บหลักธีม Nova ด้วย)
 *  - fresh_cream     ดินปั้นสีพาสเทล เขียว/ทอง
 *  - gallery_minimal เส้นเดียวสีเทาเข้ม จุดเน้นทอง
 *
 * ไฟล์อยู่ที่ public/images/store-templates/icons/{ชุด}/cat-{คีย์}.webp (192×192 พื้นโปร่งใส)
 * หมวดจับคู่กับคีย์ด้วย slug หรือชื่อหมวด — ผู้ขายตั้งชื่อหมวดเองได้ จึงจับคำแบบหลวม ๆ
 *
 * @example
 * CategoryIcons::url(CategoryIcons::key('fruits', 'ผลไม้สด'), 'fresh_cream');
 * // → https://…/images/store-templates/icons/fresh_cream/cat-fruit.webp
 */
class CategoryIcons
{
    /** ชุดที่ใช้บนเว็บหลัก (ธีม Nova พื้นกรมท่า-ทอง) */
    public const MAIN_SITE_SET = 'royal_night';

    /** คีย์ไอคอนเมื่อจับคู่หมวดไม่ได้ / ปุ่ม "ทั้งหมด" */
    public const FALLBACK = 'all';

    /**
     * คำที่ใช้จับคู่ — ลำดับสำคัญ: เจาะจงก่อนกว้าง
     * (สุขภาพก่อนอาหารเพราะ "อาหารเสริม", เครื่องใช้ไฟฟ้าก่อนอิเล็กทรอนิกส์, ผลไม้อบแห้ง → ขนม ก่อน ผลไม้)
     *
     * @var array<string, list<string>>
     */
    private const KEYWORDS = [
        'digital' => ['digital', 'software', 'download', 'e-book', 'ebook', 'license', 'ดิจิทัล', 'ซอฟต์แวร์', 'โปรแกรม', 'เติมเกม'],
        'amulet' => ['amulet', 'lucky', 'สายมู', 'เครื่องราง', 'มงคล', 'พระเครื่อง', 'วัตถุมงคล', 'เสริมดวง'],
        'health' => ['health', 'supplement', 'vitamin', 'medic', 'สุขภาพ', 'อาหารเสริม', 'วิตามิน', 'สมุนไพร'],
        'baby' => ['baby', 'mother', 'kid', 'แม่และเด็ก', 'เด็กอ่อน', 'ทารก', 'แม่ลูก'],
        'pets' => ['pet', 'dog', 'cat-', 'สัตว์เลี้ยง', 'สุนัข', 'แมว'],
        'appliance' => ['appliance', 'เครื่องใช้ไฟฟ้า'],
        'computer' => ['computer', 'laptop', 'notebook', 'คอมพิวเตอร์', 'โน้ตบุ๊ก', 'ไอที'],
        'camera' => ['camera', 'photo', 'กล้อง', 'ถ่ายภาพ'],
        'watch' => ['watch', 'eyewear', 'glasses', 'นาฬิกา', 'แว่น'],
        'electronics' => ['electronic', 'gadget', 'mobile', 'phone', 'อิเล็กทรอ', 'มือถือ', 'โทรศัพท์', 'แกดเจ็ต'],
        'auto' => ['automotive', 'motor', 'car-', 'รถยนต์', 'มอเตอร์ไซค์', 'อะไหล่รถ', 'ยานยนต์'],
        'beauty' => ['beauty', 'cosmetic', 'skincare', 'makeup', 'ความงาม', 'เครื่องสำอาง', 'สกินแคร์', 'ของใช้ส่วนตัว'],
        'fashion' => ['fashion', 'apparel', 'cloth', 'shoe', 'bag', 'แฟชั่น', 'เสื้อผ้า', 'เครื่องแต่งกาย', 'รองเท้า', 'กระเป๋า'],
        'sport' => ['sport', 'outdoor', 'fitness', 'กีฬา', 'ฟิตเนส', 'แคมป์'],
        'books' => ['book', 'stationery', 'หนังสือ', 'เครื่องเขียน'],
        'toys' => ['toy', 'hobb', 'ของเล่น', 'งานอดิเรก'],
        'handmade' => ['handmade', 'craft', 'otop', 'แฮนด์เมด', 'งานฝีมือ', 'จักสาน', 'หัตถกรรม'],
        'gift' => ['gift', 'souvenir', 'ของขวัญ', 'ของฝาก', 'ของที่ระลึก'],
        'snack' => ['snack', 'dried', 'bakery', 'dessert', 'ขนม', 'อบแห้ง', 'เบเกอรี่', 'ของหวาน'],
        'drink' => ['drink', 'beverage', 'coffee', 'เครื่องดื่ม', 'กาแฟ', 'ชาไทย', 'ชาเขียว', 'น้ำผลไม้'],
        'fruit' => ['fruit', 'ผลไม้'],
        'vegetable' => ['vegetable', 'veggie', 'organic', 'fresh-market', 'ผัก', 'ตลาดไทยพร้อม', 'ตลาดสด', 'ของสด'],
        'food' => ['food', 'grocery', 'meat', 'seafood', 'rice', 'อาหาร', 'ของกิน', 'ข้าว', 'เนื้อ', 'อาหารทะเล', 'เครื่องปรุง'],
        'home' => ['home', 'garden', 'house', 'living', 'บ้าน', 'สวน', 'ของแต่งบ้าน'],
    ];

    /** ชุดไอคอนที่มีไฟล์จริง */
    public const SETS = ['royal_night', 'fresh_cream', 'gallery_minimal'];

    /**
     * หมวดมาตรฐานของระบบที่มีไอคอนของตัวเอง (จับด้วย slug ตรงตัว — ชื่อไฟล์ = slug)
     *
     * ไฟล์อยู่ที่ public/images/store-templates/icons/category/{slug}.webp (192×192 พื้นโปร่งใส)
     * หมวดที่ผู้ขายตั้งเอง (slug อื่น) ยังใช้การจับคำแบบเดิม
     *
     * @var list<string>
     */
    public const OWN_ICON_SLUGS = [
        'fresh-meat', 'fresh-seafood', 'fresh-eggs', 'fresh-herbs',
        'fresh-rice-grains', 'fresh-processed-meat', 'fresh-dried-goods', 'fresh-chili-paste',
        'fresh-flowers-offerings', 'sai-mu-pixiu', 'sai-mu-pyramid', 'sai-mu-pichong',
        'sai-mu-zodiac', 'wallet-topup', 'lazada-affiliate', 'food-and-beverages',
        'food-made-to-order', 'food-rice-curry', 'food-noodles', 'food-rice-dishes',
        'food-isan', 'food-northern', 'food-southern', 'food-grill-bbq',
        'food-cooked-seafood', 'food-street-snacks', 'food-japanese', 'food-korean',
        'food-chinese', 'food-western', 'food-fast-food', 'food-healthy',
        'food-vegetarian', 'food-halal', 'food-catering-box', 'dessert-thai',
        'dessert-bakery', 'dessert-ice-cream', 'dessert-sweets', 'drink-coffee',
        'drink-tea', 'drink-juice-smoothie', 'packaged-instant-food', 'packaged-snacks',
        'packaged-drinks', 'packaged-sauces', 'packaged-coffee-tea', 'packaged-otop',
    ];

    /** ชุดที่ใช้ไอคอนเฉพาะหมวดได้ (ภาพ 3D สี) — gallery_minimal เป็นลายเส้น จึงใช้ชุดเดิมของตัวเอง */
    private const OWN_ICON_SETS = ['royal_night', 'fresh_cream'];

    /**
     * คีย์ทั้งหมดที่มีไฟล์ (25 ตัวต่อชุด)
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return [...array_keys(self::KEYWORDS), self::FALLBACK];
    }

    /**
     * หาคีย์ไอคอนจาก slug + ชื่อหมวด — ไม่เจอคืน FALLBACK ('all')
     */
    public static function key(?string $slug, ?string $name = null): string
    {
        $hay = mb_strtolower(trim(($slug ?? '').' '.($name ?? '')));
        if ($hay === '') {
            return self::FALLBACK;
        }

        foreach (self::KEYWORDS as $key => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($hay, $needle)) {
                    return $key;
                }
            }
        }

        return self::FALLBACK;
    }

    /**
     * URL ไฟล์ไอคอน — ชุดที่ไม่รู้จักใช้ชุดของเทมเพลตเริ่มต้น
     */
    public static function url(string $key, ?string $set = null): string
    {
        $set = in_array($set, self::SETS, true) ? $set : StorefrontTemplates::resolve($set);
        $key = in_array($key, self::keys(), true) ? $key : self::FALLBACK;

        return asset("images/store-templates/icons/{$set}/cat-{$key}.webp");
    }

    /** ไอคอนหัวข้อส่วน/ป้ายของหน้าร้าน (12 ตัวต่อชุด) — sec-{คีย์}.webp 160×160 */
    public const SECTION_KEYS = ['coupons', 'categories', 'featured', 'products', 'reviews', 'promotion', 'follow', 'chat', 'verified', 'shipping', 'store', 'flash'];

    /**
     * URL ไอคอนหัวข้อส่วน — คีย์ที่ไม่รู้จักใช้ไอคอนร้านค้า
     */
    public static function section(string $key, ?string $set = null): string
    {
        $set = in_array($set, self::SETS, true) ? $set : StorefrontTemplates::resolve($set);
        $key = in_array($key, self::SECTION_KEYS, true) ? $key : 'store';

        return asset("images/store-templates/icons/{$set}/sec-{$key}.webp");
    }

    /**
     * ไอคอนหัวข้อทุกตัวของชุดนี้ (ให้แอปมือถือ) — ['coupons' => url, …]
     *
     * @return array<string, string>
     */
    public static function sectionMap(?string $set = null): array
    {
        $out = [];
        foreach (self::SECTION_KEYS as $key) {
            $out[$key] = self::section($key, $set);
        }

        return $out;
    }

    /**
     * URL ไอคอนของหมวด (object หรือ array ที่มี slug/name)
     *
     * @param  object|array<string, mixed>  $category
     */
    public static function forCategory(object|array $category, ?string $set = null): string
    {
        $slug = is_array($category) ? ($category['slug'] ?? null) : ($category->slug ?? null);
        $name = is_array($category) ? ($category['name'] ?? null) : ($category->name ?? null);

        $set = in_array($set, self::SETS, true) ? $set : StorefrontTemplates::resolve($set);

        // หมวดมาตรฐานมีไอคอนของตัวเอง — ไม่ให้อาหารทุกประเภทใช้ชามเดียวกันหมด
        if (in_array($slug, self::OWN_ICON_SLUGS, true) && in_array($set, self::OWN_ICON_SETS, true)) {
            return asset("images/store-templates/icons/category/{$slug}.webp");
        }

        return self::url(self::key($slug, $name), $set);
    }
}
