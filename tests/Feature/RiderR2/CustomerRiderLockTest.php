<?php

namespace Tests\Feature\RiderR2;

use App\Models\CustomerFavoriteRider;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Rider\CustomerRiderLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\Feature\Shop\Concerns\OrdersFromCounter;
use Tests\TestCase;

/**
 * 💛 ลูกค้าล็อกไรเดอร์คนโปรด + ร้านตลาดไทยพร้อมเลือกไรเดอร์ (2026-12-20) — ต้องใช้ MySQL
 *
 * - เพิ่มคนโปรดได้เฉพาะไรเดอร์ที่เคยส่งของให้สำเร็จ
 * - ตอนสั่ง ล็อกได้เฉพาะคนที่ว่างตอนนี้ · ติดงาน = บอกเวลาที่น่าจะว่าง (ว่างประมาณ HH:MM (อีก ~N นาที)) · ออฟไลน์ = ล็อกไม่ได้
 * - ร้านเลือกไรเดอร์คนอื่นแทนไม่ได้ (409 CUSTOMER_RIDER_LOCKED) · เรียกไรเดอร์ = ข้อเสนอไปที่คนที่ลูกค้าล็อกคนเดียว
 * - ปฏิเสธ / หมดเวลา / ออฟไลน์ / ไปรับงานอื่น → กลับไปใช้วิธีของร้าน + แจ้งลูกค้าในแอป
 * - ร้านตลาดไทยพร้อมเลือกไรเดอร์เองได้เหมือนร้านค้า และต้องเคารพล็อกของลูกค้าเหมือนกัน
 */
