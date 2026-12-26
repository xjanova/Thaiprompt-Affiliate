<?php

namespace Tests\Feature\Refunds;

use App\Exceptions\RefundException;
use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\OrderDistributionService;
use App\Services\PlatformExpenseService;
use App\Services\Refunds\RefundRequestService;
use App\Services\Refunds\ShopRefundService;
use App\Services\RefundService;
use App\Services\SellerPayoutService;
use App\Services\WalletService;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Money\MoneyTestCase;

/**
 * 💸 คืนเงินบางรายการ — ร้านค้า e-commerce (ต้องใช้ MySQL)
 *
 * ออเดอร์มาตรฐาน: A 400 × 1 + B 100 × 2 = 600 (จ่ายด้วยพร้อมเพย์ — เงินเข้าระบบ 600 ผ่านการแบ่งเงิน)
 * สมการบัญชี: กระเป๋าผู้ใช้ทั้งหมด + กระเป๋าแพลตฟอร์มทั้งหมด − หนี้คงค้างที่แพลตฟอร์มออกแทน = เงินที่ผู้ซื้อจ่ายเข้ามา
 */
#[Group('refunds')]
class ShopPartialRefundTest extends MoneyTestCase
{
    private function standardOrder(User $seller, User $buyer, array $overrides = []): array
    {
        $a = $this->makeProduct($seller, 400);
        $b = $this->makeProduct($seller, 100);
        $order = $this->makePaidOrder($buyer, [[$a, 1], [$b, 2]], 0, $overrides);
        $items = $order->items()->orderBy('id')->get();

        return [$order, (int) $items[0]->id, (int) $items[1]->id];
    }

    private function refund(Order $order, array $lines, array $extra = [], string $role = 'admin', ?User $actor = null): OrderRefund
    {
        return app(ShopRefundService::class)->refund($order->fresh(), array_merge([
            'lines' => array_map(fn ($l) => ['item_id' => $l[0], 'quantity' => $l[1]], $lines),
            'reason' => 'สินค้ามีตำหนิ',
            'idempotency_key' => 'shop-'.Str::random(8),
        ], $extra), $role, $actor);
    }

    private function totalMoney(): float
    {
        return round((float) Wallet::sum('balance') + (float) PlatformWallet::sum('balance'), 2);
    }

    private function assertBooks(float $paidIn, string $message = ''): void
    {
        $debts = round((float) WalletDebt::where('status', WalletDebt::STATUS_ACTIVE)->sum('remaining_amount'), 2);
        $this->assertEqualsWithDelta($paidIn, round($this->totalMoney() - $debts, 2), 0.001, 'บัญชีต้องสมดุล '.$message);
    }

