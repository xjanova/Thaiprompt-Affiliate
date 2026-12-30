<?php

namespace Tests\Feature;

use App\Jobs\ScanLazadaDealsJob;
use App\Models\MarketplaceAccount;
use App\Models\MarketplacePlatform;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceSetting;
use App\Models\Notification;
use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Models\User;
use App\Services\Marketplace\LazadaDealFinds;
use App\Support\LazadaDealSettings;
use App\Support\SourcingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Flash Deals หน้าแรก: Chrome ค้นหาของลดราคา → ฟีดทางการยืนยันราคาจริง → ขึ้นหน้าแรก และบอกแอดมินเมื่อไม่มีของหลายวัน
 *
 * ตัวเลขหูฟังมาจากหน้า Lazada และฟีดจริงของวันที่ 30 ธ.ค. 2569 (ราคาบนหน้ารายการหักคูปองแล้ว ฟีดเป็นราคาก่อนหักคูปอง)
 */
class LazadaFlashDealsTest extends TestCase
{
    use RefreshDatabase;

    private SourcingWorker $worker;

    private string $token;

    private int $account;

    /** @var array<string, array{0: float, 1?: float, 2?: bool}> เลขสินค้า → ราคาในฟีด, ค่าคอม, หมดไหม · ไม่อยู่ในนี้ = ไม่อยู่ในโปรแกรม */
    private array $feed = [];

    private bool $feedDown = false;

    /** @var array<string, string> เลขสินค้า → ชื่อในฟีด (ไม่ระบุ = ชื่อธรรมดา) */
    private array $feedNames = [];

