<?php

namespace App\Services;

use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\Refunds\ShopRefundService;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WalletTopupPackageService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RefundService — คืนเงินเต็มจำนวนของออเดอร์ e-commerce
 *
 * ย้อนทุกเส้นทางเงินของออเดอร์ในครั้งเดียว (transaction เดียว, lock แถวออเดอร์, ทำซ้ำไม่คืนเงินซ้ำ):
 *  0. งานไรเดอร์: ยกเลิก/ปิดงานที่ยังวิ่ง · ส่งสำเร็จแล้ว = หักค่าส่ง (จ่ายไรเดอร์ไปแล้ว) ออกจากยอดคืน
 *  1. คืนเงินลูกค้าเข้า wallet (type = refund) — สร้าง wallet ให้ถ้ายังไม่มี
 *  2. เรียกเงินคืน (cashback) กลับจาก wallet ลูกค้า ไม่พอ = สร้างหนี้ และคืนรายจ่ายโปรให้แพลตฟอร์ม
 *  3. รายได้ผู้ขาย: ยังไม่จ่าย = ยกเลิก + ดึงเงินพักออกจาก seller_escrow / จ่ายแล้ว = หักคืนจาก wallet ผู้ขาย ไม่พอ = หนี้
 *     + ไรเดอร์รอบ 2: ไรเดอร์ส่งสำเร็จแล้ว → ต้นทุนไรเดอร์ที่ร้านเลือกจ่าย (โบนัส/ส่งฟรี) หักคืนจากร้าน ไม่พอ = หนี้
 *  4. คอม MLM: ยังไม่จ่าย = ยกเลิก / จ่ายแล้ว = หักคืน (เงินที่หักคืนกลับเข้ากองทุน MLM)
 *     4b. ส่วนแบ่ง GP (CEO/ฝ่ายบริหาร/ค่าบริหารสายงาน/กระเป๋ากลาง) หักคืนกลับเข้ากระเป๋า fee ไม่พอ = หนี้
 *  5. ย้อนรายการเงินเข้ากระเป๋าแพลตฟอร์มของออเดอร์ (GP, VAT, กองทุน MLM, ร้านทางการ, ส่วนลดคูปอง)
 *  6. ออเดอร์ → status = refunded, payment_status = refunded
 *
 * ถ้าขั้นใดล้ม ทั้งหมด rollback — ออเดอร์จะไม่ถูกเปลี่ยนเป็นคืนเงินโดยที่ลูกค้าไม่ได้เงิน (audit G4)
 * กระเป๋าแพลตฟอร์มที่เงินไม่พอให้ย้อน → บันทึกเป็น shortfall ในรายงาน (แพลตฟอร์มรับภาระ) ไม่ทำให้การคืนเงินล้ม
 */
class RefundService
{
    /** ไรเดอร์รอบ 2: source_type ของหนี้ต้นทุนไรเดอร์ที่ร้านออก (หักคืนจาก wallet ร้านไม่พอ) */
    public const DEBT_SOURCE_RIDER_COST = 'RiderCostClawback';

    /** reference_type ของรายการหักคืนต้นทุนไรเดอร์จาก wallet ร้าน */
    public const WALLET_REF_RIDER_COST = 'OrderRiderCostClawback';

    /** source_type ของหนี้ส่วนแบ่ง GP ที่หักคืนจากผู้รับไม่พอ (GpSplitService) */
    public const DEBT_SOURCE_GP_SPLIT = 'GpSplitClawback';

    /** หนี้ทุกชนิดที่เกิดจากการคืนเงินออเดอร์ (รายงาน/สถิติ) */
    public const DEBT_SOURCE_TYPES = ['SellerClawback', 'MlmClawback', 'CashbackClawback', self::DEBT_SOURCE_RIDER_COST, self::DEBT_SOURCE_GP_SPLIT];

    protected MlmCommissionClawbackService $mlmClawbackService;

    protected WalletService $wallets;

    protected SellerPayoutService $payouts;

    protected PlatformExpenseService $expenses;

    public function __construct(
        ?MlmCommissionClawbackService $mlmClawbackService = null,
        ?WalletService $wallets = null,
        ?SellerPayoutService $payouts = null,
        ?PlatformExpenseService $expenses = null
    ) {
        $this->mlmClawbackService = $mlmClawbackService ?? new MlmCommissionClawbackService;
        $this->wallets = $wallets ?? app(WalletService::class);
        $this->payouts = $payouts ?? new SellerPayoutService($this->wallets);
        $this->expenses = $expenses ?? new PlatformExpenseService;
    }

    /**
     * คืนเงินบางรายการ (ตามรายการ + จำนวน) — ตัวจริงอยู่ที่ App\Services\Refunds\ShopRefundService
     *
     * @param  array{lines?: array, all_remaining?: bool, extra_amount?: mixed, refund_delivery?: bool, reason?: string, idempotency_key?: string, request_id?: int}  $input
     * @param  string  $role  admin | seller | system
     *
     * @throws \App\Exceptions\RefundException
     */
    public function processPartialRefund(Order $order, array $input, ?User $actor = null, string $role = 'admin'): OrderRefund
    {
        return app(ShopRefundService::class)->refund($order, $input, $role, $actor);
    }

