<?php

namespace Tests\Feature\Mlm;

use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\MlmPvTransaction;
use App\Models\PlatformWallet;
use App\Models\Rank;
use App\Models\RankBonus;
use App\Models\RankBonusPayout;
use App\Models\RankPromotion;
use App\Models\RankRequirement;
use App\Models\RankSetting;
use App\Models\User;
use App\Models\UserRankProgress;
use App\Models\WalletTransaction;
use App\Services\MlmCalculationService;
use App\Services\MlmPoolBonusService;
use App\Services\MlmReferralBonusService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ยศ / โบนัสยศ / เลื่อนยศอัตโนมัติ / Pool Bonus / สมาชิกที่ถูกระงับ ให้ตรงกับแผนผังผู้บริโภค 5 ชั้น
 *
 * - team_sales คิดสดจาก PV ลูกทีม 5 ชั้น (ชั้น 6 ไม่นับ) · consecutive_months ไม่ติดลบ
 * - โบนัสยศรอแอดมินอนุมัติ จ่ายครั้งเดียวจากกองโบนัสยศเท่านั้น
 * - เลื่อนยศอัตโนมัติไม่สร้างคำขอซ้ำ และข้ามสมาชิกที่ถูกระงับ
 * - Pool Bonus อนุมัติแล้วเงินเข้ากระเป๋าจริง
 * - ผู้แนะนำ/ผู้รับคอมที่ถูกระงับ ไม่ได้ค่าแนะนำ / ไม่ถูกจ่าย
 */
class RankAndPayoutAlignmentTest extends MoneyTestCase
{
    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Queue::fake();

        $this->plan = MlmPlan::create([
            'name' => 'Test Plan',
            'name_th' => 'แผนทดสอบ',
            'slug' => 'plan-'.uniqid(),
            'type' => 'unilevel',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function member(User $user, ?MlmMember $sponsor = null, string $status = 'active', $joinedAt = null): MlmMember
    {
        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => 'RA'.Str::upper(Str::random(8)),
            'original_sponsor_id' => $sponsor?->id,
            'unilevel_sponsor_id' => $sponsor?->id,
            'status' => $status,
            'is_qualified' => true,
            'joined_at' => $joinedAt ?? now()->subMonth(),
        ]);
    }

    private function pv(MlmMember $member, float $amount, string $type = 'purchase'): void
    {
        MlmPvTransaction::create([
            'mlm_member_id' => $member->id,
            'mlm_plan_id' => $this->plan->id,
            'transaction_type' => $type,
            'pv_amount' => $amount,
        ]);
    }

    private function rank(int $level, string $name): Rank
    {
        return Rank::create([
            'name' => $name,
            'level' => $level,
            'color' => '#999999',
            'stars' => 1,
            'commission_rate' => 0,
            'bonus_multiplier' => 1,
            'min_points' => 0,
            'min_referrals' => 0,
            'min_sales' => 0,
            'is_active' => true,
        ]);
    }