    /** @var array<int, string> ที่อยู่ทุกแห่งที่เซิร์ฟเวอร์เรียก */
    private array $called = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfDay()->addHours(9));
        config(['lazada-deals.limits.link_sleep_us' => 0]);
        SourcingSettings::save(['page_gap_seconds' => 0]);
        [$this->worker, $this->token] = SourcingWorker::issue('เครื่องทดสอบ');

        $platform = MarketplacePlatform::firstOrCreate(['slug' => 'lazada'], ['name' => 'Lazada', 'is_active' => true]);
        $this->account = MarketplaceAccount::forceCreate(['user_id' => User::factory()->create()->id, 'platform_id' => $platform->id, 'account_name' => 'ทดสอบ',
            'app_key' => 'k', 'app_secret' => 's', 'status' => 'active', 'additional_credentials' => ['user_token' => 't']])->id;
        $this->seeds(['หูฟังบลูทูธ']);

        Http::fake(function (Request $request) {
            $this->called[] = parse_url($request->url(), PHP_URL_HOST).parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (str_contains($request->url(), '/marketing/product/link')) {
                return Http::response(['code' => '0', 'result' => ['data' => ['trackingLink' => 'https://c.lazada.co.th/t/'.$query['productId']]]]);
            }
            if (! str_contains($request->url(), '/marketing/product/feed')) {
                return Http::response('', 500);
            }
            $ids = array_map('strval', json_decode((string) ($query['productIds'] ?? '[]'), true) ?: []);

            return Http::response($this->feedDown ? ['code' => 'ApiCallLimit', 'message' => 'x'] : ['code' => '0', 'result' => ['data' => collect($ids)
                ->filter(fn ($id) => isset($this->feed[$id]))->map(fn ($id) => ['productId' => $id, 'productName' => $this->feedNames[$id] ?? 'ของ '.$id, 'discountPrice' => (string) $this->feed[$id][0],
                    'totalCommissionRate' => (string) ($this->feed[$id][1] ?? 0.08), 'stock' => 9, 'outOfStock' => $this->feed[$id][2] ?? false])->values()->all()]]);
        });
    }

    public function test_chrome_finds_the_deals_and_the_official_feed_decides_the_price_shown(): void
    {
        $this->scan();
        $this->assertStringContainsString('ยังไม่มีเครื่อง Chrome', LazadaDealSettings::lastRun()['note']);
        $this->assertSame([], $this->called, 'เซิร์ฟเวอร์ต้องไม่ยิงหน้า Lazada เอง');

        $this->feed = ['10001' => [1000], '10002' => [4590], '10003' => [500], '10004' => [900], '10006' => [700, 0.01], '10007' => [700, 0.08, true]];
        $this->search([
            $this->row('10001', 1000, 2000),
            $this->row('10002', 3415, 5100),                               // 33% บนหน้ารายการเพราะหักคูปอง ราคาจริง 4,590 = ลด 10%
            $this->row('10003', 500, 1000, ['review' => '3']),              // รีวิวน้อย
            $this->row('10004', 800, 1300),                                 // 38% → ราคาจริง 900 = ลด 31% ยังเป็นดีล
            $this->row('10005', 100, 200),                                  // ไม่อยู่ในโปรแกรม affiliate
            $this->row('10006', 700, 1400),                                 // ค่าคอม 1%
            $this->row('10007', 700, 1400),                                 // ฟีดบอกว่าหมด
            $this->row('10008', 700, 1400, ['inStock' => false]),
            $this->row('10009', 700, 0),                                    // ไม่มีราคาก่อนลด
        ]);
        $this->assertSame(0, SourcedProduct::count(), 'งานค้นดีลต้องไม่นำสินค้าเข้าร้านทางการ');
        $this->assertSame(0, SourcingJob::where('type', SourcingJob::PRODUCT)->count());

        $this->scan();
        $shown = Product::whereNotNull('deal_verified_at')->get()->keyBy('external_product_id');
        $this->assertEqualsCanonicalizing(['10001', '10004'], $shown->keys()->map(fn ($id) => (string) $id)->all());
        $this->assertSame([1000.0, 2000.0, 50], [(float) $shown['10001']->price, (float) $shown['10001']->compare_at_price, $shown['10001']->deal_discount_percent]);
        $this->assertSame([900.0, 1300.0, 31], [(float) $shown['10004']->price, (float) $shown['10004']->compare_at_price, $shown['10004']->deal_discount_percent]);
        $this->assertSame(2300, (int) $shown['10001']->sales_count);
        $this->assertSame('https://c.lazada.co.th/t/10001', $shown['10001']->affiliate_url);
        $this->assertSame(2, LazadaDealSettings::lastRun()['published']);
        $this->assertArrayNotHasKey('note', LazadaDealSettings::lastRun());
        $this->assertNotContains('www.lazada.co.th/catalog/', $this->called);

        // รอบถัดไปราคาขึ้นจนไม่ใช่ดีลแล้ว ป้ายต้องหายทันที ไม่ค้างจนครบ 8 ชั่วโมง
        $this->travel(3)->hours();
        $this->feed['10001'] = [1900];
        $this->scan();
        $this->assertNull($shown['10001']->fresh()->compare_at_price);
        $this->assertNull($shown['10001']->fresh()->deal_verified_at);
        $this->assertTrue($shown['10004']->fresh()->deal_verified_at->equalTo(now()), 'ชิ้นที่ยังลดอยู่ต้องได้เวลายืนยันใหม่ทุกรอบ');
    }

    public function test_giveaway_pages_are_dropped_by_the_listing_name_or_the_feed_name(): void
    {
        $this->feed = ['10001' => [1000], '10002' => [1000], '10003' => [1000]];
        // ชื่อไทยในหน้ารายการไม่บอกว่าเป็นของแถม แต่ชื่อในฟีดบอก
        $this->feedNames = ['10003' => '[Gwp] Butterbear Rainy Umbrella, the Cutest Butter Bear Umbrella.'];
        $this->scan();
        $this->search([
            $this->row('10001', 1000, 2000),
            $this->row('10002', 1000, 2000, ['name' => '(ของแถม ห้ามกดสั่ง) MEGAMAN หลอดไฟ Bulb A60 5W แสง Cool White']),
            $this->row('10003', 1000, 2000, ['name' => 'ร่มกันฝนลายหมีเนย']),
        ]);
        $this->scan();

        $this->assertSame(['10001'], MarketplaceProduct::pluck('external_product_id')->all());
        $this->assertSame(['10001'], Product::where('is_affiliate', true)->pluck('external_product_id')->all());
    }

    public function test_when_the_feed_is_down_nothing_unconfirmed_is_shown(): void
    {
        $this->feedDown = true;
        $this->scan();
        $this->search([$this->row('10001', 1000, 2000)]);
        $this->scan();

        $this->assertSame(0, Product::whereNotNull('deal_verified_at')->count());
        $this->assertStringContainsString('ฟีดทางการของ Lazada ตอบไม่สำเร็จ', LazadaDealSettings::lastRun()['note']);
    }

    public function test_searches_are_spread_over_the_day_and_never_doubled(): void
    {
        $this->seeds(array_map(fn ($n) => "คำค้น {$n}", range(1, 21)));
        $deals = fn () => SourcingJob::where('origin', SourcingJob::ORIGIN_DEAL);

        $this->scan();
        $this->assertSame(21, $deals()->count(), 'ยังไม่มีผลให้ใช้เลย ต้องค้นทุกคำก่อน');
        $this->scan();
        $this->assertSame(21, $deals()->count(), 'งานที่ยังค้างต้องไม่ถูกฝากซ้ำ');
        $this->assertSame([SourcingJob::PRIORITY_PICK], $deals()->distinct()->pluck('priority')->all());
        $this->assertGreaterThanOrEqual(SourcingJob::PRIORITY_SOON, SourcingJob::PRIORITY_PICK, 'ต้องเว้นจังหวะเปิดหน้าเหมือนงานเบื้องหลังอื่น');

        // เดินหนึ่งวันเต็ม รอบละ 3 ชั่วโมง ทุกคำต้องมีผลที่ยังไม่หมดอายุเสมอ
        $this->finishAll();
        for ($round = 1; $round <= 16; $round++) {
            $this->travel(3)->hours();
            $before = $deals()->max('id');
            $this->scan();
            $new = $deals()->where('id', '>', $before)->count();
            $this->assertLessThanOrEqual(3, $new);
            $this->assertSame($round < 3 ? 0 : 3, $new, "รอบที่ {$round}");
            $this->finishAll();
            $this->assertSame(21, app(LazadaDealFinds::class)->recent(LazadaDealSettings::seeds(), 1)['searched'], "รอบที่ {$round} มีคำที่ผลหมดอายุ");
        }
        $this->assertSame(21, $deals()->count(), 'ผลเก่าของคำเดียวกันต้องไม่กองไว้');
        $this->assertSame(24, LazadaDealFinds::pagesPerDay(21, 1));
    }

    public function test_an_empty_answer_does_not_throw_away_the_last_good_one(): void
    {
        $this->scan();
        $this->search([$this->row('10001', 1000, 2000)]);
        $this->travel(9)->hours();
        $this->scan();
        $this->search([]);

        $this->assertSame(['i10001'], array_keys(app(LazadaDealFinds::class)->recent(LazadaDealSettings::seeds(), 1)['rows']));
        $this->travel(22)->hours();
        $this->assertSame([], app(LazadaDealFinds::class)->recent(LazadaDealSettings::seeds(), 1)['rows'], 'ราคาก่อนลดเก่าเกิน 30 ชั่วโมงห้ามใช้');
    }

    public function test_the_admin_is_told_when_nothing_came_for_days(): void
    {
        $admin = $this->admin();
        $told = fn () => Notification::where('user_id', $admin->id)->where('type', 'sourcing_alert')->where('title', 'like', 'Flash Deals%')->count();
        // เหมือนพร็อดวันนี้: ได้ของครั้งสุดท้ายนานแล้ว และสรุปรุ่นเก่าไม่ได้จดเวลาไว้
        MarketplaceProduct::forceCreate(['account_id' => $this->account, 'platform_id' => MarketplacePlatform::where('slug', 'lazada')->value('id'),
            'external_product_id' => '99999', 'name' => 'ดีลเก่า', 'price' => 1, 'fulfillment_mode' => 'affiliate', 'deal_verified_at' => now()->subDays(29)]);
        MarketplaceSetting::set(LazadaDealSettings::KEY_LAST_RUN, json_encode(['seen' => 0, 'published' => 0, 'at' => now()->subHours(3)->toIso8601String()]), 'json', 'x');
        LazadaDealSettings::flush();

        $this->scan();
        $this->assertSame(1, $told());
        $page = $this->actingAs($admin)->get(route('admin.lazada-hub.flash-deals.index'))->assertOk();
        $page->assertSee('ไม่มีของใหม่ขึ้นหน้าแรกมา 29 วันแล้ว')->assertSee('ยังไม่มีเครื่อง Chrome เชื่อมกับเว็บ');
        $this->get(route('admin.lazada-hub.dashboard'))->assertOk()->assertSee('ไม่มีของใหม่มา 29 วันแล้ว');

        // แคตตาล็อกถูกล้างเวลาดีลไปแล้วก็ยังจำได้ · เครื่องติดหน้ายืนยันตัวตนต้องบอกตรง ๆ · ไม่แจ้งซ้ำทุกรอบ
        MarketplaceProduct::query()->update(['deal_verified_at' => null]);
        $this->worker->forceFill(['last_seen_at' => now()->addHours(3), 'captcha' => true])->save();
        $this->travel(3)->hours();
        $this->scan();
        $this->assertSame(1, $told());
        $this->assertStringContainsString('Lazada ขอให้ยืนยันตัวตนที่เครื่อง เครื่องทดสอบ', LazadaDealSettings::lastRun()['note']);
        $this->travel(3)->days();
        $this->scan();
        $this->assertSame(2, $told());

        // ปิดการกวาดไว้เอง = ตั้งใจ ไม่ต้องเตือน
        MarketplaceSetting::set(LazadaDealSettings::KEY_ENABLED, 'false', 'boolean', 'x');
        LazadaDealSettings::flush();
        $this->get(route('admin.lazada-hub.flash-deals.index'))->assertOk()->assertDontSee('ไม่มีของใหม่ขึ้นหน้าแรกมา');
        MarketplaceSetting::set(LazadaDealSettings::KEY_ENABLED, 'true', 'boolean', 'x');
        LazadaDealSettings::flush();

        // ได้ของแล้ว คำเตือนหายเอง
        $this->worker->forceFill(['captcha' => false])->save();
        $this->feed = ['10001' => [1000]];
        $this->search([$this->row('10001', 1000, 2000)]);
        $this->scan();
        $this->assertNull(LazadaDealSettings::silentSince());
        $this->get(route('admin.lazada-hub.flash-deals.index'))->assertOk()->assertDontSee('ไม่มีของใหม่ขึ้นหน้าแรกมา')->assertSee('หูฟังทดสอบ 10001');
        $this->get('/')->assertOk()->assertSee('หูฟังทดสอบ 10001');
    }

    public function test_the_scan_now_button_waits_for_chrome_then_publishes_by_itself(): void
    {
        Queue::fake([ScanLazadaDealsJob::class]);
        $this->seeds(['หูฟังบลูทูธ', 'โน๊ตบุ๊ค']);
        $press = fn () => $this->actingAs($this->admin())->post(route('admin.lazada-hub.flash-deals.scan'));

        // ไม่มีเครื่องพร้อม: บอกเลย และใช้ผลค้นที่มีอยู่
        $press()->assertSessionHas('warning');
        Queue::assertPushed(ScanLazadaDealsJob::class, 1);
        $this->assertSame(0, SourcingJob::count());
        Cache::forget(ScanLazadaDealsJob::LOCK_KEY);

        $this->api('claim', ['wait' => 0])->assertOk();
        $press()->assertSessionHas('success');
        $press()->assertSessionHas('error');
        $this->assertSame(2, SourcingJob::where('origin', SourcingJob::ORIGIN_DEAL)->count());
        $this->search([$this->row('10001', 1000, 2000)]);
        Queue::assertPushed(ScanLazadaDealsJob::class, 1);
        // คำสุดท้ายค้นไม่สำเร็จก็ต้องไม่ค้างรอ
        $job = $this->api('claim', ['wait' => 0])->json('job');
        $this->api("jobs/{$job['id']}/result", ['lease' => $job['lease'], 'ok' => false, 'error_code' => 'unsupported', 'error_message' => 'ทดสอบ'])->assertOk();
        Queue::assertPushed(ScanLazadaDealsJob::class, 2);

        // กดอีกครั้งหลังรอบนั้นจบ: ค้นเฉพาะคำที่ยังไม่ได้ผล
        Cache::forget(ScanLazadaDealsJob::LOCK_KEY);
        $press()->assertSessionHas('success');
        $this->assertSame(['โน๊ตบุ๊ค'], SourcingJob::where('status', 'queued')->get()->map(fn ($job) => $job->payload['keyword'])->all());
    }

    // ---------------------------------------------------------------- ตัวช่วย

    private function scan(): void
    {
        $this->artisan('lazada:scan-deals', ['--account' => $this->account, '--scheduled' => true])->assertSuccessful();
    }

    /** @param array<int, string> $keywords */
    private function seeds(array $keywords): void
    {
        MarketplaceSetting::set(LazadaDealSettings::KEY_SEEDS, json_encode(array_map(fn ($k) => ['keyword' => $k, 'category' => null], $keywords), JSON_UNESCAPED_UNICODE), 'json', 'x');
        LazadaDealSettings::flush();
    }

    /** เครื่อง Chrome รับงานค้นหนึ่งงานแล้วส่งผล */
    private function search(array $items): void
    {
        $job = $this->api('claim', ['wait' => 0])->assertOk()->json('job');
        $this->assertSame('search', $job['type'] ?? null);
        $this->api("jobs/{$job['id']}/result", ['lease' => $job['lease'], 'ok' => true, 'data' => ['items' => $items]])->assertOk();
    }

    /** งานค้นที่ค้างอยู่ทั้งหมดได้ผลแล้ว (ข้าม API เพื่อให้เดินหลายวันได้เร็ว) */
    private function finishAll(): void
    {
        foreach (SourcingJob::where('status', 'queued')->get() as $job) {
            app(\App\Services\Sourcing\SourcingQueue::class)->process($job, ['items' => [$this->row((string) (20000 + $job->id), 700, 1400)]]);
        }
    }

    private function api(string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/sourcing/v1/'.$path, $body);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $user;
    }

    private function row(string $id, float $price, float $original, array $over = []): array
    {
        return $over + [
            'itemId' => $id, 'name' => 'หูฟังทดสอบ '.$id, 'price' => (string) $price, 'originalPrice' => $original > 0 ? (string) $original : '', 'inStock' => true,
            'image' => 'https://th-live-02.slatic.net/p/x.jpg', 'itemSoldCntShow' => '2.3K sold', 'ratingScore' => '4.9', 'review' => '981',
            'sellerName' => 'ร้านทดสอบ', 'sellerId' => '1', 'brandName' => 'Test', 'icons' => [],
        ];
    }
}
