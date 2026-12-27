<?php

namespace Tests\Feature\RiderR2;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Rider\FailureReviewService;
use App\Services\RiderEarningService;
use Laravel\Sanctum\Sanctum;

/**
 * 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) งานล้มหลังรับของ → ไรเดอร์ได้ค่าวิ่งครึ่งหนึ่ง
 *
 * - ล้มเพราะฝั่งลูกค้า (ติดต่อไม่ได้/ที่อยู่ผิด/ปฏิเสธรับ) → หักจากเงินคืนลูกค้า
 * - สาเหตุอื่น → แพลตฟอร์มจ่าย ลูกค้าได้คืนเต็ม
 * - ภายหลังแอดมินปล่อยเงินเป็นส่งสำเร็จ → จ่ายเพิ่มเฉพาะส่วนที่เหลือ (ไม่จ่ายซ้ำ)
 */
class RiderFailedHalfFeeTest extends HandoverTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // กระเป๋า fee มีเงินพอจ่ายค่าวิ่งครึ่งหนึ่งล่วงหน้า
        PlatformWallet::getFeeWallet()->addFunds(1000, 'test_seed');

        // วันเริ่มใช้กติกา (migration ตั้งให้ แต่เทสต์อื่นอาจล้างตาราง settings ไปแล้ว)
        Setting::set(RiderEarningService::SETTING_FAILED_HALF_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'rider');
    }

    private function halfFeeCredits(RiderJob $job): float
    {
        return round((float) WalletTransaction::where('reference_type', RiderEarningService::REF_FAILED_HALF)
            ->where('reference_id', $job->id)
            ->sum('amount'), 2);
    }

    private function failedJob(string $reason): array
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        $this->buyerGet($buyer, $order)->assertOk();

        Sanctum::actingAs($rider->user);
        $payload = ['reason_code' => $reason] + ($reason === 'other' ? ['note' => 'รถเสีย'] : []);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/fail', $payload)->assertOk();

        // 🛡️ (2026-12-27) ไม่มีหลักฐาน → ยังไม่จ่าย รอแอดมินอนุมัติ
        $job = $job->fresh();
        $this->assertSame(FailureReviewService::PENDING, $job->failure_review_status);
        $this->assertSame(0.0, $this->halfFeeCredits($job));
        $job = app(FailureReviewService::class)->decide($job, User::factory()->create(['role' => 'admin']), true, 'ตรวจแล้ว', $job->failedByCustomer());

        return [$order, $buyer, $rider, $job];
    }

    public function test_customer_fault_pays_rider_half_and_withholds_it_from_refund(): void
    {
        [$order, $buyer, , $job] = $this->failedJob('customer_unreachable');

        // ค่าวิ่ง 32 → อนุมัติแล้วไรเดอร์ได้ 16
        $this->assertSame(16.0, $this->halfFeeCredits($job));
        $admin = User::factory()->create(['role' => 'admin']);
        $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) $admin->id, 'admin');

        // ลูกค้าจ่าย 140 → ได้คืน 140 − 16 = 124
        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);

        // sweep ซ้ำไม่จ่ายซ้ำ
        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->assertSame(16.0, $this->halfFeeCredits($job));
        // ส่วนที่หักจากลูกค้ากลับเข้ากระเป๋า fee ครั้งเดียว
        $this->assertSame(1, PlatformTransaction::where('source_type', RiderEarningService::REF_EARNING)
            ->where('source_id', $job->id)
            ->where('sub_type', RiderEarningService::PLATFORM_FAILED_HALF_RECOVERED)
            ->count());
    }

    public function test_other_causes_are_paid_by_platform_and_customer_gets_full_refund(): void
    {
        [$order, $buyer, , $job] = $this->failedJob('item_damaged');

        $this->assertSame(16.0, $this->halfFeeCredits($job));

        $admin = User::factory()->create(['role' => 'admin']);
        $order->fresh()->cancel('สินค้าเสียหาย', (int) $admin->id, 'admin');

        $this->assertEqualsWithDelta(140.0, $this->walletOf($buyer), 0.001);
    }

    public function test_release_after_half_fee_pays_only_the_rest(): void
    {
        [, , , $job] = $this->failedJob('customer_refused');
        $this->assertSame(16.0, $this->halfFeeCredits($job));

        // แอดมินตรวจแล้วว่าส่งสำเร็จจริง → งานกลายเป็น completed แล้วเคลียร์เงิน
        RiderJob::whereKey($job->id)->update(['status' => 'completed', 'completed_at' => now()]);
        app(RiderEarningService::class)->settle($job->fresh(), false);

        // รวมแล้วได้ค่าวิ่งเต็ม 32 ไม่ใช่ 48
        $this->assertEqualsWithDelta(16.0, $this->riderEarningCredits($job), 0.001);
        $this->assertSame(32.0, round($this->halfFeeCredits($job) + $this->riderEarningCredits($job), 2));
    }

    public function test_failure_before_pickup_pays_nothing(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider, 'accepted', ['picked_up_at' => null]);
        RiderJob::whereKey($job->id)->update(['status' => 'failed', 'failed_at' => now(), 'failure_reason' => 'customer_unreachable']);

        $this->assertFalse(app(RiderEarningService::class)->settleFailed($job->fresh()));
        $this->assertSame(0.0, $this->halfFeeCredits($job));
    }

    public function test_order_cancelled_after_pickup_tells_rider_and_admins_half_fee_is_automatic(): void
    {
        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);

        $admin = User::factory()->create(['role' => 'admin']);
        $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) $admin->id, 'admin');

        $this->assertSame('failed', $job->fresh()->status);

        $riderMessages = \App\Models\Notification::where('user_id', $rider->user_id)->pluck('message')->implode("\n");
        $this->assertStringContainsString('ค่าวิ่งครึ่งหนึ่ง ฿16.00', $riderMessages, 'บอกไรเดอร์ว่าระบบโอนค่าวิ่งครึ่งหนึ่งให้เอง');
        $this->assertStringNotContainsString('ทีมงานจะติดต่อเรื่องค่าวิ่ง', $riderMessages);
        $this->assertStringNotContainsString('ไม่มีรายได้ค่าส่ง', $riderMessages);

        $adminMessages = \App\Models\Notification::where('user_id', $admin->id)->pluck('message')->implode("\n");
        $this->assertStringNotContainsString('กรุณาตรวจสอบค่าวิ่งให้ไรเดอร์', $adminMessages, 'ไม่ชวนแอดมินจ่ายซ้ำ');
    }
}