    private function bonus(Rank $rank, string $type, float $amount): RankBonus
    {
        return RankBonus::create([
            'rank_id' => $rank->id,
            'bonus_type' => $type,
            'name' => 'Rank bonus '.$type,
            'amount' => $amount,
            'is_active' => true,
            'auto_apply' => true,
            'priority' => 0,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['email' => 'admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function setting(string $key, ?string $value, string $type): void
    {
        MlmGlobalSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type]);
        Cache::forget("mlm_setting_{$key}");
    }

    private function bonusTransactions(User $user): \Illuminate\Support\Collection
    {
        return WalletTransaction::where('user_id', $user->id)->where('reference_type', RankBonus::class)->get();
    }

    // ─── A. ยอดทีม / เดือนต่อเนื่อง ───────────────────────────────

    /** (2026-12-23) เงื่อนไขชนิด sales คิดจากคอมมิชชัน → ป้ายที่คนเห็นต้องไม่เขียนว่ายอดขาย (รวมชื่อเก่าในฐานข้อมูล) */
    public function test_sales_requirement_is_labelled_as_commission_everywhere_it_is_shown(): void
    {
        $rank = $this->rank(2, 'Silver');
        $sales = \App\Models\RankRequirement::create([
            'rank_id' => $rank->id, 'requirement_type' => 'sales', 'name' => '฿10,000 Sales', 'name_th' => 'ยอดขาย 10,000 บาท',
            'target_value' => 10000, 'operator' => '>=', 'unit' => 'บาท', 'is_required' => true, 'is_active' => true,
        ]);
        $team = \App\Models\RankRequirement::create([
            'rank_id' => $rank->id, 'requirement_type' => 'team_sales', 'name' => 'Team', 'name_th' => 'ยอดขายทีม 500 บาท',
            'target_value' => 500, 'operator' => '>=', 'unit' => 'บาท', 'is_required' => true, 'is_active' => true,
        ]);

        $this->assertSame('คอมมิชชันสะสม 10,000 บาท', $sales->fresh()->thai_label);
        $this->assertSame('ยอดขาย 10,000 บาท', $sales->fresh()->name_th, 'ข้อมูลเดิมไม่ถูกแก้');
        $this->assertSame('ยอดขายทีม 500 บาท', $team->thai_label);

        $user = $this->makeUser('สมาชิกดูยศ');
        $this->member($user);
        $this->actingAs($user->fresh())->get(route('user.ranks.progress'))->assertOk()
            ->assertSee('คอมมิชชันสะสม 10,000 บาท')->assertDontSee('ยอดขาย 10,000 บาท');
        $this->actingAs($this->admin())->get(route('admin.ranks.settings', $rank))->assertOk()
            ->assertSee('คอมมิชชันสะสม (อนุมัติแล้ว)')->assertDontSee('ยอดขายส่วนตัว');
    }

    public function test_team_sales_is_live_downline_pv_within_five_levels(): void
    {
        $rootUser = $this->makeUser('หัวสาย');
        $root = $this->member($rootUser);
        $this->pv($root, 1000); // PV ของตัวเองไม่นับเป็นยอดทีม

        $parent = $root;
        $chain = [];
        foreach (range(1, 6) as $level) {
            $parent = $this->member($this->makeUser('ชั้น '.$level), $parent);
            $chain[$level] = $parent;
            $this->pv($parent, $level === 6 ? 100 : 10); // ชั้น 6 ต้องไม่ถูกนับ
        }
        $this->pv($chain[1], 500, 'bonus'); // แถวที่ไม่ใช่ซื้อสินค้า/ดูดวง ไม่นับ

        $silver = $this->rank(2, 'Silver');
        $requirement = RankRequirement::create([
            'rank_id' => $silver->id,
            'requirement_type' => 'team_sales',
            'name' => 'Team PV',
            'target_value' => 50,
            'operator' => '>=',
            'is_required' => true,
            'is_active' => true,
        ]);

        $this->assertEqualsWithDelta(50.0, $requirement->getUserCurrentValue($rootUser), 0.001);
        $this->assertTrue($requirement->checkUserMeetsRequirement($rootUser));

        $progress = UserRankProgress::create(['user_id' => $rootUser->id, 'target_rank_id' => $silver->id]);
        $progress->calculate();
        $this->assertEqualsWithDelta(50.0, (float) $progress->fresh()->team_sales, 0.001);
    }

    public function test_consecutive_months_is_not_negative(): void
    {
        $user = $this->makeUser('สมาชิกเก่า');
        $this->member($user, null, 'active', now()->subMonths(3)->subDays(2));

        $requirement = RankRequirement::create([
            'rank_id' => $this->rank(2, 'Silver')->id,
            'requirement_type' => 'consecutive_months',
            'name' => 'Months',
            'target_value' => 3,
            'operator' => '>=',
            'is_required' => true,
            'is_active' => true,
        ]);

        $this->assertEquals(3.0, $requirement->getUserCurrentValue($user));
        $this->assertTrue($requirement->checkUserMeetsRequirement($user));
    }

    // ─── B. โบนัสยศ ─────────────────────────────────────────────

    private function fund(float $amount): void
    {
        PlatformWallet::getRankBonusWallet()->addFunds($amount, 'test_funding');
    }

    public function test_rank_bonus_waits_for_admin_and_is_paid_once_from_its_own_fund(): void
    {
        $user = $this->makeUser('ผู้รับโบนัส');
        $bonus = $this->bonus($this->rank(2, 'Silver'), 'one_time', 300);

        $this->assertTrue($bonus->applyToUser($user));
        $this->assertFalse($bonus->applyToUser($user->fresh()), 'เรียกซ้ำต้องไม่เกิดคำขอซ้ำ');
        $payout = RankBonusPayout::where('user_id', $user->id)->sole();
        $this->assertSame('pending', $payout->status);
        $this->assertCount(0, $this->bonusTransactions($user), 'ยังไม่อนุมัติ เงินต้องไม่เข้า');

        $admin = $this->admin();
        $approve = fn () => $this->actingAs($admin)->post(route('admin.ranks.bonus-payouts.approve', $payout));

        // กองว่าง → ไม่จ่าย คำขอยังรออยู่ แม้กองสายงานมีเงิน
        PlatformWallet::getMlmPoolWallet()->addFunds(5000, 'test_funding');
        $this->fund(299.99);
        $approve()->assertSessionHas('error');
        $this->assertSame('pending', $payout->fresh()->status);
        $this->assertCount(0, $this->bonusTransactions($user));

        $this->fund(100.01);
        $approve()->assertSessionHas('success');
        $approve()->assertSessionHas('error');

        $txs = $this->bonusTransactions($user);
        $this->assertCount(1, $txs);
        $this->assertSame('bonus', $txs[0]->type);
        $this->assertSame($bonus->id, (int) $txs[0]->reference_id);
        $this->assertEqualsWithDelta(300.0, $this->walletBalance($user), 0.001);
        $this->assertEqualsWithDelta(100.0, (float) PlatformWallet::getRankBonusWallet()->balance, 0.001);
        $this->assertEqualsWithDelta(5000.0, (float) PlatformWallet::getMlmPoolWallet()->balance, 0.001);
        $this->assertSame('paid', $payout->fresh()->status);

        $this->actingAs($admin)->get(route('admin.ranks.bonus-payouts.index'))->assertOk()->assertSee('ผู้รับโบนัส');
    }

    public function test_monthly_rank_bonus_is_requested_once_per_month_and_can_be_rejected(): void
    {
        $user = $this->makeUser('ผู้รับโบนัสรายเดือน');
        $bonus = $this->bonus($this->rank(2, 'Silver'), 'monthly', 120);
        $this->fund(500);

        $this->assertTrue($bonus->applyToUser($user));
        $this->assertFalse($bonus->applyToUser($user->fresh()));
        $payout = RankBonusPayout::where('user_id', $user->id)->sole();

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.ranks.bonus-payouts.reject', $payout), ['reason' => 'ยอดไม่ตรง'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.ranks.bonus-payouts.approve', $payout))->assertSessionHas('error');
        $this->assertFalse($bonus->applyToUser($user->fresh()), 'ไม่จ่ายแล้ว เดือนเดียวกันต้องไม่ขอใหม่');
        $this->assertCount(0, $this->bonusTransactions($user));
        $this->assertEqualsWithDelta(500.0, (float) PlatformWallet::getRankBonusWallet()->balance, 0.001);
    }

