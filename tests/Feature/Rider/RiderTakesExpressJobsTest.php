<?php

namespace Tests\Feature\Rider;

use App\Models\Rider;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Rider\ParcelCourierService;
use App\Services\Shop\ExpressDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ไรเดอร์ที่อนุมัติแล้วกดครั้งเดียว รับงาน "ส่งของด่วน" ของร้าน e-commerce ได้ (งานช่าง หมวด parcel-delivery)
 */
#[Group('rider')]
class RiderTakesExpressJobsTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Cache::flush();
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        // หมวดคนส่งของต้องมีอยู่ (makeCourier สร้างหมวดให้ แล้วเอาคนส่งตัวอย่างออก)
        $this->makeCourier()->forceDelete();
    }

    private function makeRider(array $overrides = []): Rider
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        $rider = new Rider;
        $rider->forceFill($overrides + [
            'user_id' => $user->id, 'full_name' => 'ไรเดอร์ทดสอบ', 'phone' => '0812345678',
            'status' => 'approved', 'availability' => 'offline', 'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle', 'vehicle_plate' => '1กข 1234', 'approved_at' => now(),
            'last_latitude' => self::STORE_LAT, 'last_longitude' => self::STORE_LNG,
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ])->save();

        return $rider->fresh();
    }

    private function join(Rider $rider, array $body = ['join' => true])
    {
        Sanctum::actingAs($rider->user);

        return $this->postJson('/api/v1/rider/courier', $body);
    }

    private function shopHasCourier($store): bool
    {
        Cache::flush();
        $this->app->forgetInstance(ExpressDeliveryService::class);

        return app(ExpressDeliveryService::class)->offeredBy($store->fresh());
    }

    public function test_one_tap_makes_an_approved_rider_a_courier_and_the_shop_can_offer_express(): void
    {
        [, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $this->assertFalse($this->shopHasCourier($store), 'ยังไม่มีคนส่ง ร้านต้องยังเสนอไม่ได้');

        $rider = $this->makeRider();
        Sanctum::actingAs($rider->user);
        $this->getJson('/api/v1/rider/status')->assertOk()
            ->assertJsonPath('data.courier.joined', false)->assertJsonPath('data.courier.can_join', true);

        $this->join($rider)->assertOk()->assertJsonPath('data.courier.joined', true)->assertJsonPath('data.courier.open', false);
        $this->join($rider)->assertOk(); // กดซ้ำ

        $provider = ServiceProvider::where('user_id', $rider->user_id)->sole();
        $this->assertSame('approved', $provider->verification_status);
        $this->assertSame([ExpressDeliveryService::TRADE], $provider->categories->pluck('slug')->all(), 'ได้หมวดส่งของหมวดเดียว ไม่ได้งานช่างอย่างอื่น');
        $this->assertSame((int) $rider->id, (int) $provider->rider_id);
        $this->assertTrue($this->shopHasCourier($store));

        // เปิดรับงานด้วยทางเดียวกับช่างทุกคน
        $this->postJson('/api/v1/provider/availability', ['online' => true, 'latitude' => self::STORE_LAT, 'longitude' => self::STORE_LNG])->assertOk();
        $this->getJson('/api/v1/rider/status')->assertJsonPath('data.courier.open', true);
    }

    public function test_a_suspended_rider_is_not_offered_parcels(): void
    {
        [, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $rider = $this->makeRider();
        $this->join($rider)->assertOk();
        $this->assertTrue($this->shopHasCourier($store));

        $rider->fresh()->suspend(User::factory()->create(['role' => 'admin']), 'ทดสอบ');
        $this->assertFalse($this->shopHasCourier($store));
    }

    public function test_who_cannot_join(): void
    {
        $cases = [
            'รอตรวจ' => [['status' => 'pending'], 'PENDING_REVIEW'],
            'ถูกระงับ' => [['status' => 'suspended', 'suspended_at' => now()], 'SUSPENDED'],
            'จักรยาน' => [['vehicle_type' => 'bicycle'], 'VEHICLE_NOT_FIT'],
            'ไม่รู้ตำแหน่ง' => [['last_latitude' => null, 'last_longitude' => null], 'LOCATION_REQUIRED'],
        ];
        foreach ($cases as $name => [$fields, $code]) {
            $rider = $this->makeRider($fields);
            $this->join($rider)->assertStatus(403)->assertJsonPath('data.block_code', $code);
            $this->assertFalse(ServiceProvider::where('user_id', $rider->user_id)->exists(), $name);
        }

        // ยังไม่ยืนยันตัวตน
        config(['ekyc.enforce' => true]);
        $rider = $this->makeRider();
        $rider->user->forceFill(['kyc_status' => 'not_submitted', 'kyc_verified_at' => null])->save();
        $this->join($rider->fresh())->assertStatus(422);
        $this->assertFalse(ServiceProvider::where('user_id', $rider->user_id)->exists());
    }

    public function test_an_existing_technician_account_keeps_the_team_decision(): void
    {
        foreach (['pending' => 'PROVIDER_PENDING', 'rejected' => 'PROVIDER_REJECTED', 'approved' => 'PROVIDER_CLOSED'] as $status => $code) {
            $rider = $this->makeRider();
            $provider = ServiceProvider::create([
                'user_id' => $rider->user_id, 'owner_id' => $rider->user_id, 'name' => 'ช่างเดิม', 'phone' => '0812345678',
                'status' => 'offline', 'verification_status' => $status, 'is_active' => false,
            ]);
            $this->join($rider)->assertStatus(403)->assertJsonPath('data.block_code', $code);
            $this->assertSame($status, $provider->fresh()->verification_status);
            $this->assertFalse((bool) $provider->fresh()->is_active);
        }

        // ช่างที่อนุมัติแล้ว: เพิ่มหมวด ไม่แตะหมวดเดิม
        $rider = $this->makeRider();
        $other = \App\Models\ServiceCategory::firstOrCreate(['slug' => 'electrician'], ['name' => 'ช่างไฟฟ้า', 'is_active' => true]);
        $provider = ServiceProvider::create([
            'user_id' => $rider->user_id, 'owner_id' => $rider->user_id, 'name' => 'ช่างเดิม', 'phone' => '0899999999',
            'status' => 'offline', 'verification_status' => 'approved', 'is_active' => true, 'max_distance_km' => 7,
        ]);
        $provider->categories()->attach($other->id);
        $this->join($rider)->assertOk();
        $this->assertEqualsCanonicalizing(['electrician', ExpressDeliveryService::TRADE], $provider->fresh()->categories->pluck('slug')->all());
        $this->assertSame(['ช่างเดิม', '0899999999'], [$provider->fresh()->name, $provider->fresh()->phone]);

        $this->join($rider, ['join' => false])->assertOk()->assertJsonPath('data.courier.joined', false);
        $this->assertSame(['electrician'], $provider->fresh()->categories->pluck('slug')->all());
    }

    public function test_cannot_leave_while_a_parcel_is_on_the_way(): void
    {
        $rider = $this->makeRider();
        $this->join($rider)->assertOk();
        $provider = ServiceProvider::where('user_id', $rider->user_id)->sole();
        $booking = new ServiceBooking;
        $booking->forceFill([
            'booking_number' => 'BK-TEST-1', 'user_id' => $this->makeBuyer()->id, 'provider_id' => $provider->id,
            'category_id' => app(ExpressDeliveryService::class)->category()->id, 'status' => 'provider_accepted', 'scheduled_at' => now(),
        ])->save();

        $this->join($rider, ['join' => false])->assertStatus(403)->assertJsonPath('data.block_code', 'HAS_ACTIVE_JOB');
        $booking->forceFill(['status' => 'completed'])->save();
        $this->join($rider, ['join' => false])->assertOk();
        $this->assertNull(app(ParcelCourierService::class)->state($rider->fresh())['reason']);
    }

    public function test_web_dashboard_has_the_same_button(): void
    {
        $this->withoutVite();
        $rider = $this->makeRider();
        $this->actingAs($rider->user);

        $this->get(route('user.rider.dashboard'))->assertOk()->assertSee('รับงานส่งของด่วน');
        $this->post(route('user.rider.courier'), ['join' => 1])->assertRedirect()->assertSessionHas('success');
        $this->get(route('user.rider.dashboard'))->assertOk()->assertSee('ไปเปิดรับงาน')->assertSee('เลิกรับงานนี้');
        $this->get(route('provider.dashboard'))->assertOk();
        $this->post(route('user.rider.courier'), ['join' => 0])->assertRedirect()->assertSessionHas('success');
        $this->get(route('user.rider.dashboard'))->assertOk()->assertDontSee('เลิกรับงานนี้');
    }
}
