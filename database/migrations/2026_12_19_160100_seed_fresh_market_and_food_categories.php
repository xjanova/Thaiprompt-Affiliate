<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * หมวดสินค้าตลาดสดและร้านอาหารประเภทต่างๆ (data migration — deploy ไม่รัน seeder จึงใส่ผ่าน migration)
 *
 * product_categories (ฟอร์มสินค้าร้านค้า — เลือกหมวดหลักก่อน แล้วค่อยเลือกประเภทย่อย):
 *   - หมวดหลักใหม่: ตลาดสด ของสด · ร้านอาหาร อาหารปรุงสำเร็จ · ขนม ของหวาน เครื่องดื่ม
 *   - ประเภทย่อยใต้ "อาหารและเครื่องดื่ม" (ของบรรจุสำเร็จ) ที่มีอยู่เดิม
 * fresh_market_categories (ระบบตลาดสดแยก — หมวดเดียวชั้นเดียว): เพิ่มหมวดที่ยังขาด
 *
 * รันซ้ำได้: มี slug อยู่แล้ว (รวมที่ถูกลบแบบ soft delete) = ใช้ของเดิม ไม่สร้างซ้ำ ไม่กู้คืนหมวดที่แอดมินลบไว้
 * ใช้ DB::table ตรงๆ (ไม่ผูกกับ Model ที่อาจเปลี่ยนภายหลัง)
 */
