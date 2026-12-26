<?php

namespace App\Services\Refunds;

use App\Exceptions\FreshMarketException;
use App\Exceptions\RefundException;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketOrderItem;
use App\Models\FreshMarketReferral;
use App\Models\OrderRefund;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\FreshMarketService;
use App\Services\GpSplitService;
use App\Services\Refunds\Concerns\NormalizesRefundInput;
use App\Support\TransactionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 💸 คืนเงินบางรายการ / คืนส่วนที่เหลือทั้งหมด ของออเดอร์ตลาดไทยพร้อม (รวมออเดอร์ที่เสร็จสิ้นแล้ว)
 *
 * ตัวเลขเงินมาจาก snapshot ต่อบรรทัดตอนสั่ง (fresh_market_order_items: line_total / platform_fee / cashback_amount)
 * — อัตรา GP ล็อกไว้บนออเดอร์ ไม่คิดใหม่ตามอัตราปัจจุบัน · คืนครั้งที่ครบจำนวนบรรทัด = ได้ส่วนที่เหลือพอดี (RefundMath)
 *
 * ขาเงินตามช่วงเวลา (ทุกขาเป็นแถวบัญชี):
 *  ▸ before_release (ระบบพักเงินอยู่: จ่ายผ่าน wallet / COD ไรเดอร์ที่นำส่งเงินแล้ว)
 *      ผู้ซื้อ +ยอดคืน ← เงินพัก · GP ของบรรทัดหายจาก platform_fee (ยังไม่เคยเข้ากระเป๋า fee) · แคชแบ็คที่จะจ่ายลดลง
 *      รายได้ร้านที่รอรับ (seller_earning) ลดเท่าส่วนของร้าน — ไม่ให้ต่ำกว่าต้นทุนไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี)
 *      ส่วนที่เงินพักไม่พอ (เพราะต้นทุนไรเดอร์) → หักกระเป๋าร้าน ไม่พอ = หนี้
 *  ▸ seller_cash (COD นัดรับ ร้านส่งมอบ/รับเงินสดแล้ว แต่ยังไม่ปิดออเดอร์) → ร้านถือเงินสด: หักกระเป๋าร้านเต็มยอด · GP ที่จะเก็บลดลง
 *  ▸ after_release (ออเดอร์เสร็จ ปล่อยเงินแล้ว)
 *      ผู้ซื้อ +ยอดคืน · กระเป๋า fee คืน GP ของบรรทัด (เท่าที่เคยได้รับจริง — COD ที่ GP ยังเป็นหนี้ = ลดหนี้แทน)
 *      ร้าน −(ยอดคืน − GP ที่แพลตฟอร์มคืน) จากกระเป๋า ไม่พอ = หนี้ · เรียกแคชแบ็คของบรรทัดคืนจากผู้ซื้อ (ไม่พอ = หนี้)
 *  ▸ ทุกช่วง: ค่าส่ง/ค่าไรเดอร์ไม่คืน — เว้นแต่แอดมินติ๊ก "คืนค่าส่ง" (ไรเดอร์ส่งสำเร็จแล้วเท่านั้น) = แพลตฟอร์มรับภาระ ไม่เรียกจากไรเดอร์
 *  ▸ คืนครบทั้งออเดอร์ + ออเดอร์นี้เคยจ่ายค่าแนะนำเพื่อน (ออเดอร์แรก) → เรียกค่าแนะนำคืนจากผู้แนะนำ (ไม่พอ = หนี้)
 *  ▸ ส่วนแบ่ง GP ที่จ่ายไปแล้ว (CEO/คีย์แมน/20 ชั้น/กระเป๋ากลาง) → เรียกคืนตามสัดส่วนทันที (ไม่พอ = หนี้)
 *  ▸ สต็อก: ผู้กดเลือกเอง (restock) ค่าเริ่มต้นไม่คืน
 *  ▸ เงินชดเชยเพิ่ม (extra): ร้านกด = ร้านออก · แอดมินกด = แพลตฟอร์มออก (ไม่ย้อน GP) · ยอดคืนรวมไม่เกินที่ผู้ซื้อจ่าย − ที่คืนไปแล้ว
 *  ▸ คืนครบทุกรายการก่อนร้านส่งมอบของ = ยกเลิกออเดอร์ (FreshMarketService::cancelOrder — คืนสต็อก/ยกเลิกไรเดอร์ด้วย)
 *
 * ความปลอดภัย: transaction เดียว · ล็อกแถวออเดอร์ก่อนเสมอ (ลำดับเดียวกับ completeOrder/cancelOrder → คืนเงินชนกับการปล่อยเงินได้ผลถูก)
 * · ล็อกแถวรายการ · idempotency key ต่อออเดอร์ (unique index)
 */
class FreshMarketRefundService
{
    use NormalizesRefundInput;

    /** เงินคืนค่าสินค้า (ชื่อเดียวกับการยกเลิก → cancelOrder หักยอดที่คืนไปแล้วได้ถูก) */
    public const REF_REFUND = FreshMarketService::REF_REFUND;

    /** เงินคืนค่าส่งที่แพลตฟอร์มรับภาระ (แยกชื่อ — cancelOrder ไม่นับเป็นค่าสินค้าที่คืนแล้ว) */
    public const REF_REFUND_DELIVERY = 'fresh_market_refund_delivery';

    /** หักกระเป๋าร้าน (หลังปล่อยเงิน / ร้านถือเงินสด COD) */
    public const REF_SELLER_CLAWBACK = 'fresh_market_refund_clawback';

    /** หักกระเป๋าร้านส่วนที่เงินพักไม่พอ (ต้นทุนไรเดอร์ที่ร้านออก) — cancelOrder หักลบออกจากยอดเรียกคืนต้นทุนไรเดอร์ */
    public const REF_SELLER_RIDER_COST = 'fresh_market_refund_rider_cost';

    /** คืนเงินที่เคยหักไว้ข้างบนให้ร้าน (ยกเลิกออเดอร์ก่อนไรเดอร์ส่งสำเร็จ — ไรเดอร์ไม่ได้ค่าโบนัส) */
    public const REF_SELLER_RIDER_COST_RETURN = 'fresh_market_refund_rider_cost_return';

    public const REF_CASHBACK_CLAWBACK = 'fresh_market_cashback_clawback';

    public const REF_REFERRAL_CLAWBACK = 'fresh_market_referral_clawback';

    public const DEBT_SOURCE_REFUND = 'fresh_market_refund';

    public const DEBT_SOURCE_RIDER_COST = 'fresh_market_refund_rider_cost';

    public const DEBT_SOURCE_CASHBACK = 'fresh_market_cashback_clawback';

    public const DEBT_SOURCE_REFERRAL = 'fresh_market_referral_clawback';

    public const PLATFORM_GP_REVERSAL = 'fresh_market_gp_refund';

    public const PLATFORM_CASHBACK_CLAWBACK = 'fresh_market_cashback_clawback';

    public const PLATFORM_REFERRAL_CLAWBACK = 'fresh_market_referral_clawback';

    /** เงินชดเชยที่แอดมินให้ = แพลตฟอร์มออก · ซ้อนกับการคืนรายการ/ยกเลิกภายหลัง = กลับเข้ากระเป๋า fee */
    public const PLATFORM_GOODWILL = 'fresh_market_refund_goodwill';

    public const PLATFORM_GOODWILL_RETURN = 'fresh_market_refund_goodwill_return';

