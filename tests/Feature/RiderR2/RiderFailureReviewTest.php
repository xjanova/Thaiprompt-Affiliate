<?php

namespace Tests\Feature\RiderR2;

use App\Exceptions\RiderJobException;
use App\Exceptions\ShopException;
use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\PlatformWallet;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Rider\FailureReviewService;
use App\Services\Rider\RiderDeliveryStats;
use App\Services\RiderEarningService;
use Laravel\Sanctum\Sanctum;

/**
 * 🛡️ (เจ้าของตัดสิน 2026-12-27) ส่งไม่สำเร็จต้องมีหลักฐานชัด · ตัดสินไม่ได้ = รอแอดมิน · ระบบไม่จ่ายเงินแพลตฟอร์มเอง
 */
class RiderFailureReviewTest extends HandoverTestCase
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

    /** @return array{0: \App\Models\Order, 1: User, 2: User, 3: RiderJob} [ออเดอร์, ผู้ซื้อ, ผู้ขาย, งานที่ล้มแล้ว] */
    private function failWithEvidence(string $reason = 'customer_unreachable', ?string $skip = null, array $jobOverrides = [], string $callStatus = OrderCall::STATUS_MISSED): array
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        $this->buyerGet($buyer, $order)->assertOk();

        if ($skip !== 'gps') {
            RiderLocation::create(['rider_id' => $rider->id, 'job_id' => $job->id, 'recorded_at' => now()] + self::NEAR);
        }
        if ($skip !== 'photo') {
            $this->riderPhoto($rider, $job, 'arrival-photo')->assertOk();
        }
        if ($skip !== 'wait') {
            $this->travel(4)->minutes();
        }
        if ($skip !== 'call') {
            $room = OrderConversation::create(['order_type' => 'shop', 'order_id' => $order->id]);
            OrderCall::create([
                'conversation_id' => $room->id, 'status' => $callStatus,
                'caller_user_id' => $rider->user_id, 'caller_role' => 'rider', 'callee_user_id' => $buyer->id, 'callee_role' => 'buyer',
                'accepted_at' => $callStatus === OrderCall::STATUS_ENDED ? now() : null,
            ]);
        }

        if ($jobOverrides !== []) {
            RiderJob::whereKey($job->id)->update($jobOverrides);
        }

        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/jobs/'.$job->id.'/fail', ['reason_code' => $reason])->assertOk();

        return [$order, $buyer, $seller, $job->fresh()];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function reviews(): FailureReviewService
    {
        return app(FailureReviewService::class);
    }

    public function test_full_evidence_pays_only_after_return_and_customer_refund(): void
    {
        [$order, $buyer, $seller, $job] = $this->failWithEvidence();
        $this->assertSame(FailureReviewService::EVIDENCE_OK, $job->failure_review_status, json_encode($job->failure_evidence, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0.0, $this->halfFeeOf($job));

        // ร้านยืนยันของคืน แต่ยังไม่ได้หักจากลูกค้า → ยังไม่จ่าย
        $this->reviews()->confirmReturn($job, $seller, 'received');
        $this->assertSame(0.0, $this->halfFeeOf($job));

        $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) $this->admin()->id, 'admin');
        $this->assertEqualsWithDelta(124.0, $this->walletOf($buyer), 0.001);

        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->assertSame(16.0, $this->halfFeeOf($job), 'จ่ายครั้งเดียว');
        $this->assertSame(FailureReviewService::APPROVED, $job->fresh()->failure_review_status);
    }

    public function test_any_missing_or_contradicting_evidence_waits_for_admin(): void
    {
        foreach (['gps', 'photo', 'wait', 'call'] as $skip) {
            [, , , $job] = $this->failWithEvidence('customer_unreachable', $skip);
            $this->assertSame(FailureReviewService::PENDING, $job->failure_review_status, 'ขาด '.$skip);
        }

        [, , , $answered] = $this->failWithEvidence(callStatus: OrderCall::STATUS_ENDED);
        $this->assertSame(FailureReviewService::PENDING, $answered->failure_review_status, 'ลูกค้ารับสาย');

        foreach (['customer_refused', 'wrong_address', 'item_damaged'] as $reason) {
            [, , , $job] = $this->failWithEvidence($reason);
            $this->assertSame(FailureReviewService::PENDING, $job->failure_review_status, $reason);
        }

        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->assertSame(0, WalletTransaction::where('reference_type', RiderEarningService::REF_FAILED_HALF)->count());
    }

    public function test_cod_never_pays_without_an_admin(): void
    {
        [, , , $job] = $this->failWithEvidence(jobOverrides: ['cod_amount' => 140]);

        $this->assertSame(FailureReviewService::PENDING, $job->failure_review_status);
        $this->expectException(RiderJobException::class);
        $this->reviews()->decide($job, $this->admin(), true, 'ตรวจแล้ว', true);
    }

    public function test_refund_waits_until_admin_decides_then_rejection_gives_full_refund(): void
    {
        [$order, $buyer, , $job] = $this->failWithEvidence('customer_refused');

        try {
            $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) $this->admin()->id, 'admin');
            $this->fail('ต้องพักการคืนเงินไว้ก่อน');
        } catch (ShopException $e) {
            $this->assertStringContainsString($job->job_number, $e->getMessage());
        }
        $this->assertFalse($order->fresh()->canBeCancelled());

        $this->reviews()->decide($job, $this->admin(), false, 'ลูกค้ายืนยันว่าไม่มีใครมาส่ง');
        $order->fresh()->cancel('ลูกค้าขอยกเลิก', (int) $this->admin()->id, 'admin');

        $this->assertEqualsWithDelta(140.0, $this->walletOf($buyer), 0.001);
        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->assertSame(0.0, $this->halfFeeOf($job));

        $this->expectException(RiderJobException::class);
        $this->reviews()->decide($job, $this->admin(), true, 'กดซ้ำ');
    }

    public function test_silent_shop_or_lost_goods_sends_the_job_to_admin(): void
    {
        [, , $seller, $lost] = $this->failWithEvidence();
        $this->reviews()->confirmReturn($lost, $seller, 'problem', 'ไม่เห็นของ');
        $this->assertSame(FailureReviewService::PENDING, $lost->fresh()->failure_review_status);

        [, , , $silent] = $this->failWithEvidence();
        $this->travel(FailureReviewService::RETURN_WAIT_HOURS + 1)->hours();
        $this->artisan('rider:sweep-pending')->assertSuccessful();
        $this->assertSame(FailureReviewService::PENDING, $silent->fresh()->failure_review_status);
    }

    public function test_admin_page_and_shop_page_work_and_other_shops_are_refused(): void
    {
        [$order, , $seller, $job] = $this->failWithEvidence('item_damaged');
        $this->app['auth']->forgetGuards();
        $admin = $this->admin();

        $this->actingAs($admin, 'web')->get(route('admin.rider-jobs.index', ['failure_review' => 1]))->assertOk()->assertSee($job->job_number);
        $this->get(route('admin.rider-jobs.show', $job))->assertOk()->assertSee('data-failure-review', false)->assertDontSee('อนุมัติ · หักจากลูกค้า');

        $stranger = $this->makeSeller(10.0);
        foreach ([$seller, $stranger] as $user) {
            $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
            // ร้านต้องมีแพ็กเกจใช้งานก่อน ไม่งั้นโดนพาไปหน้าเลือกแพ็กเกจก่อนถึงด่านเจ้าของออเดอร์
            \App\Models\VendorStore::where('user_id', $user->id)->update(['subscription_status' => 'active']);
        }
        $url = route('seller.orders.rider-return', $order->id);
        $this->actingAs($stranger, 'web')->post($url, ['job_id' => $job->id, 'return_status' => 'received'])->assertNotFound();

        $this->actingAs($seller, 'web')->get(route('seller.orders.show', $order->id))->assertOk()->assertSee('ได้ของคืนแล้วหรือยัง');
        $this->post($url, ['job_id' => $job->id, 'return_status' => 'received'])->assertRedirect();
        $this->assertSame('received', $job->fresh()->failure_return_status);

        $this->actingAs($admin, 'web')->postJson(route('admin.rider-jobs.failure-decision', [$job, 'platform']), ['reason' => 'ร้านแพ็กไม่ดี'])->assertOk();
        $this->assertSame(16.0, $this->halfFeeOf($job));
    }

    public function test_delivery_stats_count_only_failures_the_admin_rejected(): void
    {
        [, , , $job] = $this->failWithEvidence('item_damaged');
        $riderId = (int) $job->rider_id;
        for ($i = 0; $i < 5; $i++) {
            $copy = $job->replicate(['job_number', 'tracking_token', 'failure_review_status', 'failed_at']);
            $copy->forceFill(['status' => 'completed', 'completed_at' => now(), 'tracking_token' => \Illuminate\Support\Str::random(48)])->save();
        }

        RiderDeliveryStats::forget($riderId); // การ์ดไรเดอร์ตอนส่งของแคชไว้แล้ว
        $stats = app(RiderDeliveryStats::class)->for($riderId);
        $this->assertSame([100, 5, 0, 1], [$stats['rate'], $stats['success'], $stats['failed'], $stats['pending']]);

        $this->reviews()->decide($job, $this->admin(), false, 'ไรเดอร์ทำของหล่น');
        $stats = app(RiderDeliveryStats::class)->for($riderId);
        $this->assertSame([83, 5, 1, 0], [$stats['rate'], $stats['success'], $stats['failed'], $stats['pending']]);
        $this->assertCount(RiderDeliveryStats::MONTHS, $stats['months']);
    }
}
