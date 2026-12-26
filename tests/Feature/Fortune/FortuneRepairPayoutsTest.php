<?php

namespace Tests\Feature\Fortune;

use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\MlmMember;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\FortuneAIService;
use App\Services\FortuneCommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * fortune:repair-payouts — ย้ายเข้าหัวสายใหม่ + จ่ายค่าแนะนำใหม่ตั้งแต่วันที่กำหนด
 */
class FortuneRepairPayoutsTest extends TestCase
{
    use BuildsFortuneCommissionChain;
    use RefreshDatabase;

    /** อัตราเดียวกับเว็บจันทรา: 10% + 5% ทุกแพคเกจ */
    private const PERCENT = [
        'fortune_pkg_rates_enabled' => false,
        'fortune_level1_commission_type' => 'percent', 'fortune_level1_commission_amount' => 10,
        'fortune_level2_commission_type' => 'percent', 'fortune_level2_commission_amount' => 5,
    ];

    public function test_moves_recent_members_and_repays_only_bills_since_the_date(): void
    {
        Http::fake();
        $this->travelTo('2026-12-23 12:00:00');
        $this->setUpFortuneChain();
        [$centralUser, $oldHead] = $this->makeChainMember(null, [], false);
        [$headUser, $head] = $this->makeChainMember($oldHead);
        $this->settings->forceFill(['fortune_central_fallback_enabled' => true, 'fortune_central_user_id' => $centralUser->id])->save();
        [$buyer, $buyerMember] = $this->makeChainMember($oldHead);          // มีบิลใหม่ → ย้าย
        [$child, $childMember] = $this->makeChainMember($buyerMember);      // ลูกทีมตามไป
        [, $idle] = $this->makeChainMember($oldHead);                       // ไม่มีบิลใหม่ → อยู่ที่เดิม

        // จ่ายด้วยอัตราเดิมก่อน (Celtic 10 + 2) — หัวสายเดิมไม่มีสิทธิ์รับ เงินเข้ากระเป๋ากลาง
        $pay = fn (FortuneReading $b, MlmMember $m) => app(FortuneCommissionService::class)->distributeCommissions($b, $m, $this->settings->fresh());
        $old = $this->makeBill($buyer->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 99, ['paid_at' => '2026-11-30 23:59:59']);
        $pay($old, $buyerMember);
        $new = $this->makeBill($buyer->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 99, ['paid_at' => '2026-12-01 00:00:00']);
        $pay($new, $buyerMember);
        $childBill = $this->makeBill($child->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 99, ['paid_at' => '2026-12-05 10:00:00']);
        $pay($childBill, $childMember);
        $this->assertSame([26.0, 10.0], [$this->balanceOf($centralUser->id), $this->balanceOf($buyer->id)]);

        // บิล LINE ที่ยังไม่ผูกสมาชิก
        $lineId = 'U'.str_repeat('b', 32);
        $unlinked = FortuneReading::create([
            'facebook_user_id' => $lineId, 'platform_user_id' => $lineId, 'platform' => 'line', 'facebook_user_name' => 'ลูกค้าไลน์',
            'reading_type' => FortuneReading::READING_TYPE_DEEP, 'questions' => ['ทดสอบ'], 'ai_provider' => 'test', 'is_paid' => true,
            'amount_paid' => 39, 'paid_at' => '2026-12-10 10:00:00', 'conversation_status' => FortuneReading::STATUS_COMPLETED,
        ]);

        $args = ['--head' => $head->member_code, '--old-head' => [$oldHead->member_code], '--since' => '2026-12-01'];
        $this->artisan('fortune:repair-payouts', $args)->assertFailed(); // ยังไม่ตั้งหัวสาย
        Setting::set('default_sponsor_member_code', $head->member_code);
        $this->artisan('fortune:repair-payouts', $args)->assertFailed(); // อัตรายังไม่ตรงเว็บจันทรา
        $this->settings->forceFill(self::PERCENT)->save();

        // จำลอง = ไม่เขียนอะไรเลย
        $state = fn () => [User::count(), WalletTransaction::count(), FortuneCommission::pluck('status', 'id')->all(), MlmMember::pluck('unilevel_sponsor_id', 'id')->all(), $unlinked->fresh()->user_id];
        $before = $state();
        $this->artisan('fortune:repair-payouts', $args)->assertSuccessful();
        $this->assertSame($before, $state());

        $this->artisan('fortune:repair-payouts', $args + ['--apply' => true])->assertSuccessful();

        $this->assertSame($head->id, $buyerMember->fresh()->unilevel_sponsor_id);
        $this->assertSame($buyerMember->id, $childMember->fresh()->unilevel_sponsor_id);
        $this->assertSame($oldHead->id, $idle->fresh()->unilevel_sponsor_id);
        $this->assertSame($oldHead->id, $head->fresh()->unilevel_sponsor_id);
        $this->assertSame($head->id, MlmMember::where('user_id', $unlinked->fresh()->user_id)->sole()->unilevel_sponsor_id);

        $rows = fn (FortuneReading $b) => FortuneCommission::earned()->where('fortune_reading_id', $b->id)->orderBy('level')->get()
            ->map(fn ($c) => [$c->level, $c->user_id, $c->amount])->all();
        $this->assertSame([[1, $centralUser->id, '10.00'], [2, $centralUser->id, '2.00']], $rows($old)); // ก่อนวันที่กำหนด ไม่แตะ
        $this->assertSame([[1, $headUser->id, '9.90'], [2, $centralUser->id, '4.95']], $rows($new));
        $this->assertSame([[1, $buyer->id, '9.90'], [2, $headUser->id, '4.95']], $rows($childBill));
        $this->assertSame([[1, $headUser->id, '3.90'], [2, $centralUser->id, '1.95']], $rows($unlinked));
        $this->assertSame(18.75, $this->balanceOf($headUser->id));
        $this->assertSame(9.9, $this->balanceOf($buyer->id));
        $this->assertSame(18.9, $this->balanceOf($centralUser->id)); // 12 ของเดือนก่อน + 4.95 + 1.95

        // รันซ้ำ = ไม่มีอะไรเปลี่ยน
        $done = $state();
        $this->artisan('fortune:repair-payouts', $args + ['--apply' => true])->assertSuccessful();
        $this->assertSame($done, $state());
        Http::assertNothingSent();
    }

