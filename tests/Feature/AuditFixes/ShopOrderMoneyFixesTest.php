<?php

namespace Tests\Feature\AuditFixes;

use App\Models\EarningsLedger;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletDebt;
use App\Services\OrderDistributionService;
use App\Services\RefundService;
use App\Services\SellerPayoutService;
use Tests\Feature\Money\MoneyTestCase;

/**
 * audit 2026-12-18: เงินผู้ขายหลังจ่ายแล้ว (ต้องใช้ MySQL — รันบน CI)
 *
 * บั๊กที่เทสต์นี้ตรึง:
 *   1. คืนเงินออเดอร์ที่จ่ายรายได้ผู้ขายไปแล้ว และตอนจ่ายมีการหักหนี้เก่า → หักคืนแค่ยอดที่เข้า wallet
 *      (net_amount ถูกเขียนทับตอนจ่าย) ผู้ขายจึงได้ล้างหนี้เก่าฟรีจากออเดอร์ที่ถูกคืนเงิน
 *   2. earnings:release-pending หยิบแค่ limit รายการแรกทุกรอบ — รายการที่จ่ายไม่ได้ (เช่น ร้านถูกระงับ)
 *      ค้างอยู่หัวแถว ทำให้ผู้ขายคนอื่นไม่ได้เงินเลย
 */
class ShopOrderMoneyFixesTest extends MoneyTestCase
{
    public function test_refund_after_payout_claws_back_the_debt_collected_at_payout(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 1000), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        // หนี้เก่า 100 → ตอนจ่ายรายได้ 900 ถูกหักชำระหนี้ 100 เข้า wallet จริง 800
        WalletDebt::createDebt((int) $seller->id, 100, 'SellerClawback', 999999, 'หนี้เดิมจากการคืนเงิน', null, 1);
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(4)])->saveQuietly();

        $release = app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame(1, $release['credited']);
        $this->assertEqualsWithDelta(800.00, $this->walletBalance($seller), 0.001);

        $report = app(RefundService::class)->processFullRefund($order->fresh(), null, 'ลูกค้าได้ของเสีย');

        // ผู้ขายได้ประโยชน์จากออเดอร์นี้ 900 (เข้า wallet 800 + ล้างหนี้เก่า 100) → ต้องหักคืน 900 ไม่ใช่ 800
        $this->assertEqualsWithDelta(900.00, $report['summary']['total_seller_clawback'], 0.001);
        $this->assertEqualsWithDelta(0.00, $this->walletBalance($seller), 0.001);

        $debt = WalletDebt::where('user_id', $seller->id)
            ->where('source_type', 'SellerClawback')
            ->where('source_id', $order->id)
            ->sole();
        $this->assertEqualsWithDelta(100.00, (float) $debt->remaining_amount, 0.001, 'ส่วนที่ wallet ไม่พอต้องกลายเป็นหนี้ใหม่');

        $this->assertEqualsWithDelta(1000.00, $this->walletBalance($buyer), 0.001);
        $this->assertSame(
            EarningsLedger::STATUS_CANCELLED,
            EarningsLedger::where('source_id', $order->id)->where('source_type', 'Order')->sole()->status
        );
    }

    public function test_release_pages_past_ledgers_that_cannot_be_paid(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');

        // ผู้ขายที่ร้านถูกระงับ: มีรายได้ถึงเวลาจ่าย 3 รายการอยู่หัวแถว (id น้อยกว่า)
        $suspended = $this->makeSeller(10.0);
        for ($i = 0; $i < 3; $i++) {
            $this->deliveredDistributedOrder($buyer, $suspended);
        }
        VendorStore::where('user_id', $suspended->id)->update(['status' => 'suspended']);

        // ผู้ขายปกติ: รายได้ถึงเวลาจ่าย 1 รายการ อยู่ท้ายแถว
        $good = $this->makeSeller(10.0);
        $this->deliveredDistributedOrder($buyer, $good);

        $result = app(SellerPayoutService::class)->releaseEligible(2);

        $this->assertSame(1, $result['credited'], 'รายการที่จ่ายไม่ได้ 2 รายการแรกต้องไม่กันผู้ขายคนอื่น');
        $this->assertSame(0, $result['failed']);
        $this->assertEqualsWithDelta(900.00, $this->walletBalance($good), 0.001);
        $this->assertEqualsWithDelta(0.00, $this->walletBalance($suspended), 0.001);
        $this->assertSame(
            3,
            EarningsLedger::where('user_id', $suspended->id)->where('status', EarningsLedger::STATUS_PENDING)->count(),
            'รายได้ของร้านที่ถูกระงับต้องพักไว้เหมือนเดิม'
        );
    }

    /**
     * ออเดอร์ 1,000 บาทของผู้ขาย ที่แบ่งเงินแล้ว ส่งถึงแล้ว และครบระยะพักเงิน (พัก 3 วัน ส่งถึง 4 วันก่อน)
     */
    private function deliveredDistributedOrder(User $buyer, User $seller): void
    {
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 1000), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(4)])->saveQuietly();
    }
}
