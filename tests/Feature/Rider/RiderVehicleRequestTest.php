<?php

namespace Tests\Feature\Rider;

use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\RiderTripCost;
use App\Models\RiderVehicleRequest;
use App\Models\RiderVehicleViolation;
use App\Models\Setting;
use App\Models\User;
use App\Services\Rider\TripCostService;
use App\Services\Rider\VehicleViolationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * คำขอเปลี่ยนรถ (แอดมินอนุมัติ) + ต้นทุนเที่ยววิ่งจาก GPS ที่แสดงผลอย่างเดียว — ต้องใช้ MySQL
 */
#[Group('rider')]
class RiderVehicleRequestTest extends TestCase
{
    use RefreshDatabase;

    private const FROM = [13.7000, 100.5000];

    private const TO = [13.7000, 100.5300];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Cache::flush();
        config(['services.valhalla.enabled' => true, 'services.valhalla.url' => 'http://valhalla.test']);
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
    }

    private function makeRider(array $overrides = []): Rider
    {
        $user = User::factory()->create();
        $rider = new Rider;
        $rider->forceFill(array_merge([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '0812345678',
            'status' => 'approved',
            'availability' => 'offline',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '1กข 1234',
            'vehicle_registration_image' => 'riders/old/reg.jpg',
            'vehicle_insurance_image' => 'riders/old/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
            'driver_license_image' => 'riders/old/lic.jpg',
            'approved_at' => now(),
        ], $overrides))->save();

        return $rider->fresh();
    }

    private function newBike(array $overrides = []): array
    {
        return array_merge([
            'phone' => '0812345678',
            'vehicle_specs' => 1,
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '2กค 5678',
            'vehicle_brand' => 'Yamaha XMAX',
            'vehicle_color' => 'ดำ',
            'vehicle_engine_type' => 'injection',
            'vehicle_engine_cc' => 300,
            'vehicle_fuel_type' => 'gasohol_95',
        ], $overrides);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    public function test_new_form_rejects_incomplete_or_impossible_specs(): void
    {
        Http::fake();
        Sanctum::actingAs($this->makeRider()->user);

        $this->putJson('/api/v1/rider/profile', $this->newBike(['vehicle_engine_type' => null, 'vehicle_engine_cc' => null, 'vehicle_fuel_type' => null, 'vehicle_plate' => 'abc']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['vehicle_engine_type', 'vehicle_engine_cc', 'vehicle_fuel_type', 'vehicle_plate']);

        // มอเตอร์ไซค์หัวฉีดเติมดีเซลไม่ได้ · 5 ซีซีไม่มีจริง
        $this->putJson('/api/v1/rider/profile', $this->newBike(['vehicle_fuel_type' => 'diesel', 'vehicle_engine_cc' => 5]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['vehicle_fuel_type', 'vehicle_engine_cc']);

        $this->getJson('/api/v1/rider/vehicle-options')->assertOk()
            ->assertJsonPath('data.types.motorcycle.engines.0.value', 'injection')
            ->assertJsonPath('data.types.walk.motor', false);
    }

    public function test_request_needs_insurance_and_accepts_tax_sticker_in_place_of_registration(): void
    {
        Http::fake();
        $rider = $this->makeRider();
        Storage::disk('local')->put('riders/old/reg.jpg', 'old');
        Sanctum::actingAs($rider->user);

        $electric = $this->newBike([
            'vehicle_engine_type' => 'electric', 'vehicle_engine_cc' => null,
            'vehicle_motor_kw' => 5, 'vehicle_fuel_type' => 'electricity',
        ]);
        $this->putJson('/api/v1/rider/profile', $electric)->assertOk()
            ->assertJsonPath('data.vehicle_requested', true)
            ->assertJsonPath('data.rider.vehicle_symbol', '🏍️')
            ->assertJsonPath('data.rider.vehicle_request.documents_missing', ['vehicle_registration', 'vehicle_insurance', 'vehicle_front', 'vehicle_rear']);
        // กดซ้ำ = คำขอเดิม
        $this->putJson('/api/v1/rider/profile', $electric)->assertOk();
        $this->assertSame(1, RiderVehicleRequest::count());

        $request = RiderVehicleRequest::first();
        $admin = $this->admin();
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-request.approve', $request))
            ->assertStatus(422)->assertJsonPath('code', 'DOCUMENTS_INCOMPLETE');

        // รูปป้ายภาษีและ พ.ร.บ. ของคันใหม่อยู่กับคำขอจนกว่าจะอนุมัติ
        Sanctum::actingAs($rider->user);
        foreach (['vehicle_front', 'vehicle_rear'] as $photo) {
            $this->postJson('/api/v1/rider/document', ['type' => $photo, 'image' => UploadedFile::fake()->image('bike.jpg')])->assertOk();
        }
        $this->assertSame('riders/test/front.jpg', $rider->fresh()->vehicle_front_image);
        $newFront = $request->fresh()->vehicle_front_image;
        $tax = ['type' => 'vehicle_tax', 'image' => UploadedFile::fake()->image('tax.jpg')];
        $this->postJson('/api/v1/rider/document', $tax)->assertStatus(422)->assertJsonValidationErrors('expires_at');
        $this->postJson('/api/v1/rider/document', $tax + ['expires_at' => today()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_DOCUMENT_EXPIRY');
        $expires = today()->addYear()->toDateString();
        $this->postJson('/api/v1/rider/document', $tax + ['expires_at' => $expires])
            ->assertOk()->assertJsonPath('data.vehicle_request.documents_missing', ['vehicle_insurance']);
        $this->postJson('/api/v1/rider/document', [
            'type' => 'vehicle_insurance', 'image' => UploadedFile::fake()->image('insurance.jpg'), 'expires_at' => $expires,
        ])->assertOk()->assertJsonPath('data.vehicle_request.documents_missing', []);
        $this->assertSame('riders/old/reg.jpg', $rider->fresh()->vehicle_registration_image);
        $this->assertNull($rider->fresh()->onlineBlockReason());
        $newPath = $request->fresh()->vehicle_tax_image;

        $this->actingAs($admin)->get(route('admin.riders.show', $rider))->assertOk()->assertSee('ขอเปลี่ยนรถ รออนุมัติ')->assertSee('2กค 5678');
        $this->actingAs($admin)->get(route('admin.riders.index', ['needs_review' => 1]))->assertOk()->assertSee('ขอเปลี่ยนรถ รออนุมัติ');
        $this->actingAs($admin)->get(route('admin.riders.vehicle-request.document', [$request, 'vehicle_tax']))->assertOk();

        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-request.approve', $request))->assertOk();

        $fresh = $rider->fresh();
        $this->assertSame('2กค 5678', $fresh->vehicle_plate);
        $this->assertSame(5.0, (float) $fresh->vehicle_motor_kw);
        $this->assertSame('🏍️⚡', $fresh->vehicle_symbol);
        $this->assertNull($fresh->vehicle_registration_image);
        $this->assertSame($newPath, $fresh->vehicle_tax_image);
        $this->assertSame($newFront, $fresh->vehicle_front_image);
        $this->assertSame($expires, $fresh->vehicle_insurance_expires_at->toDateString());
        $this->assertNull($fresh->onlineBlockReason());
        $fresh->forceFill(['availability' => 'online', 'last_location_update' => now(), 'share_location_consent_at' => now()])->save();
        $this->assertTrue(Rider::query()->availableForDelivery()->whereKey($fresh->id)->exists());
        $fresh->forceFill(['vehicle_tax_expires_at' => today()->subDay()])->save();
        $this->assertFalse(Rider::query()->availableForDelivery()->whereKey($fresh->id)->exists());
        $this->assertSame('VEHICLE_DOCUMENTS_REQUIRED', $fresh->onlineBlockReason()['code']);
        $fresh->forceFill(['vehicle_registration_image' => 'riders/reg.jpg', 'vehicle_insurance_expires_at' => today()->subDay()])->save();
        $this->assertSame('VEHICLE_DOCUMENTS_REQUIRED', $fresh->onlineBlockReason()['code']);
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('local')->assertMissing('riders/old/reg.jpg');
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-request.approve', $request))->assertStatus(409);
    }

    public function test_grace_lets_existing_rider_work_until_the_deadline(): void
    {
        $until = now()->addDays(7);
        $rider = $this->makeRider([
            'vehicle_insurance_image' => null, 'vehicle_insurance_expires_at' => null, 'documents_grace_until' => $until,
            'availability' => 'online', 'last_location_update' => now(), 'share_location_consent_at' => now(),
        ]);
        $available = fn () => Rider::query()->availableForDelivery()->whereKey($rider->id)->exists();
        $this->assertNull($rider->onlineBlockReason());
        $this->assertTrue($available());
        $this->actingAs($rider->user)->get(route('user.rider.dashboard'))->assertOk()->assertSee('ส่งเอกสารรถและรูปรถภายใน');
        $this->actingAs($rider->user)->get(route('user.rider.documents'))->assertOk()->assertSee('ส่งเอกสารรถและรูปรถภายใน');

        // ส่ง พ.ร.บ. → เข้าคิวตรวจ แต่ยังออนไลน์และรับงานได้
        Sanctum::actingAs($rider->user);
        $upload = fn (string $type) => $this->postJson('/api/v1/rider/document', [
            'type' => $type, 'image' => UploadedFile::fake()->image('doc.jpg'), 'expires_at' => today()->addYear()->toDateString(),
        ])->assertOk();
        $upload('vehicle_insurance');
        $upload('vehicle_front');
        $this->assertNotNull($rider->fresh()->documents_changed_at);
        $this->assertSame('online', $rider->fresh()->availability);
        $this->assertNull($rider->fresh()->onlineBlockReason());
        $this->assertTrue($available());

        // พ้นกำหนดแต่ยังไม่ผ่านการตรวจ → หยุดรับงาน
        $rider->fresh()->forceFill(['documents_grace_until' => now()->subSecond()])->save();
        $this->assertSame('DOCUMENTS_REVIEW_PENDING', $rider->fresh()->onlineBlockReason()['code']);
        $this->assertFalse($available());

        // เปลี่ยนบัตรประชาชนระหว่างผ่อนผัน → ต้องรอตรวจทันที
        $rider->fresh()->forceFill(['documents_grace_until' => $until, 'documents_changed_at' => null])->save();
        $upload('id_card');
        $this->assertNull($rider->fresh()->documents_grace_until);
        $this->assertSame('offline', $rider->fresh()->availability);
        $this->assertSame('DOCUMENTS_REVIEW_PENDING', $rider->fresh()->onlineBlockReason()['code']);
    }

    public function test_missing_vehicle_photo_blocks_motor_rider_but_not_bicycle(): void
    {
        $rider = $this->makeRider(['vehicle_rear_image' => null]);
        $this->assertSame('VEHICLE_DOCUMENTS_REQUIRED', $rider->onlineBlockReason()['code']);
        $this->assertNull($this->makeRider(['vehicle_type' => 'bicycle', 'vehicle_front_image' => null, 'vehicle_rear_image' => null])->onlineBlockReason());
        $this->actingAs($rider->user)->get(route('user.rider.documents'))->assertOk()
            ->assertSee('รูปรถด้านหน้า')->assertSee('ไม่ต้องส่งซ้ำ')->assertSee(VehicleViolationService::RULE);
        $this->actingAs($rider->user)->get(route('user.rider.settings'))->assertOk()->assertSee(VehicleViolationService::RULE);
    }

    public function test_unregistered_vehicle_blocks_three_days_then_bans_and_can_be_cancelled(): void
    {
        Http::fake();
        $rider = $this->makeRider(['availability' => 'online', 'last_location_update' => now(), 'share_location_consent_at' => now()]);
        $admin = $this->admin();
        $record = fn (string $penalty) => $this->actingAs($admin)->postJson(route('admin.riders.vehicle-violations.store', $rider),
            ['reason' => 'ใช้รถทะเบียน 9กข 999', 'expected_penalty' => $penalty]);

        $this->actingAs($rider->user)->postJson(route('admin.riders.vehicle-violations.store', $rider), ['reason' => 'ลองเอง', 'expected_penalty' => 'block'])->assertForbidden();
        $record('ban')->assertStatus(409);
        $record('block')->assertOk();
        // กดซ้ำระหว่างถูกปิด ต้องไม่กลายเป็นแบน
        $record('block')->assertStatus(409);
        $record('ban')->assertStatus(409);

        $fresh = $rider->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame('offline', $fresh->availability);
        $this->assertSame('VEHICLE_MISMATCH_BLOCKED', $fresh->onlineBlockReason()['code']);
        $this->assertEqualsWithDelta(3 * 86400, now()->diffInSeconds($fresh->work_blocked_until), 60);
        $fresh->forceFill(['availability' => 'online'])->save();
        $available = fn () => Rider::query()->availableForDelivery()->whereKey($rider->id)->exists();
        $this->assertFalse($available());
        $this->actingAs($admin)->get(route('admin.riders.show', $rider))->assertOk()->assertSee('ใช้รถทะเบียน 9กข 999');

        // ครบ 3 วันเปิดเอง · ทำอีก = แบนบัญชีไรเดอร์ ไม่แตะบัญชีสมาชิก
        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->assertNull($rider->fresh()->onlineBlockReason());
        $rider->fresh()->forceFill(['last_location_update' => now()])->save();
        $this->assertTrue($available());
        $this->actingAs($admin)->get(route('admin.riders.show', $rider))->assertOk()->assertSee('บันทึกว่าตรวจพบ');
        $record('ban')->assertOk();
        $this->assertSame('suspended', $rider->fresh()->status);
        $this->assertNull($rider->user->fresh()->blocked_at);
        $this->actingAs($rider->user)->get(route('user.rider.dashboard'))->assertOk()->assertSee('บัญชีไรเดอร์ถูกระงับ');

        // บันทึกผิด → ยกเลิกจากรายการล่าสุด
        [$first, $second] = RiderVehicleViolation::orderBy('id')->get()->all();
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-violations.cancel', $first))->assertStatus(409);
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-violations.cancel', $second))->assertOk();
        $this->assertSame('approved', $rider->fresh()->status);
    }

    public function test_reject_keeps_old_vehicle_and_rider_sees_reason(): void
    {
        Http::fake();
        $rider = $this->makeRider();
        $this->actingAs($rider->user)->post(route('user.rider.settings.update'), $this->newBike())->assertSessionHasNoErrors();
        $request = RiderVehicleRequest::firstOrFail();
        $this->actingAs($rider->user)->get(route('user.rider.settings'))->assertOk()->assertSee('คำขอเปลี่ยนรถ')->assertSee('name="vehicle_engine_cc"', false)
            // ฟอร์มแสดงค่าใหม่ที่ส่งไว้ ไม่ใช่คันเดิม
            ->assertSee('value="2กค 5678"', false)->assertDontSee('value="1กข 1234"', false);
        $this->assertSame('1กข 1234', $rider->fresh()->vehicle_plate);
        $this->actingAs($rider->user)->get(route('user.rider.documents'))->assertOk()->assertSee('คำขอเปลี่ยนรถ');

        $admin = $this->admin();
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-request.reject', $request), [])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.riders.vehicle-request.reject', $request), ['reason' => 'รูปไม่ชัด'])->assertOk();

        $this->assertSame('1กข 1234', $rider->fresh()->vehicle_plate);
        $this->actingAs($rider->user)->get(route('user.rider.settings'))->assertOk()->assertSee('รูปไม่ชัด');
    }

    public function test_approval_waits_until_active_job_is_done_and_rider_can_cancel(): void
    {
        Http::fake();
        $rider = $this->makeRider();
        $job = $this->job($rider, ['status' => 'delivering', 'delivered_at' => null]);
        Sanctum::actingAs($rider->user);
        // เปลี่ยนแค่เชื้อเพลิงของคันเดิม → ไม่ต้องแนบเอกสาร
        $this->putJson('/api/v1/rider/profile', $this->newBike(['vehicle_plate' => '1กข1234']))->assertOk()
            ->assertJsonPath('data.rider.vehicle_request.documents_missing', []);

        $request = RiderVehicleRequest::firstOrFail();
        $this->actingAs($this->admin())->postJson(route('admin.riders.vehicle-request.approve', $request))
            ->assertStatus(409)->assertJsonPath('code', 'HAS_ACTIVE_JOB');

        Sanctum::actingAs($rider->user);
        $this->deleteJson('/api/v1/rider/vehicle-request')->assertOk()->assertJsonPath('data.rider.vehicle_request', null);
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertNotNull($job);
    }

    public function test_change_to_walk_is_approved_at_once_or_after_the_active_job(): void
    {
        Http::fake();
        $rider = $this->makeRider();
        Sanctum::actingAs($rider->user);
        $this->putJson('/api/v1/rider/profile', ['phone' => '0812345678', 'vehicle_type' => 'walk'])->assertOk()
            ->assertJsonPath('data.vehicle_requested', false)
            ->assertJsonPath('data.rider.vehicle_type', 'walk')
            ->assertJsonPath('data.rider.vehicle_request', null)
            ->assertJsonPath('data.rider.documents_missing', []);

        // มีงานค้าง → รอส่งงานเสร็จก่อน แล้วระบบอนุมัติให้เอง
        $busy = $this->makeRider();
        $job = $this->job($busy, ['status' => 'delivering', 'delivered_at' => null]);
        Sanctum::actingAs($busy->user);
        $this->putJson('/api/v1/rider/profile', ['phone' => '0812345678', 'vehicle_type' => 'bicycle'])->assertOk()
            ->assertJsonPath('data.vehicle_requested', true);
        $this->artisan('rider:auto-approve')->assertSuccessful();
        $this->assertSame('motorcycle', $busy->fresh()->vehicle_type);
        $job->forceFill(['status' => 'completed', 'delivered_at' => now()])->save();
        $this->artisan('rider:auto-approve')->assertSuccessful();
        $this->assertSame('bicycle', $busy->fresh()->vehicle_type);

        // ถูกระงับอยู่ → ไม่อนุมัติเอง
        $suspended = $this->makeRider(['status' => 'suspended', 'suspended_at' => now()]);
        Sanctum::actingAs($suspended->user);
        $this->putJson('/api/v1/rider/profile', ['phone' => '0812345678', 'vehicle_type' => 'walk'])->assertOk();
        $this->assertSame('motorcycle', $suspended->fresh()->vehicle_type);
    }

    public function test_pending_walk_application_is_approved_after_kyc_but_not_after_rejection(): void
    {
        Http::fake();
        $pending = ['status' => 'pending', 'approved_at' => null, 'vehicle_type' => 'walk', 'vehicle_plate' => null,
            'vehicle_registration_image' => null, 'driver_license_image' => null, 'pdpa_consent_at' => now()];
        $rider = $this->makeRider($pending);
        $rejectedBefore = $this->makeRider(array_merge($pending, ['rejected_at' => now()]));
        $motor = $this->makeRider(array_merge($pending, ['vehicle_type' => 'motorcycle']));
        foreach ([$rejectedBefore, $motor] as $other) {
            $other->user->forceFill(['kyc_status' => 'approved'])->save();
        }
        $rider->user->forceFill(['kyc_status' => 'pending'])->save();

        $this->artisan('rider:auto-approve')->assertSuccessful();
        $this->assertSame('pending', $rider->fresh()->status, 'ยังไม่ผ่าน KYC');

        $rider->user->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($rider->user)->get(route('user.rider.status'))->assertOk()->assertSee('ระบบอนุมัติอัตโนมัติ');
        $this->actingAs($rider->user)->get(route('user.rider.documents'))->assertOk()->assertSee('ไม่ต้องอัปโหลดเอกสาร');
        $this->artisan('rider:auto-approve')->assertSuccessful();
        $this->assertSame('approved', $rider->fresh()->status);
        $this->assertNull($rider->fresh()->approved_by);
        $this->assertSame('pending', $rejectedBefore->fresh()->status);
        $this->assertSame('pending', $motor->fresh()->status);

        // แอดมินยังกดอนุมัติเองได้โดยไม่ต้องมีเอกสาร
        $this->actingAs($this->admin())->postJson(route('admin.riders.approve', $rejectedBefore))->assertOk();
        $this->assertSame('approved', $rejectedBefore->fresh()->status);
    }

    private function job(Rider $rider, array $overrides = []): RiderJob
    {
        $job = new RiderJob;
        $job->forceFill(array_merge([
            'job_number' => 'T'.uniqid(),
            'rider_id' => $rider->id,
            'customer_id' => User::factory()->create()->id,
            'job_type' => 'delivery',
            'title' => 'ทดสอบ',
            'status' => 'completed',
            'pickup_address' => 'ร้าน',
            'pickup_latitude' => self::FROM[0],
            'pickup_longitude' => self::FROM[1],
            'delivery_address' => 'บ้าน',
            'delivery_latitude' => self::TO[0],
            'delivery_longitude' => self::TO[1],
            'distance_km' => 3.24,
            'total_fee' => 33,
            'platform_fee' => 6.6,
            'rider_earnings' => 26.4,
            'accepted_at' => now()->subMinutes(40),
            'picked_up_at' => now()->subMinutes(30),
            'delivered_at' => now()->subMinutes(2),
        ], $overrides))->save();

        return $job->fresh();
    }

    /** วิ่งเส้นตรงจากร้านไปบ้าน · $offsetLat = เบี่ยงกลางทาง · $stopSeconds = จอดติดกลางทาง */
    private function drive(RiderJob $job, float $offsetLat = 0.0, int $stopSeconds = 0): void
    {
        $time = $job->picked_up_at->copy()->addSeconds(5);
        for ($i = 0; $i <= 30; $i++) {
            $middle = $i > 8 && $i < 22;
            RiderLocation::create([
                'rider_id' => $job->rider_id, 'job_id' => $job->id,
                'latitude' => self::FROM[0] + ($middle ? $offsetLat : 0),
                'longitude' => self::FROM[1] + $i * 0.001,
                'accuracy' => 10, 'recorded_at' => $time,
            ]);
            $time = $time->copy()->addSeconds(15 + ($i === 15 ? $stopSeconds : 0));
        }
    }

    private function fakeRoute(): void
    {
        $shape = \App\Services\Routing\Polyline::encode([self::FROM, self::TO], 6);
        Http::fake(['*/route' => Http::response(['trip' => ['summary' => ['length' => 3.24, 'time' => 400], 'legs' => [['shape' => $shape]]]])]);
    }

    public function test_trip_cost_is_shown_but_never_paid(): void
    {
        $this->fakeRoute();
        $rider = $this->makeRider(['vehicle_engine_type' => 'injection', 'vehicle_engine_cc' => 300, 'vehicle_fuel_type' => 'gasohol_95']);
        $job = $this->job($rider);
        $this->drive($job, 0.0, 285);

        $this->artisan('rider:trip-cost')->assertSuccessful();

        $cost = RiderTripCost::where('job_id', $job->id)->firstOrFail();
        $this->assertSame('good', $cost->quality);
        $this->assertTrue($cost->on_route);
        $this->assertEqualsWithDelta(3.24, $cost->gps_km, 0.05);
        // ติด ~4.7 นาที ฟรี 3 นาที · รถ 300 ซีซีกินน้ำมันกว่ารถอ้างอิง
        $this->assertGreaterThan(1.0, $cost->traffic_extra);
        $this->assertGreaterThan(0.5, $cost->fuel_extra);
        $this->assertSame(0.0, $cost->distance_extra);
        $this->assertSame('26.40', number_format((float) $job->fresh()->rider_earnings, 2));
        $this->assertDatabaseCount('wallet_transactions', 0);

        Sanctum::actingAs($rider->user);
        $this->getJson('/api/v1/rider/jobs/'.$job->id)->assertOk()
            ->assertJsonPath('data.job.trip_cost.paid', false);
        $this->assertNull($job->toApiDetail(null)['trip_cost'], 'หน้าติดตามของลูกค้าต้องไม่เห็น');
        $this->actingAs($rider->user)->get(route('user.rider.jobs.show', $job->id))->assertOk()->assertSee('ระยะวิ่งจริงและต้นทุนเที่ยว');
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.rider-jobs.show', $job))->assertOk()->assertSee('ต้นทุนเที่ยวจาก GPS');
        $this->actingAs($admin)->get(route('admin.riders.settings'))->assertOk()->assertSee('ราคาเชื้อเพลิงที่ใช้คำนวณ');
    }

    public function test_leaving_the_route_removes_every_extra(): void
    {
        $this->fakeRoute();
        $rider = $this->makeRider(['vehicle_engine_type' => 'injection', 'vehicle_engine_cc' => 300, 'vehicle_fuel_type' => 'gasohol_95']);
        $job = $this->job($rider);
        // ห่างเส้นทาง ~330 ม. ตลอดช่วงกลาง
        $this->drive($job, 0.003, 285);

        $cost = app(TripCostService::class)->calculate($job);

        $this->assertFalse($cost->on_route);
        $this->assertSame(0.0, $cost->extra_total);
        $this->assertSame(26.4, $cost->suggested_earnings);
    }

    public function test_missing_gps_gives_no_extra_and_route_outage_is_retried(): void
    {
        $rider = $this->makeRider();
        $job = $this->job($rider);

        Http::fake(['*/route' => Http::sequence()->push('', 503)->push(['trip' => null], 200)]);
        $this->assertNull(app(TripCostService::class)->calculate($job));

        $cost = app(TripCostService::class)->calculate($job);
        $this->assertSame('none', $cost->quality);
        $this->assertSame(0.0, $cost->extra_total);
    }
}
