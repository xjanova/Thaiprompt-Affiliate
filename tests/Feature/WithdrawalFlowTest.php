<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 💸 ทดสอบเส้นทางถอนเงินก่อนเปิดการตลาด affiliate จันทรา (2026-07-16)
 *
 * กติกาที่ต้องเป็นจริง:
 * - ไม่ผ่าน KYC = ถอนไม่ได้ (ทั้ง GET และ POST — gate อยู่ใน service)
 * - กระเป๋าที่ตั้ง PIN ต้องกรอก PIN ถูกจึงถอนได้ / ไม่ตั้ง PIN ไม่ต้องกรอก
 *   (บั๊กเดิม: ฟอร์มเก็บ PIN แต่ controller ทิ้งค่า — service ได้ค่าว่างเสมอ
 *    → คนตั้ง PIN ถอนไม่ได้เลย)
 * - สร้างคำขอแล้วเงินถูกกันออกจากกระเป๋าทันที / ปฏิเสธแล้วเงินคืน
 *
 * @group wallet
 */
class WithdrawalFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(bool $kycApproved = true, string $email = 'customer1234500001@example.com'): User
    {
        // 📧 (2026-12-18) ถอนเงินต้องมีอีเมลจริง — เดิมใช้อีเมลบัญชีบอท (@thaiprompt.local) ซึ่งตอนนี้ถอนไม่ได้แล้ว
        $user = User::create([
            'name' => 'ลูกค้าทดสอบ',
            'email' => $email,
            'password' => bcrypt(str()->random(20)),
            'facebook_psid' => '1234500001',
        ]);

        if ($kycApproved) {
            $user->forceFill(['kyc_status' => 'approved'])->save();
        }

        return $user;
    }

    /**
     * เตรียมกระเป๋า (ใส่ยอดเงิน) + ช่องทางรับเงิน
     */
    private function fundWallet(User $user, float $balance, ?string $pin = null): array
    {
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $fill = ['balance' => $balance];
        if ($pin !== null) {
            $fill['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
        }
        $wallet->forceFill($fill)->save();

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

    /**
     * ไม่ผ่าน KYC → ห้ามสร้างคำขอถอน (gate ระดับ service กัน POST ตรงด้วย)
     */
    public function test_withdrawal_is_blocked_without_kyc(): void
    {
        $user = $this->makeUser(kycApproved: false);
        [, $method] = $this->fundWallet($user, 500);

        $this->expectExceptionMessage('KYC');
        app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);
    }

    /**
     * 🪪 (2026-12-23 เจ้าของสั่ง) ผู้ซื้อและร้านตลาดไทยพร้อมไม่ต้องยืนยันตัวตน "ยกเว้นการถอน"
     * → ถอนต้องยืนยันตัวตนเสมอทั้งเว็บและแอป แม้ปิดสวิตช์ ekyc.enforce (สวิตช์นั้นใช้กับไรเดอร์/ร้าน e-commerce เท่านั้น)
     */
    public function test_web_and_app_withdrawal_need_kyc_even_when_the_ekyc_switch_is_off(): void
    {
        config(['ekyc.enforce' => false]);
        $user = $this->makeUser(kycApproved: false);
        $user->forceFill(['role' => 'user'])->save();
        [$wallet, $method] = $this->fundWallet($user, 500);

        $this->withoutVite()->actingAs($user)->get('/user/wallet/withdraw')
            ->assertRedirect(route('user.kyc.index'));

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->withHeader('Idempotency-Key', 'kyc-gate-1')
            ->postJson('/api/v1/wallet/withdraw', ['amount' => 200, 'payment_method' => 'bank_transfer', 'payment_method_id' => $method->id, 'pin' => '000000'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'KYC_REQUIRED');

        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'ไม่กันเงินออก');
        $this->assertSame(0, \App\Models\WithdrawalRequest::where('user_id', $user->id)->count());
    }

    /**
     * 📧 (2026-12-18) บัญชีที่ได้อีเมลแทนชั่วคราว (สมัครด้วย LINE กดครั้งเดียว / บอท) ต้องเพิ่มอีเมลจริงก่อนถอน
     * แม้ผ่าน KYC แล้ว — ทั้ง service (กัน POST ตรง), หน้าเว็บ (พาไปหน้าโปรไฟล์) และ API ของแอป
     */
    public function test_withdrawal_needs_a_real_email_even_after_kyc(): void
    {
        $user = $this->makeUser(email: 'lineoauth_U1234500001@thaiprompt.local');
        $user->forceFill(['role' => 'user'])->save(); // หน้าเว็บผ่าน middleware role:user
        [$wallet, $method] = $this->fundWallet($user, 500);

        try {
            app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);
            $this->fail('ต้องถอนไม่ได้จนกว่าจะมีอีเมลจริง');
        } catch (\Exception $e) {
            $this->assertSame(WithdrawalService::EMAIL_REQUIRED_MESSAGE, $e->getMessage());
        }
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'ไม่กันเงินออก');

        $this->withoutVite()->actingAs($user)->get('/user/wallet/withdraw')
            ->assertRedirect(route('user.profile'))
            ->assertSessionHas('warning', WithdrawalService::EMAIL_REQUIRED_MESSAGE);

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->getJson('/api/v1/wallet/withdraw/info')->assertOk()->assertJsonPath('data.email_ready', false);
        $this->withHeader('Idempotency-Key', 'email-gate-1')
            ->postJson('/api/v1/wallet/withdraw', ['amount' => 200, 'payment_method' => 'bank_transfer', 'payment_method_id' => $method->id, 'pin' => '000000'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_REQUIRED');

        // เพิ่มอีเมลจริงแล้ว → ผ่านด่านอีเมล ถอนได้ตามปกติ
        $user->forceFill(['email' => 'real.customer@example.com'])->save();
        $request = app(WithdrawalService::class)->createWithdrawalRequest($user->fresh(), 200, $method->id);
        $this->assertSame('pending', $request->status);
    }

    /**
     * ผ่าน KYC + มียอด → สร้างคำขอสำเร็จ และเงินถูกกันออกทันที
     */
    public function test_kyc_verified_user_can_request_withdrawal_and_balance_is_reserved(): void
    {
        $user = $this->makeUser();
        [$wallet, $method] = $this->fundWallet($user, 500);

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);

        $this->assertSame('pending', $request->status, 'ต้องรอแอดมินอนุมัติ (auto_approve_threshold=0)');
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance, 'เงินต้องถูกกันออกทันทีตอนขอถอน');
        $this->assertNotEmpty($request->request_id);
    }

    /**
     * กระเป๋าไม่มี PIN → ไม่ต้องกรอก PIN ก็ถอนได้ (ลูกค้าบอททุกคนอยู่กลุ่มนี้)
     */
    public function test_wallet_without_pin_needs_no_pin(): void
    {
        $user = $this->makeUser();
        [, $method] = $this->fundWallet($user, 500);

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 150, $method->id, null, null);

        $this->assertSame('pending', $request->status);
    }

    /**
     * กระเป๋าตั้ง PIN + กรอกถูก → ถอนได้ (บั๊กเดิม: ส่งค่าว่างเสมอ = ถอนไม่ได้)
     */
    public function test_wallet_with_pin_accepts_correct_pin(): void
    {
        $user = $this->makeUser();
        [, $method] = $this->fundWallet($user, 500, pin: '123456');

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 150, $method->id, null, '123456');

        $this->assertSame('pending', $request->status, 'PIN ถูกต้องต้องถอนได้ — เดิมพังเพราะ service ได้ค่าว่างเสมอ');
    }

    /**
     * กระเป๋าตั้ง PIN + กรอกผิด → ห้ามสร้างคำขอ เงินห้ามขยับ
     */
    public function test_wallet_with_pin_rejects_wrong_pin(): void
    {
        $user = $this->makeUser();
        [$wallet, $method] = $this->fundWallet($user, 500, pin: '123456');

        try {
            app(WithdrawalService::class)->createWithdrawalRequest($user, 150, $method->id, null, '000000');
            $this->fail('PIN ผิดต้อง throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('PIN', $e->getMessage());
        }

        $this->assertSame(0, WithdrawalRequest::count(), 'PIN ผิดห้ามมีคำขอเกิดขึ้น');
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'เงินห้ามขยับ');
    }

    /**
     * แอดมินปฏิเสธ → เงินคืนเข้ากระเป๋าเต็มจำนวน
     */
    public function test_rejecting_withdrawal_refunds_balance(): void
    {
        $user = $this->makeUser();
        [$wallet, $method] = $this->fundWallet($user, 500);
        $admin = User::create([
            'name' => 'แอดมิน',
            'email' => 'admin-test@example.com',
            'password' => bcrypt(str()->random(20)),
        ]);

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);

        $svc->rejectWithdrawal($request, $admin, 'ข้อมูลบัญชีไม่ถูกต้อง');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance, 'ปฏิเสธแล้วเงินต้องคืนเต็มจำนวน');
    }

    /**
     * 🔒 (2026-10-13) ผู้ใช้ยกเลิก (ได้เงินคืนแล้ว) ระหว่างที่แอดมินเปิดหน้าอนุมัติค้างไว้
     * → แอดมินกดอนุมัติด้วยโมเดลเก่า (ยังเห็น pending) ต้องถูกปฏิเสธ ไม่ใช่ทับเป็น approved
     *    (เดิมทับได้ → แอดมินโอนจริงอีกรอบ ผู้ใช้ได้เงิน 2 ทาง)
     */
    public function test_approve_with_stale_model_after_user_cancel_is_refused(): void
    {
        $user = $this->makeUser();
        [$wallet, $method] = $this->fundWallet($user, 500);
        $admin = User::create([
            'name' => 'แอดมิน',
            'email' => 'admin-test@example.com',
            'password' => bcrypt(str()->random(20)),
        ]);

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $adminView = WithdrawalRequest::findOrFail($request->id); // แอดมินโหลดไว้ตอนยัง pending

        $svc->cancelWithdrawal(WithdrawalRequest::findOrFail($request->id), $user);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);

        try {
            $svc->approveWithdrawal($adminView, $admin);
            $this->fail('อนุมัติคำขอที่ยกเลิกแล้วต้องไม่ผ่าน');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ไม่สามารถอนุมัติได้', $e->getMessage());
        }

        $this->assertSame('cancelled', $request->fresh()->status, 'สถานะยกเลิกต้องไม่ถูกทับเป็น approved');
    }

    /**
     * 🔒 (2026-10-13) แอดมินปฏิเสธไปแล้ว → ยืนยันโอนด้วยโมเดลเก่า (ยังเห็น approved) ต้องไม่ผ่าน
     */
    public function test_complete_with_stale_model_after_reject_is_refused(): void
    {
        $user = $this->makeUser();
        [, $method] = $this->fundWallet($user, 500);
        $admin = User::create([
            'name' => 'แอดมิน',
            'email' => 'admin-test@example.com',
            'password' => bcrypt(str()->random(20)),
        ]);

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $svc->approveWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin);
        $staleApproved = WithdrawalRequest::findOrFail($request->id);

        // ปิดคำขอด้วยสถานะอื่นระหว่างทาง (จำลองแอดมินอีกคน)
        WithdrawalRequest::whereKey($request->id)->update(['status' => 'rejected']);

        $this->expectException(\Exception::class);
        $svc->completeWithdrawal($staleApproved, $admin, null, 'โอนแล้ว');
    }

    /**
     * 🐛 (2026-10-29) สถิติหน้าประวัติถอนเงิน — แต่ละตัวต้องนับแยกกัน
     *    (เดิมต่อ scope ลง builder ตัวเดียว ตัวเลขหลังตัวแรกเป็น 0 หมด)
     */
    public function test_withdrawal_statistics_count_each_status_separately(): void
    {
        $user = $this->makeUser();
        [, $method] = $this->fundWallet($user, 1000);
        $admin = User::create([
            'name' => 'แอดมิน',
            'email' => 'admin-test@example.com',
            'password' => bcrypt(str()->random(20)),
        ]);

        $svc = app(WithdrawalService::class);
        $svc->createWithdrawalRequest($user, 100, $method->id);           // ค้าง pending
        $svc->createWithdrawalRequest($user, 150, $method->id);           // ค้าง pending
        $rejected = $svc->createWithdrawalRequest($user, 200, $method->id);
        $svc->rejectWithdrawal($rejected, $admin, 'ทดสอบ');

        $stats = $svc->getWithdrawalStatistics($user);

        $this->assertEquals(450.0, (float) $stats['total_requested']);
        $this->assertEquals(250.0, (float) $stats['total_pending']);
        $this->assertSame(2, $stats['count_pending']);
        $this->assertSame(1, $stats['count_rejected']);
        $this->assertSame(0, $stats['count_completed']);
    }
}
