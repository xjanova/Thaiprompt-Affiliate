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

    public function test_every_move_into_the_personal_wallet_pays_the_fee_whatever_the_amount(): void
    {
        // ค่าถอนเงินสดตามที่ใช้จริง: ต่ำกว่า 1,000 ฟรี ตั้งแต่ 1,000 คิด 10 บาท — การย้ายไม่มียอดฟรี
        $this->settings(['withdrawal_fee_type' => 'fixed', 'withdrawal_fee_amount' => 10, 'withdrawal_fee_free_below' => 1000]);
        $user = $this->member(100);
        $service = app(WalletService::class);
        $moves = app(OwnWalletTransferService::class);
        $this->shopSale($user, $service->getOrCreateShopWallet($user), 2000);
        $service->deposit($service->getOrCreateMarketWallet($user), 500, 'ยอดขายตลาด', 'fresh_market_payout', 1);
        $income = (float) $this->wallet($user)->total_income;

        $this->actingAs($user)->get(route('user.wallet.index', ['move' => 'shop']))->assertOk()
            ->assertSee('ย้ายเข้าส่วนตัว')->assertSee('id="own-move"', false)->assertSee('ค่าธรรมเนียม 10 บาท ทุกครั้งที่ย้าย ไม่ว่ายอดเท่าใด');

        $this->getJson(route('user.wallet.move.preview', ['move_from' => 'shop', 'move_amount' => 50]))
            ->assertOk()->assertJsonPath('data.fee', 10)->assertJsonPath('data.net_amount', 40)->assertJsonPath('data.can_submit', true);

        // หน้าจอเก่าที่บอกว่าฟรีต้องไม่ผ่าน
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 50, 'move_expected_net' => 50])->assertSessionHas('error');
        $this->assertSame([100.0, 2000.0], $this->balances($user));

        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 50, 'move_expected_net' => 40])
            ->assertRedirect(route('user.wallet.index'))->assertSessionHas('success');
        $this->assertSame([140.0, 1950.0], $this->balances($user));

        // กดซ้ำทันทีไม่ย้ายรอบสอง
        $this->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 50, 'move_expected_net' => 40])->assertSessionHas('error');
        $this->assertSame([140.0, 1950.0], $this->balances($user));

        // ครั้งต่อไปเสียอีก ไม่ว่าจากใบไหนหรือยอดเท่าใด
        $this->assertSame(10.0, $moves->transfer($user, 'market', 300, null, 290)['fee']);
        $this->assertSame(10.0, $moves->transfer($user, 'shop', 1950, null, 1940)['fee']);
        $this->assertSame([2370.0, 0.0], $this->balances($user));
        $this->assertSame(3, PlatformTransaction::where('sub_type', 'wallet_transfer_fee')->where('amount', 10)->count(), 'ค่าธรรมเนียมทุกครั้งต้องเข้ากระเป๋าแพลตฟอร์ม');

        // ไม่พอค่าธรรมเนียมย้ายไม่ได้
        $this->assertFalse($moves->preview($user, 'market', 10)['can_submit']);
        $this->assertFalse($moves->preview($user, 'market', 0.01)['can_submit']);

        // ภาษีตามที่มาเดิมหลังย้าย: ขายตลาดยังถูกหักตอนถอน · ย้ายเงินตัวเองไม่ใช่รายรับ
        $this->assertGreaterThan(0, app(WithdrawalService::class)->amounts($user, 2370)['tax']);
        $this->assertSame($income, (float) $this->wallet($user)->fresh()->total_income);
        $this->assertSame($income, $service->lifetimeTotals($this->wallet($user)->fresh())['income']);
    }

    public function test_own_wallet_move_needs_the_same_identity_checks_as_a_withdrawal(): void
    {
        $user = $this->member(100);
        $this->shopSale($user, app(WalletService::class)->getOrCreateShopWallet($user), 200);
        $send = fn () => $this->actingAs($user->fresh())->post(route('user.wallet.move'), ['move_from' => 'shop', 'move_amount' => 40, 'move_expected_net' => 40]);

        // ร้านที่ยังไม่ยืนยันตัวตนต้องย้ายออกมาโอนต่อให้คนอื่นถอนแทนไม่ได้
        $user->forceFill(['kyc_status' => 'not_submitted'])->save();
        $send()->assertSessionHas('error');
        $this->get(route('user.wallet.index', ['move' => 'shop']))->assertOk()->assertSee('กรุณายืนยันตัวตน (KYC) ก่อนย้ายเงิน')->assertDontSee('name="move_amount"', false);

        $user->forceFill(['kyc_status' => 'approved', 'email' => 'line_x@thaiprompt.local'])->save();
        $send()->assertSessionHas('error');
        $this->assertSame([100.0, 200.0], $this->balances($user));

        // กระเป๋าที่ถูกระงับ หรือมียอดค้างชำระ ย้ายหนีไม่ได้
        $user->forceFill(['email' => 'ok.'.$user->id.'@example.com'])->save();
        Wallet::where('user_id', $user->id)->where('type', 'shop')->update(['status' => 'suspended']);
        $send()->assertSessionHas('error');
        Wallet::where('user_id', $user->id)->where('type', 'shop')->update(['status' => 'active']);
        \App\Models\WalletDebt::create(['user_id' => $user->id, 'original_amount' => 50, 'remaining_amount' => 50, 'status' => 'active', 'source_type' => 'FortuneClawback', 'source_id' => 1, 'reason' => 'ทดสอบ']);
        $send()->assertSessionHas('error');
        $this->assertSame([100.0, 200.0], $this->balances($user));

        // แค่ดูยอดต้องไม่เปิดกระเป๋าไรเดอร์ให้คนที่ไม่ใช่ไรเดอร์
        $this->getJson(route('user.wallet.move.preview', ['move_from' => 'rider', 'move_amount' => 50]))->assertStatus(422);
        $this->assertFalse(Wallet::where('user_id', $user->id)->where('type', 'rider')->exists());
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
