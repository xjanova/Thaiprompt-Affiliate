<?php

namespace Tests\Feature\Seller;

use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Pricing\PricingEngine;
use App\Services\Seller\ProductVariantService;
use App\Services\Seller\SellerProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ช่อง "ราคาขาย" ในหน้าแก้ไขสินค้าของร้าน e-commerce = ราคาร้าน (store_price) — ต้องใช้ MySQL (RefreshDatabase)
 *
 * 🐛 เดิมช่องนี้เติมด้วย price (ราคาออนไลน์ที่บวก GP แล้ว) แต่ตอนบันทึก/พรีวิวถือเป็นราคาร้าน → GP บวกซ้อน
 *    ตัวอย่าง: ราคาร้าน 105 / ราคาออนไลน์ 115.50 → ช่องแสดง 115.50 และพรีวิวแสดง 127.05
 *
 * ราคาออนไลน์ที่คาดหวังทุกตัวคำนวณจาก PricingEngine (ไม่เขียนเปอร์เซ็นต์ GP ตายตัวในโค้ดจริง — อัตราในเทสต์ตั้งผ่าน setting)
 */
class SellerProductEditStorePriceTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(10);

        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->seller = $seller->fresh();
        // ร้านหมดเดือนฟรีค่า GP แล้ว → ราคาออนไลน์ไม่เท่าราคาร้าน
        $this->store = $this->endFreeGpMonth($store);

        $product = $this->makeProduct($this->seller, $this->store, ['price' => 105, 'store_price' => 105]);
        app(SellerProductService::class)->syncOnlinePrice($product);
        $this->product = $product->fresh();

        // ตั้งต้นให้ตรงกับเคสที่เจอจริง: สองราคาต้องไม่เท่ากัน ไม่งั้นเทสต์นี้จับบั๊กไม่ได้
        $this->assertEquals(105.0, (float) $this->product->store_price);
        $this->assertEquals(115.5, (float) $this->product->price);
    }

    /** ราคาออนไลน์ที่ควรได้จากราคาร้าน ตามตัวคิดราคากลาง */
    private function onlineFor(float $storePrice): float
    {
        $engine = app(PricingEngine::class);

        return $engine->onlinePrice($storePrice, $engine->gpRateForProduct($this->product->fresh()));
    }

    private function editHtml(): string
    {
        return (string) $this->actingAs($this->seller)
            ->get(route('seller.products.edit', $this->product->id))
            ->assertOk()
            ->getContent();
    }

    /** ช่องราคาขายในหน้า HTML → [ชื่อช่องที่ส่งไปเซิร์ฟเวอร์, ค่าในช่อง] */
    private function priceField(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $input = $dom->getElementById('price');
        $this->assertNotNull($input, 'ต้องมีช่องราคาขาย (#price)');

        return [$input->getAttribute('name'), $input->getAttribute('value')];
    }

    /** ค่า price ตั้งต้นของ Alpine (productFormV4) — ตัวที่พรีวิวราคาด้านขวาอ่าน */
    private function alpinePrice(string $html): float
    {
        $this->assertSame(1, preg_match('/productFormV4\((.*?)\)" @submit/su', $html, $m), 'หา config ของฟอร์มไม่เจอ');
        $config = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertSame(1, preg_match('/(?:\\\\u0022|")price(?:\\\\u0022|"):\s*(?:\\\\u0022|")?([0-9.]+)/u', $config, $p), 'หา price ใน config ไม่เจอ');

        return (float) $p[1];
    }

    /**
     * ส่งฟอร์มแบบที่เบราว์เซอร์ส่งจริง: ใช้ชื่อช่องและค่าจากหน้า HTML · $typed = ราคาที่ร้านพิมพ์ทับ
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submitEditForm(?string $typed = null, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        [$name, $value] = $this->priceField($this->editHtml());
        $product = $this->product->fresh();

        return $this->actingAs($this->seller)
            ->from(route('seller.products.edit', $product->id))
            ->put(route('seller.products.update', $product->id), array_merge([
                'name' => $product->name,
                'category_id' => $product->category_id,
                $name => $typed ?? $value,
                'compare_at_price' => $product->compare_at_price,
                'cost_price' => $product->cost_price,
                'sku' => $product->sku,
                'stock_quantity' => (int) $product->stock_quantity,
                'original_stock_quantity' => (int) $product->stock_quantity,
                'track_inventory' => '1',
                'shipping_method' => 'free',
            ], $overrides));
    }

    private function assertPrices(float $store, float $online): void
    {
        $fresh = $this->product->fresh();
        $this->assertEquals($store, (float) $fresh->store_price, 'ราคาร้าน');
        $this->assertEquals($online, (float) $fresh->price, 'ราคาออนไลน์');
    }

    public function test_edit_page_shows_the_store_price_and_preview_adds_gp_once(): void
    {
        $html = $this->editHtml();

        $this->assertEquals(105.0, (float) $this->priceField($html)[1], 'ช่องต้องเป็นราคาร้าน ไม่ใช่ราคาออนไลน์');
        $this->assertEquals(105.0, $this->alpinePrice($html), 'พรีวิวต้องเริ่มจากราคาร้าน');

        // พรีวิวด้านขวา: ส่งค่าตั้งต้นของฟอร์มไปคิด → ราคาที่ลูกค้าเห็น = ราคาออนไลน์จริงของสินค้า (ไม่บวก GP ซ้อน)
        $this->actingAs($this->seller)
            ->postJson(route('seller.pricing.quote'), [
                'price' => $this->alpinePrice($html),
                'quantity' => 1,
                'product_id' => $this->product->id,
                'shipping' => ['method' => 'free'],
            ])
            ->assertOk()
            ->assertJsonPath('data.storefront.price', 115.5);
    }

    public function test_saving_unchanged_keeps_both_prices_every_time(): void
    {
        for ($round = 1; $round <= 3; $round++) {
            $this->submitEditForm()->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertPrices(105.0, 115.5);
        }
    }

    public function test_changing_the_price_sets_the_online_price_through_the_engine(): void
    {
        $this->submitEditForm('200')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertPrices(200.0, $this->onlineFor(200.0));
        $this->assertNotEquals(200.0, (float) $this->product->fresh()->price, 'ราคาออนไลน์ต้องรวม GP');
    }

    /** ร้านตั้งราคาใหม่เท่ากับราคาออนไลน์เดิมพอดี = แก้ราคาจริง ต้องไม่ถูกมองว่า "ไม่ได้แก้" */
    public function test_new_store_price_equal_to_the_old_online_price_is_saved(): void
    {
        $this->submitEditForm('115.50')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertPrices(115.5, $this->onlineFor(115.5));
    }

    /** ฟอร์มที่เปิดค้างไว้ก่อนอัปเดต / แอปรุ่นเก่า ยังส่ง price = ราคาออนไลน์เดิม → ราคาไม่ขยับ */
    public function test_old_form_sending_the_online_price_still_keeps_both_prices(): void
    {
        $product = $this->product;

        $this->actingAs($this->seller)
            ->put(route('seller.products.update', $product->id), [
                'name' => $product->name,
                'category_id' => $product->category_id,
                'price' => '115.50',
                'stock_quantity' => 10,
                'shipping_method' => 'free',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertPrices(105.0, 115.5);
    }

    public function test_typed_price_survives_a_validation_error(): void
    {
        $this->submitEditForm('149.75', ['name' => ''])
            ->assertRedirect(route('seller.products.edit', $this->product->id))
            ->assertSessionHasErrors('name');
        $this->assertPrices(105.0, 115.5);

        $html = $this->editHtml();
        $this->assertEquals(149.75, (float) $this->priceField($html)[1], 'ราคาที่พิมพ์ไว้ต้องไม่หาย');
        $this->assertEquals(149.75, $this->alpinePrice($html));
    }

    /** ราคาก่อนลด: กรอกอย่างไรเก็บและแสดงอย่างนั้น ไม่มี GP เกี่ยวข้อง */
    public function test_compare_at_price_is_shown_and_kept_as_typed(): void
    {
        $this->product->forceFill(['compare_at_price' => 150])->saveQuietly();

        $this->assertMatchesRegularExpression('/name="compare_at_price"[^>]*value="150\.00"/s', $this->editHtml());
        $this->submitEditForm()->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(150.0, (float) $this->product->fresh()->compare_at_price);
        $this->assertPrices(105.0, 115.5);
    }

    /** ตัวเลือกสินค้า (สี/ขนาด): ตารางแสดงราคาร้านของแต่ละแบบ บันทึกซ้ำแล้วราคาไม่ขยับ */
    public function test_variant_rows_use_store_prices_and_do_not_drift(): void
    {
        $options = [['name' => 'สี', 'values' => ['แดง', 'ดำ']]];
        $row = fn (string $value, string $price) => [
            'values' => [$value], 'price' => $price, 'stock' => 5, 'orig_stock' => null, 'sku' => '', 'active' => true,
        ];
        $payload = json_encode(['enabled' => true, 'options' => $options, 'rows' => [$row('แดง', '105'), $row('ดำ', '140')]], JSON_UNESCAPED_UNICODE);
        $this->submitEditForm(null, ['variants_json' => $payload])->assertSessionHasNoErrors()->assertSessionHas('success');

        $state = app(ProductVariantService::class)->editorState($this->product->fresh());
        $this->assertEquals([105.0, 140.0], array_map(fn ($r) => (float) $r['price'], $state['rows']));

        $this->submitEditForm(null, ['variants_json' => json_encode($state, JSON_UNESCAPED_UNICODE)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        foreach (['แดง' => 105.0, 'ดำ' => 140.0] as $label => $storePrice) {
            $child = Product::where('parent_product_id', $this->product->id)->where('variant_label', $label)->firstOrFail();
            $this->assertEquals($storePrice, (float) $child->store_price, $label);
            $this->assertEquals($this->onlineFor($storePrice), (float) $child->price, $label);
        }
        // สินค้าหลัก = ราคาต่ำสุดของตัวเลือก และช่องราคาขายยังแสดงราคาร้าน
        $this->assertPrices(105.0, 115.5);
        $this->assertEquals(105.0, (float) $this->priceField($this->editHtml())[1]);
    }
}
