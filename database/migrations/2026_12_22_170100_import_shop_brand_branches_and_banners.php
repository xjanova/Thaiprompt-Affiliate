<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * นำเข้าสาขาแบรนด์จาก OpenStreetMap (database/data/brand-branches-osm.json) + แบนเนอร์หน้าแอป/ตลาดสด
 *
 * idempotent: ใส่เฉพาะแถวที่ยังไม่มี — สาขา/แบนเนอร์ที่แอดมินแก้หรือปิดไปแล้วไม่ถูกทับ
 * ข้อมูลสาขา © OpenStreetMap contributors (ODbL) — หน้าเว็บที่แสดงต้องใส่เครดิตเสมอ
 */
return new class extends Migration
{
    private const BRANDS = [
        ['slug' => 'kfc', 'name' => 'KFC', 'category' => 'ไก่ทอด', 'icon' => 'fa-drumstick-bite', 'sort_order' => 1],
        ['slug' => 'swensens', 'name' => "Swensen's", 'category' => 'ไอศกรีม', 'icon' => 'fa-ice-cream', 'sort_order' => 2],
        ['slug' => 'punthai', 'name' => 'กาแฟพันธุ์ไทย', 'category' => 'กาแฟ', 'icon' => 'fa-mug-hot', 'sort_order' => 3],
        ['slug' => '7-eleven', 'name' => '7-Eleven', 'category' => 'ร้านสะดวกซื้อ', 'icon' => 'fa-basket-shopping', 'sort_order' => 4],
    ];

    private const CAMPAIGNS = [
        'brand-shops-2026-home' => 'home',
        'brand-shops-2026-market' => 'taladsod',
    ];

    public function up(): void
    {
        $this->importBranches();
        $this->addBanners();
    }

    private function importBranches(): void
    {
        $path = database_path('data/brand-branches-osm.json');
        if (! Schema::hasTable('shop_brand_branches') || ! is_file($path)) {
            return;
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $now = now();

        foreach (self::BRANDS as $brand) {
            DB::table('shop_brands')->insertOrIgnore($brand + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $brandId = DB::table('shop_brands')->where('slug', $brand['slug'])->value('id');

            foreach (array_chunk($data['brands'][$brand['slug']] ?? [], 500) as $chunk) {
                DB::table('shop_brand_branches')->insertOrIgnore(array_map(fn (array $r) => [
                    'shop_brand_id' => $brandId,
                    'source' => 'osm',
                    'source_ref' => $r[0],
                    'latitude' => $r[1],
                    'longitude' => $r[2],
                    'label' => $r[3] ?: null,
                    'landmark' => $r[4] ?: null,
                    'district' => $r[5] ?: null,
                    'province' => $r[6] ?: null,
                    'hours_text' => $r[7] ?: null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        }
    }

    private function addBanners(): void
    {
        if (! Schema::hasTable('mobile_banners') || ! Schema::hasColumn('mobile_banners', 'campaign_key')) {
            return;
        }

        $now = now();
        foreach (self::CAMPAIGNS as $key => $placement) {
            if (DB::table('mobile_banners')->where('campaign_key', $key)->exists()) {
                continue;
            }

            DB::table('mobile_banners')->insert([
                'campaign_key' => $key,
                'title' => 'KFC ใกล้คุณอยู่ตรงไหน?',
                'subtitle' => "ดูสาขา KFC · Swensen's · พันธุ์ไทย · 7-Eleven บนแผนที่",
                'image' => '/images/taladsod/banner-rider.webp',
                'cta_label' => 'ดูสาขาใกล้ฉัน',
                'cta_type' => 'url',
                'cta_value' => '/taladsod/brands/kfc',
                'link' => '/taladsod/brands/kfc',
                'link_type' => 'external',
                'link_target' => null,
                'position' => $placement,
                'audience' => 'all',
                'sort_order' => 2,
                'is_active' => true,
                'start_date' => null,
                'end_date' => null,
                'view_count' => 0,
                'click_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // เปลี่ยนเวอร์ชัน cache ให้ API แบนเนอร์อ่านข้อมูลใหม่ทันที
        try {
            Cache::forever('app_banners:version', (string) now()->getTimestampMs());
        } catch (\Throwable) {
            // cache ใช้ไม่ได้ตอน migrate ไม่เป็นไร — หมดอายุเองใน 5 นาที
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mobile_banners') && Schema::hasColumn('mobile_banners', 'campaign_key')) {
            DB::table('mobile_banners')->whereIn('campaign_key', array_keys(self::CAMPAIGNS))->delete();
        }
        if (Schema::hasTable('shop_brands')) {
            DB::table('shop_brands')->whereIn('slug', array_column(self::BRANDS, 'slug'))->delete();
        }
    }
};