    private function release(Order $order): void
    {
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(5)])->saveQuietly();
        app(SellerPayoutService::class)->releaseEligible();
    }

    public function test_partial_refund_before_payout_reduces_ledger_escrow_and_gp(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $refund = $this->refund($order, [[$bId, 1]]);

        $this->assertSame(OrderRefund::PHASE_BEFORE_RELEASE, $refund->phase);
        $this->assertEqualsWithDelta(100.0, (float) $refund->total_amount, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $refund->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(90.0, (float) $refund->seller_held_reduced, 0.001);
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($buyer), 0.001);
        $this->assertEqualsWithDelta(50.0, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(450.0, $this->platformBalance(SellerPayoutService::ESCROW_WALLET_SLUG), 0.001);

        $ledger = EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)->sole();
        $this->assertEqualsWithDelta(450.0, (float) $ledger->net_amount, 0.001);
        $this->assertSame(EarningsLedger::STATUS_PENDING, $ledger->status);

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('partial', $order->refund_status);
        $this->assertEqualsWithDelta(100.0, (float) $order->refunded_amount, 0.001);
        $this->assertSame(1, (int) $order->items()->find($bId)->refunded_quantity);
        $this->assertBooks(600.0);

        // ส่งถึง + ครบระยะพักเงิน → ร้านได้ส่วนที่เหลือ 450
        $this->release($order);
        $this->assertEqualsWithDelta(450.0, $this->shopBalance($seller), 0.001);
        $this->assertBooks(600.0);
    }

    public function test_partial_refund_after_payout_uses_commission_snapshot_and_claws_back_from_seller(): void
    {
        $seller = $this->makeSeller(12.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $this->release($order);
        $this->assertEqualsWithDelta(528.0, $this->shopBalance($seller), 0.001);

        // อัตรา GP ของร้านเปลี่ยนภายหลัง → คืนเงินต้องใช้อัตราตอนแบ่งเงิน (12%) ไม่ใช่ 20%
        VendorStore::where('user_id', $seller->id)->update(['commission_rate' => 20]);

        $refund = $this->refund($order, [[$bId, 1]]);

        $this->assertSame(OrderRefund::PHASE_AFTER_RELEASE, $refund->phase);
        $this->assertEqualsWithDelta(12.0, (float) $refund->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(88.0, (float) $refund->seller_wallet_clawback, 0.001);
        $this->assertEqualsWithDelta(440.0, $this->shopBalance($seller), 0.001);
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($buyer), 0.001);
        $this->assertEqualsWithDelta(60.0, $this->platformBalance('fee'), 0.001);
        $this->assertSame(1, WalletTransaction::where('reference_type', ShopRefundService::REF_SELLER_CLAWBACK)->count());
        $this->assertBooks(600.0);
    }

    public function test_multiple_partial_refunds_then_full_refund_reverses_only_the_remainder(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, $aId, $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $this->refund($order, [[$bId, 1]]);
        $this->release($order);                            // ร้านได้ 450
        $this->refund($order, [[$bId, 1]]);                 // หลังโอน: หักร้าน 90 → 360
        $this->assertEqualsWithDelta(360.0, $this->shopBalance($seller), 0.001);

        // รายการซ้ำเกินจำนวน → ปฏิเสธ
        try {
            $this->refund($order, [[$bId, 1]]);
            $this->fail('B คืนครบแล้ว');
        } catch (RefundException $e) {
            $this->assertSame('OVER_QUANTITY', $e->errorCode());
        }

        // คืนส่วนที่เหลือทั้งหมด (A) → ทางคืนเต็มจำนวน ที่หักยอดคืนบางส่วนออกแล้ว
        $full = $this->refund($order, [[$aId, 1]]);
        $this->assertTrue($full->is_full);

        $order->refresh();
        $this->assertSame('refunded', $order->status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame('full', $order->refund_status);
        $this->assertEqualsWithDelta(600.0, (float) $order->refunded_amount, 0.001);
        $this->assertEqualsWithDelta(600.0, $this->walletBalance($buyer), 0.001, 'ผู้ซื้อได้คืนรวมเท่าที่จ่ายพอดี');
        $this->assertEqualsWithDelta(0.0, $this->shopBalance($seller), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->platformBalance(SellerPayoutService::ESCROW_WALLET_SLUG), 0.001);
        $this->assertSame(3, OrderRefund::where('order_id', $order->id)->count());
        $this->assertBooks(600.0);
    }

    public function test_cashback_is_clawed_back_in_proportion_then_the_rest_on_full_refund(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, $aId, $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        // จ่ายแคชแบ็ค 30 ไปแล้ว (รายจ่ายโปรจากกระเป๋า fee)
        app(WalletService::class)->deposit(Wallet::where('user_id', $buyer->id)->first(), 30, 'Cash Back', 'cashback', $order->id);
        (new PlatformExpenseService)->recordPromoExpense('fee', 30, 'cashback_expense', 'Order', (int) $order->id, 'เงินคืนลูกค้า');
        Order::whereKey($order->id)->update(['cashback_amount' => 30, 'cashback_processed' => true]);

        $partial = $this->refund($order, [[$bId, 1]]); // 100 ของ 600 → แคชแบ็ค 5
        $this->assertEqualsWithDelta(5.0, (float) $partial->cashback_clawback, 0.001);
        $this->assertEqualsWithDelta(125.0, $this->walletBalance($buyer), 0.001);

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'คืนทั้งหมด');

        $this->assertEqualsWithDelta(600.0, $this->walletBalance($buyer), 0.001, '30 + 600 − แคชแบ็คคืน 30');
        $this->assertEqualsWithDelta(0.0, $this->platformBalance('fee'), 0.001);
        $this->assertBooks(600.0);
    }

    public function test_store_coupon_discount_is_split_so_buyer_gets_what_they_paid(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, $aId, $bId] = $this->standardOrder($seller, $buyer, [
            'discount_amount' => 60, 'product_discount' => 60, 'shipping_discount' => 0, 'discount_funded_by' => 'store', 'total_amount' => 540,
        ]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $this->assertBooks(540.0, 'หลังแบ่งเงิน');

        $refund = $this->refund($order, [[$bId, 1]]);
        $this->assertEqualsWithDelta(90.0, (float) $refund->total_amount, 0.001, 'B 100 − ส่วนลดร้านตามสัดส่วน 10');
        $this->assertEqualsWithDelta(80.0, (float) $refund->seller_held_reduced, 0.001, 'คูปองร้าน: ร้านรับภาระส่วนลดอยู่แล้ว');
        $this->assertBooks(540.0);

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'คืนทั้งหมด');
        $this->assertEqualsWithDelta(540.0, $this->walletBalance($buyer), 0.001);
        $this->assertBooks(540.0);
    }

    public function test_seller_cannot_refund_lines_of_another_seller_and_buyer_cannot_approve(): void
    {
        $seller1 = $this->makeSeller(10.0);
        $seller2 = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $p1 = $this->makeProduct($seller1, 100);
        $p2 = $this->makeProduct($seller2, 200);
        $order = $this->makePaidOrder($buyer, [[$p1, 1], [$p2, 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        [$i1, $i2] = $order->items()->orderBy('id')->pluck('id')->all();

        try {
            $this->refund($order, [[$i2, 1]], [], 'seller', $seller1);
            $this->fail('ร้าน 1 ต้องคืนรายการของร้าน 2 ไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('FORBIDDEN', $e->errorCode());
        }

        $stranger = $this->makeSeller(10.0);
        try {
            $this->refund($order, [[$i1, 1]], [], 'seller', $stranger);
            $this->fail('ร้านที่ไม่เกี่ยวข้องต้องคืนไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame(403, $e->httpStatus());
        }

        // ร้าน 1 คืนรายการของตัวเองได้ (ยังไม่โอน)
        $own = $this->refund($order, [[$i1, 1]], [], 'seller', $seller1);
        $this->assertEqualsWithDelta(100.0, (float) $own->total_amount, 0.001);

        // ผู้ซื้อยื่นคำขอ → ผู้ซื้ออนุมัติเองไม่ได้
        $requests = app(RefundRequestService::class);
        $request = $requests->createForBuyer($buyer, OrderRefund::CHANNEL_SHOP, (int) $order->id, ['reason' => 'ของไม่ตรงปก', 'lines' => [['item_id' => $i2, 'quantity' => 1]]]);
        foreach (['buyer', 'admin'] as $role) {
            try {
                $requests->approve($request, $buyer, $role);
                $this->fail('ผู้ซื้อต้องอนุมัติเองไม่ได้');
            } catch (RefundException $e) {
                $this->assertContains($e->errorCode(), ['FORBIDDEN', 'SELF_APPROVAL']);
            }
        }
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_coin_payment_is_recorded_as_manual_payout_for_admins(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer, ['payment_method' => 'coins']);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $refund = $this->refund($order, [[$bId, 1]]);

        $this->assertSame(OrderRefund::METHOD_MANUAL, $refund->refund_method);
        $this->assertSame(OrderRefund::PAYOUT_PENDING_MANUAL, $refund->payout_status);
        $this->assertEqualsWithDelta(0.0, $this->walletBalance($buyer), 0.001, 'จ่ายด้วยเหรียญ → ไม่คืนเป็นเงินบาทเข้ากระเป๋าอัตโนมัติ');

        $admin = User::factory()->create(['role' => 'admin']);
        $paid = app(RefundRequestService::class)->markManualPayout($refund, $admin, 'TRF-0001');
        $this->assertSame(OrderRefund::PAYOUT_MANUAL_PAID, $paid->payout_status);
        $this->assertSame('TRF-0001', $paid->payout_reference);
    }

    public function test_deferred_rider_order_not_yet_handed_over_cannot_be_partially_refunded(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer, ['settlement_deferred' => true, 'delivery_method' => 'rider']);

        try {
            $this->refund($order, [[$bId, 1]]);
            $this->fail('เงินพักไรเดอร์ยังไม่ส่งมอบ ต้องคืนบางรายการไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('NOT_DISTRIBUTED', $e->errorCode());
        }

        $this->assertSame(0, OrderRefund::count());
        $this->assertEqualsWithDelta(0.0, $this->walletBalance($buyer), 0.001);
    }

    public function test_seller_cannot_bypass_admin_approval_by_refunding_every_line_after_payout(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, $aId, $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $this->release($order);

        try {
            $this->refund($order, [[$aId, 1], [$bId, 2]], [], 'seller', $seller);
            $this->fail('ร้านคืนครบทุกรายการหลังโอนเงินแล้ว ต้องให้แอดมินอนุมัติ');
        } catch (RefundException $e) {
            $this->assertSame('SELLER_NEEDS_APPROVAL', $e->errorCode());
        }

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertEqualsWithDelta(540.0, $this->shopBalance($seller), 0.001);
        $this->assertSame(0, OrderRefund::count());
    }

    public function test_goodwill_first_then_all_remaining_lines_refunds_exactly_what_was_paid(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, $aId, $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        // ทุกรายการ + เงินชดเชยในครั้งเดียว → ต้องแยก (ทางคืนเต็มจำนวนเรียกคอม MLM คืน/ปิดสถานะ)
        try {
            $this->refund($order, [[$aId, 1], [$bId, 2]], ['extra_amount' => 20]);
            $this->fail('ต้องให้คืนเงินชดเชยแยกก่อน');
        } catch (RefundException $e) {
            $this->assertSame('USE_FULL_REFUND', $e->errorCode());
        }

        $goodwill = $this->refund($order, [], ['extra_amount' => 20]);
        $this->assertEqualsWithDelta(20.0, (float) $goodwill->total_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $goodwill->gp_reversed, 0.001, 'เงินชดเชยไม่ย้อน GP');
        $this->assertSame(OrderRefund::PAYER_PLATFORM, $goodwill->extra_funded_by, 'แอดมินกด = แพลตฟอร์มออก');
        $this->assertEqualsWithDelta(0.0, (float) $goodwill->seller_held_reduced, 0.001, 'ร้านไม่ถูกหัก');

        $full = $this->refund($order, [[$aId, 1], [$bId, 2]]);
        $this->assertTrue($full->is_full);
        $this->assertEqualsWithDelta(600.0, $this->walletBalance($buyer), 0.001, 'ชดเชย 20 + ส่วนที่เหลือ 580 = จ่ายมา 600 พอดี');
        $this->assertEqualsWithDelta(0.0, $this->platformBalance(SellerPayoutService::ESCROW_WALLET_SLUG), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->platformBalance('fee'), 0.001);
        $this->assertBooks(600.0);
    }

    public function test_same_idempotency_key_refunds_once(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $input = ['lines' => [['item_id' => $bId, 'quantity' => 1]], 'reason' => 'กดซ้ำ', 'idempotency_key' => 'shop-retry-1'];
        $first = app(ShopRefundService::class)->refund($order->fresh(), $input, 'admin');
        $second = app(ShopRefundService::class)->refund($order->fresh(), $input, 'admin');

        $this->assertSame($first->id, $second->id);
        $this->assertTrue($second->replayed);
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($buyer), 0.001);
        $this->assertSame(1, OrderRefund::count());
    }

    public function test_seller_goodwill_is_paid_by_the_shop(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $goodwill = $this->refund($order, [], ['extra_amount' => 20], 'seller', $seller);

        $this->assertSame(OrderRefund::PAYER_SELLER, $goodwill->extra_funded_by);
        $this->assertEqualsWithDelta(20.0, (float) $goodwill->seller_held_reduced, 0.001);
        $this->release($order);
        $this->assertEqualsWithDelta(520.0, $this->shopBalance($seller), 0.001, '540 − 20');
        $this->assertBooks(600.0);
    }

    public function test_stock_returns_only_when_the_person_refunding_asks_for_it(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        [$order, , $bId] = $this->standardOrder($seller, $buyer);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $order->fresh()->forceFill(['stock_deducted_at' => now()])->saveQuietly();
        $product = $order->items()->find($bId)->product;
        $before = (int) $product->fresh()->stock_quantity;

        $kept = $this->refund($order, [[$bId, 1]]);
        $this->assertFalse((bool) $kept->restocked);
        $this->assertSame($before, (int) $product->fresh()->stock_quantity);

        $returned = $this->refund($order, [[$bId, 1]], ['restock' => true]);
        $this->assertTrue((bool) $returned->restocked);
        $this->assertSame($before + 1, (int) $product->fresh()->stock_quantity);
    }
}
