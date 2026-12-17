<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Notification;
use App\Models\Wallet;
use App\Services\MlmCommissionClawbackService;
use App\Services\NotificationService;
use App\Services\OrderDistributionService;
use App\Services\RefundService;
use App\Services\SellerPayoutService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Money\MoneyTestCase;

/**
 * audit: คืนเงินออเดอร์แล้วรายได้ผู้ขาย/คอมผู้แนะนำถูกยกเลิกเงียบๆ → ต้องแจ้งเจ้าของเงิน (หลัง commit, ล้มไม่กระทบการคืนเงิน)
 */
class EarningsReversalNotificationAuditTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_seller_is_notified_once_when_unpaid_earning_is_cancelled_by_refund(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 400), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $service = app(RefundService::class);
        $service->processFullRefund($order->fresh(), null, 'สินค้าหมด');
        $service->processFullRefund($order->fresh(), null, 'กดซ้ำ');

        $notes = Notification::where('user_id', $seller->id)->where('type', 'seller_earning_reversed')->get();
        $this->assertCount(1, $notes, 'แจ้งครั้งเดียว คืนซ้ำไม่แจ้งซ้ำ');
        $this->assertStringContainsString($order->order_number, $notes[0]->message);
        $this->assertStringContainsString('ยกเลิกรายได้ที่ยังไม่จ่าย 360.00 บาท', $notes[0]->message);
        $this->assertStringContainsString('สินค้าหมด', $notes[0]->message);
    }

    public function test_seller_is_notified_of_clawback_after_payout(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 1000), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(5)])->saveQuietly();
        app(SellerPayoutService::class)->releaseEligible();

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'ของเสีย');

        $note = Notification::where('user_id', $seller->id)->where('type', 'seller_earning_reversed')->sole();
        $this->assertStringContainsString('หักคืนรายได้ที่จ่ายไปแล้ว 900.00 บาท', $note->message);
    }

    public function test_affiliate_is_notified_when_commission_is_cancelled_by_refund(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 500), 1]]);

        $affiliate = $this->makeUser('ผู้แนะนำ');
        $plan = MlmPlan::create(['name' => 'U', 'name_th' => 'ยู', 'slug' => 'u-'.Str::random(5), 'type' => 'unilevel', 'is_active' => true, 'is_default' => true]);
        $member = MlmMember::create([
            'user_id' => $affiliate->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'AF'.Str::random(5),
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
        ]);
        MlmCommission::create([
            'mlm_member_id' => $member->id, 'mlm_plan_id' => $plan->id, 'user_id' => $affiliate->id,
            'source_type' => \App\Models\Order::class, 'source_id' => $order->id, 'type' => 'unilevel_direct', 'level' => 1,
            'pv_amount' => 0, 'sales_amount' => 500, 'commission_amount' => 25, 'percentage' => 5, 'status' => 'pending',
        ]);

        (new MlmCommissionClawbackService)->clawbackOrderCommissions($order);

        $note = Notification::where('user_id', $affiliate->id)->where('type', 'mlm_commission_reversed')->sole();
        $this->assertStringContainsString('25.00', $note->message);
        $this->assertStringContainsString($order->order_number, $note->title);
    }

    public function test_failing_notifications_do_not_break_the_refund(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 200), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $this->mock(NotificationService::class, function ($mock) {
            $mock->shouldReceive('create')->andThrow(new \RuntimeException('push down'));
            $mock->shouldIgnoreMissing();
        });

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'ทดสอบ');

        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertEqualsWithDelta(200.0, (float) Wallet::where('user_id', $buyer->id)->value('balance'), 0.001);
    }
}
