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
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function withdrawal(User $user): WithdrawalRequest
    {
        return WithdrawalRequest::forceCreate([
            'user_id' => $user->id,
            'wallet_id' => app(WalletService::class)->getOrCreateWallet($user)->id,
            'request_id' => 'WD-DESK-'.$user->id,
            'amount' => 500,
            'fee' => 10,
            'net_amount' => 490,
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

        $html = $this->actingAs($this->admin)->get(route('admin.withdrawals.pending'))->assertOk()
            ->assertSee('ผู้ใช้มียอดค้างชำระ')->assertSee('เป็นคำขอของคุณเอง')->getContent();

        $this->assertFalse($this->approveDisabled($html, $normal));
        $this->assertTrue($this->approveDisabled($html, $own));
        $this->assertTrue($this->approveDisabled($html, $indebted));

        // กฎจริงอยู่ฝั่งเซิร์ฟเวอร์: ยิงตรงก็ต้องไม่ผ่าน
        foreach ([$own, $indebted] as $w) {
            $this->post(route('admin.withdrawals.approve', $w->id))->assertSessionHas('error');
            $this->assertSame('pending', $w->fresh()->status);
        }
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
