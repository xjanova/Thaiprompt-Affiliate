<?php

namespace Tests\Feature\ShopApp;

use App\Models\CustomerFavoriteRider;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\StoreFavoriteRider;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FreshMarketService;
use App\Services\Rider\CustomerRiderLockService;
use App\Support\RiderEta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\Feature\Shop\Concerns\OrdersFromCounter;
use Tests\TestCase;

/**
 * 🛵 (2026-12-23) ร้านเลือกไรเดอร์ใกล้ร้านได้ถูกคน (eta-1, eta-10, eta-12, eta-14) — ต้องใช้ MySQL
 *
 * - รายชื่อบอกเวลาถึงร้าน อายุตำแหน่ง ป้ายใกล้ที่สุด และเวลาที่คนโปรดที่ติดงานน่าจะว่าง
 * - ร้านรู้ว่างานไปหาไรเดอร์ที่เลือกจริงไหม (pick_outcome) ทั้งแอป/เว็บ ร้านค้า/ตลาดไทยพร้อม
 */
class RiderPickerEtaTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use BuildsShopFixtures;
    use OrdersFromCounter;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orderFromCounter();

        Http::fake();
        Cache::flush();

        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');
        Setting::set('rider.avg_speed_kmh', '25', 'float', 'rider');
        Setting::set('rider.road_factor', '1.3', 'float', 'rider');
        $this->setGpRate(10);
    }

    // =====================================================
    // รายชื่อไรเดอร์
    // =====================================================

    public function test_candidates_carry_eta_position_age_and_nearest_badge(): void
    {
        [$seller, $order] = $this->paidRiderOrder();

        // คนโปรดอยู่ไกลกว่า (~2.2 กม.) · อีกคนใกล้กว่า (~1.1 กม.) · คนที่ใกล้สุดบนกระดาษ (~0.6 กม.) แต่ตำแหน่งเก่า 14 นาที
        $favorite = $this->riderAt(0.02, ['full_name' => 'คนโปรด ไกลกว่า']);
        $near = $this->riderAt(0.01, ['full_name' => 'คนใกล้ ตำแหน่งสด']);
        $stale = $this->riderAt(0.005, ['full_name' => 'คนเก่า ตำแหน่งค้าง', 'last_location_update' => now()->subMinutes(14)]);
        StoreFavoriteRider::create(['store_user_id' => $seller->id, 'rider_id' => $favorite->id]);

        $rows = $this->candidates($seller, $order);

        // คนโปรดยังขึ้นก่อนเสมอ
        $this->assertSame($favorite->id, $rows[0]['id']);

        $byId = collect($rows)->keyBy('id');
        // 0.01 องศา ≈ 1.11 กม. × 1.3 ÷ 25 กม./ชม. = 3.47 → 4 นาที
        $this->assertSame(4, $byId[$near->id]['eta_to_pickup_minutes']);
        $this->assertSame(7, $byId[$favorite->id]['eta_to_pickup_minutes']);
        $this->assertSame(0, $byId[$near->id]['location_age_minutes']);
        $this->assertSame(14, $byId[$stale->id]['location_age_minutes']);
        $this->assertNull($byId[$near->id]['free_in_minutes']);

        // ป้ายใกล้ที่สุดมีคนเดียว และไม่ให้คนที่ตำแหน่งค้าง 14 นาที
        $this->assertSame([$near->id], collect($rows)->where('is_nearest', true)->pluck('id')->values()->all());
        $this->assertArrayHasKey('distance_km', $byId[$near->id], 'แอปรุ่นเก่ายังใช้ distance_km');
    }

    public function test_only_stale_positions_still_mark_the_closest_one(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $near = $this->riderAt(0.005, ['last_location_update' => now()->subMinutes(8)]);
        $this->riderAt(0.02, ['last_location_update' => now()->subMinutes(9)]);

        $rows = $this->candidates($seller, $order);
        $this->assertSame([$near->id], collect($rows)->where('is_nearest', true)->pluck('id')->values()->all());
    }

    public function test_busy_favorite_shows_when_it_will_be_free(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $busy = $this->riderAt(0.001);
        $busyStale = $this->riderAt(0.001, ['last_location_update' => now()->subMinutes(12)]);
        $offline = $this->riderAt(0.001, ['availability' => 'offline', 'last_location_update' => now()->subDays(2)]);
        foreach ([$busy, $busyStale, $offline] as $rider) {
            StoreFavoriteRider::create(['store_user_id' => $seller->id, 'rider_id' => $rider->id]);
        }
        foreach ([$busy, $busyStale] as $rider) {
            $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $rider, User::factory()->create(), 'delivering');
        }

        $rows = collect($this->candidates($seller, $order))->keyBy('id');

        $this->assertSame('busy', $rows[$busy->id]['status']);
        $this->assertFalse($rows[$busy->id]['selectable']);
        $this->assertGreaterThan(0, $rows[$busy->id]['free_in_minutes']);
        $this->assertNull($rows[$busy->id]['eta_to_pickup_minutes'], 'ติดงานอยู่ = ยังบอกเวลาถึงร้านไม่ได้');
        $this->assertNull($rows[$busyStale->id]['free_in_minutes'], 'ตำแหน่งเก่าเกินไป = ไม่เดา');
        $this->assertNull($rows[$offline->id]['eta_to_pickup_minutes']);
        $this->assertNull($rows[$offline->id]['location_age_minutes']);
        $this->assertSame([], $rows->where('is_nearest', true)->all());
    }

    public function test_candidate_query_orders_by_distance_before_the_limit(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $this->riderAt(0.01);

        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            $sql[] = strtolower($query->sql);
        });
        $this->candidates($seller, $order);

        $limited = collect($sql)->first(fn ($q) => str_contains($q, 'from `riders`') && str_contains($q, 'limit 300'));
        $this->assertNotNull($limited);
        $this->assertStringContainsString('order by ((last_latitude - ?)', $limited, 'ต้องเรียงใกล้ก่อนตัดจำนวน ไม่งั้นคนที่ใกล้ที่สุดหลุดได้');
    }

    public function test_free_favorite_beyond_the_display_cap_is_not_shown_as_offline(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        for ($i = 0; $i < 30; $i++) {
            $this->riderAt(0.001 + $i * 0.0001);
        }
        $favorite = $this->riderAt(0.03);
        StoreFavoriteRider::create(['store_user_id' => $seller->id, 'rider_id' => $favorite->id]);

        $row = collect($this->candidates($seller, $order))->firstWhere('id', $favorite->id);
        $this->assertSame('available', $row['status']);
        $this->assertTrue($row['selectable']);
    }

    public function test_another_shop_cannot_read_the_candidates(): void
    {
        [, $order] = $this->paidRiderOrder();
        [$other] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/seller/orders/{$order->id}/rider-candidates")->assertNotFound();
    }

    // =====================================================
    // ผลของการเลือก (pick_outcome)
    // =====================================================

    public function test_shop_api_says_whether_the_chosen_rider_got_the_job(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $rider = $this->riderAt(0.001, ['full_name' => 'สมชาย ใจดี']);
        Sanctum::actingAs($seller);

        $res = $this->requestRider($order, $rider)->assertOk()
            ->assertJsonPath('pick_outcome.status', 'sent')
            ->assertJsonPath('data.pick_outcome.status', 'sent');
        $this->assertStringContainsString('สมชาย', $res->json('pick_outcome.message'));
        $this->assertStringNotContainsString('ใจดี', $res->json('pick_outcome.message'), 'ไม่เปิดเผยนามสกุลเต็ม');
        $this->assertSame($res->json('pick_outcome.message'), $res->json('message'), 'แอปรุ่นเก่าอ่านจาก message');

        // ไรเดอร์ที่เลือกเพิ่งไปรับงานอื่น → บอกตรงๆ ว่าเปิดให้ทุกคนแทน
        [$seller2, $order2] = $this->paidRiderOrder();
        $taken = $this->riderAt(0.001);
        $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $taken, User::factory()->create(), 'accepted');
        Sanctum::actingAs($seller2);

        $res = $this->requestRider($order2, $taken)->assertOk()
            ->assertJsonPath('pick_outcome.status', 'unavailable_opened_to_all');
        $this->assertStringContainsString('ไม่ว่างแล้ว', $res->json('message'));
        $this->assertSame('broadcast', RiderJob::forSource($order2)->firstOrFail()->dispatch_type);
    }

    public function test_outcome_says_the_buyer_locked_a_rider(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $favorite = $this->riderAt(0.001, ['full_name' => 'คนโปรด ของลูกค้า']);
        CustomerFavoriteRider::create(['user_id' => $order->user_id, 'rider_id' => $favorite->id]);
        $order->forceFill(['preferred_rider_id' => $favorite->id]);
        app(CustomerRiderLockService::class)->stampCheckoutLock($order, (int) $order->user_id);
        $order->saveQuietly();

        // หน้าร้านซ่อนตัวเลือกแล้วส่ง nearby → งานไปหาคนที่ลูกค้าล็อกก่อน ต้องบอกร้านตรงๆ
        Sanctum::actingAs($seller);
        $message = $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_pick' => 'nearby'])
            ->assertOk()
            ->assertJsonPath('pick_outcome.status', 'buyer_locked_rider')
            ->json('pick_outcome.message');
        $this->assertStringContainsString('คนโปรด', $message);
        $this->assertSame($favorite->id, (int) RiderJob::forSource($order)->firstOrFail()->preferred_rider_id);
    }

    public function test_no_outcome_when_the_shop_did_not_choose_a_rider(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $this->riderAt(0.001);
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_pick' => 'nearby'])
            ->assertOk()
            ->assertJsonPath('pick_outcome', null)
            ->assertJsonPath('message', 'เรียกไรเดอร์แล้ว ระบบกำลังหาไรเดอร์ใกล้ร้าน');
    }

    public function test_seller_web_flash_tells_the_outcome(): void
    {
        [$seller, $order] = $this->paidRiderOrder();
        $taken = $this->riderAt(0.001);
        $this->makeJobFor($this->makeShopOrder(User::factory()->create()), $taken, User::factory()->create(), 'accepted');

        $this->actingAs($seller)
            ->from(route('seller.orders.show', $order->id))
            ->post(route('seller.orders.action', $order->id), ['action' => 'request_rider', 'rider_pick' => 'rider', 'pick_rider_id' => $taken->id])
            ->assertRedirect()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'ไรเดอร์ที่เลือกไม่ว่างแล้ว'));
    }

    public function test_food_shop_api_and_web_tell_the_outcome(): void
    {
        [$sellerUser, $shop] = $this->freshShop();
        $rider = $this->riderAt(0.001, ['full_name' => 'สมชาย ใจดี']);
        $order = $this->freshOrder($shop);

        Sanctum::actingAs($sellerUser);
        $res = $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", [
            'action' => 'ready', 'rider_pick' => 'rider', 'pick_rider_id' => $rider->id,
        ])->assertOk()->assertJsonPath('data.pick_outcome.status', 'sent');
        $this->assertStringContainsString('ส่งงานให้ สมชาย', $res->json('message'));

        // เว็บร้านตลาดไทยพร้อม: ไรเดอร์ที่เลือกออฟไลน์ไปแล้ว
        $gone = $this->riderAt(0.001, ['availability' => 'offline']);
        $order2 = $this->freshOrder($shop);
        $this->actingAs($sellerUser)
            ->put(route('taladsod.seller.orders.status', $order2), ['action' => 'ready', 'rider_pick' => 'rider', 'pick_rider_id' => $gone->id])
            ->assertRedirect()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'ไรเดอร์ที่เลือกไม่ว่างแล้ว'));
    }

    // =====================================================
    // ช่วงเวลาได้ของที่หน้าชำระเงิน
    // =====================================================

    public function test_cart_and_food_quote_send_the_delivery_range(): void
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store, ['price' => 300]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer, true);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $rider = $this->getJson('/api/v1/cart?delivery_method=rider&address_id='.$address->id)->assertOk()->json('data.stores.0.rider');
        $this->assertTrue($rider['available']);
        $this->assertSame(10, $rider['prep_minutes']);
        $this->assertGreaterThan($rider['estimated_minutes'], $rider['eta_max_minutes'], 'ต้องรวมเตรียมของ + ไรเดอร์ไปร้าน');
        $this->assertLessThan($rider['eta_max_minutes'], $rider['eta_min_minutes']);

        [, $shop] = $this->freshShop();
        $listing = FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => 'ผัดกะเพรา', 'price' => 60, 'unit' => 'จาน', 'quantity_available' => 10,
            'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
        $quote = app(FreshMarketService::class)->quoteDelivery($listing, self::BASE_LAT + 0.01, self::BASE_LNG + 0.01);
        $this->assertTrue($quote['available']);
        $this->assertSame(15, $quote['prep_minutes']);
        $this->assertGreaterThan($quote['estimated_duration_minutes'], $quote['eta_max_minutes']);
    }

    // =====================================================
    // หน้าเว็บ
    // =====================================================

    public function test_seller_order_page_renders_the_picker_with_refresh_and_eta(): void
    {
        [$seller, $order] = $this->paidRiderOrder();

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order->id))
            ->assertOk()
            ->assertSee('ใกล้ที่สุด')
            ->assertSee('eta_to_pickup_minutes', false)
            ->assertSee('free_in_minutes', false)
            ->assertSee('อัปเดตรายชื่อ')
            ->assertSee('30000', false);
    }

    // =====================================================
    // สูตรกลาง
    // =====================================================

    public function test_eta_helper_rounds_up_and_never_says_zero(): void
    {
        $this->assertNull(RiderEta::minutes(null));
        $this->assertSame(1, RiderEta::minutes(0.0));
        $this->assertSame(4, RiderEta::minutes(1.11));
        $this->assertNull(RiderEta::between(0, 0, 13.7, 100.5));
        $this->assertNull(RiderEta::between(null, null, 13.7, 100.5));
        $this->assertSame(['eta_minutes' => null, 'eta_target' => null], RiderEta::forJob(null));
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /** ไรเดอร์ที่อยู่เหนือจุดรับของ $latOffset องศา (0.01 ≈ 1.11 กม.) */
    private function riderAt(float $latOffset, array $overrides = []): Rider
    {
        return $this->makeRider($overrides + [
            'last_latitude' => $this->pickupLat() + $latOffset,
            'last_longitude' => $this->pickupLng(),
        ]);
    }

    private function pickupLat(): float
    {
        return $this->pickup['lat'] ?? self::BASE_LAT;
    }

    private function pickupLng(): float
    {
        return $this->pickup['lng'] ?? self::BASE_LNG;
    }

    /** @var array{lat?: float, lng?: float} จุดรับของของร้านที่เพิ่งสร้าง */
    private array $pickup = [];

    /**
     * @return array{0: User, 1: Order}
     */
    private function paidRiderOrder(): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $seller->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save(); // หน้าเว็บร้านต้องผ่าน KYC
        $store->refresh();
        $this->pickup = ['lat' => (float) $store->pickup_latitude, 'lng' => (float) $store->pickup_longitude];
        $product = $this->makeProduct($seller, $store, ['price' => 300]);
        $buyer = $this->makeBuyer();
        $address = $this->makeAddress($buyer, true);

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

        return [$seller, $order->fresh()];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function candidates(User $seller, Order $order): array
    {
        Sanctum::actingAs($seller);

        return $this->getJson("/api/v1/seller/orders/{$order->id}/rider-candidates")->assertOk()->json('data.riders');
    }

    private function requestRider(Order $order, Rider $rider)
    {
        return $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'rider',
            'pick_rider_id' => $rider->id,
        ]);
    }

    /**
     * @return array{0: User, 1: FreshMarketSeller}
     */
    private function freshShop(): array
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

        $user = User::factory()->create();
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $this->pickup = [];

        return [$user, FreshMarketSeller::create([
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
        ])];
    }

    private function freshOrder(FreshMarketSeller $shop): FreshMarketOrder
    {
        $order = new FreshMarketOrder;
        $order->forceFill([
            'buyer_id' => $this->makeBuyer()->id,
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
        ])->save();

        return $order->fresh();
    }
}