#[Group('rider')]
class CustomerRiderLockTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use BuildsShopFixtures;
    use OrdersFromCounter;
    use RefreshDatabase;

    /** เส้นรับงาน/ปฏิเสธงานของไรเดอร์ต้องมาจากแอป */
    private const APP_HEADERS = ['X-App-Build' => '44'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->orderFromCounter();

        Http::fake();
        Cache::flush();

        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');
        Setting::set('rider.max_cod_amount', '2000', 'float', 'rider');
        $this->setGpRate(10);
    }

    // =====================================================
    // คนโปรด + ตอนสั่ง
    // =====================================================

    public function test_favorite_only_after_delivery_and_lock_only_when_rider_is_free(): void
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer, true);
        $rider = $this->makeRider(['full_name' => 'สมชาย ใจดี']);
        $stranger = $this->makeRider(['full_name' => 'ไม่เคย ส่งให้']);

        Sanctum::actingAs($buyer);

        // ไม่เคยส่งของให้ → เพิ่มคนโปรดไม่ได้
        $this->postJson("/api/v1/riders/{$stranger->id}/favorite", ['favorite' => true])
            ->assertStatus(409)
            ->assertJsonPath('code', CustomerRiderLockService::FAVORITE_NOT_ALLOWED);

        // ส่งของถึงมือแล้ว → เพิ่มได้ (กดซ้ำได้ผลเดิม)
        $this->makeJobFor($this->makeShopOrder($buyer), $rider, $buyer);
        $this->postJson("/api/v1/riders/{$rider->id}/favorite", ['favorite' => true])->assertOk()->assertJsonPath('data.is_favorite', true);
        $this->postJson("/api/v1/riders/{$rider->id}/favorite", ['favorite' => true])->assertOk();
        $this->assertSame(1, CustomerFavoriteRider::where('user_id', $buyer->id)->count());
        $this->getJson('/api/v1/riders/my-favorites')
            ->assertOk()
            ->assertJsonPath('data.favorites.0.id', $rider->id)
            ->assertJsonPath('data.favorites.0.is_favorite', true);

        // ติดงานอื่นอยู่ → บอกเวลาที่น่าจะว่าง ล็อกไม่ได้
        $busyJob = $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $rider, User::factory()->create(), 'picked_up');

        $options = $this->getJson("/api/v1/riders/lock-options?source=shop&store_id={$store->id}")
            ->assertOk()
            ->assertJsonPath('data.riders.0.id', $rider->id)
            ->assertJsonPath('data.riders.0.availability.status', 'busy')
            ->assertJsonPath('data.riders.0.availability.lockable', false)
            ->json('data.riders.0.availability');
        $this->assertGreaterThan(0, $options['eta']['minutes']);
        $this->assertMatchesRegularExpression('/^ว่างประมาณ \d{2}:\d{2} \(อีก ~\d+ นาที\)$/u', $options['eta']['label']);
        $this->assertArrayNotHasKey('last_latitude', $this->getJson("/api/v1/riders/lock-options?source=shop&store_id={$store->id}")->json('data.riders.0'));

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $payload = [
            'address_id' => $address->id,
            'payment_method' => 'wallet',
            'delivery_method' => 'rider',
            'preferred_rider_id' => $rider->id,
        ];

        $this->postJson('/api/v1/cart/checkout', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'RIDER_LOCK_NOT_ALLOWED')
            ->assertJsonPath('data.availability.status', 'busy');
        $this->assertSame(0, Order::where('store_id', $store->id)->count(), 'ล็อกไม่ผ่าน = ยังไม่สร้างออเดอร์');
        $this->assertEquals(1000.0, $this->walletBalance($buyer), 'ล็อกไม่ผ่าน = ไม่ตัดเงิน');

        // ส่งงานเดิมเสร็จแต่ออฟไลน์ → ล็อกไม่ได้
        $busyJob->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        Rider::whereKey($rider->id)->update(['availability' => 'offline']);
        $this->getJson("/api/v1/riders/lock-options?source=shop&store_id={$store->id}")
            ->assertOk()
            ->assertJsonPath('data.riders.0.availability.status', 'offline');
        $this->postJson('/api/v1/cart/checkout', $payload)->assertStatus(422)->assertJsonPath('data.availability.status', 'offline');

        // ว่างจริง → สั่งได้ + บันทึกว่าใครล็อก เมื่อไร
        Rider::whereKey($rider->id)->update(['availability' => 'online', 'last_location_update' => now()]);
        $this->getJson("/api/v1/riders/lock-options?source=shop&store_id={$store->id}")
            ->assertOk()
            ->assertJsonPath('data.riders.0.availability.status', 'available')
            ->assertJsonPath('data.riders.0.availability.lockable', true);
        $this->postJson('/api/v1/cart/checkout', $payload)->assertCreated();

        $order = Order::where('store_id', $store->id)->firstOrFail();
        $this->assertSame($rider->id, (int) $order->preferred_rider_id);
        $this->assertSame($buyer->id, (int) $order->preferred_rider_locked_by);
        $this->assertNotNull($order->preferred_rider_locked_at);
        $this->assertSame('locked', $order->preferred_rider_lock_status);
    }

    public function test_old_app_checkout_without_lock_field_is_unchanged(): void
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer, true);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->postJson('/api/v1/cart/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'wallet',
            'delivery_method' => 'rider',
        ])->assertCreated();

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $this->assertNull($order->preferred_rider_id);
        $this->assertNull($order->preferred_rider_locked_at);
        $this->assertNull(app(CustomerRiderLockService::class)->presentFor($order, 'store'));
    }

    // =====================================================
    // ฝั่งร้าน + วงจรล็อก
    // =====================================================

    public function test_shop_cannot_override_lock_and_decline_falls_back_to_shop_choice(): void
    {
        [$seller, $order, $buyer, $favorite] = $this->lockedShopOrder();
        $other = $this->makeRider(['full_name' => 'ไรเดอร์ อื่น']);

        Sanctum::actingAs($seller);
        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.customer_rider_lock.pick_disabled', true)
            ->assertJsonPath('data.customer_rider_lock.status', 'locked');
        $this->getJson("/api/v1/seller/orders/{$order->id}/rider-candidates")
            ->assertOk()
            ->assertJsonPath('data.customer_lock.pick_disabled', true);

        // ร้านเลือกคนอื่น → ปฏิเสธ ยังไม่สร้างงาน
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'rider',
            'pick_rider_id' => $other->id,
        ])->assertStatus(409)->assertJsonPath('code', CustomerRiderLockService::CUSTOMER_RIDER_LOCKED);
        $this->assertSame(0, RiderJob::forSource($order)->count());

        // เรียกแบบปกติ → ข้อเสนอไปที่ไรเดอร์ที่ลูกค้าล็อกคนเดียว
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_pick' => 'nearby'])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('locked', $job->dispatch_type);
        $this->assertSame('buyer', $job->preferred_by_role);
        $this->assertSame($favorite->id, (int) $job->current_offer_rider_id);
        $this->assertSame('offered', $order->fresh()->preferred_rider_lock_status);
        $this->assertSame(1, Notification::where('user_id', $favorite->user_id)->where('type', 'rider_job_offer')->count());
        $this->assertSame(0, Notification::where('user_id', $other->user_id)->where('type', 'rider_job_offer')->count());

        // ไรเดอร์ที่ลูกค้าเลือกปฏิเสธ → ใช้วิธีของร้าน (ทุกคนใกล้ร้าน) + แจ้งลูกค้าในแอป
        Sanctum::actingAs($favorite->user);
        $this->postJson("/api/v1/rider/jobs/{$job->id}/reject", [], self::APP_HEADERS)->assertOk();

        $after = $job->fresh();
        $this->assertSame('broadcast', $after->dispatch_type);
        $this->assertNull($after->buyer_lock_fallback);
        $this->assertSame('declined', $order->fresh()->preferred_rider_lock_status);
        $this->assertBuyerToldFallback($buyer, 'declined');
        $this->assertSame(1, Notification::where('user_id', $other->user_id)->where('type', 'rider_job_offer')->count());

        $lock = app(CustomerRiderLockService::class)->presentFor($order->fresh(), 'admin');
        $this->assertSame('declined', $lock['status']);
        $this->assertSame($buyer->id, $lock['locked_by']['id']);
        $this->assertFalse($lock['pending']);
    }

    public function test_lock_falls_back_when_offer_times_out(): void
    {
        [$seller, $order, $buyer, $favorite] = $this->lockedShopOrder();

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('locked', $job->dispatch_type);

        $this->travel(61)->seconds();
        $this->artisan('rider:sweep-pending')->assertSuccessful();

        $this->assertSame('broadcast', $job->fresh()->dispatch_type);
        $this->assertSame('expired', $order->fresh()->preferred_rider_lock_status);
        $this->assertBuyerToldFallback($buyer, 'expired');
    }

    public function test_lock_ends_early_when_rider_goes_offline_or_takes_another_job(): void
    {
        [$seller, $order, $buyer, $favorite] = $this->lockedShopOrder();

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();

        Rider::whereKey($favorite->id)->update(['availability' => 'offline']);
        $this->artisan('rider:sweep-pending')->assertSuccessful();

        $this->assertSame('broadcast', $job->fresh()->dispatch_type, 'ไม่ต้องรอจนหมดเวลา');
        $this->assertSame('offline', $order->fresh()->preferred_rider_lock_status);
        $this->assertBuyerToldFallback($buyer, 'offline');

        // ออเดอร์ที่สอง: ไรเดอร์ไปรับงานอื่นระหว่างรอ (สองลูกค้าล็อกคนเดียวกัน) → เลิกล็อกทันที
        [$seller2, $order2, $buyer2] = $this->lockedShopOrder($favorite);
        Rider::whereKey($favorite->id)->update(['availability' => 'online', 'last_location_update' => now()]);
        Sanctum::actingAs($seller2);
        $this->postJson("/api/v1/seller/orders/{$order2->id}/action", ['action' => 'request_rider'])->assertOk();
        $job2 = RiderJob::forSource($order2)->firstOrFail();
        $this->assertSame('locked', $job2->dispatch_type);

        $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $favorite, User::factory()->create(), 'accepted');
        $this->artisan('rider:sweep-pending')->assertSuccessful();

        $this->assertSame('broadcast', $job2->fresh()->dispatch_type);
        $this->assertSame('unavailable', $order2->fresh()->preferred_rider_lock_status);
        $this->assertBuyerToldFallback($buyer2, 'unavailable');
    }

    public function test_busy_locked_rider_lets_shop_pick_and_customer_is_told(): void
    {
        [$seller, $order, $buyer, $favorite] = $this->lockedShopOrder();
        $other = $this->makeRider(['full_name' => 'ไรเดอร์ อื่น']);

        // ไรเดอร์ของลูกค้าไปรับงานอื่นระหว่างสั่งกับร้านเรียก
        $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $favorite, User::factory()->create(), 'accepted');

        Sanctum::actingAs($seller);
        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.customer_rider_lock.pick_disabled', false)
            ->assertJsonPath('data.customer_rider_lock.pending', true)
            ->assertJsonPath('data.customer_rider_lock.availability.status', 'busy');

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'rider',
            'pick_rider_id' => $other->id,
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('locked', $job->dispatch_type);
        $this->assertSame('store', $job->preferred_by_role);
        $this->assertSame($other->id, (int) $job->preferred_rider_id);
        $this->assertSame('unavailable', $order->fresh()->preferred_rider_lock_status);
        $this->assertBuyerToldFallback($buyer, 'unavailable');
    }

    // =====================================================
    // ตลาดไทยพร้อม
    // =====================================================

    public function test_fresh_market_seller_picks_rider_and_respects_customer_lock(): void
    {
        $this->enableFreshMarketRider();
        $picked = $this->makeRider(['full_name' => 'ไรเดอร์ ที่ร้านเลือก']);
        [$sellerUser, $shop] = $this->makeFreshMarketShop();

        // 1) ร้านเลือกไรเดอร์เองตอนกดพร้อมส่ง
        $buyer = $this->makeBuyer();
        $order = $this->makeFreshMarketRiderOrder($shop, $buyer);

        Sanctum::actingAs($sellerUser);
        $this->getJson("/api/v1/fresh-market/seller/orders/{$order->id}/rider-candidates")
            ->assertOk()
            ->assertJsonPath('data.customer_lock', null)
            ->assertJsonFragment(['id' => $picked->id]);

        $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", [
            'action' => 'ready',
            'rider_pick' => 'rider',
            'pick_rider_id' => $picked->id,
        ])->assertOk();

        $job = RiderJob::findOrFail($order->fresh()->rider_job_id);
        $this->assertSame('locked', $job->dispatch_type);
        $this->assertSame('store', $job->preferred_by_role);
        $this->assertSame($picked->id, (int) $job->preferred_rider_id);

        // ร้านอื่นดูรายชื่อไรเดอร์ของออเดอร์นี้ไม่ได้
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/fresh-market/seller/orders/{$order->id}/rider-candidates")->assertNotFound();

        // 2) ลูกค้าล็อกไรเดอร์คนโปรด → ร้านตลาดไทยพร้อมเลือกคนอื่นไม่ได้
        $buyer2 = $this->makeBuyer();
        $favorite = $this->makeRider(['full_name' => 'คนโปรด ของลูกค้า']);
        CustomerFavoriteRider::create(['user_id' => $buyer2->id, 'rider_id' => $favorite->id]);
        $order2 = $this->makeFreshMarketRiderOrder($shop, $buyer2, $favorite->id);

        Sanctum::actingAs($sellerUser);
        $this->getJson("/api/v1/fresh-market/seller/orders/{$order2->id}")
            ->assertOk()
            ->assertJsonPath('data.customer_rider_lock.pick_disabled', true);

        $this->postJson("/api/v1/fresh-market/seller/orders/{$order2->id}/action", [
            'action' => 'ready',
            'rider_pick' => 'rider',
            'pick_rider_id' => $picked->id,
        ])->assertStatus(409)->assertJsonPath('code', CustomerRiderLockService::CUSTOMER_RIDER_LOCKED);
        $this->assertSame('preparing', $order2->fresh()->order_status, 'ถูกปฏิเสธ = ยังไม่เปลี่ยนสถานะ');

        $this->postJson("/api/v1/fresh-market/seller/orders/{$order2->id}/action", ['action' => 'ready', 'rider_pick' => 'nearby'])->assertOk();
        $job2 = RiderJob::findOrFail($order2->fresh()->rider_job_id);
        $this->assertSame('buyer', $job2->preferred_by_role);
        $this->assertSame($favorite->id, (int) $job2->current_offer_rider_id);
        $this->assertSame('offered', $order2->fresh()->preferred_rider_lock_status);
    }

    public function test_fresh_market_checkout_lock_requires_rider_free_for_that_shop(): void
    {
        $this->enableFreshMarketRider();
        [, $shop] = $this->makeFreshMarketShop();
        $listing = \App\Models\FreshMarketListing::create([
            'seller_id' => $shop->id,
            'title' => 'ผักบุ้งจีน',
            'price' => 50,
            'unit' => 'กำ',
            'quantity_available' => 10,
            'status' => 'active',
            'is_available' => true,
            'created_via' => 'web',
        ]);

        $buyer = $this->makeBuyer(1000);
        $favorite = $this->makeRider();
        CustomerFavoriteRider::create(['user_id' => $buyer->id, 'rider_id' => $favorite->id]);

        // ร้านแบนไรเดอร์คนนี้ → ล็อกกับร้านนี้ไม่ได้
        app(\App\Services\Rider\StoreRiderPickerService::class)->setBanned($shop->user, $favorite->id, true, 'ทดสอบ');

        Sanctum::actingAs($buyer);
        $this->getJson("/api/v1/riders/lock-options?source=fresh-market&store_id={$shop->id}")
            ->assertOk()
            ->assertJsonPath('data.riders.0.availability.status', 'blocked');

        $payload = [
            'items' => [['listing_id' => $listing->id, 'quantity' => 1]],
            'delivery_type' => 'rider',
            'payment_method' => 'wallet',
            'buyer_latitude' => self::BASE_LAT + 0.01,
            'buyer_longitude' => self::BASE_LNG + 0.01,
            'delivery_address' => '99 ถนนทดสอบ แขวงสุริยวงศ์ เขตบางรัก',
            'preferred_rider_id' => $favorite->id,
        ];
        $this->postJson('/api/v1/fresh-market/orders', $payload)->assertStatus(422)->assertJsonPath('code', 'RIDER_LOCK_NOT_ALLOWED');
        $this->assertSame(0, FreshMarketOrder::where('buyer_id', $buyer->id)->count());

        app(\App\Services\Rider\StoreRiderPickerService::class)->setBanned($shop->user, $favorite->id, false);
        $this->postJson('/api/v1/fresh-market/orders', $payload)->assertCreated();

        $order = FreshMarketOrder::where('buyer_id', $buyer->id)->firstOrFail();
        $this->assertSame($favorite->id, (int) $order->preferred_rider_id);
        $this->assertSame($buyer->id, (int) $order->preferred_rider_locked_by);
        $this->assertSame('locked', $order->preferred_rider_lock_status);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * ออเดอร์ร้านค้าส่งด้วยไรเดอร์ (จ่ายแล้ว เงินพัก) ที่ลูกค้าล็อกไรเดอร์คนโปรดไว้
     *
     * @return array{0: User, 1: Order, 2: User, 3: Rider}
     */
    private function lockedShopOrder(?Rider $favorite = null): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store, ['price' => 300]);
        $buyer = $this->makeBuyer();
        $address = $this->makeAddress($buyer, true);
        $favorite ??= $this->makeRider(['full_name' => 'คนโปรด ของลูกค้า']);
        CustomerFavoriteRider::create(['user_id' => $buyer->id, 'rider_id' => $favorite->id]);

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], [
            'store_id' => $store->id,
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'delivery_method' => 'rider',
            'shipping_fee' => 45,
            'total_amount' => 345,
            'shipping_address_id' => $address->id,
            'shipping_address_snapshot' => $address->toSnapshot(),
            'settlement_deferred' => true,
            'seller_earning' => 300,
            'rider_bonus_amount' => 0,
            'delivery_subsidy_amount' => 0,
        ]);

        $order->forceFill(['preferred_rider_id' => $favorite->id]);
        app(CustomerRiderLockService::class)->stampCheckoutLock($order, (int) $buyer->id);
        $order->saveQuietly();

        return [$seller, $order->fresh(), $buyer, $favorite];
    }

    private function assertBuyerToldFallback(User $buyer, string $status): void
    {
        $note = Notification::where('user_id', $buyer->id)->where('type', 'delivery_update')->latest('id')->first();
        $this->assertNotNull($note, 'ลูกค้าต้องได้แจ้งเตือนในแอปว่าเปลี่ยนไรเดอร์');
        $this->assertSame('customer_lock_fallback', $note->data['event'] ?? null);
        $this->assertSame($status, $note->data['lock_status'] ?? null);
    }

    private function enableFreshMarketRider(): void
    {
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => true,
            'rider_enabled' => true,
            'cashback_enabled' => false,
            'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        Setting::set('pricing.fresh_market_gp_rate', '10', 'float', 'pricing');
    }

    /**
     * @return array{0: User, 1: FreshMarketSeller}
     */
    private function makeFreshMarketShop(): array
    {
        $user = User::factory()->create();
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        $shop = FreshMarketSeller::create([
            'user_id' => $user->id,
            'shop_name' => 'ร้านผักทดสอบ',
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => self::BASE_LAT,
            'longitude' => self::BASE_LNG,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ]);

        return [$user, $shop];
    }

    private function makeFreshMarketRiderOrder(FreshMarketSeller $shop, User $buyer, ?int $lockedRiderId = null): FreshMarketOrder
    {
        $order = new FreshMarketOrder;
        $order->forceFill([
            'buyer_id' => $buyer->id,
            'seller_id' => $shop->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total_amount' => 100,
            'platform_fee' => 10,
            'gp_rate' => 10,
            'seller_earning' => 90,
            'delivery_type' => 'rider',
            'delivery_fee' => 40,
            'payment_method' => 'wallet',
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'settlement_deferred' => true,
            'buyer_latitude' => self::BASE_LAT + 0.01,
            'buyer_longitude' => self::BASE_LNG + 0.01,
            'delivery_address' => 'บ้านลูกค้า',
            'preferred_rider_id' => $lockedRiderId,
        ]);
        app(CustomerRiderLockService::class)->stampCheckoutLock($order, (int) $buyer->id);
        $order->save();

        return $order->fresh();
    }
}
