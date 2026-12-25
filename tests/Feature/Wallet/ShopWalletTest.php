<?php

namespace Tests\Feature\Wallet;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\WalletService;
use App\Services\WithdrawalService;

/**
 * แยกกระเป๋าร้านออกจากกระเป๋าส่วนตัว (2026-12-25)
 */
class ShopWalletTest extends WithdrawalTaxTestCase
{
    private function shopSale(User $user, Wallet $wallet, float $amount): void
    {
        app(WalletService::class)->deposit($wallet, $amount, 'ยอดขาย', 'EarningsLedger', 1);
    }

    private function balances(User $user): array
    {
        return [
            round((float) Wallet::personal()->where('user_id', $user->id)->value('balance'), 2),
            app(WalletService::class)->shopBalance($user->id),
        ];
    }

    public function test_old_shop_sales_move_to_the_shop_wallet_once(): void
    {
        $user = $this->member();
        $this->shopSale($user, $this->wallet($user), 300);
        $this->credit($user, 50, 'topup');

        $service = app(WalletService::class);
        $this->assertSame(300.0, $service->splitShopMoney($user));
        $this->assertSame([50.0, 300.0], $this->balances($user));

        $this->assertSame(0.0, $service->splitShopMoney($user), 'ทำซ้ำต้องไม่ย้ายซ้ำ');
        $this->assertSame([50.0, 300.0], $this->balances($user));
        $this->assertSame(2, WalletTransaction::where('user_id', $user->id)->where('reference_type', WalletIncomeSource::OWN_TRANSFER)->count());
    }

    public function test_moving_shop_money_keeps_the_zero_tax_rate(): void
    {
        $user = $this->member();
        $this->shopSale($user, app(WalletService::class)->getOrCreateShopWallet($user), 200);

        app(WalletService::class)->moveBetweenOwnWallets($user, Wallet::TYPE_PERSONAL, 200);

        $this->assertSame([200.0, 0.0], $this->balances($user));
        $this->assertSame(0.0, (float) app(WithdrawalService::class)->amounts($user->fresh(), 200)['tax']);
    }

    public function test_web_move_checks_pin_and_balance(): void
    {
        $user = $this->member(100, true);

        $this->actingAs($user)->post(route('user.wallet.move'), ['to' => 'shop', 'move_amount' => 40, 'move_pin' => '000000'])
            ->assertSessionHas('error');
        $this->assertSame([100.0, 0.0], $this->balances($user));

        $this->travel(6)->seconds();
        $this->actingAs($user)->post(route('user.wallet.move'), ['to' => 'shop', 'move_amount' => 40, 'move_pin' => self::PIN])
            ->assertSessionHas('success');
        $this->assertSame([60.0, 40.0], $this->balances($user));

        $this->travel(6)->seconds();
        $this->actingAs($user)->post(route('user.wallet.move'), ['to' => 'personal', 'move_amount' => 41, 'move_pin' => self::PIN])
            ->assertSessionHas('error');
        $this->assertSame([60.0, 40.0], $this->balances($user));

        $this->actingAs($user)->get(route('user.wallet.index'))->assertOk()->assertSee('กระเป๋าร้าน e-commerce');
    }

    public function test_member_can_withdraw_from_the_shop_wallet_only(): void
    {
        $user = $this->member(500);
        $this->shopSale($user, app(WalletService::class)->getOrCreateShopWallet($user), 200);

        $this->actingAs($user)->get(route('user.wallet.withdraw', ['wallet' => 'shop']))->assertOk()->assertSee('ถอนเงินจากกระเป๋าร้าน e-commerce');
        $this->actingAs($user)->post(route('user.wallet.withdraw.submit'), [
            'wallet' => 'shop', 'amount' => 150, 'payment_method_id' => $user->paymentMethods()->first()->id,
        ])->assertRedirect(route('user.wallet.withdrawals'));

        $this->assertSame(500.0, $this->balances($user)[0], 'กระเป๋าส่วนตัวต้องไม่ถูกแตะ');
        $this->assertSame('กระเป๋าร้าน e-commerce', $user->withdrawalRequests()->latest('id')->first()?->wallet_label);
    }

