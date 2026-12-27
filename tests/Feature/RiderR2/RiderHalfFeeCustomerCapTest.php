<?php

namespace Tests\Feature\RiderR2;

use App\Models\DeliveryHandover;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Rider\FailureReviewService;
use App\Services\RiderEarningService;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

/**
 * 🛡️ (2026-12-22) ค่าวิ่งครึ่งหนึ่งที่หักจากลูกค้า: รวมกันไม่เกินค่าส่งหนึ่งเที่ยว และไม่หักเมื่อ GPS ขัดกับที่ไรเดอร์แจ้ง
 *
 * (2026-12-27) งานที่จ่ายไปก่อนมีการตรวจหลักฐาน = approved ที่ failure_customer_fault ยังว่าง → ใช้กติกาเดิมนี้ต่อ
 */
class RiderHalfFeeCustomerCapTest extends HandoverTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PlatformWallet::getFeeWallet()->addFunds(1000, 'test_seed');
        Setting::set(RiderEarningService::SETTING_FAILED_HALF_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'rider');
    }

    private function halfFeeOf(RiderJob $job): float
    {
        return round((float) WalletTransaction::where('reference_type', RiderEarningService::REF_FAILED_HALF)
            ->where('reference_id', $job->id)->sum('amount'), 2);
    }

    /** @param array{latitude: float, longitude: float}|null $gps พิกัดสดก่อนกดส่งไม่สำเร็จ */
    private function reportFailure(Rider $rider, RiderJob $job, ?array $gps = null, string $reason = 'customer_unreachable', array $extra = []): RiderJob
    {
        if ($gps) {
            RiderLocation::create(['rider_id' => $rider->id, 'job_id' => $job->id, 'recorded_at' => now()->subMinute()] + $gps);
        }
        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/fail', ['reason_code' => $reason] + $extra)->assertOk();

        // จำลองงานยุคก่อนตรวจหลักฐาน (migration ตั้ง approved ให้)
        RiderJob::whereKey($job->id)->update(['failure_review_status' => FailureReviewService::APPROVED]);
        app(RiderEarningService::class)->settleFailed($job->fresh());

        return $job->fresh();
    }

    private function cancelAsAdmin($order): void
    {
        $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) User::factory()->create(['role' => 'admin'])->id, 'admin');
    }

    public function test_repeated_failures_never_take_more_than_one_delivery_fee_from_the_customer(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $jobs = [];
        for ($i = 0; $i < 4; $i++) {
            $rider = $this->makeRider();
            $jobs[] = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider));
        }
        foreach ($jobs as $job) {
            $this->assertSame(16.0, $this->halfFeeOf($job), 'ไรเดอร์ทุกคนได้ครึ่งหนึ่งครบ');
        }

        $this->cancelAsAdmin($order);

        // 4 รอบ × 16 = 64 แต่ค่าส่งหนึ่งเที่ยว 40 → จ่าย 140 ได้คืนอย่างน้อย 100
        $this->assertEqualsWithDelta(100.0, $this->walletOf($buyer), 0.001);
    }

    public function test_gps_far_from_the_customer_means_the_customer_is_not_charged(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), self::FAR);
        $this->assertTrue($job->failure_gps_far);

        $this->assertSame(16.0, $this->halfFeeOf($job), 'ไรเดอร์ยังได้ตามกติกาเดิม');
        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(140.0, $this->walletOf($buyer), 0.001, 'ลูกค้าได้คืนเต็ม');
    }

    public function test_gps_near_the_customer_still_charges_half(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), self::NEAR);

        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);
    }

    public function test_far_gps_with_a_proof_photo_still_charges_half(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), self::FAR, 'customer_unreachable', ['photo' => UploadedFile::fake()->image('door.jpg', 640, 480)]);
        $this->assertNotNull($job->failure_proof_image);

        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);
    }

    public function test_old_gps_is_not_used_as_evidence(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        RiderLocation::create(['rider_id' => $rider->id, 'job_id' => $job->id, 'latitude' => 13.7600, 'longitude' => self::DROP_LNG, 'recorded_at' => now()->subMinutes(15)]);
        $this->reportFailure($rider, $job);

        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);
    }

    public function test_rider_who_reached_the_door_and_rode_back_still_charges_half(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        // ไปถึงหน้าบ้านเมื่อ 15 นาทีก่อน แล้วขี่กลับร้านค่อยกดส่งไม่สำเร็จ
        RiderLocation::create(['rider_id' => $rider->id, 'job_id' => $job->id, 'recorded_at' => now()->subMinutes(15), 'latitude' => self::DROP_LAT, 'longitude' => self::DROP_LNG]);
        $job = $this->reportFailure($rider, $job, self::FAR);

        $this->assertFalse($job->failure_gps_far);
        $this->cancelAsAdmin($order);
        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);
    }

    public function test_an_arrival_photo_at_the_door_counts_as_proof(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        (new DeliveryHandover)->forceFill(['rider_job_id' => $job->id, 'buyer_user_id' => $buyer->id, 'secret' => 'x', 'arrival_photo_at' => now()->subMinutes(5)])->save();

        $this->assertFalse($this->reportFailure($rider, $job, self::FAR)->failure_gps_far);
        $this->cancelAsAdmin($order);
        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);
    }

    public function test_the_verdict_is_kept_after_the_gps_history_is_purged(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), self::FAR);

        RiderLocation::query()->delete(); // rider:purge-locations ลบพิกัดเมื่อครบ 30 วัน
        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(140.0, $this->walletOf($buyer), 0.001, 'คืนช้าหรือเร็วต้องได้เท่ากัน');
    }

    public function test_a_job_that_failed_before_the_verdict_was_stored_is_checked_at_refund(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), self::FAR);
        RiderJob::whereKey($job->id)->update(['failure_gps_far' => null]);

        $this->cancelAsAdmin($order);

        $this->assertEqualsWithDelta(140.0, $this->walletOf($buyer), 0.001);
    }
}
