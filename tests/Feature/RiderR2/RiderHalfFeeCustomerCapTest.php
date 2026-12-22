<?php

namespace Tests\Feature\RiderR2;

use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\RiderEarningService;
use Laravel\Sanctum\Sanctum;

/**
 * 🛡️ (2026-12-22) ค่าวิ่งครึ่งหนึ่งที่หักจากลูกค้า: รวมกันไม่เกินค่าส่งหนึ่งเที่ยว และไม่หักเมื่อ GPS ขัดกับที่ไรเดอร์แจ้ง
 *
 * ไรเดอร์ได้เงินเท่าเดิมทุกกรณี ส่วนที่ไม่หักจากลูกค้าแพลตฟอร์มออกเอง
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
    private function reportFailure(Rider $rider, RiderJob $job, ?array $gps = null, string $reason = 'customer_unreachable'): RiderJob
    {
        if ($gps) {
            RiderLocation::create(['rider_id' => $rider->id, 'job_id' => $job->id, 'recorded_at' => now()->subMinute()] + $gps);
        }
        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/fail', ['reason_code' => $reason])->assertOk();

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
        // ห่างจุดส่งราว 3.3 กม.
        $job = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), ['latitude' => 13.7600, 'longitude' => self::DROP_LNG]);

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
        $job = $this->reportFailure($rider, $this->makeHandoverJob($order, $rider), ['latitude' => 13.7600, 'longitude' => self::DROP_LNG]);
        RiderJob::whereKey($job->id)->update(['failure_proof_image' => 'rider/proof.jpg']);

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
}
