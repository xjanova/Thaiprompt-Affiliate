<?php

namespace Tests\Feature\ShopApp;

use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Services\RiderEarningService;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 🛵 (2026-12-23) reports-3: ค่าวิ่งครึ่งหนึ่งของงานที่ส่งไม่สำเร็จต้องเห็นในรายได้ — ต้องใช้ MySQL
 *
 * - อ่านจากรายการกระเป๋าจริง แยกบรรทัด ไม่บวกในรายได้รวม
 * - งานที่ภายหลังปิดเป็นส่งสำเร็จ → หายจากบรรทัดนี้ (อยู่ในรายได้เต็มแล้ว) ห้ามนับซ้ำ
 */
class RiderHalfFeeReportTest extends HandoverTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PlatformWallet::getFeeWallet()->addFunds(1000, 'test_seed');
        Setting::set(RiderEarningService::SETTING_FAILED_HALF_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'rider');
    }

    public function test_half_fee_has_its_own_line_and_never_inflates_earnings(): void
    {
        [$rider, $job] = $this->failedJob();

        $data = $this->getJson('/api/v1/rider/earnings?period=today')->assertOk()->json('data');
        $summary = $data['summary'] ?? $data;
        $this->assertEquals(16.0, $summary['failed_half_total']);
        $this->assertSame(1, $summary['failed_half_jobs']);
        $this->assertEquals(0.0, $summary['gross_earnings'], 'ห้ามบวกรวมในรายได้');
        $this->assertEquals(0.0, $summary['total_earnings_all_time']);
        $this->assertEquals(16.0, $summary['wallet_balance'], 'ยอดกระเป๋าอธิบายได้ด้วยบรรทัดค่าวิ่งครึ่งหนึ่ง');

        $this->getJson('/api/v1/rider/jobs/'.$job->id)->assertOk()->assertJsonPath('data.job.failed_half_fee', 16);

        // นอกช่วงเวลา = ไม่นับ
        $this->travel(40)->days();
        $service = app(RiderEarningService::class);
        $this->assertSame(0.0, $service->summary($rider->fresh(), 'today')['failed_half_total']);
        $this->assertSame(16.0, $service->summary($rider->fresh(), 'all')['failed_half_total']);
    }

    public function test_job_completed_later_moves_from_half_line_to_full_earnings(): void
    {
        [$rider, $job] = $this->failedJob();

        RiderJob::whereKey($job->id)->update(['status' => 'completed', 'completed_at' => now()]);
        app(RiderEarningService::class)->settle($job->fresh(), false);

        $summary = app(RiderEarningService::class)->summary($rider->fresh(), 'all');
        $this->assertSame(0.0, $summary['failed_half_total']);
        $this->assertSame(0, $summary['failed_half_jobs']);
        $this->assertSame(32.0, $summary['gross_earnings']);
        $this->assertSame(32.0, (float) $summary['wallet_balance'], 'เงินเข้ากระเป๋า = รายได้ที่แสดง');
        $this->assertSame(0.0, $job->fresh()->toApiSummary($rider->fresh())['failed_half_fee']);
    }

    public function test_rider_without_half_fee_gets_zero_and_others_never_see_it(): void
    {
        [, $job] = $this->failedJob();
        $other = $this->makeRider();

        $summary = app(RiderEarningService::class)->summary($other, 'all');
        $this->assertSame(0.0, $summary['failed_half_total']);
        $this->assertSame(0.0, $job->fresh()->toApiSummary($other)['failed_half_fee']);

        // ล้มก่อนรับของ = ไม่ได้ค่าวิ่ง
        [$order] = $this->makeDeferredShopOrder();
        $early = $this->makeHandoverJob($order, $other, 'accepted', ['picked_up_at' => null]);
        RiderJob::whereKey($early->id)->update(['status' => 'failed', 'failed_at' => now()]);
        $this->assertSame(0.0, $early->fresh()->toApiSummary($other)['failed_half_fee']);
    }

    public function test_web_pages_show_the_half_fee(): void
    {
        [$rider, $job] = $this->failedJob();
        $this->actingAs($rider->user);

        $this->get(route('user.rider.earnings', ['period' => 'today']))->assertOk()
            ->assertSee('ค่าวิ่งงานที่ส่งไม่สำเร็จ')->assertSee('฿16');
        $this->get(route('user.rider.jobs.show', $job))->assertOk()
            ->assertSee('ได้ค่าวิ่งครึ่งหนึ่ง (ส่งไม่สำเร็จ)')->assertSee('฿16');
        $this->get(route('user.rider.jobs', ['tab' => 'history']))->assertOk()
            ->assertSee('ได้ค่าวิ่งครึ่งหนึ่ง')->assertSee('+฿16', false);
    }

    public function test_earnings_page_hides_the_line_when_there_is_nothing(): void
    {
        $rider = $this->makeRider();
        $this->actingAs($rider->user)->get(route('user.rider.earnings'))->assertOk()->assertDontSee('ค่าวิ่งงานที่ส่งไม่สำเร็จ');
    }

    /**
     * งานที่ส่งไม่สำเร็จหลังรับของ (ลูกค้าติดต่อไม่ได้) — ไรเดอร์ได้ 16 จากค่าวิ่ง 32
     *
     * @return array{0: Rider, 1: RiderJob}
     */
    private function failedJob(): array
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        $this->buyerGet($buyer, $order)->assertOk();

        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/fail', ['reason_code' => 'customer_unreachable'])->assertOk();

        // กติกา 2026-12-27: จ่ายครึ่งหนึ่งหลังแอดมินอนุมัติเท่านั้น
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        app(\App\Services\Rider\FailureReviewService::class)->decide($job->fresh(), $admin, true, 'หลักฐานชัดเจน');

        return [$rider, $job->fresh()];
    }
}
