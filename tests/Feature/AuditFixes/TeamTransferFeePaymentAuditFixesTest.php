<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmTeamTransferRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\MlmTeamTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * audit 2026-12-18: ชำระค่าธรรมเนียมย้ายทีมจากกระเป๋าเงิน
 *
 * เดิม MlmTeamTransferService เรียก WalletService::getBalance()/deduct()/add() ซึ่งไม่มีอยู่จริง
 * → กดชำระแล้ว 500 ทุกครั้ง ไม่มีคำขอไหนไปถึงสถานะ paid
 */
class TeamTransferFeePaymentAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private ?MlmPlan $plan = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Http::fake();
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user', 'kyc_status' => 'approved'], $attributes));
    }

    /**
     * สร้างสมาชิก MLM ให้ผู้ใช้ (แผนเดียวใช้ร่วมกันทั้งเทสต์)
     */
    private function mlm(User $user, array $attributes = []): MlmMember
    {
        $this->plan ??= MlmPlan::create([
            'name' => 'Test Plan',
            'name_th' => 'แผนทดสอบ',
            'slug' => 'plan-'.uniqid(),
            'type' => 'unilevel',
            'is_active' => true,
            'is_default' => true,
        ]);

        return MlmMember::create(array_merge([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => 'M'.strtoupper(substr(uniqid(), -8)),
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ], $attributes));
    }

    /**
     * คำขอย้ายทีมที่แม่ทีมเดิมอนุมัติแล้ว รอผู้ขอชำระค่าธรรมเนียม 100 บาท + กระเป๋าของผู้ขอ
     *
     * @return array{0: User, 1: MlmTeamTransferRequest, 2: Wallet}
     */
    private function approvedTransfer(float $walletBalance): array
    {
        $oldMember = $this->mlm($this->member(['name' => 'แม่ทีมเก่า']));
        $newMember = $this->mlm($this->member(['name' => 'แม่ทีมใหม่']));
        $mover = $this->member(['name' => 'ลูกทีมขอย้าย']);
        $moverMember = $this->mlm($mover, ['unilevel_sponsor_id' => $oldMember->id]);

        $request = MlmTeamTransferRequest::create([
            'mlm_member_id' => $moverMember->id,
            'user_id' => $mover->id,
            'old_unilevel_sponsor_id' => $oldMember->id,
            'new_unilevel_sponsor_id' => $newMember->id,
            'status' => MlmTeamTransferRequest::STATUS_APPROVED,
            'approved_at' => now(),
            'transfer_fee' => 100,
            'reason' => 'อยากย้ายไปทีมใหม่',
        ]);

        $wallet = Wallet::factory()->create(['user_id' => $mover->id, 'balance' => $walletBalance, 'status' => 'active']);

        return [$mover, $request, $wallet];
    }

    private function feeTransactions(Wallet $wallet, MlmTeamTransferRequest $request)
    {
        return WalletTransaction::where('wallet_id', $wallet->id)
            ->where('reference_type', 'team_transfer_fee')
            ->where('reference_id', $request->id)
            ->get();
    }

    public function test_paying_the_transfer_fee_debits_the_wallet_once_and_marks_the_request_paid(): void
    {
        [$mover, $request, $wallet] = $this->approvedTransfer(500);
        $service = app(MlmTeamTransferService::class);

        $paid = $service->payTransferFee(MlmTeamTransferRequest::findOrFail($request->id), $mover);

        $this->assertSame(MlmTeamTransferRequest::STATUS_PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);
        $this->assertEquals(400.0, (float) $wallet->fresh()->balance, 'ต้องหักค่าธรรมเนียม 100 บาท');

        $fees = $this->feeTransactions($wallet, $request);
        $this->assertCount(1, $fees);
        $this->assertSame('fee', $fees[0]->type);
        $this->assertEquals(100.0, (float) $fees[0]->amount);
        $this->assertEquals(500.0, (float) $fees[0]->balance_before);
        $this->assertEquals(400.0, (float) $fees[0]->balance_after);
        $this->assertSame((int) $fees[0]->id, (int) $paid->wallet_transaction_id);

        // กดชำระซ้ำ → ถูกปฏิเสธ ไม่หักเงินรอบสอง
        try {
            $service->payTransferFee(MlmTeamTransferRequest::findOrFail($request->id), $mover);
            $this->fail('คำขอที่ชำระแล้วต้องชำระซ้ำไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ไม่สามารถชำระเงินคำขอนี้ได้', $e->getMessage());
        }

        $this->assertEquals(400.0, (float) $wallet->fresh()->balance);
        $this->assertCount(1, $this->feeTransactions($wallet, $request));
    }

    public function test_a_stale_copy_of_the_request_cannot_be_paid_twice(): void
    {
        [$mover, $request, $wallet] = $this->approvedTransfer(500);
        $service = app(MlmTeamTransferService::class);
        $staleCopy = MlmTeamTransferRequest::findOrFail($request->id); // โหลดไว้ตอนยังไม่ชำระ (กดปุ่ม 2 ครั้งพร้อมกัน)

        $service->payTransferFee(MlmTeamTransferRequest::findOrFail($request->id), $mover);

        try {
            $service->payTransferFee($staleCopy, $mover);
            $this->fail('สำเนาเก่าของคำขอต้องชำระซ้ำไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ไม่สามารถชำระเงินคำขอนี้ได้', $e->getMessage());
        }

        $this->assertEquals(400.0, (float) $wallet->fresh()->balance, 'ต้องหักเงินครั้งเดียว');
        $this->assertCount(1, $this->feeTransactions($wallet, $request));
    }

    public function test_insufficient_balance_gives_a_readable_error_and_keeps_the_request_payable(): void
    {
        [$mover, $request, $wallet] = $this->approvedTransfer(50);

        try {
            app(MlmTeamTransferService::class)->payTransferFee(MlmTeamTransferRequest::findOrFail($request->id), $mover);
            $this->fail('ยอดเงินไม่พอต้องชำระไม่ได้');
        } catch (\Exception $e) {
            $this->assertSame('ยอดเงินใน Wallet ไม่เพียงพอ', $e->getMessage());
        }

        $this->assertSame(MlmTeamTransferRequest::STATUS_APPROVED, $request->fresh()->status);
        $this->assertNull($request->fresh()->paid_at);
        $this->assertEquals(50.0, (float) $wallet->fresh()->balance);
        $this->assertCount(0, $this->feeTransactions($wallet, $request));
    }

    public function test_pay_button_redirects_to_the_request_page_instead_of_a_server_error(): void
    {
        [$mover, $request, $wallet] = $this->approvedTransfer(500);

        $this->actingAs($mover)
            ->post(route('user.team-transfer.pay', $request))
            ->assertRedirect(route('user.team-transfer.show', $request))
            ->assertSessionHas('success');

        $this->assertSame(MlmTeamTransferRequest::STATUS_PAID, $request->fresh()->status);
        $this->assertEquals(400.0, (float) $wallet->fresh()->balance);
    }

    public function test_pay_button_with_insufficient_balance_flashes_an_error_instead_of_a_server_error(): void
    {
        [$mover, $request, $wallet] = $this->approvedTransfer(50);

        $this->actingAs($mover)
            ->from(route('user.team-transfer.show', $request))
            ->post(route('user.team-transfer.pay', $request))
            ->assertRedirect(route('user.team-transfer.show', $request))
            ->assertSessionHas('error', 'ยอดเงินใน Wallet ไม่เพียงพอ');

        $this->assertSame(MlmTeamTransferRequest::STATUS_APPROVED, $request->fresh()->status);
        $this->assertEquals(50.0, (float) $wallet->fresh()->balance);
    }
}
