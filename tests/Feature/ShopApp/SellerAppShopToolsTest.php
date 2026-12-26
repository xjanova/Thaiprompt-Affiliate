<?php

namespace Tests\Feature\ShopApp;

use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\OrderMessage;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 📱 หลังร้านในแอป (2026-12-23) — ต้องใช้ MySQL
 *
 * - แก้สต็อกเมนูอาหารไม่เขียนทับยอดที่เพิ่งขายไป (seller-3) · รูปร้านอาหาร (seller-9)
 * - ร้านใหม่ที่ต้องยืนยันตัวตนได้ข้อความ + ธงให้แอปพาไปยืนยัน (seller-2)
 * - ตัวเลขแชทของร้านนับเฉพาะข้อความลูกค้าที่ยังไม่อ่าน (seller-10)
 * - ขึ้นราคาร้านให้เท่าราคาออนไลน์เดิมต้องบันทึกจริง (seller-13) · ค่าส่งชิ้นถัดไป (seller-8)
 */
class SellerAppShopToolsTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private ?int $categoryId = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Storage::fake('public');
        Cache::flush();
        $this->setGpRate(10);
        FreshMarketSetting::clearCache();
    }

    // =====================================================
    // สต็อกเมนูร้านอาหาร
    // =====================================================

    public function test_food_listing_stock_edit_does_not_overwrite_sales_made_meanwhile(): void
    {
        [$owner, $shop] = $this->foodShop();
        $listing = $this->listing($shop, ['quantity_available' => 10]);
        Sanctum::actingAs($owner);

        // ร้านเปิดหน้าแก้เห็น 10 → ระหว่างนั้นลูกค้าสั่งไป 3
        FreshMarketListing::whereKey($listing->id)->update(['quantity_available' => 7]);

        $this->putJson("/api/v1/fresh-market/listings/{$listing->id}", [
            'title' => 'ข้าวผัดกุ้ง',
            'quantity_available' => 12,
            'expected_stock_quantity' => 10,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'STOCK_CHANGED')
            ->assertJsonPath('data.stock_quantity', 7);

        $listing->refresh();
        $this->assertSame(7, (int) $listing->quantity_available);
        $this->assertSame('ข้าวผัดกะเพรา', $listing->title, 'ชนกัน = ไม่บันทึกอะไรเลย');

        // ตรวจจำนวนแล้วบันทึกใหม่ด้วยค่าล่าสุด → ผ่าน
        $this->putJson("/api/v1/fresh-market/listings/{$listing->id}", ['quantity_available' => 9, 'expected_stock_quantity' => 7])
            ->assertOk()
            ->assertJsonPath('data.quantity_available', 9);
        $this->assertSame(9, (int) $listing->fresh()->quantity_available);
    }

    public function test_food_listing_edit_keeps_stock_when_the_seller_did_not_change_it_and_old_apps_still_work(): void
    {
        [$owner, $shop] = $this->foodShop();
        $listing = $this->listing($shop, ['quantity_available' => 7]);
        Sanctum::actingAs($owner);

        // จำนวนที่ส่ง = ที่เห็นตอนเปิดหน้า → ไม่แตะยอดที่ขายไปแล้ว แต่ช่องอื่นบันทึก
        $this->putJson("/api/v1/fresh-market/listings/{$listing->id}", [
            'title' => 'ข้าวผัดปู', 'quantity_available' => 10, 'expected_stock_quantity' => 10,
        ])->assertOk();
        $this->assertSame(7, (int) $listing->fresh()->quantity_available);
        $this->assertSame('ข้าวผัดปู', $listing->fresh()->title);

        // แอปรุ่นเก่าไม่ส่งค่าที่เห็นมา → ตั้งค่าตามเดิม
        $this->putJson("/api/v1/fresh-market/listings/{$listing->id}", ['quantity_available' => 12])->assertOk();
        $this->assertSame(12, (int) $listing->fresh()->quantity_available);

        // เพิ่งเปิดนับสต็อก (เดิมทำตามสั่ง) → ไม่มีค่าเดิมให้เทียบ ต้องบันทึกได้
        $made = $this->listing($shop, ['track_stock' => false, 'quantity_available' => 0]);
        $this->putJson("/api/v1/fresh-market/listings/{$made->id}", ['track_stock' => true, 'quantity_available' => 5, 'expected_stock_quantity' => 3])->assertOk();
        $this->assertSame(5, (int) $made->fresh()->quantity_available);
    }

    public function test_web_form_does_not_overwrite_sales_made_while_the_form_was_open(): void
    {
        [$owner, $shop] = $this->foodShop();
        $listing = $this->listing($shop, ['quantity_available' => 10]);
        $this->actingAs($owner);
        $edit = route('taladsod.listing.edit', $listing);
        $this->assertSame(['10', '10'], $this->stockFields($edit));

        // ระหว่างที่เปิดฟอร์มอยู่ ลูกค้าซื้อไป 7
        FreshMarketListing::whereKey($listing->id)->update(['quantity_available' => 3]);

        // แก้แค่รายละเอียด (จำนวนที่ส่ง = ที่เห็นตอนเปิดหน้า) → ยอดที่ขายไปต้องอยู่
        $this->from($edit)->put(route('taladsod.listing.update', $listing), $this->webForm([
            'description' => 'ใส่ไข่ดาวได้', 'quantity_available' => 10, 'expected_stock_quantity' => 10,
        ]))->assertRedirect(route('taladsod.seller.listings'))->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $listing->fresh()->quantity_available);
        $this->assertSame('ใส่ไข่ดาวได้', $listing->fresh()->description);

        // แก้จำนวนจากยอดเก่า → ไม่บันทึก บอกจำนวนตอนนี้ และค่าอื่นที่พิมพ์ไว้ยังอยู่
        $this->from($edit)->put(route('taladsod.listing.update', $listing), $this->webForm([
            'title' => 'ข้าวผัดปู', 'quantity_available' => 12, 'expected_stock_quantity' => 10,
        ]))->assertRedirect($edit)->assertSessionHas('error', 'สต็อกเปลี่ยนไปแล้ว (ตอนนี้เหลือ 3) จำนวนที่กรอกไว้ยังไม่ได้บันทึก กรุณากรอกจำนวนใหม่');
        $this->assertSame(3, (int) $listing->fresh()->quantity_available);
        $this->assertSame('ข้าวผัดกะเพรา', $listing->fresh()->title, 'ชนกัน = ไม่บันทึกอะไรเลย');

        // บอกใต้ช่องจำนวนค้างไว้ (ข้อความเด้งหายใน 3.5 วินาที)
        $html = $this->get($edit)->assertOk()->assertSee('ข้าวผัดปู')->assertSee('ตอนนี้เหลือ 3 · จำนวน 12 ที่กรอกไว้ยังไม่ได้บันทึก')->getContent();
        $this->assertSame(['3', '3'], $this->stockFields($html), 'ฟอร์มต้องแสดงและส่งจำนวนล่าสุด');

        // บันทึกครั้งที่สองด้วยค่าจากฟอร์มใหม่ → ผ่าน
        $this->put(route('taladsod.listing.update', $listing), $this->webForm([
            'title' => 'ข้าวผัดปู', 'quantity_available' => 15, 'expected_stock_quantity' => 3,
        ]))->assertRedirect(route('taladsod.seller.listings'));
        $this->assertSame(15, (int) $listing->fresh()->quantity_available);
    }

    public function test_web_form_keeps_a_sold_out_listing_sold_out_and_remembers_the_first_stock_seen(): void
    {
        [$owner, $shop] = $this->foodShop();
        $listing = $this->listing($shop, ['quantity_available' => 2]);
        $this->actingAs($owner);
        $edit = route('taladsod.listing.edit', $listing);
        FreshMarketListing::whereKey($listing->id)->update(['quantity_available' => 0, 'status' => 'sold_out']);

        // กรอกช่องอื่นผิด → ฟอร์มกลับมาพร้อมจำนวนที่ร้านเห็นตอนแรก (ไม่ใช่ยอดใหม่) จึงยังรู้ว่าร้านไม่ได้แก้จำนวน
        $this->from($edit)->put(route('taladsod.listing.update', $listing), $this->webForm([
            'title' => '', 'quantity_available' => 2, 'expected_stock_quantity' => 2,
        ]))->assertSessionHasErrors('title');
        $this->assertSame(['2', '2'], $this->stockFields($edit));

        $this->put(route('taladsod.listing.update', $listing), $this->webForm([
            'quantity_available' => 2, 'expected_stock_quantity' => 2, 'is_available' => 1,
        ]))->assertRedirect(route('taladsod.seller.listings'));
        $this->assertSame(0, (int) $listing->fresh()->quantity_available);
        $this->assertSame('sold_out', $listing->fresh()->status);

        // ฟอร์มที่เปิดค้างจากรุ่นก่อน (ไม่ส่งค่าที่เห็น) → ตั้งค่าตามเดิม
        $this->put(route('taladsod.listing.update', $listing), $this->webForm(['quantity_available' => 4]))
            ->assertRedirect(route('taladsod.seller.listings'));
        $this->assertSame(4, (int) $listing->fresh()->quantity_available);
        $this->assertSame('active', $listing->fresh()->status);
    }

    public function test_another_shop_cannot_edit_the_listing_stock(): void
    {
        [, $shop] = $this->foodShop();
        $listing = $this->listing($shop, ['quantity_available' => 7]);
        [$stranger] = $this->foodShop('ร้านคนอื่น');
        Sanctum::actingAs($stranger);

        $this->putJson("/api/v1/fresh-market/listings/{$listing->id}", ['quantity_available' => 1, 'expected_stock_quantity' => 7])->assertNotFound();
        $this->assertSame(7, (int) $listing->fresh()->quantity_available);
    }

    // =====================================================
    // รูปร้านอาหาร
    // =====================================================

    public function test_food_shop_photo_is_saved_and_the_old_file_is_removed_after_success(): void
    {
        [$owner, $shop] = $this->foodShop();
        $shop->update(['shop_image' => 'https://profile.line-scdn.net/abc']);
        Sanctum::actingAs($owner);

        $first = $this->postJson('/api/v1/fresh-market/seller/image', ['shop_image' => UploadedFile::fake()->image('shop.jpg', 1600, 1200)])
            ->assertOk()
            ->json('data.shop_image');

        $this->assertStringStartsWith('/storage/fresh-market/shops/', $first);
        $firstFile = substr($first, strlen('/storage/'));
        Storage::disk('public')->assertExists($firstFile);
        [$width] = getimagesizefromstring(Storage::disk('public')->get($firstFile));
        $this->assertSame(800, $width, 'ย่อรูปก่อนเก็บ');

        // เปลี่ยนรูป → ไฟล์เดิมถูกลบ เหลือไฟล์เดียว
        $second = $this->postJson('/api/v1/fresh-market/seller/image', ['shop_image' => UploadedFile::fake()->image('new.png', 300, 300)])
            ->assertOk()
            ->json('data.shop_image');
        Storage::disk('public')->assertMissing($firstFile);
        $this->assertCount(1, Storage::disk('public')->allFiles('fresh-market/shops'));
        $this->assertSame($second, $shop->fresh()->shop_image);
    }

    public function test_food_shop_photo_refuses_wrong_files_missing_shop_and_suspended_shop(): void
    {
        [$owner, $shop] = $this->foodShop();
        $shop->update(['shop_image' => '/storage/fresh-market/shops/old.webp']);
        Storage::disk('public')->put('fresh-market/shops/old.webp', 'x');
        Sanctum::actingAs($owner);

        $url = '/api/v1/fresh-market/seller/image';
        $this->postJson($url, [])->assertStatus(422)->assertJsonPath('message', 'กรุณาเลือกรูปร้าน');
        $this->postJson($url, ['shop_image' => UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')])->assertStatus(422);
        $this->postJson($url, ['shop_image' => UploadedFile::fake()->image('big.jpg')->size(6000)])
            ->assertStatus(422)
            ->assertJsonPath('message', 'รูปร้านต้องไม่เกิน 5MB');

        // ยังใช้รูปเดิม ไฟล์เดิมไม่หาย
        $this->assertSame('/storage/fresh-market/shops/old.webp', $shop->fresh()->shop_image);
        Storage::disk('public')->assertExists('fresh-market/shops/old.webp');

        $shop->update(['is_suspended' => true]);
        $this->postJson($url, ['shop_image' => UploadedFile::fake()->image('a.jpg')])->assertStatus(403)->assertJsonPath('code', 'SELLER_SUSPENDED');

        Sanctum::actingAs(User::factory()->create());
        $this->postJson($url, ['shop_image' => UploadedFile::fake()->image('a.jpg')])->assertStatus(403)->assertJsonPath('code', 'NOT_SELLER');
    }

    // =====================================================
    // ร้านใหม่ที่แอดมินยังไม่ยืนยัน (ตลาดไทยพร้อมไม่ต้องยืนยันตัวตนก่อนขาย)
    // =====================================================

    public function test_new_food_shop_waits_for_the_admin_and_is_never_told_to_verify_identity(): void
    {
        config(['ekyc.enforce' => true]);
        [$owner, $shop] = $this->foodShop();
        $shop->update(['is_verified' => false]);
        Sanctum::actingAs($owner->fresh());

        foreach (['/api/v1/fresh-market/seller/profile', '/api/v1/fresh-market/seller/dashboard'] as $url) {
            $res = $this->getJson($url)->assertOk()
                ->assertJsonPath('data.is_visible_to_buyers', false)
                ->assertJsonPath('data.kyc_required', false);
            $message = (string) $res->json('data.status_message');
            $this->assertStringContainsString('รอแอดมินยืนยัน', $message);
            $this->assertStringNotContainsString('ยืนยันตัวตน', $message);
        }
    }

    // =====================================================
    // ตัวเลขแชทของร้าน
    // =====================================================

    public function test_seller_chat_badge_counts_only_unread_customer_messages(): void
    {
        [$seller, $store] = $this->readySeller();
        $product = $this->makeProduct($seller, $store);
        $buyer = $this->makeBuyer();
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['payment_status' => 'paid', 'status' => 'processing']);
        Sanctum::actingAs($seller);

        OrderMessage::send($order, $buyer->id, 'customer', 'ส่งวันไหนคะ');
        $this->getJson('/api/v1/seller/orders')->assertOk()
            ->assertJsonPath('data.counts.unread_chat', 1)
            ->assertJsonPath('data.orders.0.unread_messages', 1);

        // ร้านอ่านและตอบแล้ว แต่ลูกค้ายังไม่เปิดอ่าน → ร้านไม่มีงานค้าง (ธงรวมสองฝั่งยังเป็น true ตามเดิม)
        OrderMessage::where('order_id', $order->id)->update(['is_read' => true, 'read_at' => now()]);
        OrderMessage::send($order->fresh(), $seller->id, 'seller', 'ส่งพรุ่งนี้ครับ');
        $this->assertTrue((bool) $order->fresh()->has_unread_messages);
        $this->getJson('/api/v1/seller/orders')->assertOk()
            ->assertJsonPath('data.counts.unread_chat', 0)
            ->assertJsonPath('data.orders.0.unread_messages', 0);
        $this->getJson('/api/v1/seller/orders?status=unread_chat')->assertOk()->assertJsonCount(0, 'data.orders');
    }

    // =====================================================
    // ราคาร้าน + ค่าส่งชิ้นถัดไป
    // =====================================================

    public function test_raising_store_price_to_the_current_online_price_is_saved_when_store_price_is_sent(): void
    {
        [$seller, $store] = $this->readySeller();
        $category = $this->makeCategory();
        Sanctum::actingAs($seller);

        $body = ['name' => 'แก้วน้ำ', 'category_id' => $category->id, 'price' => 100, 'store_price' => 100, 'stock_quantity' => 5, 'shipping_method' => 'flat_rate', 'shipping_fee' => 40, 'shipping_fee_additional' => 10];
        $created = $this->postJson('/api/v1/seller/products', $body)->assertCreated();
        $id = (int) $created->json('data.id');
        $online = (float) Product::findOrFail($id)->price;
        $this->assertGreaterThan(100, $online, 'GP 10% → ราคาออนไลน์ต้องสูงกว่าราคาร้าน');
        $created->assertJsonPath('data.shipping_fee_additional', 10);

        $this->putJson("/api/v1/seller/products/{$id}", ['price' => $online, 'store_price' => $online] + $body)->assertOk();
        $this->assertSame($online, (float) Product::findOrFail($id)->store_price);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * @return array{0: User, 1: VendorStore}
     */
    private function readySeller(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return [$seller->fresh(), $this->endFreeGpMonth($store)];
    }

    /**
     * @return array{0: User, 1: FreshMarketSeller}
     */
    private function foodShop(string $name = 'ร้านทดสอบ'): array
    {
        $owner = User::factory()->create();
        Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        $shop = FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => $name, 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => 13.75, 'longitude' => 100.5, 'is_active' => true, 'is_suspended' => false,
            'is_verified' => true, 'is_open' => true, 'subscription_type' => 'free',
        ]);

        return [$owner, $shop->fresh()];
    }

    /** ข้อมูลที่ฟอร์มแก้สินค้าบนเว็บส่ง @return array<string, mixed> */
    private function webForm(array $overrides = []): array
    {
        $this->categoryId ??= FreshMarketCategory::create(['name' => 'อาหารตามสั่ง', 'slug' => 'made-to-order-test', 'is_active' => true])->id;

        return array_merge([
            'title' => 'ข้าวผัดกะเพรา', 'category_id' => $this->categoryId, 'price' => 50, 'unit' => 'จาน', 'track_stock' => 1,
        ], $overrides);
    }

    /**
     * ค่าในช่องจำนวน และค่าที่ฟอร์มจำว่าเห็นตอนเปิดหน้า
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function stockFields(string $urlOrHtml): array
    {
        $html = str_starts_with($urlOrHtml, 'http') ? (string) $this->get($urlOrHtml)->assertOk()->getContent() : $urlOrHtml;

        return array_map(function (string $name) use ($html) {
            return preg_match('/<input[^>]*name="'.$name.'"[^>]*\svalue="([^"]*)"/s', $html, $m) ? $m[1] : null;
        }, ['quantity_available', 'expected_stock_quantity']);
    }

    private function listing(FreshMarketSeller $shop, array $overrides = []): FreshMarketListing
    {
        return FreshMarketListing::create(array_merge([
            'seller_id' => $shop->id, 'title' => 'ข้าวผัดกะเพรา', 'price' => 50, 'unit' => 'จาน',
            'quantity_available' => 10, 'track_stock' => true, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ], $overrides));
    }
}
