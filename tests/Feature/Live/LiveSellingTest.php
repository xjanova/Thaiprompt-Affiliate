<?php

namespace Tests\Feature\Live;

use App\Exceptions\ShopException;
use App\Models\LiveComment;
use App\Models\LiveRestreamDestination;
use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\LiveSessionProduct;
use App\Models\LiveViewer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\ShoppingCart;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Live\LivePresenter;
use App\Services\Live\LiveRestreamService;
use App\Services\Live\LiveSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ไลฟ์สดขายของ — ต้องใช้ MySQL
 *
 * - API ผู้ขาย: สร้าง → ใส่สินค้า → เตรียมช่องส่งภาพ → เริ่ม → จบ (Cloudflare ถูกจำลองด้วย Http::fake)
 *   คีย์ส่งภาพออกเฉพาะ prepare · ไลฟ์ของร้านอื่น = 404 · ร้านหนึ่งไลฟ์ได้ทีละรายการ
 * - ราคาไลฟ์: ใช้ตอนไลฟ์ขายได้อยู่เท่านั้น (ระบบเปิด + กำลังไลฟ์ + ไม่เกินเวลาสูงสุด)
 *   สิทธิ์ = min(โควตา, จำกัดต่อคน − ที่ซื้อแล้ว) คิดรวมทั้งตะกร้า เกินสิทธิ์ = ราคาปกติ (ยังสั่งได้)
 *   ทุกเส้นทางชำระเงิน (แอป · เว็บ wallet · เว็บโอนธนาคารเส้นทางเดิม) ได้ราคาเดียวกันและผูกออเดอร์กับไลฟ์
 *   ฟอร์มหน้า /checkout ส่ง expected_total (ยอดที่ผู้ซื้อเห็น) — ราคาไลฟ์หายก่อนกดยืนยัน = ไม่สั่ง ไม่ตัดเงิน
 * - คอมเมนต์: กรองแท็ก/คำต้องห้าม · ระงับผู้ใช้
 * - live:tick: ปิดระบบ/เกินเวลา/สัญญาณภาพหาย → จบไลฟ์ · คิดค่าส่งต่อรายนาทีเฉพาะตอนสัญญาณยังสด
 *   สัญญาณ = แอป/หน้าส่งภาพ (ทุกโหมด) + สถานะช่องรับภาพที่ Cloudflare ตอบ (โหมด RTMPS)
 */
