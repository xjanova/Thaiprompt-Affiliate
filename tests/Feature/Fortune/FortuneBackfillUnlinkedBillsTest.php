<?php

namespace Tests\Feature\Fortune;

use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\MlmMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * fortune:backfill-unlinked-bills — บิล LINE ที่ชำระแล้วแต่สมัครสมาชิกอัตโนมัติล้มเหลว
 */
class FortuneBackfillUnlinkedBillsTest extends TestCase
{
    use BuildsFortuneCommissionChain;
    use RefreshDatabase;

    public function test_backfills_member_and_commission_once_without_messaging_the_customer(): void
    {
        Http::fake();
        $this->setUpFortuneChain();
        [$grandUser, $grand] = $this->makeChainMember();
        [$sponsorUser, $sponsor] = $this->makeChainMember($grand);
        \App\Models\Setting::set('default_sponsor_member_code', $sponsor->member_code);

        $lineId = 'U'.str_repeat('a', 32);
        $bill = fn (string $type, float $amount) => FortuneReading::create([
            'facebook_user_id' => $lineId, 'platform_user_id' => $lineId, 'platform' => 'line',
            'facebook_user_name' => 'ลูกค้าไลน์', 'reading_type' => $type, 'questions' => ['ทดสอบ'],
            'ai_provider' => 'test', 'is_paid' => true, 'amount_paid' => $amount, 'paid_at' => now(),
            'conversation_status' => FortuneReading::STATUS_COMPLETED,
        ]);
        $celtic = $bill(FortuneReading::READING_TYPE_CELTIC_CROSS, 99.03);
        $deep = $bill(FortuneReading::READING_TYPE_DEEP, 39.32);
        $ids = ['ids' => [$celtic->id, $deep->id]];

        // ไม่ใส่ --apply = ไม่เขียนอะไรเลย
        $this->artisan('fortune:backfill-unlinked-bills', $ids)->assertSuccessful();
        $this->assertNull($celtic->fresh()->user_id);
        $this->assertSame(0, FortuneCommission::count());

        // รันสองรอบ — รอบสองต้องไม่จ่ายซ้ำ
        $this->artisan('fortune:backfill-unlinked-bills', $ids + ['--apply' => true])->assertSuccessful();
        $this->artisan('fortune:backfill-unlinked-bills', $ids + ['--apply' => true])->assertSuccessful();

        $customer = User::where('line_user_id', $lineId)->sole();
        $this->assertSame([$customer->id, $customer->id], [$celtic->fresh()->user_id, $deep->fresh()->user_id]);
        $this->assertSame($sponsor->id, MlmMember::where('user_id', $customer->id)->sole()->unilevel_sponsor_id);
        $this->assertSame(3, FortuneCommission::count());
        $this->assertSame(15.0, $this->balanceOf($sponsorUser->id)); // Celtic 10 + Deep 5
        $this->assertSame(2.0, $this->balanceOf($grandUser->id));    // Celtic ชั้นหลาน
        Http::assertNothingSent();
    }

    public function test_refuses_unpaid_bills(): void
    {
        $this->setUpFortuneChain();
        [$user] = $this->makeChainMember(null, [], false);
        $unpaid = $this->makeBill($user->id, FortuneReading::READING_TYPE_DEEP, 39, ['is_paid' => false]);

        $this->artisan('fortune:backfill-unlinked-bills', ['ids' => [$unpaid->id, 999999], '--apply' => true])->assertFailed();
        $this->assertSame(0, FortuneCommission::count());
    }
}
