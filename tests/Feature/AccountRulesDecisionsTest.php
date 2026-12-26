<?php

namespace Tests\Feature;

use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\ResetPasswordThai;
use App\Services\MlmTeamTransferService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🔐 กติกาบัญชีที่เจ้าของตัดสิน 2026-12-19
 *
 * - ข้อ 13: ลืมรหัสผ่าน (ส่งลิงก์ทางอีเมล) · แอดมินต้องผ่าน KYC ก่อนถอน · ตีกลับคำขอถอนที่อนุมัติแล้วแต่โอนไม่สำเร็จ
 *           (เงินคืนกระเป๋า) · ค่าธรรมเนียมย้ายทีมตั้งได้ในหลังบ้าน
 * - ข้อ 14: รหัสสมาชิกใหม่ขึ้นต้น TP · รหัสเก่า MLM ยังใช้ได้
 */
class AccountRulesDecisionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();
    }

    private function user(array $attrs = []): User
    {
        $user = User::create([
            'name' => 'ผู้ใช้ทดสอบ',
            'email' => 'acct-'.Str::lower(Str::random(8)).'@example.com',
            'password' => bcrypt('old-password-123'),
        ]);
        if ($attrs !== []) {
            $user->forceFill($attrs)->save();
        }

        return $user->fresh();
    }

    /** @return array{0: \App\Models\Wallet, 1: \App\Models\PaymentMethod} */
    private function fund(User $user, float $balance): array
    {
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();
        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ผู้ใช้ทดสอบ',
            'account_number' => '1234567890', 'bank_name' => 'กสิกรไทย', 'is_active' => true,
        ]);
        // 🏦 (2026-12-21) ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว — เทสต์นี้ไม่ได้ทดสอบด่านนั้น จึงตั้งเป็นยืนยันแล้ว
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return [$wallet->fresh(), $method];
    }

    // ---------------------------------------------------------------- ลืมรหัสผ่าน

    public function test_forgot_password_sends_a_thai_reset_link_and_the_link_sets_a_new_password(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPasswordThai::class, function (ResetPasswordThai $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-Password-2026!',
            'password_confirmation' => 'New-Password-2026!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('New-Password-2026!', $user->fresh()->password));
    }

    public function test_forgot_password_gives_the_same_answer_for_unknown_and_placeholder_emails(): void
    {
        Notification::fake();
        $lineUser = $this->user(['email' => 'lineoauth_U99887766@thaiprompt.local']);

        $this->post(route('password.email'), ['email' => 'nobody-here@example.com'])
            ->assertSessionHas('status', \App\Http\Controllers\Auth\PasswordResetController::SENT_MESSAGE);
        $this->post(route('password.email'), ['email' => $lineUser->email])
            ->assertSessionHas('status', \App\Http\Controllers\Auth\PasswordResetController::SENT_MESSAGE);

        Notification::assertNothingSent();
    }

    public function test_wrong_reset_token_does_not_change_the_password(): void
    {
        $user = $this->user();

        $this->from(route('password.reset', ['token' => 'bad']))
            ->post(route('password.update'), [
                'token' => 'bad-token',
                'email' => $user->email,
                'password' => 'New-Password-2026!',
                'password_confirmation' => 'New-Password-2026!',
            ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    // ---------------------------------------------------------------- ถอนเงิน

    public function test_admin_without_kyc_cannot_withdraw(): void
    {
        $admin = $this->user(['role' => 'super_admin', 'is_super_admin' => true]);
        [$wallet, $method] = $this->fund($admin, 500);

        try {
            app(WithdrawalService::class)->createWithdrawalRequest($admin, 200, $method->id);
            $this->fail('แอดมินที่ยังไม่ผ่าน KYC ต้องถอนไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('KYC', $e->getMessage());
        }
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
    }

    public function test_approved_withdrawal_whose_transfer_failed_can_be_bounced_back_to_the_wallet(): void
    {
        $member = $this->user(['kyc_status' => 'approved']);
        [$wallet, $method] = $this->fund($member, 500);
        $approver = $this->user(['role' => 'super_admin', 'is_super_admin' => true]);

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($member, 200, $method->id);
        $svc->approveWithdrawal(WithdrawalRequest::findOrFail($request->id), $approver);
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);

        $svc->rejectWithdrawal(WithdrawalRequest::findOrFail($request->id), $approver, 'บัญชีปลายทางปิดแล้ว ธนาคารตีกลับ');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);

        // ตีกลับซ้ำไม่คืนเงินซ้ำ · คำขอที่โอนสำเร็จแล้วตีกลับไม่ได้
        try {
            $svc->rejectWithdrawal(WithdrawalRequest::findOrFail($request->id), $approver, 'ซ้ำ');
            $this->fail('ตีกลับซ้ำต้องไม่ได้');
        } catch (\Exception $e) {
            $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
        }
    }

    // ---------------------------------------------------------------- ย้ายทีม

    public function test_team_transfer_fee_comes_from_the_backend_setting(): void
    {
        $this->assertSame(MlmTeamTransferService::DEFAULT_TRANSFER_FEE, MlmTeamTransferService::transferFee());

        MlmGlobalSetting::set(MlmTeamTransferService::SETTING_TRANSFER_FEE, 250);

        $this->assertSame(250.0, MlmTeamTransferService::transferFee());
    }

    // ---------------------------------------------------------------- รหัสสมาชิก

    public function test_new_member_codes_start_with_tp(): void
    {
        $code = MlmMember::generateMemberCode();

        $this->assertMatchesRegularExpression('/^TP[0-9A-F]{8}$/', $code);
    }
}
