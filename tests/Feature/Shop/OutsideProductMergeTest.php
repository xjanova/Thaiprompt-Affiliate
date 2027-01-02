<?php

namespace Tests\Feature\Shop;

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceAffiliateLink;
use App\Models\MarketplacePlatform;
use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\ProductVariantService;
use App\Services\Shop\OutsideProductMerger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * รวมสินค้าลิงก์ Lazada ที่แยกขนาด/สีเป็นคนละชิ้น ให้เป็นชิ้นเดียวที่เลือกแบบได้
 */
class OutsideProductMergeTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private MarketplacePlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->seller, $this->store] = $this->makeSellerWithStore(['store_slug' => 'lazada-affiliate']);
        $this->platform = MarketplacePlatform::firstOrCreate(['slug' => 'lazada'], ['name' => 'Lazada', 'is_active' => true]);
    }

    private function page(string $itemId, string $name, float $price, array $source = [], array $product = []): Product
    {
        MarketplaceProduct::create(array_merge([
            'platform_id' => $this->platform->id,
            'fulfillment_mode' => 'affiliate',
            'external_product_id' => $itemId,
            'name' => $name,
            'price' => $price,
            'seller_id' => '777',
            'affiliate_url' => 'https://s.lazada.co.th/s.'.$itemId,
            'commission_rate' => 5,
            'commission_amount' => $price * 0.05,
            'main_image_url' => "https://img.example/{$itemId}.jpg",
            'is_active' => true,
        ], $source));

        return $this->makeProduct($this->seller, $this->store, array_merge([
            'name' => $name,
            'slug' => 'page-'.$itemId,
            'sku' => 'LZDAFF-'.$itemId,
            'price' => $price,
            'pv_value' => $price / 100,
            'is_affiliate' => true,
            'affiliate_url' => 'https://s.lazada.co.th/s.'.$itemId,
            'external_platform' => 'lazada',
            'external_product_id' => $itemId,
            'main_image_url' => "https://img.example/{$itemId}.jpg",
            'track_inventory' => false,
            'view_count' => 10,
        ], $product));
    }

    /** กำไลสามขนาดที่ร้านลงคนละหน้า */
    private function group(): array
    {
        return ['name' => 'กำไลไหมทอง', 'options' => ['ขนาด'], 'items' => ['601' => ['6 มม.'], '602' => ['8 มม.'], '603' => ['10 มม.']]];
    }

    /** @return array<int, Product> */
    private function threeSizes(): array
    {
        return [
            $this->page('601', 'กำไลไหมทอง ขนาด 6 มม.', 1999),
            $this->page('602', 'กำไลไหมทอง ขนาด 8 มม.', 2599),
            $this->page('603', 'กำไลไหมทอง ขนาด 10 มม.', 2999),
        ];
    }

    public function test_separate_size_pages_become_one_product_and_old_links_still_work(): void
    {
        $pages = $this->threeSizes();

        $parent = app(OutsideProductMerger::class)->merge($this->group());

        $this->assertSame([$parent->id], Product::publicVisible()->where('store_id', $this->store->id)->pluck('id')->all());
        $this->assertEqualsWithDelta(1999, (float) $parent->price, 0.001);
        $this->assertSame(30, (int) $parent->view_count);
        $this->assertNull($parent->external_product_id);
        $this->assertCount(3, $parent->image_urls);

        foreach ($pages as $page) {
            $fresh = $page->fresh();
            $this->assertSame($parent->id, (int) $fresh->parent_product_id);
            // หน้าเดิมบน Lazada ยังเป็นของแถวเดิม ตัวสแกนราคาหาเจอ
            $this->assertSame($page->external_product_id, $fresh->external_product_id);
            $this->assertSame($page->affiliate_url, $fresh->affiliate_url);
            $this->get('/shop/'.$page->slug)->assertRedirect(route('shop.show', $parent->slug));
            $this->get("/store/{$this->store->store_slug}/product/{$page->slug}")->assertRedirect();
        }

        // หน้าสินค้าในร้านพาไปหน้าที่มีปุ่มเลือกแบบและปุ่มไป Lazada
        $this->get("/store/{$this->store->store_slug}/product/{$parent->slug}")->assertRedirect(route('shop.show', $parent->slug));
    }

    public function test_product_page_sends_each_size_to_its_own_lazada_page(): void
    {
        $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());

        $guest = $this->get('/shop/'.$parent->slug)->assertOk()->assertSee('data-tour="order.product.options"', false);
        $guest->assertViewHas('outsideOptions', fn (array $o) => array_column($o['variants'], 'url') === [
            'https://s.lazada.co.th/s.601', 'https://s.lazada.co.th/s.602', 'https://s.lazada.co.th/s.603',
        ] && array_column($o['variants'], 'buyable') === [true, true, true]);
        $guest->assertViewHas('outboundUrl', 'https://s.lazada.co.th/s.601');

        // สมาชิก: แต่ละขนาดมีลิงก์ติดตามของตัวเอง ไม่ใช้โค้ดของขนาดอื่น
        $buyer = $this->makeBuyer();
        $page = $this->actingAs($buyer)->get('/shop/'.$parent->slug)->assertOk();
        $codes = MarketplaceAffiliateLink::where('user_id', $buyer->id)->get()
            ->mapWithKeys(fn ($link) => [MarketplaceProduct::find($link->product_id)->external_product_id => route('affiliate.go', $link->short_code)]);
        $this->assertCount(3, $codes);
        $page->assertViewHas('outsideOptions', fn (array $o) => array_column($o['variants'], 'url') === [$codes['601'], $codes['602'], $codes['603']]);
        $page->assertViewHas('outboundUrl', $codes['601']);
    }

    /** ฟีดทางการของ Lazada ตอบสต็อกของแต่ละหน้า (ไม่อยู่ในรายการ = Lazada ไม่ตอบ) · null = API ล่ม */
    private function feed(array &$stock): void
    {
        MarketplaceAccount::forceCreate(['user_id' => $this->seller->id, 'platform_id' => $this->platform->id, 'account_name' => 'ทดสอบ',
            'app_key' => 'k', 'app_secret' => 's', 'status' => 'active', 'additional_credentials' => ['user_token' => 't']]);
        Http::fake(function () use (&$stock) {
            return Http::response($stock === [] ? ['code' => 'ApiCallLimit', 'message' => 'x'] : ['code' => '0', 'result' => ['data' => collect($stock)
                ->map(fn ($left, $id) => ['productId' => (string) $id, 'productName' => 'กำไล', 'discountPrice' => 1, 'stock' => $left, 'outOfStock' => $left === 0])->values()->all()]]);
        });
    }

    public function test_every_size_has_its_own_real_stock(): void
    {
        $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());
        $stock = ['601' => 0, '602' => 7, '700' => 5];
        $this->feed($stock);
        $options = fn () => collect(app(ProductVariantService::class)->outsidePayload($parent->fresh())['variants'])->keyBy('label');

        $this->artisan('products:refresh-option-stock')->expectsOutputToContain('ถามสต็อก 3 แบบ · ได้คำตอบ 2 · หมด 1')->assertSuccessful();

        // หมดเฉพาะขนาดนั้น ขนาดอื่นยังซื้อได้
        $this->assertSame([false, 0, null, 'แบบนี้หมดที่ร้านต้นทาง'], [$options()['6 มม.']['buyable'], $options()['6 มม.']['stock'], $options()['6 มม.']['url'], $options()['6 มม.']['reason']]);
        $this->assertSame([true, 7], [$options()['8 มม.']['buyable'], $options()['8 มม.']['stock']]);
        // Lazada ไม่ตอบ = ไม่รู้ ห้ามแต่งตัวเลข และไม่กั้นการซื้อ
        $this->assertSame([true, null], [$options()['10 มม.']['buyable'], $options()['10 มม.']['stock']]);
        // ราคาและลิงก์บนการ์ดเป็นของแบบที่ยังมีของ
        $this->assertEqualsWithDelta(2599, (float) $parent->fresh()->price, 0.001);
        $this->assertSame('https://s.lazada.co.th/s.602', $parent->fresh()->affiliate_url);
        $this->get('/shop/'.$parent->slug)->assertOk()->assertSee('data-tour="order.product.option-stock"', false);

        // ตัวนำเข้าใส่ 99 เท่ากันทุกแบบ ต้องไม่ทับสต็อกจริงของแต่ละแบบ
        Product::whereNotNull('parent_product_id')->update(['stock_quantity' => 99, 'track_inventory' => false, 'stock_status' => 'in_stock']);
        app(ProductVariantService::class)->afterImport(Product::where('external_product_id', '602')->firstOrFail());
        $this->assertSame([0, 7, null], $options()->pluck('stock')->all());

        // แบบถูกสุดไม่รู้จำนวน → การ์ดใช้ราคาของแบบที่รู้แน่ว่ามีของ
        MarketplaceProduct::where('external_product_id', '601')->update(['stock_checked_at' => null]);
        app(OutsideProductMerger::class)->refresh($parent->fresh());
        $this->assertSame([null, 7, null], $options()->pluck('stock')->all());
        $this->assertEqualsWithDelta(2599, (float) $parent->fresh()->price, 0.001);

        // ของกลับมา / หมดทุกแบบ
        $stock = ['601' => 3, '602' => 0, '603' => 0];
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame([3, 0, 0], $options()->pluck('stock')->all());
        $this->assertSame([3, 'in_stock'], [(int) $parent->fresh()->stock_quantity, $parent->fresh()->stock_status]);
        $stock = ['601' => 0, '602' => 0, '603' => 0];
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame([0, 'out_of_stock'], [(int) $parent->fresh()->stock_quantity, $parent->fresh()->stock_status]);

        // ถามไม่ได้นานเกินไป: เลิกโชว์เลขเก่า ไม่ใช่โชว์ค้างไว้
        $stock = [];
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame([0, 0, 0], $options()->pluck('stock')->all());
        $this->travel(3)->days();
        $this->artisan('products:refresh-option-stock')->expectsOutputToContain('ถามสต็อกได้ไม่ครบ')->assertSuccessful();
        $this->assertSame([null, null, null], $options()->pluck('stock')->all());
        $this->assertSame('in_stock', $parent->fresh()->stock_status);
    }

    public function test_single_outside_product_keeps_its_plain_button(): void
    {
        $page = $this->page('650', 'พวงกุญแจ', 229);

        $this->get('/shop/'.$page->slug)->assertOk()
            ->assertDontSee('data-tour="order.product.options"', false)
            ->assertViewHas('outsideOptions', null)
            ->assertViewHas('outboundUrl', 'https://s.lazada.co.th/s.650');
    }

    public function test_lazada_price_update_keeps_the_sizes_inside_and_moves_the_card_price(): void
    {
        [$small] = $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());
        $account = MarketplaceAccount::create([
            'user_id' => $this->seller->id, 'platform_id' => $this->platform->id, 'account_name' => 'Lazada',
            'app_key' => 'test', 'app_secret' => 'test', 'is_active' => true,
        ]);
        MarketplaceProduct::where('external_product_id', '602')->update(['price' => 1500]);

        $this->artisan('lazada:publish-storefront', ['account' => $account->id, '--visible' => true])->assertSuccessful();

        $this->assertSame([$parent->id], Product::publicVisible()->where('store_id', $this->store->id)->pluck('id')->all());
        $parent->refresh();
        $this->assertEqualsWithDelta(1500, (float) $parent->price, 0.001);
        $this->assertSame('https://s.lazada.co.th/s.602', $parent->affiliate_url);
        $this->assertSame('6 มม.', $small->fresh()->variant_label);
    }

    public function test_saving_the_main_product_does_not_overwrite_the_pages(): void
    {
        [$small] = $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());
        $variants = app(ProductVariantService::class);

        $parent->update(['name' => 'ชื่อที่แอดมินแก้', 'price' => 1]);
        $variants->afterAdminSave($parent);
        $variants->sync($parent, ['enabled' => false, 'options' => [], 'rows' => []]);

        $small->refresh();
        $this->assertTrue((bool) $small->is_affiliate);
        $this->assertSame('กำไลไหมทอง ขนาด 6 มม.', $small->name);
        $this->assertSame('ชื่อที่แอดมินแก้', $parent->fresh()->name);
        $this->assertEqualsWithDelta(1999, (float) $parent->fresh()->price, 0.001);
        $this->assertTrue($parent->fresh()->hasVariantOptions());
    }

    public function test_shop_form_explains_that_lazada_sets_the_options(): void
    {
        $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());

        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($this->seller)->get(route('seller.products.edit', $parent->id))->assertOk()
            ->assertSee('มาจาก Lazada ระบบปรับให้เอง')
            ->assertSee('ยังไม่ทราบสต็อก')
            ->assertDontSee('name="variants_json"', false);
    }

    public function test_merging_again_changes_nothing_and_split_brings_the_pages_back(): void
    {
        $pages = $this->threeSizes();
        $merger = app(OutsideProductMerger::class);
        $parent = $merger->merge($this->group());

        $this->assertSame($parent->id, $merger->merge($this->group())->id);
        $this->assertSame(4, Product::where('store_id', $this->store->id)->count());

        $this->assertSame(3, $merger->split($parent));
        $this->assertSame(collect($pages)->pluck('id')->all(), Product::publicVisible()->where('store_id', $this->store->id)->orderBy('id')->pluck('id')->all());
        $this->get('/shop/'.$pages[0]->slug)->assertOk();

        // รวมใหม่ได้สินค้าหลักตัวเดิม ลิงก์ที่แชร์ไปแล้วไม่ตาย
        $this->assertSame($parent->id, $merger->merge($this->group())->id);
    }

    #[DataProvider('groupsThatMustNotMerge')]
    public function test_refuses_groups_that_are_not_one_product(\Closure $prepare, string $reason): void
    {
        $this->threeSizes();
        $group = $prepare($this, $this->group());

        try {
            app(OutsideProductMerger::class)->merge($group);
            $this->fail('ต้องไม่ยอมรวม');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
        }
        $this->assertSame(0, Product::whereNotNull('parent_product_id')->count());
    }

    public static function groupsThatMustNotMerge(): array
    {
        return [
            'คนละร้านบน Lazada' => [function ($test, array $group) {
                MarketplaceProduct::where('external_product_id', '603')->update(['seller_id' => '888']);

                return $group;
            }, 'ร้านเดียวกัน'],
            'ไม่รู้ว่าร้านไหนลง' => [function ($test, array $group) {
                MarketplaceProduct::where('external_product_id', '603')->update(['seller_id' => null]);

                return $group;
            }, 'ร้านเดียวกัน'],
            'หน้าที่ไม่มีในร้าน' => [fn ($test, array $group) => array_replace_recursive($group, ['items' => ['999' => ['12 มม.']]]), '999'],
            'สองหน้าใช้ค่าเดียวกัน' => [fn ($test, array $group) => array_replace_recursive($group, ['items' => ['603' => ['8 มม.']]]), 'ตัวเลือกเดียวกัน'],
            'หน้าที่แอดมินซ่อนไว้' => [function ($test, array $group) {
                Product::where('external_product_id', '603')->update(['is_hidden' => true]);

                return $group;
            }, 'ถูกซ่อน'],
            'สินค้าที่เราขายเอง' => [function ($test, array $group) {
                Product::where('external_product_id', '603')->update(['is_affiliate' => false]);

                return $group;
            }, '603'],
        ];
    }

    public function test_app_and_eve_do_not_send_the_buyer_to_the_wrong_size(): void
    {
        $this->threeSizes();
        $parent = app(OutsideProductMerger::class)->merge($this->group());

        Sanctum::actingAs($this->makeBuyer());
        $data = $this->getJson("/api/v1/products/{$parent->id}")->assertOk()->json('data');
        $this->assertNull($data['options']);
        $this->assertTrue($data['price_from']);
        $row = collect($this->getJson('/api/v1/products?per_page=50')->assertOk()->json('data'))->firstWhere('id', $parent->id);
        $this->assertTrue($row['price_from']);
        $this->assertSame('https://s.lazada.co.th/s.603', $data['outside_options']['variants'][2]['url']);

        $card = (new \ReflectionMethod(\App\Http\Controllers\EveAssistantController::class, 'toProductCard'))
            ->invoke(app(\App\Http\Controllers\EveAssistantController::class), $parent);
        $this->assertFalse($card['external']);
        $this->assertSame(route('shop.show', $parent->slug), $card['url']);
    }

    public function test_command_shows_the_plan_first_and_only_changes_data_with_apply(): void
    {
        $this->page('16163331133', 'LG TV 65', 51180);
        $this->page('16163363027', 'LG TV 77', 80160);

        $this->artisan('products:merge-options')->expectsOutputToContain('จะรวม 2 ชิ้น เหลือ 1 สินค้า')->assertSuccessful();
        $this->assertSame(0, Product::whereNotNull('parent_product_id')->count());

        $this->artisan('products:merge-options', ['--apply' => true])->assertSuccessful();
        $parent = Product::where('sku', OutsideProductMerger::SKU_PREFIX.'16163331133')->firstOrFail();
        $this->assertSame(['65 นิ้ว', '77 นิ้ว'], $parent->variants()->orderBy('variant_sort')->pluck('variant_label')->all());

        $this->artisan('products:merge-options', ['--split' => $parent->id])->assertSuccessful();
        $this->assertSame(0, Product::whereNotNull('parent_product_id')->count());
    }

    public function test_reviewed_list_is_well_formed(): void
    {
        $groups = require database_path('seeders/data/lazada-option-groups.php');
        $ids = [];

        foreach ($groups as $group) {
            foreach ($group['items'] as $itemId => $values) {
                $this->assertCount(count($group['options']), $values, $group['name']);
                $this->assertArrayNotHasKey($itemId, $ids, 'รหัสซ้ำในรายการ');
                $ids[$itemId] = true;
            }
            $signatures = array_map(fn (array $values) => ProductVariantService::signature($values), $group['items']);
            $this->assertSame(count($signatures), count(array_unique($signatures)), $group['name']);
        }
        $this->assertCount(20, $groups);
        $this->assertCount(54, $ids);
    }
}
