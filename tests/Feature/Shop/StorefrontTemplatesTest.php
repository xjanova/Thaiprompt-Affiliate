<?php

namespace Tests\Feature\Shop;

use App\Models\Coupon;
use App\Models\StoreLayoutSetting;
use App\Models\StoreRating;
use App\Models\User;
use App\Models\VendorStore;
use App\Support\Shop\StorefrontTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้าร้าน V5 — เทมเพลต 3 แบบ (Royal Night / Fresh Cream / Gallery Minimal) บนเว็บ + แอป
 *
 * ครอบคลุม: หน้าร้าน /store/{slug}, Store Builder ของผู้ขาย, API หน้าร้านของแอป (storefront block),
 *           API ปรับแต่งหน้าร้านของผู้ขายในแอป (/api/v1/seller/storefront)
 */
#[Group('shop')]
class StorefrontTemplatesTest extends TestCase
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

    /**
     * ร้านพร้อมสินค้า 3 ชิ้น (ติดดาว 1) + คูปองสาธารณะ 1 / ส่วนตัว 1 / หมดอายุ 1 + รีวิว 2
     *
     * @return array{0: User, 1: VendorStore}
     */
    private function richStore(): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['is_verified' => true, 'line_oa_id' => 'mystore']);
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        $this->makeProduct($seller, $store, ['name' => 'ลำไยอบแห้งเกรดพรีเมียม', 'is_featured' => true, 'price' => 299, 'compare_at_price' => 389]);
        $this->makeProduct($seller, $store, ['name' => 'น้ำผึ้งดอกลำไย']);
        $this->makeProduct($seller, $store, ['name' => 'สินค้าซ่อน', 'is_hidden' => true]);

        Coupon::create(['code' => 'SAVE50', 'store_id' => $store->id, 'discount_type' => 'fixed', 'discount_value' => 50,
            'min_purchase' => 500, 'is_active' => true, 'is_public' => true, 'expires_at' => now()->addWeek()]);
        Coupon::create(['code' => 'SECRET10', 'store_id' => $store->id, 'discount_type' => 'percentage', 'discount_value' => 10,
            'is_active' => true, 'is_public' => false]);
        Coupon::create(['code' => 'OLD20', 'store_id' => $store->id, 'discount_type' => 'fixed', 'discount_value' => 20,
            'is_active' => true, 'is_public' => true, 'expires_at' => now()->subDay()]);

        $buyer = User::factory()->create(['name' => 'สมชาย ใจดี']);
        StoreRating::create(['store_id' => $store->id, 'user_id' => $buyer->id, 'rating' => 5,
            'comment' => 'ของดีมาก ส่งไว', 'is_approved' => true, 'is_verified_purchase' => true]);
        $hidden = User::factory()->create();
        StoreRating::create(['store_id' => $store->id, 'user_id' => $hidden->id, 'rating' => 1,
            'comment' => 'รีวิวที่ยังไม่อนุมัติ', 'is_approved' => false]);

        return [$seller->fresh(), $store->fresh()];
    }

    public function test_storefront_renders_each_template_with_coupons_reviews_and_follow(): void
    {
        [$seller, $store] = $this->richStore();
        $layout = StoreLayoutSetting::getOrCreateForUser($seller->id);

        foreach (StorefrontTemplates::keys() as $key) {
            $this->assertTrue($layout->applyPreset($key));

            $html = $this->get(route('store.show', $store->store_slug))->assertOk()->getContent();

            $this->assertStringContainsString('data-sf-tpl="'.$key.'"', $html, "เทมเพลต {$key} ไม่ถูกใช้");
            $this->assertStringContainsString('data-sf-section="coupons"', $html);
            $this->assertStringContainsString('SAVE50', $html, 'คูปองสาธารณะต้องแสดง');
            $this->assertStringNotContainsString('SECRET10', $html, 'คูปองส่วนตัวห้ามแสดง');
            $this->assertStringNotContainsString('OLD20', $html, 'คูปองหมดอายุห้ามแสดง');
            $this->assertStringContainsString('ลำไยอบแห้งเกรดพรีเมียม', $html);
            $this->assertStringNotContainsString('สินค้าซ่อน', $html);
            $this->assertStringContainsString('สมชาย ใ.', $html, 'ชื่อผู้รีวิวต้องย่อ');
            $this->assertStringNotContainsString('สมชาย ใจดี', $html);
            $this->assertStringNotContainsString('รีวิวที่ยังไม่อนุมัติ', $html);
            $this->assertStringContainsString('https://line.me/R/ti/p/%40mystore', $html, 'ปุ่มแชตกับร้านต้องชี้ LINE OA');
            $this->assertStringContainsString('ติดตาม', $html);
        }
    }

    public function test_legacy_layout_styles_map_to_new_templates_and_hidden_sections_disappear(): void
    {
        [$seller, $store] = $this->richStore();
        $layout = StoreLayoutSetting::getOrCreateForUser($seller->id);
        // ร้านเก่า: เทมเพลตรุ่นเดิม + ลำดับส่วนเดิม (ไม่มี coupons/reviews) + คีย์แปลกปลอม
        $layout->forceFill([
            'layout_style' => 'shopee',
            'sections_order' => ['header', 'slider', 'promotion', 'featured_products', 'categories', 'all_products', 'footer', 'evil'],
            'sections_visibility' => ['reviews' => false],
        ])->save();

        $html = $this->get(route('store.show', $store->store_slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-sf-tpl="fresh_cream"', $html);
        $this->assertStringContainsString('data-sf-section="coupons"', $html, 'ส่วนใหม่ต้องถูกเติมให้ร้านเก่า');
        $this->assertStringNotContainsString('data-sf-section="reviews"', $html, 'ส่วนที่ปิดต้องไม่แสดง');
        $this->assertStringNotContainsString('data-sf-section="evil"', $html);
        $this->assertSame('royal_night', StorefrontTemplates::resolve('bold'));
        $this->assertSame('gallery_minimal', StorefrontTemplates::resolve('minimal'));
    }

    public function test_builder_page_preview_and_section_order_validation(): void
    {
        [$seller] = $this->richStore();
        $this->actingAs($seller);

        $this->get(route('seller.store.layout.index'))
            ->assertOk()
            ->assertSee('ปรับแต่งหน้าร้าน')
            ->assertSee('Royal Night')
            ->assertSee('Gallery Minimal')
            ->assertSee('คูปองร้าน');

        $this->get(route('seller.store.layout.preview', ['embed' => 1]))
            ->assertOk()
            ->assertSee('sf-tpl is-preview', false)
            ->assertDontSee('โหมดตัวอย่างหน้าร้าน');

        // คีย์ที่ไม่รู้จัก = ปฏิเสธ
        $this->postJson(route('seller.store.layout.save-sections-order'), ['sections_order' => ['header', '<script>']])
            ->assertStatus(422);

        // ลำดับบางส่วน → เติมส่วนที่ขาดและบันทึกเป็น boolean
        $this->postJson(route('seller.store.layout.save-sections-order'), [
            'sections_order' => ['reviews', 'header'],
            'sections_visibility' => ['slider' => false],
        ])->assertOk();

        $layout = StoreLayoutSetting::getOrCreateForUser($seller->id)->fresh();
        $this->assertSame('reviews', $layout->sections_order[0]);
        $this->assertCount(count(StorefrontTemplates::defaultOrder()), $layout->sections_order);
        $this->assertFalse($layout->sections_visibility['slider']);
        $this->assertTrue($layout->sections_visibility['coupons']);

        // เทมเพลตใหม่ใช้ได้ · ชื่อรุ่นเก่า/สีผิดรูปแบบ = ปฏิเสธ
        $this->postJson(route('seller.store.layout.apply-template'), ['template' => 'royal_night'])->assertOk();
        $this->assertSame('royal_night', $layout->fresh()->layout_style);
        $this->assertSame('#d4a84b', $layout->fresh()->primary_color);
        $this->postJson(route('seller.store.layout.apply-template'), ['template' => 'shopee'])->assertStatus(422);
        $this->postJson(route('seller.store.layout.save-general'), ['primary_color' => 'red;}</style>'])->assertStatus(422);
    }

    public function test_mobile_store_api_returns_storefront_block(): void
    {
        [$seller, $store] = $this->richStore();
        StoreLayoutSetting::getOrCreateForUser($seller->id)->applyPreset('royal_night');
        Sanctum::actingAs($this->makeBuyer());

        $res = $this->getJson("/api/v1/mobile/stores/{$store->id}")->assertOk();

        $res->assertJsonPath('data.storefront.template', 'royal_night')
            ->assertJsonPath('data.storefront.dark', true)
            ->assertJsonPath('data.storefront.coupons.0.code', 'SAVE50')
            ->assertJsonPath('data.storefront.reviews.total', 1)
            ->assertJsonPath('data.storefront.reviews.items.0.name', 'สมชาย ใ.')
            ->assertJsonPath('data.storefront.is_following', false)
            ->assertJsonPath('data.storefront.is_owner', false)
            ->assertJsonPath('data.storefront.contact.label', 'แชตกับร้าน');

        $keys = collect($res->json('data.storefront.sections'))->pluck('key')->all();
        $this->assertContains('coupons', $keys);
        $this->assertNotContains('footer', $keys, 'แอปไม่วาดส่วนท้ายร้าน');
        $this->assertCount(1, $res->json('data.storefront.coupons'));
        $this->assertSame('ลำไยอบแห้งเกรดพรีเมียม', $res->json('data.storefront.featured.0.name'));
        // คีย์เดิมของแอปรุ่นเก่ายังอยู่
        $res->assertJsonPath('data.name', $store->store_name)->assertJsonPath('data.cod_available', false);
    }

    public function test_app_follow_is_idempotent_and_category_filter_narrows_products(): void
    {
        [$seller, $store] = $this->richStore();
        $buyer = $this->makeBuyer();
        Sanctum::actingAs($buyer);

        // กดติดตามซ้ำ 2 ครั้ง = ยังติดตามอยู่ และนับ 1 คน (ไม่สลับกลับเหมือน toggle)
        $this->postJson("/api/v1/mobile/stores/{$store->id}/follow", ['following' => true])
            ->assertOk()->assertJsonPath('data.following', true)->assertJsonPath('data.follower_count', 1);
        $this->postJson("/api/v1/mobile/stores/{$store->id}/follow", ['following' => true])
            ->assertOk()->assertJsonPath('data.follower_count', 1);
        $this->getJson("/api/v1/mobile/stores/{$store->id}")->assertJsonPath('data.storefront.is_following', true);

        $this->postJson("/api/v1/mobile/stores/{$store->id}/follow", ['following' => false])
            ->assertOk()->assertJsonPath('data.following', false)->assertJsonPath('data.follower_count', 0);
        $this->postJson("/api/v1/mobile/stores/{$store->id}/follow", ['following' => 'yes'])->assertStatus(422);
        $this->assertSame(0, (int) $store->fresh()->followers_count);

        // เจ้าของร้านติดตามร้านตัวเองไม่ได้
        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/mobile/stores/{$store->id}/follow", ['following' => true])
            ->assertStatus(422)->assertJsonPath('error_code', 'CANNOT_FOLLOW_OWN_STORE');

        // ตัวกรองหมวดหมู่
        $category = $this->makeCategory();
        $this->makeProduct($seller, $store, ['name' => 'สินค้าในหมวด', 'category_id' => $category->id]);
        Sanctum::actingAs($buyer);
        $names = collect($this->getJson("/api/v1/mobile/stores/{$store->id}/products?category_id={$category->id}")
            ->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['สินค้าในหมวด'], $names);
        $this->assertGreaterThan(1, count($this->getJson("/api/v1/mobile/stores/{$store->id}/products")->json('data')));
    }

    public function test_seller_app_can_switch_template_and_sections_but_only_for_own_store(): void
    {
        [$seller] = $this->richStore();
        Sanctum::actingAs($seller);

        $this->getJson('/api/v1/seller/storefront')
            ->assertOk()
            ->assertJsonPath('data.template', 'fresh_cream')
            ->assertJsonCount(3, 'data.templates');

        $this->putJson('/api/v1/seller/storefront', [
            'template' => 'gallery_minimal',
            'sections_order' => ['featured_products', 'header'],
            'sections_visibility' => ['coupons' => false],
            'featured_title' => 'คัดมาให้คุณ',
        ])->assertOk()
            ->assertJsonPath('data.template', 'gallery_minimal')
            ->assertJsonPath('data.sections.0.key', 'featured_products')
            ->assertJsonPath('data.settings.featured_title', 'คัดมาให้คุณ');

        $layout = StoreLayoutSetting::getOrCreateForUser($seller->id)->fresh();
        $this->assertFalse($layout->sections_visibility['coupons']);
        $this->assertTrue($layout->sections_visibility['footer'], 'ส่วนที่แอปไม่ได้ส่งมาต้องคงค่าเดิม');

        $this->putJson('/api/v1/seller/storefront', ['template' => 'aliexpress'])->assertStatus(422);
        $this->putJson('/api/v1/seller/storefront', ['sections_order' => ['header', 'hack']])->assertStatus(422);

        // ผู้ซื้อทั่วไปเข้าไม่ได้
        Sanctum::actingAs($this->makeBuyer());
        $this->getJson('/api/v1/seller/storefront')->assertStatus(403);
    }
}