    public function test_only_super_admin_moves_fund_money_and_never_more_than_available(): void
    {
        PlatformWallet::getFeeWallet()->addFunds(1000, 'test_funding');
        $move = fn (User $by, float $amount, string $id, string $direction = 'in') => $this->actingAs($by)
            ->post(route('admin.ranks.bonus-payouts.fund'), ['direction' => $direction, 'amount' => $amount, 'form_id' => $id]);

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'admin', 'is_super_admin' => false])->save();
        $this->assertFalse($move($staff->fresh(), 100, (string) Str::uuid())->isSuccessful());

        $owner = $this->admin();
        $id = (string) Str::uuid();
        $move($owner, 400, $id)->assertSessionHas('success');
        $move($owner, 400, $id)->assertSessionHas('error');
        $move($owner, 601, (string) Str::uuid())->assertSessionHas('error');
        $move($owner, 150, (string) Str::uuid(), 'out')->assertSessionHas('success');

        $this->assertEqualsWithDelta(250.0, (float) PlatformWallet::getRankBonusWallet()->balance, 0.001);
        $this->assertEqualsWithDelta(750.0, (float) PlatformWallet::getFeeWallet()->balance, 0.001);
    }

    public function test_approving_a_promotion_only_queues_the_bonus(): void
    {
        $bronze = $this->rank(1, 'Bronze');
        $silver = $this->rank(2, 'Silver');
        $this->bonus($silver, 'one_time', 500);

        $user = $this->makeUser('รออนุมัติ');
        $user->forceFill(['current_rank_id' => $bronze->id])->save();
        $this->member($user);

        $promotion = RankPromotion::create([
            'user_id' => $user->id, 'from_rank_id' => $bronze->id, 'to_rank_id' => $silver->id,
            'promotion_type' => 'manual', 'status' => 'pending',
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $promotion))
            ->assertSessionHas('success');

        // กดซ้ำ → อนุมัติไม่ได้ และไม่จ่ายโบนัสอีก
        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $promotion))
            ->assertSessionHas('error');

        $this->assertSame($silver->id, (int) $user->fresh()->current_rank_id);
        $this->assertSame(1, RankBonusPayout::where('user_id', $user->id)->pending()->count());
        $this->assertCount(0, $this->bonusTransactions($user));
    }

    // ─── C. เลื่อนยศอัตโนมัติ ─────────────────────────────────────

    public function test_auto_promote_does_not_duplicate_pending_and_skips_suspended(): void
    {
        RankSetting::get()->forceFill([
            'enable_ranking_system' => true,
            'enable_auto_promotion' => true,
            'enable_manual_approval' => true,
        ])->save();

        $bronze = $this->rank(1, 'Bronze');
        $silver = $this->rank(2, 'Silver'); // ไม่มีเงื่อนไข → ทุกคนผ่าน

        $active = $this->makeUser('active');
        $active->forceFill(['current_rank_id' => $bronze->id])->save();
        $this->member($active);

        $blockedUser = $this->makeUser('บัญชีถูกระงับ');
        $blockedUser->forceFill(['current_rank_id' => $bronze->id, 'blocked_at' => now()])->save();
        $this->member($blockedUser);

        $suspendedMember = $this->makeUser('สมาชิกถูกระงับ');
        $suspendedMember->forceFill(['current_rank_id' => $bronze->id])->save();
        $this->member($suspendedMember, null, 'suspended');

        $this->artisan('rank:auto-promote')->assertExitCode(0);
        $this->artisan('rank:auto-promote')->assertExitCode(0);

        $this->assertSame(1, RankPromotion::where('user_id', $active->id)->where('to_rank_id', $silver->id)->where('status', 'pending')->count());
        $this->assertSame(0, RankPromotion::where('user_id', $blockedUser->id)->count());
        $this->assertSame(0, RankPromotion::where('user_id', $suspendedMember->id)->count());
    }

    // ─── D. Pool Bonus ───────────────────────────────────────────

    private function poolPeriodWithShare(User $user, MlmMember $member, float $amount): array
    {
        $period = MlmPoolBonusPeriod::create([
            'period_type' => 'weekly', 'period_start' => now()->startOfWeek(), 'period_end' => now()->endOfWeek(),
            'pool_percentage' => 5, 'status' => 'pending', 'calculated_at' => now(),
        ]);
        $share = MlmPoolBonusShare::create([
            'pool_period_id' => $period->id, 'mlm_member_id' => $member->id, 'user_id' => $user->id,
            'shares' => 1, 'share_amount' => $amount, 'total_amount' => $amount,
            'personal_pv' => 10, 'team_pv' => 0, 'status' => 'pending',
        ]);

        return [$period, $share];
    }

    public function test_pool_bonus_approve_and_pay_credits_wallet_once(): void
    {
        PlatformWallet::getMlmPoolWallet()->addFunds(500, 'test_funding');
        $user = $this->makeUser('ผู้รับ pool');
        $member = $this->member($user);
        [$period, $share] = $this->poolPeriodWithShare($user, $member, 100);
        $service = new MlmPoolBonusService;

        $first = $service->approveAndPay($period);
        $second = $service->approveAndPay($period->fresh());

        $this->assertTrue($first['success'], $first['message']);
        $this->assertSame(1, $first['paid_count']);
        $this->assertFalse($second['success']);

        $share->refresh();
        $this->assertSame('paid', $share->status);
        $commission = MlmCommission::findOrFail($share->mlm_commission_id);
        $this->assertSame('paid', $commission->status);
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($user), 0.001);
        $this->assertSame(1, WalletTransaction::where('reference_type', MlmCommission::class)->where('reference_id', $commission->id)->count());
        $this->assertEqualsWithDelta(400.0, $this->platformBalance('mlm_pool'), 0.001);
    }

    public function test_pool_bonus_share_stays_approved_until_commission_is_actually_paid(): void
    {
        // กองทุน MLM ว่าง → จ่ายไม่ได้ share ต้องไม่ถูกติดว่า paid
        $user = $this->makeUser('ผู้รับ pool รอเงิน');
        $member = $this->member($user);
        [$period, $share] = $this->poolPeriodWithShare($user, $member, 80);
        $service = new MlmPoolBonusService;

        $result = $service->approveAndPay($period);
        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(0, $result['paid_count']);
        $this->assertSame('approved', $share->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->walletBalance($user), 0.001);

        // เติมกองทุนแล้วแอดมินจ่ายคอมที่ค้าง → sync แล้ว share เป็น paid
        PlatformWallet::getMlmPoolWallet()->addFunds(100, 'test_funding');
        $this->assertSame(1, (new MlmCalculationService)->payApprovedCommissions([$share->fresh()->mlm_commission_id]));
        $synced = $service->syncPaidShares($period->fresh());

        $this->assertSame(1, $synced['paid_count']);
        $this->assertSame('paid', $share->fresh()->status);
        $this->assertEqualsWithDelta(80.0, $this->walletBalance($user), 0.001);
    }

    // ─── E. สมาชิกที่ถูกระงับ ─────────────────────────────────────

    public function test_referral_bonus_is_not_created_for_suspended_sponsor(): void
    {
        $this->setting('genealogy_enabled', '1', 'boolean');
        $this->setting('direct_referral_bonus_enabled', '1', 'boolean');
        $this->setting('direct_referral_bonus_type', 'fixed', 'string');
        $this->setting('direct_referral_bonus_amount', '100.00', 'decimal');
        $this->setting('direct_referral_bonus_min_order', '0', 'decimal');
        $this->setting('direct_referral_bonus_max_per_order', null, 'decimal');
        $this->setting('direct_referral_bonus_first_order_only', '0', 'boolean');

        $service = new MlmReferralBonusService;
        $product = $this->makeProduct($this->makeSeller(), 250);

        // สมาชิกถูกระงับ
        $suspendedSponsor = $this->member($this->makeUser('ผู้แนะนำถูกระงับ'), null, 'suspended');
        $friendA = $this->makeUser('เพื่อน A');
        $this->member($friendA, $suspendedSponsor);
        $this->assertNull($service->calculateReferralBonus($this->makePaidOrder($friendA, [[$product, 1]])));

        // บัญชีผู้ใช้ถูกบล็อก (สถานะสมาชิกยัง active)
        $blockedUser = $this->makeUser('ผู้แนะนำบัญชีถูกบล็อก');
        $blockedUser->forceFill(['blocked_at' => now()])->save();
        $blockedSponsor = $this->member($blockedUser);
        $friendB = $this->makeUser('เพื่อน B');
        $this->member($friendB, $blockedSponsor);
        $this->assertNull($service->calculateReferralBonus($this->makePaidOrder($friendB, [[$product, 1]])));

        // ผู้แนะนำปกติยังได้
        $okSponsor = $this->member($this->makeUser('ผู้แนะนำปกติ'));
        $friendC = $this->makeUser('เพื่อน C');
        $this->member($friendC, $okSponsor);
        $this->assertNotNull($service->calculateReferralBonus($this->makePaidOrder($friendC, [[$product, 1]])));

        $this->assertSame(0, MlmCommission::whereIn('mlm_member_id', [$suspendedSponsor->id, $blockedSponsor->id])->count());
    }

    public function test_pay_approved_commissions_blocks_suspended_member(): void
    {
        PlatformWallet::getMlmPoolWallet()->addFunds(500, 'test_funding');

        $makeCommission = function (MlmMember $member): MlmCommission {
            return MlmCommission::create([
                'mlm_member_id' => $member->id,
                'mlm_plan_id' => $this->plan->id,
                'user_id' => $member->user_id,
                'type' => 'direct_referral',
                'level' => 1,
                'pv_amount' => 0,
                'sales_amount' => 1000,
                'commission_amount' => 50,
                'status' => 'approved',
                'approved_at' => now(),
            ]);
        };

        $suspendedUser = $this->makeUser('สมาชิกถูกระงับ');
        $suspended = $makeCommission($this->member($suspendedUser, null, 'suspended'));

        $blockedUser = $this->makeUser('บัญชีถูกบล็อก');
        $blockedUser->forceFill(['blocked_at' => now()])->save();
        $blocked = $makeCommission($this->member($blockedUser));

        $service = new MlmCalculationService;
        $this->assertSame(0, $service->payApprovedCommissions([$suspended->id, $blocked->id]));

        foreach ([$suspended, $blocked] as $commission) {
            $commission->refresh();
            $this->assertSame('approved', $commission->status);
            $this->assertSame('member_suspended', $commission->payout_blocked_reason);
            $this->assertSame(0, WalletTransaction::where('reference_type', MlmCommission::class)->where('reference_id', $commission->id)->count());
        }
        $this->assertSame(
            ['member_suspended', 'member_suspended'],
            array_values($service->getLastPayoutBlocked())
        );
        $this->assertEqualsWithDelta(0.0, $this->walletBalance($suspendedUser), 0.001);
        $this->assertEqualsWithDelta(500.0, $this->platformBalance('mlm_pool'), 0.001);
    }
}