#[Group('live')]
class LiveSellingTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    /** API token ปลอมของ Cloudflare — ต้องไม่โผล่ในหน้าเว็บ/คำตอบ API ใดๆ */
    private const CF_API_TOKEN = 'CF-API-TOKEN-9d2f7c41';

    /** ค่าใน $cfInputStates ที่ให้ Cloudflare จำลองตอบ 500 (API ล้ม) */
    private const CF_API_DOWN = 'HTTP_500';

    /**
     * สถานะช่องรับภาพที่ Cloudflare จำลองตอบ (GET live_inputs/{uid} → result.status) · คีย์ = uid · '*' = ค่าเริ่มต้น
     * ค่า: สตริงสถานะ · array รูป {current: {state}} · null = ยังไม่เคยมีตัวส่งภาพต่อเข้ามา · CF_API_DOWN = ตอบ 500
     *
     * @var array<string, string|array<string, mixed>|null>
     */
    private array $cfInputStates = ['*' => 'connected'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        Http::fake([
            'api.cloudflare.com/*/live_inputs' => Http::response(['success' => true, 'result' => [
                'uid' => 'input-uid-1',
                'rtmps' => ['url' => 'rtmps://live.cloudflare.com:443/live/', 'streamKey' => 'SECRET-STREAM-KEY'],
                'webRTC' => ['url' => 'https://customer-abc.cloudflarestream.com/SECRET-WHIP/webRTC/publish'],
                'webRTCPlayback' => ['url' => 'https://customer-abc.cloudflarestream.com/input-uid-1/webRTC/play'],
            ]]),
            'api.cloudflare.com/*/outputs' => Http::response(['success' => true, 'result' => ['uid' => 'output-uid-1']]),
            // GET live_inputs/{uid} = live:tick ถามว่าช่องรับภาพยังมีภาพเข้าอยู่ไหม (ตอบตาม $cfInputStates ณ เวลาที่ถูกเรียก)
            // เส้นอื่นใต้ live_inputs/ (ลบช่องรับภาพ · ลบปลายทางส่งต่อ · รายการไฟล์อัด) ตอบสำเร็จเปล่าๆ
            'api.cloudflare.com/*/live_inputs/*' => function (HttpClientRequest $request) {
                if ($request->method() !== 'GET' || ! preg_match('#/live_inputs/([^/?]+)$#', $request->url(), $m)) {
                    return Http::response(['success' => true, 'result' => []]);
                }

                $state = array_key_exists($m[1], $this->cfInputStates) ? $this->cfInputStates[$m[1]] : $this->cfInputStates['*'];
                if ($state === self::CF_API_DOWN) {
                    return Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Internal error']]], 500);
                }

                return Http::response(['success' => true, 'result' => ['uid' => $m[1], 'status' => $state]]);
            },
            'api.cloudflare.com/*' => Http::response(['success' => true, 'result' => []]),
            '*' => Http::response(['success' => true]),
        ]);

        $this->setGpRate(10);
        $this->enableLive();
    }

    // ------------------------------------------------------------------
    // ตัวช่วย
    // ------------------------------------------------------------------

    private function settings(): LiveSettings
    {
        return app(LiveSettings::class);
    }

    private function enableLive(): void
    {
        $settings = $this->settings();
        $settings->set('live.cf_account_id', 'acc123');
        $settings->set('live.cf_customer_code', 'abc');
        $settings->setCloudflareApiToken(self::CF_API_TOKEN);
        $settings->set('live.enabled', true);
        $settings->flush();
    }

    /**
     * ผู้ขายที่ผ่านด่านหลังร้าน (KYC อนุมัติแล้ว) + ร้าน
     *
     * @return array{0: User, 1: VendorStore}
     */
    private function makeLiveSeller(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return [$seller->fresh(), $store];
    }

    private function setLive(string $key, mixed $value): void
    {
        $this->settings()->set($key, $value);
        $this->settings()->flush();
    }

    /**
     * ไลฟ์ที่กำลังออกอากาศ + สินค้า 1 ตัว (ราคาปกติ 500 ราคาไลฟ์ 300)
     *
     * @param  array<string, mixed>  $listing
     * @param  array<string, mixed>  $session
     * @return array{0: LiveSession, 1: Product, 2: LiveSessionProduct, 3: User, 4: VendorStore}
     */
    private function liveWithProduct(array $listing = [], array $session = []): array
    {
        [$seller, $store] = $this->makeLiveSeller();
        $product = $this->makeProduct($seller, $store, ['price' => 500, 'stock_quantity' => 50]);

        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์ทดสอบ', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(array_merge([
            'status' => LiveSession::STATUS_LIVE,
            'started_at' => now()->subMinutes(5),
            'ingest_mode' => LiveSession::INGEST_RTMPS,
            'cf_input_uid' => 'input-uid-1',
            'cf_playback_host' => 'customer-abc.cloudflarestream.com',
        ], $session))->save();

        $row = LiveSessionProduct::create(array_merge([
            'live_session_id' => $live->id,
            'product_id' => $product->id,
            'live_price' => 300,
            'sold_qty' => 0,
        ], $listing));

        return [$live->fresh(), $product, $row, $seller, $store];
    }

    private function appCheckout(User $buyer, int $addressId): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/cart/checkout', ['address_id' => $addressId, 'payment_method' => 'wallet']);
    }

    /**
     * ผู้ซื้อ + ที่อยู่ + ตะกร้าเว็บ 1 แถว (ตาราง shopping_cart — ตะกร้าที่ฟอร์มหน้า /checkout ใช้ ไม่ใช่ตะกร้าของแอป)
     *
     * @return array{0: User, 1: ShippingAddress}
     */
    private function webBuyerWithCart(Product $product, float $walletBalance = 0, int $quantity = 1): array
    {
        $buyer = $this->makeBuyer($walletBalance);
        $address = $this->makeAddress($buyer);
        ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => $quantity]);

        return [$buyer, $address];
    }

    /**
     * ยอดที่หน้าชำระเงินโชว์ให้ผู้ซื้อเห็นตอนนี้ (ใบเสนอราคาที่ช่องซ่อน expected_total ของฟอร์มผูกไว้)
     */
    private function shownTotal(User $buyer, int $addressId): float
    {
        return (float) $this->actingAs($buyer)
            ->getJson(route('checkout.quote', ['address_id' => $addressId]))
            ->assertOk()
            ->json('data.summary.grand_total');
    }

    /**
     * ยอดของตะกร้าเว็บตามสูตรเดิมของเส้นทางบัตร/โอน: ค่าส่งคิดรวมทั้งตะกร้าครั้งเดียว แล้วบวก VAT ครั้งเดียว (ราคาปกติ)
     * ใช้เทียบกับใบเสนอราคาที่คิดแยกร้าน — ตะกร้าร้านเดียวต้องเท่ากัน ตะกร้าหลายร้านอาจต่าง
     *
     * @return array{subtotal: float, shipping: float, vat: float, total: float}
     */
    private function wholeCartTotal(User $buyer): array
    {
        $rows = ShoppingCart::with('product')->where('user_id', $buyer->id)->get();
        $subtotal = round((float) $rows->sum(fn ($row) => (float) $row->product->price * (int) $row->quantity), 2);
        $shipping = round((float) (new \App\Services\ShippingService)->calculateForCart($rows)['total_shipping'], 2);
        $vat = app(\App\Services\Pricing\PricingEngine::class)->buyerVat(round($subtotal + $shipping, 2));

        return ['subtotal' => $subtotal, 'shipping' => $shipping, 'vat' => $vat, 'total' => round($subtotal + $shipping + $vat, 2)];
    }

    /**
     * กดยืนยันฟอร์มหน้า /checkout (POST แบบฟอร์มเว็บ — ช่องเดียวกับที่ shop/checkout.blade.php ส่ง)
     */
    private function submitWebCheckout(User $buyer, int $addressId, string $paymentMethod, float $expectedTotal): TestResponse
    {
        return $this->actingAs($buyer)->post(route('checkout.process'), [
            'payment_method' => $paymentMethod,
            'shipping_address_id' => $addressId,
            'delivery_method' => 'parcel',
            'idempotency_key' => (string) Str::uuid(),
            'expected_total' => $expectedTotal,
        ]);
    }

    // ------------------------------------------------------------------
    // API ผู้ขาย
    // ------------------------------------------------------------------

    public function test_seller_runs_a_live_from_the_app_and_stream_key_only_leaves_prepare(): void
    {
        [$seller, $store] = $this->makeLiveSeller();
        $product = $this->makeProduct($seller, $store, ['price' => 500]);
        Sanctum::actingAs($seller);

        $created = $this->postJson('/api/v1/seller/live', [
            'title' => 'ลดล้างสต๊อก <b>วันนี้</b>',
            'products' => [['product_id' => $product->id, 'live_price' => 300, 'quota' => 5]],
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled');

        $id = (int) $created->json('data.id');
        $this->assertStringNotContainsString('SECRET', $created->getContent());

        // ราคาไลฟ์ต้องถูกกว่าราคาปกติ
        $this->postJson("/api/v1/seller/live/{$id}/products", ['product_id' => $product->id, 'live_price' => 600])
            ->assertStatus(422);

        $prepared = $this->postJson("/api/v1/seller/live/{$id}/prepare")->assertOk();
        $prepared->assertJsonPath('data.ingest.stream_key', 'SECRET-STREAM-KEY');
        $this->assertStringContainsString('no-store', (string) $prepared->headers->get('Cache-Control'));

        $started = $this->postJson("/api/v1/seller/live/{$id}/start")->assertOk()->assertJsonPath('data.status', 'live');
        $this->assertStringNotContainsString('SECRET', $started->getContent());

        // หน้าควบคุมและหน้าคนดูต้องไม่มีคีย์ส่งภาพ
        $show = $this->getJson("/api/v1/seller/live/{$id}")->assertOk();
        $this->assertStringNotContainsString('SECRET', $show->getContent());

        $state = $this->getJson("/api/v1/live/{$id}/state")->assertOk()
            ->assertJsonPath('data.state.status', 'live')
            ->assertJsonPath('data.state.products.0.live_price', 300);
        $this->assertStringNotContainsString('SECRET', $state->getContent());
        $this->assertStringNotContainsString('SECRET', $this->get(route('live.show', $id))->assertOk()->getContent());

        // คีย์ถูกเข้ารหัสในฐานข้อมูล
        $this->assertStringNotContainsString('SECRET', (string) \DB::table('live_sessions')->where('id', $id)->value('cf_stream_key'));

        $this->postJson("/api/v1/seller/live/{$id}/end")->assertOk()->assertJsonPath('data.status', 'ended');
        // กดจบซ้ำ = ไม่พัง
        $this->postJson("/api/v1/seller/live/{$id}/end")->assertOk()->assertJsonPath('data.status', 'ended');
    }

    public function test_seller_cannot_touch_another_stores_live_and_store_has_one_live_at_a_time(): void
    {
        [$live, , , $seller] = $this->liveWithProduct();
        [$other] = $this->makeLiveSeller();

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/seller/live/{$live->id}")->assertStatus(404);
        $this->postJson("/api/v1/seller/live/{$live->id}/end")->assertStatus(404);
        $this->assertSame(LiveSession::STATUS_LIVE, $live->fresh()->status);

        Sanctum::actingAs($seller);
        $second = (int) $this->postJson('/api/v1/seller/live', ['title' => 'ไลฟ์ที่สอง'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/seller/live/{$second}/start")->assertStatus(409)->assertJsonPath('code', 'LIVE_ALREADY_RUNNING');
    }

    public function test_live_is_blocked_when_disabled_or_store_not_on_allowlist(): void
    {
        [$seller, $store] = $this->makeLiveSeller();
        Sanctum::actingAs($seller);

        $this->setLive('live.access_mode', 'allowlist');
        $this->postJson('/api/v1/seller/live', ['title' => 'ไลฟ์'])->assertStatus(403)->assertJsonPath('code', 'LIVE_NOT_ALLOWED');

        $this->setLive('live.allowed_store_ids', [(int) $store->id]);
        $this->postJson('/api/v1/seller/live', ['title' => 'ไลฟ์'])->assertCreated();

        $this->setLive('live.enabled', false);
        $this->postJson('/api/v1/seller/live', ['title' => 'ไลฟ์'])->assertStatus(403)->assertJsonPath('code', 'LIVE_DISABLED');
    }

    // ------------------------------------------------------------------
    // ราคาไลฟ์ตอนชำระเงิน
    // ------------------------------------------------------------------

    public function test_app_checkout_uses_live_price_with_vat_and_links_order_then_cancel_returns_quota(): void
    {
        [$live, $product, $listing] = $this->liveWithProduct(['quota' => 5]);
        $buyer = $this->makeBuyer(5000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);

        // (300 × 2) + VAT 7% = 642
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('data.items.0.is_live_price', true)
            ->assertJsonPath('data.items.0.unit_price', 300)
            ->assertJsonPath('data.summary.subtotal', 600)
            ->assertJsonPath('data.summary.grand_total', 642);

        $this->appCheckout($buyer, $address->id)->assertCreated();

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->assertSame((int) $live->id, (int) $order->live_session_id);
        $this->assertEquals(600.0, (float) $order->subtotal);
        $this->assertEquals(642.0, (float) $order->total_amount);
        $this->assertEquals(300.0, (float) $item->unit_price);
        $this->assertSame((int) $listing->id, (int) $item->live_session_product_id);
        $this->assertSame(2, (int) $listing->fresh()->sold_qty);

        // ยกเลิก = คืนโควตา (ครั้งเดียว)
        $order->update(['status' => 'cancelled']);
        $this->assertSame(0, (int) $listing->fresh()->sold_qty);
        $order->update(['status' => 'refunded']);
        $this->assertSame(0, (int) $listing->fresh()->sold_qty);

        $report = app(LivePresenter::class)->report($live->fresh());
        $this->assertSame(0, $report['orders_count']);
    }

    public function test_two_cart_rows_of_the_same_product_share_one_quota(): void
    {
        // ข้อ 2: โควตา 5 · สองแถว (ต่างตัวเลือก) แถวละ 3 → แถวแรกราคาไลฟ์ แถวที่สองราคาปกติ และสั่งซื้อได้
        [, $product, $listing] = $this->liveWithProduct(['quota' => 5]);
        $buyer = $this->makeBuyer(10000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 3, 'attributes' => ['size' => 'M']])->assertOk();
        $cart = $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 3, 'attributes' => ['size' => 'L']])->assertOk();

        $this->assertCount(2, $cart->json('data.items'));
        $this->assertSame([true, false], array_column($cart->json('data.items'), 'is_live_price'));
        // 300×3 + 500×3 = 2400
        $cart->assertJsonPath('data.summary.subtotal', 2400);

        $this->appCheckout($buyer, $address->id)->assertCreated();

        $this->assertSame(3, (int) $listing->fresh()->sold_qty);
        $this->assertEquals([300.0, 500.0], OrderItem::orderBy('id')->pluck('unit_price')->map(fn ($v) => (float) $v)->all());
    }

    public function test_buyer_over_personal_limit_pays_normal_price_and_can_still_order(): void
    {
        // ข้อ 3: จำกัด 1 ชิ้น/คน · ซื้อไปแล้ว 1 → ชิ้นถัดไปราคาปกติ (ไม่ใช่สั่งไม่ได้)
        [, $product, $listing] = $this->liveWithProduct(['per_buyer_limit' => 1]);
        $buyer = $this->makeBuyer(10000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk()->assertJsonPath('data.items.0.is_live_price', true);
        $this->appCheckout($buyer, $address->id)->assertCreated();

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk()
            ->assertJsonPath('data.items.0.is_live_price', false)
            ->assertJsonPath('data.items.0.unit_price', 500);
        $this->appCheckout($buyer, $address->id)->assertCreated();

        $this->assertSame(1, (int) $listing->fresh()->sold_qty);
        $this->assertEquals([300.0, 500.0], OrderItem::orderBy('id')->pluck('unit_price')->map(fn ($v) => (float) $v)->all());
        // ออเดอร์ราคาปกติก็ยังนับเป็นยอดขายของไลฟ์
        $this->assertSame(2, Order::whereNotNull('live_session_id')->count());
    }

    public function test_personal_limit_is_counted_across_rows_of_one_order(): void
    {
        // ข้อ 4: จำกัด 2 ชิ้น/คน · ไซซ์ M 2 ชิ้น + ไซซ์ L 2 ชิ้น → ได้ราคาไลฟ์แค่ 2 ชิ้น
        [, $product, $listing] = $this->liveWithProduct(['per_buyer_limit' => 2]);
        $buyer = $this->makeBuyer(10000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 2, 'attributes' => ['size' => 'M']])->assertOk();
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 2, 'attributes' => ['size' => 'L']])
            ->assertOk()->assertJsonPath('data.summary.subtotal', 1600);

        $this->appCheckout($buyer, $address->id)->assertCreated();

        $this->assertSame(2, (int) $listing->fresh()->sold_qty);
        $this->assertSame(1, OrderItem::whereNotNull('live_session_product_id')->count());
    }

    public function test_checkout_is_refused_when_live_price_seen_by_buyer_is_gone(): void
    {
        [$live, $product] = $this->liveWithProduct(['quota' => 2]);
        $buyer = $this->makeBuyer(10000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 2])
            ->assertOk()->assertJsonPath('data.summary.subtotal', 600);

        // ไลฟ์จบระหว่างที่ผู้ซื้อยังเปิดหน้าชำระเงิน → ยอดที่เห็น (642) ใช้ไม่ได้แล้ว
        $live->forceFill(['status' => LiveSession::STATUS_ENDED, 'ended_at' => now()])->save();

        $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet', 'expected_total' => 642])
            ->assertStatus(409);
        $this->assertSame(0, Order::count());

        // โหลดตะกร้าใหม่ = ราคาปกติ และสั่งได้
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.is_live_price', false);
        $this->appCheckout($buyer, $address->id)->assertCreated();
        $this->assertNull(Order::firstOrFail()->live_session_id);
    }

    public function test_live_price_stops_when_system_is_disabled_or_session_is_past_max_duration(): void
    {
        // ข้อ 1: ปิดระบบ = ราคาไลฟ์หยุดทันที · เกินเวลาสูงสุด = หยุดเองแม้งานตามเวลายังไม่ได้จบไลฟ์
        [$live, $product] = $this->liveWithProduct();
        $buyer = $this->makeBuyer(10000);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk()->assertJsonPath('data.items.0.is_live_price', true);

        $this->setLive('live.enabled', false);
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.is_live_price', false);
        $this->assertNull(app(LivePresenter::class)->products($live)[0]['live_price']);

        $this->setLive('live.enabled', true);
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.is_live_price', true);

        $live->forceFill(['started_at' => now()->subMinutes($this->settings()->maxDurationMinutes() + 1)])->save();
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.is_live_price', false);
        $this->assertNull(app(LivePresenter::class)->products($live->fresh())[0]['live_price']);
    }

    public function test_scheduled_live_shows_upcoming_price_but_not_live_price(): void
    {
        // ข้อ 5: ไลฟ์ที่นัดไว้ยังไม่ให้ราคาไลฟ์ (ตะกร้าคิดราคาปกติ) — บอกราคาล่วงหน้าด้วยคีย์แยก
        [$live, $product] = $this->liveWithProduct([], ['status' => LiveSession::STATUS_SCHEDULED, 'started_at' => null, 'scheduled_at' => now()->addHour()]);

        $row = app(LivePresenter::class)->products($live)[0];
        $this->assertNull($row['live_price']);
        $this->assertEquals(300.0, $row['upcoming_live_price']);

        $buyer = $this->makeBuyer(1000);
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk()->assertJsonPath('data.items.0.is_live_price', false)->assertJsonPath('data.items.0.unit_price', 500);
    }

    public function test_legacy_web_checkout_bank_transfer_charges_live_price_and_links_the_live(): void
    {
        // ข้อ A: เส้นทางเดิม (โอนธนาคาร) ต้องได้ยอดเดียวกับที่หน้า checkout โชว์: 300 + VAT 7% = 321
        [$live, $product, $listing] = $this->liveWithProduct(['quota' => 5]);
        $buyer = $this->makeBuyer(0);
        $address = $this->makeAddress($buyer);
        ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);

        $this->actingAs($buyer)
            ->getJson(route('checkout.quote', ['address_id' => $address->id]))
            ->assertOk()
            ->assertJsonPath('data.summary.grand_total', 321);

        $this->actingAs($buyer)->get(route('cart.index'))->assertOk()->assertSee('ราคาไลฟ์');

        $this->actingAs($buyer)->post(route('checkout.process'), [
            'payment_method' => 'bank_transfer',
            'shipping_address_id' => $address->id,
        ])->assertRedirect();

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('bank_transfer', $order->payment_method);
        $this->assertEquals(300.0, (float) $order->subtotal);
        $this->assertEquals(21.0, (float) $order->tax_amount);
        $this->assertEquals(321.0, (float) $order->total_amount);
        $this->assertEquals(300.0, (float) $item->unit_price);
        $this->assertSame((int) $live->id, (int) $order->live_session_id);
        $this->assertSame((int) $listing->id, (int) $item->live_session_product_id);
        $this->assertSame(1, (int) $listing->fresh()->sold_qty);
    }

    // ------------------------------------------------------------------
    // ฟอร์มหน้า /checkout ของเว็บ — expected_total (ยอดที่ผู้ซื้อเห็นตอนกดยืนยัน)
    // ------------------------------------------------------------------

    public function test_web_checkout_form_refuses_wallet_payment_when_the_live_price_the_buyer_saw_is_gone(): void
    {
        [$live, $product, $listing] = $this->liveWithProduct(['quota' => 5]);
        [$buyer, $address] = $this->webBuyerWithCart($product, 5000);

        // หน้าชำระเงินมีช่องซ่อน expected_total · ยอดที่ผู้ซื้อเห็น = ราคาไลฟ์ 300 + VAT 7% = 321
        $this->actingAs($buyer)->get(route('checkout.index'))->assertOk()->assertSee('name="expected_total"', false);
        $this->assertEquals(321.0, $this->shownTotal($buyer, $address->id));

        // ไลฟ์จบระหว่างที่ผู้ซื้อเปิดหน้าชำระเงินค้างไว้ แล้วกดยืนยันด้วยยอดเดิม → ไม่สั่ง ไม่ตัดเงิน กลับหน้าชำระเงิน
        $live->forceFill(['status' => LiveSession::STATUS_ENDED, 'ended_at' => now()])->save();

        $this->submitWebCheckout($buyer, $address->id, 'wallet', 321)
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHas('checkout_error_code', ShopException::PRICE_CHANGED)
            ->assertSessionHasInput('payment_method', 'wallet');

        // ยอดเดิมต้องไม่ถูกส่งกลับไปเติมฟอร์ม (กดซ้ำด้วยยอดเก่าไม่ได้)
        $this->assertArrayNotHasKey('expected_total', session()->getOldInput());
        $this->assertSame(0, Order::count());
        $this->assertEquals(5000.0, $this->walletBalance($buyer));
        $this->assertSame(1, ShoppingCart::where('user_id', $buyer->id)->count());
        $this->assertSame(0, (int) $listing->fresh()->sold_qty);

        // หน้าโหลดใหม่โชว์ราคาปกติ 500 + VAT = 535 → ยืนยันด้วยยอดที่เห็นล่าสุด = สั่งได้
        $this->assertEquals(535.0, $this->shownTotal($buyer, $address->id));
        $this->submitWebCheckout($buyer, $address->id, 'wallet', 535)
            ->assertRedirect()
            ->assertSessionMissing('checkout_error_code');

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $this->assertEquals(535.0, (float) $order->total_amount);
        $this->assertNull($order->live_session_id);
        $this->assertEquals(4465.0, $this->walletBalance($buyer));
    }

    public function test_web_checkout_form_refuses_bank_transfer_when_the_live_price_the_buyer_saw_is_gone(): void
    {
        // เส้นทางเดิม (บัตรเครดิต/โอนธนาคาร) ต้องตรวจยอดแบบเดียวกับเส้นทางกระเป๋าเงิน
        [$live, $product, $listing] = $this->liveWithProduct(['quota' => 5]);
        [$buyer, $address] = $this->webBuyerWithCart($product);

        $this->assertEquals(321.0, $this->shownTotal($buyer, $address->id));
        $live->forceFill(['status' => LiveSession::STATUS_ENDED, 'ended_at' => now()])->save();

        $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', 321)
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHas('checkout_error_code', ShopException::PRICE_CHANGED)
            ->assertSessionHasInput('payment_method', 'bank_transfer');

        $this->assertArrayNotHasKey('expected_total', session()->getOldInput());
        $this->assertSame(0, Order::count());
        $this->assertSame(1, ShoppingCart::where('user_id', $buyer->id)->count());
        $this->assertSame(0, (int) $listing->fresh()->sold_qty);

        $this->assertEquals(535.0, $this->shownTotal($buyer, $address->id));
        $response = $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', 535);

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $response->assertRedirect(route('checkout.payment', $order->id));
        $this->assertSame('bank_transfer', $order->payment_method);
        $this->assertEquals(535.0, (float) $order->total_amount);
        $this->assertNull($order->live_session_id);
    }

    public function test_web_checkout_form_with_matching_expected_total_orders_at_live_price_on_both_paths(): void
    {
        // ฟอร์มเว็บส่ง expected_total ทุกครั้ง → ยอดตรงกับที่เซิร์ฟเวอร์คิด ต้องสั่งได้ตามปกติทั้งสองเส้นทาง
        [$live, $product, $listing] = $this->liveWithProduct(['quota' => 5]);

        foreach (['wallet', 'bank_transfer'] as $method) {
            [$buyer, $address] = $this->webBuyerWithCart($product, 5000);
            $shown = $this->shownTotal($buyer, $address->id);
            $this->assertEquals(321.0, $shown, $method);

            $this->submitWebCheckout($buyer, $address->id, $method, $shown)
                ->assertRedirect()
                ->assertSessionMissing('checkout_error_code');

            $order = Order::where('user_id', $buyer->id)->firstOrFail();
            $item = OrderItem::where('order_id', $order->id)->firstOrFail();
            $this->assertSame($method, $order->payment_method);
            $this->assertEquals(321.0, (float) $order->total_amount, $method);
            $this->assertEquals(300.0, (float) $item->unit_price, $method);
            $this->assertSame((int) $live->id, (int) $order->live_session_id, $method);
            $this->assertSame((int) $listing->id, (int) $item->live_session_product_id, $method);
        }

        $this->assertSame(2, (int) $listing->fresh()->sold_qty);
    }

    public function test_web_bank_transfer_checkout_of_a_two_store_cart_charges_exactly_what_the_checkout_page_shows(): void
    {
        // ตะกร้า 2 ร้าน จ่ายโอนธนาคาร (แยกออเดอร์ละร้าน 2026-12-22) — ยอดรวมต้องเท่ากับใบเสนอราคาที่หน้า /checkout แสดง
        //   ร้าน A: 600.05 ค่าส่งตามค่าเริ่มต้น → ถึงเกณฑ์ส่งฟรีของร้านตัวเอง = ค่าส่ง 0 · VAT 42.00
        //   ร้าน B: 100.05 ค่าส่งเหมา 40 · VAT ของ 140.05 = 9.80
        // สูตรเดิม (รวมทั้งตะกร้า): มีสินค้าที่ไม่ใช่ค่าส่งเริ่มต้น → ไม่ฟรีทั้งตะกร้า ค่าส่ง 90 · VAT ปัดครั้งเดียว ⇒ ยอดไม่ตรงกับที่เห็น
        [$sellerA, $storeA] = $this->makeSellerWithStore();
        [$sellerB, $storeB] = $this->makeSellerWithStore();
        $productA = $this->makeProduct($sellerA, $storeA, ['price' => 600.05, 'shipping_method' => 'store_default']);
        $productB = $this->makeProduct($sellerB, $storeB, ['price' => 100.05, 'shipping_method' => 'flat_rate']);
        $productB->forceFill(['shipping_fee' => 40])->save();

        [$buyer, $address] = $this->webBuyerWithCart($productA);
        ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $productB->id, 'quantity' => 1]);

        $summary = $this->actingAs($buyer)
            ->getJson(route('checkout.quote', ['address_id' => $address->id]))
            ->assertOk()
            ->json('data.summary');
        $this->assertEquals(700.10, $summary['subtotal']);
        $this->assertEquals(40.0, $summary['shipping_fee']);
        $this->assertEquals(51.80, $summary['vat']);
        $this->assertEquals(791.90, $summary['grand_total']);

        // ข้อมูลชุดนี้ต้องทำให้สูตรรวมทั้งตะกร้าให้ผลต่างจากใบเสนอราคาจริง (ไม่งั้นเทสต์นี้ไม่ได้พิสูจน์อะไร)
        $this->assertNotEquals($summary['grand_total'], $this->wholeCartTotal($buyer)['total']);

        $response = $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', (float) $summary['grand_total']);

        $orders = Order::where('user_id', $buyer->id)->orderBy('id')->get();
        $this->assertCount(2, $orders);
        $response->assertRedirect(route('checkout.payment', $orders[0]->id))->assertSessionMissing('checkout_error_code');

        $sum = fn (string $column): float => round((float) $orders->sum($column), 2);
        $this->assertEquals($summary['subtotal'], $sum('subtotal'));
        $this->assertEquals($summary['shipping_fee'], $sum('shipping_fee'));
        $this->assertEquals($summary['vat'], $sum('tax_amount'));
        $this->assertEquals($summary['grand_total'], $sum('total_amount'));
        // ออเดอร์ละร้าน ผูกเป็นการสั่งครั้งเดียวกัน
        $this->assertEqualsCanonicalizing([$storeA->id, $storeB->id], $orders->pluck('store_id')->all());
        $this->assertCount(1, $orders->pluck('checkout_group')->unique());
        $this->assertNotNull($orders[0]->checkout_group);
        $this->assertSame([1, 1], $orders->map(fn ($o) => OrderItem::where('order_id', $o->id)->count())->all());
        $this->assertSame(0, ShoppingCart::where('user_id', $buyer->id)->count());
    }

    public function test_legacy_web_checkout_of_a_single_store_cart_keeps_the_whole_cart_formula_total(): void
    {
        // ตะกร้าร้านเดียว: ยอดต้องเท่ากับสูตรเดิมทุกสตางค์ (ยอดสินค้า + ค่าส่งทั้งตะกร้า แล้วบวก VAT ครั้งเดียว)
        [$seller, $store] = $this->makeSellerWithStore();
        $default = $this->makeProduct($seller, $store, ['price' => 120.55, 'shipping_method' => 'store_default']);
        $flat = $this->makeProduct($seller, $store, ['price' => 89.90, 'shipping_method' => 'flat_rate']);
        $flat->forceFill(['shipping_fee' => 35])->save();

        [$buyer, $address] = $this->webBuyerWithCart($default, 0, 2);
        ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $flat->id, 'quantity' => 1]);

        // สูตรเดิม: 120.55×2 + 89.90 = 331.00 · ค่าส่ง 50 + 35 = 85 · VAT 7% ของ 416.00 = 29.12 · รวม 445.12
        $legacy = $this->wholeCartTotal($buyer);
        $this->assertEquals(['subtotal' => 331.0, 'shipping' => 85.0, 'vat' => 29.12, 'total' => 445.12], $legacy);
        $this->assertEquals($legacy['total'], $this->shownTotal($buyer, $address->id));

        $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', $legacy['total'])
            ->assertRedirect()
            ->assertSessionMissing('checkout_error_code');

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $this->assertEquals($legacy['subtotal'], (float) $order->subtotal);
        $this->assertEquals($legacy['shipping'], (float) $order->shipping_fee);
        $this->assertEquals($legacy['vat'], (float) $order->tax_amount);
        $this->assertEquals($legacy['total'], (float) $order->total_amount);
        $this->assertSame((int) $store->id, (int) $order->store_id);
    }

    public function test_one_buyer_cannot_run_two_checkouts_at_once_on_any_web_payment_path(): void
    {
        // ผู้ซื้อคนเดียวส่งสองคำขอพร้อมกัน: คำขอที่สองต้องไม่เริ่มจนกว่าคำขอแรกจะจบ
        // (ไม่งั้นมันนับสิทธิ์ราคาไลฟ์ต่อคนจากข้อมูลก่อนคำขอแรก commit แล้วได้ราคาไลฟ์เกินสิทธิ์)
        // จำลองคำขอแรกที่ยังทำงานอยู่ด้วยการถือล็อกของผู้ใช้ — กุญแจเดียวกับที่ ShopCheckoutService::checkout() ใช้
        [, $product, $listing] = $this->liveWithProduct(['per_buyer_limit' => 1]);
        [$buyer, $address] = $this->webBuyerWithCart($product, 5000);

        $inFlight = Cache::lock('shop:checkout:user:'.$buyer->id, 30);
        $this->assertTrue($inFlight->get());

        foreach (['bank_transfer', 'wallet'] as $method) {
            $this->submitWebCheckout($buyer, $address->id, $method, 321)
                ->assertRedirect(route('checkout.index'))
                ->assertSessionHas('checkout_error_code', ShopException::CHECKOUT_IN_PROGRESS);
        }
        $this->assertSame(0, Order::count());
        $this->assertSame(0, (int) $listing->fresh()->sold_qty);
        $this->assertEquals(5000.0, $this->walletBalance($buyer));

        // คำขอแรกจบ → สั่งได้ และเส้นทางเดิมปล่อยล็อกเมื่อสั่งเสร็จ (คำขอถัดไปไม่ค้าง)
        $inFlight->release();
        $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', 321)
            ->assertRedirect()
            ->assertSessionMissing('checkout_error_code');
        $this->assertSame(1, Order::count());
        $this->assertSame(1, (int) $listing->fresh()->sold_qty);

        // สิทธิ์ 1 ชิ้น/คนถูกใช้แล้ว → ครั้งถัดไปทางเส้นทางเดิมได้ราคาปกติ 500 + VAT = 535 (ยังสั่งได้ ไม่กินโควตา)
        ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);
        $this->assertEquals(535.0, $this->shownTotal($buyer, $address->id));
        $this->submitWebCheckout($buyer, $address->id, 'bank_transfer', 535)
            ->assertRedirect()
            ->assertSessionMissing('checkout_error_code');

        $this->assertSame(1, (int) $listing->fresh()->sold_qty);
        $this->assertEquals([300.0, 500.0], OrderItem::orderBy('id')->pluck('unit_price')->map(fn ($v) => (float) $v)->all());
    }

    // ------------------------------------------------------------------
    // คอมเมนต์
    // ------------------------------------------------------------------

    public function test_comments_are_sanitized_and_banned_users_are_blocked(): void
    {
        [$live, , , $seller] = $this->liveWithProduct();
        $this->setLive('live.banned_words', 'คำหยาบ');
        $viewer = $this->makeBuyer();

        Sanctum::actingAs($viewer);
        $this->postJson("/api/v1/live/{$live->id}/comments", ['body' => '<script>alert(1)</script>สวัสดี คำหยาบ'])->assertCreated();

        $comment = LiveComment::firstOrFail();
        $this->assertStringNotContainsString('<', $comment->body);
        $this->assertStringNotContainsString('คำหยาบ', $comment->body);
        $this->assertStringContainsString('สวัสดี', $comment->body);

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/live/{$live->id}/comments/{$comment->id}/hide")->assertOk();
        $this->postJson("/api/v1/seller/live/{$live->id}/bans", ['user_id' => $viewer->id])->assertOk();

        Sanctum::actingAs($viewer);
        $this->postJson("/api/v1/live/{$live->id}/comments", ['body' => 'ลองอีกที'])->assertStatus(403)->assertJsonPath('code', 'COMMENT_BLOCKED');
        // คอมเมนต์ที่ถูกซ่อนไม่ออกไปหาคนดู
        $this->assertSame([], $this->getJson("/api/v1/live/{$live->id}/state")->assertOk()->json('data.comments'));
    }

    // ------------------------------------------------------------------
    // งานรายนาที
    // ------------------------------------------------------------------

    public function test_tick_ends_lives_when_disabled_over_time_or_the_ingest_signal_is_gone(): void
    {
        $rtmps = fn (string $uid) => $this->liveWithProduct([], ['started_at' => now()->subMinutes(30), 'cf_input_uid' => $uid])[0];
        $whip = fn () => $this->liveWithProduct([], ['started_at' => now()->subMinutes(30), 'ingest_mode' => LiveSession::INGEST_WHIP])[0];
        $appSignal = fn (LiveSession $session) => LiveViewer::insert([
            'live_session_id' => $session->id, 'viewer_key' => 'host:'.$session->user_id, 'user_id' => $session->user_id,
            'platform' => 'web', 'first_seen_at' => now()->subMinutes(30), 'last_seen_at' => now()->subMinute(),
        ]);

        [$overTime] = $this->liveWithProduct([], ['started_at' => now()->subMinutes(500)]);

        // RTMPS (ตัวเข้ารหัสภายนอก ไม่ต้องเปิดแอป) — ไม่มีสัญญาณจากแอปเลย ตัดสินจากสถานะช่องรับภาพที่ Cloudflare ตอบ
        $connected = $rtmps('in-connected');
        $dropped = $rtmps('in-dropped');
        $neverConnected = $rtmps('in-never');
        $apiDown = $rtmps('in-api-down');
        // Cloudflare ว่าหลุด แต่แอปผู้ขายเพิ่งถามสถานะเมื่อ 1 นาทีก่อน = ยังไม่ตัด (เผื่อให้ตัวเข้ารหัสต่อกลับ)
        $droppedAppAlive = $rtmps('in-dropped-app-alive');
        $appSignal($droppedAppAlive);

        $this->cfInputStates = [
            '*' => 'connected',
            'in-connected' => 'connected',
            // รูป object ที่ละเอียดกว่าเอกสาร — ต้องอ่าน current.state ได้
            'in-dropped' => ['current' => ['state' => 'disconnected', 'reason' => 'client_disconnect']],
            'in-never' => null,
            'in-api-down' => self::CF_API_DOWN,
            'in-dropped-app-alive' => 'client_disconnect',
        ];

        // กล้องในแอป (WHIP): ไม่ถาม Cloudflare — ดูสัญญาณชีพจากแอป/หน้าส่งภาพอย่างเดียว เงียบเกิน 10 นาที = หลุด
        $whipGone = $whip();
        $whipAlive = $whip();
        $appSignal($whipAlive);

        $this->artisan('live:tick')->assertSuccessful();

        $outcome = fn (LiveSession $session) => [$session->fresh()->status, $session->fresh()->ended_reason];

        $this->assertSame(['ended', 'max_duration'], $outcome($overTime));

        // Cloudflare ยืนยันว่ามีภาพเข้า = อยู่ต่อ และถูกบันทึกเป็นสัญญาณชีพของผู้ไลฟ์
        $this->assertSame(['live', null], $outcome($connected));
        $this->assertSame('ingest', LiveViewer::where('live_session_id', $connected->id)->where('viewer_key', 'host:'.$connected->user_id)->value('platform'));

        // หลุด / ไม่เคยมีภาพเข้า + ไม่มีสัญญาณจากแอปเกิน 10 นาที = จบเอง
        $this->assertSame(['ended', 'host_timeout'], $outcome($dropped));
        $this->assertSame(['ended', 'host_timeout'], $outcome($neverConnected));

        // ถาม Cloudflare ไม่ได้ (500) = ตัดสินไม่ได้ → ไม่จบไลฟ์ในรอบนั้น และไม่ต่ออายุสัญญาณ
        $this->assertSame(['live', null], $outcome($apiDown));
        $this->assertSame(0, LiveViewer::where('live_session_id', $apiDown->id)->count());

        $this->assertSame(['live', null], $outcome($droppedAppAlive));
        $this->assertSame(['ended', 'host_timeout'], $outcome($whipGone));
        $this->assertSame(['live', null], $outcome($whipAlive));

        // ปิดระบบ = จบทุกไลฟ์ที่ค้าง และแอปผู้ไลฟ์ต่ออายุไม่ได้
        $this->setLive('live.enabled', false);
        Sanctum::actingAs(User::findOrFail($apiDown->user_id));
        $this->getJson("/api/v1/seller/live/{$apiDown->id}")->assertOk();
        $this->assertSame(0, LiveViewer::where('live_session_id', $apiDown->id)->count());

        $this->artisan('live:tick')->assertSuccessful();
        foreach ([$connected, $apiDown, $droppedAppAlive, $whipAlive] as $session) {
            $this->assertSame(['ended', 'disabled'], $outcome($session));
        }
    }

    public function test_rtmps_restream_is_billed_only_while_video_is_coming_in_and_stops_at_the_last_signal(): void
    {
        $this->freezeSecond();

        [$live, , , $seller, $store] = $this->liveWithProduct([], ['started_at' => now()->subMinutes(40), 'cf_input_uid' => 'in-bill']);
        $this->setLive('live.restream.enabled', true);
        $this->setLive('live.restream.billing_mode', 'per_minute');
        $this->setLive('live.restream.rate_per_minute', 1);

        $wallet = app(\App\Services\WalletService::class)->getOrCreateWallet($seller);
        $wallet->forceFill(['balance' => 100, 'status' => 'active'])->save();

        $restream = app(LiveRestreamService::class);
        $destination = $restream->saveDestination($store, ['platform' => 'facebook', 'stream_key' => 'FB-SECRET-KEY']);
        $output = $restream->startOutputs($live, [$destination->id])->first();
        $this->assertSame(LiveSessionOutput::STATUS_ACTIVE, $output->status);
        // ส่งต่อมาแล้ว 30 นาที 5 วินาที ยังไม่เคยถูกคิดเงิน
        $output->forceFill(['started_at' => now()->subMinutes(30)->subSeconds(5)])->save();

        // 1) Cloudflare ตอบ 500 และไม่มีสัญญาณอื่น = ตัดสินไม่ได้ → ไม่จบไลฟ์ ไม่คิดเงินในรอบนั้น
        $this->cfInputStates['in-bill'] = self::CF_API_DOWN;
        $this->artisan('live:tick')->assertSuccessful();
        $this->assertSame('live', $live->fresh()->status);
        $this->assertSame(0, (int) $output->fresh()->billed_minutes);
        $this->assertEquals(100.0, $this->walletBalance($seller));

        // 2) Cloudflare ยืนยันว่ามีภาพเข้า = ไลฟ์อยู่ต่อ และคิดค่าส่งต่อ 30 นาทีที่ค้าง
        $this->cfInputStates['in-bill'] = 'connected';
        $this->artisan('live:tick')->assertSuccessful();
        $lastSignalAt = now()->copy();
        $this->assertSame('live', $live->fresh()->status);
        $this->assertSame(30, (int) $output->fresh()->billed_minutes);
        $this->assertEquals(70.0, $this->walletBalance($seller));

        // 3) ตัวเข้ารหัสหลุดไป 3 นาที = ยังรอให้ต่อกลับ (ไม่จบ) และไม่คิดเงินช่วงที่ไม่มีภาพ
        $this->cfInputStates['in-bill'] = 'client_disconnect';
        $this->travel(3)->minutes();
        $this->artisan('live:tick')->assertSuccessful();
        $this->assertSame('live', $live->fresh()->status);
        $this->assertSame(LiveSessionOutput::STATUS_ACTIVE, $output->fresh()->status);
        $this->assertEquals(70.0, $this->walletBalance($seller));

        // 4) เงียบครบ 12 นาที = จบด้วย host_timeout · ปลายทางส่งต่อหยุด "ณ สัญญาณสุดท้าย" ไม่ใช่เวลาที่มาตรวจเจอ
        //    ⇒ คิดเพิ่มแค่เศษ 5 วินาทีที่ปัดขึ้นเป็น 1 นาที (รวม 31) — 12 นาทีที่ไม่มีภาพไม่ถูกคิด
        $this->travel(9)->minutes();
        $this->artisan('live:tick')->assertSuccessful();

        $live->refresh();
        $output->refresh();
        $this->assertSame(['ended', 'host_timeout'], [$live->status, $live->ended_reason]);
        $this->assertSame([LiveSessionOutput::STATUS_STOPPED, 'host_timeout'], [$output->status, $output->stop_reason]);
        $this->assertSame($lastSignalAt->getTimestamp(), $output->stopped_at->getTimestamp());
        $this->assertSame(31, (int) $output->billed_minutes);
        $this->assertEquals(31.0, (float) $output->fee_amount);
        $this->assertEquals(69.0, $this->walletBalance($seller));
    }

    public function test_restream_is_billed_per_minute_and_stops_when_wallet_runs_out(): void
    {
        [$live, , , $seller, $store] = $this->liveWithProduct();
        $this->setLive('live.restream.enabled', true);
        $this->setLive('live.restream.billing_mode', 'per_minute');
        $this->setLive('live.restream.rate_per_minute', 1);

        $wallet = app(\App\Services\WalletService::class)->getOrCreateWallet($seller);
        $wallet->forceFill(['balance' => 15, 'status' => 'active'])->save();

        $restream = app(LiveRestreamService::class);
        $destination = $restream->saveDestination($store, ['platform' => 'facebook', 'stream_key' => 'FB-SECRET-KEY']);
        $this->assertStringNotContainsString('FB-SECRET', (string) \DB::table('live_restream_destinations')->where('id', $destination->id)->value('stream_key'));
        $this->assertStringNotContainsString('FB-SECRET', (string) json_encode(LiveRestreamDestination::find($destination->id)));

        $output = $restream->startOutputs($live, [$destination->id])->first();
        $this->assertSame(LiveSessionOutput::STATUS_ACTIVE, $output->status);

        // ผ่านไป 10 นาที → คิด 10 บาท
        $output->forceFill(['started_at' => now()->subMinutes(10)->subSeconds(5)])->save();
        $this->artisan('live:tick')->assertSuccessful();
        $this->assertSame(10, (int) $output->fresh()->billed_minutes);
        $this->assertEquals(5.0, $this->walletBalance($seller));
        $this->assertSame(LiveSessionOutput::STATUS_ACTIVE, $output->fresh()->status);

        // อีก 10 นาที เงินเหลือ 5 → คิดเท่าที่มีแล้วหยุดส่งต่อ (ไลฟ์หลักยังอยู่)
        $output->forceFill(['started_at' => now()->subMinutes(20)->subSeconds(5)])->save();
        $this->artisan('live:tick')->assertSuccessful();
        $this->assertSame(LiveSessionOutput::STATUS_STOPPED, $output->fresh()->status);
        $this->assertEquals(0.0, $this->walletBalance($seller));
        $this->assertEquals(15.0, (float) $output->fresh()->fee_amount);
        $this->assertSame('live', $live->fresh()->status);
    }

    // ------------------------------------------------------------------
    // หน้าเว็บ
    // ------------------------------------------------------------------

    public function test_web_pages_render_for_viewer_seller_and_admin(): void
    {
        [$live, $product, , $seller] = $this->liveWithProduct();

        $this->get(route('live.index'))->assertOk()->assertSee('ไลฟ์ทดสอบ');
        // หน้าดูวาดรายการสินค้าด้วย Alpine จาก JSON ที่ฝังมากับหน้า (ชื่อไทยถูกเข้ารหัสเป็น \uXXXX)
        // → ตรวจส่วนท้ายชื่อที่เป็นอักษรอังกฤษในหน้า + ชื่อเต็มจากสถานะที่หน้านั้นถามซ้ำ
        $this->get(route('live.show', $live->id))->assertOk()->assertSee(Str::afterLast($product->name, ' '), false);
        $this->getJson(route('live.state', $live->id))->assertOk()->assertJsonPath('data.state.products.0.name', $product->name);

        foreach (['seller.live.index', 'seller.live.create', 'seller.live.restream'] as $name) {
            $this->actingAs($seller)->get(route($name))->assertOk()->assertSee('tp-card', false);
        }
        $this->actingAs($seller)->get(route('seller.live.show', $live->id))->assertOk()->assertSee($product->name);

        // ไลฟ์ของร้านอื่น = 404
        [$other] = $this->makeLiveSeller();
        $this->actingAs($other)->get(route('seller.live.show', $live->id))->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin']);
        $page = $this->actingAs($admin)->get(route('admin.live.index'))->assertOk()->assertSee('ไลฟ์ทดสอบ');
        // (ค่าที่ตรวจต้องไม่ซ้ำกับ id ของช่องกรอกในหน้า เช่น lv-cf-token)
        $this->assertStringNotContainsString(self::CF_API_TOKEN, $page->getContent());

        // แอดมินสั่งจบไลฟ์
        $this->actingAs($admin)->post(route('admin.live.end', $live->id))->assertRedirect();
        $this->assertSame(['ended', 'admin'], [$live->fresh()->status, $live->fresh()->ended_reason]);

        // เปิดระบบโดยข้อมูล Cloudflare ไม่ครบ = ไม่ให้บันทึก
        $this->actingAs($admin)->post(route('admin.live.update'), [
            'enabled' => 1, 'access_mode' => 'all', 'cf_account_id' => '', 'cf_customer_code' => 'abc',
            'max_duration_minutes' => 180, 'recording_keep_days' => 14, 'comment_rate_per_minute' => 20,
            'restream_billing_mode' => 'free', 'restream_rate_per_minute' => 0.5, 'restream_pass_price' => 299,
            'restream_pass_days' => 30, 'restream_max_targets' => 3,
        ])->assertSessionHasErrors('enabled');
    }

    public function test_broadcast_page_needs_a_signed_link_and_ping_keeps_the_host_alive(): void
    {
        [$live] = $this->liveWithProduct([], ['ingest_mode' => LiveSession::INGEST_WHIP]);
        $live->forceFill(['cf_whip_url' => 'https://customer-abc.cloudflarestream.com/SECRET-WHIP/webRTC/publish'])->save();

        $this->get('/live/broadcast/'.$live->id)->assertStatus(403);

        $url = \URL::temporarySignedRoute('live.broadcast', now()->addMinutes(5), ['session' => $live->id]);
        $this->get($url)->assertOk()->assertSee('SECRET-WHIP', false);

        $ping = \URL::temporarySignedRoute('live.broadcast.ping', now()->addMinutes(5), ['session' => $live->id]);
        $this->getJson($ping)->assertOk()->assertJsonPath('data.active', true);
        $this->assertSame(1, LiveViewer::where('live_session_id', $live->id)->where('viewer_key', 'host:'.$live->user_id)->count());

        $this->setLive('live.enabled', false);
        $this->getJson($ping)->assertOk()->assertJsonPath('data.active', false);
    }
}
