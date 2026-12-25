<?php

namespace Tests\Feature\ShopApp;

use App\Models\EarningsLedger;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosTransaction;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\FreshMarketService;
use App\Services\OrderDistributionService;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Pos\PosRefundService;
use App\Services\SellerPayoutService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Money\MoneyTestCase;

/**
 * เงินหักหนี้จากรายได้ร้านต้องเข้ากระเป๋าแพลตฟอร์มตามที่มาของหนี้ (pos-9 · 2026-12-23)
 */
class CollectedDebtWalletTest extends MoneyTestCase
{
    /** ร้านที่มีออเดอร์ส่งถึงแล้ว พร้อมจ่ายรายได้ 900 บาท */
    private function sellerReadyForPayout(): array
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$this->makeProduct($seller, 1000), 1]], 0);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(4)])->saveQuietly();

        return [$seller, EarningsLedger::where('source_id', $order->id)->where('source_type', 'Order')->sole()];
    }

    private function debt(User $seller, float $amount, string $source, int $sourceId = 1): WalletDebt
    {
        return WalletDebt::createDebt((int) $seller->id, $amount, $source, $sourceId, 'หนี้ทดสอบ', null, 1);
    }

    public function test_each_collected_debt_goes_to_its_own_platform_wallet_once(): void
    {
        [$seller, $ledger] = $this->sellerReadyForPayout();
        $this->debt($seller, 7.13, PosPlatformVatService::DEBT_SOURCE);
        $this->debt($seller, 12.04, FreshMarketService::DEBT_SOURCE_GP);
        $this->debt($seller, 5.50, FreshMarketService::DEBT_SOURCE_RIDER_COST);
        $this->debt($seller, 20.33, 'SellerClawback');
        $before = $this->balances();

        $service = app(SellerPayoutService::class);
        $this->assertSame(1, $service->releaseEligible()['credited']);
        $this->assertSame('skipped', $service->releaseLedger((int) $ledger->id)['status']);

        $after = $this->balances();
        $this->assertEqualsWithDelta(7.13, $after['vat'] - $before['vat'], 0.001);
        $this->assertEqualsWithDelta(17.54, $after['fee'] - $before['fee'], 0.001);
        $this->assertEqualsWithDelta(20.33, $after['refund_pool'] - $before['refund_pool'], 0.001);
        $this->assertEqualsWithDelta(855.00, $this->walletBalance($seller), 0.001);
        $this->assertEqualsWithDelta(45.00, (float) $ledger->fresh()->debt_deduction, 0.001);
    }

    public function test_debt_bigger_than_the_payout_never_credits_more_than_was_collected(): void
    {
        [$seller] = $this->sellerReadyForPayout();
        // ลำดับความสำคัญเท่ากัน → หนี้เก่าถูกหักก่อน แล้ว VAT ได้เท่าที่เหลือ
        $old = $this->debt($seller, 899.99, 'SellerClawback');
        $old->forceFill(['created_at' => now()->subDay()])->save();
        $this->debt($seller, 50, PosPlatformVatService::DEBT_SOURCE);
        $before = $this->balances();

        app(SellerPayoutService::class)->releaseEligible();

        $after = $this->balances();
        $this->assertEqualsWithDelta(900.00, array_sum($after) - array_sum($before), 0.001);
        $this->assertEqualsWithDelta(0.01, $after['vat'] - $before['vat'], 0.001);
        $this->assertEqualsWithDelta(0.00, $this->walletBalance($seller), 0.001);
    }

    public function test_split_always_sums_to_the_total(): void
    {
        $split = SellerPayoutService::platformWalletSplit(10.00, [
            PosPlatformVatService::DEBT_SOURCE => 6.67,
            FreshMarketService::DEBT_SOURCE_GP => 3.34,
        ]);

        $this->assertSame(1000, (int) round(array_sum($split) * 100));
        $this->assertSame(['vat' => 6.67, 'fee' => 3.33, 'refund_pool' => 0], array_map(fn ($v) => $v == 0 ? 0 : $v, $split));
        $this->assertEquals(['vat' => 0, 'fee' => 0, 'refund_pool' => 5.0], SellerPayoutService::platformWalletSplit(5.0, []));
    }

    public function test_repair_command_shows_first_and_moves_old_money_once(): void
    {
        $seller = $this->makeUser('ร้านเก่า');
        // ข้อมูลแบบโค้ดเดิม: ทั้งก้อนเข้ากองทุนคืนเงิน
        $this->debt($seller, 7, PosPlatformVatService::DEBT_SOURCE, 1)->deduct(7, 555);
        $this->debt($seller, 3, FreshMarketService::DEBT_SOURCE_GP, 2)->deduct(3, 555);
        $this->debt($seller, 90, 'SellerClawback', 3)->deduct(90, 555);
        $voided = $this->debt($seller, 4, PosPlatformVatService::DEBT_SOURCE, 4);
        $voided->deduct(4, 555);
        $voided->forceFill(['status' => WalletDebt::STATUS_CANCELLED, 'metadata' => $voided->metadata + ['reversed_at' => now()->toIso8601String()]])->save();
        $old = PlatformWallet::getRefundPoolWallet()->addFunds(104, 'debt_collected_from_earnings', 'EarningsLedger', 555, ['seller_id' => $seller->id]);
        $old->update(['related_user_id' => $seller->id]);
        $before = $this->balances();

        $this->assertSame(0, Artisan::call('platform:move-collected-debt'));
        $this->assertStringContainsString('VAT 7.00 บาท', Artisan::output());
        $this->assertEquals($before, $this->balances(), 'รอบแสดงผลต้องไม่แตะเงิน');

        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--apply' => true]));
        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--apply' => true]));

        $after = $this->balances();
        $this->assertEqualsWithDelta(7, $after['vat'] - $before['vat'], 0.001);
        $this->assertEqualsWithDelta(3, $after['fee'] - $before['fee'], 0.001);
        $this->assertEqualsWithDelta(-10, $after['refund_pool'] - $before['refund_pool'], 0.001, 'VAT ของบิลที่ยกเลิกแล้วต้องไม่ถูกย้าย');
        $this->assertSame(2, PlatformTransaction::where('sub_type', 'debt_moved_to_own_wallet')->count());
    }

    public function test_repair_command_ignores_rows_written_by_the_new_code(): void
    {
        [$seller] = $this->sellerReadyForPayout();
        $this->debt($seller, 7, PosPlatformVatService::DEBT_SOURCE);
        $this->debt($seller, 20, 'SellerClawback');
        app(SellerPayoutService::class)->releaseEligible();
        $before = $this->balances();

        Artisan::call('platform:move-collected-debt', ['--apply' => true]);

        $this->assertEquals($before, $this->balances());
    }

    // ---------------------------------------------------------------- คืน VAT ของบิลที่ยกเลิกให้ร้าน

    public function test_refunding_a_bill_after_its_vat_was_taken_pays_the_shop_back_once(): void
    {
        [$seller] = $this->sellerReadyForPayout();
        $sale = $this->posSale($seller, 1070);
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame(830.0, $this->walletBalance($seller));
        $this->assertEqualsWithDelta(70, $this->balances()['vat'], 0.001);

        app(PosRefundService::class)->refund($sale, 'ลูกค้าคืนของ', $seller);

        $debt = $this->vatDebt($sale);
        $this->assertSame(900.0, $this->walletBalance($seller));
        $this->assertEqualsWithDelta(0, $this->balances()['vat'], 0.001);
        $this->assertSame(WalletDebt::STATUS_CANCELLED, $debt->status);
        $this->assertArrayNotHasKey('refund_due_to_seller', $debt->metadata);
        $this->assertEquals(70, $debt->metadata['refunded_to_seller']);

        // ร้านเห็นรายการเงินเข้าพร้อมเลขใบเสร็จ · ไม่นับเป็นรายได้ และไม่ไปลดรายจ่ายอื่น
        $entry = $this->vatRefunds($debt)->sole();
        $this->assertTrue($entry->isRefund());
        $this->assertStringContainsString($sale->receipt_number, $entry->description);
        $this->assertStringContainsString('VAT', $entry->description);
        $wallet = $seller->wallet()->first();
        $this->assertSame([830.0, 0.0], [(float) $wallet->total_income, (float) $wallet->total_expense]);
        $this->assertSame(['income' => 830.0, 'expense' => 0.0, 'skip' => null], app(WalletService::class)->lifetimeTotals($wallet));

        // เรียกซ้ำทุกทาง = ไม่จ่ายซ้ำ
        app(PosPlatformVatService::class)->reverse($sale->fresh());
        app(PosPlatformVatService::class)->payBackVoidedVat((int) $debt->id);
        Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]);
        $this->assertSame(900.0, $this->walletBalance($seller));
        $this->assertCount(1, $this->vatRefunds($debt));
    }

    public function test_unpaid_vat_is_just_cancelled_when_the_bill_is_refunded(): void
    {
        $seller = $this->makeSeller();
        $sale = $this->posSale($seller, 107);

        $sale->update(['status' => 'void']);

        $debt = $this->vatDebt($sale);
        $this->assertSame(WalletDebt::STATUS_CANCELLED, $debt->status);
        $this->assertSame(0.0, $this->walletBalance($seller));
        $this->assertCount(0, $this->vatRefunds($debt));
    }

    public function test_vat_collected_before_the_admin_waived_the_rest_is_paid_back_too(): void
    {
        $seller = $this->makeSeller();
        $sale = $this->posSale($seller, 1070);
        $this->oldCollection($seller, $sale, 30, 555);
        $this->vatDebt($sale)->waive((int) $this->makeUser('แอดมิน')->id, 'ยกเว้นส่วนที่เหลือ');

        $sale->update(['status' => 'refunded']);

        $this->assertSame(30.0, $this->walletBalance($seller));
        $this->assertSame(WalletDebt::STATUS_WAIVED, $this->vatDebt($sale)->status);
    }

    public function test_payback_comes_from_the_wallet_that_holds_the_money(): void
    {
        $seller = $this->makeSeller();
        // บิล A: VAT ยังอยู่กองทุนคืนเงิน (ยังไม่ย้าย) · บิล B: ย้ายเข้ากระเป๋า VAT แล้ว
        $a = $this->posSale($seller, 107);
        $b = $this->posSale($seller, 214);
        $this->oldCollection($seller, $b, 14, 602);
        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--apply' => true]));
        $this->oldCollection($seller, $a, 7, 601);
        $this->assertEquals(['vat' => 14.0, 'fee' => 0.0, 'refund_pool' => 7.0], $this->balances());

        $a->update(['status' => 'refunded']);
        $this->assertEquals(['vat' => 14.0, 'fee' => 0.0, 'refund_pool' => 0.0], $this->balances());
        $b->update(['status' => 'refunded']);
        $this->assertEquals(['vat' => 0.0, 'fee' => 0.0, 'refund_pool' => 0.0], $this->balances());
        $this->assertSame(21.0, $this->walletBalance($seller));

        // จ่ายคืนร้านแล้ว → คำสั่งย้ายต้องไม่ย้ายและไม่พูดถึงอีก
        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--apply' => true]));
        $this->assertStringContainsString('ย้ายแล้ว 0 แถว', $output = Artisan::output());
        $this->assertStringNotContainsString('ต้องคืนร้าน', $output);
        $this->assertEquals(['vat' => 0.0, 'fee' => 0.0, 'refund_pool' => 0.0], $this->balances());
    }

    public function test_short_platform_wallet_never_blocks_the_refund_and_a_later_run_pays_it(): void
    {
        $seller = $this->makeSeller();
        $sale = $this->posSale($seller, 1070);
        $this->oldCollection($seller, $sale, 70, 555);
        PlatformWallet::getRefundPoolWallet()->deductFunds(50, 'refund_order');

        app(PosRefundService::class)->refund($sale, 'ลูกค้าคืนของ', $seller);
        $this->assertSame('refunded', $sale->fresh()->status);
        $this->assertSame(0.0, $this->walletBalance($seller));
        $this->assertEquals(20.0, $this->balances()['refund_pool'], 'ต้องไม่ตัดเงินครึ่งเดียว');
        $this->assertEquals(70, $this->vatDebt($sale)->metadata['refund_due_to_seller']);

        // เงินยังไม่พอ: รันจริงก็ยังไม่จ่าย และบอกเหตุผล
        $this->assertSame(1, Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]));
        $this->assertStringContainsString('ยอดในกองทุนคืนเงินไม่พอ', Artisan::output());

        PlatformWallet::getRefundPoolWallet()->addFunds(50, 'refund_order');
        $this->assertSame(0, Artisan::call('platform:refund-voided-pos-vat'));
        $output = Artisan::output();
        $this->assertStringContainsString('จะคืน 1 ก้อน · 70.00 บาท', $output);
        $this->assertStringContainsString('ยังไม่ได้คืนเงิน', $output);
        $this->assertSame(0.0, $this->walletBalance($seller), 'รอบแสดงผลต้องไม่แตะเงิน');

        $this->assertSame(0, Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]));
        $this->assertSame(0, Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]));
        $this->assertSame(70.0, $this->walletBalance($seller));
        $this->assertCount(1, $this->vatRefunds($this->vatDebt($sale)));
        $this->assertEquals(0.0, $this->balances()['refund_pool']);
    }

    public function test_collected_vat_without_a_platform_entry_stays_owed_for_the_admin(): void
    {
        $seller = $this->makeSeller();
        $sale = $this->posSale($seller, 1070);
        $this->vatDebt($sale)->deduct(70, 999);
        PlatformWallet::getVatWallet()->addFunds(500, 'vat_collection', 'Order', 1);

        $sale->update(['status' => 'refunded']);

        $this->assertSame(0.0, $this->walletBalance($seller));
        $this->assertEquals(500.0, $this->balances()['vat'], 'ห้ามเอาภาษีของรายการอื่นมาจ่าย');
        $this->assertSame(1, Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]));
        $this->assertStringContainsString('ไม่พบว่าเงินก้อนนี้อยู่กระเป๋าไหน', Artisan::output());
    }

    // ---------------------------------------------------------------- คำสั่งย้าย: แถวของบิลที่ยกเลิก

    public function test_voided_only_rows_never_use_up_the_limit_of_the_move_command(): void
    {
        $seller = $this->makeSeller();
        $voided = $this->posSale($seller, 107);
        $valid = $this->posSale($seller, 107);
        $this->oldCollection($seller, $voided, 7, 701);
        $this->oldCollection($seller, $valid, 7, 702);
        // ข้อมูลเก่า: บิลถูกยกเลิกแล้วแต่ยังไม่ได้คืนร้าน
        $debt = $this->vatDebt($voided);
        $debt->forceFill(['status' => WalletDebt::STATUS_CANCELLED, 'metadata' => $debt->metadata + ['reversed_at' => now()->toIso8601String(), 'refund_due_to_seller' => 7]])->save();

        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--limit' => 1]));
        $this->assertStringContainsString('จะย้าย 1 แถว · VAT 7.00 บาท', $output = Artisan::output());
        $this->assertStringContainsString('ต้องคืนร้าน 1 แถว · 7.00 บาท', $output);

        $this->assertSame(0, Artisan::call('platform:move-collected-debt', ['--limit' => 1, '--apply' => true]));
        $this->assertStringContainsString('ย้ายแล้ว 1 แถว · VAT 7.00 บาท', Artisan::output());
        $this->assertEquals(['vat' => 7.0, 'fee' => 0.0, 'refund_pool' => 7.0], $this->balances());

        // ก้อนที่เหลือในกองทุนคืนเงินเป็นของร้าน → จ่ายคืนได้ครบ
        $this->assertSame(0, Artisan::call('platform:refund-voided-pos-vat', ['--apply' => true]));
        $this->assertSame(7.0, $this->walletBalance($seller));
        $this->assertEquals(['vat' => 7.0, 'fee' => 0.0, 'refund_pool' => 0.0], $this->balances());
    }

    /** บิลขายหน้าร้านที่โอนเงินเข้าร้านแล้ว (hook ของโมเดลตั้งหนี้ VAT ให้เอง) */
    private function posSale(User $seller, float $total): PosTransaction
    {
        // เฉพาะร้านจด VAT ที่ขายหน้าร้านแล้วเกิดหนี้ VAT (เจ้าของสั่ง 2026-12-25)
        \App\Models\VendorStore::where('user_id', $seller->id)->update(['vat_registered' => true]);

        $store = VendorStore::where('user_id', $seller->id)->firstOrFail();
        $device = PosDevice::create(['store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'tablet', 'subscription_status' => 'active', 'is_active' => true]);
        $session = PosSession::create(['pos_device_id' => $device->id, 'user_id' => $seller->id, 'status' => 'open', 'opened_at' => now(), 'opening_cash' => 0]);

        return PosTransaction::create([
            'pos_device_id' => $device->id, 'pos_session_id' => $session->id, 'store_id' => $store->id, 'user_id' => $seller->id,
            'subtotal' => $total, 'total_amount' => $total, 'amount_paid' => $total, 'payment_method' => 'qr',
        ])->fresh();
    }

    private function vatDebt(PosTransaction $sale): WalletDebt
    {
        return WalletDebt::where('source_type', PosPlatformVatService::DEBT_SOURCE)->where('source_id', $sale->id)->sole();
    }

    /** ข้อมูลแบบโค้ดเดิม: หัก VAT จากรายได้แล้วลงทั้งก้อนที่กองทุนคืนเงิน */
    private function oldCollection(User $seller, PosTransaction $sale, float $amount, int $ledgerId): void
    {
        $this->vatDebt($sale)->deduct($amount, $ledgerId);
        PlatformWallet::getRefundPoolWallet()
            ->addFunds($amount, 'debt_collected_from_earnings', 'EarningsLedger', $ledgerId, ['seller_id' => $seller->id])
            ->update(['related_user_id' => $seller->id]);
    }

    /** @return \Illuminate\Support\Collection<int, WalletTransaction> */
    private function vatRefunds(WalletDebt $debt): \Illuminate\Support\Collection
    {
        return WalletTransaction::where('reference_type', PosPlatformVatService::REFUND_REFERENCE)->where('reference_id', $debt->id)->get();
    }

    /** @return array<string, float> */
    private function balances(): array
    {
        return [
            'vat' => (float) PlatformWallet::getVatWallet()->fresh()->balance,
            'fee' => (float) PlatformWallet::getFeeWallet()->fresh()->balance,
            'refund_pool' => (float) PlatformWallet::getRefundPoolWallet()->fresh()->balance,
        ];
    }
}