    public const DEBT_SOURCE_GP_SPLIT = 'FreshGpSplitClawback';

    /** หนี้คืนเงินที่หักจากยอดขายครั้งถัดไปของร้าน (FreshMarketService::collectSellerRefundDebt) */
    public const SELLER_DEBT_SOURCES = [self::DEBT_SOURCE_REFUND, self::DEBT_SOURCE_RIDER_COST];

    public const PLATFORM_DELIVERY_REFUND = 'fresh_market_refund_delivery';

    /** สถานะที่ของยังอยู่กับร้าน — คืนครบทุกรายการช่วงนี้ = ยกเลิกออเดอร์ */
    public const BEFORE_HANDOVER_STATUSES = [
        FreshMarketOrder::STATUS_PENDING,
        FreshMarketOrder::STATUS_ACCEPTED,
        FreshMarketOrder::STATUS_PREPARING,
        FreshMarketOrder::STATUS_READY,
    ];

    protected RefundLedger $ledger;

    protected RefundNotifier $notifier;

    protected RefundPolicy $policy;

    public function __construct(?RefundLedger $ledger = null, ?RefundNotifier $notifier = null, ?RefundPolicy $policy = null)
    {
        $this->ledger = $ledger ?? new RefundLedger;
        $this->notifier = $notifier ?? new RefundNotifier;
        $this->policy = $policy ?? new RefundPolicy;
    }

    // ╔══════════════════════════════════════════╗
    // ║  อ่านอย่างเดียว                           ║
    // ╚══════════════════════════════════════════╝

    /**
     * ข้อมูลก่อนคืนเงิน: รายการที่คืนได้ เพดาน ช่วงเวลา และประวัติการคืน (หน้าแอดมิน/แอปร้าน)
     */
    public function preview(FreshMarketOrder $order): array
    {
        $order->loadMissing('items');
        $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_FRESH_MARKET, (int) $order->id)->get();
        $phase = null;
        $blocked = null;

        try {
            $phase = $this->phaseOf($order);
        } catch (RefundException $e) {
            $blocked = $e->getMessage();
        }

        $priorGoods = round((float) $priors->sum(fn (OrderRefund $r) => (float) $r->items_amount + (float) $r->extra_amount), 2);
        $priorDelivery = round((float) $priors->sum('delivery_amount'), 2);

