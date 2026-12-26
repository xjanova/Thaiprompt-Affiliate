<?php

namespace Tests\Feature\AuditFixes;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * audit 2026-12-18: คำขอถอนที่ค้าง pending ต้องปฏิเสธ/ยกเลิกแล้วได้เงินคืน แม้กระเป๋าถูกระงับหรือล็อก PIN อยู่
 *
 * เดิมการคืนเงินใช้ WalletService::deposit() ซึ่งปฏิเสธกระเป๋าที่ไม่ active ('Wallet is not active')
 * → รายการ rollback ทั้งก้อน คำขอค้าง pending ตลอดไป เงินที่กันไว้ไม่ได้คืน
 *
 * @group wallet
 */
class WithdrawalRefundInactiveWalletAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $psid = '1234500081'): User
    {
        $user = User::create([
            'name' => 'ลูกค้าทดสอบ',
            'email' => 'customer'.$psid.'@example.com', // ถอนเงินต้องมีอีเมลจริง (2026-12-18)
            'password' => bcrypt(str()->random(20)),
            'facebook_psid' => $psid,
        ]);
        $user->forceFill(['kyc_status' => 'approved'])->save();

        return $user;
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'แอดมิน',
            'email' => 'admin-audit-withdraw@example.com',
            'password' => bcrypt(str()->random(20)),
        ]);
    }

    /**
     * เตรียมกระเป๋า (ใส่ยอดเงิน) + ช่องทางรับเงิน
     */
    private function fundWallet(User $user, float $balance): array
    {
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer',
            'name' => 'บัญชีหลัก',
            'account_name' => 'ลูกค้าทดสอบ',
            'account_number' => '1234567890',
            'bank_name' => 'กสิกรไทย',
            'is_active' => true,
        ]);
        // 🏦 (2026-12-21) ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว — เทสต์นี้ไม่ได้ทดสอบด่านนั้น จึงตั้งเป็นยืนยันแล้ว
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return [$wallet->fresh(), $method];
    }

    public function test_admin_can_reject_a_pending_withdrawal_of_a_suspended_wallet_and_the_money_returns_once(): void
    {
        $user = $this->makeUser();
        [$wallet, $method] = $this->fundWallet($user, 500);
        $admin = $this->makeAdmin();

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);

        // แอดมินระงับกระเป๋าหลังผู้ใช้ขอถอนไปแล้ว
        $wallet->fresh()->forceFill(['status' => 'suspended'])->save();

        $svc->rejectWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin, 'บัญชีถูกระงับ');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'ปฏิเสธแล้วเงินที่กันไว้ต้องคืนเต็มจำนวน');
        $this->assertSame('suspended', $wallet->fresh()->status, 'การคืนเงินต้องไม่ปลดระงับกระเป๋า');
        $this->assertSame(1, WalletTransaction::where('wallet_id', $wallet->id)
            ->where('reference_type', 'withdrawal_refund')
            ->where('reference_id', $request->id)
            ->count());

        // กดปฏิเสธซ้ำ → ไม่คืนเงินรอบสอง
        try {
            $svc->rejectWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin, 'กดซ้ำ');
            $this->fail('ปฏิเสธคำขอที่ปฏิเสธไปแล้วต้องไม่ผ่าน');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ไม่สามารถปฏิเสธได้', $e->getMessage());
        }
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
    }

    public function test_user_can_cancel_a_pending_withdrawal_while_the_wallet_is_pin_locked(): void
    {
        $user = $this->makeUser('1234500082');
        [$wallet, $method] = $this->fundWallet($user, 500);

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);

        // กรอก PIN ผิดครบ 5 ครั้ง → กระเป๋าล็อกชั่วคราว
        $wallet->fresh()->forceFill(['failed_attempts' => 5, 'locked_until' => now()->addMinutes(30)])->save();

        $svc->cancelWithdrawal(WithdrawalRequest::findOrFail($request->id), $user);

        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'ยกเลิกแล้วเงินที่กันไว้ต้องคืนเต็มจำนวน');
        $this->assertNotNull($wallet->fresh()->locked_until, 'การคืนเงินต้องไม่ปลดล็อก PIN');
    }

    public function test_ordinary_deposit_into_a_suspended_wallet_is_still_refused(): void
    {
        $user = $this->makeUser('1234500083');
        [$wallet] = $this->fundWallet($user, 100);
        $wallet->forceFill(['status' => 'suspended'])->save();

        try {
            app(WalletService::class)->deposit($wallet->fresh(), 50, 'ฝากเงินทั่วไป');
            $this->fail('กระเป๋าถูกระงับต้องฝากเงินตามปกติไม่ได้');
        } catch (\Exception $e) {
            $this->assertSame('Wallet is not active', $e->getMessage());
        }

        $this->assertEquals(100.0, (float) $wallet->fresh()->balance);
    }
}