    /**
     * คืนเงินเต็มจำนวนของออเดอร์ (เคยคืนบางรายการไปแล้ว = คืนเฉพาะส่วนที่เหลือ — ทุกขาหักยอดที่ย้อนไปแล้วออก)
     *
     * @param  array{idempotency_key?: string, role?: string, actor_id?: int, request_id?: int}  $options
     *
     * @throws \DomainException ข้อความภาษาไทยที่แสดงให้แอดมินเห็นได้ (ยังไม่จ่ายเงิน / ไม่พบลูกค้า / กระเป๋าถูกระงับ)
     */
    public function processFullRefund(Order $order, ?int $adminId = null, string $reason = '', array $options = []): array
    {
        $reason = trim($reason) !== '' ? trim($reason) : 'คืนเงินคำสั่งซื้อ';
        $notifyCustomer = null;

        $report = DB::transaction(function () use ($order, $adminId, $reason, $options, &$notifyCustomer) {
            $notifyCustomer = null; // ลองใหม่หลังชนล็อก → เริ่มนับใหม่

            /** @var Order|null $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new \DomainException('ไม่พบคำสั่งซื้อนี้');
            }

            // คืนเงินไปแล้ว → คืนรายงานเดิม ไม่คืนซ้ำ
            if ($locked->payment_status === 'refunded') {
                return $this->emptyReport($locked, $reason, $adminId) + ['already_refunded' => true];
            }

            if ($locked->payment_status !== 'paid') {
                throw new \DomainException('คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน จึงไม่มีเงินให้คืน');
            }

            // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอตัดสินการส่งมอบ (วางของแล้ว/ร้องเรียน/ผู้ซื้อยืนยันรับของแล้ว)
            // → คืนเงินทางนี้ไม่ได้ (ไรเดอร์จะถูกสั่งคืนของทั้งที่ของอยู่กับผู้ซื้อ) ให้แอดมินตัดสินที่หน้างานไรเดอร์
            if ($hold = $locked->riderHandoverHoldMessage(true) ?? app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($locked)) {
                throw new \DomainException($hold);
            }

            $report = $this->emptyReport($locked, $reason, $adminId);

            // คืนเงินบางส่วน (2026-10-10): ยอดที่ย้อนไปแล้วในการคืนบางรายการ → ทุกขาด้านล่างหักออก (ไม่ย้อนซ้ำ)
            $prior = $this->priorPartialRefunds($locked);

            // 0. งานไรเดอร์ของออเดอร์ (ภายใต้ lock ออเดอร์เดียวกัน — กันไรเดอร์ส่งของต่อหลังคืนเงิน)
            //    ยังไม่รับของ → ยกเลิก · รับของแล้ว → ส่งไม่สำเร็จ + ให้นำของคืนร้าน (ไม่ได้ค่าส่ง)
            //    ส่งสำเร็จไปแล้ว → ค่าส่งถูกจ่ายให้ไรเดอร์/แพลตฟอร์มแล้ว ไม่คืนส่วนนั้น
            $report['rider_fee_withheld'] = $this->settleRiderJobsBeforeRefund($locked, $reason);

            // 1. คืนเงินลูกค้า
            //    แพ็กเกจเติมกระเป๋าที่เงินเข้าไปแล้ว ไม่คืนซ้ำ (ลูกค้าถือเงินก้อนนั้นอยู่ในกระเป๋าแล้ว)
            $topupCredited = app(WalletTopupPackageService::class)->creditedAmount($locked);
            $report['customer_refund'] = $this->refundToCustomer($locked, $reason, (float) $report['rider_fee_withheld'], $topupCredited, $prior['buyer_goods']);
            $report['summary']['total_customer_refund'] = $report['customer_refund']['amount'];

            // 2. เรียกเงินคืน (cashback) กลับ
            $report['cashback_clawback'] = $this->clawbackCashback($locked, $adminId, $reason, $prior['cashback']);
            $report['summary']['total_cashback_clawback'] = $report['cashback_clawback']['clawback_amount'];

            // 3. รายได้ผู้ขาย
            $report['seller_clawback'] = $this->clawbackFromSellers($locked, $adminId, $reason, $prior['seller_paid_clawback']);
            $report['summary']['total_seller_clawback'] = round(collect($report['seller_clawback'])->sum('clawback_amount'), 2);

            // 3b. ไรเดอร์รอบ 2 (money-review L1): ไรเดอร์ส่งสำเร็จ ได้ค่าส่งเต็ม + โบนัสไปแล้ว (ไม่เรียกคืนจากไรเดอร์)
            //     → ต้นทุนไรเดอร์ที่ร้านเลือกจ่าย (โบนัส + ค่าส่งที่ออกให้) หักคืนจากร้าน ไม่พอ = หนี้ — แพลตฟอร์มไม่รับภาระ
            $report['rider_cost_clawback'] = $this->clawbackRiderCosts($locked, $adminId, $reason, $prior['seller_shortfall']);
            $report['summary']['total_rider_cost_clawback'] = round(collect($report['rider_cost_clawback'])->sum('clawback_amount'), 2);

            // 4. คอม MLM (ก่อนย้อนกองทุน — เงินที่หักคืนจะเติมกองทุนกลับก่อน)
            $report['mlm_clawback'] = $this->mlmClawbackService->clawbackOrderCommissions($locked, $adminId);
            $report['summary']['total_mlm_clawback'] = (float) ($report['mlm_clawback']['total_clawback_amount'] ?? 0);
            $this->returnMlmClawbackToPool($locked, $report['mlm_clawback']);

            // 4b. ส่วนแบ่ง GP (CEO/ฝ่ายบริหาร/ค่าบริหารสายงาน/กระเป๋ากลาง) → ดึงคืนเข้ากระเป๋า fee ก่อนย้อน order_fee
            //     ผู้รับเงินไม่พอ = หนี้ (หักจากรายได้ครั้งต่อไป) — แพลตฟอร์มรับส่วนที่ดึงไม่ได้ในขั้นที่ 5
            $gpSplitDebts = [];
            $report['gp_split_clawback'] = app(GpSplitService::class)->reverseOrder(
                $locked,
                function (int $userId, float $amount, \App\Models\GpSplitPayout $row) use ($locked, $reason, $adminId, &$gpSplitDebts) {
                    $res = $this->deductOrDebt(
                        $userId,
                        $amount,
                        'GpSplitClawback',
                        (int) $row->id,
                        "หักคืนส่วนแบ่ง GP — คืนเงินออเดอร์ #{$locked->order_number}",
                        self::DEBT_SOURCE_GP_SPLIT,
                        (int) $locked->id,
                        "หักคืนส่วนแบ่ง GP จากออเดอร์ #{$locked->order_number}: {$reason}",
                        $adminId,
                        2,
                        ['order_number' => $locked->order_number, 'gp_split_payout_id' => $row->id, 'role' => $row->role]
                    );
                    if (! empty($res['debt_id'])) {
                        $gpSplitDebts[] = $res['debt_id'];
                    }

                    return $res['deducted'];
                }
            );
            $report['gp_split_clawback']['debts_created'] = $gpSplitDebts;

            // 4c. เงินชดเชยที่แพลตฟอร์มออกไว้ก่อนหน้า รวมอยู่ในยอดคืนเต็มจำนวนแล้ว → กลับเข้ากระเป๋า fee
            //     ต้องมาก่อนขั้นที่ 5 — ไม่งั้นกระเป๋า fee ที่เหลือน้อยจะย้อน GP ได้ไม่ครบ
            if ($prior['platform_goodwill'] > 0) {
                PlatformWallet::getFeeWallet()->addFunds($prior['platform_goodwill'], ShopRefundService::PLATFORM_GOODWILL_RETURN, 'Order', (int) $locked->id, [
                    'order_number' => $locked->order_number,
                ])->update(['description' => "เงินชดเชยที่แพลตฟอร์มออกไว้ รวมอยู่ในยอดคืนแล้ว ออเดอร์ #{$locked->order_number}"]);
            }

            // 5. ย้อนรายการเงินเข้ากระเป๋าแพลตฟอร์ม + คืนรายจ่ายส่วนลดคูปอง
            //    คืนรายจ่ายเท่าที่เคยลงไว้จริงเท่านั้น (คูปองของร้านไม่เคยเป็นรายจ่ายแพลตฟอร์ม → ไม่มีอะไรให้คืน)
            //    F32: กองทุน MLM ย้อนได้ไม่เกิน "เงินของออเดอร์นี้ที่ยังอยู่ในกอง" (เก็บ − จ่ายที่ดึงคืนไม่ได้)
            $report['platform_adjustments'] = $this->adjustPlatformWallets(
                $locked,
                $reason,
                (float) ($report['mlm_clawback']['own_unrecovered_amount'] ?? 0),
                $prior['platform']
            );
            $discountExpense = $this->expenses->findExpense('fee', 'order_discount', 'Order', (int) $locked->id);
            $discountLeft = $discountExpense ? round((float) $discountExpense->amount - $prior['discount'], 2) : 0.0;
            if ($discountExpense && $discountLeft > 0) {
                $this->expenses->reverseExpense('fee', $discountLeft, 'order_discount', 'Order', (int) $locked->id,
                    "คืนรายจ่ายส่วนลดคูปอง (ออเดอร์ถูกคืนเงิน) #{$locked->order_number}");
            }

            // 6. รวมหนี้ที่เกิดขึ้น
            $debts = [];
            if (! empty($report['cashback_clawback']['debt_id'])) {
                $debts[] = $report['cashback_clawback']['debt_id'];
            }
            foreach (array_merge($report['seller_clawback'], $report['rider_cost_clawback']) as $row) {
                if (! empty($row['debt_id'])) {
                    $debts[] = $row['debt_id'];
                }
            }
            $debts = array_merge($debts, $report['mlm_clawback']['debts_created'] ?? [], $report['gp_split_clawback']['debts_created'] ?? []);
            $report['debts_created'] = array_values(array_unique($debts));
            $report['summary']['total_debts_created'] = count($report['debts_created']);

            // 7. สถานะออเดอร์
            $locked->forceFill([
                'status' => 'refunded',
                'payment_status' => 'refunded',
                'refund_reason' => $reason,
                'refunded_at' => now(),
                'refunded_by' => $adminId,
            ])->save();

            // 8. คืนเงินบางส่วน (2026-10-10): บันทึกการคืนครั้งนี้ใน order_refunds + ยอดคืนต่อรายการ (หน้าออเดอร์/รายงานเห็นครบ)
            $this->recordFullRefund($locked, $report, $reason, $adminId, $options);
            $order->setRawAttributes($locked->getAttributes(), true);

            Log::info('Full refund processed', [
                'order_id' => $locked->id,
                'admin_id' => $adminId,
                'summary' => $report['summary'],
            ]);

            if (($report['customer_refund']['amount'] ?? 0) > 0) {
                $notifyCustomer = [(int) $locked->user_id, (float) $report['customer_refund']['amount'], (string) $locked->order_number];
            }

            return $report;
        }, TransactionGuard::ATTEMPTS);

        if ($notifyCustomer !== null) {
            NotificationService::sendAfterCommit(fn () => $this->notifyCustomerRefunded(...$notifyCustomer));
        }

        // 🔔 แจ้งผู้ขายที่รายได้ถูกยกเลิก/หักคืน (เดิมเงียบ) — หลัง commit · แจ้งไม่สำเร็จห้ามกระทบการคืนเงิน
        if (empty($report['already_refunded'])) {
            $this->notifySellersOfReversal($report['seller_clawback'] ?? [], (string) $order->order_number, $reason);
        }

        return $report;
    }

    /**
     * จัดการงานไรเดอร์ของออเดอร์ก่อนคืนเงิน (เรียกภายใต้ lock ออเดอร์)
     *
     * - งานที่ยังวิ่งอยู่: ยกเลิก (ยังไม่รับของ) / ส่งไม่สำเร็จ + นำของคืนร้าน (รับของแล้ว) — ไม่เรียก hook กลับออเดอร์
     * - งานที่ส่งสำเร็จแล้ว: ค่าส่ง (rider_earnings + platform_fee = total_fee) ถูกจ่ายออกไปแล้ว → คืนผู้ซื้อไม่ได้
     *
     * @return float ค่าส่งที่หักออกจากยอดคืน (0 = ไม่มีงานที่ส่งสำเร็จ)
     */
    protected function settleRiderJobsBeforeRefund(Order $order, string $reason): float
    {
        try {
            app(RiderDispatchService::class)->cancelJobsForSource($order, 'admin', mb_substr('คืนเงินคำสั่งซื้อ: '.$reason, 0, 500));
        } catch (\Throwable $e) {
            // 🔒 ยกเลิกงานไรเดอร์ไม่สำเร็จ (รวม deadlock) → ห้ามคืนเงินต่อ (ไรเดอร์อาจยังวิ่งส่งของที่คืนเงินไปแล้ว) ให้ธุรกรรมย้อนกลับ
            Log::error('Refund: cancel rider jobs failed — refund aborted', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            throw $e;
        }

        // รวมค่าส่งของ "ทุก" งานที่ส่งสำเร็จ (ออเดอร์ที่ส่งซ้ำ/หลายงานเดิมหักแค่งานล่าสุด)
        $completedFee = (float) RiderJob::forSource($order)
            ->where('status', 'completed')
            ->sum('total_fee');

        // ไรเดอร์รอบ 2: ร้านออกค่าส่งให้ (ส่งฟรี) → หักจากยอดคืนได้ไม่เกินค่าส่งที่ผู้ซื้อจ่ายเอง
        // (งานส่งไม่สำเร็จ/ยังไม่ส่งมอบ = ไม่มีงาน completed → คืนเต็มจำนวน)
        if ((bool) $order->settlement_deferred) {
            // ค่าวิ่งไรเดอร์เป็นยอดก่อน VAT → เทียบกับค่าส่งที่ผู้ซื้อจ่ายส่วนที่ไม่ใช่ VAT
            $completedFee = min($completedFee, max(0.0, $order->withoutVat((float) $order->shipping_fee) - $order->shippingDiscountWithoutVat()));
        }

        $withheld = round(min(max(0.0, $completedFee), max(0.0, (float) $order->total_amount)), 2);

        // 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) งานล้มหลังรับของเพราะฝั่งลูกค้า → ค่าวิ่งครึ่งหนึ่งหักจากเงินคืน
        $withheld += app(RiderEarningService::class)->withheldFromRefund($order, round((float) $order->total_amount - $withheld, 2));

        return round($withheld, 2);
    }

    /**
     * คืนเงินลูกค้าเข้า wallet (ครั้งเดียวต่อออเดอร์)
     *
     * @param  float  $withheld  ส่วนที่คืนไม่ได้ (ค่าส่งที่จ่ายไรเดอร์ไปแล้ว)
     * @param  float  $topupCredited  ยอดแพ็กเกจเติมกระเป๋าที่เงินเข้ากระเป๋าลูกค้าไปแล้ว (ไม่คืนซ้ำ)
     * @param  float  $priorGoods  ค่าสินค้าที่คืนไปแล้วในการคืนบางรายการ (ไม่รวมค่าส่งที่แพลตฟอร์มคืนให้)
     */
    protected function refundToCustomer(Order $order, string $reason, float $withheld = 0.0, float $topupCredited = 0.0, float $priorGoods = 0.0): array
    {
        $amount = round(max(0.0, (float) $order->total_amount - max(0.0, $withheld) - max(0.0, $topupCredited) - max(0.0, $priorGoods)), 2);
        $result = [
            'customer_id' => (int) $order->user_id,
            'amount' => $amount,
            'withheld_rider_fee' => round(max(0.0, $withheld), 2),
            'withheld_topup' => round(max(0.0, $topupCredited), 2),
            'method' => 'wallet',
            'status' => 'completed',
            'wallet_transaction_id' => null,
        ];

        if ($amount <= 0) {
            $result['status'] = 'nothing_to_refund';

            return $result;
        }

        $customer = User::withTrashed()->find($order->user_id);
        if (! $customer) {
            throw new \DomainException('ไม่พบบัญชีลูกค้าของคำสั่งซื้อนี้ จึงคืนเงินเข้ากระเป๋าไม่ได้');
        }

        $existing = WalletTransaction::where('reference_type', 'Order')
            ->where('reference_id', $order->id)
            ->where('user_id', $customer->id)
            ->where('type', 'refund')
            ->first();
        if ($existing) {
            $result['status'] = 'already_refunded';
            $result['wallet_transaction_id'] = $existing->id;

            return $result;
        }

        $wallet = $this->wallets->getOrCreateWallet($customer);
        if (! $wallet->canReceiveRefund()) {
            throw new \DomainException('กระเป๋าเงินของลูกค้าถูกระงับอยู่ กรุณาปลดระงับก่อนคืนเงิน');
        }

        $tx = $this->wallets->deposit(
            $wallet,
            $amount,
            mb_substr("คืนเงินคำสั่งซื้อ #{$order->order_number}: {$reason}", 0, 500),
            'Order',
            (int) $order->id,
            ['order_number' => $order->order_number, 'reason' => $reason],
            'refund',
            true // ล็อก PIN ชั่วคราวรับเงินคืนได้ (ตรวจ canReceiveRefund แล้ว)
        );

        $result['wallet_transaction_id'] = $tx->id;

        return $result;
    }

    /**
     * เรียกเงินคืน (cashback) ที่จ่ายไปแล้วกลับจาก wallet ลูกค้า — ไม่พอ = สร้างหนี้
     */
    protected function clawbackCashback(Order $order, ?int $adminId, string $reason, float $priorClawed = 0.0): array
    {
        // คืนบางรายการไปแล้ว → เรียกคืนเฉพาะแคชแบ็คที่ยังไม่ได้เรียกคืน
        $cashback = round(max(0.0, (float) ($order->cashback_amount ?? 0) - max(0.0, $priorClawed)), 2);
        $result = [
            'customer_id' => (int) $order->user_id,
            'cashback_amount' => $cashback,
            'clawback_amount' => 0.0,
            'deducted_from_wallet' => 0.0,
            'debt_id' => null,
            'status' => 'skipped',
        ];

        if (! $order->cashback_processed || $cashback <= 0) {
            return $result;
        }

        $result['clawback_amount'] = $cashback;
        $clawed = $this->deductOrDebt(
            (int) $order->user_id,
            $cashback,
            'OrderCashbackClawback',
            (int) $order->id,
            "เรียกคืนเงินคืน (Cash Back) — คืนเงินออเดอร์ #{$order->order_number}",
            'CashbackClawback',
            (int) $order->id,
            "เรียกคืน Cash Back จากออเดอร์ #{$order->order_number}: {$reason}",
            $adminId,
            2,
            ['order_number' => $order->order_number, 'original_cashback' => $cashback]
        );

        $result['deducted_from_wallet'] = $clawed['deducted'];
        $result['debt_id'] = $clawed['debt_id'];
        $result['status'] = $clawed['debt_id'] ? ($clawed['deducted'] > 0 ? 'partial_debt' : 'full_debt') : 'deducted';

        // เงินที่เรียกคืนได้จริง → คืนรายจ่ายโปรให้กระเป๋า fee
        if ($clawed['deducted'] > 0) {
            $this->expenses->reverseExpense('fee', $clawed['deducted'], 'cashback_expense', 'Order', (int) $order->id,
                "เรียกคืน Cash Back ได้จากลูกค้า ออเดอร์ #{$order->order_number}");
        }

        return $result;
    }

    /**
     * รายได้ผู้ขายของออเดอร์: ยังไม่จ่าย = ยกเลิก + ดึงเงินพักคืน / จ่ายแล้ว = หักคืนจากผู้ขาย
     */
    /**
     * @param  array<int, float>  $priorPaidClawback  ยอดที่หักคืนจากร้าน (ledger จ่ายแล้ว) ไปแล้วตอนคืนบางรายการ ต่อร้าน
     */
    protected function clawbackFromSellers(Order $order, ?int $adminId, string $reason, array $priorPaidClawback = []): array
    {
        $results = [];

        $ledgers = EarningsLedger::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($ledgers as $ledger) {
            $row = [
                'earning_id' => $ledger->id,
                'user_id' => (int) $ledger->user_id,
                'status_before' => $ledger->status,
                'net_amount' => round((float) $ledger->net_amount, 2),
                'clawback_amount' => 0.0,
                'deducted_from_wallet' => 0.0,
                'escrow_reversed' => 0.0,
                'debt_id' => null,
                'action' => 'none',
            ];

            if (in_array($ledger->status, [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE, EarningsLedger::STATUS_HELD], true)) {
                $reverse = $this->payouts->reverseUnpaidLedger($ledger, $order, $reason);
                $row['action'] = $reverse['action'];
                $row['escrow_reversed'] = $reverse['escrow_reversed'];
            } elseif (in_array($ledger->status, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true)) {
                $amount = round((float) $ledger->net_amount, 2);

                // 🐛 แก้ 2026-12-18: ตอนจ่าย (SellerPayoutService::releaseLedger) net_amount ถูกเขียนทับเป็นยอดที่เข้า wallet จริง
                //    (ยอดที่ควรได้ − หนี้เก่าที่หักไป) → เดิมหักคืนแค่ net_amount ผู้ขายจึงได้ล้างหนี้ฟรีจากออเดอร์ที่ถูกคืนเงิน
                //    ต้องหักคืนเท่าที่ผู้ขายได้ประโยชน์จริง = ยอดเข้า wallet + หนี้ที่การจ่ายครั้งนี้หักชำระให้ (breakdown.payout.debt_collected)
                //    ledger เก่าที่ไม่มีข้อมูล payout → ใช้ net_amount ตามเดิม
                $payoutInfo = is_array($ledger->breakdown) ? ($ledger->breakdown['payout'] ?? null) : null;
                if (is_array($payoutInfo)) {
                    $amount = round($amount + max(0.0, (float) ($payoutInfo['debt_collected'] ?? 0)), 2);
                }

                // คืนบางรายการหลังโอนแล้ว = หักร้านไปแล้วบางส่วน → หักเฉพาะส่วนที่เหลือ
                $amount = round(max(0.0, $amount - (float) ($priorPaidClawback[(int) $ledger->user_id] ?? 0)), 2);

                $row['clawback_amount'] = $amount;

                if ($amount > 0) {
                    $clawed = $this->deductOrDebt(
                        (int) $ledger->user_id,
                        $amount,
                        'EarningsLedgerClawback',
                        (int) $ledger->id,
                        "หักคืนรายได้ผู้ขาย — คืนเงินออเดอร์ #{$order->order_number}",
                        'SellerClawback',
                        (int) $order->id,
                        "หักคืนรายได้จากออเดอร์ #{$order->order_number} (ลูกค้าได้รับเงินคืน): {$reason}",
                        $adminId,
                        1,
                        // หักคืนจากเงินก้อนเดียวกับที่เคยได้ (ภาษีตอนถอนคิดจากที่มาของเงินที่เหลือ)
                        ['order_number' => $order->order_number, 'ledger_id' => $ledger->id, 'income_source' => WalletIncomeSource::forLedger($ledger)],
                        Wallet::TYPE_SHOP
                    );
                    $row['deducted_from_wallet'] = $clawed['deducted'];
                    $row['debt_id'] = $clawed['debt_id'];
                }

                $breakdown = is_array($ledger->breakdown) ? $ledger->breakdown : [];
                $breakdown['clawback'] = [
                    'at' => now()->toIso8601String(),
                    'amount' => $amount,
                    'deducted_from_wallet' => $row['deducted_from_wallet'],
                    'debt_id' => $row['debt_id'],
                ];
                $ledger->update([
                    'status' => EarningsLedger::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancel_reason' => mb_substr("หักคืนหลังจ่ายแล้ว — คืนเงินออเดอร์ #{$order->order_number}", 0, 255),
                    'breakdown' => $breakdown,
                ]);
                $row['action'] = $row['debt_id'] ? 'debt_created' : 'deducted';
            }

            $results[] = $row;
        }

        return $results;
    }

    /**
     * ไรเดอร์รอบ 2 (money-review L1): หักคืนต้นทุนไรเดอร์ที่ร้านเลือกจ่าย ของออเดอร์เงินพักที่ไรเดอร์ส่งสำเร็จแล้ว
     *
     * ไรเดอร์ได้ค่าส่งเต็ม (รวมส่วนที่ร้านออกให้) + โบนัสร้านไปแล้ว — ไม่เรียกคืนจากไรเดอร์
     * ผู้ซื้อถูกหักไว้แค่ค่าส่งส่วนที่ตัวเองจ่าย (settleRiderJobsBeforeRefund) → ส่วนที่ร้านเลือกจ่าย
     * (โบนัส + ค่าส่งที่ออกให้ + ส่วนลดค่าส่งของคูปองร้าน) ต้องมาจากร้าน: หักจาก wallet ร้าน ไม่พอ = หนี้
     * (รายได้สุทธิของร้านถูกยกเลิก/หักคืนแยกแล้วใน clawbackFromSellers)
     *
     * หลายร้านในออเดอร์เดียว → แบ่งตามต้นทุนไรเดอร์ที่หักจากแต่ละร้านตอนแบ่งเงิน (ไม่มี = ตามยอดขาย)
     * ร้านทางการ (แพลตฟอร์มขายเอง) ไม่มีใครให้เรียกคืน → ข้าม
     *
     * @return array<int, array{user_id: int, clawback_amount: float, deducted_from_wallet: float, debt_id: ?int}>
     */
    /**
     * @param  array<int, float>  $priorShortfall  ส่วนที่หักร้านไปแล้วตอนคืนบางรายการ (เงินพักไม่พอเพราะต้นทุนไรเดอร์) ต่อร้าน
     */
    protected function clawbackRiderCosts(Order $order, ?int $adminId, string $reason, array $priorShortfall = []): array
    {
        if (! (bool) $order->settlement_deferred || ! $order->isRiderDelivery()
            || ! RiderJob::forSource($order)->where('status', 'completed')->exists()) {
            return [];
        }

        $bonus = round(max(0.0, (float) $order->rider_bonus_amount), 2);
        $subsidy = round(max(0.0, (float) $order->delivery_subsidy_amount), 2);
        $storeShippingDiscount = $order->getAttribute('discount_funded_by') === 'store'
            ? round(max(0.0, $order->shippingDiscountWithoutVat()), 2)
            : 0.0;
        $total = round($bonus + $subsidy + $storeShippingDiscount, 2);

        if ($total <= 0) {
            return [];
        }

        $rows = [];
        foreach (OrderDistributionService::allocateShippingShares($total, $this->riderCostWeights($order)) as $sellerId => $share) {
            $share = round(max(0.0, (float) $share - (float) ($priorShortfall[(int) $sellerId] ?? 0)), 2);
            if ($share <= 0) {
                continue;
            }

            $clawed = $this->deductOrDebt(
                (int) $sellerId,
                $share,
                self::WALLET_REF_RIDER_COST,
                (int) $order->id,
                "หักคืนค่าไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) — คืนเงินออเดอร์ #{$order->order_number}",
                self::DEBT_SOURCE_RIDER_COST,
                (int) $order->id,
                "ค่าไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) ของออเดอร์ #{$order->order_number} ที่ลูกค้าได้รับเงินคืน: {$reason}",
                $adminId,
                1,
                [
                    'order_number' => $order->order_number,
                    'rider_bonus_amount' => $bonus,
                    'delivery_subsidy_amount' => $subsidy,
                    'store_shipping_discount' => $storeShippingDiscount,
                    'income_source' => WalletIncomeSource::forLedger(EarningsLedger::where('source_type', 'Order')
                        ->where('source_id', $order->id)
                        ->where('user_id', (int) $sellerId)
                        ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
                        ->latest('id')
                        ->first(['id', 'breakdown'])),
                ],
                Wallet::TYPE_SHOP
            );

            $rows[] = [
                'user_id' => (int) $sellerId,
                'clawback_amount' => $share,
                'deducted_from_wallet' => $clawed['deducted'],
                'debt_id' => $clawed['debt_id'],
            ];
        }

        return $rows;
    }

    /**
     * น้ำหนักแบ่งต้นทุนไรเดอร์ต่อผู้ขาย (seller_id => น้ำหนัก) — ไม่รวมร้านทางการ
     *
     * @return array<int, float>
     */
    protected function riderCostWeights(Order $order): array
    {
        try {
            $officialId = (int) Product::findOfficialSellerId();
        } catch (\Throwable $e) {
            $officialId = 0;
        }

        $weights = [];
        $ledgers = EarningsLedger::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->orderBy('id')
            ->get(['user_id', 'breakdown']);

        foreach ($ledgers as $ledger) {
            if ((int) $ledger->user_id === $officialId) {
                continue;
            }

            $weights[(int) $ledger->user_id] = ($weights[(int) $ledger->user_id] ?? 0.0)
                + max(0.0, (float) data_get($ledger->breakdown, 'calculations.rider_cost_deduction', 0));
        }

        if ($weights !== [] && array_sum($weights) > 0) {
            return $weights;
        }

        // ยังไม่ได้แบ่งเงิน / หักไม่ได้เลยตอนแบ่งเงิน → แบ่งตามยอดขายของแต่ละร้านในออเดอร์
        $weights = [];
        foreach (OrderItem::where('order_id', $order->id)->orderBy('id')->get(['seller_id', 'total']) as $item) {
            if (! $item->seller_id || (int) $item->seller_id === $officialId) {
                continue;
            }

            $weights[(int) $item->seller_id] = ($weights[(int) $item->seller_id] ?? 0.0) + max(0.0, (float) $item->total);
        }

        return $weights;
    }

    /**
     * ย้อนรายการเงินเข้ากระเป๋าแพลตฟอร์มของออเดอร์ (ยกเว้นเงินพักผู้ขาย ซึ่งย้อนราย ledger แล้ว)
     *
     * 🛡️ F32: เดิมย้อนแบบ "ทั้งก้อนหรือไม่ย้อนเลย" — กองเหลือน้อยกว่ายอดเดิมแม้นิดเดียว = ไม่ย้อนเลย
     *    แล้วบันทึก shortfall เต็มจำนวน (กองค้างเงินของออเดอร์ที่คืนแล้ว รายงานขาดเกินจริง)
     *    ตอนนี้: ย้อนเท่าที่มี ส่วนที่ขาดจริงเท่านั้นเป็น shortfall
     *    กองทุน MLM: ย้อนได้ไม่เกิน ยอดที่เก็บ − คอมของออเดอร์นี้ที่จ่ายไปแล้วแต่ดึงคืนไม่ได้ (เป็นหนี้)
     *    → ไม่ไปหยิบเงินกองของออเดอร์อื่นมาปิดส่วนที่เป็นหนี้ (ส่วนนั้นบันทึกเป็น shortfall ผูกกับหนี้)
     *
     * @param  float  $mlmPoolUnrecovered  คอมของออเดอร์นี้ที่จ่ายแล้วแต่ดึงคืนไม่ได้ (หนี้ MlmClawback)
     */
    /**
     * @param  array<int, float>  $priorByWallet  ยอดที่ย้อนไปแล้วตอนคืนบางรายการ ต่อกระเป๋า (platform_wallet_id => ยอด)
     */
    protected function adjustPlatformWallets(Order $order, string $reason, float $mlmPoolUnrecovered = 0.0, array $priorByWallet = []): array
    {
        $adjustments = [];
        $mlmPoolUnrecovered = round(max(0.0, $mlmPoolUnrecovered), 2);

        // เฉพาะรายการที่เกิดจากการแบ่งเงิน (GP, VAT, กองทุน MLM, ร้านทางการ) — ไม่รวมเงินพักผู้ขาย
        // (ย้อนราย ledger แล้ว) และไม่รวมรายการคืนรายจ่ายโปรที่เพิ่งสร้างในการคืนเงินครั้งนี้
        $subTypes = array_values(array_diff(
            OrderDistributionService::DISTRIBUTION_SUB_TYPES,
            [SellerPayoutService::ESCROW_HOLD_SUB_TYPE]
        ));

        $incomes = PlatformTransaction::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('type', PlatformTransaction::TYPE_INCOME)
            ->where('status', 'completed')
            ->whereIn('sub_type', $subTypes)
            ->orderBy('id')
            ->get();

        foreach ($incomes as $tx) {
            $amount = round((float) $tx->amount, 2);

            // คืนบางรายการย้อนกระเป๋านี้ไปแล้ว → ย้อนเฉพาะส่วนที่เหลือ
            $already = round(min($amount, (float) ($priorByWallet[(int) $tx->platform_wallet_id] ?? 0)), 2);
            if ($already > 0) {
                $priorByWallet[(int) $tx->platform_wallet_id] = round((float) $priorByWallet[(int) $tx->platform_wallet_id] - $already, 2);
                $amount = round($amount - $already, 2);
            }

            if ($amount <= 0) {
                continue;
            }

            $wallet = PlatformWallet::find($tx->platform_wallet_id);
            if (! $wallet) {
                continue;
            }

            $alreadyReversed = PlatformTransaction::where('platform_wallet_id', $wallet->id)
                ->where('sub_type', 'refund_reversal')
                ->where('source_type', 'Order')
                ->where('source_id', $order->id)
                ->where('metadata->original_tx_id', $tx->id)
                ->exists();
            if ($alreadyReversed) {
                continue;
            }

            $row = [
                'wallet_id' => $wallet->id,
                'wallet_slug' => $wallet->slug,
                'original_tx_id' => $tx->id,
                'original_sub_type' => $tx->sub_type,
                'reversed_amount' => 0.0,
                'shortfall' => 0.0,
                'shortfall_from_debts' => 0.0,
            ];

            // ยอดที่ควรย้อน: กองทุน MLM หักส่วนที่ออกไปเป็นคอมแล้วดึงคืนไม่ได้ (ใช้ได้ครั้งเดียว — รายการ pool แรก)
            $target = $amount;
            if ($tx->sub_type === 'mlm_commission_pool' && $mlmPoolUnrecovered > 0) {
                $row['shortfall_from_debts'] = round(min($amount, $mlmPoolUnrecovered), 2);
                $target = round($amount - $row['shortfall_from_debts'], 2);
                $mlmPoolUnrecovered = round($mlmPoolUnrecovered - $row['shortfall_from_debts'], 2);
            }

            // ย้อนเท่าที่กระเป๋ามีจริง (ล็อกแถวเพื่ออ่านยอดล่าสุด — deductFunds ล็อกซ้ำในตัว)
            $available = round(max(0.0, (float) PlatformWallet::whereKey($wallet->id)->lockForUpdate()->value('balance')), 2);
            $take = round(min($target, $available), 2);

            if ($take > 0) {
                try {
                    $reversal = $wallet->deductFunds($take, 'refund_reversal', 'Order', (int) $order->id, [
                        'original_tx_id' => $tx->id,
                        'original_sub_type' => $tx->sub_type,
                        'original_amount' => $amount,
                        'shortfall' => round($amount - $take, 2),
                        'shortfall_from_debts' => $row['shortfall_from_debts'],
                        'order_number' => $order->order_number,
                        'reason' => $reason,
                    ]);
                    $reversal->update([
                        'related_user_id' => $tx->related_user_id,
                        'description' => mb_substr("ย้อนรายการ ({$tx->sub_type}) — คืนเงินออเดอร์ #{$order->order_number}", 0, 255),
                    ]);
                    $row['reversed_amount'] = $take;
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    Log::warning('Refund: platform wallet reversal failed', [
                        'order_id' => $order->id,
                        'wallet' => $wallet->slug,
                        'amount' => $take,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // ส่วนที่ย้อนไม่ได้ → แพลตฟอร์มรับภาระ (ลูกค้ายังได้เงินคืนครบ) — ส่วนที่มาจากหนี้จะได้คืนตอนเก็บหนี้
            $row['shortfall'] = round($amount - $row['reversed_amount'], 2);
            if ($row['shortfall'] > 0) {
                Log::warning('Refund: platform wallet reversal shortfall', [
                    'order_id' => $order->id,
                    'wallet' => $wallet->slug,
                    'amount' => $amount,
                    'reversed' => $row['reversed_amount'],
                    'shortfall' => $row['shortfall'],
                    'shortfall_from_debts' => $row['shortfall_from_debts'],
                ]);
            }

            $adjustments[] = $row;
        }

        return $adjustments;
    }

    /**
     * เงินคอม MLM ที่หักคืนจากผู้รับได้จริง → เติมกลับกองทุน MLM (กองทุนเคยจ่ายก้อนนี้ออกไป)
     */
    protected function returnMlmClawbackToPool(Order $order, array $mlmReport): void
    {
        $returned = round(collect($mlmReport['deducted_from_wallets'] ?? [])->sum('amount'), 2);
        if ($returned <= 0) {
            return;
        }

        $tx = PlatformWallet::getMlmPoolWallet()->addFunds($returned, 'mlm_clawback_return', 'OrderRefund', (int) $order->id, [
            'order_number' => $order->order_number,
        ]);
        $tx->update(['description' => "คอมสายงานที่หักคืน (คืนเงินออเดอร์ #{$order->order_number})"]);
    }

    /**
     * หักเงินจาก wallet เท่าที่มี ส่วนที่เหลือสร้างเป็นหนี้
     *
     * @return array{deducted: float, debt_id: ?int}
     */
    protected function deductOrDebt(
        int $userId,
        float $amount,
        string $walletRefType,
        int $walletRefId,
        string $walletDescription,
        string $debtSourceType,
        int $debtSourceId,
        string $debtReason,
        ?int $adminId,
        int $priority,
        array $metadata,
        string $walletType = Wallet::TYPE_PERSONAL
    ): array {
        $amount = round($amount, 2);
        $deducted = 0.0;
        $debtId = null;

        $user = User::withTrashed()->find($userId);
        $wallet = $user ? $this->wallets->walletOfType($user, $walletType) : null;

        // 🔐 (2026-12-22) ล็อก PIN ชั่วคราวก็หักคืนได้ (กติกาเดียวกับตอนรับเงินคืน) — เดิมได้เงินคืนเต็มแต่ Cash Back กลายเป็นหนี้
        //    ทั้งที่เงินอยู่ในกระเป๋าใบเดียวกัน = ใส่ PIN ผิดก่อนยกเลิกออเดอร์แล้วเก็บ Cash Back ไว้ได้ทุกครั้ง
        if ($wallet && $wallet->status === 'active') {
            $balance = round((float) $wallet->fresh()->balance, 2);
            $take = round(min($balance, $amount), 2);

            if ($take > 0) {
                try {
                    $this->wallets->deductForService($wallet, $take, $walletDescription, $walletRefType, $walletRefId, $metadata, 'fee', true);
                    $deducted = $take;
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    Log::warning('Refund clawback: wallet deduction failed, converting to debt', [
                        'user_id' => $userId,
                        'amount' => $take,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $remaining = round($amount - $deducted, 2);
        if ($remaining > 0) {
            $debt = WalletDebt::createDebt(
                $userId,
                $remaining,
                $debtSourceType,
                $debtSourceId,
                mb_substr($debtReason, 0, 1000),
                $adminId,
                $priority,
                array_merge($metadata, ['partial_deducted' => $deducted])
            );
            $debtId = $debt->id;
            // แจ้งหลัง commit — การคืนเงินที่ถูกย้อนต้องไม่แจ้งหนี้ที่ไม่มีจริง
            NotificationService::sendAfterCommit(fn () => $this->notifyDebtCreated($userId, $debt));
        }

        return ['deducted' => $deducted, 'debt_id' => $debtId];
    }

    /**
     * รายงานการคืนเงินของออเดอร์
     */
    public function getRefundReport(Order $order): array
    {
        $debts = WalletDebt::whereIn('source_type', self::DEBT_SOURCE_TYPES)
            ->where('source_id', $order->id)
            ->get();

        $reversals = PlatformTransaction::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('sub_type', 'refund_reversal')
            ->get();

        return [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'order_status' => $order->status,
            'payment_status' => $order->payment_status,
            'refund_status' => $order->payment_status === 'refunded' ? 'completed' : 'not_refunded',
            'debts' => [
                'total' => $debts->count(),
                'total_amount' => round((float) $debts->sum('original_amount'), 2),
                'collected' => round((float) $debts->sum('deducted_amount'), 2),
                'pending' => round((float) $debts->where('status', 'active')->sum('remaining_amount'), 2),
                'items' => $debts->map(fn ($d) => [
                    'id' => $d->id,
                    'user_id' => $d->user_id,
                    'type' => $d->source_type,
                    'amount' => (float) $d->original_amount,
                    'remaining' => (float) $d->remaining_amount,
                    'status' => $d->status,
                ])->values(),
            ],
            'platform_adjustments' => $reversals->map(fn ($r) => [
                'wallet_id' => $r->platform_wallet_id,
                'amount' => (float) $r->amount,
                'description' => $r->description,
            ])->values(),
        ];
    }

    /**
     * สถิติการคืนเงิน
     */
    public function getRefundStats(array $filters = []): array
    {
        $query = Order::where('payment_status', 'refunded');

        if (isset($filters['date_from'])) {
            $query->whereDate('refunded_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('refunded_at', '<=', $filters['date_to']);
        }

        $refundedOrders = $query->get();
        $debtTypes = self::DEBT_SOURCE_TYPES;

        return [
            'total_refunds' => $refundedOrders->count(),
            'total_amount' => round((float) $refundedOrders->sum('total_amount'), 2),
            'debts_created' => WalletDebt::whereIn('source_type', $debtTypes)->count(),
            'debts_pending' => round((float) WalletDebt::whereIn('source_type', $debtTypes)->where('status', 'active')->sum('remaining_amount'), 2),
            'debts_collected' => round((float) WalletDebt::whereIn('source_type', $debtTypes)->sum('deducted_amount'), 2),
        ];
    }

    /**
     * ยอดที่การคืนบางรายการย้อนไปแล้ว (order_refunds ช่องทาง shop) — ใช้หักออกตอนคืนส่วนที่เหลือทั้งหมด
     *
     * @return array{buyer_goods: float, cashback: float, discount: float, seller_paid_clawback: array<int, float>, seller_shortfall: array<int, float>, platform: array<int, float>, platform_goodwill: float}
     */
    protected function priorPartialRefunds(Order $order): array
    {
        $out = ['buyer_goods' => 0.0, 'cashback' => 0.0, 'discount' => 0.0, 'seller_paid_clawback' => [], 'seller_shortfall' => [], 'platform' => [], 'platform_goodwill' => 0.0];
        $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_SHOP, (int) $order->id)->get();

        if ($priors->isEmpty()) {
            return $out;
        }

        foreach ($priors as $refund) {
            $out['buyer_goods'] = round($out['buyer_goods'] + (float) $refund->items_amount + (float) $refund->extra_amount, 2);
            $out['cashback'] = round($out['cashback'] + (float) $refund->cashback_clawback, 2);
            $out['discount'] = round($out['discount'] + (float) data_get($refund->ledger, 'discount_reversed', 0), 2);

            foreach ((array) data_get($refund->ledger, 'sellers', []) as $sellerId => $entry) {
                $taken = round((float) ($entry['clawback'] ?? 0) + (float) ($entry['debt'] ?? 0), 2);
                $bucket = ! empty($entry['ledger_paid']) ? 'seller_paid_clawback' : 'seller_shortfall';
                $out[$bucket][(int) $sellerId] = round(($out[$bucket][(int) $sellerId] ?? 0.0) + $taken, 2);
            }
        }

        $out['platform_goodwill'] = OrderRefund::platformGoodwillLeft($priors);

        $reversalTypes = array_merge(ShopRefundService::REVERSAL_SUB_TYPES, array_map(fn ($t) => $t.'_unfunded', ShopRefundService::REVERSAL_SUB_TYPES));
        foreach (PlatformTransaction::where('source_type', 'OrderRefund')->whereIn('source_id', $priors->pluck('id'))
            ->whereIn('sub_type', $reversalTypes)->get() as $tx) {
            $out['platform'][(int) $tx->platform_wallet_id] = round(($out['platform'][(int) $tx->platform_wallet_id] ?? 0.0) + (float) $tx->amount, 2);
        }

        // ค่าแนะนำที่ดึงคืนไม่ได้ตอนคืนบางรายการ (เป็นหนี้ของผู้รับ) = เงินที่ไม่อยู่ในกองแล้ว ห้ามย้อนจากกองซ้ำ
        $poolUnrecovered = round((float) $priors->sum(fn (OrderRefund $r) => (float) data_get($r->ledger, 'pool_unrecovered', 0)), 2);
        if ($poolUnrecovered > 0) {
            $poolId = (int) PlatformWallet::getMlmPoolWallet()->id;
            $out['platform'][$poolId] = round(($out['platform'][$poolId] ?? 0.0) + $poolUnrecovered, 2);
        }

        return $out;
    }

    /**
     * บันทึกการคืนเต็มจำนวน/ส่วนที่เหลือลง order_refunds + ยอดคืนต่อรายการ (ภายใต้ lock ออเดอร์เดียวกัน)
     */
    protected function recordFullRefund(Order $locked, array $report, string $reason, ?int $adminId, array $options): void
    {
        if (OrderRefund::where('channel', OrderRefund::CHANNEL_SHOP)->where('order_id', $locked->id)->where('is_full', true)->exists()) {
            return;
        }

        $lines = [];
        $byProduct = [];
        foreach (OrderItem::where('order_id', $locked->id)->orderBy('id')->lockForUpdate()->get() as $item) {
            $left = (int) $item->quantity - (int) $item->getAttribute('refunded_quantity');
            if ($left <= 0) {
                continue;
            }
            $byProduct[(int) $item->product_id] = ($byProduct[(int) $item->product_id] ?? 0) + $left;
            $lines[] = [
                'item_id' => (int) $item->id,
                'title' => $item->product_name,
                'seller_id' => (int) $item->seller_id,
                'quantity' => $left,
                'amount' => round((float) $item->total - (float) $item->getAttribute('refunded_amount'), 2),
            ];
            $item->forceFill(['refunded_quantity' => (int) $item->quantity, 'refunded_amount' => round((float) $item->total, 2)])->saveQuietly();
        }

        // ผู้กดเลือกคืนสต็อก (ค่าเริ่มต้นไม่คืน) · ยกเลิกก่อนส่ง = Order::cancel คืนสต็อกไปแล้ว จึงไม่มีอะไรให้คืนซ้ำ
        $restock = ! empty($options['restock']);
        if ($restock) {
            $locked->settleRefundedStock($byProduct, true);
        }

        $customer = round((float) ($report['customer_refund']['amount'] ?? 0), 2);
        $paidBefore = collect($report['seller_clawback'])->contains(fn ($r) => in_array($r['status_before'] ?? null, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true));
        $unpaidBefore = collect($report['seller_clawback'])->contains(fn ($r) => ! in_array($r['status_before'] ?? null, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true));
        $sellerRows = array_merge($report['seller_clawback'], $report['rider_cost_clawback']);

        OrderRefund::create([
            'channel' => OrderRefund::CHANNEL_SHOP,
            'order_id' => (int) $locked->id,
            'order_number' => $locked->order_number,
            'buyer_id' => (int) $locked->user_id,
            'request_id' => isset($options['request_id']) ? (int) $options['request_id'] : null,
            'idempotency_key' => mb_substr((string) ($options['idempotency_key'] ?? 'full-refund'), 0, 100),
            'phase' => $paidBefore && $unpaidBefore ? OrderRefund::PHASE_MIXED : ($paidBefore ? OrderRefund::PHASE_AFTER_RELEASE : OrderRefund::PHASE_BEFORE_RELEASE),
            'is_full' => true,
            'restocked' => $restock,
            'items_amount' => $customer,
            'total_amount' => $customer,
            'cashback_clawback' => round((float) ($report['cashback_clawback']['clawback_amount'] ?? 0), 2),
            'seller_held_reduced' => round((float) collect($report['seller_clawback'])->sum('escrow_reversed'), 2),
            'seller_wallet_clawback' => round((float) collect($sellerRows)->sum('deducted_from_wallet'), 2),
            'seller_debt' => round((float) collect($sellerRows)->sum(fn ($r) => (float) ($r['clawback_amount'] ?? 0) - (float) ($r['deducted_from_wallet'] ?? 0)), 2),
            'share_clawback' => round((float) ($report['summary']['total_mlm_clawback'] ?? 0) + (float) ($report['gp_split_clawback']['recovered'] ?? 0), 2),
            'refund_method' => OrderRefund::METHOD_WALLET,
            'payout_status' => OrderRefund::PAYOUT_COMPLETED,
            'initiated_role' => (string) ($options['role'] ?? ($adminId ? 'admin' : 'system')),
            'initiated_by' => isset($options['actor_id']) ? (int) $options['actor_id'] : $adminId,
            'reason' => mb_substr($reason, 0, 500),
            'lines' => $lines,
            'ledger' => [
                'via_full_refund' => true,
                'rider_fee_withheld' => (float) ($report['rider_fee_withheld'] ?? 0),
                'summary' => $report['summary'] ?? [],
            ],
        ]);

        $locked->forceFill([
            'refunded_amount' => round((float) $locked->getAttribute('refunded_amount') + $customer, 2),
            'refund_status' => 'full',
            'last_refunded_at' => now(),
        ])->saveQuietly();
    }

    private function emptyReport(Order $order, string $reason, ?int $adminId): array
    {
        return [
            'order_id' => (int) $order->id,
            'order_number' => $order->order_number,
            'order_total' => round((float) $order->total_amount, 2),
            'refund_reason' => $reason,
            'refunded_by' => $adminId,
            'refunded_at' => now()->toIso8601String(),
            'rider_fee_withheld' => 0.0,
            'customer_refund' => null,
            'cashback_clawback' => null,
            'seller_clawback' => [],
            'rider_cost_clawback' => [],
            'mlm_clawback' => null,
            'platform_adjustments' => [],
            'debts_created' => [],
            'summary' => [
                'total_customer_refund' => 0.0,
                'total_cashback_clawback' => 0.0,
                'total_seller_clawback' => 0.0,
                'total_rider_cost_clawback' => 0.0,
                'total_mlm_clawback' => 0.0,
                'total_debts_created' => 0,
            ],
        ];
    }

    protected function notifyCustomerRefunded(int $userId, float $amount, string $orderNumber): void
    {
        try {
            $user = User::find($userId);
            if ($user) {
                app(NotificationService::class)->create(
                    $user,
                    'order_refunded',
                    'คืนเงินคำสั่งซื้อแล้ว',
                    'คืนเงิน '.number_format($amount, 2)." บาท ของคำสั่งซื้อ #{$orderNumber} เข้ากระเป๋าเงินของคุณแล้ว",
                    ['order_number' => $orderNumber, 'amount' => $amount],
                    '/user/wallet'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Refund: notify customer failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งผู้ขายว่ารายได้ของออเดอร์ถูกยกเลิก (ยังไม่จ่าย) หรือถูกหักคืน (จ่ายแล้ว) เพราะลูกค้าได้รับเงินคืน
     *
     * เรียกหลังธุรกรรมคืนเงิน commit แล้ว (DB::afterCommit — ถ้าผู้เรียกครอบธุรกรรมไว้ จะส่งหลังธุรกรรมนอกสุด)
     *
     * @param  array<int, array<string, mixed>>  $rows  report['seller_clawback']
     */
    protected function notifySellersOfReversal(array $rows, string $orderNumber, string $reason): void
    {
        $perSeller = [];
        foreach ($rows as $row) {
            if (($row['action'] ?? 'none') === 'none' || empty($row['user_id'])) {
                continue;
            }
            $userId = (int) $row['user_id'];
            $perSeller[$userId] ??= ['cancelled' => 0.0, 'clawed' => 0.0];
            if ((float) ($row['clawback_amount'] ?? 0) > 0) {
                $perSeller[$userId]['clawed'] += (float) $row['clawback_amount'];
            } else {
                $perSeller[$userId]['cancelled'] += (float) ($row['net_amount'] ?? 0);
            }
        }

        if ($perSeller === []) {
            return;
        }

        DB::afterCommit(function () use ($perSeller, $orderNumber, $reason) {
            foreach ($perSeller as $userId => $sums) {
                try {
                    $user = User::find($userId);
                    if (! $user) {
                        continue;
                    }

                    $parts = [];
                    if ($sums['cancelled'] > 0) {
                        $parts[] = 'ยกเลิกรายได้ที่ยังไม่จ่าย '.number_format($sums['cancelled'], 2).' บาท';
                    }
                    if ($sums['clawed'] > 0) {
                        $parts[] = 'หักคืนรายได้ที่จ่ายไปแล้ว '.number_format($sums['clawed'], 2).' บาท (หักจากกระเป๋าเงิน ส่วนที่ไม่พอบันทึกเป็นยอดค้างชำระ)';
                    }
                    if ($parts === []) {
                        $parts[] = 'ยกเลิกรายได้ของคำสั่งซื้อนี้แล้ว';
                    }

                    app(NotificationService::class)->create(
                        $user,
                        'seller_earning_reversed',
                        'รายได้จากคำสั่งซื้อ #'.$orderNumber.' ถูกยกเลิก',
                        'ลูกค้าได้รับเงินคืนคำสั่งซื้อ #'.$orderNumber.' — '.implode(' · ', $parts).' · เหตุผล: '.mb_substr($reason, 0, 200),
                        ['order_number' => $orderNumber, 'cancelled_amount' => round($sums['cancelled'], 2), 'clawback_amount' => round($sums['clawed'], 2)],
                        '/seller/dashboard',
                        'ดูหลังร้าน',
                        'high'
                    );
                } catch (\Throwable $e) {
                    Log::warning('Refund: notify seller of earning reversal failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
                }
            }
        });
    }

    protected function notifyDebtCreated(int $userId, WalletDebt $debt): void
    {
        try {
            $user = User::find($userId);
            if ($user) {
                app(NotificationService::class)->notifyDebtCreated($user, $debt);
            }
        } catch (\Throwable $e) {
            Log::warning('ส่ง Notification หนี้ใหม่ล้มเหลว', ['debt_id' => $debt->id, 'error' => $e->getMessage()]);
        }
    }
}
