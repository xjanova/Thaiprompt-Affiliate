<?php

namespace Tests\Feature\Wallet;

use App\Models\User;
use App\Models\WithdrawalRequest;

/**
 * 💸 หน้าถอนเงินต้องบอกความจริงก่อนกดส่ง (2026-12-26)
 *
 * - ตัวเลขใหญ่บนสุด = ถอนได้จริงตอนนี้ ไม่ใช่ยอดในกระเป๋า · ยังถอนไม่ได้ต้องไม่เขียนว่า "ถอนได้"
 * - ยอดที่เข้าบัญชี/ยอดที่เหลือในกระเป๋ามาจากเซิร์ฟเวอร์ · ทวนยอดก่อนส่งทุกครั้ง
 * - คำขอที่ยังไม่โอนหักจากกระเป๋าไปแล้ว ต้องบอก ไม่ให้คิดว่าเงินหาย
 *
 * @group wallet
 */
class WithdrawPageClarityTest extends WithdrawalTaxTestCase
{
    private function page(User $user)
    {
        // ผู้ใช้โหลดใหม่ทุกครั้งเหมือนเปิดหน้าเว็บจริง (ไม่ใช้กระเป๋าที่ค้างในตัวแปร)
        return $this->withoutVite()->actingAs($user->fresh())->get(route('user.wallet.withdraw'))->assertOk();
    }

    public function test_the_headline_is_what_can_be_withdrawn_now(): void
    {
        $user = $this->member(1000);
        $this->page($user)
            ->assertSee('ถอนได้ตอนนี้')->assertSee('฿1,000<span>.00</span>', false)
            ->assertSee('ถอนทั้งหมด')->assertSee('ตรวจยอดและยืนยัน')->assertSee('ยืนยันถอนเงิน?')
            ->assertDontSee('ยังถอนไม่ได้)');

        $this->settings(['withdrawal_max_amount' => '400']);
        $this->page($user)
            ->assertSee('ถอนได้สูงสุดต่อครั้ง')->assertSee('฿400<span>.00</span>', false)->assertSee('ถอนสูงสุด')
            ->assertDontSee('ถอนทั้งหมด');
    }

    public function test_the_headline_never_says_withdrawable_when_it_is_not(): void
    {
        $this->settings(['withdrawal_min_amount' => '100']);
        $low = $this->member(50);
        $this->page($low)
            ->assertSee('(ยังถอนไม่ได้)')->assertSee('฿50<span>.00</span>', false)
            ->assertSee('ยอดที่ถอนได้ยังไม่ถึงขั้นต่ำ')->assertDontSee('ถอนได้ตอนนี้');

        $unverified = $this->member(500);
        $unverified->paymentMethods()->first()->forceFill(['is_verified' => false, 'verified_at' => null, 'verification_status' => 'pending'])->save();
        $this->page($unverified)
            ->assertSee('(ยังถอนไม่ได้)')->assertSee('บัญชีรับเงินยังไม่ผ่านการยืนยัน')->assertDontSee('ถอนได้ตอนนี้');
    }

    public function test_the_preview_tells_what_arrives_and_what_stays(): void
    {
        $user = $this->member();
        $this->credit($user, 1000, 'mlm_commission');

        $this->actingAs($user)->getJson(route('user.wallet.withdraw.preview', ['amount' => 400]))->assertOk()
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.balance_after', 600)
            ->assertJsonPath('data.net_amount', 388);

        $this->getJson(route('user.wallet.withdraw.preview', ['amount' => 1000.01]))->assertOk()
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.balance_after', 0)
            ->assertJsonPath('data.errors.0', 'ยอดเงินในกระเป๋าไม่เพียงพอ');
    }

    public function test_money_already_requested_is_explained(): void
    {
        $user = $this->member();
        $this->credit($user, 1000, 'mlm_commission');
        $this->page($user)->assertDontSee('คำขอถอนที่ยังไม่โอน');

        $request = $this->withdrawRequest($user, 300);
        $this->page($user)
            ->assertSee('฿700<span>.00</span>', false)
            ->assertSee('คำขอถอนที่ยังไม่โอน ฿300.00 หักจากกระเป๋าไปแล้ว');

        $this->actingAs($user->fresh())->delete(route('user.wallet.withdrawal.cancel', $request->id));
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->page($user)->assertSee('฿1,000<span>.00</span>', false)->assertDontSee('คำขอถอนที่ยังไม่โอน');
    }

    public function test_a_changed_net_amount_is_shown_again_instead_of_sent(): void
    {
        $user = $this->member();
        $this->credit($user, 1000, 'mlm_commission');

        $this->actingAs($user)->post(route('user.wallet.withdraw.submit'), [
            'wallet' => 'personal', 'amount' => 400, 'payment_method_id' => $this->method($user)->id, 'expected_net_amount' => 400,
        ])->assertSessionHas('error');
        $this->assertSame(0, WithdrawalRequest::count());
        $this->assertEquals(1000.0, (float) $this->wallet($user)->balance);
    }
}
