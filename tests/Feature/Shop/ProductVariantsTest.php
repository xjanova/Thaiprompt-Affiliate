<?php

namespace Tests\Feature\Shop;

use App\Models\MlmProductPv;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingCart;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\ProductVariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ระบบตัวเลือกสินค้า (สี / ขนาด) — 2026-12-20 · ต้องใช้ MySQL (RefreshDatabase)
 *
 * - ร้านตั้งตัวเลือกในฟอร์มสินค้าบนเว็บ → แถวตัวเลือก (สินค้าลูก) มีราคา/สต็อก/SKU ของตัวเอง ซ่อนจากรายการ
 * - สินค้าหลักซื้อตรงไม่ได้ ต้องเลือกตัวเลือก · แถวตัวเลือกซื้อได้ตามสถานะสินค้าหลัก
 * - หน้าสินค้าแสดงปุ่มตัวเลือก · ตะกร้าเก็บ id ของตัวเลือก · ตัดสต็อกที่ตัวเลือก + สต็อกรวมของสินค้าหลักตาม
 */
class ProductVariantsTest extends TestCase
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

        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->seller = $seller->fresh();
        $this->store = $store;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function variantsJson(array $rows, ?array $options = null): string
    {
        return json_encode([
            'enabled' => true,
            'options' => $options ?? [
                ['name' => 'สี', 'values' => ['แดง', 'ดำ']],
                ['name' => 'ขนาด', 'values' => ['S', 'M']],
            ],
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE);
    }

    private function createWithOptions(string $name = 'เสื้อยืดทดสอบ'): Product
    {
        $category = $this->makeCategory();

        $this->actingAs($this->seller)->post(route('seller.products.store'), [
            'name' => $name,
            'category_id' => $category->id,
            'price' => 199,
            'stock_quantity' => 0,
            'track_inventory' => '1',
            'shipping_method' => 'free',
            'variants_json' => $this->variantsJson([
                ['values' => ['แดง', 'S'], 'price' => 199, 'stock' => 5, 'sku' => '', 'active' => true],
                ['values' => ['แดง', 'M'], 'price' => 219, 'stock' => 3, 'sku' => 'TEE-RED-M', 'active' => true],
                ['values' => ['ดำ', 'S'], 'price' => 189, 'stock' => 0, 'sku' => '', 'active' => true],
                ['values' => ['ดำ', 'M'], 'price' => 150, 'stock' => 9, 'sku' => '', 'active' => false],
            ]),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect(route('seller.products.index'))->assertSessionHas('success');

        return Product::where('name', $name)->whereNull('parent_product_id')->firstOrFail();
    }

    private function child(Product $parent, string $label): Product
    {
        return Product::where('parent_product_id', $parent->id)->where('variant_label', $label)->firstOrFail();
    }

    public function test_seller_creates_a_product_with_options_on_the_web(): void
    {
        $parent = $this->createWithOptions();

        $this->assertTrue($parent->hasVariantOptions());
        $this->assertTrue((bool) $parent->has_variants);
        $this->assertSame(['สี', 'ขนาด'], collect($parent->variant_options)->pluck('name')->all());

        $children = Product::where('parent_product_id', $parent->id)->orderBy('variant_sort')->get();
        $this->assertCount(4, $children);
        $this->assertSame(['แดง / S', 'แดง / M', 'ดำ / S', 'ดำ / M'], $children->pluck('variant_label')->all());

        $redM = $this->child($parent, 'แดง / M');
        $this->assertSame('เสื้อยืดทดสอบ (แดง / M)', $redM->name);
        $this->assertSame(['แดง', 'M'], $redM->variant_values);
        $this->assertEquals(219.0, (float) $redM->store_price);
        $this->assertGreaterThanOrEqual(219.0, (float) $redM->price, 'ราคาออนไลน์ = ราคาร้าน + GP');
        $this->assertSame(3, (int) $redM->stock_quantity);
        $this->assertSame('TEE-RED-M', $redM->sku);
        $this->assertTrue((bool) $redM->is_hidden, 'แถวตัวเลือกต้องไม่โผล่ในรายการสินค้า');
        $this->assertSame($parent->store_id, $redM->store_id);
        $this->assertSame($parent->category_id, $redM->category_id);
        $this->assertSame((int) $this->seller->id, (int) $redM->seller_id);
        $this->assertNotEmpty($this->child($parent, 'แดง / S')->sku, 'ว่าง = สร้าง SKU ให้');
        $this->assertFalse((bool) $this->child($parent, 'ดำ / M')->is_active);

        // สินค้าหลัก: สต็อก = ผลรวมแบบที่เปิดขาย (5 + 3 + 0) · ราคาร้าน = ต่ำสุดของแบบที่เปิดขาย
        $this->assertSame(8, (int) $parent->stock_quantity);
        $this->assertEquals(189.0, (float) $parent->store_price);

        // หน้ารายการสินค้าของร้าน: ไม่แสดงแถวตัวเลือกแยก
        $this->actingAs($this->seller)->get(route('seller.products.index'))
            ->assertOk()
            ->assertSee('มีตัวเลือก สี / ขนาด')
            ->assertDontSee('เสื้อยืดทดสอบ (แดง / M)');

        // หน้าแก้ไขแถวตัวเลือก → ไปหน้าสินค้าหลัก
        $this->actingAs($this->seller)->get(route('seller.products.edit', $redM->id))
            ->assertRedirect(route('seller.products.edit', $parent->id));
        $this->actingAs($this->seller)->get(route('seller.products.edit', $parent->id))
            ->assertOk()
            ->assertSee('variants_json', false)
            ->assertSee('TEE-RED-M');
    }

    public function test_web_form_rejects_bad_option_data(): void
    {
        $category = $this->makeCategory();
        $base = [
            'name' => 'สินค้าตัวเลือกผิด',
            'category_id' => $category->id,
            'price' => 100,
            'stock_quantity' => 0,
            'shipping_method' => 'free',
        ];

        // ค่าซ้ำในกลุ่ม
        $this->actingAs($this->seller)->post(route('seller.products.store'), $base + [
            'variants_json' => $this->variantsJson([], [['name' => 'สี', 'values' => ['แดง', 'แดง']]]),
        ])->assertSessionHasErrors('variants');

        // ปิดขายทุกแบบ
        $this->actingAs($this->seller)->post(route('seller.products.store'), $base + [
            'variants_json' => $this->variantsJson([['values' => ['แดง'], 'price' => 100, 'stock' => 1, 'active' => false]], [['name' => 'สี', 'values' => ['แดง']]]),
        ])->assertSessionHasErrors('variants');

        // ราคา 0
        $this->actingAs($this->seller)->post(route('seller.products.store'), $base + [
            'variants_json' => $this->variantsJson([['values' => ['แดง'], 'price' => 0, 'stock' => 1, 'active' => true]], [['name' => 'สี', 'values' => ['แดง']]]),
        ])->assertSessionHasErrors('variants');

        // เกิน 2 กลุ่ม
        $this->actingAs($this->seller)->post(route('seller.products.store'), $base + [
            'variants_json' => $this->variantsJson([], [
                ['name' => 'สี', 'values' => ['แดง']],
                ['name' => 'ขนาด', 'values' => ['S']],
                ['name' => 'ลาย', 'values' => ['ทาง']],
            ]),
        ])->assertSessionHasErrors('variants');

        $this->assertFalse(Product::where('name', 'like', 'สินค้าตัวเลือกผิด%')->exists(), 'ข้อมูลผิด = ไม่บันทึกอะไรเลย');
    }

    public function test_editing_options_keeps_sold_stock_and_removes_dropped_combinations(): void
    {
        $parent = $this->createWithOptions();
        $redS = $this->child($parent, 'แดง / S');
        // ขายไป 2 ชิ้นระหว่างที่ร้านเปิดฟอร์มค้างไว้ (ฟอร์มยังเห็น 5)
        Product::whereKey($redS->id)->update(['stock_quantity' => 3]);

        $this->actingAs($this->seller)->put(route('seller.products.update', $parent->id), [
            'name' => 'เสื้อยืดทดสอบ ใหม่',
            'category_id' => $parent->category_id,
            'price' => 199,
            'stock_quantity' => 8,
            'track_inventory' => '1',
            'shipping_method' => 'free',
            // เอาสีดำออก เพิ่มไซส์ L · แดง/S ไม่ได้แก้สต็อก (5 = ค่าตอนเปิดฟอร์ม)
            'variants_json' => $this->variantsJson([
                ['values' => ['แดง', 'S'], 'price' => 209, 'stock' => 5, 'orig_stock' => 5, 'active' => true],
                ['values' => ['แดง', 'M'], 'price' => 219, 'stock' => 3, 'orig_stock' => 3, 'sku' => 'TEE-RED-M', 'active' => true],
                ['values' => ['แดง', 'L'], 'price' => 229, 'stock' => 4, 'active' => true],
            ], [['name' => 'สี', 'values' => ['แดง']], ['name' => 'ขนาด', 'values' => ['S', 'M', 'L']]]),
        ])->assertRedirect(route('seller.products.index'))->assertSessionHas('success');

        $fresh = $redS->fresh();
        $this->assertSame(3, (int) $fresh->stock_quantity, 'ห้ามเขียนสต็อกเดิมทับยอดที่ขายไปแล้ว');
        $this->assertEquals(209.0, (float) $fresh->store_price);
        $this->assertSame('เสื้อยืดทดสอบ ใหม่ (แดง / S)', $fresh->name, 'ชื่อใหม่ของสินค้าหลักส่งต่อถึงตัวเลือก');
        $this->assertSame($redS->id, $fresh->id, 'แบบเดิมใช้แถวเดิม (ออเดอร์เก่ายังอ้างอิงได้)');

        $this->assertSame(3, Product::where('parent_product_id', $parent->id)->count());
        $this->assertSame(2, Product::onlyTrashed()->where('parent_product_id', $parent->id)->count(), 'สีดำถูกลบแบบกู้คืนได้');
        $this->assertSame(10, (int) $parent->fresh()->stock_quantity, '3 + 3 + 4');

        // ปิดใช้ตัวเลือก → สินค้าหลักกลับมาขายตรง
        $this->actingAs($this->seller)->put(route('seller.products.update', $parent->id), [
            'name' => 'เสื้อยืดทดสอบ ใหม่',
            'category_id' => $parent->category_id,
            'price' => 199,
            'stock_quantity' => 12,
            'track_inventory' => '1',
            'shipping_method' => 'free',
            'variants_json' => json_encode(['enabled' => false]),
        ])->assertSessionHas('success');

        $parent->refresh();
        $this->assertFalse($parent->hasVariantOptions());
        $this->assertSame(0, Product::where('parent_product_id', $parent->id)->count());
        $this->assertSame(12, (int) $parent->stock_quantity);
        $this->assertNull($parent->purchaseBlockReason());
    }

    public function test_purchase_rules_for_parent_and_variants(): void
    {
        $parent = $this->createWithOptions();
        $redS = $this->child($parent, 'แดง / S');
        $blackM = $this->child($parent, 'ดำ / M');

        $this->assertSame('กรุณาเลือกตัวเลือกสินค้า', $parent->purchaseBlockReason());
        $this->assertNull($redS->purchaseBlockReason(), 'แถวตัวเลือกซ่อนอยู่ แต่ซื้อได้ตามสถานะสินค้าหลัก');
        $this->assertSame('ตัวเลือกนี้ปิดการขายแล้ว', $blackM->purchaseBlockReason());

        // สินค้าหลักถูกปิดขาย/ถูกระงับ → ทุกตัวเลือกซื้อไม่ได้
        Product::whereKey($parent->id)->update(['is_active' => false]);
        $this->assertSame('สินค้านี้ปิดการขายแล้ว', $redS->fresh()->purchaseBlockReason());
        Product::whereKey($parent->id)->update(['is_active' => true, 'is_blocked' => true]);
        $this->assertSame('สินค้านี้ถูกระงับการขาย', $redS->fresh()->purchaseBlockReason());
    }

    public function test_product_page_shows_options_and_cart_takes_the_chosen_variant(): void
    {
        $parent = $this->createWithOptions();
        $redM = $this->child($parent, 'แดง / M');
        $blackS = $this->child($parent, 'ดำ / S');
        $buyer = $this->makeBuyer();

        $this->actingAs($buyer)->get(route('shop.show', $parent->slug))
            ->assertOk()
            ->assertSee('data-tour="order.product.options"', false)
            ->assertSee('เลือก')
            ->assertSee('ขนาด');

        // ลิงก์ตรงของแถวตัวเลือก → หน้าสินค้าหลัก (ลูกค้าก็ต้องไปถึง ไม่ใช่ 404)
        $this->get(route('shop.show', $redM->id))->assertRedirect(route('shop.show', $parent->slug));
        $this->actingAs($this->seller)->get(route('shop.show', $redM->id))
            ->assertRedirect(route('shop.show', $parent->slug));

        // ใส่สินค้าหลักลงตะกร้าตรงๆ ไม่ได้ → ส่งไปหน้าเลือกตัวเลือก
        $this->actingAs($buyer)->postJson(route('cart.add'), ['product_id' => $parent->id, 'quantity' => 1])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('redirect', route('shop.show', $parent->slug));

        // ตัวเลือกที่หมด
        $this->actingAs($buyer)->postJson(route('cart.add'), ['product_id' => $blackS->id, 'quantity' => 1])
            ->assertStatus(400);

        // ตัวเลือกที่มีของ
        $this->actingAs($buyer)->postJson(route('cart.add'), ['product_id' => $redM->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->actingAs($buyer)->postJson(route('cart.add'), ['product_id' => $redM->id, 'quantity' => 1])
            ->assertOk();

        $rows = ShoppingCart::where('user_id', $buyer->id)->get();
        $this->assertCount(1, $rows, 'ใส่ตัวเลือกเดิมซ้ำ = รวมจำนวนในแถวเดิม');
        $this->assertSame($redM->id, (int) $rows->first()->product_id);
        $this->assertSame(3, (int) $rows->first()->quantity);

        $this->actingAs($buyer)->get(route('cart.index'))->assertOk()->assertSee('เสื้อยืดทดสอบ (แดง / M)');
    }

    public function test_app_api_returns_options_and_app_cart_takes_a_variant(): void
    {
        $parent = $this->createWithOptions();
        $redM = $this->child($parent, 'แดง / M');
        $buyer = $this->makeBuyer();

        $response = $this->getJson(route('api.v1.products.show', $parent->id))->assertOk();
        $this->assertSame('กรุณาเลือกตัวเลือกสินค้า', $response->json('data.purchase_block_reason'), 'แอปรุ่นเก่าเห็นข้อความนี้');
        $this->assertNull($response->json('data.options.block_reason'));
        $this->assertSame(['สี', 'ขนาด'], collect($response->json('data.options.groups'))->pluck('name')->all());
        $variants = collect($response->json('data.options.variants'))->keyBy('label');
        $this->assertCount(4, $variants);
        $this->assertSame($redM->id, $variants['แดง / M']['id']);
        $this->assertTrue($variants['แดง / M']['buyable']);
        $this->assertSame(3, $variants['แดง / M']['stock']);
        $this->assertFalse($variants['ดำ / S']['buyable'], 'หมด');
        $this->assertFalse($variants['ดำ / M']['buyable'], 'ปิดขาย');

        // แถวตัวเลือกไม่มีหน้าในแอป (ซ่อนจากแคตตาล็อก)
        $this->getJson(route('api.v1.products.show', $redM->id))->assertNotFound();

        \Laravel\Sanctum\Sanctum::actingAs($buyer);
        $this->postJson(route('api.v1.cart.items.store'), ['product_id' => $parent->id, 'quantity' => 1])
            ->assertStatus(409)
            ->assertJsonPath('message', 'กรุณาเลือกตัวเลือกสินค้า');
        $this->postJson(route('api.v1.cart.items.store'), ['product_id' => $redM->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_seller_app_creates_and_edits_options(): void
    {
        $category = $this->makeCategory();
        \Laravel\Sanctum\Sanctum::actingAs($this->seller);

        $response = $this->postJson('/api/v1/seller/products', [
            'name' => 'รองเท้าแอป',
            'category_id' => $category->id,
            'price' => 500,
            'stock_quantity' => 0,
            'shipping_method' => 'store_default',
            'variants_json' => $this->variantsJson([
                ['values' => ['40'], 'price' => 500, 'stock' => 2, 'active' => true],
                ['values' => ['41'], 'price' => 520, 'stock' => 4, 'active' => true],
            ], [['name' => 'ไซส์', 'values' => ['40', '41']]]),
        ])->assertCreated();

        $id = (int) $response->json('data.id');
        $this->assertFalse($response->json('data.read_only'), 'สินค้าหลักที่มีตัวเลือกแก้ในแอปได้');
        $this->assertTrue($response->json('data.options.enabled'));
        $this->assertSame(6, (int) $response->json('data.stock_quantity'));
        $this->assertCount(2, $response->json('data.options.rows'));

        // ข้อมูลตัวเลือกผิด → 422 ข้อความไทย ไม่บันทึก
        $this->putJson("/api/v1/seller/products/{$id}", [
            'name' => 'รองเท้าแอป',
            'category_id' => $category->id,
            'price' => 500,
            'stock_quantity' => 6,
            'variants_json' => $this->variantsJson([['values' => ['40'], 'price' => 0, 'stock' => 1]], [['name' => 'ไซส์', 'values' => ['40']]]),
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // แก้: ปิดไซส์ 40 ราคาไซส์ 41 ใหม่
        $this->putJson("/api/v1/seller/products/{$id}", [
            'name' => 'รองเท้าแอป',
            'category_id' => $category->id,
            'price' => 500,
            'stock_quantity' => 6,
            'expected_stock_quantity' => 6,
            'variants_json' => $this->variantsJson([
                ['values' => ['40'], 'price' => 500, 'stock' => 2, 'orig_stock' => 2, 'active' => false],
                ['values' => ['41'], 'price' => 550, 'stock' => 4, 'orig_stock' => 4, 'active' => true],
            ], [['name' => 'ไซส์', 'values' => ['40', '41']]]),
        ])->assertOk()->assertJsonPath('data.stock_quantity', 4);

        $size41 = Product::where('parent_product_id', $id)->where('variant_label', '41')->firstOrFail();
        $this->assertEquals(550.0, (float) $size41->store_price);

        // ปรับสต็อกตรงที่สินค้าหลักไม่ได้ · แถวตัวเลือกแก้ในแอปไม่ได้
        $this->postJson("/api/v1/seller/products/{$id}/stock", ['stock_quantity' => 99])
            ->assertStatus(422)->assertJsonPath('code', 'HAS_VARIANTS');
        $this->getJson("/api/v1/seller/products/{$size41->id}")
            ->assertOk()->assertJsonPath('data.read_only_code', 'VARIANTS_WEB_ONLY');

        // รายการสินค้าในแอป: แสดงเฉพาะสินค้าหลัก
        $ids = collect($this->getJson('/api/v1/seller/products')->assertOk()->json('data.products'))->pluck('id')->all();
        $this->assertContains($id, $ids);
        $this->assertNotContains($size41->id, $ids);
    }

    public function test_stock_deduction_on_a_variant_updates_the_parent_total(): void
    {
        $parent = $this->createWithOptions();
        $redS = $this->child($parent, 'แดง / S');
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [['product' => $redS->fresh(), 'qty' => 2]]);
        $order->deductStockOnce();

        $this->assertSame(3, (int) $redS->fresh()->stock_quantity);
        $this->assertSame(6, (int) $parent->fresh()->stock_quantity, 'สต็อกรวมของสินค้าหลักลดตาม (3 + 3 + 0)');

        Order::find($order->id)->restoreStockOnce();
        $this->assertSame(5, (int) $redS->fresh()->stock_quantity);
        $this->assertSame(8, (int) $parent->fresh()->stock_quantity);
    }

    public function test_pv_of_the_parent_is_copied_to_each_variant(): void
    {
        $parent = $this->createWithOptions();
        $planId = \App\Models\MlmPlan::query()->value('id');
        if (! $planId) {
            $this->markTestSkipped('ไม่มีแผน MLM ในฐานข้อมูลทดสอบ');
        }

        MlmProductPv::create([
            'product_id' => $parent->id,
            'mlm_plan_id' => $planId,
            'pv_value' => 12,
            'use_global_rate' => true,
        ]);
        app(ProductVariantService::class)->propagate($parent->fresh());

        $redS = $this->child($parent, 'แดง / S');
        $this->assertEquals(12.0, (float) MlmProductPv::where('product_id', $redS->id)->value('pv_value'));
    }

    public function test_service_validates_combination_limit(): void
    {
        $service = app(ProductVariantService::class);
        $values = array_map(fn ($i) => 'ค่า'.$i, range(1, 11));

        $this->expectException(ValidationException::class);
        $service->parsePayload($this->variantsJson([], [
            ['name' => 'สี', 'values' => $values],
            ['name' => 'ขนาด', 'values' => $values],
        ]), 100);
    }

    public function test_deleting_the_parent_deletes_its_variants(): void
    {
        $parent = $this->createWithOptions();

        $this->actingAs($this->seller)->delete(route('seller.products.destroy', $parent->id))
            ->assertRedirect(route('seller.products.index'));

        $this->assertSame(0, Product::where('parent_product_id', $parent->id)->count());
        $this->assertSame('สินค้านี้ถูกลบแล้ว', Product::withTrashed()->where('parent_product_id', $parent->id)->first()->purchaseBlockReason());
    }
}