return new class extends Migration
{
    /**
     * หมวดหลัก (slug ของหมวดหลัก => [ชื่อ, ไอคอน Font Awesome, คำอธิบาย, ประเภทย่อย [slug => ชื่อ]])
     */
    private const PRODUCT_TREE = [
        'fresh-market' => ['ตลาดสด ของสด', 'fas fa-carrot', 'ผัก ผลไม้ เนื้อสัตว์ อาหารทะเล และวัตถุดิบสดจากตลาด', [
            'fresh-vegetables' => 'ผักสด',
            'fresh-fruits' => 'ผลไม้สด',
            'fresh-meat' => 'หมู เนื้อ ไก่',
            'fresh-seafood' => 'ปลา กุ้ง อาหารทะเลสด',
            'fresh-eggs' => 'ไข่',
            'fresh-herbs' => 'สมุนไพร เครื่องแกงสด',
            'fresh-rice-grains' => 'ข้าวสาร ธัญพืช',
            'fresh-processed-meat' => 'ลูกชิ้น ไส้กรอก อาหารแปรรูป',
            'fresh-dried-goods' => 'ของแห้ง กุ้งแห้ง ปลาแห้ง',
            'fresh-chili-paste' => 'น้ำพริก เครื่องปรุงพื้นบ้าน',
            'fresh-flowers-offerings' => 'ดอกไม้ พวงมาลัย ของไหว้',
        ]],
        'restaurant-food' => ['ร้านอาหาร อาหารปรุงสำเร็จ', 'fas fa-utensils', 'อาหารปรุงสดพร้อมทานจากร้านอาหารทุกประเภท', [
            'food-made-to-order' => 'อาหารตามสั่ง',
            'food-rice-curry' => 'ข้าวแกง กับข้าว',
            'food-noodles' => 'ก๋วยเตี๋ยว เส้น',
            'food-rice-dishes' => 'ข้าวมันไก่ ข้าวขาหมู ข้าวหมูแดง',
            'food-isan' => 'อาหารอีสาน ส้มตำ ไก่ย่าง',
            'food-northern' => 'อาหารเหนือ',
            'food-southern' => 'อาหารใต้',
            'food-grill-bbq' => 'ปิ้งย่าง หมูกระทะ ชาบู',
            'food-cooked-seafood' => 'อาหารทะเลปรุงสุก',
            'food-street-snacks' => 'ของทอด ของปิ้ง สตรีทฟู้ด',
            'food-japanese' => 'อาหารญี่ปุ่น ซูชิ',
            'food-korean' => 'อาหารเกาหลี',
            'food-chinese' => 'อาหารจีน ติ่มซำ',
            'food-western' => 'อาหารฝรั่ง สเต๊ก พาสต้า',
            'food-fast-food' => 'ฟาสต์ฟู้ด พิซซ่า เบอร์เกอร์ ไก่ทอด',
            'food-healthy' => 'อาหารคลีน อาหารสุขภาพ',
            'food-vegetarian' => 'อาหารเจ มังสวิรัติ วีแกน',
            'food-halal' => 'อาหารฮาลาล',
            'food-catering-box' => 'ข้าวกล่อง ชุดอาหาร จัดเลี้ยง',
        ]],
        'desserts-drinks' => ['ขนม ของหวาน เครื่องดื่ม', 'fas fa-mug-hot', 'ขนมไทย เบเกอรี่ ของหวาน ชา กาแฟ และเครื่องดื่มชงสด', [
            'dessert-thai' => 'ขนมไทย',
            'dessert-bakery' => 'เบเกอรี่ เค้ก ขนมปัง',
            'dessert-ice-cream' => 'ไอศกรีม บิงซู น้ำแข็งใส',
            'dessert-sweets' => 'ของหวาน บัวลอย เต้าฮวย',
            'drink-coffee' => 'กาแฟ',
            'drink-tea' => 'ชา ชานม ชาไข่มุก',
            'drink-juice-smoothie' => 'น้ำผลไม้ น้ำปั่น สมูทตี้',
        ]],
        // หมวดเดิม (ของบรรจุสำเร็จ) — เติมประเภทย่อย
        'food-and-beverages' => ['อาหารและเครื่องดื่ม', 'fas fa-cookie-bite', 'อาหารสำเร็จรูป ขนมขบเคี้ยว เครื่องดื่ม และของว่าง', [
            'packaged-instant-food' => 'อาหารแห้ง อาหารกระป๋อง บะหมี่กึ่งสำเร็จรูป',
            'packaged-snacks' => 'ขนมขบเคี้ยว',
            'packaged-drinks' => 'เครื่องดื่มบรรจุขวด',
            'packaged-sauces' => 'เครื่องปรุงรส ซอส น้ำมัน',
            'packaged-coffee-tea' => 'กาแฟ ชา แบบซอง/เมล็ด',
            'packaged-otop' => 'ของฝาก สินค้า OTOP',
        ]],
    ];

    /**
     * หมวดตลาดสดที่ยังขาด (slug => [ชื่อ, emoji, คำอธิบาย])
     */
    private const FRESH_MARKET = [
        'eggs' => ['ไข่', '🥚', 'ไข่ไก่ ไข่เป็ด ไข่เค็ม'],
        'rice-grains' => ['ข้าวสาร ธัญพืช', '🌾', 'ข้าวหอมมะลิ ข้าวเหนียว ถั่ว ธัญพืช'],
        'herbs' => ['สมุนไพร เครื่องแกง', '🌿', 'ตะไคร้ ข่า ใบมะกรูด พริกแกงสด'],
        'processed-food' => ['อาหารแปรรูป', '🌭', 'ลูกชิ้น ไส้กรอก แหนม หมูยอ'],
        'chili-paste-condiments' => ['น้ำพริก เครื่องปรุง', '🌶️', 'น้ำพริก ปลาร้า น้ำปลา เครื่องปรุงพื้นบ้าน'],
        'thai-desserts' => ['ขนมไทย', '🍡', 'ขนมไทยทำสดใหม่ทุกวัน'],
        'flowers-offerings' => ['ดอกไม้ ของไหว้', '💐', 'ดอกไม้สด พวงมาลัย ชุดไหว้'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('product_categories')) {
            $this->seedProductCategories();
        }

        if (Schema::hasTable('fresh_market_categories')) {
            $this->seedFreshMarketCategories();
        }

        try {
            Cache::forget('storefront:category_covers:v1');
            Cache::forget('storefront_categories_v2');
        } catch (\Throwable $e) {
            // cache store อาจใช้ไม่ได้ตอน migrate — ไม่ให้ deploy ล้ม
        }
    }

    public function down(): void
    {
        // ไม่ลบหมวด: อาจมีสินค้าผูกอยู่แล้ว (FK cascade จะลบสินค้าทิ้ง) — ให้แอดมินจัดการผ่านหน้าแอดมิน
    }

    private function seedProductCategories(): void
    {
        $now = now();
        $hasSoftDelete = Schema::hasColumn('product_categories', 'deleted_at');
        $rootSort = (int) DB::table('product_categories')->whereNull('parent_id')->max('sort_order');

        DB::transaction(function () use ($now, $hasSoftDelete, &$rootSort) {
            foreach (self::PRODUCT_TREE as $rootSlug => [$rootName, $icon, $description, $children]) {
                $root = DB::table('product_categories')->where('slug', $rootSlug)->first();

                if ($root && $hasSoftDelete && $root->deleted_at !== null) {
                    Log::info('FoodCategorySeed: หมวดหลักถูกลบไว้ — ข้าม', ['slug' => $rootSlug]);

                    continue;
                }

                $rootId = $root
                    ? (int) $root->id
                    : (int) DB::table('product_categories')->insertGetId([
                        'name' => $rootName,
                        'slug' => $rootSlug,
                        'description' => $description,
                        'icon' => $icon,
                        'parent_id' => null,
                        'sort_order' => ++$rootSort,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                $sort = 0;
                foreach ($children as $slug => $name) {
                    $sort++;
                    if (DB::table('product_categories')->where('slug', $slug)->exists()) {
                        continue;
                    }

                    DB::table('product_categories')->insert([
                        'name' => $name,
                        'slug' => $slug,
                        'description' => null,
                        'icon' => $icon,
                        'parent_id' => $rootId,
                        'sort_order' => $sort,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    private function seedFreshMarketCategories(): void
    {
        $now = now();
        $sort = (int) DB::table('fresh_market_categories')->max('sort_order');

        foreach (self::FRESH_MARKET as $slug => [$name, $emoji, $description]) {
            // มีชื่อหรือ slug นี้แล้ว = แอดมินสร้างไว้เอง ไม่สร้างซ้ำ
            $exists = DB::table('fresh_market_categories')
                ->where(fn ($q) => $q->where('slug', $slug)->orWhere('name', $name))
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('fresh_market_categories')->insert([
                'name' => $name,
                'slug' => $slug,
                'icon' => $emoji,
                'description' => $description,
                'parent_id' => null,
                'sort_order' => ++$sort,
                'is_active' => true,
                'image_url' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
