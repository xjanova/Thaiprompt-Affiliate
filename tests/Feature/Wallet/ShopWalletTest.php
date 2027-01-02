<?php

namespace Tests\Feature\Wallet;

use App\Models\PlatformTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\OwnWalletTransferService;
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

    public function test_own_wallet_moves_into_the_personal_wallet_with_the_cash_withdrawal_fee(): void
    {
        // ค่าถอนเงินสดตามที่ใช้จริง: ต่ำกว่า 1,000 ฟรี ตั้งแต่ 1,000 คิด 10 บาท
        $this->settings(['withdrawal_fee_type' => 'fixed', 'withdrawal_fee_amount' => 10, 'withdrawal_fee_free_below' => 1000]);
        $user = $this->member(100);
        $service = app(WalletService::class);
        $moves = app(OwnWalletTransferService::class);
        $this->shopSale($user, $service->getOrCreateShopWallet($user), 2000);
        $service->deposit($service->getOrCreateMarketWallet($user), 500, 'ยอดขายตลาด', 'fresh_market_payout', 1);

        $this->actingAs($user)->get(route('user.wallet.index', ['move' => 'shop']))->assertOk()
            ->assertSee('ย้ายเข้าส่วนตัว')->assertSee('id="own-move"', false);

        // ต่ำกว่า 1,000 ฟรี
        $this->getJson(route('user.wallet.move.preview', ['move_from' => 'shop', 'move_amount' => 800]))
            ->assertOk()->assertJsonPath('data.fee', 0)->assertJsonPath('data.can_submit', true);
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 800, 'move_expected_net' => 800])
            ->assertRedirect(route('user.wallet.index'))->assertSessionHas('success');
        $this->assertSame([900.0, 1200.0], $this->balances($user));

        // กดซ้ำทันทีไม่ย้ายรอบสอง
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 800, 'move_expected_net' => 800])->assertSessionHas('error');
        $this->assertSame([900.0, 1200.0], $this->balances($user));

        // ยอดรวมทั้งรอบถึง 1,000 แล้ว แม้มาจากคนละกระเป๋า → 10 บาท หักจากยอดที่ย้าย
        $this->assertSame(10.0, $moves->preview($user, 'market', 300)['fee']);
        try {
            $moves->transfer($user, 'market', 300, null, 300);
            $this->fail('ยอดที่เห็นไม่ตรงต้องไม่ย้าย');
        } catch (\DomainException) {
            $this->assertSame(500.0, $service->marketBalance($user->id));
        }
        $this->assertSame(290.0, $moves->transfer($user, 'market', 300, null, 290)['net_amount']);
        $this->assertSame([1190.0, 1200.0], $this->balances($user));
        $this->assertSame(200.0, $service->marketBalance($user->id));
        $this->assertSame(1, WalletTransaction::where('user_id', $user->id)->where('reference_type', OwnWalletTransferService::FEE_REFERENCE)->count());
        $this->assertSame(1, PlatformTransaction::where('sub_type', 'wallet_transfer_fee')->where('amount', 10)->count(), 'ค่าธรรมเนียมต้องเข้ากระเป๋าแพลตฟอร์ม');

        // เก็บแล้วครั้งเดียวต่อรอบ
        $this->assertSame(0.0, $moves->transfer($user, 'shop', 1200, null, 1200)['fee']);

        // ภาษีตามที่มาเดิมหลังย้าย: ขายตลาดยังถูกหักตอนถอน
        $this->assertGreaterThan(0, app(WithdrawalService::class)->amounts($user, 2390)['tax']);
    }

    public function test_own_wallet_move_is_one_way_needs_pin_and_stays_closed_in_old_apps(): void
    {
        $user = $this->member(100, true);
        $this->shopSale($user, app(WalletService::class)->getOrCreateShopWallet($user), 200);

        $this->actingAs($user)->post(route('user.wallet.move'), ['move_from' => 'personal', 'move_amount' => 40, 'move_expected_net' => 40])
            ->assertSessionHasErrors('move_from');
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 40, 'move_expected_net' => 40, 'move_pin' => '000001'])
            ->assertSessionHas('error');
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 900, 'move_expected_net' => 900, 'move_pin' => self::PIN])
            ->assertSessionHas('error');
        $this->assertSame([100.0, 200.0], $this->balances($user));

        // ปุ่มของแอปรุ่นเก่าไม่แสดงค่าธรรมเนียม จึงยังปิดไว้
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->withHeader('Idempotency-Key', 'closed-move-1')
            ->postJson('/api/v1/wallet/move', ['from' => 'shop', 'to' => 'personal', 'amount' => 40, 'pin' => self::PIN])
            ->assertStatus(422)->assertJsonPath('code', 'MOVE_CLOSED');
        $this->assertSame([100.0, 200.0], $this->balances($user));

        $this->actingAs($user)->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 40, 'move_expected_net' => 40, 'move_pin' => self::PIN])
            ->assertSessionHas('success');
        $this->assertSame([140.0, 160.0], $this->balances($user));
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
        $this->actingAs($user)->get(route('user.wallet.index'))->assertOk()->assertDontSee('กระเป๋าของฉันแต่ละใบ');
    }

    public function test_cart_page_says_orders_are_separate(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get(route('cart.index'))->assertOk()->assertSee('สั่งรวมกันไม่ได้');
        $this->actingAs($user)->get(route('taladsod.cart'))->assertOk()->assertSee('สั่งรวมกันไม่ได้');
    }
}
