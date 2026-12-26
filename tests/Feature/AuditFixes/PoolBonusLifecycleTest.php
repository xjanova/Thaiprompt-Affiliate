<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Services\MlmPoolBonusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: วงจรสถานะ Pool Bonus — คำนวณเสร็จต้องกลับเป็น pending ให้ approveAndPay จ่ายได้
 * (เดิมค้าง 'calculating' → จ่ายไม่ได้ทุกรอบ) · คำนวณล้มต้องไม่ค้าง · คำนวณซ้ำต้องไม่สร้าง shares ซ้ำ
 */
class PoolBonusLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        MlmGlobalSetting::set('pool_bonus_enabled', true);
        MlmGlobalSetting::set('pool_bonus_share_mode', 'equal');
        MlmGlobalSetting::set('pool_bonus_base_shares', 1);
        MlmGlobalSetting::set('volume_retention_enabled', false);

        $this->plan = MlmPlan::create([
            'name' => 'P', 'name_th' => 'แผน', 'slug' => 'p-'.uniqid(), 'type' => 'unilevel',
            'is_active' => true, 'is_default' => true,
        ]);

        foreach ([1, 2] as $i) {
            MlmMember::create([
                'user_id' => User::factory()->create()->id, 'mlm_plan_id' => $this->plan->id,
                'member_code' => 'PL'.Str::random(6), 'unilevel_level' => 0, 'unilevel_path' => '',
                'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
            ]);
        }

        Order::create([
            'user_id' => User::factory()->create()->id,
            'status' => 'paid', 'payment_method' => 'promptpay', 'payment_status' => 'paid',
            'paid_at' => now()->startOfWeek()->addHours(12),
            'subtotal' => 10000, 'shipping_fee' => 0, 'total_amount' => 10000,
        ]);
    }

    private function period(): MlmPoolBonusPeriod
    {
        return MlmPoolBonusPeriod::create([
            'period_type' => 'weekly',
            'period_start' => now()->startOfWeek(),
            'period_end' => now()->endOfWeek(),
            'pool_percentage' => 5,
            'status' => 'pending',
        ]);
    }

    public function test_calculated_period_is_pending_and_approve_and_pay_pays_once(): void
    {
        $period = $this->period();
        $service = new MlmPoolBonusService;

        $calc = $service->calculateAndDistribute($period);
        $this->assertTrue($calc['success'], $calc['message']);

        $fresh = $period->fresh();
        $this->assertSame('pending', $fresh->status, 'คำนวณเสร็จต้องกลับเป็น pending ไม่ค้าง calculating');
        $this->assertNotNull($fresh->calculated_at);
        $this->assertSame('pending', $period->status, 'instance ที่ส่งเข้าไปต้องเห็นสถานะเดียวกับ DB');
        $this->assertSame(2, MlmPoolBonusShare::where('pool_period_id', $period->id)->count());
        $this->assertEquals(500.0, (float) MlmPoolBonusShare::where('pool_period_id', $period->id)->sum('total_amount'));

        // approveAndPay จ่ายเข้ากระเป๋าจริงผ่าน payApprovedCommissions (หักกองทุน MLM) → เติมกองทุนให้พอ
        PlatformWallet::getMlmPoolWallet()->addFunds(500, 'test_funding');

        $first = $service->approveAndPay($period);
        $second = $service->approveAndPay($period->fresh());

        $this->assertTrue($first['success'], $first['message']);
        $this->assertSame(2, $first['paid_count']);
        $this->assertFalse($second['success'], 'รอบที่จ่ายแล้วต้องจ่ายซ้ำไม่ได้');
        $this->assertSame(2, MlmCommission::where('type', 'pool_bonus')->count());
        $this->assertSame('distributed', $period->fresh()->status);

        // จ่ายแล้วคำนวณทับไม่ได้ — ไม่สร้าง shares ใหม่
        $recalc = $service->calculateAndDistribute($period->fresh());
        $this->assertFalse($recalc['success']);
        $this->assertSame(2, MlmPoolBonusShare::where('pool_period_id', $period->id)->count());
    }

    public function test_uncalculated_period_cannot_be_paid(): void
    {
        $period = $this->period();

        $result = (new MlmPoolBonusService)->approveAndPay($period);

        $this->assertFalse($result['success']);
        $this->assertSame('pending', $period->fresh()->status, 'รอบที่ยังไม่คำนวณต้องไม่ถูกปิดเป็น distributed');
    }

    public function test_failed_calculation_does_not_leave_the_period_stuck(): void
    {
        $period = $this->period();
        $failing = new class extends MlmPoolBonusService
        {
            public function calculateMemberShares(MlmMember $member): int
            {
                throw new \RuntimeException('boom');
            }
        };

        $result = $failing->calculateAndDistribute($period);

        $this->assertFalse($result['success']);
        $this->assertSame('pending', $period->fresh()->status);
        $this->assertNull($period->fresh()->calculated_at);
        $this->assertSame('pending', $period->status, 'instance ต้องไม่ค้าง calculating');
        $this->assertSame(0, MlmPoolBonusShare::where('pool_period_id', $period->id)->count());

        // คำนวณใหม่ได้ตามปกติหลังล้ม
        $ok = (new MlmPoolBonusService)->calculateAndDistribute($period);
        $this->assertTrue($ok['success'], $ok['message']);
        $this->assertSame(2, MlmPoolBonusShare::where('pool_period_id', $period->id)->count());
    }

    public function test_failed_recalculation_keeps_the_previous_shares(): void
    {
        $period = $this->period();
        (new MlmPoolBonusService)->calculateAndDistribute($period);
        $before = MlmPoolBonusShare::where('pool_period_id', $period->id)->pluck('id')->sort()->values()->all();

        $failing = new class extends MlmPoolBonusService
        {
            public function calculateMemberShares(MlmMember $member): int
            {
                throw new \RuntimeException('boom');
            }
        };
        $this->assertFalse($failing->calculateAndDistribute($period)['success']);

        $this->assertSame($before, MlmPoolBonusShare::where('pool_period_id', $period->id)->pluck('id')->sort()->values()->all());
        $this->assertSame('pending', $period->fresh()->status);
        $this->assertNotNull($period->fresh()->calculated_at);
    }

    public function test_calculating_twice_does_not_duplicate_shares(): void
    {
        $period = $this->period();
        $service = new MlmPoolBonusService;

        $this->assertTrue($service->calculateAndDistribute($period)['success']);
        $this->assertTrue($service->calculateAndDistribute($period->fresh())['success']);

        $shares = MlmPoolBonusShare::withTrashed()->where('pool_period_id', $period->id)->get();
        $this->assertCount(2, $shares);
        $this->assertSame(2, $shares->pluck('mlm_member_id')->unique()->count());
        $this->assertEquals(500.0, (float) $shares->sum('total_amount'));
        $this->assertSame('pending', $period->fresh()->status);

        $paid = $service->approveAndPay($period->fresh());
        $this->assertTrue($paid['success'], $paid['message']);
        $this->assertSame(2, MlmCommission::where('type', 'pool_bonus')->count());
        $this->assertEquals(500.0, (float) MlmCommission::where('type', 'pool_bonus')->sum('commission_amount'));
    }
}
