<?php

namespace Tests\Feature\Shop;

use App\Models\ProductCategory;
use App\Models\StoreLayoutSetting;
use App\Support\Shop\CategoryIcons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ไอคอนหมวด/หัวข้อ/ลายตกแต่งของเทมเพลตหน้าร้าน (ภาพจาก ChatGPT)
 * ใช้ร่วมกันทั้งหน้าร้านผู้ขาย เว็บหลัก และแอป
 */
#[Group('shop')]
class CategoryIconsTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    public function test_every_icon_and_ornament_file_exists_for_every_set(): void
    {
        foreach (CategoryIcons::SETS as $set) {
            foreach (CategoryIcons::keys() as $key) {
                $this->assertFileExists(public_path("images/store-templates/icons/{$set}/cat-{$key}.webp"));
            }
            foreach (CategoryIcons::SECTION_KEYS as $key) {
                $this->assertFileExists(public_path("images/store-templates/icons/{$set}/sec-{$key}.webp"));
            }
            foreach (['corner', 'emblem', 'divider', 'border'] as $part) {
                $this->assertFileExists(public_path("images/store-templates/ornaments/{$set}/{$part}.webp"));
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function categoryNames(): array
    {
        return [
            'seeded electronics' => ['electronics', 'อิเล็กทรอนิกส์', 'electronics'],
            'appliance before home' => ['home-appliances', 'เครื่องใช้ไฟฟ้าในบ้าน', 'appliance'],
            'it computer' => ['it-computer', 'ไอที / คอมพิวเตอร์', 'computer'],
            'supplement is health not food' => ['x1', 'อาหารเสริมบำรุงผิว', 'health'],
            'dried fruit is snack' => ['x2', 'ผลไม้อบแห้ง', 'snack'],
            'fruit slug is not computer' => ['fruit-box', 'กล่องผลไม้', 'fruit'],
            'tyre is auto not health' => ['x3', 'ยางรถยนต์', 'auto'],
            'menswear is fashion' => ['x4', 'เสื้อผ้าผู้ชาย', 'fashion'],
            'amulet' => ['lucky-charms', 'สายมู เครื่องรางเสริมดวง', 'amulet'],
            'fresh market' => ['fresh-market', 'ตลาดสด ของสด', 'vegetable'],
            'unknown falls back' => ['zzz', 'อะไรก็ไม่รู้', 'all'],
        ];
    }

    #[DataProvider('categoryNames')]
    public function test_category_names_map_to_the_right_icon(string $slug, string $name, string $expected): void
    {
        $this->assertSame($expected, CategoryIcons::key($slug, $name));
    }

    public function test_standard_categories_have_their_own_icon_file(): void
    {
        foreach (CategoryIcons::OWN_ICON_SLUGS as $slug) {
            $this->assertFileExists(public_path("images/store-templates/icons/category/{$slug}.webp"));
            $this->assertStringEndsWith("icons/category/{$slug}.webp", CategoryIcons::forCategory(['slug' => $slug, 'name' => 'x'], 'royal_night'));
        }

        // ชุดลายเส้นและหมวดที่ผู้ขายตั้งเองยังใช้การจับคำแบบเดิม
        $this->assertStringEndsWith('icons/gallery_minimal/cat-food.webp', CategoryIcons::forCategory(['slug' => 'food-noodles', 'name' => 'ก๋วยเตี๋ยว เส้น'], 'gallery_minimal'));
        $this->assertStringEndsWith('icons/royal_night/cat-food.webp', CategoryIcons::forCategory(['slug' => 'my-noodles', 'name' => 'อาหารเส้น'], 'royal_night'));
    }

    public function test_unknown_set_and_key_fall_back_safely(): void
    {
        $this->assertStringEndsWith('icons/fresh_cream/cat-all.webp', CategoryIcons::url('../../etc/passwd', 'nope'));
        $this->assertStringEndsWith('icons/royal_night/sec-store.webp', CategoryIcons::section('evil', 'royal_night'));
    }

    public function test_storefront_page_app_payload_and_main_category_api_carry_icons(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $category = ProductCategory::create(['name' => 'ผลไม้สด', 'slug' => 'fresh-fruit', 'is_active' => true, 'sort_order' => 0]);
        $this->makeProduct($seller, $store, ['name' => 'มะม่วงน้ำดอกไม้', 'category_id' => $category->id]);
        StoreLayoutSetting::getOrCreateForUser($seller->id)->applyPreset('royal_night');

        $html = $this->get(route('store.show', $store->store_slug))->assertOk()->getContent();
        $this->assertStringContainsString('icons/royal_night/cat-fruit.webp', $html, 'หมวดต้องใช้ไอคอนชุดของเทมเพลต');
        $this->assertStringContainsString('icons/royal_night/sec-categories.webp', $html, 'หัวข้อหมวดต้องมีไอคอนหัวข้อ');
        $this->assertStringContainsString('ornaments/royal_night/corner.webp', $html, 'ต้องมีลายตกแต่งของเทมเพลต');
        $this->assertStringContainsString('sf5-orn-tl', $html);

        Sanctum::actingAs($this->makeBuyer());
        $res = $this->getJson("/api/v1/mobile/stores/{$store->id}")->assertOk();
        $res->assertJsonPath('data.storefront.categories.0.icon_key', 'fruit');
        $this->assertStringEndsWith('icons/royal_night/cat-fruit.webp', $res->json('data.storefront.categories.0.icon_image'));
        $this->assertStringEndsWith('icons/royal_night/cat-all.webp', $res->json('data.storefront.categories_all_icon'));
        $this->assertStringEndsWith('icons/royal_night/sec-coupons.webp', $res->json('data.storefront.section_icons.coupons'));

        $cats = collect($this->getJson('/api/v1/products/categories')->assertOk()->json('data'))->keyBy('slug');
        $this->assertSame('fruit', $cats['fresh-fruit']['icon_key']);
        $this->assertStringEndsWith('icons/'.CategoryIcons::MAIN_SITE_SET.'/cat-fruit.webp', $cats['fresh-fruit']['icon_image']);
    }
}
