<?php

namespace Tests\Feature\RiderR2;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\RiderJobService;
use App\Support\Rider\ClientAppBuild;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ไรเดอร์รอบ 2: ตัดสิน "ต้องสแกนส่งมอบ" ตอนไรเดอร์กดรับงาน
 *
 * (2026-10-13) owner ตัดสิน: ไรเดอร์รับงานผ่านแอปเท่านั้น → เลิกดู build แอปของผู้ซื้อ/ไรเดอร์
 * ต้องสแกนส่งมอบเสมอเมื่อ: เปิด rider.handover_enabled + งานมีออเดอร์ต้นทาง
 * (เว็บ/LINE รับงานไม่ได้แล้ว · API ไม่ส่ง X-App-Build ≥ rider.min_app_build = 426 — ดู RiderAppOnlyTest)
 * + ยังเก็บ client_app_build ตอนสั่งผ่านแอป (ร้านค้า/ตลาดไทยพร้อม) ไว้ดูย้อนหลัง
 */
class HandoverGatingTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();

        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.handover_enabled', '1', 'boolean', 'rider');
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');
        Setting::set('rider.max_cod_amount', '2000', 'float', 'rider');
        Setting::set('money.distribution_backfill_from', now()->subYear()->toDateTimeString(), 'string', 'money');
        $this->setGpRate(10);

        // เทสต์นี้ตรวจการเก็บ build แอป ไม่ใช่ด่านรูปโปรไฟล์ (มีเทสต์ของมันเองแล้ว)
        config(['profile_photo.required' => false]);
    }

    // =====================================================
    // เก็บ build แอปตอนสั่ง
    // =====================================================

    public function test_shop_app_checkout_records_client_app_build_only_from_header(): void
    {
        foreach (['43' => 43, null => null, 'abc' => null, '0' => null] as $header => $expected) {
            [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
            $product = $this->makeProduct($seller, $store, ['price' => 150, 'stock_quantity' => 5]);
            $buyer = $this->makeBuyer(1000);
            $address = $this->makeAddress($buyer, true);

            Sanctum::actingAs($buyer);
            $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();

            $headers = $header === '' ? [] : ['X-App-Build' => (string) $header];
            $this->postJson('/api/v1/cart/checkout', [
                'address_id' => $address->id,
                'payment_method' => 'wallet',
                'delivery_method' => 'rider',
            ], $headers)->assertCreated();

            $order = Order::where('user_id', $buyer->id)->firstOrFail();
            $this->assertSame($expected, $order->client_app_build !== null ? (int) $order->client_app_build : null, 'header '.var_export($header, true));
        }
    }

    public function test_fresh_market_app_order_records_client_app_build(): void
    {
        $listing = $this->makeFreshMarketListing();

        foreach (['43' => 43, '' => null] as $header => $expected) {
            $buyer = User::factory()->create();
            Wallet::create(['user_id' => $buyer->id, 'balance' => 1000, 'currency' => 'THB', 'status' => 'active']);

            Sanctum::actingAs($buyer);
            $this->postJson('/api/v1/fresh-market/orders', [
                'items' => [['listing_id' => $listing->id, 'quantity' => 1]],
                'delivery_type' => 'rider',
                'payment_method' => 'wallet',
                'buyer_latitude' => self::BASE_LAT + 0.01,
                'buyer_longitude' => self::BASE_LNG + 0.01,
                'delivery_address' => '99 ถนนทดสอบ แขวงสุริยวงศ์ เขตบางรัก',
            ], $header === '' ? [] : ['X-App-Build' => (string) $header])->assertCreated();

            $order = FreshMarketOrder::where('buyer_id', $buyer->id)->firstOrFail();
            $this->assertSame($expected, $order->client_app_build !== null ? (int) $order->client_app_build : null);
        }
    }

    // =====================================================
    // ตอนรับงาน: ไม่ดู build แอปของผู้ซื้อแล้ว (2026-10-13)
    // =====================================================

    public function test_app_rider_gets_handover_for_every_buyer_build(): void
    {
        // ผู้ซื้อสั่งจากเว็บ/LINE (NULL) · แอปเก่า (42) · แอปใหม่ (43/44) → ต้องสแกนส่งมอบเหมือนกันหมด
        foreach ([null, 42, 43, 44] as $buyerBuild) {
            $job = $this->pendingShopJob($buyerBuild);

            $this->apiAccept($this->makeRider(), $job, '44')->assertOk()
                ->assertJsonPath('data.job.handover.required', true)
                ->assertJsonPath('data.job.handover.status', 'waiting');

            $job->refresh();
            $this->assertTrue((bool) $job->handover_required, 'buyer build '.var_export($buyerBuild, true));
            $this->assertContains('release', $job->allowedActionsFor($job->rider));
        }
    }

    public function test_rider_without_current_app_cannot_accept_at_all(): void
    {
        // แอปไรเดอร์รุ่นเก่า / ไม่ส่ง header / ค่าแปลก → 426 (เดิมรับได้เป็นงานแบบเดิม = ช่องส่งของไม่ต้องสแกน)
        foreach (['43', null, '44abc'] as $build) {
            $job = $this->pendingShopJob(43);
            $this->apiAccept($this->makeRider(), $job, $build)->assertStatus(426)->assertJsonPath('code', 'APP_UPDATE_REQUIRED');
            $this->assertSame('pending', $job->fresh()->status, 'rider build '.var_export($build, true));
        }

        // หน้าเว็บ /user/rider (แม้แนบ header มา ก็ไม่ใช่แอป)
        $job = $this->pendingShopJob(43);
        $this->actingAs($this->makeRider()->user)
            ->postJson(route('user.rider.jobs.accept', $job), [], ['X-App-Build' => '44'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'APP_ONLY');
        $this->assertSame('pending', $job->fresh()->status);
    }

    public function test_setting_off_keeps_legacy_even_for_new_apps(): void
    {
        Setting::set('rider.handover_enabled', '0', 'boolean', 'rider');

        $job = $this->pendingShopJob(44);
        $this->apiAccept($this->makeRider(), $job, '44')->assertOk()->assertJsonPath('data.job.handover', null);

        $this->assertFalse((bool) $job->fresh()->handover_required);
    }

    public function test_fresh_market_source_follows_the_same_rule(): void
    {
        $buyer = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        FreshMarketOrder::whereKey($order->id)->update(['order_status' => 'ready', 'client_app_build' => null]);
        $job = $this->pendingJobFor($order->fresh(), $buyer);

        $this->apiAccept($this->makeRider(), $job, '44')->assertOk()->assertJsonPath('data.job.handover.required', true);
        $this->assertTrue((bool) $job->fresh()->handover_required);
    }

    public function test_handover_stays_required_after_release_and_admin_reassign(): void
    {
        $job = $this->pendingShopJob(null);
        $appRider = $this->makeRider();

        // รับ → ต้องสแกน → คืนงาน → ไรเดอร์คนใหม่รับต่อ → ยังต้องสแกน
        $this->apiAccept($appRider, $job, '44')->assertOk();
        $this->assertTrue((bool) $job->fresh()->handover_required);

        Sanctum::actingAs($appRider->user);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/release', ['reason' => 'รถเสีย'], ['X-App-Build' => '44'])->assertOk();
        $this->assertSame('pending', $job->fresh()->status);

        $this->apiAccept($this->makeRider(['full_name' => 'ไรเดอร์ คนที่สอง']), $job, '44')->assertOk();
        $this->assertTrue((bool) $job->fresh()->handover_required);

        // แอดมินมอบหมายก่อนรับของ → ไรเดอร์คนใหม่ทำงานผ่านแอปเท่านั้นอยู่แล้ว → ยังต้องสแกน (เดิมถูกปลดเป็นแบบเดิม)
        $admin = User::factory()->create(['role' => 'admin']);
        app(RiderJobService::class)->adminReassign($job->fresh(), $this->makeRider(['full_name' => 'ไรเดอร์ ใหม่']), $admin);
        $this->assertTrue((bool) $job->fresh()->handover_required);
    }

    public function test_client_app_build_helper_normalizes_values(): void
    {
        $this->assertSame(43, ClientAppBuild::normalize('43'));
        $this->assertSame(43, ClientAppBuild::normalize(43));
        $this->assertNull(ClientAppBuild::normalize('0'));
        $this->assertNull(ClientAppBuild::normalize('-5'));
        $this->assertNull(ClientAppBuild::normalize('43abc'));
        $this->assertNull(ClientAppBuild::normalize(null));
        $this->assertSame(65535, ClientAppBuild::normalize('999999'));
        $this->assertTrue(ClientAppBuild::supportsHandover(43));
        $this->assertFalse(ClientAppBuild::supportsHandover(42));
        $this->assertFalse(ClientAppBuild::supportsHandover(null));
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * ออเดอร์ร้านค้าที่จ่ายแล้วรอไรเดอร์ + งาน pending (สร้างตรงๆ — handover_required ไม่ระบุ = ค่าเริ่มต้นตอนสร้าง)
     */
    private function pendingShopJob(?int $buyerBuild): RiderJob
    {
        $buyer = User::factory()->create();
        $order = $this->makeShopOrder($buyer, ['status' => 'processing', 'settlement_deferred' => true]);
        if ($buyerBuild !== null) {
            Order::whereKey($order->id)->update(['client_app_build' => $buyerBuild]);
        }

        return $this->pendingJobFor($order->fresh(), $buyer);
    }

    private function pendingJobFor(Model $source, User $buyer): RiderJob
    {
        $job = new RiderJob;
        $job->forceFill([
            'job_type' => 'shop_delivery',
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'customer_id' => $buyer->id,
            'title' => 'ส่งสินค้า',
            'pickup_address' => 'ร้านทดสอบ',
            'pickup_latitude' => self::BASE_LAT,
            'pickup_longitude' => self::BASE_LNG,
            'delivery_address' => '99 ถนนทดสอบ เขตบางรัก กรุงเทพมหานคร',
            'delivery_latitude' => self::BASE_LAT + 0.01,
            'delivery_longitude' => self::BASE_LNG + 0.01,
            'total_fee' => 30,
            'rider_earnings' => 25,
            'platform_fee' => 5,
            'status' => 'pending',
            'dispatch_type' => 'broadcast',
        ])->save();

        $this->assertFalse((bool) $job->fresh()->handover_required, 'สร้างงานใหม่ = ยังไม่ตัดสิน (ตัดสินตอนรับงาน)');

        return $job->fresh();
    }

    private function apiAccept(Rider $rider, RiderJob $job, ?string $build)
    {
        Sanctum::actingAs($rider->user);

        return $this->postJson('/api/v1/rider/jobs/'.$job->id.'/accept', [], $build === null ? [] : ['X-App-Build' => $build]);
    }

    private function makeFreshMarketListing(): FreshMarketListing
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

        $sellerUser = User::factory()->create();
        Wallet::create(['user_id' => $sellerUser->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $shop = FreshMarketSeller::create([
            'user_id' => $sellerUser->id,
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

        return FreshMarketListing::create([
            'seller_id' => $shop->id,
            'title' => 'ผักบุ้งจีน',
            'price' => 50,
            'unit' => 'กำ',
            'quantity_available' => 10,
            'status' => 'active',
            'is_available' => true,
            'created_via' => 'web',
        ]);
    }
}
