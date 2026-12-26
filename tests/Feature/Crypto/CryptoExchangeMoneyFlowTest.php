<?php

namespace Tests\Feature\Crypto;

use App\Models\CryptoAddress;
use App\Models\CryptoCurrency;
use App\Models\CryptoExchangeRate;
use App\Models\CryptoExchangeTransaction;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Pos\PosCurrentStaffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * เส้นทางเงินของการซื้อ/ขายเหรียญด้วยเงินบาท — เงินกับเหรียญต้องขยับคู่กันเสมอ
 */
class CryptoExchangeMoneyFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $thb;

    private CryptoWallet $coins;

    private CryptoCurrency $btc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->user = User::factory()->create(['role' => 'user', 'kyc_status' => 'approved']);
        $this->thb = Wallet::updateOrCreate(
            ['user_id' => $this->user->id],
            ['balance' => 5000, 'currency' => 'THB', 'status' => 'active', 'total_income' => 0, 'total_expense' => 0]
        );
        $this->thb->setPIN('246810');

        $this->btc = CryptoCurrency::forceCreate([
            'code' => 'BTC', 'name' => 'Bitcoin', 'symbol' => 'BTC', 'network' => 'bitcoin',
            'min_deposit' => 0.0001, 'min_withdrawal' => 0.0001, 'withdrawal_fee' => 0.0005,
            'min_exchange_amount' => 100, 'exchange_fee_percentage' => 1,
            'is_active' => true, 'deposit_enabled' => true, 'withdrawal_enabled' => true, 'exchange_enabled' => true,
        ]);
        CryptoExchangeRate::forceCreate([
            'crypto_currency_id' => $this->btc->id, 'rate_thb' => 1000000,
            'buy_rate_thb' => 1010000, 'sell_rate_thb' => 990000, 'source' => 'manual',
            'valid_from' => now()->subMinute(), 'valid_until' => now()->addDay(),
        ]);

        // กระเป๋าหลัก (master) ที่สมาชิกสร้างเองไม่มีแถวยอดเหรียญ
        $this->coins = CryptoWallet::forceCreate([
            'user_id' => $this->user->id, 'wallet_type' => 'custodial', 'is_master_wallet' => true,
            'name' => 'กระเป๋าหลัก', 'status' => 'active', 'is_default' => true, 'pin_hash' => Hash::make('135790'),
        ]);
    }

    private function buy(array $data = [])
    {
        return $this->actingAs($this->user->fresh())
            ->from(route('user.crypto-wallet.exchange'))
            ->post(route('user.crypto-wallet.exchange.buy'), $data + [
                'currency_code' => 'BTC', 'thb_amount' => '1000', 'pin' => '246810', 'accept_terms' => '1',
            ]);
    }

    private function sell(array $data = [])
    {
        return $this->actingAs($this->user->fresh())
            ->from(route('user.crypto-wallet.exchange'))
            ->post(route('user.crypto-wallet.exchange.sell'), $data + [
                'currency_code' => 'BTC', 'crypto_amount' => '0.01', 'pin' => '135790', 'accept_terms' => '1',
            ]);
    }

    private function hold(string $balance, ?CryptoWallet $wallet = null): CryptoAddress
    {
        return CryptoAddress::forceCreate([
            'crypto_wallet_id' => ($wallet ?? $this->coins)->id, 'crypto_currency_id' => $this->btc->id,
            'address' => 'T'.bin2hex(random_bytes(12)), 'network' => 'bitcoin', 'balance' => $balance, 'is_active' => true,
        ]);
    }

    private function coinBalance(): string
    {
        return bcadd((string) CryptoAddress::where('crypto_wallet_id', $this->coins->id)->sum('balance'), '0', 8);
    }

    private function assertNothingMoved(float $thb = 5000, string $coins = '0.00000000'): void
    {
        $this->assertSame($thb, (float) $this->thb->fresh()->balance);
        $this->assertSame($coins, $this->coinBalance());
        $this->assertSame(0, CryptoExchangeTransaction::count());
        $this->assertSame(0, CryptoTransaction::count());
        $this->assertSame(0, WalletTransaction::where('wallet_id', $this->thb->id)->count());
    }

    public function test_buying_takes_baht_and_credits_coins_even_without_a_balance_row(): void
    {
        $this->buy()->assertRedirect(route('user.crypto-wallet.exchange.history'))->assertSessionHas('success');

        $this->assertSame(4000.0, (float) $this->thb->fresh()->balance);
        // 1000 ÷ 1,010,000 = 0.000990099… ปัดลง 8 ตำแหน่ง
        $this->assertSame('0.00099009', $this->coinBalance());

        $exchange = CryptoExchangeTransaction::sole();
        $this->assertSame('completed', $exchange->status);

        $walletTx = WalletTransaction::where('wallet_id', $this->thb->id)->sole();
        $this->assertSame('withdrawal', $walletTx->type);
        $this->assertSame('exchange_buy', $walletTx->reference_type);
        $this->assertSame($exchange->id, (int) $walletTx->reference_id);
        $this->assertSame('ซื้อเหรียญ BTC', $walletTx->description);
        $this->assertSame($walletTx->id, (int) $exchange->wallet_transaction_id);
        $this->assertSame($walletTx->id, (int) CryptoTransaction::sole()->wallet_transaction_id);

        // แถวยอดที่ระบบสร้างให้ ห้ามถูกแสดงเป็นที่อยู่รับฝากเหรียญ
        $this->assertFalse(CryptoAddress::sole()->canReceive());
    }

    public function test_buying_again_adds_to_the_same_balance_row(): void
    {
        $this->hold('0.5');
        $this->buy();
        $this->buy(['thb_amount' => '2000']);

        $this->assertSame(1, CryptoAddress::count());
        $this->assertSame('0.50297028', $this->coinBalance());
        $this->assertSame(2000.0, (float) $this->thb->fresh()->balance);
    }

    public function test_sending_the_same_order_twice_charges_once(): void
    {
        $this->buy()->assertSessionHas('success');
        $this->buy()->assertSessionHas('error', 'รายการนี้เพิ่งทำสำเร็จไปแล้ว ดูได้ที่ประวัติการแลกเปลี่ยน');

        $this->assertSame(4000.0, (float) $this->thb->fresh()->balance);
        $this->assertSame(1, CryptoExchangeTransaction::count());

        $this->travel(11)->seconds();
        $this->buy()->assertSessionHas('success');
        $this->assertSame(3000.0, (float) $this->thb->fresh()->balance);
    }

    public function test_wrong_baht_pin_is_counted_and_locks_the_wallet(): void
    {
        for ($i = 1; $i <= Wallet::MAX_PIN_ATTEMPTS; $i++) {
            $this->buy(['pin' => '999999'])->assertSessionHas('error');
            $this->assertSame($i, (int) $this->thb->fresh()->failed_attempts);
        }

        // ล็อกแล้ว PIN ถูกก็ใช้ไม่ได้
        $this->buy();
        $this->assertStringContainsString('ล็อกชั่วคราว', session('error'));
        $this->assertNothingMoved();
    }

    public function test_wrong_coin_pin_is_counted_and_locks_the_wallet(): void
    {
        $this->hold('1');
        for ($i = 1; $i <= 5; $i++) {
            $this->sell(['pin' => '999999'])->assertSessionHas('error', 'PIN กระเป๋าคริปโตไม่ถูกต้อง');
            $this->assertSame($i, (int) $this->coins->fresh()->failed_attempts);
        }

        $this->assertSame('locked', $this->coins->fresh()->status);
        $this->assertNothingMoved(coins: '1.00000000');
    }

    public function test_buying_needs_a_baht_pin_that_is_set_and_usable(): void
    {
        $this->thb->forceFill(['pin_hash' => null])->save();
        $this->buy()->assertSessionHas('error', 'กรุณาตั้ง PIN กระเป๋าเงินบาทก่อนซื้อเหรียญ');

        // PIN แรกที่เพิ่งตั้งบนเว็บต้องรอเหมือนตอนโอนเงิน
        $this->thb->setPIN('246810');
        app(PosCurrentStaffService::class)->rememberWebPin($this->thb);
        $this->buy();
        $this->assertStringContainsString('PIN ที่เพิ่งตั้งใช้โอนเงินได้ตั้งแต่', session('error'));
        $this->assertNothingMoved();
    }

    public function test_not_enough_baht_and_below_minimum_are_refused_in_thai(): void
    {
        $this->buy(['thb_amount' => '6000'])->assertSessionHas('error', 'ยอดเงินบาทในกระเป๋าไม่เพียงพอ');

        $this->btc->update(['min_exchange_amount' => 500]);
        $this->buy(['thb_amount' => '499'])->assertSessionHas('error', 'ยอดแลกเปลี่ยนขั้นต่ำ 500.00 บาท');
        $this->assertNothingMoved();
    }

    public function test_closed_coin_and_external_wallet_cannot_be_used(): void
    {
        $this->btc->update(['exchange_enabled' => false]);
        $this->buy()->assertSessionHas('error', 'เหรียญนี้ยังไม่เปิดให้แลกเปลี่ยน');

        $this->btc->update(['exchange_enabled' => true]);
        $this->coins->forceFill(['wallet_type' => 'external'])->save();
        $this->hold('1');
        $message = 'กระเป๋านี้ใช้แลกเปลี่ยนไม่ได้ กรุณาตั้งกระเป๋าในระบบเป็นกระเป๋าหลัก';
        $this->buy()->assertSessionHas('error', $message);
        $this->sell()->assertSessionHas('error', $message);
        $this->assertNothingMoved(coins: '1.00000000');
    }

    public function test_failure_halfway_returns_everything_and_hides_the_technical_error(): void
    {
        CryptoTransaction::creating(function () {
            throw new \TypeError('internal detail');
        });

        $this->buy()->assertSessionHas('error', 'ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        $this->assertNothingMoved();
    }

    public function test_selling_moves_coins_out_and_baht_in(): void
    {
        $this->hold('0.004');
        $this->hold('0.02');

        $this->sell()->assertRedirect(route('user.crypto-wallet.exchange.history'))->assertSessionHas('success');

        // 0.01 × 990,000 = 9,900 หัก 1% = 9,801
        $this->assertSame(14801.0, (float) $this->thb->fresh()->balance);
        $this->assertSame('0.01400000', $this->coinBalance());
        $this->assertSame(0, CryptoAddress::where('balance', '<', 0)->count());

        $walletTx = WalletTransaction::where('wallet_id', $this->thb->id)->sole();
        $this->assertSame('deposit', $walletTx->type);
        $this->assertSame('exchange_sell', $walletTx->reference_type);
        $this->assertSame(CryptoExchangeTransaction::sole()->id, (int) $walletTx->reference_id);
    }

    public function test_selling_more_than_held_is_refused(): void
    {
        $this->hold('0.00999999');
        $this->sell()->assertSessionHas('error', 'ยอดเหรียญในกระเป๋าไม่เพียงพอ');
        $this->assertNothingMoved(coins: '0.00999999');
    }

    public function test_everything_bought_can_be_sold_back_using_the_number_shown(): void
    {
        $this->buy(['thb_amount' => '3333.33']);
        $shown = number_format((float) $this->coinBalance(), 8, '.', '');

        $this->sell(['crypto_amount' => $shown])->assertSessionHas('success');
        $this->assertSame('0.00000000', $this->coinBalance());
        $this->assertLessThan(5000.0, (float) $this->thb->fresh()->balance);
    }
}
