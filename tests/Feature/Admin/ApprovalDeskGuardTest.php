<?php

namespace Tests\Feature\Admin;

use App\Models\CryptoCurrency;
use App\Models\CryptoWallet;
use App\Models\CryptoWithdrawalRequest;
use App\Models\User;
use App\Models\WalletDebt;
use App\Models\WithdrawalRequest;
use App\Services\Crypto\WithdrawalProcessingService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * โต๊ะอนุมัติเงิน: ปุ่มต้องตรงกับกฎฝั่งเซิร์ฟเวอร์ และห้ามแจ้งสำเร็จเมื่อส่งไม่สำเร็จ
 */
class ApprovalDeskGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        // ต้องมีสิทธิ์อนุมัติจริง ไม่งั้นทุกคำขอ error ที่ด่านสิทธิ์ แล้วเทสต์ผ่านโดยไม่ได้ตรวจกฎ
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    private function withdrawal(User $user, bool $verified = true): WithdrawalRequest
    {
        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ทดสอบ',
            'account_number' => '1234567890', 'bank_name' => 'กสิกรไทย', 'is_active' => true,
        ]);
        $method->forceFill(['is_verified' => $verified, 'verification_status' => $verified ? 'verified' : 'pending'])->save();

        return WithdrawalRequest::forceCreate([
            'user_id' => $user->id,
            'wallet_id' => app(WalletService::class)->getOrCreateWallet($user)->id,
            'request_id' => 'WD-DESK-'.$user->id,
            'amount' => 500,
            'fee' => 10,
            'net_amount' => 490,
            'payment_method_id' => $method->id,
            'payment_type' => 'bank_transfer',
            'payment_details' => ['type' => 'bank_transfer', 'account_number' => '123-456-7890', 'bank_name' => 'กสิกรไทย'],
            'status' => 'pending',
        ]);
    }

    private function cryptoWithdrawal(string $status): CryptoWithdrawalRequest
    {
        $user = User::factory()->create();
        $coin = CryptoCurrency::firstOrCreate(['code' => 'QAC'], [
            'name' => 'QAC', 'symbol' => 'QAC', 'network' => 'qac', 'decimals' => 18, 'is_active' => true,
        ]);
        $wallet = CryptoWallet::create(['user_id' => $user->id, 'currency_id' => $coin->id, 'wallet_type' => 'custodial', 'balance' => '1', 'status' => 'active']);

        return CryptoWithdrawalRequest::create([
            'user_id' => $user->id, 'crypto_wallet_id' => $wallet->id, 'crypto_currency_id' => $coin->id,
            'request_id' => 'CW-'.$user->id, 'to_address' => '0x'.str_repeat('a', 40), 'network' => 'qac',
            'amount' => '5', 'network_fee' => '0', 'platform_fee' => '0', 'total_fee' => '0', 'net_amount' => '5', 'status' => $status,
        ]);
    }

    /** ปุ่มอนุมัติของคำขอนี้ถูกปิดอยู่ไหม (อ่านจาก HTML จริง) */
    private function approveDisabled(string $html, WithdrawalRequest $w): bool
    {
        $form = strstr($html, 'action="'.route('admin.withdrawals.approve', $w->id).'"');
        $this->assertNotFalse($form, 'ไม่พบฟอร์มอนุมัติ');
        preg_match('/<button type="submit"[^>]*>/', $form, $m);

        return (bool) preg_match('/\sdisabled\b/', $m[0]);
    }

    public function test_queue_disables_approval_only_where_the_server_refuses_it(): void
    {
        $normal = $this->withdrawal(User::factory()->create());
        $own = $this->withdrawal($this->admin);
        $debtor = User::factory()->create();
        $indebted = $this->withdrawal($debtor);
        WalletDebt::create([
            'user_id' => $debtor->id, 'original_amount' => 200, 'remaining_amount' => 200,
            'source_type' => 'manual', 'source_id' => 1, 'reason' => 'ทดสอบ', 'status' => 'active',
        ]);

        $unverified = $this->withdrawal(User::factory()->create(), verified: false);
        // บัญชีถูกแก้แล้วยืนยันใหม่หลังยื่น: เงินจะโอนไปเลขเดิมที่ไม่ได้ยืนยันอยู่แล้ว
        $changed = $this->withdrawal(User::factory()->create());
        $changed->paymentMethod->update(['account_number' => '9999999999']);
        $changed->paymentMethod->forceFill(['is_verified' => true, 'verification_status' => 'verified'])->save();
        $noAccount = $this->withdrawal(User::factory()->create());
        $noAccount->paymentMethod->delete();

        $html = $this->actingAs($this->admin)->get(route('admin.withdrawals.pending'))->assertOk()
            ->assertSee('บัญชีรับเงินยังไม่ยืนยัน')->assertSee('ผู้ใช้มียอดค้างชำระ')->assertSee('เป็นคำขอของคุณเอง')->getContent();

        $this->assertFalse($this->approveDisabled($html, $normal));
        $this->assertTrue($this->approveDisabled($html, $own));
        foreach ([$indebted, $unverified, $changed, $noAccount] as $w) {
            $this->assertTrue($this->approveDisabled($html, $w), $w->request_id);
        }
        $this->assertTrue($this->approveDisabled($this->get(route('admin.withdrawals.show', $unverified->id))->assertOk()->getContent(), $unverified));

        // กฎจริงอยู่ฝั่งเซิร์ฟเวอร์: ยิงตรงก็ต้องไม่ผ่าน
        foreach ([
            [$own, 'ของตัวเอง'], [$indebted, 'ค้างชำระ'], [$unverified, 'ยังไม่ยืนยัน'], [$changed, 'ถูกแก้หลังยื่นคำขอ'], [$noAccount, 'ไม่พบบัญชีรับเงิน'],
        ] as [$w, $why]) {
            $this->post(route('admin.withdrawals.approve', $w->id))->assertSessionHas('error', fn ($m) => str_contains($m, $why));
            $this->assertSame('pending', $w->fresh()->status);
        }
        $this->post(route('admin.withdrawals.approve', $normal->id))->assertSessionHas('success');
        $this->assertSame('approved', $normal->fresh()->status);
    }

    /** ปิดสวิตช์บังคับตอนยื่นไว้ ก็ยังอนุมัติไม่ได้ ทั้งกดทีละหลายรายการและผ่าน API ของแอปแอดมิน */
    public function test_unverified_account_is_refused_in_bulk_and_through_the_admin_api_even_with_the_switch_off(): void
    {
        \App\Models\WalletSetting::updateOrCreate(
            ['key' => \App\Services\PayoutAccountVerificationService::SETTING_KEY],
            ['group' => 'general', 'value' => '0', 'type' => 'boolean', 'label' => 'ทดสอบ', 'is_active' => true]
        );
        \Illuminate\Support\Facades\Cache::forget('wallet_settings');
        $good = $this->withdrawal(User::factory()->create());
        $bad = $this->withdrawal(User::factory()->create(), verified: false);

        $this->actingAs($this->admin)->post(route('admin.withdrawals.batch-approve'), ['withdrawal_ids' => [$good->id, $bad->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, $bad->request_id) && str_contains($m, 'ยังไม่ยืนยัน'));
        $this->assertSame('approved', $good->fresh()->status);
        $this->assertSame('pending', $bad->fresh()->status);

        \Laravel\Sanctum\Sanctum::actingAs($this->admin, ['admin']);
        $this->postJson("/api/admin/finance/withdrawals/{$bad->id}/approve")->assertJsonPath('success', false);
        $this->assertSame('pending', $bad->fresh()->status);

        // ยืนยันบัญชีแล้วจึงอนุมัติได้
        $bad->paymentMethod->forceFill(['is_verified' => true, 'verification_status' => 'verified'])->save();
        $this->actingAs($this->admin)->post(route('admin.withdrawals.approve', $bad->id))->assertSessionHas('success');
        $this->assertSame('approved', $bad->fresh()->status);
    }

    public function test_crypto_approval_stops_when_balance_is_short(): void
    {
        $w = $this->cryptoWithdrawal('pending');
        $this->mock(WithdrawalProcessingService::class, function ($mock) {
            $mock->shouldReceive('approveWithdrawal')->once()->andReturnFalse();
            $mock->shouldNotReceive('executeWithdrawal');
        });

        $this->actingAs($this->admin)->post(route('admin.crypto.withdrawals.approve', $w->id))
            ->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_crypto_rejection_refuses_rows_already_sent_and_keeps_the_reason(): void
    {
        $sent = $this->cryptoWithdrawal('completed');
        $this->actingAs($this->admin)->post(route('admin.crypto.withdrawals.reject', $sent->id), ['reason' => 'ลอง'])
            ->assertSessionHas('error');
        $this->assertSame('completed', $sent->fresh()->status);

        $waiting = $this->cryptoWithdrawal('pending');
        $this->post(route('admin.crypto.withdrawals.reject', $waiting->id), ['reason' => 'ที่อยู่ไม่ถูกต้อง'])->assertSessionHas('success');
        $waiting->refresh();
        $this->assertSame('rejected', $waiting->status);
        $this->assertSame('ที่อยู่ไม่ถูกต้อง', $waiting->rejection_reason);
        $this->assertSame($this->admin->id, (int) $waiting->rejected_by);
    }
}
