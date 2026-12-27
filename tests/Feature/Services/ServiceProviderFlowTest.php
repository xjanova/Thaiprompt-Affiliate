<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingLocation;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\ServiceBookingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ระบบช่าง/บริการ (2026-11-19)
 *
 * - หาช่างตามพื้นที่จริง (เดิม SQL อ้างคอลัมน์ที่ไม่มี → หาช่างไม่เคยได้)
 * - state guard รับ/ปฏิเสธ/เริ่มงาน · ช่างปฏิเสธ → ส่งให้คนถัดไป · หาไม่ได้ → ยกเลิก+คืนเงิน
 * - API ช่างในแอป + รีวิว + ไม่หลุดเลขบัตร/บัญชีช่างไปถึงลูกค้า
 */
class ServiceProviderFlowTest extends MoneyTestCase
{
    protected User $buyer;

    protected ServiceCategory $svcCategory;

    protected Service $service;

    protected ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        // ไฟล์บัตร/รูปโปรไฟล์ที่อัปโหลดในเทสต์ ไม่เขียนลง storage จริง
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::fake('public');

        $this->buyer = $this->makeUser('ลูกค้าทดสอบ', 5000);
        $this->svcCategory = ServiceCategory::create(['name' => 'ซ่อมแอร์', 'slug' => 'aircon-'.Str::random(6), 'is_active' => true]);
        $this->service = Service::create([
            'category_id' => $this->svcCategory->id, 'owner_id' => $this->buyer->id, 'name' => 'ล้างแอร์',
            'slug' => 'clean-'.Str::random(6), 'base_price' => 800, 'requires_location' => true, 'is_active' => true,
        ]);
        // พื้นที่สีลม รัศมี 5 กม.
        $this->area = ServiceArea::create([
            'owner_id' => $this->buyer->id, 'name' => 'สีลม', 'province' => 'กรุงเทพมหานคร', 'center_latitude' => 13.7270, 'center_longitude' => 100.5340,
            'radius_km' => 5, 'is_active' => true,
        ]);
    }

    protected function makeProvider(string $name, array $attrs = [], bool $inArea = true): ServiceProvider
    {
        $user = $this->makeUser($name);
        $provider = ServiceProvider::create(array_merge([
            'user_id' => $user->id, 'owner_id' => $user->id, 'name' => $name, 'display_name' => $name,
            'phone' => '0812345678', 'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
            'id_card_number' => '1101700203450', 'bank_name' => 'ธนาคารกสิกรไทย',
            'bank_account_number' => '1234567890', 'bank_account_name' => $name,
        ], $attrs));
        $provider->categories()->attach($this->svcCategory->id);
        if ($inArea) {
            $provider->areas()->attach($this->area->id);
        }

        return $provider;
    }

    /** การจองที่ลูกค้าจ่ายแล้ว พิกัดลูกค้าที่ (lat,lng) */
    protected function paidBooking(float $lat = 13.7280, float $lng = 100.5350): ServiceBooking
    {
        $booking = ServiceBooking::create([
            'booking_number' => 'SB-'.Str::upper(Str::random(8)),
            'user_id' => $this->buyer->id, 'service_id' => $this->service->id, 'scheduled_at' => now()->addHours(2),
            'base_price' => 800, 'subtotal' => 800, 'total_amount' => 800,
            'payment_method' => 'wallet', 'payment_status' => 'pending', 'status' => 'pending',
        ]);
        ServiceBookingLocation::create([
            'booking_id' => $booking->id, 'type' => 'service_location', 'latitude' => $lat, 'longitude' => $lng,
            'address' => '99 ถนนสีลม แขวงสุริยวงศ์ เขตบางรัก', 'contact_name' => 'คุณลูกค้า', 'contact_phone' => '0899999999',
        ]);
        app(ServiceBookingService::class)->processPayment($booking->fresh(), 'wallet');

        return $booking->fresh();
    }

    public function test_assigns_provider_inside_service_area(): void
    {
        $near = $this->makeProvider('ช่างสีลม');
        $this->makeProvider('ช่างนอกพื้นที่', [], false);

        $this->assertTrue(app(ServiceBookingService::class)->tryAssignProvider($this->paidBooking()));

        $booking = ServiceBooking::latest('id')->first();
        $this->assertSame('notifying_provider', $booking->status);
        $this->assertSame($near->id, (int) $booking->provider_id);
        $this->assertSame('busy', $near->fresh()->status);
    }

    public function test_customer_outside_every_area_stays_searching_instead_of_erroring(): void
    {
        $this->makeProvider('ช่างสีลม');
        // เชียงใหม่ ไกลจากสีลม
        $booking = $this->paidBooking(18.7883, 98.9853);

        $this->assertFalse(app(ServiceBookingService::class)->tryAssignProvider($booking));
        $this->assertSame('paid', $booking->fresh()->status);
    }

    public function test_service_all_areas_provider_uses_own_radius(): void
    {
        $p = $this->makeProvider('ช่างทุกที่', [
            'service_all_areas' => true, 'max_distance_km' => 10,
            'current_latitude' => 18.79, 'current_longitude' => 98.98,
        ], false);

        $this->assertTrue(app(ServiceBookingService::class)->tryAssignProvider($this->paidBooking(18.7883, 98.9853)));
        $this->assertSame($p->id, (int) ServiceBooking::latest('id')->first()->provider_id);
    }

    public function test_reject_hands_job_to_next_provider_and_never_back(): void
    {
        $a = $this->makeProvider('ช่าง A', ['rating' => 5]);
        $b = $this->makeProvider('ช่าง B', ['rating' => 3]);
        $svc = app(ServiceBookingService::class);

        $booking = $this->paidBooking();
        $svc->tryAssignProvider($booking);
        $first = (int) $booking->fresh()->provider_id;
        $other = $first === $a->id ? $b : $a;

        $svc->rejectBooking($booking->fresh(), 'ไม่สะดวก');

        $booking->refresh();
        $this->assertSame('notifying_provider', $booking->status);
        $this->assertSame($other->id, (int) $booking->provider_id);
        $this->assertSame('available', ServiceProvider::find($first)->status);

        // คนที่สองปฏิเสธด้วย → ไม่มีใครเหลือ งานค้างรอหาช่าง (ไม่วนกลับไปหาคนแรก)
        $svc->rejectBooking($booking->fresh(), 'ไม่สะดวกเหมือนกัน');
        $this->assertSame('provider_rejected', $booking->fresh()->status);
    }

    public function test_accept_is_refused_after_customer_cancelled(): void
    {
        $this->makeProvider('ช่างสีลม');
        $svc = app(ServiceBookingService::class);
        $booking = $this->paidBooking();
        $svc->tryAssignProvider($booking);
        $svc->cancelBooking($booking->fresh(), 'เปลี่ยนใจ', 'customer');

        $this->expectExceptionMessage('ไม่อยู่ในสถานะที่รับได้');
        $svc->acceptBooking($booking->fresh());
    }

    public function test_dispatch_times_out_silent_provider_then_refunds_when_nobody_left(): void
    {
        $this->makeProvider('ช่างเงียบ');
        $svc = app(ServiceBookingService::class);
        $booking = $this->paidBooking();
        $svc->tryAssignProvider($booking);
        $booking->refresh()->forceFill([
            'provider_response_deadline' => now()->subMinute(),
            'created_at' => now()->subHour(),
            // เวลาที่เลิกหานับจากรอบหาล่าสุด ไม่ใช่เวลาสร้าง
            'search_started_at' => now()->subHour(),
            'scheduled_at' => now()->addMinutes(20),
        ])->save();

        $balanceBefore = (float) $this->buyer->wallet->fresh()->balance;
        $stats = $svc->dispatchPendingBookings(30);

        $this->assertSame(1, $stats['expired']);
        $this->assertSame(1, $stats['cancelled']);
        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('refunded', $booking->payment_status);
        $this->assertEqualsWithDelta($balanceBefore + 800, (float) $this->buyer->wallet->fresh()->balance, 0.01);
    }

    public function test_future_booking_keeps_searching(): void
    {
        $svc = app(ServiceBookingService::class);
        $booking = $this->paidBooking();
        $booking->forceFill(['created_at' => now()->subHours(2), 'scheduled_at' => now()->addDay()])->save();

        $stats = $svc->dispatchPendingBookings(30);

        $this->assertSame(0, $stats['cancelled']);
        $this->assertSame('paid', $booking->fresh()->status);
    }

    public function test_provider_api_register_and_job_lifecycle(): void
    {
        $user = $this->makeUser('ช่างสมัครใหม่');
        Sanctum::actingAs($user);
        config(['ekyc.enforce' => false]);

        $this->getJson('/api/v1/provider/me')->assertOk()->assertJsonPath('data.status', 'none');

        $this->post('/api/v1/provider/register', [
            'display_name' => 'ช่างเอก',
            'phone' => '0811112222',
            'id_card_number' => '1101700203450',
            'id_card_photo' => \Illuminate\Http\UploadedFile::fake()->image('id.jpg'),
            'categories' => [$this->svcCategory->id],
            'service_areas' => [$this->area->id],
            'bank_name' => 'ธนาคารกสิกรไทย',
            'bank_account_number' => '123-4-56789-0',
            'bank_account_name' => 'ช่างเอก',
            'accept_terms' => 1,
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending');

        // ยังไม่อนุมัติ → เปิดรับงานไม่ได้
        $this->postJson('/api/v1/provider/availability', ['online' => true])->assertStatus(403)->assertJsonPath('code', 'NOT_APPROVED');

        $provider = ServiceProvider::where('user_id', $user->id)->firstOrFail();
        $provider->update(['verification_status' => 'approved', 'is_active' => true]);
        $this->postJson('/api/v1/provider/availability', ['online' => true])->assertOk()->assertJsonPath('data.status', 'available');

        $booking = $this->paidBooking();
        app(ServiceBookingService::class)->tryAssignProvider($booking);
        $this->assertSame($provider->id, (int) $booking->fresh()->provider_id);

        // ก่อนรับงาน: ไม่เห็นเบอร์ลูกค้า
        $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.customer.phone', null)
            ->assertJsonPath('data.actions.can_accept', true);

        $this->postJson("/api/v1/provider/bookings/{$booking->id}/accept")->assertOk();
        $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.customer.phone', '0899999999')
            ->assertJsonPath('data.status', 'provider_accepted');

        // ปิดรับงานระหว่างมีงานค้าง → ไม่ได้
        $this->postJson('/api/v1/provider/availability', ['online' => false])->assertStatus(422)->assertJsonPath('code', 'HAS_ACTIVE_JOB');

        $this->postJson("/api/v1/provider/bookings/{$booking->id}/start-journey")->assertOk()->assertJsonPath('data.status', 'provider_on_way');
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/start-service")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        // กดซ้ำไม่ error และไม่จ่ายซ้ำ
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/complete")->assertOk();

        $this->getJson('/api/v1/provider/bookings?tab=history')->assertOk()->assertJsonPath('data.items.0.id', $booking->id);
        $this->getJson('/api/v1/provider/earnings')->assertOk()->assertJsonPath('data.jobs', 1);
    }

    public function test_register_rejects_bad_thai_id(): void
    {
        Sanctum::actingAs($this->makeUser('ช่างกรอกผิด'));
        config(['ekyc.enforce' => false]);

        $this->post('/api/v1/provider/register', [
            'display_name' => 'ช่าง', 'phone' => '0811112222', 'id_card_number' => '1234567890123',
            'id_card_photo' => \Illuminate\Http\UploadedFile::fake()->image('id.jpg'),
            'categories' => [$this->svcCategory->id], 'service_all_areas' => 1,
            'bank_name' => 'ธนาคารกสิกรไทย', 'bank_account_number' => '1234567890', 'bank_account_name' => 'ช่าง',
            'accept_terms' => 1,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('id_card_number');
    }

    public function test_customer_api_hides_provider_identity_documents_and_can_review_once(): void
    {
        $provider = $this->makeProvider('ช่างสีลม');
        $svc = app(ServiceBookingService::class);
        $booking = $this->paidBooking();
        $svc->tryAssignProvider($booking);

        Sanctum::actingAs($this->buyer);
        $json = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->json('data.provider');
        $this->assertArrayNotHasKey('id_card_number', $json);
        $this->assertArrayNotHasKey('bank_account_number', $json);

        // ยังไม่จบงาน → รีวิวไม่ได้
        $this->postJson("/api/v1/bookings/{$booking->id}/review", ['rating' => 5])->assertStatus(422);

        $svc->acceptBooking($booking->fresh());
        $svc->startService($booking->fresh());
        $svc->completeService($booking->fresh());

        $this->postJson("/api/v1/bookings/{$booking->id}/review", ['rating' => 4, 'review' => 'ดีมาก'])->assertOk();
        $this->postJson("/api/v1/bookings/{$booking->id}/review", ['rating' => 1])->assertStatus(422);
        $this->assertEquals(4.0, (float) $provider->fresh()->rating);
        $this->assertSame(1, (int) $provider->fresh()->total_reviews);
    }

    public function test_failed_wallet_payment_closes_the_unpaid_booking(): void
    {
        $poor = $this->makeUser('ลูกค้าเงินไม่พอ', 10);
        Sanctum::actingAs($poor);

        $this->postJson('/api/v1/bookings', [
            'service_id' => $this->service->id,
            'scheduled_at' => now()->addHours(3)->toIso8601String(),
            'customer_latitude' => 13.728, 'customer_longitude' => 100.535,
            'customer_address' => '99 ถนนสีลม',
            'payment_method' => 'wallet',
        ])->assertStatus(400);

        $this->assertSame(0, ServiceBooking::where('user_id', $poor->id)->where('status', '!=', 'cancelled')->count());
    }

    public function test_other_provider_cannot_touch_job(): void
    {
        $this->makeProvider('ช่างสีลม');
        $booking = $this->paidBooking();
        app(ServiceBookingService::class)->tryAssignProvider($booking);

        $intruder = $this->makeProvider('ช่างอื่น', ['status' => 'offline']);
        Sanctum::actingAs($intruder->user);
        $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertStatus(403);
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/complete")->assertStatus(403);
    }
}
