<?php

namespace Tests\Feature\Rider;

use App\Models\Notification as InAppNotification;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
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
 * ร้านเลือก "แจ้งทุกคนที่ว่างใกล้ร้าน" ต้องแจ้งทุกคนพร้อมกันจริง แม้แอดมินตั้งโหมดเสนอทีละคน (ไล่ตรวจ 2026-12-20)
 *
 * เดิม dispatch() ใช้โหมดของระบบทับ ทำให้ตัวเลือกของร้าน (และการแจ้งทุกคนต่อเมื่อไรเดอร์ที่ร้านเลือกไม่รับ)
 * กลายเป็นเสนอทีละคนเมื่อระบบตั้ง rider.dispatch_mode = cascade
 */
#[Group('rider')]
class StorePickDispatchModeTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        Setting::set('rider.dispatch_mode', 'cascade', 'string', 'rider');
        Cache::flush();
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function makeRiderOrder(): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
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

        return [$seller, $order];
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

    private function offersTo(Rider $rider): int
    {
        return InAppNotification::where('user_id', $rider->user_id)->where('type', 'rider_job_offer')->count();
    }

    public function test_nearby_choice_notifies_everyone_even_in_cascade_mode(): void
    {
        [$seller, $order] = $this->makeRiderOrder();
        $a = $this->makeOnlineRider();
        $b = $this->makeOnlineRider();

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'nearby',
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('broadcast', $job->dispatch_type);
        $this->assertSame(1, $this->offersTo($a), 'ไรเดอร์ใกล้ร้านทุกคนได้แจ้งเตือนพร้อมกัน');
        $this->assertSame(1, $this->offersTo($b), 'ไรเดอร์ใกล้ร้านทุกคนได้แจ้งเตือนพร้อมกัน');
    }

    public function test_store_lock_ending_falls_back_to_everyone_nearby(): void
    {
        [$seller, $order] = $this->makeRiderOrder();
        $picked = $this->makeOnlineRider();
        $other = $this->makeOnlineRider();

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_pick' => 'rider',
            'pick_rider_id' => $picked->id,
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('locked', $job->dispatch_type);

        // ไรเดอร์ที่ร้านเลือกไม่รับทันเวลา → รอบกวาดทุกนาทีปลดล็อกแล้วแจ้งทุกคนใกล้ร้าน (ไม่ใช่ทีละคน)
        $this->travel(5)->minutes();
        $this->artisan('rider:sweep-pending')->assertSuccessful();

        $this->assertSame('broadcast', $job->fresh()->dispatch_type);
        $this->assertSame(1, $this->offersTo($other));
    }
}
