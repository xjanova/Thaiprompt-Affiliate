<?php

namespace Tests\Feature\Rider;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\RiderDispatchService;
use App\Services\RiderJobService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Rider\Fixtures\FakeDeliverableSource;
use Tests\TestCase;

/**
 * กติกาเดียวกันทุกทางของงานไรเดอร์ (ต้องใช้ MySQL — รันบน CI)
 *
 *   - B1 วงเงิน COD ฟังก์ชันเดียว (รวมโบนัสร้าน + งานค้างนำส่ง) ใช้ทั้งรับงาน/เสนองาน/รายการงาน/ภาระกันถอน
 *   - B2 cascade: ปฏิเสธแล้วเสนอคนถัดไป (เลือกใต้ล็อก) ไม่เสนอคนเดิมซ้ำ ไม่ทับข้อเสนอที่ยังไม่หมดเวลา
 *   - B3 งานที่ไรเดอร์ปฏิเสธไม่โผล่ในรายการงานของคนนั้น · ไรเดอร์เรียงตามระยะ
 *   - B8 ออเดอร์ต้นทางถูกยกเลิก/คืนเงินแล้ว → รับงานไม่ได้
 */
#[Group('rider')]
class RiderDispatchCodConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private const PICKUP_LAT = 13.7291;

    private const PICKUP_LNG = 100.5210;

    private RiderJobService $jobs;

    private RiderDispatchService $dispatch;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('rider.handover_enabled', '0', 'boolean', 'rider');
        $this->withHeader('X-App-Build', (string) config('rider.min_app_build'));

        Http::fake();
        Storage::fake('public');
        Cache::flush();
        FakeDeliverableSource::reset();

        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');

        $this->jobs = app(RiderJobService::class);
        $this->dispatch = app(RiderDispatchService::class);
    }

    // =====================================================
    // B8 ออเดอร์ปิดแล้ว
    // =====================================================

    public function test_accept_is_refused_when_source_order_is_cancelled_or_refunded(): void
    {
        $rider = $this->makeRider();
        $source = $this->makeSource();
        $job = $this->dispatch->createJobForSource($source, 'fresh_market');

        FakeDeliverableSource::$config[(int) $source->getKey()]['closed'] = true;

        $this->assertRiderJobError(RiderJobException::SOURCE_NOT_DISPATCHABLE, fn () => $this->jobs->accept($job->fresh(), $rider));

        $fresh = $job->fresh();
        $this->assertTrue($fresh->isOpen(), 'งานต้องไม่ถูกรับ');
        $this->assertSame('online', $rider->fresh()->availability, 'ไรเดอร์ต้องไม่ถูกตั้งเป็น busy');
    }

    // =====================================================
    // B1 วงเงิน COD ชุดเดียว
    // =====================================================

    public function test_cod_credit_counts_shop_bonus_the_same_way_everywhere(): void
    {
        $enough = $this->makeRider([], 55);
        $short = $this->makeRider([], 45);
        $job = $this->dispatch->createJobForSource($this->makeSource(['cod' => 100]), 'fresh_market');

        // ต้องนำส่งคืนระบบ = 100 − 30 − โบนัสร้าน 20 = 50
        $job->forceFill(['rider_earnings' => 30, 'shop_bonus' => 20])->save();
        $job = $job->fresh();
        $this->assertEqualsWithDelta(50.0, $job->codCreditRequired(), 0.001);

        $eligible = $this->dispatch->findEligibleRiders($job, 5)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $enough->id, $eligible, 'ยอด 55 ≥ 50 ต้องได้รับข้อเสนอ (เดิมไม่นับโบนัส = ต้องมี 70)');
        $this->assertNotContains((int) $short->id, $eligible);

        $this->assertTrue($this->dispatch->availableJobsFor($enough->fresh())->contains('id', $job->id));
        $this->assertFalse($this->dispatch->availableJobsFor($short->fresh())->contains('id', $job->id));

        $this->assertRiderJobError(RiderJobException::INSUFFICIENT_COD_CREDIT, fn () => $this->jobs->accept($job->fresh(), $short));

        $accepted = $this->jobs->accept($job->fresh(), $enough);
        $this->assertSame((int) $enough->id, (int) $accepted->rider_id);

        // ภาระกันถอนใช้สูตรเดียวกัน
        $this->assertEqualsWithDelta(50.0, RiderJob::codReserveForUser((int) $enough->user_id), 0.001);
    }

    public function test_rider_with_unsettled_cod_is_not_offered_cod_jobs_but_still_sees_prepaid_jobs(): void
    {
        $rider = $this->makeRider([], 1000);

        // งาน COD เก่าที่ส่งเสร็จแล้วแต่ยังหักเงินนำส่งไม่ได้
        $old = $this->dispatch->createJobForSource($this->makeSource(['cod' => 200]), 'fresh_market');
        $old->forceFill(['rider_id' => $rider->id, 'status' => 'completed', 'completed_at' => now(), 'cod_settled_at' => null])->save();
        $this->assertTrue(RiderJob::riderHasUnsettledCod((int) $rider->id));

        $cod = $this->dispatch->createJobForSource($this->makeSource(['cod' => 100]), 'fresh_market')->fresh();
        $prepaid = $this->dispatch->createJobForSource($this->makeSource(), 'fresh_market')->fresh();

        $this->assertNotContains((int) $rider->id, $this->dispatch->findEligibleRiders($cod, 5)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertContains((int) $rider->id, $this->dispatch->findEligibleRiders($prepaid, 5)->pluck('id')->map(fn ($id) => (int) $id)->all());

        $listed = $this->dispatch->availableJobsFor($rider->fresh());
        $this->assertFalse($listed->contains('id', $cod->id), 'รายการงานต้องไม่แสดงงาน COD ที่กดรับไม่ได้');
        $this->assertTrue($listed->contains('id', $prepaid->id));

        $this->assertRiderJobError(RiderJobException::INSUFFICIENT_COD_CREDIT, fn () => $this->jobs->accept($cod, $rider));
    }

    // =====================================================
    // B3 รายการงาน + ลำดับระยะ
    // =====================================================

    public function test_rejected_job_is_hidden_from_that_riders_list_only(): void
    {
        $rejecter = $this->makeRider();
        $other = $this->makeRider();
        $job = $this->dispatch->createJobForSource($this->makeSource(), 'fresh_market');

        $this->dispatch->handleRiderReject($job->fresh(), $rejecter);
        $this->dispatch->handleRiderReject($job->fresh(), $rejecter); // กดซ้ำ = ไม่จดซ้ำ

        $rejections = collect($job->fresh()->dispatch_attempts)->where('rider_id', (int) $rejecter->id)->where('status', 'rejected');
        $this->assertCount(1, $rejections);

        $this->assertFalse($this->dispatch->availableJobsFor($rejecter->fresh())->contains('id', $job->id));
        $this->assertTrue($this->dispatch->availableJobsFor($other->fresh())->contains('id', $job->id));
    }

    public function test_eligible_riders_are_ordered_by_distance(): void
    {
        $far = $this->makeRider(['last_latitude' => self::PICKUP_LAT + 0.02, 'last_longitude' => self::PICKUP_LNG]);
        $near = $this->makeRider(['last_latitude' => self::PICKUP_LAT + 0.001, 'last_longitude' => self::PICKUP_LNG]);
        $mid = $this->makeRider(['last_latitude' => self::PICKUP_LAT, 'last_longitude' => self::PICKUP_LNG + 0.01]);

        $job = $this->dispatch->createJobForSource($this->makeSource(), 'fresh_market')->fresh();

        $ids = $this->dispatch->findEligibleRiders($job, 5)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([(int) $near->id, (int) $mid->id, (int) $far->id], $ids);
    }

    // =====================================================
    // B2 cascade
    // =====================================================

    public function test_cascade_reject_moves_to_next_rider_and_never_reoffers(): void
    {
        Setting::set('rider.dispatch_mode', 'cascade', 'string', 'rider');

        $near = $this->makeRider(['last_latitude' => self::PICKUP_LAT + 0.001, 'last_longitude' => self::PICKUP_LNG]);
        $far = $this->makeRider(['last_latitude' => self::PICKUP_LAT + 0.01, 'last_longitude' => self::PICKUP_LNG]);

        $job = $this->dispatch->createJobForSource($this->makeSource(), 'fresh_market')->fresh();
        $this->assertSame((int) $near->id, (int) $job->current_offer_rider_id, 'เสนอคนที่ใกล้ที่สุดก่อน');

        // มีข้อเสนอที่ยังไม่หมดเวลา → เรียกเสนอซ้ำต้องไม่ทับ
        $this->assertFalse($this->dispatch->cascadeOffer($job->fresh()));
        $this->assertSame((int) $near->id, (int) $job->fresh()->current_offer_rider_id);

        $this->dispatch->handleRiderReject($job->fresh(), $near);
        $job = $job->fresh();
        $this->assertSame((int) $far->id, (int) $job->current_offer_rider_id);
        $this->assertSame('rejected', collect($job->dispatch_attempts)->firstWhere('rider_id', (int) $near->id)['status'] ?? null);

        // คนที่สองปฏิเสธ → ไม่มีใครเหลือ (ไม่วนกลับไปเสนอคนแรก)
        $this->dispatch->handleRiderReject($job->fresh(), $far);
        $this->assertNull($job->fresh()->current_offer_rider_id);
        $this->assertFalse($this->dispatch->cascadeOffer($job->fresh()), 'ไม่เสนอไรเดอร์ที่ปฏิเสธไปแล้วซ้ำ');
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * @param  array<string, mixed>  $config
     */
    private function makeSource(array $config = []): FakeDeliverableSource
    {
        $holder = User::factory()->create();
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        FakeDeliverableSource::configure((int) $holder->id, array_merge([
            'pickup' => [
                'name' => 'ร้านป้าแดง',
                'address' => 'ตลาดบางรัก เขตบางรัก กรุงเทพมหานคร',
                'latitude' => self::PICKUP_LAT,
                'longitude' => self::PICKUP_LNG,
                'phone' => '0811111111',
                'notes' => null,
            ],
            'dropoff' => [
                'name' => 'คุณลูกค้า',
                'address' => '88/8 ซ.เจริญกรุง 30 แขวงบางรัก เขตบางรัก กรุงเทพมหานคร 10500',
                'latitude' => 13.7400,
                'longitude' => 100.5300,
                'phone' => '0822222222',
                'notes' => null,
            ],
            'cod' => 0,
            'party' => [(int) $buyer->id, (int) $seller->id],
            'customer_id' => (int) $buyer->id,
        ], $config));

        return FakeDeliverableSource::findOrFail($holder->id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeRider(array $overrides = [], float $walletBalance = 0): Rider
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        $rider = Rider::forceCreate(array_merge([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'online',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'last_latitude' => self::PICKUP_LAT + 0.001,
            'last_longitude' => self::PICKUP_LNG + 0.001,
            'last_location_update' => now(),
            'share_location_consent_at' => now(),
            'approved_at' => now(),
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ], $overrides));

        app(WalletService::class)->getOrCreateWallet($user);
        $wallet = app(WalletService::class)->getOrCreateRiderWallet($user);
        $wallet->forceFill(['balance' => $walletBalance])->save();

        return $rider->fresh();
    }

    private function assertRiderJobError(string $code, callable $callback): void
    {
        try {
            $callback();
            $this->fail("ต้องได้ RiderJobException {$code}");
        } catch (RiderJobException $e) {
            $this->assertSame($code, $e->errorCode, 'ได้รหัส '.$e->errorCode.': '.$e->getMessage());
        }
    }
}
