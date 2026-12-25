<?php

namespace Tests\Feature\AuditFixes;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ร้านตลาดไทยพร้อมกดเรียกไรเดอร์ใหม่เองได้ (กติกา 2026-12-18) — ต้องใช้ MySQL
 *
 * เดิม: ออเดอร์พร้อมส่งที่เรียกไรเดอร์ไม่สำเร็จ หรืองานไรเดอร์ถูกยกเลิกก่อนรับของ ค้างอยู่จนกว่าแอดมินจะกดเรียกใหม่ให้
 * ใหม่: ร้านกด "เรียกไรเดอร์ใหม่" (action = call_rider) ได้เองทั้งในแอปและหน้าเว็บ
 * - ได้เฉพาะออเดอร์ส่งด้วยไรเดอร์ที่พร้อมส่ง และไม่มีงานไรเดอร์ที่ยังดำเนินอยู่
 * - มีงานที่ยังดำเนินอยู่ → 409 · ยังไม่พร้อมส่ง → 409 · ออเดอร์นัดรับ → 422 · ร้านอื่น → 404
 */
class FreshMarketSellerCallRiderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('public');
        Cache::flush();
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => true,
            'rider_enabled' => true,
            'cashback_enabled' => false,
            'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        return $user;
    }

    /**
     * @return array{0: User, 1: FreshMarketSeller}
     */
    private function makeShop(string $name = 'ร้านทดสอบ'): array
    {
        $user = $this->makeUser();

        $shop = FreshMarketSeller::create([
            'user_id' => $user->id,
            'shop_name' => $name,
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.75,
            'longitude' => 100.5,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ]);

        return [$user, $shop];
    }

    private function riderOrder(FreshMarketSeller $shop, User $buyer, array $overrides = []): FreshMarketOrder
    {
        return FreshMarketOrder::create(array_merge([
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
            'buyer_latitude' => 13.76,
            'buyer_longitude' => 100.51,
            'delivery_address' => 'บ้านลูกค้า',
        ], $overrides));
    }

    private function action(FreshMarketOrder $order, string $action)
    {
        return $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", ['action' => $action]);
    }

    public function test_seller_recalls_rider_after_the_job_was_cancelled_before_pickup(): void
    {
        [$user, $shop] = $this->makeShop();
        $order = $this->riderOrder($shop, $this->makeUser());

        Sanctum::actingAs($user);

        $this->action($order, 'ready')->assertOk()->assertJsonPath('data.can_call_rider', false);

        $firstJobId = (int) $order->fresh()->rider_job_id;
        $this->assertGreaterThan(0, $firstJobId, 'กดพร้อมส่ง = สร้างงานไรเดอร์');

        // มีงานที่ยังรอไรเดอร์อยู่ → เรียกซ้ำไม่ได้ (ไม่สร้างงานซ้อน)
        $this->action($order, 'call_rider')->assertStatus(409)->assertJsonPath('code', 'RIDER_JOB_ACTIVE');
        $this->assertSame(1, RiderJob::forSource($order)->count());

        // งานถูกยกเลิกก่อนไรเดอร์รับของ → ออเดอร์ยังพร้อมส่งแต่ไม่มีงานที่ดำเนินอยู่
        RiderJob::whereKey($firstJobId)->update(['status' => 'cancelled']);

        $this->getJson("/api/v1/fresh-market/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.order_status', 'ready')
            ->assertJsonPath('data.can_call_rider', true);

        $this->action($order, 'call_rider')
            ->assertOk()
            ->assertJsonPath('data.order_status', 'ready')
            ->assertJsonPath('data.can_call_rider', false);

        $order->refresh();
        $this->assertNotSame($firstJobId, (int) $order->rider_job_id, 'ต้องได้งานไรเดอร์ใบใหม่');
        $newJob = RiderJob::findOrFail($order->rider_job_id);
        $this->assertSame('pending', $newJob->status);
        $this->assertSame('cancelled', RiderJob::findOrFail($firstJobId)->status);

        $last = collect($order->status_history)->last();
        $this->assertSame('redispatch', $last['action'] ?? null);
        $this->assertSame('seller', $last['by'] ?? null);
    }

    public function test_seller_calls_rider_when_the_first_dispatch_failed(): void
    {
        // ตอนกดพร้อมส่ง ระบบไรเดอร์ปิดอยู่ → ไม่มีงานไรเดอร์
        FreshMarketSetting::query()->update(['rider_enabled' => false]);
        FreshMarketSetting::clearCache();

        [$user, $shop] = $this->makeShop();
        $order = $this->riderOrder($shop, $this->makeUser());

        Sanctum::actingAs($user);

        $this->action($order, 'ready')->assertOk()->assertJsonPath('data.can_call_rider', true);
        $this->assertNull($order->fresh()->rider_job_id);

        // ยังเรียกไม่ได้ → บอกร้านตรงๆ ว่าไม่สำเร็จ ออเดอร์ยังพร้อมส่งเหมือนเดิม
        $this->action($order, 'call_rider')->assertStatus(422)->assertJsonPath('code', 'DISPATCH_FAILED');
        $this->assertSame('ready', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->rider_job_id);

        // ระบบไรเดอร์กลับมาเปิด → ร้านกดเรียกเองได้ ไม่ต้องรอแอดมิน
        FreshMarketSetting::query()->update(['rider_enabled' => true]);
        FreshMarketSetting::clearCache();

        $this->action($order, 'call_rider')->assertOk();
        $this->assertNotNull($order->fresh()->rider_job_id);
    }

    public function test_call_rider_is_refused_when_it_does_not_apply(): void
    {
        [$user, $shop] = $this->makeShop();
        [$otherUser] = $this->makeShop('ร้านอื่น');
        $buyer = $this->makeUser();

        $preparing = $this->riderOrder($shop, $buyer);
        $failed = $this->riderOrder($shop, $buyer, ['order_status' => 'delivery_failed']);
        $pickup = $this->riderOrder($shop, $buyer, ['delivery_type' => 'pickup', 'delivery_fee' => 0, 'order_status' => 'ready', 'settlement_deferred' => false]);
        $ready = $this->riderOrder($shop, $buyer, ['order_status' => 'ready']);

        Sanctum::actingAs($user);

        // ยังไม่พร้อมส่ง / ส่งไม่สำเร็จ (ของออกจากร้านแล้ว = แอดมินตัดสิน) → 409
        $this->action($preparing, 'call_rider')->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->action($failed, 'call_rider')->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        // ออเดอร์นัดรับ → 422
        $this->action($pickup, 'call_rider')->assertStatus(422)->assertJsonPath('code', 'NOT_RIDER_ORDER');

        $this->getJson("/api/v1/fresh-market/seller/orders/{$preparing->id}")->assertOk()->assertJsonPath('data.can_call_rider', false);
        $this->getJson("/api/v1/fresh-market/seller/orders/{$pickup->id}")->assertOk()->assertJsonPath('data.can_call_rider', false);

        // ร้านอื่นกดแทนไม่ได้ และไม่มีงานไรเดอร์ถูกสร้าง
        Sanctum::actingAs($otherUser);
        $this->action($ready, 'call_rider')->assertStatus(404);
        $this->assertSame(0, RiderJob::count());
    }

    public function test_seller_web_page_shows_the_button_and_recalls_the_rider(): void
    {
        [$user, $shop] = $this->makeShop();
        $buyer = $this->makeUser();
        $ready = $this->riderOrder($shop, $buyer, ['order_status' => 'ready', 'ready_at' => now()]);
        $preparing = $this->riderOrder($shop, $buyer);

        $this->actingAs($user);

        $this->get(route('taladsod.seller.orders.show', $ready))->assertOk()->assertSee('เรียกไรเดอร์ใหม่');
        $this->get(route('taladsod.seller.orders.show', $preparing))->assertOk()->assertDontSee('เรียกไรเดอร์ใหม่');

        $this->put(route('taladsod.seller.orders.status', $ready), ['action' => 'call_rider'])
            ->assertRedirect(route('taladsod.seller.orders.show', $ready))
            ->assertSessionHas('success');

        $this->assertNotNull($ready->fresh()->rider_job_id);
        $this->get(route('taladsod.seller.orders.show', $ready))->assertOk()->assertDontSee('เรียกไรเดอร์ใหม่');
    }
}