    public function test_market_sales_move_from_the_shared_shop_wallet_to_the_market_wallet_once(): void
    {
        $user = $this->member(20);
        $service = app(WalletService::class);
        $shop = $service->getOrCreateShopWallet($user);
        $this->shopSale($user, $shop, 200);
        $service->deposit($shop->fresh(), 80, 'ยอดขายตลาด', 'fresh_market_payout', 1);

        $this->assertSame(80.0, $service->splitMarketMoney($user));
        $this->assertSame(0.0, $service->splitMarketMoney($user), 'ทำซ้ำต้องไม่ย้ายซ้ำ');
        $this->assertSame([20.0, 200.0], $this->balances($user));
        $this->assertSame(80.0, $service->marketBalance($user->id));

        // การ์ดครบสามใบ ยอดตรงแต่ละใบ และเว็บแสดงชื่อแยกกัน
        $this->assertSame(['personal' => 20.0, 'market' => 80.0, 'shop' => 200.0], array_column($service->ownWalletCards($user), 'balance', 'type'));
        $this->actingAs($user)->get(route('user.wallet.index'))->assertOk()
            ->assertSeeInOrder(['กระเป๋าส่วนตัว', 'กระเป๋าร้านตลาดไทยพร้อม', 'กระเป๋าร้าน e-commerce']);
        $this->actingAs($user)->get(route('user.wallet.withdraw', ['wallet' => 'market']))->assertOk()->assertSee('ถอนเงินจากกระเป๋าร้านตลาดไทยพร้อม');

        // ภาษีตามที่มาเดิม: ตลาดหัก e-commerce ที่คิด VAT แล้วไม่หัก
        $this->assertGreaterThan(0, app(WithdrawalService::class)->amounts($user, 80, Wallet::TYPE_MARKET)['tax']);
        $this->assertSame(0.0, (float) app(WithdrawalService::class)->amounts($user, 200, Wallet::TYPE_SHOP)['tax']);

        $this->actingAs($user)->post(route('user.wallet.move'), ['from' => 'market', 'to' => 'market', 'move_amount' => 10])->assertSessionHas('error');
        $this->travel(6)->seconds();
        $this->actingAs($user)->post(route('user.wallet.move'), ['from' => 'market', 'to' => 'personal', 'move_amount' => 30])->assertSessionHas('success');
        $this->assertSame([50.0, 200.0], $this->balances($user));
        $this->assertSame(50.0, $service->marketBalance($user->id));
    }

    public function test_suspended_shop_wallet_stays_suspended_after_the_split(): void
    {
        $user = $this->member();
        $service = app(WalletService::class);
        $shop = $service->getOrCreateShopWallet($user);
        $service->deposit($shop, 80, 'ยอดขายตลาด', 'fresh_market_payout', 1);
        $shop->fresh()->update(['status' => 'suspended']);

        $service->splitMarketMoney($user);
        $this->assertSame('suspended', Wallet::market()->where('user_id', $user->id)->value('status'));
    }

    public function test_member_without_a_shop_sees_one_wallet(): void
    {
        $user = $this->member(20);

        $this->assertCount(1, app(WalletService::class)->ownWalletCards($user));
        $this->actingAs($user)->get(route('user.wallet.index'))->assertOk()->assertDontSee('กระเป๋าแยกตามร้าน');
    }

    public function test_cart_page_says_orders_are_separate(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get(route('cart.index'))->assertOk()->assertSee('สั่งรวมกันไม่ได้');
        $this->actingAs($user)->get(route('taladsod.cart'))->assertOk()->assertSee('สั่งรวมกันไม่ได้');
    }
}
