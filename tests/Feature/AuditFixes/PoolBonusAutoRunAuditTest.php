<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\Order;
use App\Models\User;
use App\Services\MlmPoolBonusService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: Pool Bonus อัตโนมัติทำเฉพาะรอบที่จบแล้ว จ่ายครั้งเดียว · งานตั้งเวลา mlm:* รันเฉพาะเมื่อเปิดค่าตั้ง
 */
class PoolBonusAutoRunAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        MlmGlobalSetting::set('pool_bonus_share_mode', 'equal');
        MlmGlobalSetting::set('pool_bonus_base_shares', 1);
        MlmGlobalSetting::set('pool_bonus_period_type', 'weekly');
        MlmGlobalSetting::set('pool_bonus_percentage', 5);
        MlmGlobalSetting::set('volume_retention_enabled', false);

        $plan = MlmPlan::create([
            'name' => 'P', 'name_th' => 'แผน', 'slug' => 'p-'.uniqid(), 'type' => 'unilevel',
            'is_active' => true, 'is_default' => true,
        ]);
        foreach ([1, 2] as $i) {
            MlmMember::create([
                'user_id' => User::factory()->create()->id, 'mlm_plan_id' => $plan->id,
                'member_code' => 'PA'.Str::random(6), 'unilevel_level' => 0, 'unilevel_path' => '',
                'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
            ]);
        }
    }

    private function enableAuto(bool $pay = true): void
    {
        MlmGlobalSetting::set('pool_bonus_enabled', true);
        MlmGlobalSetting::set('pool_bonus_auto_distribute', true);
        MlmGlobalSetting::set('pool_bonus_auto_pay', $pay);
        Cache::flush();
    }

    private function paidOrder(\Carbon\Carbon $paidAt, float $total): void
    {
        Order::create([
            'user_id' => User::factory()->create()->id,
            'status' => 'paid', 'payment_method' => 'promptpay', 'payment_status' => 'paid',
            'paid_at' => $paidAt, 'subtotal' => $total, 'shipping_fee' => 0, 'total_amount' => $total,
        ]);
    }

    public function test_auto_run_pays_only_the_last_ended_period_and_only_once(): void
    {
        $this->enableAuto();
        $this->paidOrder(now()->startOfWeek()->subWeek()->addDay(), 10000); // รอบที่แล้ว
        $this->paidOrder(now()->startOfWeek()->addMinutes(5), 50000);       // รอบนี้ (ยังขายอยู่)

        $service = new MlmPoolBonusService;
        $result = $service->runAutoPoolBonus();
        $this->assertTrue($result['success'], $result['message'] ?? '');

        $period = MlmPoolBonusPeriod::sole();
        $this->assertTrue($period->period_end->lt(now()), 'ต้องเป็นรอบที่จบแล้ว ไม่ใช่รอบปัจจุบัน');
        $this->assertSame('distributed', $period->status);
        $this->assertEqualsWithDelta(10000.0, (float) $period->total_sales, 0.01, 'ยอดรอบนี้ต้องไม่ถูกนับ');
        $this->assertEqualsWithDelta(500.0, (float) MlmCommission::where('type', 'pool_bonus')->sum('commission_amount'), 0.01);

        // รันซ้ำ (เช่น ตั้งเวลารันทุกวัน) → ไม่จ่ายซ้ำ ไม่สร้างรอบปัจจุบัน
        $again = $service->runAutoPoolBonus();
        $this->assertTrue($again['skipped'] ?? false);
        $this->assertSame(1, MlmPoolBonusPeriod::count());
        $this->assertSame(2, MlmCommission::where('type', 'pool_bonus')->count());
    }

    public function test_without_auto_pay_the_ended_period_is_calculated_but_not_paid(): void
    {
        $this->enableAuto(false);
        $this->paidOrder(now()->startOfWeek()->subWeek()->addDay(), 10000);

        (new MlmPoolBonusService)->runAutoPoolBonus();
        (new MlmPoolBonusService)->runAutoPoolBonus();

        $period = MlmPoolBonusPeriod::sole();
        $this->assertSame('pending', $period->status);
        $this->assertNotNull($period->calculated_at);
        $this->assertSame(0, MlmCommission::count());
    }

    public function test_auto_run_does_nothing_while_the_settings_are_off(): void
    {
        $this->paidOrder(now()->startOfWeek()->subWeek()->addDay(), 10000);

        $result = (new MlmPoolBonusService)->runAutoPoolBonus();

        $this->assertFalse($result['success']);
        $this->assertSame(0, MlmPoolBonusPeriod::count());
    }

    public function test_scheduled_mlm_jobs_only_pass_their_filter_when_the_admin_setting_is_on(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => $e->description);

        $pool = $events->get('mlm-pool-bonus-auto');
        $flush = $events->get('mlm-binary-flush-inactive');
        $this->assertNotNull($pool, 'ต้องตั้งเวลา mlm:pool-bonus auto');
        $this->assertNotNull($flush, 'ต้องตั้งเวลา mlm:binary-flush-inactive');
        $this->assertStringContainsString('mlm:pool-bonus auto', $pool->command);
        $this->assertStringContainsString('--execute', $flush->command);
        $this->assertTrue($pool->withoutOverlapping && $pool->onOneServer && $pool->runInBackground);

        // ค่าเริ่มต้น = ปิด → ไม่รัน
        Cache::flush();
        $this->assertFalse($pool->filtersPass($this->app));
        $this->assertFalse($flush->filtersPass($this->app));

        // เปิดแค่ pool_bonus_enabled ยังไม่พอ
        MlmGlobalSetting::set('pool_bonus_enabled', true);
        Cache::flush();
        $this->assertFalse($pool->filtersPass($this->app));

        MlmGlobalSetting::set('pool_bonus_auto_distribute', true);
        MlmGlobalSetting::set('binary_flush_inactive_auto', true);
        Cache::flush();
        $this->assertTrue($pool->filtersPass($this->app));
        $this->assertTrue($flush->filtersPass($this->app));
    }
}
