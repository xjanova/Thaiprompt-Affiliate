<?php

namespace Tests\Feature\Rider;

use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * จุดที่ติดในเส้นทาง "ร้านเรียกไรเดอร์" (ไล่ตรวจ 2026-12-20)
 *
 *   - ร้านเลือกไรเดอร์เอง → ไรเดอร์เห็นว่า "ร้านเลือกคุณ" ไม่ใช่ "ลูกค้าประจำล็อกเรียก" และไม่เห็นการ์ดผู้ซื้อก่อนรับงาน
 *   - งบโบนัสของร้านต่ำกว่า ฿10 → ไม่เปิดช่องโบนัส (เดิมเติมโบนัสแนะนำ ฿1-9 แล้วกดเรียกไรเดอร์ไม่ผ่าน 422)
 *   - ปุ่มเรียกไรเดอร์ถูกซ่อนเพราะตั้งค่าร้าน → แอปได้เหตุผล rider_request_blocked_reason
 *   - ระบบบล็อกกลางปฏิเสธการแบน (แบนบัญชีตัวเอง) → ตอบเป็นข้อความ ไม่ใช่ 500
 */
#[Group('rider')]
class CallRiderFlowGapsTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const APP_HEADERS = ['X-App-Build' => '44'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    /**
     * @return array{0: User, 1: Order, 2: User}
     */
    private function makeRiderOrder(array $overrides = [], bool $riderDelivery = true): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => $riderDelivery]);
        $product = $this->makeProduct($seller, $store, ['price' => 300]);
        $buyer = $this->makeBuyer();
        $address = $this->makeAddress($buyer, true);

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], array_merge([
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
        ], $overrides));

        return [$seller, $order, $buyer];
    }

    private function makeOnlineRider(): Rider
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        $rider = Rider::forceCreate([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'online',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'last_latitude' => self::STORE_LAT + 0.001,
            'last_longitude' => self::STORE_LNG + 0.001,
            'last_location_update' => now(),
            'share_location_consent_at' => now(),
            'approved_at' => now(),
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ]);

        app(WalletService::class)->getOrCreateWallet($user)->forceFill(['balance' => 500])->save();

        return $rider->fresh();
    }

    public function test_store_picked_rider_sees_store_lock_not_buyer_lock(): void
    {
        [$seller, $order] = $this->makeRiderOrder();
        $picked = $this->makeOnlineRider();

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'rider',
            'pick_rider_id' => $picked->id,
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('locked', $job->dispatch_type, 'ไรเดอร์ที่ร้านเลือกต้องได้สิทธิ์รับก่อน');
        $this->assertSame('store', $job->preferred_by_role);

        Sanctum::actingAs($picked->user);
        $this->getJson('/api/v1/rider/jobs/available', self::APP_HEADERS)
            ->assertOk()
            ->assertJsonPath('data.jobs.0.id', $job->id)
            ->assertJsonPath('data.jobs.0.locked_by_store', true)
            ->assertJsonPath('data.jobs.0.locked_by_buyer', false)
            ->assertJsonPath('data.jobs.0.buyer', null);

        // หมดสิทธิ์แล้ว → ป้ายหาย (งานเปิดให้ทุกคน ไม่ควรติดป้าย/ถูกดันขึ้นบนสุด)
        $job->forceFill(['preferred_until' => now()->subSecond()])->save();
        $this->getJson('/api/v1/rider/jobs/available', self::APP_HEADERS)
            ->assertOk()
            ->assertJsonPath('data.jobs.0.locked_by_store', false);
    }

    public function test_bonus_field_closed_when_shop_budget_is_below_minimum(): void
    {
        // รายได้ร้านจากออเดอร์นี้ ฿7 → ตั้งโบนัสขั้นต่ำ ฿10 ไม่ได้
        [$seller, $order] = $this->makeRiderOrder(['seller_earning' => 7]);
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.can_boost', false)
            ->assertJsonPath('data.allowed_actions', fn ($actions) => in_array('request_rider', $actions, true));

        // เรียกไรเดอร์โดยไม่ตั้งโบนัสได้ตามปกติ
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])
            ->assertOk()
            ->assertJsonPath('data.rider.status', 'pending');
    }

    public function test_hidden_call_rider_button_comes_with_a_reason(): void
    {
        [$seller, $order] = $this->makeRiderOrder([], false);
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_actions', fn ($actions) => ! in_array('request_rider', $actions, true))
            ->assertJsonPath('data.rider_request_blocked_reason', fn ($reason) => is_string($reason) && str_contains($reason, 'ส่งด้วยไรเดอร์'));

        // เปิดส่งด้วยไรเดอร์แล้ว → ปุ่มกลับมา ไม่มีเหตุผลค้าง
        $order->resolveStore()->forceFill(['rider_delivery_enabled' => true])->save();
        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_actions', fn ($actions) => in_array('request_rider', $actions, true))
            ->assertJsonPath('data.rider_request_blocked_reason', null);
    }

    public function test_ban_rejected_by_moderation_is_not_a_server_error(): void
    {
        [$seller] = $this->makeRiderOrder();

        // ร้านที่สมัครไรเดอร์ด้วยบัญชีเดียวกัน แล้วกดแบนตัวเอง
        $selfRider = Rider::forceCreate([
            'user_id' => $seller->id,
            'full_name' => 'ร้านวิ่งเอง',
            'phone' => '0899999999',
            'status' => 'approved',
            'availability' => 'offline',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ]);

        Sanctum::actingAs($seller);
        $response = $this->postJson("/api/v1/seller/riders/{$selfRider->id}/ban", ['banned' => true]);

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertLessThan(500, $response->status(), 'ต้องตอบเป็นข้อความ ไม่ใช่ 500');
        $response->assertJsonPath('success', false);
    }
}
