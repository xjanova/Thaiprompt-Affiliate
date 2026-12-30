<?php

namespace Tests\Feature\Shop;

use App\Models\MarketplaceAccount;
use App\Models\MarketplacePlatform;
use App\Models\MarketplaceProduct;
use App\Models\MlmGlobalSetting;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\ProductVariantService;
use App\Services\Shop\OutsideProductMerger;
use App\Services\Shop\OutsideStockWatch;
use App\Support\OutsideStockSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * สินค้าลิงก์ที่ซื้อที่ Lazada ไม่ได้แล้วต้องหายจากหน้าร้าน และกลับมาเองเมื่อมีของ
 */
class OutsideStockWatchTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private MarketplacePlatform $platform;

    /** @var array<string, int> สต็อกที่ Lazada ตอบ · ไม่อยู่ในนี้ = ไม่ตอบ */
    private array $stock = [];

    /** @var array<string, array{float, float}> [ราคา, อัตราค่าคอมแบบเศษส่วน] ที่ Lazada ตอบ */
    private array $price = [];

    /** สิ่งที่เกิดขึ้นระหว่างรอคำตอบจาก Lazada */
    private ?\Closure $meanwhile = null;

    private bool $apiDown = false;

    /** @var array<int, array<int, string>> เลขสินค้าที่ถูกถามในแต่ละครั้ง */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfDay()->addHours(9));
        [$this->seller, $this->store] = $this->makeSellerWithStore(['store_slug' => 'lazada-affiliate']);
        $this->platform = MarketplacePlatform::firstOrCreate(['slug' => 'lazada'], ['name' => 'Lazada', 'is_active' => true]);
        MarketplaceAccount::forceCreate(['user_id' => $this->seller->id, 'platform_id' => $this->platform->id, 'account_name' => 'ทดสอบ',
            'app_key' => 'k', 'app_secret' => 's', 'status' => 'active', 'additional_credentials' => ['user_token' => 't']]);

        // เหมือนฟีดจริง: ตอบเฉพาะชิ้นที่ถามและรู้จัก ชิ้นอื่นหายไปเฉย ๆ
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $ids = array_map('strval', json_decode((string) ($query['productIds'] ?? '[]'), true) ?: []);
            $this->calls[] = $ids;
            ($this->meanwhile ?? fn () => null)();

            return Http::response($this->apiDown ? ['code' => 'ApiCallLimit', 'message' => 'x'] : ['code' => '0', 'result' => ['data' => collect($ids)
                ->filter(fn (string $id) => array_key_exists($id, $this->stock))
                ->map(fn (string $id) => ['productId' => $id, 'productName' => 'ของ '.$id, 'discountPrice' => $this->price[$id][0] ?? 1,
                    'totalCommissionRate' => $this->price[$id][1] ?? 0.05, 'stock' => $this->stock[$id], 'outOfStock' => $this->stock[$id] === 0])
                ->values()->all()]]);
        });
    }

    /** แถวในแคตตาล็อก · $inShop = มีสินค้าบนหน้าร้านด้วย (ตัวนำเข้าใส่สต็อก 99 เสมอ) */
    private function link(string $id, bool $inShop = true): MarketplaceProduct
    {
        $row = MarketplaceProduct::create([
            'platform_id' => $this->platform->id, 'fulfillment_mode' => 'affiliate', 'external_product_id' => $id, 'name' => 'ของ '.$id,
            'price' => 100, 'stock_quantity' => 99, 'affiliate_url' => 'https://s.lazada.co.th/s.'.$id, 'main_image_url' => 'https://img.example/x.jpg', 'is_active' => true, 'seller_id' => '777',
        ]);
        if ($inShop) {
            $this->makeProduct($this->seller, $this->store, [
                'name' => 'ของ '.$id, 'slug' => 'link-'.$id, 'sku' => 'LZDAFF-'.$id, 'price' => 100, 'is_affiliate' => true, 'affiliate_url' => 'https://s.lazada.co.th/s.'.$id,
                'external_platform' => 'lazada', 'external_product_id' => $id, 'track_inventory' => false, 'stock_quantity' => 99, 'stock_status' => 'in_stock',
            ]);
        }

        return $row;
    }

    /** ตรวจหนึ่งรอบ แล้วเลื่อนไปวันถัดไป */
    private function day(): void
    {
        $this->artisan('products:check-outside-stock')->assertSuccessful();
        $this->travel(1)->days();
    }

    /** @return array<int, string> เลขสินค้าที่ลูกค้าเห็นบนหน้าร้าน */
    private function shown(): array
    {
        return Product::publicVisible()->where('is_affiliate', true)->orderBy('external_product_id')->pluck('external_product_id')->all();
    }

    public function test_missing_is_unknown_and_hides_only_after_the_set_days_then_returns_by_itself(): void
    {
        $this->link('801');
        $this->link('802');
        $this->stock = ['801' => 7];
        OutsideStockSettings::save(true, 3);
        $state = fn (string $id) => MarketplaceProduct::where('external_product_id', $id)->first();

        $this->day();
        $this->assertSame(['in_stock', 7], [$state('801')->stock_state, (int) $state('801')->stock_quantity]);
        $this->assertSame(['unknown', 1], [$state('802')->stock_state, $state('802')->stock_missed_days]);
        $this->day();
        $this->assertSame(['801', '802'], $this->shown(), 'ไม่ทราบสองวันยังไม่ซ่อน');

        $this->day();
        $this->assertSame(['801'], $this->shown());
        $this->assertFalse((bool) Product::where('external_product_id', '802')->value('is_hidden'), 'ห้ามใช้ช่องที่แอดมินซ่อนเอง');
        $this->assertSame(1, MarketplaceProduct::query()->offerable()->sendableInChat()->count(), 'บอทต้องไม่ส่งลิงก์ที่ซื้อไม่ได้');

        // ตัวนำเข้าเขียนทับว่ามีของ 99 ชิ้น ต้องไม่ทำให้กลับมาโชว์
        Product::where('external_product_id', '802')->update(['is_hidden' => false, 'stock_status' => 'in_stock', 'stock_quantity' => 99, 'is_active' => true]);
        $this->assertSame(['801'], $this->shown());

        $this->stock['802'] = 4;
        $this->day();
        $this->assertSame(['801', '802'], $this->shown());
        $this->assertSame(['in_stock', 0, null, 4], [$state('802')->stock_state, $state('802')->stock_missed_days, $state('802')->stock_hidden_at, (int) $state('802')->stock_quantity]);
    }

    public function test_a_day_in_between_that_answers_starts_the_count_again_and_same_day_checks_count_once(): void
    {
        $this->link('801');
        $this->link('802');
        $this->stock = ['801' => 1];
        OutsideStockSettings::save(true, 2);

        $this->day();
        $this->stock['802'] = 1;
        $this->day();
        unset($this->stock['802']);
        $this->day();
        $this->assertSame(['801', '802'], $this->shown());

        // ถามซ้ำสองรอบในวันเดียวกัน (00:30 และ 22:00) = ยังนับเป็นวันเดียว
        $row = MarketplaceProduct::where('external_product_id', '802');
        $this->assertSame(1, (int) $row->value('stock_missed_days'));
        $this->travelTo(now()->setTime(22, 0));
        $row->update(['stock_asked_at' => today()->addMinutes(30)]);
        $calls = count($this->calls);
        app(OutsideStockWatch::class)->sweep(1);
        $this->assertCount($calls + 1, $this->calls);
        $this->assertSame(1, (int) $row->value('stock_missed_days'));

        // ข้ามวันแล้วจึงนับเพิ่มและซ่อน
        $this->travel(1)->days();
        $this->day();
        $this->assertSame(2, (int) $row->value('stock_missed_days'));
        $this->assertSame(['801'], $this->shown());
    }

    public function test_sold_out_answer_hides_at_once_and_old_links_say_paused_without_a_buy_button(): void
    {
        $this->link('801');
        $this->stock = ['801' => 0];
        OutsideStockSettings::save(true, 3);

        $this->get('/shop/link-801')->assertOk()->assertSee('data-tour="order.product.affiliate-buy"', false);
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ถาม 1 ชิ้น · ได้คำตอบ 1 · หมด 1 · ไม่ตอบ 0 · ซ่อนเพิ่ม 1 · คืน 0')->assertSuccessful();

        $this->assertSame([], $this->shown());
        $this->get('/shop/link-801')->assertOk()->assertSee('พักขายชั่วคราว')->assertDontSee('data-tour="order.product.affiliate-buy"', false);
        Sanctum::actingAs($this->makeBuyer());
        $id = Product::where('external_product_id', '801')->value('id');
        $this->getJson("/api/v1/products/{$id}")->assertNotFound();
    }

    public function test_nothing_disappears_until_the_owner_turns_hiding_on_and_turning_it_off_brings_all_back(): void
    {
        $this->link('801');
        $this->link('802');
        $this->stock = ['801' => 0];
        foreach (range(1, 4) as $_) {
            $this->day();
        }
        $this->assertSame(['801', '802'], $this->shown());
        $summary = app(OutsideStockWatch::class)->summary();
        $this->assertSame([2, 1, 1, 2, 0], [$summary['total'], $summary['sold_out'], $summary['unknown'], $summary['due'], $summary['hidden']]);

        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $page = route('admin.lazada-hub.link-stock.index');
        $save = route('admin.lazada-hub.link-stock.update');
        $this->actingAs($this->makeBuyer())->put($save, ['hiding' => 1, 'days' => 3]);
        $this->assertFalse(OutsideStockSettings::hiding(), 'คนที่ไม่ใช่แอดมินเปิดไม่ได้');

        $this->actingAs($admin)->get($page)->assertOk()->assertSee('ครบกำหนดซ่อน')->assertSee('ของ 802')->assertSee('ไม่ตอบมา 4 วัน');
        $this->actingAs($admin)->put($save, ['hiding' => 1, 'days' => 1])->assertSessionHasErrors('days');
        $this->actingAs($admin)->put($save, ['hiding' => 1, 'days' => 3])->assertSessionHas('success', 'บันทึกแล้ว ตอนนี้ซ่อนจากหน้าร้าน 2 ชิ้น (รวมที่ใช้ส่งในแชท 2 ชิ้น)');
        $this->assertSame([], $this->shown());
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('ซ่อนอยู่')->assertDontSee('ครบกำหนดซ่อน');

        // คนเปิดดูแล้วว่ายังขาย → แสดงต่อ และยกเลิกได้
        $kept = MarketplaceProduct::where('external_product_id', '802')->first();
        $this->actingAs($admin)->post(route('admin.lazada-hub.link-stock.keep', $kept), ['keep' => 1])->assertSessionHas('success');
        $this->assertSame(['802'], $this->shown());
        $this->day();
        $this->assertSame(['802'], $this->shown());
        $this->actingAs($admin)->get($page.'?tab=kept')->assertOk()->assertSee('เลิกแสดงต่อ');
        $this->actingAs($admin)->post(route('admin.lazada-hub.link-stock.keep', $kept), ['keep' => 0]);
        $this->assertSame([], $this->shown());

        $this->actingAs($admin)->put($save, ['hiding' => 0, 'days' => 3])->assertSessionHas('success', 'บันทึกแล้ว ตอนนี้ซ่อนจากหน้าร้าน 0 ชิ้น (รวมที่ใช้ส่งในแชท 0 ชิ้น)');
        $this->assertSame(['801', '802'], $this->shown());
    }

    public function test_products_the_admin_hid_stay_hidden_when_stock_returns(): void
    {
        $this->link('801');
        Product::where('external_product_id', '801')->update(['is_hidden' => true]);
        $this->stock = ['801' => 5];
        OutsideStockSettings::save(true, 3);

        $this->day();

        $this->assertSame([], $this->shown());
        $this->get('/shop/link-801')->assertNotFound();
    }

    public function test_a_broken_feed_is_never_read_as_sold_out(): void
    {
        foreach (range(1, 30) as $n) {
            $this->link((string) (9000 + $n));
            $this->stock[(string) (9000 + $n)] = 5;
        }
        $this->link('801');
        OutsideStockSettings::save(true, 2);
        $this->day();
        $unknown = fn () => MarketplaceProduct::where('stock_state', 'unknown')->pluck('external_product_id')->all();
        $this->assertSame(['801'], $unknown());

        // API ปฏิเสธ
        $this->apiDown = true;
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ถามได้ไม่ครบ')->assertSuccessful();
        $this->assertSame(1, (int) MarketplaceProduct::where('external_product_id', '801')->value('stock_missed_days'));
        $this->apiDown = false;

        // ตอบสำเร็จแต่ของหายพร้อมกันเกือบหมด
        $good = $this->stock;
        $this->stock = array_slice($good, 0, 5, true);
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ตอบน้อยผิดปกติ')->assertSuccessful();
        $this->travel(1)->days();
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ตอบน้อยผิดปกติ')->assertSuccessful();
        $this->assertSame(['801'], $unknown());
        $this->assertCount(31, $this->shown());
        $this->assertTrue(OutsideStockSettings::lastRun()['odd']);

        // ฟีดกลับมาปกติ นับต่อเอง
        $this->stock = $good;
        $this->day();
        $this->assertCount(30, $this->shown());
    }

    public function test_each_run_is_bounded_and_every_link_is_asked_once_a_day(): void
    {
        foreach (range(1, 130) as $n) {
            $this->link((string) (9000 + $n), inShop: false);
            $this->stock[(string) (9000 + $n)] = 5;
        }
        // เข้าถึงไม่ได้ = ไม่ต้องถาม
        MarketplaceProduct::whereKey($this->link('700', inShop: false)->id)->update(['affiliate_url' => null]);

        $this->artisan('products:check-outside-stock', ['--batches' => 1])->assertSuccessful();
        $this->assertSame([80], array_map('count', $this->calls));
        $this->travel(1)->hours();
        $this->artisan('products:check-outside-stock', ['--batches' => 1])->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('products:check-outside-stock', ['--batches' => 1])->assertSuccessful();

        $this->assertSame(130, MarketplaceProduct::where('stock_state', 'in_stock')->count());
        $this->assertNull(MarketplaceProduct::where('external_product_id', '700')->value('stock_state'));
        $this->assertLessThanOrEqual(100, max(array_map('count', $this->calls)));
        $calls = count($this->calls);
        $this->artisan('products:check-outside-stock', ['--report' => true])->expectsOutputToContain('ทั้งแคตตาล็อก 130 ชิ้น: มีของ 130')->assertSuccessful();
        $this->artisan('products:check-outside-stock')->assertSuccessful();
        $this->assertCount($calls, $this->calls, 'ถามครบแล้วในวันนี้ ไม่ต้องเรียก API อีก');
    }

    public function test_an_option_that_is_gone_is_closed_and_the_product_hides_when_none_is_left(): void
    {
        foreach (['601' => 7, '602' => 5] as $id => $left) {
            $this->link((string) $id);
            $this->stock[(string) $id] = $left;
        }
        OutsideStockSettings::save(true, 2);
        $parent = app(OutsideProductMerger::class)->merge(['name' => 'กำไล', 'options' => ['ขนาด'], 'items' => ['601' => ['6 มม.'], '602' => ['8 มม.']]]);
        $options = fn () => array_column(app(ProductVariantService::class)->outsidePayload($parent->fresh())['variants'], 'buyable', 'label');
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame(['6 มม.' => true, '8 มม.' => true], $options());

        unset($this->stock['601']);
        foreach (range(1, 2) as $_) {
            $this->travel(1)->days();
            $this->artisan('products:refresh-option-stock')->assertSuccessful();
        }
        $this->assertSame(['6 มม.' => false, '8 มม.' => true], $options());
        $this->assertNull($parent->fresh()->source_hidden_at);

        $this->stock['602'] = 0;
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame([], Product::publicVisible()->where('is_affiliate', true)->pluck('id')->all());

        $this->stock = ['601' => 3];
        $this->artisan('products:refresh-option-stock')->assertSuccessful();
        $this->assertSame([$parent->id], Product::publicVisible()->where('is_affiliate', true)->pluck('id')->all());
        $this->assertSame(['6 มม.' => true, '8 มม.' => false], $options());
    }

    public function test_an_importer_that_just_saw_the_item_brings_it_back_at_once(): void
    {
        $this->link('801');
        $this->stock = ['801' => 0];
        OutsideStockSettings::save(true, 3);
        $this->day();
        $this->assertSame([], $this->shown());

        app(OutsideStockWatch::class)->learn(['801' => ['product_id' => '801', 'stock' => 9, 'out_of_stock' => false]]);

        $this->assertSame(['801'], $this->shown());
    }

    /** @return array{float, float, float, ?float} ราคา ค่าคอม% แต้ม และราคาก่อนลดของสินค้าบนหน้าร้าน */
    private function sold(string $id): array
    {
        $p = Product::where('external_product_id', $id)->first();

        return [(float) $p->price, (float) $p->commission_rate, (float) $p->pv_value, $p->compare_at_price === null ? null : (float) $p->compare_at_price];
    }

    /** ติดดีลให้สินค้า เหมือนที่ lazada:scan-deals เขียน */
    private function deal(string $id, float $price, float $was, \DateTimeInterface $verifiedAt): void
    {
        $deal = ['price' => $price, 'deal_verified_at' => $verifiedAt, 'deal_discount_percent' => 60];
        Product::where('external_product_id', $id)->update($deal + ['compare_at_price' => $was, 'short_description' => "ของ {$id} — แบรนด์ ก · ลด 60% บน Lazada"]);
        MarketplaceProduct::where('external_product_id', $id)->update($deal + ['original_price' => $was]);
    }

    public function test_price_and_points_follow_the_same_answer_only_after_the_owner_turns_it_on(): void
    {
        MlmGlobalSetting::updateOrCreate(['key' => 'lazada_affiliate_dividend_percent'], ['value' => '50', 'type' => 'decimal']);
        MlmGlobalSetting::updateOrCreate(['key' => 'commission_per_pv'], ['value' => '1', 'type' => 'decimal']);
        Cache::flush();
        foreach (['801', '802', '803'] as $id) {
            $this->link($id);
        }
        $this->link('804', inShop: false);
        $resell = $this->link('805', inShop: false);
        $resell->forceFill(['fulfillment_mode' => 'resell'])->save();
        $twin = $this->link('805', inShop: false);
        $this->stock = ['801' => 5, '802' => 5, '803' => 5, '804' => 5, '805' => 5];
        $this->price = ['801' => [250, 0.08], '802' => [100, 0.05], '803' => [0, 0.05], '804' => [39.5, 0.1], '805' => [70, 0.05]];
        $before = $this->sold('801');

        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ราคาไม่ตรง 3')->assertSuccessful();
        $this->assertSame($before, $this->sold('801'), 'ปิดอยู่ = นับอย่างเดียว');
        $this->travel(1)->days();
        $calls = count($this->calls);

        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $save = route('admin.lazada-hub.link-stock.update');
        $this->actingAs($this->makeBuyer())->put($save, ['hiding' => 0, 'days' => 3, 'prices' => 1]);
        $this->assertFalse(OutsideStockSettings::followPrices(), 'คนที่ไม่ใช่แอดมินเปิดไม่ได้');
        $this->actingAs($admin)->get(route('admin.lazada-hub.link-stock.index'))->assertOk()->assertSee('ราคาไม่ตรง 3');
        $this->actingAs($admin)->put($save, ['hiding' => 0, 'days' => 3, 'prices' => 1])->assertSessionHas('success');
        $this->actingAs($admin)->put($save, ['hiding' => 0, 'days' => 3]);
        $this->assertTrue(OutsideStockSettings::followPrices(), 'ฟอร์มที่ไม่ส่งช่องราคามาต้องไม่ปิดให้');

        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ปรับราคา 3')->assertSuccessful();
        $this->assertCount($calls + 1, $this->calls, 'ใช้คำตอบเดิม ไม่เรียก API เพิ่ม');
        $this->assertSame([250.0, 8.0, 10.0, null], $this->sold('801'));
        $this->assertSame([100.0, 5.0, 2.5, null], $this->sold('802'), 'ราคาเท่าเดิม แต่แต้มต้องตรงกับค่าคอมตอนนี้');
        $this->assertSame(100.0, $this->sold('803')[0], 'ไม่บอกราคา = ไม่แก้');
        $row = MarketplaceProduct::where('external_product_id', '804')->first();
        $this->assertSame([39.5, 10.0, 3.95], [(float) $row->price, (float) $row->commission_rate, (float) $row->commission_amount]);
        $this->assertSame([100.0, 70.0], [(float) $resell->fresh()->price, (float) $twin->fresh()->price], 'ของที่เรารับมาขายเองไม่เกี่ยว');
        $this->get('/shop/link-801')->assertOk()->assertSee('250');

        $this->travel(1)->days();
        $stamp = Product::where('external_product_id', '801')->value('updated_at');
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ปรับราคา 0')->assertSuccessful();
        $this->assertEquals($stamp, Product::where('external_product_id', '801')->value('updated_at'), 'ไม่มีอะไรต่าง = ไม่เขียน');
    }

    public function test_a_live_deal_keeps_its_price_and_an_ended_deal_leaves_no_discount_behind(): void
    {
        OutsideStockSettings::saveFollowPrices(true);
        config(['lazada-deals.fresh_hours' => 8]);
        foreach (['801', '802'] as $id) {
            $this->link($id);
        }
        $this->stock = ['801' => 5, '802' => 5];
        $this->price = ['801' => [100, 0.05], '802' => [120, 0.05]];
        $this->deal('801', 40, 100, now()->subHour());

        // ดีลของ 802 ถูกยืนยันระหว่างที่รอบนี้รอคำตอบอยู่
        $this->meanwhile = fn () => $this->deal('802', 50, 125, now());
        $this->artisan('products:check-outside-stock')->assertSuccessful();
        $this->meanwhile = null;
        $this->assertSame([40.0, 100.0], [$this->sold('801')[0], $this->sold('801')[3]]);
        $this->assertSame([50.0, 125.0], [$this->sold('802')[0], $this->sold('802')[3]]);
        app(OutsideStockWatch::class)->learn([['product_id' => '801', 'price' => 100.0, 'stock' => 5, 'out_of_stock' => false]]);
        $this->assertSame(40.0, $this->sold('801')[0], 'ตัวกวาดดีลส่งคำตอบฟีดมาหลังเขียนราคาดีล');

        // ดีลหมด → รอบชั่วโมงถัดไปได้ราคาปกติทันที ไม่ต้องรอครบวัน
        $this->travel(10)->hours();
        $this->artisan('lazada:scan-deals', ['--keyword' => 'x', '--account' => MarketplaceAccount::value('id')])->assertSuccessful();
        $this->artisan('products:check-outside-stock')->expectsOutputToContain('ปรับราคา 2')->assertSuccessful();
        $this->assertSame([100.0, null], [$this->sold('801')[0], $this->sold('801')[3]]);
        $this->assertSame('ของ 801 — แบรนด์ ก', Product::where('external_product_id', '801')->value('short_description'));

        // สั่งนำแคตตาล็อกขึ้นร้านซ้ำ ราคาเก่าและราคาขีดฆ่าต้องไม่กลับมา
        $this->artisan('lazada:publish-storefront', ['account' => MarketplaceAccount::value('id'), '--visible' => true])->assertSuccessful();
        $this->assertSame([100.0, null], [$this->sold('801')[0], $this->sold('801')[3]]);
        $this->assertSame([120.0, null], [$this->sold('802')[0], $this->sold('802')[3]]);
    }

    public function test_a_product_with_options_shows_the_new_price_of_each_option(): void
    {
        OutsideStockSettings::saveFollowPrices(true);
        foreach (['601', '602'] as $id) {
            $this->link($id);
            $this->stock[$id] = 5;
        }
        $this->price = ['601' => [180, 0.1], '602' => [150, 0.1]];
        $parent = app(OutsideProductMerger::class)->merge(['name' => 'กำไล', 'options' => ['ขนาด'], 'items' => ['601' => ['6 มม.'], '602' => ['8 มม.']]]);
        $options = fn () => array_map('floatval', array_column(app(ProductVariantService::class)->outsidePayload($parent->fresh())['variants'], 'price', 'label'));

        $this->artisan('products:refresh-option-stock')->expectsOutputToContain('ปรับราคา 2')->assertSuccessful();
        $this->assertSame(['6 มม.' => 180.0, '8 มม.' => 150.0], $options());
        $this->assertSame([150.0, 10.0], [(float) $parent->fresh()->price, (float) $parent->fresh()->commission_rate]);

        // รอบใหญ่ก็ปรับตัวเลือกและการ์ดของสินค้าหลักให้ด้วย
        $this->price['602'] = [210, 0.1];
        $this->travel(1)->days();
        $this->artisan('products:check-outside-stock')->assertSuccessful();
        $this->assertSame(['6 มม.' => 180.0, '8 มม.' => 210.0], $options());
        $this->assertSame(180.0, (float) $parent->fresh()->price);
    }
}
