<?php

namespace Tests\Feature;

use App\Jobs\StoreSourcedImagesJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingKeyword;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Models\User;
use App\Services\Sourcing\EveSourcing;
use App\Services\Sourcing\LazadaSource;
use App\Services\Sourcing\SourcingBuyer;
use App\Services\Sourcing\SourcingCategories;
use App\Services\Sourcing\SourcingOrderCheck;
use App\Services\Sourcing\SourcingPlanner;
use App\Services\Sourcing\SourcingPricing;
use App\Services\Sourcing\SourcingPublisher;
use App\Services\Sourcing\SourcingPurchases;
use App\Services\Sourcing\SourcingQueue;
use App\Services\Sourcing\SourcingSelector;
use App\Services\Sourcing\SourcingTracking;
use App\Support\SourcingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หาสินค้าจาก Lazada เข้าร้านทางการ: คิวงาน คัดของ ราคา ลงขาย และคิวสั่งซื้อ
 *
 * ข้อมูลสินค้าใช้รูปแบบและตัวเลขจริงของสินค้า 5622408493 ที่อ่านจากหน้า Lazada วันที่ 2026-12-28
 */
class SourcingTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const ITEM = '5622408493';

    private ProductCategory $category;

    private SourcingWorker $worker;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([StoreSourcedImagesJob::class]);
        SourcingKeyword::query()->delete();
        $this->category = ProductCategory::create(['name' => 'หมวดทดสอบหาของ', 'slug' => 'sourcing-test', 'is_active' => true]);
        [$this->worker, $this->token] = SourcingWorker::issue('เครื่องทดสอบ');
        SourcingSettings::save(['page_gap_seconds' => 0]);
    }

    public function test_the_worker_needs_a_valid_token_and_a_revoked_one_stops_working(): void
    {
        $this->postJson('/api/sourcing/v1/hello')->assertStatus(401);
        $this->api('hello', ['version' => '1.0.0'])->assertOk()->assertJsonPath('worker.name', 'เครื่องทดสอบ');
        $this->assertTrue($this->worker->fresh()->isOnline());

        $this->worker->delete();
        $this->api('claim', ['wait' => 0])->assertStatus(401);
    }

    public function test_a_day_of_imports_finds_the_goods_publishes_them_in_the_official_shop_and_stops_at_the_quota(): void
    {
        SourcingSettings::save(['daily_per_category' => 1]);
        $keyword = $this->keyword();
        $planner = app(SourcingPlanner::class);
        $this->assertSame(1, $planner->run()['searches']);
        $this->assertSame(0, $planner->run()['searches'], 'มีการค้นค้างอยู่ต้องไม่สร้างซ้ำ');

        $search = $this->claim('search');
        $this->assertSame('พัดลมพกพา', $search['payload']['keyword']);
        $this->finish($search, ['items' => [$this->row(), $this->row(['itemId' => '111111', 'itemSoldCntShow' => '100 sold'])]]);

        $product = $this->claim('product');
        $this->assertSame(self::ITEM, $product['payload']['item_id']);
        $this->finish($product, $this->pdp());
        // ส่งผลซ้ำต้องไม่เกิดสินค้าซ้ำ
        $this->finish($product, $this->pdp());

        $source = SourcedProduct::sole();
        $parent = $source->product;
        $this->assertSame(Product::getOfficialSellerId(), (int) $parent->seller_id);
        $this->assertSame($this->category->id, (int) $parent->category_id);
        $this->assertTrue(Product::officialShopOpen(), 'ร้านทางการต้องกลับมาแสดงเองเมื่อมีของ');
        $this->assertTrue($parent->hasVariantOptions());
        $this->assertNull($parent->store_price);
        $this->assertStringNotContainsString('onerror', $parent->description);
        $this->assertStringNotContainsString('evil', $parent->description);

        // ทุน 265 + ส่ง 38 = 303 × 1.2 = 363.6 → 364 · ทุน 312 + 38 = 350 × 1.2 = 420
        $children = Product::where('parent_product_id', $parent->id)->get()->keyBy('external_product_id');
        $this->assertCount(6, $children);
        $this->assertEqualsWithDelta(364, (float) $children['23924846227']->price, 0.001);
        $this->assertEqualsWithDelta(420, (float) $children['24968497533']->price, 0.001);
        $this->assertSame(3, $children['23924846227']->stock_quantity);
        $this->assertEqualsWithDelta(303, (float) $children['23924846227']->cost_price, 0.001);
        $this->assertEqualsWithDelta(364, (float) $parent->price, 0.001);
        $this->assertNull($children['23924846227']->purchaseBlockReason());

        $this->assertSame(0, $planner->remaining($keyword));
        $this->assertSame(0, $planner->run()['searches'], 'ครบจำนวนต่อวันแล้วต้องหยุดค้น');
    }

    public function test_the_payout_never_exceeds_the_real_profit(): void
    {
        foreach ([[20, 0, null], [265, 38, null], [9000, 120, null], [100, 0, 0.0], [100, 0, 5.0]] as [$cost, $ship, $markup]) {
            $q = app(SourcingPricing::class)->quote($cost, $ship, $markup);
            $this->assertEqualsWithDelta($q['price'] - $q['vat'] - $cost - $ship, $q['profit'], 0.011);
            $this->assertGreaterThanOrEqual(0, $q['profit'], 'กำไรต่ำแค่ไหนก็ต้องไม่ขาดทุนหลัง VAT');
            $this->assertLessThanOrEqual($q['profit'], $q['pv'] * app(\App\Services\Pricing\PricingEngine::class)->commissionPerPv());
        }
    }

    public function test_a_recheck_follows_the_cost_but_keeps_what_the_admin_decided(): void
    {
        $source = $this->publish();
        $children = fn () => Product::where('parent_product_id', $source->product_id)->get()->keyBy('external_product_id');
        $children()['23924846229']->update(['price' => 999]);
        $children()['23924846230']->update(['is_active' => false]);

        app(SourcingPublisher::class)->refresh($source->fresh(), (new LazadaSource)->product($this->pdp(['23924846227' => ['price' => 300], '23924846228' => ['max' => 0]])));

        $now = $children();
        $this->assertEqualsWithDelta(406, (float) $now['23924846227']->price, 0.001);
        $this->assertSame(0, $now['23924846228']->stock_quantity);
        $this->assertEqualsWithDelta(999, (float) $now['23924846229']->price, 0.001);
        $this->assertFalse($now['23924846230']->is_active);

        // ทุนแซงราคาที่แอดมินตั้งไว้ → กลับไปใช้ราคาที่คิดจากทุน
        app(SourcingPublisher::class)->refresh($source->fresh(), (new LazadaSource)->product($this->pdp(['23924846229' => ['price' => 1500]])));
        $this->assertEqualsWithDelta(1846, (float) $children()['23924846229']->price, 0.001);
    }

    public function test_the_full_shipping_is_charged_and_goods_with_an_unknown_fee_are_not_sold(): void
    {
        $page = $this->pdp();
        $delivery = fn (array $row) => [['dataType' => 'delivery', 'type' => 'standard'] + $row, ['dataType' => 'service', 'type' => 'sfo', 'feeValue' => 0]];
        $ids = array_keys($page['fields']['deliveryOptions']);
        $page['fields']['deliveryOptions'][$ids[0]] = $delivery(['title' => 'แบบธรรมดา', 'feeValue' => 0, 'duringTime' => 'จะได้รับภายใน 31 ธ.ค.']);
        $page['fields']['deliveryOptions'][$ids[1]] = $delivery(['title' => 'แบบธรรมดา', 'feeValue' => 8]);
        $page['fields']['deliveryOptions'][$ids[2]] = $delivery(['title' => 'แบบธรรมดา', 'feeValue' => 104]);
        $page['fields']['deliveryOptions'][$ids[3]] = $delivery(['title' => 'บริการจัดส่งสินค้าโดยร้านค้า', 'feeValue' => 0]);
        $item = (new LazadaSource)->product($page);
        $this->assertSame([38.0, 38.0, 104.0], array_slice(array_column($item['skus'], 'shipping'), 0, 3), 'ส่งฟรีและส่วนลดค่าส่งเป็นของ Lazada ทุนต้องคิดเต็ม');
        $this->assertSame(0, $item['skus'][3]['stock'], 'ไม่รู้ค่าส่งต้องไม่ขาย');
        $this->assertNull($item['problem']);

        // ทั้งสินค้าไม่บอกค่าส่ง: ของใหม่ไม่รับ ของที่ขายอยู่หยุดขาย
        $source = $this->publish();
        foreach ($ids as $id) {
            $page['fields']['deliveryOptions'][$id] = $delivery(['feeValue' => 0]);
        }
        $item = (new LazadaSource)->product($page);
        app(SourcingPublisher::class)->refresh($source, $item);
        $this->assertSame(SourcedProduct::UNAVAILABLE, $source->fresh()->status);
        $this->assertSame(0, (int) $source->product->fresh()->stock_quantity);
        $this->expectException(\App\Services\Sourcing\SourcingException::class);
        app(SourcingPublisher::class)->publish('lazada', ['item_id' => '999999'] + $item, ['origin' => 'manual', 'category_id' => $this->category->id, 'keyword_id' => null, 'markup' => null, 'sold' => 0]);
    }

    public function test_every_option_of_the_source_is_sold_under_its_own_name_picture_and_price(): void
    {
        $page = $this->pdp();
        $f = &$page['fields'];
        $long = str_repeat('กล้องวงจรปิด ', 8);
        $names = ['Black', 'black', $long.'32GB', $long.'64GB'];
        for ($i = 0; $i < 36; $i++) {
            $id = (string) (77000 + $i);
            $f['skuInfos'][$id] = ['skuId' => $id, 'image' => "//th-test-11.slatic.net/p/v{$i}.jpg", 'price' => ['salePrice' => ['value' => 100 + $i]]] + $f['skuInfos']['23924846227'];
            $f['deliveryOptions'][$id] = $f['deliveryOptions']['23924846227'];
            $f['productOption']['skuBase']['properties'][0]['values'][] = ['vid' => "v{$i}", 'name' => $names[$i] ?? "เคส-{$i}"];
            $f['productOption']['skuBase']['skus'][] = ['skuId' => $id, 'propPath' => "30097:v{$i}"];
        }
        // ตัวที่หน้า Lazada ไม่มีชื่อให้เลือก
        $f['skuInfos']['88000'] = ['skuId' => '88000'] + $f['skuInfos']['23924846227'];
        $f['productOption']['skuBase']['properties'][0]['name'] = 'p-40333';
        $f['product']['title'] = '[12.25-12.31 | ลดสูงสุด 15%*] HUAWEI FreeBuds 【ของแท้ 100 %】';
        $source = app(SourcingPublisher::class)->publish('lazada', (new LazadaSource)->product($page),
            ['origin' => 'manual', 'category_id' => $this->category->id, 'keyword_id' => null, 'markup' => null, 'sold' => 0]);

        $parent = $source->product->fresh();
        $this->assertSame('HUAWEI FreeBuds', $parent->name);
        $this->assertSame('ตัวเลือก', $parent->variant_options[0]['name']);
        $children = Product::where('parent_product_id', $parent->id)->get()->keyBy('external_product_id');
        $this->assertCount(42, $children);
        $this->assertFalse($children->has('88000'));
        foreach (range(0, 35) as $i) {
            $this->assertEqualsWithDelta(ceil(round((138 + $i) * 1.2, 2)), (float) $children[(string) (77000 + $i)]->price, 0.001);
        }
        $this->assertSame('black (2)', $children['77001']->variant_label);
        $this->assertStringEndsWith('32GB', $children['77002']->variant_label);
        $this->assertStringEndsWith('64GB', $children['77003']->variant_label);

        $shown = collect(app(\App\Services\Seller\ProductVariantService::class)->buyerPayload($parent)['variants'])->firstWhere('id', $children['77005']->id);
        $this->assertStringEndsWith('/p/v5.jpg', $shown['image']);
    }

    public function test_a_source_name_loses_only_what_is_not_ours_to_claim(): void
    {
        foreach ([
            ['【1แถม1】NEW หูฟัง TWS 【ของแท้ 100 %】หูฟังไร้สาย', true, 'NEW หูฟัง TWS หูฟังไร้สาย'],
            ['ซื้อ 1 แถม 1 พัดลมพกพา', false, 'ซื้อ 1 แถม 1 พัดลมพกพา'],
            ['กระเป๋าหนังแท้ 100% ลดเสียงรบกวน', true, 'กระเป๋าหนังแท้ 100% ลดเสียงรบกวน'],
            ['Hatari CycloneMax พัดลม 8 นิ้ว 360° (PS8M1)', true, 'Hatari CycloneMax พัดลม 8 นิ้ว 360° (PS8M1)'],
            ['💯หูฟังที่ขายดีที่สุด💯หูฟังเบสหนัก', true, 'หูฟัง หูฟังเบสหนัก'],
        ] as [$from, $options, $to]) {
            $this->assertSame($to, \App\Services\Sourcing\SourcingTitle::clean($from, $options));
        }
    }

    public function test_goods_gone_at_the_source_stop_selling_and_come_back(): void
    {
        $source = $this->publish();
        app(SourcingPlanner::class)->refresh($source, SourcingJob::PRIORITY_REFRESH);
        $this->finish($this->claim('product'), null, 'not_found');

        $this->assertSame(SourcedProduct::UNAVAILABLE, $source->fresh()->status);
        $this->assertFalse(Product::officialShopOpen());

        app(SourcingPlanner::class)->refresh($source->fresh(), SourcingJob::PRIORITY_REFRESH);
        $this->finish($this->claim('product'), $this->pdp());
        $this->assertSame(SourcedProduct::ACTIVE, $source->fresh()->status);
        $this->assertTrue(Product::officialShopOpen());
    }

    public function test_the_cheapest_of_the_same_kind_wins_and_unsellable_goods_are_left_out(): void
    {
        $items = (new LazadaSource)->listing(['items' => [
            $this->row(['itemId' => '100001', 'name' => 'พัดลมพกพา มินิ รุ่นใหม่ ชาร์จได้', 'price' => '199']),
            $this->row(['itemId' => '100002', 'name' => 'พัดลมพกพา มินิ รุ่นใหม่ ชาร์จ USB', 'price' => '149']),
            $this->row(['itemId' => '100003', 'name' => 'กระเป๋าสะพายข้างผ้าแคนวาส', 'price' => '99', 'icons' => [['text' => 'Selected by Lazada']]]),
            $this->row(['itemId' => '100004', 'name' => 'ไฟแช็กรูปปืน', 'price' => '99']),
            $this->row(['itemId' => '100005', 'name' => 'tripod ขาตั้งกล้องมือถือ', 'price' => '99', 'itemSoldCntShow' => '1.2K sold']),
        ]]);
        $this->assertSame(['100002', '100005'], collect(app(SourcingSelector::class)->pick('lazada', $items, 10))->pluck('item_id')->sort()->values()->all());
        $this->assertSame(408200, LazadaSource::soldCount('408.2K sold*'));
        $this->assertSame(15000, LazadaSource::soldCount('ขายแล้ว 1.5 หมื่น ชิ้น'));
    }

    public function test_links_outside_lazada_are_never_opened_or_downloaded(): void
    {
        $source = new LazadaSource;
        $this->assertSame('123456789', $source->parseUrl('https://www.lazada.co.th/products/x-i123456789-s99.html?spm=1')['item_id']);
        $this->assertNull($source->parseUrl('https://www.lazada.co.th.evil.com/products/x-i123456789.html'));
        $this->assertNull($source->imageUrl('https://evillazcdn.com/a.jpg'));
        $this->assertNull($source->imageUrl('http://169.254.169.254/a.jpg'));
        $this->assertNotNull($source->imageUrl('//th-test-11.slatic.net/p/a.jpg'));
    }

    public function test_an_expired_lease_goes_back_to_the_queue_and_a_late_result_is_ignored(): void
    {
        $this->keyword();
        app(SourcingPlanner::class)->run();
        $first = $this->claim('search');
        $this->travel(5)->minutes();
        $second = $this->claim('search');
        $this->assertSame($first['id'], $second['id']);

        $this->finish($first, ['items' => [$this->row()]]);
        $this->assertSame('leased', SourcingJob::where('public_id', $first['id'])->value('status'));
    }

    public function test_background_pages_are_spaced_out_but_waiting_people_are_served_at_once(): void
    {
        SourcingSettings::save(['page_gap_seconds' => 60]);
        $queue = app(SourcingQueue::class);
        foreach (['ก', 'ข'] as $word) {
            $queue->push('lazada', SourcingJob::SEARCH, SourcingJob::ORIGIN_AUTO, ['keyword' => $word, 'page' => 1], SourcingJob::PRIORITY_AUTO);
        }
        $this->assertSame('ก', $this->claim('search')['payload']['keyword']);
        $this->api('claim', ['wait' => 0])->assertOk()->assertJsonPath('job', null);

        $queue->push('lazada', SourcingJob::SEARCH, SourcingJob::ORIGIN_EVE, ['keyword' => 'ลูกค้ารอ', 'page' => 1], SourcingJob::PRIORITY_CUSTOMER);
        $this->assertSame('ลูกค้ารอ', $this->claim('search')['payload']['keyword']);

        $this->travel(80)->seconds();
        $this->assertSame('ข', $this->claim('search')['payload']['keyword']);
    }

    public function test_a_paid_order_is_queued_to_buy_and_a_cost_rise_needs_a_person(): void
    {
        $source = $this->publish();
        $order = $this->order($source, '23924846227', 2);
        $this->assertSame(0, SourcingPurchase::count(), 'ยังไม่จ่ายต้องไม่เข้าคิว');

        $order->update(['payment_status' => 'paid', 'status' => 'paid']);
        app(SourcingPurchases::class)->reconcile();
        $purchase = SourcingPurchase::sole();
        $this->assertSame('23924846227', $purchase->sku_id);
        $this->assertEqualsWithDelta(303, $purchase->expected_cost, 0.001);

        $job = $this->claim('product');
        $this->finish($job, $this->pdp(['23924846227' => ['price' => 350]]));
        $this->assertSame(SourcingPurchase::ATTENTION, $purchase->fresh()->status);
        $this->assertSame(1, Product::where('external_product_id', '23924846227')->value('stock_quantity'), 'ที่ขายไปแล้ว 2 จาก 3 ต้องไม่กลับมาขายซ้ำ');

        $order->fresh()->update(['status' => 'cancelled']);
        $this->assertSame(SourcingPurchase::CANCELLED, $purchase->fresh()->status);
    }

    public function test_the_admin_buys_and_ships_and_the_customer_order_becomes_shipped(): void
    {
        $source = $this->publish();
        $order = $this->order($source, '23924846227', 1);
        $order->update(['payment_status' => 'paid', 'status' => 'paid']);
        $purchase = SourcingPurchase::sole();
        $admin = $this->admin();
        $url = route('admin.lazada-hub.sourcing.purchases.update', $purchase);

        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk()->assertSee('ผู้รับทดสอบ');
        $this->actingAs($admin)->put($url, ['action' => 'shipped', 'tracking_number' => 'TH1', 'carrier' => 'Flash'])->assertSessionHasErrors('purchase');
        $this->actingAs($admin)->put($url, ['action' => 'ordered', 'external_order_no' => 'LZ-1', 'actual_cost' => 303])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put($url, ['action' => 'shipped', 'tracking_number' => 'TH1', 'carrier' => 'Flash'])->assertSessionHasNoErrors();

        $this->assertSame(SourcingPurchase::SHIPPED, $purchase->fresh()->status);
        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame('TH1', $order->fresh()->tracking_number);
    }

    public function test_a_machine_asked_to_verify_rests_and_gets_one_page_to_try_when_the_rest_is_over(): void
    {
        app(SourcingQueue::class)->push('lazada', SourcingJob::SEARCH, SourcingJob::ORIGIN_AUTO, ['keyword' => 'ก', 'page' => 1], SourcingJob::PRIORITY_AUTO);
        $admin = $this->admin();
        $alerts = fn () => \Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $admin->id)->count()
            + (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'user_id') ? \Illuminate\Support\Facades\DB::table('notifications')->where('user_id', $admin->id)->count() : 0);
        $state = ['captcha' => true, 'captcha_url' => 'https://www.lazada.co.th/x', 'captcha_tries' => 1, 'captcha_retry_in' => 7200];

        $this->api('claim', ['wait' => 0, 'state' => $state])->assertOk()->assertJsonPath('job', null);
        $worker = $this->worker->fresh();
        $this->assertTrue($worker->captcha);
        $this->assertTrue($worker->captcha_retry_at->isFuture());
        $this->assertSame(0, $alerts(), 'พักรอบแรกและไม่มีลูกค้ารอ ต้องไม่กวนใคร');

        $job = $this->api('claim', ['wait' => 0, 'state' => ['captcha_trial' => true, 'captcha_retry_in' => 0] + $state])->assertOk()->json('job');
        $this->assertNotNull($job);
        $this->assertTrue($this->worker->fresh()->captcha, 'ยังไม่รู้ผลต้องยังถือว่าติดอยู่');
        $this->finish($job, null, 'captcha');
        $this->assertSame('queued', SourcingJob::sole()->status);

        $this->api('claim', ['wait' => 0, 'state' => ['captcha_tries' => 3] + $state])->assertOk();
        $this->assertGreaterThan(0, $alerts(), 'ลองเองไม่ผ่านหลายรอบต้องขอให้คนช่วย');
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.index'))->assertOk()->assertSee('จะลองใหม่เอง');

        $this->api('claim', ['wait' => 0, 'state' => ['captcha' => false]])->assertOk()->assertJsonPath('job.id', $job['id']);
        $this->assertFalse($this->worker->fresh()->captcha);
        $this->assertTrue($this->worker->fresh()->slow_until->isFuture());
    }

    public function test_a_price_is_checked_again_when_the_flash_sale_ends_or_a_customer_takes_an_old_one(): void
    {
        $page = $this->pdp();
        $page['fields']['flashSale'] = ['23924846227' => ['start' => -1000, 'end' => 7200000], '23924846228' => ['start' => 5000, 'end' => 60000]];
        $source = $this->publish();
        app(SourcingPublisher::class)->refresh($source, (new LazadaSource)->product($page));
        $this->assertEqualsWithDelta(121, now()->diffInMinutes($source->fresh()->next_check_at), 1);

        $child = Product::where('parent_product_id', $source->product_id)->where('external_product_id', '23924846227')->firstOrFail();
        $planner = app(SourcingPlanner::class);
        $this->assertFalse($planner->checkBeforeBuying($child->id), 'เพิ่งตรวจไปไม่ต้องตรวจซ้ำ');

        $this->travel(3)->hours();
        \App\Models\ShoppingCart::create(['user_id' => User::factory()->create()->id, 'product_id' => $child->id, 'quantity' => 1]);
        $this->assertSame(SourcingJob::PRIORITY_SOON, SourcingJob::sole()->priority);
        SourcingPlanner::checkCart([$child, null]);
        $this->assertSame(1, SourcingJob::count(), 'คนถัดไปใช้ผลรอบเดียวกัน');
    }

    public function test_the_official_api_only_signals_which_page_to_read_again(): void
    {
        $source = $this->publish();
        $platform = \App\Models\MarketplacePlatform::query()->first() ?? \App\Models\MarketplacePlatform::forceCreate(['name' => 'Lazada', 'slug' => 'lazada']);
        \App\Models\MarketplaceAccount::forceCreate(['user_id' => User::factory()->create()->id, 'platform_id' => $platform->id, 'account_name' => 'ทดสอบ',
            'app_key' => 'k', 'app_secret' => 's', 'status' => 'active', 'additional_credentials' => ['user_token' => 't']]);
        $price = 265;
        \Illuminate\Support\Facades\Http::fake(function () use (&$price) {
            return \Illuminate\Support\Facades\Http::response($price === null ? ['code' => 'ApiCallLimit', 'message' => 'x'] : ['code' => '0', 'result' => ['data' => [
                ['productId' => self::ITEM, 'productName' => 'พัดลม', 'discountPrice' => $price, 'stock' => 40, 'outOfStock' => false],
            ]]]);
        });
        $watch = app(\App\Services\Sourcing\SourcingWatch::class);

        $this->assertSame(['asked' => 1, 'seen' => 1, 'changed' => 0, 'error' => null], $watch->run());
        $this->assertSame(0, $watch->run()['changed']);
        $price = 299;
        $this->assertSame(1, $watch->run()['changed']);
        $this->assertSame(SourcingJob::PRIORITY_SOON, SourcingJob::sole()->priority);
        $this->assertEqualsWithDelta(265, $source->fresh()->cost, 0.001, 'ตัวเลขจาก API ห้ามใช้เป็นทุนโดยตรง');
        $price = null;
        $this->assertNotNull($watch->run()['error']);
    }

    public function test_a_purchase_that_would_go_wrong_is_stopped_and_checked_again(): void
    {
        $source = $this->publish();
        $order = $this->order($source, '23924846227', 1);
        $order->update(['shipping_address_snapshot' => ['recipient_name' => 'ก', 'phone_number' => '', 'address_line_1' => '9 ซอยเก่า', 'province' => 'เชียงใหม่']]);
        $order->update(['payment_status' => 'paid', 'status' => 'paid']);
        $purchase = SourcingPurchase::sole();
        $this->assertSame(SourcingPurchase::ATTENTION, $purchase->status);
        $this->assertStringContainsString('เบอร์โทร', $purchase->note);
        $this->assertStringEndsWith('-i'.self::ITEM.'-s23924846227.html', $purchase->buyUrl());

        // ราคาปกติแต่ที่อยู่ยังขาด ต้องไม่กลับไปเป็น "พร้อมสั่ง"
        $this->finish($this->claim('product'), $this->pdp());
        $this->assertSame(SourcingPurchase::ATTENTION, $purchase->fresh()->status);

        $order->fresh()->update(['shipping_address_snapshot' => ['phone_number' => '0811111111'] + $order->fresh()->shipping_address_snapshot]);
        $purchases = app(SourcingPurchases::class);
        $this->assertSame(0, $purchases->recheckOpen(), 'เพิ่งตรวจไปไม่ถี่');
        $this->travel(3)->hours();
        $this->assertSame(1, $purchases->recheckOpen());
        $this->finish($this->claim('product'), $this->pdp());
        $this->assertSame(SourcingPurchase::WAITING, $purchase->fresh()->status);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk()->assertSee('9 ซอยเก่า เชียงใหม่')->assertSee('กำไรหลังหัก VAT');
        $this->actingAs($admin)->put(route('admin.lazada-hub.sourcing.purchases.update', $purchase), ['action' => 'recheck'])->assertSessionHas('success');

        $other = $this->order($source, '23924846229', 1);
        $other->update(['payment_status' => 'paid', 'status' => 'paid']);
        $purchases->markOrdered(SourcingPurchase::where('order_id', $other->id)->sole(), 'LZ-9', null, $admin->id);
        $this->actingAs($admin)->put(route('admin.lazada-hub.sourcing.purchases.update', $purchase), ['action' => 'ordered', 'external_order_no' => ' LZ-9 '])->assertSessionHasErrors('external_order_no');
        $this->assertSame(SourcingPurchase::WAITING, $purchase->fresh()->status);
    }

    public function test_the_machine_prepares_an_order_and_pays_only_after_the_admin_approves(): void
    {
        [$order, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        $buyer = app(SourcingBuyer::class);

        $this->api('claim', ['wait' => 0, 'version' => '1.3.0'])->assertJsonPath('job', null);
        $this->assertNull($buyer->plan(), 'ส่วนขยายรุ่นเก่าสั่งซื้อไม่เป็น');
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0']);

        $this->assertFalse($buyer->plan()->payload['place']);
        $this->assertNull($buyer->plan(), 'ทำทีละรายการ');
        $this->api('claim', ['wait' => 0, 'state' => ['captcha' => true, 'captcha_trial' => true]])->assertJsonPath('job', null);
        $job = $this->claim('order');
        $this->assertStringNotContainsString('0812345678', json_encode(SourcingJob::where('type', 'order')->sole()->payload), 'ที่อยู่ลูกค้าต้องไม่ค้างในตารางงาน');
        $this->assertSame(['0812345678', 'สีลม', '10500'], [$job['payload']['recipient']['phone'], $job['payload']['recipient']['sub_district'], $job['payload']['recipient']['postal_code']]);
        $this->assertStringContainsString('-s23924846227.html', $job['payload']['url']);
        $this->assertSame(300, $job['lease_seconds']);
        $this->allow($job)->assertJsonPath('go', false);
        $this->finish($job, ['placed' => false, 'total' => 303, 'balance' => 0, 'payment' => 'wallet']);

        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasErrors('purchase');
        $purchase->refresh()->update(['wallet_balance' => 1000]);
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk()->assertSee('อนุมัติจ่าย 303.00 บาท');
        $this->travel(6)->minutes();
        $this->api('claim', ['wait' => 0]);
        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasNoErrors();

        $job = $this->claim('order');
        $this->assertTrue($job['payload']['place']);
        $this->assertEqualsWithDelta(303, $job['payload']['max_total'], 0.001);
        $this->allow($job, ['payment' => 'cod'])->assertJsonPath('go', false);
        $this->allow($job, ['total' => 304])->assertJsonPath('go', false);
        $this->allow($job, ['balance' => 302])->assertJsonPath('go', false);
        $this->allow($job, ['quantity' => 2])->assertJsonPath('go', false);
        $this->allow($job)->assertJsonPath('go', true);
        $this->allow($job)->assertJsonPath('go', false);
        $this->finish($job, ['placed' => true, 'paid' => true, 'total' => 303, 'balance' => 1000, 'order_no' => '1234567890123']);

        $purchase->refresh();
        $this->assertSame([SourcingPurchase::ORDERED, '1234567890123', 303.0], [$purchase->status, $purchase->external_order_no, $purchase->actual_cost]);
        $this->assertEqualsWithDelta(303, SourcingBuyer::spentToday(), 0.001);
        $this->assertNull($buyer->plan());
    }

    public function test_a_machine_lost_after_pressing_buy_never_buys_again(): void
    {
        [$order, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        $purchase->update(['prepared_at' => now(), 'prepared_total' => 303, 'wallet_balance' => 1000, 'approved_at' => now(), 'approved_by' => $admin->id]);
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0']);
        app(SourcingBuyer::class)->plan();
        $job = $this->claim('order');
        $this->allow($job)->assertJsonPath('go', true);

        $this->travel(6)->minutes();
        $this->api('claim', ['wait' => 0]);
        $this->assertSame('failed', SourcingJob::where('type', 'order')->sole()->status);
        app(SourcingPurchases::class)->priceChecked(SourcedProduct::sole(), (new LazadaSource)->product($this->pdp()));
        $purchase->refresh();
        $this->assertSame(SourcingPurchase::ATTENTION, $purchase->status, 'ตรวจราคาผ่านต้องไม่ปลดล็อกรายการที่อาจจ่ายไปแล้ว');
        $this->assertStringContainsString('ห้ามสั่งซ้ำ', $purchase->note);
        $this->actingAs($admin)->put($url, ['action' => 'retry']);
        $this->assertNull(app(SourcingBuyer::class)->plan());

        $order->fresh()->update(['status' => 'cancelled']);
        $this->assertSame(SourcingPurchase::ATTENTION, $purchase->fresh()->status, 'ลูกค้ายกเลิกแล้วแต่เงินอาจออกไปแล้ว ต้องให้คนดู');
        $this->actingAs($admin)->put($url, ['action' => 'ordered', 'external_order_no' => '99887766'])->assertSessionHasNoErrors();
    }

    public function test_the_payment_chosen_in_the_extension_is_the_only_one_that_may_pay(): void
    {
        [, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        $claim = fn (array $state = []) => $this->api('claim', ['wait' => 0, 'version' => '1.4.0', 'state' => $state])->assertOk();
        $claim(['payment' => 'card', 'addresses' => 2]);
        $this->assertSame(['card', 2], [$this->worker->fresh()->payment, $this->worker->fresh()->addresses_left]);
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.index'))->assertOk()->assertSee('จ่ายที่ Lazada ด้วยบัตรที่บันทึกไว้ใน Lazada')->assertSee('ที่อยู่ลูกค้าค้างในสมุดที่อยู่ Lazada 2 รายการ');

        $buyer = app(SourcingBuyer::class);
        $buyer->plan();
        // บัตรไม่บอกยอดคงเหลือ ต้องไม่ถูกมองว่าเงินไม่พอ
        $this->finish($this->claim('order'), ['placed' => false, 'total' => 303, 'balance' => null, 'payment' => 'card']);
        $this->assertNull($buyer->blocker($purchase->fresh()));
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk()->assertSee('จ่ายด้วยบัตรที่บันทึกไว้ใน Lazada')->assertDontSee('จากวอลเลต');
        $this->travel(6)->minutes();
        $claim(['payment' => 'card']);
        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasNoErrors();

        $job = $this->claim('order');
        $card = ['payment' => 'card', 'balance' => null];
        $this->allow($job)->assertJsonPath('go', false);
        $this->allow($job, ['payment' => 'cod', 'balance' => null])->assertJsonPath('go', false);
        $this->worker->fresh()->update(['payment' => 'truemoney']);
        $this->allow($job, ['payment' => 'truemoney', 'balance' => null])->assertJsonPath('go', false)->assertJsonPath('reason', 'วิธีจ่ายเปลี่ยนไปจากที่อนุมัติไว้ กรุณาเตรียมและอนุมัติใหม่');
        $this->worker->fresh()->update(['payment' => 'card']);
        $this->allow($job, $card)->assertJsonPath('go', true);
        $this->finish($job, ['placed' => true, 'paid' => false, 'needs_person' => true, 'total' => 303, 'balance' => null, 'payment' => 'card', 'order_no' => null]);
        $this->assertSame([SourcingPurchase::ATTENTION, 'card'], [$purchase->fresh()->status, $purchase->fresh()->payment_method]);
        $this->assertStringContainsString('รอคนยืนยันรหัส', $purchase->fresh()->note);
    }

    public function test_an_unknown_payment_falls_back_to_the_wallet_and_the_wallet_must_show_its_balance(): void
    {
        [, $purchase, $admin] = $this->paidOrderReadyToBuy();
        $purchase->update(['prepared_at' => now(), 'prepared_total' => 303, 'wallet_balance' => 1000, 'approved_at' => now(), 'approved_by' => $admin->id]);
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0', 'state' => ['payment' => 'cod']])->assertOk();
        app(SourcingBuyer::class)->plan();
        $job = $this->claim('order');
        $this->allow($job, ['payment' => 'cod'])->assertJsonPath('go', false);
        $this->allow($job, ['balance' => null])->assertJsonPath('go', false);
        $this->allow($job)->assertJsonPath('go', true);
    }

    public function test_the_parcel_number_found_at_lazada_ships_the_customer_order_with_the_right_carrier_link(): void
    {
        [$order, $purchase, $admin] = $this->orderedAtLazada();
        $tracking = app(SourcingTracking::class);

        $this->assertSame(0, $tracking->plan(), 'เพิ่งสั่งไม่ต้องรีบเช็ก');
        $this->travel(2)->hours();
        $this->api('claim', ['wait' => 0, 'version' => '1.3.0']);
        $this->assertSame(0, $tracking->plan(), 'ส่วนขยายรุ่นเก่าเช็กพัสดุไม่เป็น');
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0']);
        $this->assertSame(1, $tracking->plan());
        $tracking->plan();
        $this->assertSame(1, SourcingJob::where('type', 'track')->count(), 'งานเดิมยังค้างต้องไม่ซ้ำ');
        $this->api('claim', ['wait' => 0, 'state' => ['captcha' => true, 'captcha_trial' => true]])->assertJsonPath('job', null);

        $job = $this->claim('track');
        $this->assertSame(['order_no' => '1234567890123'], $job['payload']);
        $this->finish($job, $this->lazadaOrder([]));
        $this->assertSame([SourcingPurchase::ORDERED, 'ร้านยังไม่ส่งของ'], [$purchase->fresh()->status, $purchase->fresh()->tracking_status]);
        $this->assertSame(0, $tracking->plan(), 'เพิ่งเช็กไป');

        $this->travel(4)->hours();
        $this->api('claim', ['wait' => 0]);
        $this->assertSame(1, $tracking->plan());
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel()]));
        $purchase->refresh();
        $order->refresh();
        $this->assertSame([SourcingPurchase::SHIPPED, 'TH0123456789A', 'Flash TH TAP', 'อยู่กับบริษัทขนส่ง'], [$purchase->status, $purchase->tracking_number, $purchase->carrier, $purchase->tracking_status]);
        $this->assertSame(['shipped', 'TH0123456789A'], [$order->status, $order->tracking_number]);
        $this->assertSame('https://www.flashexpress.co.th/fle/tracking?se=TH0123456789A', $order->tracking_url);
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases', ['status' => 'shipped']))->assertOk()
            ->assertSee('https://www.flashexpress.co.th/fle/tracking?se=TH0123456789A', false)->assertSee('เช็กพัสดุตอนนี้');

        $this->travel(13)->hours();
        $this->api('claim', ['wait' => 0]);
        $this->assertSame(1, $tracking->plan());
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel(['delivered' => true, 'status' => 'สินค้าส่งแล้ว'])]));
        $this->assertNotNull($purchase->fresh()->parcel_delivered_at);
        $this->assertSame('shipped', $order->fresh()->status, 'ลูกค้าเป็นคนยืนยันรับของ');
        $this->travel(13)->hours();
        $this->api('claim', ['wait' => 0]);
        $this->assertSame(0, $tracking->plan(), 'ถึงแล้วเลิกตาม');
    }

    public function test_an_order_lazada_cancelled_or_that_is_not_ours_goes_to_a_person(): void
    {
        [$order, $purchase, $admin, $url] = $this->orderedAtLazada();
        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel()], ['item_id' => '999']));
        $this->assertSame(SourcingPurchase::ORDERED, $purchase->fresh()->status);
        $this->assertStringContainsString('ไม่มีสินค้าที่ลูกค้าซื้อ', $purchase->fresh()->tracking_note);

        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel(['provider' => ''])]));
        $this->assertSame(SourcingPurchase::ORDERED, $purchase->fresh()->status, 'ไม่รู้ขนส่งห้ามเดา');

        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->claim('track'), null, 'login');
        $this->assertStringContainsString('ไม่สำเร็จ', $purchase->fresh()->tracking_note);

        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->claim('track'), $this->lazadaOrder([], ['status' => 'cancel']));
        $this->assertSame([SourcingPurchase::ATTENTION, 'ยกเลิก'], [$purchase->fresh()->status, $purchase->fresh()->tracking_status]);
        $this->assertSame('paid', $order->fresh()->status);
        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHasErrors('purchase');
    }

    public function test_a_carrier_typed_wrong_by_hand_is_corrected_from_lazada(): void
    {
        [$order, $purchase, $admin, $url] = $this->orderedAtLazada();
        $this->actingAs($admin)->put($url, ['action' => 'shipped', 'tracking_number' => 'TH0123456789A', 'carrier' => 'Kerry'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('kex-express', $order->fresh()->tracking_url);

        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel()]));
        $this->assertStringContainsString('flashexpress', $order->fresh()->tracking_url);

        $this->actingAs($admin)->put($url, ['action' => 'track']);
        $this->finish($this->claim('track'), $this->lazadaOrder([$this->parcel(['number' => 'TH9999999999B'])]));
        $this->assertSame('TH0123456789A', $order->fresh()->tracking_number, 'เลขไม่ตรงให้คนตรวจ ไม่ทับเอง');
        $this->assertStringContainsString('ไม่ตรงกับเลขที่บันทึกไว้', $purchase->fresh()->tracking_note);
    }

    public function test_the_machine_that_prepared_an_order_is_the_only_one_that_pays_and_follows_it(): void
    {
        [, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        [$second, $secondToken] = SourcingWorker::issue('เครื่องที่สอง');
        $first = $this->token;
        $buyer = app(SourcingBuyer::class);
        $tracking = app(SourcingTracking::class);
        // แค่ทักทาย ไม่รับงาน แล้วกลับมาพูดในนามเครื่องแรก
        $online = function (string ...$tokens) use ($first, $secondToken) {
            foreach ($tokens as $token) {
                $this->token = $token;
                $this->api('hello', ['version' => '1.4.0', 'works' => true, 'payment' => $token === $secondToken ? 'card' : 'wallet'])->assertOk();
            }
            $this->token = $first;
        };

        $online($first, $secondToken);
        $buyer->plan();
        $this->finish($this->claim('order'), ['placed' => false, 'total' => 303, 'balance' => 1000, 'payment' => 'wallet']);
        $this->assertSame($this->worker->id, $purchase->fresh()->worker_id);
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk()
            ->assertSee('เครื่อง เครื่องทดสอบ เตรียมไว้แล้ว')->assertSee('เครื่อง เครื่องที่สอง จ่ายด้วยบัตร')->assertSee('เครื่องนั้นจ่ายและเช็กพัสดุ');

        $this->travel(6)->minutes();
        $online($first, $secondToken);
        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertNull($this->pollAs($secondToken, 'card'), 'เครื่องอื่นรับงานจ่ายแทนไม่ได้');
        $this->token = $first;
        $job = $this->claim('order');
        // เครื่องที่กำลังสั่งซื้อเงียบได้หลายนาที ต้องไม่ถูกมองว่าหาย
        $this->travel(3)->minutes();
        $online($secondToken);
        $this->assertFalse($buyer->waitsForMachine($purchase->fresh()));
        $this->allow($job)->assertJsonPath('go', true);
        $this->finish($job, ['placed' => true, 'paid' => true, 'total' => 303, 'balance' => 1000, 'order_no' => '1234567890123']);
        $this->assertSame([SourcingPurchase::ORDERED, $this->worker->id], [$purchase->fresh()->status, $purchase->fresh()->worker_id]);

        $this->travel(2)->hours();
        $online($secondToken);
        $this->assertSame(0, $tracking->plan(), 'รอเครื่องที่สั่ง ไม่เปิดจากบัญชีอื่น');
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases', ['status' => 'ordered']))->assertOk()
            ->assertSee('บัญชีในเครื่อง เครื่องทดสอบ')->assertSee('จะเช็กพัสดุต่อเมื่อเครื่องนี้กลับมา');
        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('error', fn ($text) => str_contains($text, 'เครื่องทดสอบ'));
        $this->assertNull($this->pollAs($secondToken, 'card'));
        $online($first);
        $this->finish($this->claim('track'), $this->lazadaOrder([]));

        // ยกเลิกโทเคนของเครื่องที่สั่ง: ให้เครื่องที่เหลือลอง และจำเครื่องที่เปิดเจอ
        $this->travel(4)->hours();
        $online($first, $secondToken);
        $tracking->plan();
        $this->worker->delete();
        $this->assertNull($this->pollAs($secondToken, 'card'));
        $tracking->plan();
        $job = $this->pollAs($secondToken, 'card');
        $this->assertSame('track', $job['type'] ?? null);
        $this->finish($job, $this->lazadaOrder([$this->parcel()]));
        $this->assertSame([SourcingPurchase::SHIPPED, $second->id], [$purchase->fresh()->status, $purchase->fresh()->worker_id]);
    }

    public function test_an_approved_order_waits_for_its_machine_without_blocking_others_and_can_be_moved(): void
    {
        [, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        [$second, $secondToken] = SourcingWorker::issue('เครื่องที่สอง');
        $first = $this->token;
        $buyer = app(SourcingBuyer::class);
        $this->pollAs($first, 'wallet');
        $buyer->plan();
        $this->finish($this->claim('order'), ['placed' => false, 'total' => 303, 'balance' => 1000, 'payment' => 'wallet']);
        $this->travel(6)->minutes();
        $this->pollAs($first, 'wallet');
        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame($this->worker->id, SourcingJob::where('type', 'order')->where('status', 'queued')->sole()->for_worker_id);

        // เครื่องแรกดับก่อนรับงาน · รายการของลูกค้าคนอื่นยังเดินต่อที่เครื่องที่สอง
        $this->travel(6)->minutes();
        $other = $purchase->replicate(['prepared_at', 'prepared_total', 'approved_at', 'approved_by', 'worker_id', 'payment_method', 'wallet_balance'])
            ->fill(['cost_checked_at' => now()]);
        $other->order_item_id = $this->order(SourcedProduct::sole(), '23924846228', 1)->items()->value('id');
        $other->save();
        $this->pollAs($secondToken, 'card');
        $this->assertSame($other->id, $buyer->plan()->payload['purchase_id']);
        $this->finish($this->pollAs($secondToken, 'card'), ['placed' => false, 'total' => 303, 'balance' => null, 'payment' => 'card']);
        $this->assertSame([$this->worker->id, $second->id], [$purchase->fresh()->worker_id, $other->fresh()->worker_id]);
        $this->assertNotNull($purchase->fresh()->approved_at);

        $this->travel(6)->minutes();
        $this->pollAs($secondToken, 'card');
        $this->assertNull($buyer->plan());
        $page = $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.purchases'))->assertOk();
        $page->assertSee('แต่เครื่อง เครื่องทดสอบ ยังไม่พร้อม')->assertDontSee('กำลังจะสั่งซื้อ อย่าสั่งเองซ้ำ');

        // แอดมินไม่รอ: ย้ายไปเครื่องที่พร้อม ต้องเห็นยอดและอนุมัติใหม่
        $this->actingAs($admin)->put($url, ['action' => 'retry'])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$purchase->fresh()->worker_id, $purchase->fresh()->approved_at]);
        $job = $this->pollAs($secondToken, 'card');
        $this->assertSame([$purchase->id, false], [$job['payload']['purchase_id'], $job['payload']['place']]);
        $this->finish($job, ['placed' => false, 'total' => 303, 'balance' => null, 'payment' => 'card']);
        $this->assertSame($second->id, $purchase->fresh()->worker_id);
    }

    public function test_a_removed_machine_gives_its_unpaid_orders_back_and_a_hand_made_order_belongs_to_no_machine(): void
    {
        [, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        [$second, $secondToken] = SourcingWorker::issue('เครื่องที่สอง');
        $first = $this->token;
        $buyer = app(SourcingBuyer::class);
        $this->pollAs($first, 'wallet');
        $buyer->plan();
        $this->finish($this->claim('order'), ['placed' => false, 'total' => 303, 'balance' => 1000, 'payment' => 'wallet']);
        // เปลี่ยนเครื่องแรกไปเลือกสินค้าอย่างเดียว = เลิกรับงาน
        $this->api('hello', ['version' => '1.4.0', 'works' => false])->assertOk();
        $this->actingAs($admin)->put($url, ['action' => 'approve'])->assertSessionHasErrors('purchase');

        $this->travel(6)->minutes();
        $this->pollAs($secondToken, 'card');
        $this->assertFalse($buyer->plan()->payload['place']);
        $this->finish($this->pollAs($secondToken, 'card'), ['placed' => false, 'total' => 303, 'balance' => null, 'payment' => 'card']);
        $this->assertSame($second->id, $purchase->fresh()->worker_id);

        app(SourcingPurchases::class)->markOrdered($purchase->fresh(), '1234567890123', 303, $admin->id);
        $this->assertNull($purchase->fresh()->worker_id, 'คนสั่งเอง ไม่รู้ว่าใช้บัญชีไหน');
        $this->actingAs($admin)->put($url, ['action' => 'track'])->assertSessionHas('success');
        $this->finish($this->pollAs($secondToken, 'card'), $this->lazadaOrder([]));
        $this->assertSame($second->id, $purchase->fresh()->worker_id);
    }

    public function test_spending_caps_the_stop_button_and_failures_keep_the_money_safe(): void
    {
        [$order, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        $buying = route('admin.lazada-hub.sourcing.buying');
        $this->actingAs($admin)->put($buying, ['buy_mode' => 'auto'])->assertSessionHasErrors('buy_mode');
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0']);
        $buyer = app(SourcingBuyer::class);
        $buyer->plan();
        $this->finish($this->claim('order'), null, 'address');
        $this->assertNotNull($purchase->fresh()->buy_note);
        $this->travel(6)->minutes();
        $this->api('claim', ['wait' => 0]);
        $this->assertNull($buyer->plan(), 'ปัญหาที่ต้องให้คนแก้ ห้ามวนเปิดหน้าสั่งซื้อ');

        $purchase->refresh()->update(['buy_note' => null]);
        SourcingSettings::save(['buy_mode' => 'auto', 'buy_max_day' => 300]);
        $buyer->plan();
        $job = $this->claim('order');
        $this->allow($job)->assertJsonPath('go', false);
        SourcingSettings::save(['buy_max_day' => 5000, 'buy_max_order' => 300]);
        $this->allow($job)->assertJsonPath('go', false);
        SourcingSettings::save(['buy_max_order' => 1000]);
        $this->actingAs($admin)->put($buying, ['buy_mode' => 'off'])->assertSessionHasNoErrors();
        $this->allow($job)->assertJsonPath('go', false);
        SourcingSettings::save(['buy_mode' => 'auto']);
        $order->fresh()->update(['status' => 'cancelled']);
        $this->allow($job)->assertJsonPath('go', false);
        $this->assertNull($purchase->fresh()->placing_at);
        $this->assertSame(SourcingPurchase::CANCELLED, $purchase->fresh()->status);
    }

    public function test_eve_searches_only_while_a_machine_is_ready_and_returns_what_was_added(): void
    {
        $eve = app(EveSourcing::class);
        $this->assertNull($eve->start('พัดลมพกพา', null, 'u1'), 'ไม่มีเครื่องออนไลน์ต้องไม่รับปาก');

        $this->api('hello');
        ProductCategory::create(['name' => 'ของใช้ในบ้าน', 'slug' => 'home-appliances', 'is_active' => true]);
        $this->assertNull($eve->start('ปืนอัดลม', null, 'u1'));
        $id = $eve->start('พัดลมพกพา', null, 'u1');
        $this->assertSame($id, $eve->start('พัดลมพกพา', null, 'u2'), 'คำเดิมใช้ผลเดิม');
        $this->getJson("/eve/sourcing/{$id}")->assertOk()->assertJsonPath('data.state', 'searching');

        $this->finish($this->claim('search'), ['items' => [$this->row()]]);
        $this->finish($this->claim('product'), $this->pdp());
        $this->getJson("/eve/sourcing/{$id}")->assertOk()->assertJsonPath('data.state', 'found')
            ->assertJsonPath('data.products.0.price', 364)->assertJsonPath('data.products.0.external', false);
    }

    public function test_the_eve_chat_hands_the_customer_a_search_to_wait_for(): void
    {
        $this->mock(\App\Services\FortuneAIService::class)->shouldReceive('chatWithCustomSystemPrompt')
            ->andReturn(['response' => 'เดี๋ยวหาให้นะคะ [FIND: เครื่องทำไอติมหลอด | 500]']);
        $ask = fn () => $this->postJson('/eve/chat', ['message' => 'อยากได้เครื่องทำไอติมหลอด งบ 500'])->assertOk()->json('data');

        $this->assertNull($ask()['search']['sourcing'] ?? null);

        $this->api('hello');
        $data = $ask();
        $this->assertSame(SourcingJob::sole()->public_id, $data['search']['sourcing']);
        $this->assertStringContainsString('ร้านพันธมิตร', $data['reply']);
        $this->assertEquals(500, SourcingJob::sole()->payload['budget']);
    }

    public function test_admin_pages_open_settings_save_and_customers_are_kept_out(): void
    {
        $this->publish();
        $this->keyword();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.index'))->assertOk()->assertSee('กำไรและราคาขาย');
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.keywords'))->assertOk()->assertSee('พัดลมพกพา');
        $this->actingAs($admin)->get(route('admin.lazada-hub.sourcing.extension'))->assertOk()->assertDownload('thaiprompt-sourcing.zip');

        $form = ['markup_percent' => 25, 'blocked_words' => 'ก'] + array_map(fn ($v) => is_bool($v) ? (int) $v : $v, SourcingSettings::all());
        $this->actingAs($admin)->put(route('admin.lazada-hub.sourcing.settings'), $form)->assertSessionHasNoErrors();
        $this->assertEquals(25, SourcingSettings::get('markup_percent'));
        $this->actingAs($admin)->put(route('admin.lazada-hub.sourcing.settings'), ['max_price' => 1] + $form)->assertSessionHasErrors('max_price');

        $this->actingAs($admin)->post(route('admin.lazada-hub.sourcing.workers.store'), ['name' => 'เครื่อง 250'])->assertSessionHas('sourcing_token');
        $this->actingAs($admin)->post(route('admin.lazada-hub.sourcing.import'), ['urls' => 'https://www.lazada.co.th/products/a-i777777.html https://example.com/x'])->assertSessionHas('success');
        $this->assertSame(1, SourcingJob::where('origin', 'manual')->count());

        $status = $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.lazada-hub.sourcing.index'))->status();
        $this->assertNotSame(200, $status);
    }

    // ---------------------------------------------------------------- คนเลือกจากหน้า Lazada

    public function test_picking_on_a_product_page_uses_the_checkout_price_without_any_coupon(): void
    {
        $data = $this->pdp();
        // ราคาที่หน้าเว็บโชว์หลังหักคูปองต้องไม่ถูกหยิบมาใช้
        foreach ($data['fields']['skuInfos'] as &$sku) {
            $sku['price'] += ['coupon' => ['priceNumber' => 99], 'finalPrice' => ['value' => 99]];
        }
        unset($sku);

        $quote = $this->api('picks/preview', ['platform' => 'lazada', 'data' => $data])->assertOk()->assertJsonPath('ok', true)->json('quote');
        $this->assertEquals([265, 312], $quote['cost']);
        $this->assertEquals([38, 38], $quote['shipping']);
        $this->assertNull($quote['problem']);
        $data['fields']['primaryKey']['skuId'] = '24968497533';
        $open = $this->api('picks/preview', ['platform' => 'lazada', 'data' => $data])->json('quote.selected');
        $this->assertEquals(['เงิน', 312, 38, $quote['price'][1]], [$open['name'], $open['cost'], $open['shipping'], $open['price']], 'ต้องบอกราคาของแบบที่เปิดอยู่ ไม่ใช่แบบถูกสุด');
        $this->assertSame(0, SourcedProduct::count(), 'ดูราคาอย่างเดียวต้องไม่ลงขาย');

        $item = $this->api('picks/add', ['platform' => 'lazada', 'data' => $data, 'category_id' => $this->category->id])->assertOk()->json('item');
        $source = SourcedProduct::sole();
        $this->assertSame('selling', $item['state']);
        $this->assertEquals([265, 38, 'manual'], [$source->cost, $source->shipping_cost, $source->origin]);
        $this->assertEquals($quote['price'][0], $source->product->price, 'ราคาที่ให้ดูก่อนกับราคาที่ลงขายต้องตรงกัน');
        $this->assertEquals($quote['price'], [$item['price'], $item['price_max']], 'ของหลายตัวเลือกต้องบอกทั้งราคาต่ำสุดและสูงสุด');
        $this->assertTrue($source->product->hasPriceRange());
        $this->blade('<x-theme-v4.product-card :product="$product" />', ['product' => $source->product])->assertSee('เริ่มต้น');
        $this->assertSame($this->category->id, $source->product->category_id);

        // เครื่องที่ใช้ซื้อจริงต้องเปิดยืนยันราคาอีกรอบ เผื่อคนเลือกเห็นราคาเฉพาะตัว
        $job = $this->claim('product');
        $this->assertSame('refresh', SourcingJob::where('public_id', $job['id'])->value('origin'));
        $this->finish($job, $this->pdp(['23924846227' => ['price' => 280], '23924846228' => ['price' => 280], '23924846230' => ['price' => 280]]));
        $this->assertEquals(280, $source->fresh()->cost);
    }

    public function test_pressing_add_again_updates_the_same_product_and_a_refused_one_says_why(): void
    {
        $this->pickPage()->assertJsonPath('ok', true);
        $this->pickPage()->assertJsonPath('ok', true);
        $this->assertSame(1, SourcedProduct::count());
        $this->assertSame(1, Product::whereNotNull('external_product_id')->whereNull('parent_product_id')->count());

        SourcingSettings::save(['blocked_words' => 'พัดลม']);
        $answer = $this->api('picks/preview', ['platform' => 'lazada', 'data' => $this->pdp()])->assertOk();
        $this->assertStringContainsString('พัดลม', $answer->json('quote.problem'));
        $this->api('picks/add', ['platform' => 'lazada', 'data' => ['fields' => []]])->assertOk()->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'หน้าสินค้าไม่มีชื่อหรือราคา อ่านข้อมูลไม่ครบ');
    }

    public function test_ticked_products_are_opened_one_by_one_and_their_listing_price_is_never_used(): void
    {
        SourcingSettings::save(['page_gap_seconds' => 60]);
        $this->publish();
        $url = fn (int $id) => "https://www.lazada.co.th/products/pdp-i{$id}.html";
        $urls = [$url((int) self::ITEM), ...array_map($url, range(700001, 700008)), $url(700001), 'https://evil.example/x-i700009.html'];
        $answer = $this->api('picks/queue', ['urls' => $urls, 'category_id' => $this->category->id])->assertOk();
        $this->assertSame([8, 2], [$answer->json('added'), $answer->json('skipped')]);
        $this->assertFalse($answer->json('machine'), 'ยังไม่มีเครื่องรับงานออนไลน์ต้องบอก');
        $this->assertSame(5, $answer->json('minutes'), '5 ชิ้นแรกชิ้นละ 15 วินาที อีก 3 ชิ้นเว้น 1 นาที');
        $this->assertSame([5, 3], [
            SourcingJob::where('priority', SourcingJob::PRIORITY_MANUAL)->count(), SourcingJob::where('priority', SourcingJob::PRIORITY_PICK)->count(),
        ], 'ชิ้นแรก ๆ ทำทันที ที่เหลือเว้นจังหวะ');
        $this->assertNull(SourcingJob::where('origin', 'manual')->first()->payload['price'] ?? null);

        // กดซ้ำไม่ซ้อนคิว
        $this->assertSame(0, $this->api('picks/queue', ['urls' => $urls])->json('added'));

        $this->finish($this->claim('product'), null, 'not_found');
        $items = $this->api('picks/check', ['platform' => 'lazada', 'item_ids' => [self::ITEM, '700001', '700002', '799999']])->assertOk()->json('items');
        $this->assertSame(['selling', 'failed', 'queued'], [$items[self::ITEM]['state'], $items['700001']['state'], $items['700002']['state']]);
        $this->assertArrayNotHasKey('799999', $items);

        // ที่ไม่สำเร็จเลือกใหม่ได้
        $this->assertSame(1, $this->api('picks/queue', ['urls' => [$url(700001)]])->json('added'));
    }

    public function test_a_browser_that_only_picks_never_counts_as_a_working_machine(): void
    {
        $this->api('hello', ['version' => '1.3.0', 'works' => false])->assertOk();
        $this->api('picks/check', ['platform' => 'lazada', 'item_ids' => []])->assertOk();
        $this->pickPage()->assertJsonPath('ok', true);
        $this->assertNull($this->worker->fresh()->last_seen_at);
        $this->assertFalse(SourcingWorker::anyReady());
        $this->actingAs($this->admin())->get(route('admin.lazada-hub.sourcing.index'))->assertOk()->assertSee('เลือกสินค้าเอง')->assertSee('เพิ่มสินค้าชนิดนี้');

        $this->worker->delete();
        foreach (['check', 'preview', 'add', 'queue'] as $path) {
            $this->api('picks/'.$path)->assertStatus(401);
        }
    }

    public function test_a_product_removed_from_the_shop_can_be_picked_again_unless_an_order_still_needs_it(): void
    {
        $source = $this->publish();
        $order = $this->order($source, '23924846227', 1);
        $source->product->delete();

        $this->assertStringContainsString('ออเดอร์ค้าง', $this->pickPage()->assertJsonPath('ok', false)->json('message'));
        $this->assertSame($source->id, SourcedProduct::sole()->id, 'ออเดอร์ที่ค้างยังต้องหาต้นทางเจอ');

        $order->update(['status' => 'cancelled']);
        $this->pickPage()->assertJsonPath('ok', true);
        $again = SourcedProduct::sole();
        $this->assertNotSame($source->product_id, $again->product_id);
        $this->assertTrue($again->product->is_active);
    }

    // ---------------------------------------------------------------- หมวดตาม Lazada

    public function test_a_kind_of_goods_we_have_no_category_for_gets_one_under_the_main_lazada_category(): void
    {
        $id = fn (string $slug, string $name, ?int $parent = null) => ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true, 'parent_id' => $parent])->id;
        $fashion = $id('fashion-and-apparel', 'แฟชั่นและเครื่องแต่งกาย');
        $food = $id('food-and-beverages', 'อาหารและเครื่องดื่ม');
        $coffee = $id('drink-coffee', 'กาแฟ', $id('desserts-drinks', 'ขนม ของหวาน เครื่องดื่ม'));
        $id('home-appliances', 'เครื่องใช้ไฟฟ้าในบ้าน');
        ProductCategory::withTrashed()->where('slug', 'like', 'lazada-%')->forceDelete();
        $categories = app(SourcingCategories::class);

        // มีหมวดที่เหมือนอยู่แล้ว ใช้ของเดิม
        $this->assertSame($fashion, $categories->match('เสื้อยืดคอกลม', ['แฟชั่นผู้ชาย', 'เสื้อ', '3001']));
        $this->assertSame($food, $categories->match('กาแฟคั่วบด', ['อาหารและเครื่องดื่ม', 'กาแฟ']));
        $this->assertNotSame($coffee, $categories->match('กาแฟคั่วบด', ['ของกินของใช้', 'กาแฟ']), 'กาแฟซองต้องไม่ไปอยู่กับกาแฟชงของร้านในพื้นที่');

        // ไม่มีหมวดที่เหมือน: ดูราคาอย่างเดียวไม่สร้าง ลงขายจึงสร้าง
        $data = $this->pdp();
        $data['fields']['tracking']['pdt_category'] = ['เครื่องครัวและเครื่องใช้บนโต๊ะอาหาร', 'อุปกรณ์ครัว', 'หม้อและกระทะ'];
        $before = ProductCategory::count();
        $this->assertNull($this->api('picks/preview', ['platform' => 'lazada', 'data' => $data])->assertOk()->json('quote.category_id'));
        $this->assertSame($before, ProductCategory::count());

        $this->api('picks/add', ['platform' => 'lazada', 'data' => $data])->assertOk()->assertJsonPath('ok', true);
        $made = SourcedProduct::sole()->product->category;
        $this->assertSame(['เครื่องครัวและเครื่องใช้บนโต๊ะอาหาร', 'สินค้าจาก Lazada', null], [$made->name, $made->parent->name, $made->parent->parent_id]);
        $this->assertSame('lazada-affiliate', $made->parent->slug);

        // ชิ้นต่อไปในหมวดเดียวกันใช้หมวดเดิม แม้แอดมินเปลี่ยนชื่อไปแล้ว
        $made->update(['name' => 'ของใช้ในครัว']);
        $this->assertSame($made->id, $categories->resolve('จานเซรามิก', ['เครื่องครัวและเครื่องใช้บนโต๊ะอาหาร', 'จาน']));
        // แอดมินปิดหมวดนั้น: ไม่สร้างกลับมา ลงหมวดหลักแทน
        $made->update(['is_active' => false]);
        $this->assertSame($made->parent_id, $categories->resolve('จานเซรามิก', ['เครื่องครัวและเครื่องใช้บนโต๊ะอาหาร', 'จาน']));
        $this->assertSame($made->parent_id, $categories->resolve('จานเซรามิก', ['Kitchen', '12345']), 'ชื่อที่ไม่ใช่ภาษาไทยไม่ตั้งเป็นหมวดในร้าน');
        $made->update(['is_active' => true]);

        // หน้าร้านของหมวดหลักเห็นของในหมวดย่อย · ร้านค้าเลือกหมวดของ Lazada ให้สินค้าตัวเองไม่ได้
        $this->withoutVite();
        $this->get(route('official-shop.category', 'lazada-affiliate'))->assertOk()->assertSee('พัดลมพกพา');
        $this->get(route('official-shop.index', ['category' => 'lazada-affiliate']))->assertOk()->assertSee('พัดลมพกพา');
        $this->get('/storefront?category=lazada-affiliate')->assertOk()->assertSee('พัดลมพกพา');
        $this->assertFalse(ProductCategory::forSellers()->whereIn('id', [$made->id, $made->parent_id])->exists());
    }

    // ---------------------------------------------------------------- หนึ่งสินค้า หลายตัวเลือก

    public function test_options_of_one_product_never_show_as_separate_products(): void
    {
        $this->withoutVite();
        $parent = $this->publish()->product;
        $child = Product::where('parent_product_id', $parent->id)->where('external_product_id', '23924846227')->firstOrFail();

        $listed = $this->get(route('official-shop.index'))->assertOk()->viewData('products');
        $this->assertSame([$parent->id], collect($listed->items())->pluck('id')->all());
        $this->get(route('official-shop.show', $child->slug))->assertRedirect(route('official-shop.show', $parent->slug));

        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (['admin.official-shop.products.index', 'admin.ecommerce.products.index'] as $page) {
            $rows = $this->get(route($page, ['search' => $child->sku]))->assertOk()->assertSee('มี 6 แบบ')->viewData('products');
            $this->assertSame([$parent->id], collect($rows->items())->pluck('id')->all(), 'ค้นด้วยรหัสของสีหนึ่งต้องเจอสินค้าหลัก');
        }
        foreach (['admin.official-shop.products.show', 'admin.ecommerce.products.show'] as $page) {
            $this->get(route($page, $parent))->assertOk()->assertSee('สีม่วง')->assertSee('สีชมพู');
            $this->get(route($page, $child))->assertRedirect(route($page, $parent));
        }

        // แก้ราคาของสีเดียว: ยังซ่อนอยู่ และราคาเริ่มต้นของสินค้าหลักตามทัน
        $this->put(route('admin.official-shop.products.update', $child), [
            'name' => $child->name, 'category_id' => $child->category_id, 'price' => 350, 'stock_quantity' => 2, 'is_active' => '1', 'track_inventory' => '1',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $child->refresh();
        $this->assertEquals([350, 2, true], [(float) $child->price, $child->stock_quantity, (bool) $child->is_hidden]);
        $this->assertEquals(350, (float) $parent->fresh()->price);
        // แก้สินค้าหลักแล้วตัวเลือกยังอยู่ครบ ไม่โผล่ในร้าน
        $this->put(route('admin.official-shop.products.update', $parent), [
            'name' => 'พัดลมพกพา ชื่อใหม่', 'category_id' => $parent->category_id, 'price' => 1, 'stock_quantity' => 1, 'is_active' => '1', 'track_inventory' => '1',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(6, Product::where('parent_product_id', $parent->id)->where('is_hidden', true)->count());
        $this->assertEquals(350, (float) $parent->fresh()->price, 'ราคาสินค้าหลักมาจากตัวเลือกที่ถูกสุดเสมอ');
    }

    // ---------------------------------------------------------------- เช็กของที่ Lazada ก่อนรับเงิน

    public function test_no_money_is_taken_until_lazada_says_the_goods_are_there(): void
    {
        [$buyer, $child, $order] = $this->buyerAtTheCheckout();
        $stopped = function (string $state, string $words) use ($buyer, $order) {
            $answer = $order()->assertStatus(409)->assertJsonPath('code', 'SOURCE_CHECKING')->assertJsonPath('data.state', $state);
            $this->assertStringContainsString($words, $answer->json('message'));
            $this->assertEquals(5000, $this->walletBalance($buyer), 'ยังไม่ตัดเงิน');
            $this->assertSame(0, Order::count());
        };

        // ไม่มีเครื่องออนไลน์: ไม่รับเงิน ไม่กองงานไว้
        $stopped('offline', 'ยังไม่รับเงิน');
        $this->assertSame(0, SourcingJob::where('priority', SourcingJob::PRIORITY_CUSTOMER)->count());

        // เปิดหน้าชำระเงิน = เริ่มเช็กทันที ไม่ต้องรอกดสั่ง · ถามซ้ำไม่เพิ่มงาน
        $this->api('hello', ['version' => '1.4.0'])->assertOk();
        $this->actingAs($buyer)->getJson(route('checkout.quote'))->assertOk()->assertJsonPath('data.source_check.state', 'checking');
        $this->actingAs($buyer)->get(route('checkout.index'))->assertOk()->assertSee('sourceWaiting()', false);
        $stopped('checking', 'กำลังเช็ก');
        $this->assertSame(1, SourcingJob::where('priority', SourcingJob::PRIORITY_CUSTOMER)->count());

        // เปิดหน้าไม่ได้: บอกตรง ๆ แล้วลองใหม่เองเมื่อครบ 1 นาที
        $this->finish($this->claim('product'), null, 'login');
        $stopped('failed', 'ไม่สำเร็จ');
        $this->travel(61)->seconds();
        $this->api('hello', ['version' => '1.4.0'])->assertOk();
        $stopped('checking', 'กำลังเช็ก');

        // มีของ: สั่งได้ และภายในช่วงที่ตั้งไว้ไม่ต้องเช็กซ้ำ
        $this->finish($this->claim('product'), $this->pdp());
        $this->actingAs($buyer)->getJson(route('checkout.quote'))->assertOk()->assertJsonPath('data.source_check.state', 'ready');
        $order()->assertCreated();
        $this->assertEquals(5000 - (float) $child->fresh()->price, $this->walletBalance($buyer));
    }

    public function test_goods_that_ship_from_lazada_are_never_offered_a_rider_or_a_shop_pickup(): void
    {
        [$buyer, $child] = $this->buyerAtTheCheckout();
        // ร้านทางการเปิดหน้าร้าน + ไรเดอร์ + รับที่ร้านเมื่อไร ของจาก Lazada ก็ยังไม่ได้อยู่ที่ร้าน
        [, $store] = $this->makeSellerWithStore();
        $store->update(['user_id' => $child->seller_id, 'rider_delivery_enabled' => true, 'store_pickup_enabled' => true,
            'pickup_latitude' => 13.7563, 'pickup_longitude' => 100.5018]);
        $this->assertTrue($store->canUseRiderDelivery() && $store->canOfferStorePickup());

        $quote = $this->actingAs($buyer)->getJson(route('checkout.quote'))->assertOk();
        $this->assertSame([false, false], [$quote->json('data.summary.rider_available'), $quote->json('data.summary.pickup_available')]);
        $this->assertSame((int) $store->id, $quote->json('data.stores.0.store_id'));
        $this->assertSame('สินค้าจาก Lazada ส่งเป็นพัสดุถึงบ้านเท่านั้น', $quote->json('data.stores.0.rider.reason'));
        $this->assertSame($quote->json('data.stores.0.rider.reason'), $quote->json('data.stores.0.pickup.reason'));

        // ร้านลิงก์ Lazada: ไม่ขึ้นป้ายส่งด่วน แม้สวิตช์ในร้านจะเปิดอยู่
        $store->update(['store_type' => \App\Models\VendorStore::STORE_TYPE_LAZADA]);
        $this->assertFalse($store->fresh()->canUseRiderDelivery() || $store->fresh()->canOfferStorePickup());
    }

    public function test_goods_sold_out_at_lazada_are_refused_before_paying_and_the_check_can_be_switched_off(): void
    {
        [$buyer, $child, $order] = $this->buyerAtTheCheckout();
        $this->api('hello', ['version' => '1.4.0'])->assertOk();
        $order()->assertStatus(409)->assertJsonPath('code', 'SOURCE_CHECKING');
        $this->finish($this->claim('product'), $this->pdp(['23924846227' => ['max' => 0]]));

        $quote = $this->actingAs($buyer)->getJson(route('checkout.quote'))->assertOk();
        $this->assertSame([false, 'สินค้าหมด', 'ready'], [$quote->json('data.items.0.is_available'), $quote->json('data.items.0.unavailable_reason'), $quote->json('data.source_check.state')]);
        $order()->assertStatus(409)->assertJsonPath('code', 'OUT_OF_STOCK');
        $this->assertEquals(5000, $this->walletBalance($buyer));

        $child->fresh()->update(['stock_quantity' => 5, 'stock_status' => 'in_stock']);
        SourcedProduct::query()->update(['checked_at' => now()->subDay()]);
        $order()->assertStatus(409)->assertJsonPath('code', 'SOURCE_CHECKING');
        SourcingSettings::save(['order_check_minutes' => 0]);
        $order()->assertCreated();
    }

    public function test_one_customer_cannot_make_the_machine_open_lazada_pages_without_a_rest(): void
    {
        $buyer = $this->makeBuyer(0);
        $this->api('hello', ['version' => '1.4.0'])->assertOk();
        $products = collect(range(1, 14))->map(function (int $n) {
            $product = Product::create(['seller_id' => Product::getOfficialSellerId(), 'category_id' => $this->category->id, 'name' => "ของ {$n}", 'slug' => "src-{$n}",
                'price' => 100, 'stock_quantity' => 5, 'is_active' => true, 'external_platform' => 'lazada', 'external_product_id' => (string) (900000 + $n)]);
            SourcedProduct::create(['product_id' => $product->id, 'platform' => 'lazada', 'item_id' => (string) (900000 + $n), 'url' => 'https://www.lazada.co.th/products/pdp-i'.(900000 + $n).'.html',
                'origin' => 'manual', 'cost' => 50, 'status' => 'active', 'checked_at' => now()->subHour()]);

            return $product;
        });
        $status = app(SourcingOrderCheck::class)->status($buyer, $products, true);
        $this->assertSame(['checking', 14], [$status['state'], $status['pending']]);
        $this->assertSame([12, 2], [
            SourcingJob::where('priority', SourcingJob::PRIORITY_CUSTOMER)->count(), SourcingJob::where('priority', SourcingJob::PRIORITY_SOON)->count(),
        ], 'เกินโควตาด่วนยังเช็กให้ แต่ตามจังหวะปกติ');
    }

    public function test_live_lessons_say_the_same_as_the_seeder(): void
    {
        $migration = require database_path('migrations/2026_12_30_151000_update_product_option_lessons.php');
        $source = str_replace("\r\n", "\n", serialize(\Database\Seeders\ClassroomCurriculumSeeder::curricula()));
        $table = \Illuminate\Support\Facades\DB::table('classroom_lessons');
        foreach ((fn () => $this->lessons())->call($migration) as $key => $rows) {
            $course = \Illuminate\Support\Facades\DB::table('classroom_courses')->where('seed_key', $key)->value('id')
                ?? \App\Models\ClassroomCourse::forceCreate(['role' => 'buyer', 'title' => $key, 'seed_key' => $key])->id;
            $module = \App\Models\ClassroomModule::forceCreate(['course_id' => $course, 'title' => 'ทดสอบ']);
            foreach ($rows as [$old, $new]) {
                $this->assertStringContainsString($new, $source);
                $this->assertStringNotContainsString($old, $source);
                $lesson = \App\Models\ClassroomLesson::forceCreate(['course_id' => $course, 'module_id' => $module->id, 'title' => 'ทดสอบ', 'type' => 'article', 'youtube_id' => '', 'content' => "ก่อน {$old} หลัง"]);
                $migration->up();
                $migration->up();
                $this->assertSame("ก่อน {$new} หลัง", (clone $table)->where('id', $lesson->id)->value('content'));
            }
        }
    }

    // ---------------------------------------------------------------- ตัวช่วย

    /**
     * ลูกค้ามีเงิน มีที่อยู่ และมีของจาก Lazada ในตะกร้า (เช็กล่าสุดเมื่อชั่วโมงก่อน)
     *
     * @return array{0: User, 1: Product, 2: \Closure}
     */
    private function buyerAtTheCheckout(): array
    {
        $this->withoutVite();
        $source = $this->publish();
        $source->update(['checked_at' => now()->subHour()]);
        $child = Product::where('parent_product_id', $source->product_id)->where('external_product_id', '23924846227')->firstOrFail();
        $buyer = $this->makeBuyer(5000);
        $address = $this->makeAddress($buyer);
        \App\Models\ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $child->id, 'quantity' => 1]);
        $cart = \App\Models\Cart::create(['user_id' => $buyer->id]);
        \App\Models\CartItem::create(['cart_id' => $cart->id, 'product_id' => $child->id, 'quantity' => 1, 'price' => $child->price]);

        return [$buyer, $child, function () use ($buyer, $address) {
            \Laravel\Sanctum\Sanctum::actingAs($buyer);

            return $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet']);
        }];
    }

    /** @return array{0: Order, 1: SourcingPurchase, 2: User, 3: string} */
    private function paidOrderReadyToBuy(): array
    {
        $order = $this->order($this->publish(), '23924846227', 1);
        $order->update(['shipping_address_snapshot' => [
            'recipient_name' => 'ผู้รับทดสอบ', 'phone_number' => '+66 81-234-5678', 'address_line_1' => '99/1 ถนนสีลม', 'address_line_2' => null,
            'sub_district' => 'สีลม', 'district' => 'บางรัก', 'province' => 'กรุงเทพมหานคร', 'postal_code' => '10500', 'full_address' => '99/1 ถนนสีลม สีลม บางรัก กรุงเทพมหานคร 10500',
        ], 'payment_status' => 'paid', 'status' => 'paid']);
        $this->finish($this->claim('product'), $this->pdp());
        $purchase = SourcingPurchase::sole();
        $this->assertSame(SourcingPurchase::WAITING, $purchase->status);

        return [$order, $purchase, $this->admin(), route('admin.lazada-hub.sourcing.purchases.update', $purchase)];
    }

    /** แอดมินสั่งที่ Lazada แล้ว รอเลขพัสดุ */
    private function orderedAtLazada(): array
    {
        [$order, $purchase, $admin, $url] = $this->paidOrderReadyToBuy();
        $this->seed(\Database\Seeders\ShippingProviderSeeder::class);
        $this->api('claim', ['wait' => 0, 'version' => '1.4.0']);
        app(SourcingPurchases::class)->markOrdered($purchase, '1234567890123', 303, $admin->id);

        return [$order, $purchase->fresh(), $admin, $url];
    }

    /** หน้าคำสั่งซื้อที่ Lazada ตามรูปแบบที่ส่วนขยายส่งมา */
    private function lazadaOrder(array $parcels, array $item = []): array
    {
        return ['items' => [$item + ['item_id' => self::ITEM, 'sku_id' => '23924846227', 'status' => '']], 'parcels' => $parcels];
    }

    private function parcel(array $over = []): array
    {
        return $over + ['provider' => 'Flash TH TAP', 'number' => 'TH0123456789A', 'status' => 'อยู่กับบริษัทขนส่ง', 'event' => 'พัสดุถึงศูนย์คัดแยก', 'event_at' => '29 ธ.ค. 10:00', 'delivered' => false];
    }

    /** @param array<string, mixed> $over */
    private function allow(array $job, array $over = [])
    {
        return $this->api("jobs/{$job['id']}/confirm", $over + ['lease' => $job['lease'], 'total' => 303, 'balance' => 1000, 'payment' => 'wallet', 'quantity' => 1])->assertOk();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $user;
    }

    private function api(string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/sourcing/v1/'.$path, $body);
    }

    /** กด "เพิ่มสินค้าชนิดนี้" บนหน้าสินค้า */
    private function pickPage()
    {
        return $this->api('picks/add', ['platform' => 'lazada', 'data' => $this->pdp(), 'category_id' => $this->category->id])->assertOk();
    }

    /** เครื่องหนึ่งติดต่อเข้ามา (จากนี้ตัวช่วยอื่นพูดในนามเครื่องนี้) คืนงานที่ได้ */
    private function pollAs(string $token, string $payment): ?array
    {
        $this->token = $token;

        return $this->api('claim', ['wait' => 0, 'version' => '1.4.0', 'state' => ['payment' => $payment]])->assertOk()->json('job');
    }

    private function claim(string $type): array
    {
        $job = $this->api('claim', ['wait' => 0])->assertOk()->json('job');
        $this->assertNotNull($job, 'ไม่มีงานในคิว');
        $this->assertSame($type, $job['type']);

        return $job;
    }

    private function finish(array $job, ?array $data, ?string $error = null): void
    {
        $this->api("jobs/{$job['id']}/result", ['lease' => $job['lease'], 'ok' => $error === null] + ($error ? ['error_code' => $error, 'error_message' => 'ทดสอบ'] : ['data' => $data]))->assertOk();
    }

    private function keyword(): SourcingKeyword
    {
        return SourcingKeyword::create(['category_id' => $this->category->id, 'keyword' => 'พัดลมพกพา'])->fresh();
    }

    private function publish(): SourcedProduct
    {
        return app(SourcingPublisher::class)->publish('lazada', (new LazadaSource)->product($this->pdp()),
            ['origin' => 'manual', 'category_id' => $this->category->id, 'keyword_id' => null, 'markup' => null, 'sold' => 500]);
    }

    private function order(SourcedProduct $source, string $sku, int $quantity): Order
    {
        $product = Product::where('parent_product_id', $source->product_id)->where('external_product_id', $sku)->firstOrFail();
        $total = (float) $product->price * $quantity;
        $order = Order::create([
            'user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_status' => 'pending', 'payment_method' => 'wallet',
            'subtotal' => $total, 'total' => $total, 'grand_total' => $total, 'total_amount' => $total,
            'shipping_address_snapshot' => ['recipient_name' => 'ผู้รับทดสอบ', 'phone_number' => '0800000000', 'full_address' => '1 ถนนทดสอบ'],
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'seller_id' => $product->seller_id, 'product_name' => $product->name,
            'product_sku' => $product->sku, 'unit_price' => $product->price, 'quantity' => $quantity, 'subtotal' => $total, 'total' => $total, 'status' => 'pending',
            'commission_rate' => 0, 'commission_amount' => 0, 'seller_earning' => $total,
        ]);

        return $order->fresh();
    }

    private function row(array $over = []): array
    {
        return $over + [
            'itemId' => self::ITEM, 'name' => 'GOOJODOQ GFS007 พัดลมพกพา', 'price' => '284', 'inStock' => true, 'itemSoldCntShow' => '408.2K sold*',
            'ratingScore' => '4.9', 'image' => 'https://th-live-02.slatic.net/p/main.jpg', 'sellerName' => 'GOOJODOQ Thailand Store', 'icons' => [],
        ];
    }

    /** @param array<string, array{price?: int, max?: int}> $over */
    private function pdp(array $over = []): array
    {
        $skus = [
            '23924846227' => ['95080', 'สีม่วง', 265, 3], '23924846228' => ['142418', 'สีชมพู', 265, 3], '23924846229' => ['4660', 'สีดำ', 284, 50],
            '23924846230' => ['95204', 'สีขาว', 265, 3], '24968497533' => ['4864', 'เงิน', 312, 50], '128111034248' => ['Burgundy', 'Burgundy', 284, 50],
        ];
        $infos = $delivery = $values = $paths = [];
        foreach ($skus as $id => [$vid, $name, $price, $max]) {
            $id = (string) $id;
            $infos[$id] = [
                'skuId' => $id, 'itemId' => self::ITEM, 'image' => "//th-test-11.slatic.net/p/{$vid}.jpg", 'categoryId' => '10100387',
                'price' => ['salePrice' => ['value' => $over[$id]['price'] ?? $price], 'originalPrice' => ['value' => 400]],
                'operation' => ['disable' => false], 'quantity' => ['limit' => ['max' => $over[$id]['max'] ?? $max, 'min' => 1]],
            ];
            $delivery[$id] = [
                ['dataType' => 'delivery', 'type' => 'standard', 'feeValue' => 38], ['dataType' => 'service', 'type' => 'cod', 'feeValue' => 0],
            ];
            $values[] = ['vid' => $vid, 'name' => $name, 'image' => ''];
            $paths[] = ['skuId' => $id, 'propPath' => "30097:{$vid}"];
        }
        $infos['0'] = $infos['24968497533'];

        return ['url' => 'https://www.lazada.co.th/products/x-i'.self::ITEM.'.html', 'fields' => [
            'product' => [
                'title' => 'GOOJODOQ GFS007 พัดลมพกพา', 'brand' => ['name' => 'GOOJODOQ'], 'rating' => ['score' => 4.9, 'total' => 11694],
                'desc' => '<article style="x"><p onclick="a()">ลมแรง</p><img src="//th-test-11.slatic.net/p/d.jpg" onerror="b()"><img src="https://evil.com/x.png"><script>evil()</script></article>',
            ],
            'skuInfos' => $infos,
            'productOption' => ['skuBase' => ['properties' => [['pid' => '30097', 'name' => 'โทนสี', 'values' => $values]], 'skus' => $paths]],
            'skuGalleries' => ['0' => [['type' => 'img', 'src' => '//th-test-11.slatic.net/p/main.jpg'], ['type' => 'img', 'src' => '//th-test-11.slatic.net/p/two.jpg']]],
            'deliveryOptions' => $delivery,
            'seller' => ['name' => 'GOOJODOQ Thailand Store'],
            'tracking' => ['pdt_category' => ['เครื่องใช้ไฟฟ้าขนาดเล็ก', 'พัดลม']],
            'primaryKey' => ['itemId' => self::ITEM],
        ]];
    }
}
