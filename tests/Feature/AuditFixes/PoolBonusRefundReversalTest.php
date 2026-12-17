<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletDebt;
use App\Services\MlmCommissionClawbackService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: คืนเงินออเดอร์ที่ถูกนับเข้า Pool Bonus → ย้อนส่วนแบ่งตามสัดส่วนยอดออเดอร์ / ยอดขายของรอบ
 */
class PoolBonusRefundReversalTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plan = MlmPlan::create([
            'name' => 'P', 'name_th' => 'แผน', 'slug' => 'p-'.uniqid(), 'type' => 'unilevel',
            'is_active' => true, 'is_default' => true,
        ]);
    }

    private function period(string $status = 'distributed'): MlmPoolBonusPeriod
    {
        return MlmPoolBonusPeriod::create([
            'period_type' => 'weekly',
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
            'total_sales' => 10000, 'pool_percentage' => 5, 'pool_amount' => 500,
            'qualified_members_count' => 2, 'total_shares' => 5, 'amount_per_share' => 100,
            'status' => $status, 'calculated_at' => now(),
        ]);
    }

    private function member(float $walletBalance): MlmMember
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $walletBalance])->save();

        return MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $this->plan->id, 'member_code' => 'PB'.Str::random(6),
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
    }

    private function poolCommission(MlmPoolBonusPeriod $period, MlmMember $member, float $amount, string $status = 'paid'): MlmCommission
    {
        return MlmCommission::create([
            'mlm_member_id' => $member->id, 'mlm_plan_id' => $this->plan->id, 'user_id' => $member->user_id,
            'source_type' => MlmPoolBonusPeriod::class, 'source_id' => $period->id, 'type' => 'pool_bonus',
            'pv_amount' => 0, 'sales_amount' => 0, 'commission_amount' => $amount, 'percentage' => 5,
            'status' => $status, 'approved_at' => now(), 'paid_at' => $status === 'paid' ? now() : null,
        ]);
    }

    private function order(float $total, $paidAt = null): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'status' => 'paid', 'payment_method' => 'promptpay', 'payment_status' => 'paid',
            'paid_at' => $paidAt ?? now()->startOfWeek()->addDay()->setTime(12, 0),
            'subtotal' => $total, 'shipping_fee' => 0, 'total_amount' => $total,
        ]);
    }

    private function balance(MlmMember $member): float
    {
        return round((float) User::find($member->user_id)->wallet()->first()->balance, 2);
    }

    public function test_paid_pool_bonus_is_clawed_back_in_proportion_and_only_once(): void
    {
        $period = $this->period();
        $rich = $this->member(1000);
        $broke = $this->member(0);
        $a = $this->poolCommission($period, $rich, 300);
        $b = $this->poolCommission($period, $broke, 200);
        $order = $this->order(1000); // 10% ของยอดขายรอบ

        $service = new MlmCommissionClawbackService;
        $result = $service->clawbackOrderCommissions($order);

        $this->assertSame(970.0, $this->balance($rich), 'หักกระเป๋า 10% ของ 300');
        $this->assertSame(0.0, $this->balance($broke));
        $debt = WalletDebt::where('user_id', $broke->user_id)->where('source_type', 'MlmClawback')->first();
        $this->assertNotNull($debt, 'เงินไม่พอ → เป็นหนี้');
        $this->assertEqualsWithDelta(20.0, (float) $debt->remaining_amount, 0.001);

        $this->assertSame('paid', $a->fresh()->status, 'ดึงคืนบางส่วน สถานะยังเป็น paid');
        $this->assertEqualsWithDelta(270.0, $a->fresh()->remainingClawableAmount(), 0.001);
        $this->assertEqualsWithDelta(180.0, $b->fresh()->remainingClawableAmount(), 0.001);
        $this->assertContains(['user_id' => $rich->user_id, 'amount' => 30.0], $result['deducted_from_wallets']);
        $this->assertEqualsWithDelta(50.0, (float) $result['total_clawback_amount'], 0.001);

        // เรียกซ้ำ → ไม่ดึงซ้ำ
        $again = $service->clawbackOrderCommissions($order->fresh());
        $this->assertSame(970.0, $this->balance($rich));
        $this->assertSame(1, WalletDebt::where('user_id', $broke->user_id)->count());
        $this->assertSame('already_reversed', $again['pool_bonus_reversal'][0]['status']);

        // ออเดอร์ที่สองในรอบเดียวกัน → ยังตัด 10% ของยอดตั้งต้น (ไม่ใช่ของยอดที่เหลือ)
        $service->clawbackOrderCommissions($this->order(1000));
        $this->assertEqualsWithDelta(240.0, $a->fresh()->remainingClawableAmount(), 0.001);
        $this->assertSame(940.0, $this->balance($rich));
    }

    public function test_undistributed_period_shares_are_reduced_instead_of_creating_debt(): void
    {
        $period = $this->period('pending');
        $member = $this->member(0);
        $share = MlmPoolBonusShare::create([
            'pool_period_id' => $period->id, 'mlm_member_id' => $member->id, 'user_id' => $member->user_id,
            'shares' => 1, 'share_amount' => 100, 'total_amount' => 100, 'personal_pv' => 0, 'team_pv' => 0, 'status' => 'pending',
        ]);

        (new MlmCommissionClawbackService)->clawbackOrderCommissions($this->order(2500)); // 25%

        $this->assertEqualsWithDelta(75.0, (float) $share->fresh()->total_amount, 0.001);
        $this->assertSame('pending', $share->fresh()->status);
        $this->assertSame(0, WalletDebt::count());
        $this->assertArrayHasKey('refunded_orders', $period->fresh()->calculation_details);
    }

    public function test_approved_unpaid_pool_commission_is_reduced(): void
    {
        $period = $this->period();
        $member = $this->member(0);
        $row = $this->poolCommission($period, $member, 100, 'approved');

        (new MlmCommissionClawbackService)->clawbackOrderCommissions($this->order(1000));

        $this->assertEqualsWithDelta(90.0, (float) $row->fresh()->commission_amount, 0.001);
        $this->assertSame('approved', $row->fresh()->status);
        $this->assertSame(0, WalletDebt::count());
    }

    public function test_order_paid_outside_the_period_does_not_touch_the_pool(): void
    {
        $period = $this->period();
        $member = $this->member(1000);
        $row = $this->poolCommission($period, $member, 300);

        (new MlmCommissionClawbackService)->clawbackOrderCommissions($this->order(1000, now()->startOfWeek()->subWeeks(2)));

        $this->assertSame(1000.0, $this->balance($member));
        $this->assertEqualsWithDelta(300.0, $row->fresh()->remainingClawableAmount(), 0.001);
    }
}
