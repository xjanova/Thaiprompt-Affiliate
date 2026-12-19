<?php

namespace Tests\Feature\AuditFixes;

use App\Models\NewProductPromotion;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StoreLayoutSetting;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * audit ร้านค้า/สินค้าของผู้ขาย (2026-12-18) — ต้องใช้ MySQL (RefreshDatabase)
 *
 * 1. หน้าปรับแต่งร้าน: ลบ/รีเซ็ตรูปได้เฉพาะไฟล์ในโฟลเดอร์ที่ร้านอัปโหลดเอง (เดิมลบไฟล์ของคนอื่นบนดิสก์ public ได้)
 * 2. หน้ารายละเอียดสินค้าสาธารณะ: สินค้าที่ถูกระงับ/ปิดขาย = 404 สำหรับบุคคลทั่วไป · เจ้าของ/แอดมินยังดูตัวอย่างได้
 * 3. แก้ไขสินค้า/ปรับสต็อก (เว็บ + แอป): ไม่เขียนทับสต็อกที่ขายไประหว่างเปิดฟอร์ม
 * 4. ลบสินค้าบนเว็บ (soft delete) ไม่ลบไฟล์รูป
 * 5. สินค้าใหม่ผูกกับ "ร้านปัจจุบัน" (แถวล่าสุด) ไม่ใช่แถวร้านเก่าสุด
 * 6. ฟอร์มสินค้าบนเว็บมีเพดานราคาเท่ากับ API แอป
 * 7. ขอโปรโมทสินค้าใหม่: สินค้าที่ปิดขาย/ถูกระงับ ขอไม่ได้
 */
class SellerStoreCatalogueFixesTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Storage::fake('public');
        Cache::flush();
        $this->setGpRate(10);

        [$this->seller, $this->store] = $this->readySeller();
    }

    /**
     * ผู้ขายที่ผ่าน KYC + ร้านเปิดอยู่ + แพ็กเกจ active (ผ่านด่าน role:seller → kyc.verified → has.vendor.store)
     *
     * @return array{0: User, 1: VendorStore}
     */
    private function readySeller(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return [$seller->fresh(), $store];
    }

    /**
     * ค่าที่ฟอร์มแก้ไขสินค้าบนเว็บส่งมา (ช่องบังคับครบ)
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function editForm(Product $product, array $overrides = []): array
    {
        return array_merge([
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => 100,
            'stock_quantity' => 10,
            'track_inventory' => '1',
            'shipping_method' => 'free',
        ], $overrides);
    }

    // =====================================================
    // 1. หน้าปรับแต่งร้าน — ลบไฟล์ได้เฉพาะของตัวเอง
    // =====================================================

    public function test_seller_can_only_delete_slider_files_in_own_folder(): void
    {
        $id = $this->seller->id;
        $disk = Storage::disk('public');

        $own = "stores/sliders/{$id}/own.webp";
        // โฟลเดอร์ของผู้ใช้อื่นที่เลข id ขึ้นต้นเหมือนกัน (เช่น 5 กับ 51) — เดิม str_contains ปล่อยผ่าน
        $otherSeller = "stores/sliders/{$id}1/a.webp";
        $disk->put('products/x.webp', 'product');
        $disk->put($otherSeller, 'other');
        $disk->put($own, 'own');

        $this->actingAs($this->seller);

        $this->deleteJson(route('seller.store.layout.delete-slider-image'), [
            'path' => "stores/sliders/{$id}/../../products/x.webp",
        ])->assertStatus(403)->assertJsonPath('success', false);
        $disk->assertExists('products/x.webp');

        $this->deleteJson(route('seller.store.layout.delete-slider-image'), ['path' => $otherSeller])
            ->assertStatus(403);
        $disk->assertExists($otherSeller);

        $this->deleteJson(route('seller.store.layout.delete-slider-image'), ['path' => 'products/x.webp'])
            ->assertStatus(403);
        $disk->assertExists('products/x.webp');

        // รูปสไลด์ของตัวเองยังลบได้ตามเดิม
        $this->deleteJson(route('seller.store.layout.delete-slider-image'), ['path' => $own])
            ->assertOk()
            ->assertJsonPath('success', true);
        $disk->assertMissing($own);
    }

    public function test_slider_save_rejects_foreign_paths_and_reset_only_deletes_own_files(): void
    {
        $id = $this->seller->id;
        $disk = Storage::disk('public');

        $own = "stores/sliders/{$id}/own.webp";
        $disk->put('products/x.webp', 'product');
        $disk->put('products/y.webp', 'product');
        $disk->put($own, 'own');

        $this->actingAs($this->seller);

        // path ของไฟล์ที่ไม่ได้อัปโหลดผ่านหน้านี้ → ไม่รับ
        $this->postJson(route('seller.store.layout.save-slider'), [
            'slider_enabled' => true,
            'slider_images' => [['image' => 'products/x.webp', 'title' => 'สไลด์']],
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->postJson(route('seller.store.layout.reset'))->assertOk();
        $disk->assertExists('products/x.webp');

        // รูปที่อัปโหลดเอง + URL เต็ม ยังบันทึกได้ตามเดิม
        $this->postJson(route('seller.store.layout.save-slider'), [
            'slider_enabled' => true,
            'slider_images' => [
                ['image' => $own, 'title' => 'ของร้าน'],
                ['image' => 'https://example.com/banner.jpg', 'title' => 'ลิงก์ภายนอก'],
            ],
        ])->assertOk()->assertJsonPath('success', true);

        // ข้อมูลเก่าที่มี path ของคนอื่นค้างอยู่ (บันทึกไว้ก่อนแก้) → reset ต้องไม่ลบไฟล์นั้น
        $layout = StoreLayoutSetting::getOrCreateForUser($id);
        $layout->forceFill([
            'header_image' => 'products/y.webp',
            'slider_images' => [
                ['image' => 'products/x.webp'],
                ['image' => "stores/sliders/{$id}/../../products/y.webp"],
                ['image' => $own],
            ],
        ])->save();

        $this->postJson(route('seller.store.layout.reset'))->assertOk()->assertJsonPath('success', true);

        $disk->assertExists('products/x.webp');
        $disk->assertExists('products/y.webp');
        $disk->assertMissing($own);
    }

    // =====================================================
    // 2. หน้ารายละเอียดสินค้าสาธารณะ
    // =====================================================

    public function test_blocked_and_inactive_products_are_hidden_from_public_product_pages(): void
    {
        $suffix = Str::lower(Str::random(6));
        $normal = $this->makeProduct($this->seller, $this->store, ['name' => 'CATFIXNORMAL'.$suffix, 'slug' => 'catfix-normal-'.$suffix]);
        $blocked = $this->makeProduct($this->seller, $this->store, ['name' => 'CATFIXBLOCKED'.$suffix, 'slug' => 'catfix-blocked-'.$suffix, 'is_blocked' => true]);
        $inactive = $this->makeProduct($this->seller, $this->store, ['name' => 'CATFIXINACTIVE'.$suffix, 'slug' => 'catfix-inactive-'.$suffix, 'is_active' => false]);

        $storeProduct = fn (Product $product) => route('store.product', [
            'storeSlug' => $this->store->store_slug,
            'productSlug' => $product->slug,
        ]);

        // ผู้เยี่ยมชม
        $this->get(route('shop.show', $normal->slug))->assertOk();
        $this->get($storeProduct($normal))->assertOk();

        foreach ([$blocked, $inactive] as $hidden) {
            $this->get(route('shop.show', $hidden->slug))->assertNotFound();
            $this->get(route('shop.show', $hidden->id))->assertNotFound();
            $this->get($storeProduct($hidden))->assertNotFound();
        }

        // หน้าร้าน: รายการสินค้าไม่มีสินค้าที่ถูกระงับ/ปิดขาย
        $this->get(route('store.show', $this->store->store_slug))
            ->assertOk()
            ->assertSee($normal->name)
            ->assertDontSee($blocked->name)
            ->assertDontSee($inactive->name);

        // สมาชิกคนอื่นที่ล็อกอิน = เหมือนผู้เยี่ยมชม
        $this->actingAs($this->makeBuyer(0));
        $this->get(route('shop.show', $blocked->slug))->assertNotFound();
        $this->get($storeProduct($inactive))->assertNotFound();

        // เจ้าของสินค้ายังเปิดดูตัวอย่างได้
        $this->actingAs($this->seller);
        $this->get(route('shop.show', $blocked->slug))->assertOk();
        $this->get(route('shop.show', $inactive->slug))->assertOk();
        $this->get($storeProduct($inactive))->assertOk();

        // แอดมินเปิดดูได้
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin->fresh());
        $this->get(route('shop.show', $blocked->slug))->assertOk();
    }

    // =====================================================
    // 3. กันเขียนทับสต็อก
    // =====================================================

    public function test_web_edit_does_not_write_stock_back_when_seller_did_not_change_it(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);

        // ผู้ขายเปิดฟอร์มเห็น 10 → ระหว่างนั้นขายไป 3
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);

        $this->actingAs($this->seller)
            ->put(route('seller.products.update', $product->id), $this->editForm($product, [
                'price' => 150,
                'stock_quantity' => 10,
                'original_stock_quantity' => 10,
            ]))
            ->assertRedirect(route('seller.products.index'))
            ->assertSessionHas('success');

        $fresh = $product->fresh();
        $this->assertSame(7, (int) $fresh->stock_quantity, 'ห้ามเขียนสต็อกเดิมทับยอดที่ขายไปแล้ว');
        $this->assertEquals(150.0, (float) $fresh->store_price, 'ช่องอื่นต้องบันทึกตามปกติ');
    }

    public function test_web_edit_refuses_a_stock_change_based_on_a_stale_value(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);

        $this->actingAs($this->seller)
            ->from(route('seller.products.edit', $product->id))
            ->put(route('seller.products.update', $product->id), $this->editForm($product, [
                'price' => 150,
                'stock_quantity' => 20,
                'original_stock_quantity' => 10,
            ]))
            ->assertRedirect(route('seller.products.edit', $product->id))
            ->assertSessionHas('error');

        $fresh = $product->fresh();
        $this->assertSame(7, (int) $fresh->stock_quantity);
        $this->assertEquals(100.0, (float) $fresh->price, 'ถูกปฏิเสธแล้วต้องไม่บันทึกช่องอื่น');

        // โหลดหน้าใหม่ (ค่าเดิม = 7) แล้วตั้งสต็อก → บันทึกได้
        $this->actingAs($this->seller)
            ->put(route('seller.products.update', $product->id), $this->editForm($product, [
                'stock_quantity' => 20,
                'original_stock_quantity' => 7,
            ]))
            ->assertSessionHas('success');

        $this->assertSame(20, (int) $product->fresh()->stock_quantity);
    }

    public function test_web_edit_without_original_stock_keeps_the_old_behaviour(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['stock_quantity' => 10]);
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);

        $this->actingAs($this->seller)
            ->put(route('seller.products.update', $product->id), $this->editForm($product, ['stock_quantity' => 0]))
            ->assertSessionHas('success');

        $fresh = $product->fresh();
        $this->assertSame(0, (int) $fresh->stock_quantity);
        $this->assertSame('out_of_stock', $fresh->stock_status);
    }

    public function test_web_stock_endpoint_refuses_a_stale_expected_value(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['stock_quantity' => 10]);
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);

        $this->actingAs($this->seller);

        $this->putJson(route('seller.products.update-stock', $product->id), [
            'stock_quantity' => 15,
            'expected_stock_quantity' => 10,
        ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('stock_quantity', 7);
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);

        // ไม่ส่งค่าเดิมมา = ตั้งสต็อกตามเดิม
        $this->putJson(route('seller.products.update-stock', $product->id), ['stock_quantity' => 4])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(4, (int) $product->fresh()->stock_quantity);
    }

    public function test_app_edit_respects_expected_stock_quantity(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);
        Sanctum::actingAs($this->seller);

        $form = fn (array $overrides) => array_merge([
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => 100,
            'stock_quantity' => 10,
            'shipping_method' => 'free',
        ], $overrides);

        // ไม่ได้แก้สต็อก (ค่าที่ส่ง = ค่าที่เห็นตอนเปิดหน้า) → ไม่เขียนสต็อก แต่บันทึกช่องอื่น
        $this->putJson("/api/v1/seller/products/{$product->id}", $form(['price' => 150, 'expected_stock_quantity' => 10]))
            ->assertOk();
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);
        $this->assertEquals(150.0, (float) $product->fresh()->store_price); // ราคาที่กรอก = ราคาร้าน

        // แก้สต็อกจากค่าที่ค้าง → 409 ไม่บันทึกอะไร
        $this->putJson("/api/v1/seller/products/{$product->id}", $form(['price' => 175, 'stock_quantity' => 20, 'expected_stock_quantity' => 10]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'STOCK_CHANGED')
            ->assertJsonPath('data.stock_quantity', 7);
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);
        $this->assertEquals(150.0, (float) $product->fresh()->store_price); // ราคาที่กรอก = ราคาร้าน

        // แอปรุ่นเก่าไม่ส่งค่าเดิม → เขียนสต็อกตามเดิม
        $this->putJson("/api/v1/seller/products/{$product->id}", $form(['price' => 150, 'stock_quantity' => 12]))
            ->assertOk();
        $this->assertSame(12, (int) $product->fresh()->stock_quantity);
    }

    // =====================================================
    // 4. ลบสินค้าบนเว็บ ไม่ลบไฟล์รูป
    // =====================================================

    public function test_web_delete_soft_deletes_the_product_and_keeps_image_files(): void
    {
        $disk = Storage::disk('public');
        $disk->put('products/main-keep.webp', 'main');
        $disk->put('products/gallery-keep.webp', 'gallery');

        $product = $this->makeProduct($this->seller, $this->store, ['main_image_url' => 'products/main-keep.webp']);
        ProductImage::create([
            'product_id' => $product->id,
            'image_url' => 'products/gallery-keep.webp',
            'sort_order' => 1,
        ]);

        $this->actingAs($this->seller)
            ->delete(route('seller.products.destroy', $product->id))
            ->assertRedirect(route('seller.products.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $disk->assertExists('products/main-keep.webp');
        $disk->assertExists('products/gallery-keep.webp');
    }

    // =====================================================
    // 5. สินค้าใหม่ผูกกับร้านปัจจุบัน (แถวล่าสุด)
    // =====================================================

    public function test_new_products_bind_to_the_current_store_not_the_oldest_row(): void
    {
        // แถวร้านเก่าที่ปิดไปแล้ว + ร้านใหม่ที่เปิดใช้งานอยู่ (ด่านผู้ขายใช้แถวล่าสุด)
        $this->store->forceFill(['status' => 'closed', 'is_active' => false])->save();
        $newer = VendorStore::create([
            'user_id' => $this->seller->id,
            'store_name' => 'ร้านใหม่ '.$this->seller->id,
            'store_slug' => 'catfix-newer-'.$this->seller->id.'-'.Str::lower(Str::random(4)),
            'store_phone' => '0812345678',
            'store_address' => '1 ถนนสีลม',
            'status' => 'active',
            'is_active' => true,
            'subscription_status' => 'active',
        ]);
        $this->assertSame($newer->id, VendorStore::currentFor($this->seller)->id);

        $category = $this->makeCategory();

        // เว็บ
        $this->actingAs($this->seller)->post(route('seller.products.store'), [
            'name' => 'สินค้าร้านใหม่ เว็บ',
            'category_id' => $category->id,
            'price' => 199,
            'stock_quantity' => 5,
            'track_inventory' => '1',
            'shipping_method' => 'free',
        ])->assertRedirect(route('seller.products.index'))->assertSessionHas('success');

        $web = Product::where('name', 'สินค้าร้านใหม่ เว็บ')->firstOrFail();
        $this->assertSame($newer->id, (int) $web->store_id);

        // แอป
        Sanctum::actingAs($this->seller);
        $response = $this->postJson('/api/v1/seller/products', [
            'name' => 'สินค้าร้านใหม่ แอป',
            'category_id' => $category->id,
            'price' => 199,
            'stock_quantity' => 5,
            'shipping_method' => 'store_default',
        ])->assertCreated();

        $this->assertSame($newer->id, (int) Product::findOrFail($response->json('data.id'))->store_id);
    }

    // =====================================================
    // 6. เพดานราคาในฟอร์มเว็บ
    // =====================================================

    public function test_web_create_rejects_an_absurd_price(): void
    {
        $category = $this->makeCategory();

        $this->actingAs($this->seller)->post(route('seller.products.store'), [
            'name' => 'สินค้าราคาเกินจริง',
            'category_id' => $category->id,
            'price' => 99999999999,
            'stock_quantity' => 5,
            'shipping_method' => 'free',
        ])->assertSessionHasErrors('price');

        $this->assertFalse(Product::where('name', 'สินค้าราคาเกินจริง')->exists());
    }

    // =====================================================
    // 7. ขอโปรโมทสินค้าใหม่
    // =====================================================

    public function test_inactive_or_blocked_product_cannot_request_new_product_promotion(): void
    {
        $inactive = $this->makeProduct($this->seller, $this->store, ['is_active' => false]);
        $blocked = $this->makeProduct($this->seller, $this->store, ['is_blocked' => true]);

        $this->actingAs($this->seller);

        foreach ([$inactive, $blocked] as $product) {
            $this->from(route('seller.marketing.select-product'))
                ->post(route('seller.marketing.promote', $product->id))
                ->assertRedirect(route('seller.marketing.select-product'))
                ->assertSessionHas('error');

            $this->assertFalse((bool) $product->fresh()->is_promotion_locked);
        }

        $this->assertSame(0, NewProductPromotion::count());
    }
}
