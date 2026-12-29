<?php

namespace Tests\Feature\Wallet;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\Wallet\WithdrawalTaxQuote;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ฐานของเทสต์ภาษีตอนถอนเงิน (ต้องใช้ MySQL)
 *
 * ค่าตั้ง: ภาษีหลัก 3% · ไรเดอร์ 1.5% (ต่ำกว่าค่าจริง 3% เพื่อทดสอบส่วนที่แพลตฟอร์มออกให้) · ร้าน e-commerce 0% · เงินเติมเอง 3% · ไม่มีค่าธรรมเนียม · ถอนขั้นต่ำ 1 บาท
 */
abstract class WithdrawalTaxTestCase extends MoneyTestCase
{
    protected const PIN = '482913';

    /** กระเป๋าที่ตัวช่วยด้านล่างใช้ (null = ใบแรกของสมาชิก = ส่วนตัว) */
    protected ?string $walletType = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings([
            'tax_enabled' => '1', 'tax_percentage' => '3', 'tax_rate_rider' => '1.5', 'tax_rate_shop' => '0', 'tax_rate_own' => '3',
            'withdrawal_fee_type' => 'percentage', 'withdrawal_fee_amount' => '0', 'withdrawal_fee_min' => '0', 'withdrawal_fee_max' => '999999',
            'withdrawal_min_amount' => '1', 'withdrawal_max_amount' => '1000000', 'withdrawal_requires_approval' => '1',
        ]);
    }

    /**
     * @param  array<string, string>  $values
     */
    protected function settings(array $values): void
    {
        foreach ($values as $key => $value) {
            WalletSetting::updateOrCreate(['key' => $key], [
                'value' => $value,
                'type' => match (true) {
                    in_array($key, ['tax_enabled', 'withdrawal_requires_approval'], true) => 'boolean',
                    $key === 'withdrawal_fee_type' => 'string',
                    default => 'number',
                },
                'label' => $key,
                'group' => str_starts_with($key, 'tax_') ? 'tax' : 'withdrawal',
                'is_active' => true,
            ]);
        }
        Cache::flush();
    }

    /** สมาชิกพร้อมถอน: อีเมลจริง + KYC + บัญชีที่ยืนยันแล้ว (ตั้ง PIN เฉพาะเมื่อขอ) */
    protected function member(float $balance = 0, bool $withPin = false): User
    {
        $user = $this->makeUser('สมาชิกทดสอบ', $balance);

        return $this->readyToWithdraw($user, $withPin);
    }

    protected function readyToWithdraw(User $user, bool $withPin = false): User
    {
        $user->forceFill(['kyc_status' => 'approved', 'email' => 'tax.'.$user->id.'@example.com'])->save();
        if ($withPin) {
            $this->wallet($user)->forceFill(['pin_hash' => password_hash(self::PIN, PASSWORD_DEFAULT)])->save();
        }
        $user->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'สมาชิกทดสอบ',
            'account_number' => (string) random_int(1000000000, 9999999999), 'bank_name' => 'ธนาคารกสิกรไทย',
            'is_active' => true, 'is_default' => true,
        ])->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return $user->fresh();
    }

    protected function admin(): User
    {
        $admin = $this->makeUser('แอดมิน');
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    protected function wallet(User $user): Wallet
    {
        return Wallet::where('user_id', $user->id)
            ->when($this->walletType, fn ($q, $type) => $q->where('type', $type))
            ->orderBy('id')->firstOrFail();
    }

    protected function method(User $user): PaymentMethod
    {
        return $user->paymentMethods()->firstOrFail();
    }

    protected function credit(User $user, float $amount, ?string $ref, ?int $refId = 1, string $type = 'deposit', array $meta = []): WalletTransaction
    {
        return app(WalletService::class)->deposit($this->wallet($user), $amount, 'เงินเข้า', $ref, $refId, $meta, $type);
    }

    protected function debit(User $user, float $amount, ?string $ref, ?int $refId = 1, string $type = 'fee', array $meta = []): WalletTransaction
    {
        return app(WalletService::class)->deductForService($this->wallet($user), $amount, 'เงินออก', $ref, $refId, $meta, $type);
    }

    protected function quote(User $user, float $amount): WithdrawalTaxQuote
    {
        return app(WithdrawalTaxService::class)->quote($this->wallet($user), $amount);
    }

    /** ยอดในกระเป๋าแยกตามที่มา เฉพาะที่มีเงิน */
    protected function mix(User $user): array
    {
        $balances = app(WithdrawalTaxService::class)->sourceBalances($this->wallet($user));
        $this->assertEqualsWithDelta((float) $this->wallet($user)->balance, array_sum($balances), 0.001, 'ผลรวมทุกที่มาต้องเท่ายอดคงเหลือ');

        return array_filter($balances);
    }

    protected function withdrawRequest(User $user, float $amount, ?float $expectedNet = null): \App\Models\WithdrawalRequest
    {
        return app(WithdrawalService::class)->createWithdrawalRequest($user, $amount, $this->method($user)->id, null, null, $expectedNet);
    }
}
