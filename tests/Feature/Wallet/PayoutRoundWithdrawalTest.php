<?php

namespace Tests\Feature\Wallet;

use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\Wallet\PayoutRound;
use Illuminate\Support\Carbon;

/**
 * 📅 กติกาถอนเงิน (เจ้าของสั่ง 2026-12-25): รอบโอนตามกระเป๋า · ค่าธรรมเนียมเฉพาะกระเป๋าส่วนตัว · ย้ายข้ามกระเป๋าไม่ได้ · บัญชีแยกกระเป๋า
 */
class PayoutRoundWithdrawalTest extends WithdrawalTaxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->settings(['tax_rate_own' => '0', 'withdrawal_fee_type' => 'fixed', 'withdrawal_fee_amount' => '10', 'withdrawal_fee_free_below' => '1000', 'withdrawal_min_amount' => '100']);
    }

    public function test_rounds_follow_wallet_and_cutoff_is_midnight_before(): void
    {
        $next = fn (string $type, string $at) => PayoutRound::next($type, Carbon::parse($at, config('app.timezone')))->toDateString();

        $this->assertSame('2027-01-15', $next(Wallet::TYPE_PERSONAL, '2027-01-14 23:59'));
        $this->assertSame('2027-01-30', $next(Wallet::TYPE_PERSONAL, '2027-01-15 00:00'));
        $this->assertSame('2027-02-15', $next(Wallet::TYPE_PERSONAL, '2027-01-30 08:00'));
        $this->assertSame('2027-02-28', $next(Wallet::TYPE_PERSONAL, '2027-02-20'));
        // 2027-01-01 = วันศุกร์
        $this->assertSame('2027-01-08', $next(Wallet::TYPE_RIDER, '2027-01-01 09:00'));
        $this->assertSame('2027-01-02', $next(Wallet::TYPE_MARKET, '2027-01-01 09:00'));
        $this->assertSame('2027-01-02', $next(Wallet::TYPE_SHOP, '2027-01-01 09:00'));
        $this->assertSame('2027-01-03', $next(Wallet::TYPE_SHOP, '2027-01-02'));
        $this->assertSame('2027-01-05', $next(Wallet::TYPE_SHOP, '2027-01-03'));
    }

    public function test_personal_fee_is_flat_from_1000_and_counts_the_whole_round_once(): void
    {
        $this->travelTo(Carbon::parse('2027-01-04 10:00', config('app.timezone')));
        $user = $this->member(5000);

        $first = $this->withdrawRequest($user, 600);
        $this->assertSame(0.0, (float) $first->fee);
        $this->assertSame('2027-01-15', $first->payout_date->toDateString());

        $second = $this->withdrawRequest($user, 600);
        $third = $this->withdrawRequest($user, 1500);
        $this->assertSame(10.0, (float) WithdrawalRequest::whereIn('id', [$first->id, $second->id, $third->id])->sum('fee'), 'ทั้งรอบคิดค่าธรรมเนียมครั้งเดียว');

        // รอบใหม่นับใหม่
        $this->travelTo(Carbon::parse('2027-01-16 10:00', config('app.timezone')));
        $this->assertSame(0.0, (float) $this->withdrawRequest($user, 900)->fee);
    }

    public function test_shop_and_rider_wallets_have_no_fee_and_use_their_own_account(): void
    {
        $user = $this->member();
        $wallets = app(WalletService::class);
        $shop = $wallets->getOrCreateShopWallet($user);
        $wallets->deposit($shop, 5000, 'เงินเข้า', null, null, [], 'deposit');

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 2000, $this->method($user)->id, null, null, null, Wallet::TYPE_SHOP);
        $this->assertSame(0.0, (float) $request->fee);
        $this->assertSame(Wallet::TYPE_SHOP, $request->wallet->type);

        // บัญชีที่ตั้งไว้ให้กระเป๋าส่วนตัวใบเดียว ใช้ถอนกระเป๋าร้านไม่ได้
        $this->method($user)->forceFill(['wallet_types' => [Wallet::TYPE_PERSONAL]])->save();
        $this->expectException(\Exception::class);
        app(WithdrawalService::class)->createWithdrawalRequest($user, 1000, $this->method($user)->id, null, null, null, Wallet::TYPE_SHOP);
    }
}