    public function test_rolls_everything_back_when_the_old_recipient_already_spent_the_money(): void
    {
        $this->setUpFortuneChain();
        [$oldUser, $oldHead] = $this->makeChainMember();
        [, $head] = $this->makeChainMember($oldHead);
        [$buyer, $buyerMember] = $this->makeChainMember($oldHead);
        $bill = $this->makeBill($buyer->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 99);
        app(FortuneCommissionService::class)->distributeCommissions($bill, $buyerMember, $this->settings);
        \App\Models\Wallet::where('user_id', $oldUser->id)->update(['balance' => 1]);
        Setting::set('default_sponsor_member_code', $head->member_code);
        $this->settings->forceFill(self::PERCENT)->save();

        $this->artisan('fortune:repair-payouts', [
            '--head' => $head->member_code, '--old-head' => [$oldHead->member_code],
            '--since' => now()->subDay()->format('Y-m-d'), '--apply' => true,
        ])->assertFailed();

        $this->assertSame($oldHead->id, $buyerMember->fresh()->unilevel_sponsor_id);
        $this->assertSame(1.0, $this->balanceOf($oldUser->id));
        $this->assertSame(['10.00'], FortuneCommission::earned()->pluck('amount')->all());
    }

    public function test_percent_rate_uses_all_money_received_and_is_shown_as_percent(): void
    {
        $this->setUpFortuneChain(self::PERCENT);
        [$grandUser, $grand] = $this->makeChainMember();
        [$sponsorUser, $sponsor] = $this->makeChainMember($grand);
        [$buyer, $buyerMember] = $this->makeChainMember($sponsor);
        // โอน 60 ก่อน แล้วเติม 39 — amount_paid เป็นแค่ก้อนหลัง
        $bill = $this->makeBill($buyer->id, FortuneReading::READING_TYPE_CELTIC_CROSS, 39);
        $bill->forceFill(['partial_paid_total' => 60, 'partial_target_total' => 99])->save();

        app(FortuneCommissionService::class)->distributeCommissions($bill, $buyerMember, $this->settings);

        $this->assertSame([9.9, 4.95], [$this->balanceOf($sponsorUser->id), $this->balanceOf($grandUser->id)]);
        $this->assertSame('10% ของค่าดูดวง', $this->settings->fortuneLevel1Text(true));
        $lines = (new \ReflectionMethod(FortuneAIService::class, 'buildAffiliatePlanLines'))->invoke(app(FortuneAIService::class), 'static', '4', '2');
        $this->assertStringContainsString('Celtic Cross 99 บาท → สายตรงได้ 9.90 บาท, ชั้นหลานได้ 4.95 บาท', $lines);
    }
}