        return [
            'channel' => OrderRefund::CHANNEL_FRESH_MARKET,
            'order_id' => (int) $order->id,
            'order_number' => $order->order_number,
            'phase' => $phase,
            'phase_label' => $phase ? (new OrderRefund(['phase' => $phase]))->phase_label : null,
            'refundable' => $blocked === null,
            'blocked_reason' => $blocked,
            'refund_status' => $order->getAttribute('refund_status'),
            'goods_paid' => round((float) $order->total_amount, 2),
            'goods_refunded' => $priorGoods,
            'goods_remaining' => round(max(0.0, (float) $order->total_amount - $priorGoods), 2),
            'delivery' => [
                'fee' => round((float) $order->delivery_fee, 2),
                'refunded' => $priorDelivery,
                'remaining' => round(max(0.0, (float) $order->delivery_fee - $priorDelivery), 2),
                'refundable' => $order->delivery_type === 'rider' && $this->riderCompleted($order) && (float) $order->delivery_fee - $priorDelivery > 0,
                'admin_only' => true,
            ],
            'seller_direct_allowed' => $phase !== null && $this->sellerMayRefund($order, $phase),
            'lines' => $order->items->map(fn (FreshMarketOrderItem $item) => [
                'item_id' => (int) $item->id,
                'title' => $item->title,
                'unit' => $item->unit,
                'options_label' => $item->optionsLabel(),
                'quantity' => (int) $item->quantity,
                'refunded_quantity' => (int) $item->getAttribute('refunded_quantity'),
                'remaining_quantity' => max(0, (int) $item->quantity - (int) $item->getAttribute('refunded_quantity')),
                'unit_price' => round((float) $item->unit_price, 2),
                'line_total' => round((float) $item->line_total, 2),
                'refunded_amount' => round((float) $item->getAttribute('refunded_amount'), 2),
            ])->values()->all(),
            'refunds' => $priors->map(fn (OrderRefund $r) => $r->toApiArray(true))->values()->all(),
        ];
    }

    /**
     * ร้านคืนเงินเองได้ไหมในช่วงนี้ (ก่อนปล่อยเงิน = ได้ · หลังปล่อยเงิน = ตามหน้าต่างเวลาที่ตั้งไว้)
     */
    public function sellerMayRefund(FreshMarketOrder $order, string $phase): bool
    {
        if ($phase !== OrderRefund::PHASE_AFTER_RELEASE) {
            return true;
        }

        return $this->policy->sellerMayRefundAfterRelease($order->completed_at);
    }

    /**
     * ยอดต้นทุนไรเดอร์ที่ร้านถูกหักไปแล้วตอนคืนเงินบางส่วน (ก่อนปล่อยเงิน) — FreshMarketService::clawbackRiderCosts หักลบออก
     */
    public static function riderCostAlreadyCollected(FreshMarketOrder $order, int $sellerUserId): float
    {
        $paid = (float) WalletTransaction::where('reference_type', self::REF_SELLER_RIDER_COST)
            ->where('reference_id', $order->id)
            ->where('user_id', $sellerUserId)
            ->where('status', 'completed')
            ->sum('amount');
        $returned = (float) WalletTransaction::where('reference_type', self::REF_SELLER_RIDER_COST_RETURN)
            ->where('reference_id', $order->id)
            ->where('user_id', $sellerUserId)
            ->where('status', 'completed')
            ->sum('amount');
        $debts = (float) WalletDebt::where('source_type', self::DEBT_SOURCE_RIDER_COST)
            ->where('source_id', $order->id)
            ->where('user_id', $sellerUserId)
            ->whereIn('status', [WalletDebt::STATUS_ACTIVE, WalletDebt::STATUS_PAID])
            ->sum('original_amount');

        return round(max(0.0, $paid - $returned + $debts), 2);
    }

    /**
     * ยกเลิกออเดอร์ก่อนไรเดอร์ส่งสำเร็จ (ไรเดอร์ไม่ได้โบนัส/ค่าส่งที่ร้านออก) → คืนเงินที่หักร้านไว้ตอนคืนบางส่วน
     *
     * เรียกจาก FreshMarketService::cancelOrder ภายใน transaction ที่ล็อกออเดอร์แล้ว · ทำซ้ำไม่คืนซ้ำ
     */
    public function returnRiderCostShortfallOnCancel(FreshMarketOrder $locked): float
    {
        if ($this->riderCompleted($locked)) {
            return 0.0;
        }

        $sellerUser = $locked->seller?->user;
        if (! $sellerUser) {
            return 0.0;
        }

        // หนี้ที่ยังไม่ได้จ่าย → ยกเลิก (ไม่ต้องจ่ายแล้ว)
        foreach (WalletDebt::where('source_type', self::DEBT_SOURCE_RIDER_COST)->where('source_id', $locked->id)
            ->where('status', WalletDebt::STATUS_ACTIVE)->lockForUpdate()->get() as $debt) {
            $debt->cancel();
        }
        // หนี้ที่ถูกหักจากยอดขายรอบก่อนไปแล้ว = ร้านจ่ายแล้วเหมือนกัน → คืนด้วย
        $collected = (float) WalletDebt::where('source_type', self::DEBT_SOURCE_RIDER_COST)->where('source_id', $locked->id)
            ->where('user_id', $sellerUser->id)->sum('deducted_amount');

        $paid = (float) WalletTransaction::where('reference_type', self::REF_SELLER_RIDER_COST)
            ->where('reference_id', $locked->id)->where('user_id', $sellerUser->id)->where('status', 'completed')->sum('amount');
        $returned = (float) WalletTransaction::where('reference_type', self::REF_SELLER_RIDER_COST_RETURN)
            ->where('reference_id', $locked->id)->where('user_id', $sellerUser->id)->where('status', 'completed')->sum('amount');
        $due = round($paid + $collected - $returned, 2);

        if ($due <= 0) {
            return 0.0;
        }

        try {
            $this->ledger->creditUser($sellerUser, $due, 'คืนเงินที่หักไว้ (ค่าไรเดอร์ที่ร้านออก) — ออเดอร์ตลาดไทยพร้อมถูกยกเลิก #'.$locked->order_number,
                self::REF_SELLER_RIDER_COST_RETURN, (int) $locked->id, ['order_number' => $locked->order_number], 'refund', Wallet::TYPE_MARKET);
        } catch (RefundException $e) {
            Log::error('FreshMarketRefund: คืนเงินที่หักร้านไว้ไม่ได้ (กระเป๋าร้านถูกระงับ)', ['order_id' => $locked->id, 'amount' => $due]);

            return 0.0;
        }

        return $due;
    }

    /**
     * ยกเลิกออเดอร์หลังแพลตฟอร์มเคยออกเงินชดเชย → ยอดชดเชยถูกนับรวมในยอดคืนเต็มแล้ว คืนเงินก้อนนั้นเข้ากระเป๋า fee
     *
     * เรียกจาก FreshMarketService::cancelOrder ภายใน transaction ที่ล็อกออเดอร์แล้ว (สถานะ cancelled กันเรียกซ้ำ)
     */
    public function returnPlatformGoodwillOnCancel(FreshMarketOrder $locked): float
    {
        $left = OrderRefund::platformGoodwillLeft(OrderRefund::forOrder(OrderRefund::CHANNEL_FRESH_MARKET, (int) $locked->id)->get());
        if ($left > 0) {
            $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $left, self::PLATFORM_GOODWILL_RETURN, FreshMarketOrder::class, (int) $locked->id,
                ['order_number' => $locked->order_number], 'เงินชดเชยที่แพลตฟอร์มออกไว้ รวมอยู่ในยอดคืนแล้ว ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number);
        }

        return $left;
    }

    // ╔══════════════════════════════════════════╗
    // ║  คืนเงิน                                  ║
    // ╚══════════════════════════════════════════╝

    /**
     * คืนเงินบางรายการ / ส่วนที่เหลือทั้งหมด
     *
     * @param  array{lines?: array<int, array{item_id: int, quantity: int}>, all_remaining?: bool, extra_amount?: float|string,
     *               refund_delivery?: bool, reason?: string, idempotency_key?: string, request_id?: int}  $input
     * @param  string  $role  admin | seller | system
     *
     * @throws RefundException
     */
    public function refund(FreshMarketOrder $order, array $input, string $role, ?User $actor = null): OrderRefund
    {
        if (! in_array($role, ['admin', 'seller', 'system'], true)) {
            throw RefundException::make('FORBIDDEN', 'ไม่มีสิทธิ์คืนเงินออเดอร์นี้', 403);
        }

        $extra = $this->normalizeMoney($input['extra_amount'] ?? 0, 'ยอดเงินชดเชยเพิ่ม');
        $extraPayer = $this->extraPayer($input, $role);
        $restock = filter_var($input['restock'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $refundDelivery = filter_var($input['refund_delivery'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $reason = $this->normalizeReason($input['reason'] ?? null);
        $key = $this->normalizeIdempotencyKey($input['idempotency_key'] ?? null);
        $requestId = isset($input['request_id']) ? (int) $input['request_id'] : null;
        $allRemaining = filter_var($input['all_remaining'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $lines = $allRemaining ? $this->remainingLines($order) : $this->normalizeLines($input['lines'] ?? []);

        if ($refundDelivery && $role !== 'admin') {
            throw RefundException::make('FORBIDDEN', 'คืนค่าส่งได้เฉพาะแอดมิน (แพลตฟอร์มเป็นผู้รับภาระ ไม่เรียกคืนจากไรเดอร์)', 403);
        }

        if ($lines === [] && $extra <= 0 && ! $refundDelivery) {
            throw RefundException::make('NOTHING_TO_REFUND', 'กรุณาเลือกรายการสินค้าหรือระบุยอดที่ต้องการคืน', 422);
        }

        if ($role === 'seller') {
            $this->assertSellerOwns($order, $actor);
        }

        // คืนครบทุกรายการก่อนร้านส่งมอบของ → ยกเลิกออเดอร์ทั้งใบ (คืนสต็อก + ยกเลิกไรเดอร์) ผ่านทางยกเลิกเดิม
        // (ต้องมีเงินเข้าระบบแล้วเท่านั้น — COD ที่ยังไม่จ่าย = ปฏิเสธ ไม่ยกเลิกออเดอร์แทนผู้ใช้)
        if ($extra <= 0 && ! $refundDelivery && $lines !== [] && $this->coversAllRemaining($order, $lines)
            && in_array($order->order_status, self::BEFORE_HANDOVER_STATUSES, true)) {
            if (! $this->findByKey($order, $key)) {
                $this->phaseOf($order);
            }

            return $this->refundByCancel($order, $lines, $role, $actor, $reason, $key, $requestId);
        }

        try {
            [$refund, $sellerIds] = DB::transaction(fn () => $this->refundLocked($order, $lines, $extra, $refundDelivery, $role, $actor, $reason, $key, $requestId, $extraPayer, $restock), TransactionGuard::ATTEMPTS);
        } catch (QueryException $e) {
            // คำขอซ้ำพร้อมกันด้วย key เดิม → ตัวที่แพ้ unique index อ่านแถวของตัวที่ชนะ
            $existing = $this->findByKey($order, $key);
            if ($existing) {
                $existing->replayed = true;

                return $existing;
            }

            throw $e;
        }

        if (! $refund->replayed) {
            $this->notifier->refunded($refund, $sellerIds);

            Log::info('FreshMarketRefund: คืนเงินแล้ว', [
                'order_id' => $order->id,
                'refund_id' => $refund->id,
                'role' => $role,
                'actor_id' => $actor?->id,
                'total' => (float) $refund->total_amount,
                'phase' => $refund->phase,
                'is_full' => (bool) $refund->is_full,
            ]);
        }

        return $refund;
    }

    /**
     * งานจริงภายใต้ล็อกออเดอร์
     *
     * @param  array<int, int>  $lines
     * @return array{0: OrderRefund, 1: array<int, int>}
     */
    protected function refundLocked(
        FreshMarketOrder $order,
        array $lines,
        float $extra,
        bool $refundDelivery,
        string $role,
        ?User $actor,
        string $reason,
        string $key,
        ?int $requestId,
        string $extraPayer = OrderRefund::PAYER_SELLER,
        bool $restock = false
    ): array {
        /** @var FreshMarketOrder|null $locked */
        $locked = FreshMarketOrder::whereKey($order->id)->lockForUpdate()->first();
        if (! $locked) {
            throw RefundException::make('ORDER_NOT_FOUND', 'ไม่พบออเดอร์', 404);
        }

        if ($existing = $this->findByKey($locked, $key)) {
            $existing->replayed = true;

            return [$existing, []];
        }

        $phase = $this->phaseOf($locked);

        if ($role === 'seller' && ! $this->sellerMayRefund($locked, $phase)) {
            throw RefundException::make('SELLER_NEEDS_APPROVAL', 'ออเดอร์นี้ปล่อยเงินให้ร้านแล้ว การคืนเงินต้องให้แอดมินอนุมัติ — ระบบจะส่งคำขอให้แอดมิน', 403);
        }

        $sellerUser = $locked->seller?->user;
        if (! $sellerUser) {
            throw RefundException::make('SELLER_NOT_FOUND', 'ไม่พบบัญชีร้านของออเดอร์นี้ กรุณาติดต่อผู้ดูแลระบบ', 409);
        }

        $buyer = User::withTrashed()->find($locked->buyer_id);
        if (! $buyer) {
            throw RefundException::make('BUYER_NOT_FOUND', 'ไม่พบบัญชีผู้ซื้อสำหรับคืนเงิน', 409);
        }

        $items = FreshMarketOrderItem::where('order_id', $locked->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($lines !== [] && $items->isEmpty()) {
            throw RefundException::make('LEGACY_ORDER', 'ออเดอร์รุ่นเก่าไม่มีรายการสินค้าแยก — ใช้การยกเลิกออเดอร์ หรือคืนเป็นยอดเงินชดเชยแทน', 422);
        }

        $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_FRESH_MARKET, (int) $locked->id)->get();
        $priorByItem = $this->priorByItem($priors);

        // ---------- ยอดต่อบรรทัด (snapshot ตอนสั่ง) ----------
        $rows = [];
        foreach ($lines as $itemId => $qty) {
            /** @var FreshMarketOrderItem|null $item */
            $item = $items->get($itemId);
            if (! $item) {
                throw RefundException::make('ITEM_NOT_FOUND', 'ไม่พบรายการสินค้านี้ในออเดอร์', 422);
            }

            $refundedQty = (int) $item->getAttribute('refunded_quantity');
            $remainingQty = max(0, (int) $item->quantity - $refundedQty);
            if ($qty > $remainingQty) {
                throw RefundException::make('OVER_QUANTITY', 'รายการ "'.$item->title.'" คืนได้อีกไม่เกิน '.$remainingQty.' '.($item->unit ?: 'ชิ้น'), 422);
            }

            $prior = $priorByItem[$itemId] ?? ['gp' => 0.0, 'cashback' => 0.0];
            $amount = RefundMath::portion((float) $item->line_total, (int) $item->quantity, $refundedQty, (float) $item->getAttribute('refunded_amount'), $qty);
            $gp = min($amount, RefundMath::portion((float) $item->platform_fee, (int) $item->quantity, $refundedQty, $prior['gp'], $qty));
            $cashback = RefundMath::portion((float) $item->cashback_amount, (int) $item->quantity, $refundedQty, $prior['cashback'], $qty);

            $rows[] = [
                'item_id' => (int) $item->id,
                'title' => $item->title,
                'quantity' => $qty,
                'amount' => $amount,
                'gp' => round($gp, 2),
                'cashback' => $cashback,
            ];
        }

        $itemsGross = round(array_sum(array_column($rows, 'amount')), 2);
        $gpTotal = round(array_sum(array_column($rows, 'gp')), 2);
        $cashbackPlanned = round(array_sum(array_column($rows, 'cashback')), 2);

        // ---------- เพดาน: ไม่เกินที่ผู้ซื้อจ่าย − ที่คืนไปแล้ว ----------
        $priorGoods = round((float) $priors->sum(fn (OrderRefund $r) => (float) $r->items_amount + (float) $r->extra_amount), 2);
        $priorExtra = round((float) $priors->sum('extra_amount'), 2);
        $priorAdj = round((float) $priors->sum(fn (OrderRefund $r) => (float) data_get($r->ledger, 'goodwill_overlap', 0)), 2);
        $remainingGoods = round(max(0.0, (float) $locked->total_amount - $priorGoods), 2);

        // เคยให้เงินชดเชยไปแล้ว แล้วมาคืนรายการ → ส่วนที่ซ้อนกัน (ร้านจ่ายไปแล้วตอนชดเชย) ไม่คืนซ้ำ
        $overlap = 0.0;
        if ($itemsGross > $remainingGoods) {
            $overlap = round($itemsGross - $remainingGoods, 2);
            if ($extra > 0 || $overlap > round($priorExtra - $priorAdj, 2) + 0.01) {
                throw RefundException::make('OVER_CAP', 'ยอดคืนเกินยอดที่ผู้ซื้อจ่าย (คืนค่าสินค้าได้อีกไม่เกิน ฿'.number_format($remainingGoods, 2).')', 422);
            }
        }
        $itemsToBuyer = round($itemsGross - $overlap, 2);

        if ($extra > round($remainingGoods - $itemsToBuyer, 2) + 0.001) {
            throw RefundException::make('OVER_CAP', 'เงินชดเชยเพิ่มได้ไม่เกิน ฿'.number_format(max(0.0, $remainingGoods - $itemsToBuyer), 2).' (ไม่เกินยอดที่ผู้ซื้อจ่าย)', 422);
        }

        $riderCosts = $locked->settlement_deferred
            ? round(max(0.0, (float) $locked->rider_bonus_amount) + max(0.0, (float) $locked->delivery_subsidy_amount), 2)
            : 0.0;
        // เงินชดเชย: ใครกดคนนั้นออก · ส่วนที่ซ้อนกับการคืนรายการ → คืนให้คนที่เคยออก (แบ่งตามที่ออกไว้)
        $extraPlatform = $extraPayer === OrderRefund::PAYER_PLATFORM ? $extra : 0.0;
        $extraSeller = round($extra - $extraPlatform, 2);
        $platformLeft = OrderRefund::platformGoodwillLeft($priors);
        $overlapPlatform = (float) RefundMath::allocate($overlap, [
            'seller' => max(0.0, $priorExtra - $priorAdj - $platformLeft),
            'platform' => $platformLeft,
        ])['platform'];
        $overlapSeller = round($overlap - $overlapPlatform, 2);
        $sellerShare = round($itemsGross - $gpTotal + $extraSeller - $overlapSeller, 2);

        // ก่อนปล่อยเงิน: เงินชดเชยต้องไม่เกินรายได้ที่ร้านรอรับ (กันหักร้านเกินรายได้ของออเดอร์)
        if ($phase === OrderRefund::PHASE_BEFORE_RELEASE && $extraSeller > 0) {
            $room = round(max(0.0, (float) $locked->seller_earning - $riderCosts) - ($itemsGross - $gpTotal - $overlapSeller), 2);
            if ($extraSeller > max(0.0, $room) + 0.001) {
                throw RefundException::make('OVER_CAP', 'ก่อนปล่อยเงินให้ร้าน เงินชดเชยเพิ่มได้ไม่เกินรายได้ที่ร้านรอรับ ฿'.number_format(max(0.0, $room), 2), 422);
            }
        }

        $delivery = 0.0;
        if ($refundDelivery) {
            $priorDelivery = round((float) $priors->sum('delivery_amount'), 2);
            $delivery = round(max(0.0, (float) $locked->delivery_fee - $priorDelivery), 2);

            if ($locked->delivery_type !== 'rider' || ! $this->riderCompleted($locked)) {
                throw RefundException::make('DELIVERY_NOT_REFUNDABLE', 'คืนค่าส่งได้เฉพาะออเดอร์ที่ไรเดอร์ส่งสำเร็จแล้ว (ยังไม่ส่ง = ยกเลิกออเดอร์แทน)', 422);
            }
            if ($delivery <= 0) {
                throw RefundException::make('DELIVERY_ALREADY_REFUNDED', 'คืนค่าส่งของออเดอร์นี้ไปแล้ว', 409);
            }
        }

        $total = round($itemsToBuyer + $extra + $delivery, 2);
        if ($total <= 0) {
            throw RefundException::make('NOTHING_TO_REFUND', 'ไม่มียอดที่คืนได้แล้ว', 422);
        }

        $isFull = $items->isNotEmpty() && $items->every(function (FreshMarketOrderItem $item) use ($lines) {
            return (int) $item->getAttribute('refunded_quantity') + (int) ($lines[(int) $item->id] ?? 0) >= (int) $item->quantity;
        });

        $refund = OrderRefund::create([
            'channel' => OrderRefund::CHANNEL_FRESH_MARKET,
            'order_id' => (int) $locked->id,
            'order_number' => $locked->order_number,
            'buyer_id' => (int) $locked->buyer_id,
            'request_id' => $requestId,
            'idempotency_key' => $key,
            'phase' => $phase,
            'is_full' => $isFull,
            'items_amount' => $itemsToBuyer,
            'extra_amount' => $extra,
            'extra_funded_by' => $extra > 0 ? $extraPayer : null,
            'restocked' => $restock && $rows !== [],
            'delivery_amount' => $delivery,
            'total_amount' => $total,
            'refund_method' => OrderRefund::METHOD_WALLET,
            'payout_status' => OrderRefund::PAYOUT_COMPLETED,
            'initiated_role' => $role,
            'initiated_by' => $actor?->id,
            'reason' => $reason,
            'lines' => $rows,
        ]);

        $ledger = ['goodwill_overlap' => $overlap, 'platform_extra' => $extraPlatform, 'platform_overlap' => $overlapPlatform, 'wallet_tx' => [], 'platform_tx' => [], 'debts' => []];
        $money = [
            'gp_reversed' => $gpTotal,
            'cashback_clawback' => 0.0,
            'seller_held_reduced' => 0.0,
            'seller_wallet_clawback' => 0.0,
            'seller_debt' => 0.0,
            'referral_clawback' => 0.0,
            'share_clawback' => 0.0,
            'platform_borne' => 0.0,
        ];
        $meta = ['order_number' => $locked->order_number, 'refund_id' => (int) $refund->id, 'reason' => mb_substr($reason, 0, 255)];

        // ---------- 1) เงินคืนผู้ซื้อ ----------
        $goods = round($itemsToBuyer + $extra, 2);
        if ($goods > 0) {
            $tx = $this->ledger->creditUser($buyer, $goods, 'คืนเงินตลาดไทยพร้อม #'.$locked->order_number.': '.$reason, self::REF_REFUND, (int) $locked->id, $meta + ['by' => $role, 'actor_id' => $actor?->id]);
            $ledger['wallet_tx'][] = $tx?->id;
        }
        if ($delivery > 0) {
            $tx = $this->ledger->creditUser($buyer, $delivery, 'คืนค่าส่งตลาดไทยพร้อม #'.$locked->order_number.' (แพลตฟอร์มรับภาระ)', self::REF_REFUND_DELIVERY, (int) $locked->id, $meta);
            $ledger['wallet_tx'][] = $tx?->id;

            // แพลตฟอร์มรับภาระค่าส่ง (ไรเดอร์ได้ค่าส่งไปแล้ว ไม่เรียกคืน) — กระเป๋า fee ไม่พอ = รายจ่ายค้างจ่าย
            $out = $this->ledger->platformOut(PlatformWallet::getFeeWallet(), $delivery, self::PLATFORM_DELIVERY_REFUND, 'OrderRefund', (int) $refund->id,
                $meta, 'คืนค่าส่งผู้ซื้อ (แพลตฟอร์มรับภาระ) ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number, (int) $locked->buyer_id);
            $ledger['platform_tx'][] = $out['tx_id'];
            $money['platform_borne'] = round($money['platform_borne'] + $delivery, 2);
        }

        if ($extraPlatform > 0) {
            $out = $this->ledger->platformOut(PlatformWallet::getFeeWallet(), $extraPlatform, self::PLATFORM_GOODWILL, 'OrderRefund', (int) $refund->id,
                $meta, 'เงินชดเชยลูกค้า (แอดมินให้ แพลตฟอร์มออก) ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number, (int) $locked->buyer_id);
            $ledger['platform_tx'][] = $out['tx_id'];
            $money['platform_borne'] = round($money['platform_borne'] + $extraPlatform, 2);
        }
        if ($overlapPlatform > 0) {
            $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $overlapPlatform, self::PLATFORM_GOODWILL_RETURN, 'OrderRefund', (int) $refund->id,
                $meta, 'เงินชดเชยที่แพลตฟอร์มออกไว้ รวมอยู่ในยอดคืนรายการแล้ว ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number);
            $ledger['platform_tx'][] = $tx?->id;
        }
        // ส่วนที่ร้านต้องรับผิดชอบเต็มก่อนหัก GP (ไม่รวมเงินชดเชยของแพลตฟอร์ม)
        $sellerGross = round($itemsGross + $extraSeller - $overlapSeller, 2);

        // ---------- 2) ฝั่งร้าน + GP ตามช่วงเวลา ----------
        if ($phase === OrderRefund::PHASE_BEFORE_RELEASE) {
            $room = round(max(0.0, (float) $locked->seller_earning - $riderCosts), 2);
            $reduce = round(min($sellerShare, $room), 2);
            $shortfall = round($sellerShare - $reduce, 2);

            $locked->seller_earning = round((float) $locked->seller_earning - $reduce, 2);
            $money['seller_held_reduced'] = $reduce;

            if ($shortfall > 0) {
                $res = $this->ledger->deductOrDebt(
                    (int) $sellerUser->id, $shortfall, self::REF_SELLER_RIDER_COST, (int) $locked->id,
                    'หักค่าไรเดอร์ที่ร้านออก (เงินพักไม่พอหลังคืนเงินลูกค้า) — ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
                    self::DEBT_SOURCE_RIDER_COST, (int) $locked->id,
                    'ค่าไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) ส่วนที่เงินพักไม่พอหลังคืนเงินลูกค้า ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
                    $actor?->id, $meta, 1, Wallet::TYPE_MARKET
                );
                $this->collect($res, $money, $ledger);
            }
        } elseif ($phase === OrderRefund::PHASE_SELLER_CASH) {
            // COD นัดรับ: ร้านถือเงินสดเต็มจำนวน GP ยังไม่ถูกเก็บ → หักร้านเต็มยอดค่าสินค้า + GP ที่จะเก็บตอนปิดลดลง
            $res = $this->ledger->deductOrDebt(
                (int) $sellerUser->id, $sellerGross, self::REF_SELLER_CLAWBACK, (int) $locked->id,
                'หักเงินคืนลูกค้า (ร้านรับเงินสดไว้) — ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
                self::DEBT_SOURCE_REFUND, (int) $refund->id,
                'เงินคืนลูกค้าออเดอร์ตลาดไทยพร้อม #'.$locked->order_number.' (ร้านรับเงินสดไว้แล้ว)',
                $actor?->id, $meta, 1, Wallet::TYPE_MARKET
            );
            $this->collect($res, $money, $ledger);
        } else {
            // หลังปล่อยเงิน: GP ที่แพลตฟอร์มได้รับจริงคืนจากกระเป๋า fee · COD ที่ GP ยังเป็นหนี้ = ลดหนี้แทน
            [$gpFromFee, $debtReduced] = $this->reverseGpAfterRelease($locked, $refund, $gpTotal, $priors, $meta, $ledger, $money, $actor);
            $sellerDebit = round($sellerGross - $gpFromFee, 2);
            $ledger['gp_from_fee'] = $gpFromFee;
            $ledger['gp_debt_reduced'] = $debtReduced;

            if ($sellerDebit > 0) {
                $res = $this->ledger->deductOrDebt(
                    (int) $sellerUser->id, $sellerDebit, self::REF_SELLER_CLAWBACK, (int) $locked->id,
                    'หักคืนรายได้ (ลูกค้าได้รับเงินคืน) — ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
                    self::DEBT_SOURCE_REFUND, (int) $refund->id,
                    'หักคืนรายได้จากออเดอร์ตลาดไทยพร้อม #'.$locked->order_number.' (ลูกค้าได้รับเงินคืน): '.$reason,
                    $actor?->id, $meta, 1, Wallet::TYPE_MARKET
                );
                $this->collect($res, $money, $ledger);
            }

            $locked->seller_earning = round((float) $locked->seller_earning - $sellerShare, 2);
        }

        if ($phase !== OrderRefund::PHASE_AFTER_RELEASE && $phase !== OrderRefund::PHASE_BEFORE_RELEASE) {
            $locked->seller_earning = round((float) $locked->seller_earning - $sellerShare, 2);
        }

        $locked->platform_fee = round(max(0.0, (float) $locked->platform_fee - $gpTotal), 2);

        // ---------- 3) แคชแบ็ค ----------
        $cashbackDone = $this->handleCashback($locked, $refund, $buyer, $phase, $cashbackPlanned, $priors, $meta, $ledger, $actor);
        $money['cashback_clawback'] = $cashbackDone;

        // ---------- 4) ค่าแนะนำเพื่อน: คืนครบทั้งออเดอร์แรกที่จ่ายค่าแนะนำ → เรียกคืน ----------
        if ($isFull) {
            $money['referral_clawback'] = $this->clawbackReferral($locked, $refund, $priors, $meta, $ledger, $actor);
        }

        // ---------- 5) บันทึกผล ----------
        foreach ($rows as $row) {
            /** @var FreshMarketOrderItem $item */
            $item = $items->get($row['item_id']);
            $item->forceFill([
                'refunded_quantity' => (int) $item->getAttribute('refunded_quantity') + $row['quantity'],
                'refunded_amount' => round((float) $item->getAttribute('refunded_amount') + $row['amount'], 2),
            ])->save();
        }

        if ($restock) {
            foreach ($rows as $row) {
                $item = $items->get($row['item_id']);
                if ($item->listing_id && $item->stock_deducted) {
                    FreshMarketListing::returnRefundedStock((int) $item->listing_id, (int) $row['quantity']);
                }
            }
        }

        $locked->refunded_amount = round((float) $locked->refunded_amount + $total, 2);
        $locked->forceFill([
            'refunded_delivery_amount' => round((float) $locked->getAttribute('refunded_delivery_amount') + $delivery, 2),
            'refund_status' => $isFull ? 'full' : 'partial',
            'last_refunded_at' => now(),
        ]);

        // ปล่อยเงินแล้ว + คืนครบ = ป้ายชำระเงิน "คืนเงินแล้ว" (สถานะออเดอร์ยังเป็น "เสร็จสิ้น" ตามจริง)
        if ($isFull && $phase === OrderRefund::PHASE_AFTER_RELEASE) {
            $locked->payment_status = 'refunded';
        }

        $locked->appendHistory([
            'action' => 'refund',
            'from' => $locked->order_status,
            'to' => $locked->order_status,
            'by' => $role,
            'user_id' => $actor?->id,
            'reason' => $reason,
            'meta' => array_filter([
                'refund_id' => (int) $refund->id,
                'total' => $total,
                'lines' => count($rows),
                'delivery' => $delivery > 0 ? $delivery : null,
                'full' => $isFull ?: null,
            ]),
        ]);
        $locked->save();

        $refund->forceFill($money + ['ledger' => $ledger])->save();
        $order->setRawAttributes($locked->getAttributes(), true);

        return [$refund->fresh(), [(int) $sellerUser->id]];
    }

    /**
     * คืน GP หลังปล่อยเงิน: COD ที่ GP ยังเป็นหนี้ → ลดหนี้ก่อน · ส่วนที่แพลตฟอร์มได้รับจริง → คืนจากกระเป๋า fee
     *
     * @return array{0: float, 1: float} [GP ที่คืนจากกระเป๋า fee, หนี้ GP ที่ลดให้]
     */
    protected function reverseGpAfterRelease(FreshMarketOrder $locked, OrderRefund $refund, float $gp, $priors, array $meta, array &$ledger, array &$money, ?User $actor = null): array
    {
        if ($gp <= 0) {
            return [0.0, 0.0];
        }

        $debtReduced = 0.0;
        $debt = WalletDebt::where('source_type', FreshMarketService::DEBT_SOURCE_GP)
            ->where('source_id', $locked->id)
            ->where('status', WalletDebt::STATUS_ACTIVE)
            ->lockForUpdate()
            ->first();

        if ($debt && (float) $debt->remaining_amount > 0) {
            $debtReduced = round(min($gp, (float) $debt->remaining_amount), 2);
            $remaining = round((float) $debt->remaining_amount - $debtReduced, 2);
            $history = $debt->metadata['refund_adjustments'] ?? [];
            $history[] = ['refund_id' => (int) $refund->id, 'amount' => $debtReduced, 'at' => now()->toIso8601String()];

            $debt->forceFill([
                'original_amount' => round((float) $debt->original_amount - $debtReduced, 2),
                'remaining_amount' => $remaining,
                'status' => $remaining > 0 ? WalletDebt::STATUS_ACTIVE : ((float) $debt->deducted_amount > 0 ? WalletDebt::STATUS_PAID : WalletDebt::STATUS_CANCELLED),
                'fully_paid_at' => $remaining > 0 ? null : ((float) $debt->deducted_amount > 0 ? now() : null),
                'metadata' => array_merge($debt->metadata ?? [], ['refund_adjustments' => $history]),
            ])->save();
            $ledger['debts'][] = ['gp_debt_reduced' => (int) $debt->id, 'amount' => $debtReduced];
        }

        // GP ที่แพลตฟอร์มได้รับจริงของออเดอร์นี้ − ที่คืนไปแล้วในครั้งก่อน
        $received = (float) PlatformTransaction::where('source_type', FreshMarketOrder::class)
            ->where('source_id', $locked->id)
            ->where('sub_type', FreshMarketService::PLATFORM_GP)
            ->where('type', PlatformTransaction::TYPE_INCOME)
            ->where('status', 'completed')
            ->sum('amount');
        $received += (float) WalletDebt::where('source_type', FreshMarketService::DEBT_SOURCE_GP)->where('source_id', $locked->id)->sum('deducted_amount');
        $priorFee = (float) $priors->sum(fn (OrderRefund $r) => (float) data_get($r->ledger, 'gp_from_fee', 0));
        $gpFromFee = round(max(0.0, min($gp - $debtReduced, $received - $priorFee)), 2);

        if ($gpFromFee > 0) {
            // ส่วนแบ่ง GP ที่จ่ายออกไปแล้ว → เรียกคืนตามสัดส่วน GP ที่คืน ก่อนจ่าย GP ออกจากกระเป๋า fee
            $report = app(GpSplitService::class)->reversePortion(true, (int) $locked->id, (string) $locked->order_number, $gpFromFee / round($received - $priorFee, 2),
                fn (int $userId, float $amount, int $payoutId, string $role) => $this->ledger->recoverShare(
                    $userId, $amount, self::DEBT_SOURCE_GP_SPLIT, $payoutId, self::DEBT_SOURCE_GP_SPLIT, (int) $locked->id,
                    'คืนเงินออเดอร์ตลาดไทยพร้อม #'.$locked->order_number, $actor?->id, $meta + ['role' => $role], $ledger
                ));
            $ledger['gp_split'] = $report;
            $money['share_clawback'] = $report['clawed'];

            $out = $this->ledger->platformOut(PlatformWallet::getFeeWallet(), $gpFromFee, self::PLATFORM_GP_REVERSAL, 'OrderRefund', (int) $refund->id,
                $meta + ['source_order_id' => (int) $locked->id], 'คืนค่า GP (ลูกค้าได้รับเงินคืน) ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number);
            $ledger['platform_tx'][] = $out['tx_id'];
            $money['platform_borne'] = round($money['platform_borne'] + $out['unfunded'], 2);
        }

        return [$gpFromFee, $debtReduced];
    }

    /**
     * แคชแบ็คของบรรทัดที่คืน: ยังไม่จ่าย = ลดยอดที่จะจ่าย · จ่ายแล้ว = เรียกคืนจากผู้ซื้อ (ไม่พอ = หนี้) แล้วคืนกระเป๋า fee
     */
    protected function handleCashback(FreshMarketOrder $locked, OrderRefund $refund, User $buyer, string $phase, float $planned, $priors, array $meta, array &$ledger, ?User $actor): float
    {
        if ($planned <= 0) {
            return 0.0;
        }

        $paid = (float) WalletTransaction::where('reference_type', FreshMarketService::REF_CASHBACK)
            ->where('reference_id', $locked->id)
            ->where('user_id', $buyer->id)
            ->where('status', 'completed')
            ->sum('amount');

        if ($phase !== OrderRefund::PHASE_AFTER_RELEASE || $paid <= 0) {
            // ยังไม่จ่ายแคชแบ็ค → ลดยอดที่จะจ่ายตอนปิดออเดอร์ (ไม่มีเงินขยับ)
            $locked->cashback_amount = round(max(0.0, (float) $locked->cashback_amount - $planned), 2);

            return 0.0;
        }

        $priorClawed = (float) $priors->sum('cashback_clawback');
        $claw = round(min($planned, max(0.0, $paid - $priorClawed)), 2);
        if ($claw <= 0) {
            return 0.0;
        }

        $res = $this->ledger->deductOrDebt(
            (int) $buyer->id, $claw, self::REF_CASHBACK_CLAWBACK, (int) $locked->id,
            'เรียกคืนแคชแบ็คของรายการที่คืนเงิน — ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
            self::DEBT_SOURCE_CASHBACK, (int) $refund->id,
            'แคชแบ็คของรายการที่ได้รับเงินคืน ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
            $actor?->id, $meta, 2
        );
        $ledger['wallet_tx'][] = $res['wallet_transaction_id'];
        if ($res['debt_id']) {
            $ledger['debts'][] = ['cashback' => $res['debt_id'], 'amount' => $res['debt_amount']];
        }

        if ($res['deducted'] > 0) {
            $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $res['deducted'], self::PLATFORM_CASHBACK_CLAWBACK, 'OrderRefund', (int) $refund->id,
                $meta, 'เรียกแคชแบ็คคืนจากผู้ซื้อ ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number, (int) $buyer->id);
            $ledger['platform_tx'][] = $tx?->id;
        }

        $locked->cashback_amount = round(max(0.0, (float) $locked->cashback_amount - $claw), 2);

        return $claw;
    }

    /**
     * ค่าแนะนำเพื่อนที่จ่ายจากออเดอร์นี้ (ออเดอร์แรกของผู้ถูกแนะนำ) → คืนครบทั้งออเดอร์ = เรียกคืนจากผู้แนะนำ
     */
    protected function clawbackReferral(FreshMarketOrder $locked, OrderRefund $refund, $priors, array $meta, array &$ledger, ?User $actor): float
    {
        if ($priors->sum('referral_clawback') > 0) {
            return 0.0;
        }

        $paidTx = PlatformTransaction::where('source_type', FreshMarketOrder::class)
            ->where('source_id', $locked->id)
            ->where('sub_type', FreshMarketService::PLATFORM_REFERRAL)
            ->where('type', PlatformTransaction::TYPE_EXPENSE)
            ->where('status', 'completed')
            ->first();

        if (! $paidTx || (float) $paidTx->amount <= 0) {
            return 0.0;
        }

        $referral = FreshMarketReferral::whereKey((int) data_get($paidTx->metadata, 'referral_id'))->lockForUpdate()->first();
        if (! $referral) {
            return 0.0;
        }

        $fee = round((float) $paidTx->amount, 2);
        $res = $this->ledger->deductOrDebt(
            (int) $referral->referrer_user_id, $fee, self::REF_REFERRAL_CLAWBACK, (int) $referral->id,
            'เรียกคืนค่าแนะนำเพื่อน (ออเดอร์แรกของเพื่อนได้รับเงินคืนทั้งหมด) #'.$locked->order_number,
            self::DEBT_SOURCE_REFERRAL, (int) $locked->id,
            'ค่าแนะนำเพื่อนตลาดไทยพร้อมที่ต้องคืน — ออเดอร์ #'.$locked->order_number.' ได้รับเงินคืนทั้งหมด',
            $actor?->id, $meta + ['referral_id' => (int) $referral->id], 2
        );
        $ledger['wallet_tx'][] = $res['wallet_transaction_id'];
        if ($res['debt_id']) {
            $ledger['debts'][] = ['referral' => $res['debt_id'], 'amount' => $res['debt_amount']];
        }

        if ($res['deducted'] > 0) {
            $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $res['deducted'], self::PLATFORM_REFERRAL_CLAWBACK, 'OrderRefund', (int) $refund->id,
                $meta + ['referral_id' => (int) $referral->id], 'เรียกค่าแนะนำเพื่อนคืน ออเดอร์ตลาดไทยพร้อม #'.$locked->order_number, (int) $referral->referrer_user_id);
            $ledger['platform_tx'][] = $tx?->id;
        }

        $referral->update(['commission_earned' => 0]);

        return $fee;
    }

    /**
     * คืนครบทุกรายการก่อนส่งมอบของ = ยกเลิกออเดอร์ (ทางเดิม) แล้วบันทึกเป็นการคืนเงิน 1 ครั้ง (กันซ้ำด้วย key)
     *
     * @param  array<int, int>  $lines
     */
    protected function refundByCancel(FreshMarketOrder $order, array $lines, string $role, ?User $actor, string $reason, string $key, ?int $requestId): OrderRefund
    {
        if ($existing = $this->findByKey($order, $key)) {
            $existing->replayed = true;

            return $existing;
        }

        try {
            app(FreshMarketService::class)->cancelOrder($order, $reason, $role === 'seller' ? 'seller' : 'admin', $actor);
        } catch (FreshMarketException $e) {
            throw RefundException::make($e->errorCode(), $e->getMessage(), $e->httpStatus());
        }

        return DB::transaction(function () use ($order, $lines, $role, $actor, $reason, $key, $requestId) {
            $locked = FreshMarketOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($existing = $this->findByKey($locked, $key)) {
                $existing->replayed = true;

                return $existing;
            }

            $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_FRESH_MARKET, (int) $locked->id)->get();
            if ($via = $priors->first(fn (OrderRefund $r) => (bool) data_get($r->ledger, 'via_cancel'))) {
                $via->replayed = true;

                return $via;
            }

            $delta = round(max(0.0, (float) $locked->refunded_amount - (float) $priors->sum('total_amount')), 2);
            $items = FreshMarketOrderItem::where('order_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
            $rows = [];
            foreach ($items as $item) {
                $qty = (int) ($lines[(int) $item->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $rows[] = [
                    'item_id' => (int) $item->id,
                    'title' => $item->title,
                    'quantity' => $qty,
                    'amount' => round((float) $item->line_total - (float) $item->getAttribute('refunded_amount'), 2),
                    'gp' => 0.0,
                    'cashback' => 0.0,
                ];
                $item->forceFill(['refunded_quantity' => (int) $item->quantity, 'refunded_amount' => round((float) $item->line_total, 2)])->save();
            }

            $locked->forceFill(['refund_status' => 'full', 'last_refunded_at' => now()])->save();

            $refund = OrderRefund::create([
                'channel' => OrderRefund::CHANNEL_FRESH_MARKET,
                'order_id' => (int) $locked->id,
                'order_number' => $locked->order_number,
                'buyer_id' => (int) $locked->buyer_id,
                'request_id' => $requestId,
                'idempotency_key' => $key,
                'phase' => OrderRefund::PHASE_BEFORE_RELEASE,
                'is_full' => true,
                'items_amount' => $delta,
                'total_amount' => $delta,
                'refund_method' => OrderRefund::METHOD_WALLET,
                'payout_status' => OrderRefund::PAYOUT_COMPLETED,
                'initiated_role' => $role,
                'initiated_by' => $actor?->id,
                'reason' => $reason,
                'lines' => $rows,
                'ledger' => ['via_cancel' => true, 'order_status' => $locked->order_status],
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $refund;
        });
    }

    // ╔══════════════════════════════════════════╗
    // ║  Helpers                                 ║
    // ╚══════════════════════════════════════════╝

    /**
     * ช่วงเวลาของเงินในออเดอร์ (คืนได้หรือไม่ + คืนจากไหน)
     *
     * @throws RefundException
     */
    public function phaseOf(FreshMarketOrder $order): string
    {
        if ($order->order_status === FreshMarketOrder::STATUS_CANCELLED) {
            throw RefundException::make('ORDER_CANCELLED', 'ออเดอร์นี้ถูกยกเลิกและคืนเงินตามระบบไปแล้ว', 409);
        }

        if ($order->payment_status === 'refunded' || $order->getAttribute('refund_status') === 'full') {
            throw RefundException::make('ALREADY_REFUNDED', 'ออเดอร์นี้คืนเงินครบแล้ว', 409);
        }

        if ($order->order_status === FreshMarketOrder::STATUS_COMPLETED) {
            return OrderRefund::PHASE_AFTER_RELEASE;
        }

        if ($order->payment_status === 'paid' && $order->escrow_status === 'held') {
            return OrderRefund::PHASE_BEFORE_RELEASE;
        }

        if ($order->payment_method === 'cod' && $order->delivery_type === 'pickup' && $order->order_status === FreshMarketOrder::STATUS_DELIVERED) {
            return OrderRefund::PHASE_SELLER_CASH;
        }

        throw RefundException::make('PAYMENT_NOT_COLLECTED', 'ออเดอร์นี้ยังไม่ได้รับชำระเงินเข้าระบบ จึงยังไม่มีเงินให้คืน (ยกเลิกออเดอร์แทนได้)', 409);
    }

    /**
     * @throws RefundException FORBIDDEN
     */
    public function assertSellerOwns(FreshMarketOrder $order, ?User $actor): void
    {
        $ownerId = (int) ($order->seller?->user_id ?? 0);

        if (! $actor || $ownerId === 0 || $ownerId !== (int) $actor->id) {
            throw RefundException::make('FORBIDDEN', 'คุณไม่ใช่เจ้าของร้านของออเดอร์นี้', 403);
        }
    }

    /**
     * รายการที่ยังคืนได้ทั้งหมด [item_id => จำนวนที่เหลือ]
     *
     * @return array<int, int>
     */
    public function remainingLines(FreshMarketOrder $order): array
    {
        $out = [];
        foreach (FreshMarketOrderItem::where('order_id', $order->id)->orderBy('id')->get() as $item) {
            $left = (int) $item->quantity - (int) $item->getAttribute('refunded_quantity');
            if ($left > 0) {
                $out[(int) $item->id] = $left;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $lines
     */
    protected function coversAllRemaining(FreshMarketOrder $order, array $lines): bool
    {
        $remaining = $this->remainingLines($order);

        if ($remaining === []) {
            return false;
        }

        foreach ($remaining as $itemId => $left) {
            if (($lines[$itemId] ?? 0) < $left) {
                return false;
            }
        }

        return true;
    }

    /**
     * ยอด GP/แคชแบ็คที่คืนไปแล้วต่อบรรทัด (จากประวัติการคืน)
     *
     * @return array<int, array{gp: float, cashback: float}>
     */
    protected function priorByItem($priors): array
    {
        $out = [];
        foreach ($priors as $prior) {
            foreach ($prior->lines ?? [] as $line) {
                $id = (int) ($line['item_id'] ?? 0);
                $out[$id]['gp'] = round(($out[$id]['gp'] ?? 0.0) + (float) ($line['gp'] ?? 0), 2);
                $out[$id]['cashback'] = round(($out[$id]['cashback'] ?? 0.0) + (float) ($line['cashback'] ?? 0), 2);
            }
        }

        return $out;
    }

    protected function findByKey(FreshMarketOrder $order, string $key): ?OrderRefund
    {
        return OrderRefund::where('channel', OrderRefund::CHANNEL_FRESH_MARKET)
            ->where('order_id', $order->id)
            ->where('idempotency_key', $key)
            ->first();
    }

    protected function riderCompleted(FreshMarketOrder $order): bool
    {
        return $order->rider_job_id
            && RiderJob::whereKey($order->rider_job_id)->where('status', 'completed')->exists();
    }

    /**
     * รวมผลการหักกระเป๋า/สร้างหนี้ร้านเข้าในยอดสรุป
     *
     * @param  array{deducted: float, debt_id: ?int, debt_amount: float, wallet_transaction_id: ?int}  $res
     */
    protected function collect(array $res, array &$money, array &$ledger): void
    {
        $money['seller_wallet_clawback'] = round($money['seller_wallet_clawback'] + $res['deducted'], 2);
        $money['seller_debt'] = round($money['seller_debt'] + $res['debt_amount'], 2);
        $ledger['wallet_tx'][] = $res['wallet_transaction_id'];
        if ($res['debt_id']) {
            $ledger['debts'][] = ['seller' => $res['debt_id'], 'amount' => $res['debt_amount']];
        }
    }
}
