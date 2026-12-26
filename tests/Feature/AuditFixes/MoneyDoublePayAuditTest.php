<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MarketplaceCommission;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\TarotReading;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Marketplace\MarketplaceCommissionService;
use App\Services\MlmPoolBonusService;
use App\Services\TarotCommissionService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * audit: จ่ายซ้ำ — Pool Bonus / คอมมิชชั่น Marketplace / คอมมิชชั่นทาโรต์
 *
 * จำลองการเรียกซ้ำพร้อมกันด้วย instance เก่า (stale) ที่ยังเห็นสถานะเดิม
 */
class MoneyDoublePayAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_pool_bonus_approve_and_pay_pays_once_even_with_a_stale_period(): void
    {
        $plan = MlmPlan::create([
            'name' => 'P', 'name_th' => 'แผน', 'slug' => 'p-'.uniqid(), 'type' => 'unilevel',
            'is_active' => true, 'is_default' => true,
        ]);
        $user = User::factory()->create();
        $member = MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'M'.uniqid(),
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
        $period = MlmPoolBonusPeriod::create([
            'period_type' => 'weekly', 'period_start' => now()->startOfWeek(), 'period_end' => now()->endOfWeek(),
            'pool_percentage' => 5, 'status' => 'pending', 'calculated_at' => now(),
        ]);
        MlmPoolBonusShare::create([
            'pool_period_id' => $period->id, 'mlm_member_id' => $member->id, 'user_id' => $user->id,
            'shares' => 2, 'share_amount' => 50, 'total_amount' => 100, 'personal_pv' => 10, 'team_pv' => 0, 'status' => 'pending',
        ]);

        $stale = MlmPoolBonusPeriod::find($period->id); // ยังเห็น status=pending
        $service = new MlmPoolBonusService;

        $first = $service->approveAndPay($period);
        $second = $service->approveAndPay($stale);

        $this->assertTrue($first['success']);
        $this->assertFalse($second['success'], 'รอบที่จ่ายแล้วต้องจ่ายซ้ำไม่ได้');
        $this->assertSame(1, MlmCommission::where('type', 'pool_bonus')->count());
        $this->assertSame('distributed', $period->fresh()->status);
    }

    private function marketplaceCommission(User $user, string $status = 'approved'): MarketplaceCommission
    {
        Schema::disableForeignKeyConstraints();
        DB::table('marketplace_platforms')->insert(['id' => 1, 'name' => 'Lazada', 'slug' => 'lazada', 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();

        $commission = new MarketplaceCommission;
        Schema::disableForeignKeyConstraints();
        $commission->forceFill([
            'user_id' => $user->id, 'order_id' => 1, 'platform_id' => 1,
            'order_amount' => 1000, 'commission_rate' => 10, 'commission_amount' => 100, 'net_commission' => 100,
            'currency' => 'THB', 'status' => $status,
        ])->save();
        Schema::enableForeignKeyConstraints();

        return $commission;
    }

    public function test_marketplace_commission_is_credited_once_with_a_stale_instance(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->getOrCreateWallet($user);
        $commission = $this->marketplaceCommission($user);
        $stale = MarketplaceCommission::find($commission->id); // ยังเห็น approved

        $service = new MarketplaceCommissionService;
        $this->assertTrue($service->payCommission($commission));
        $this->assertFalse($service->payCommission($stale), 'จ่ายซ้ำต้องถูกปฏิเสธ');

        $this->assertEquals(100.0, (float) $user->wallet()->first()->balance);
        $this->assertSame(1, WalletTransaction::where('reference_type', MarketplaceCommission::class)->where('reference_id', $commission->id)->count());
    }

    public function test_marketplace_commission_with_an_existing_wallet_transaction_is_not_credited_again(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $commission = $this->marketplaceCommission($user);

        // เคยเครดิตแล้วแต่สถานะยังเป็น approved (เช่น อัปเดตสถานะล้มครึ่งทาง)
        $wallet->transactions()->create([
            'user_id' => $user->id, 'type' => 'commission', 'amount' => 100, 'balance_before' => 0, 'balance_after' => 100,
            'currency' => 'THB', 'reference_type' => MarketplaceCommission::class, 'reference_id' => $commission->id,
            'status' => 'completed', 'completed_at' => now(),
        ]);

        $this->assertFalse((new MarketplaceCommissionService)->payCommission($commission->fresh()));
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_tarot_commission_credits_the_wallet_with_the_correct_wallet_arguments(): void
    {
        $upline = User::factory()->create();
        $buyer = User::factory()->create();
        $reading = new TarotReading;
        $reading->forceFill(['id' => 777, 'user_id' => $buyer->id]);

        $service = app(TarotCommissionService::class);
        $method = new \ReflectionMethod($service, 'addCommissionToWallet');
        $method->setAccessible(true);
        $method->invoke($service, $upline, 25.0, $reading, 1);

        $this->assertEquals(25.0, (float) $upline->wallet()->first()->balance);
        $tx = WalletTransaction::where('user_id', $upline->id)->latest('id')->first();
        $this->assertSame('tarot_commission', $tx->reference_type);
        $this->assertSame(777, (int) $tx->reference_id);
    }

    public function test_tarot_commission_failure_is_not_swallowed(): void
    {
        $upline = User::factory()->create();
        $reading = new TarotReading;
        $reading->forceFill(['id' => 778, 'user_id' => $upline->id]);

        $service = app(TarotCommissionService::class);
        $method = new \ReflectionMethod($service, 'addCommissionToWallet');
        $method->setAccessible(true);

        $this->expectException(\RuntimeException::class);
        $method->invoke($service, $upline, 0.0, $reading, 1); // ยอด 0 → deposit ปฏิเสธ
    }
}
