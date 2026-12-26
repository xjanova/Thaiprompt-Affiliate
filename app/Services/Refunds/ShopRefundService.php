<?php

namespace App\Services\Refunds;

use App\Exceptions\RefundException;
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
use App\Services\GpSplitService;
use App\Services\MlmCommissionClawbackService;
use App\Services\OrderDistributionService;
use App\Services\PlatformExpenseService;
use App\Services\Refunds\Concerns\NormalizesRefundInput;
use App\Services\RefundService;
use App\Services\SellerPayoutService;
use App\Services\Wallet\WalletIncomeSource;
use App\Support\Shop\PaymentMethod;
use App\Support\TransactionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 💸 คืนเงินบางรายการของออเดอร์ร้านค้า (e-commerce)
 *
 * ตัวเลขต่อบรรทัดมาจาก snapshot ตอนแบ่งเงิน (earnings_ledger.breakdown.items[] — GP/VAT/ค่าแนะนำต่อรายการ ตามอัตราตอนนั้น)
 * ไม่คิดอัตราใหม่ · คืนครั้งที่ครบจำนวนบรรทัด = ได้ส่วนที่เหลือพอดี (RefundMath)
 *
 * ขาเงิน (ทุกขาเป็นแถวบัญชี):
 *  - ผู้ซื้อ + ยอดที่จ่ายจริงของบรรทัด (หักส่วนลดออเดอร์ตามสัดส่วน) → wallet · จ่ายด้วยเหรียญ (coins) = รอแอดมินโอนเอง (manual)
 *  - GP → คืนจากกระเป๋า fee · VAT → กระเป๋า vat · ค่าแนะนำ → กองทุน mlm_pool (ไม่พอ = รายจ่ายค้างจ่าย แพลตฟอร์มรับภาระ)
 *  - รายได้ร้าน: ยังไม่จ่าย = ลด ledger + ดึงเงินพักออกจาก seller_escrow (ไม่พอ = หักกระเป๋าร้าน/หนี้) · จ่ายแล้ว = หักกระเป๋าร้าน ไม่พอ = หนี้
 *  - ร้านทางการ = ดึงจากกระเป๋า admin_shop · ส่วนลดคูปองแพลตฟอร์ม = คืนรายจ่ายโปรตามสัดส่วน · คูปองร้าน = ลดยอดหักร้าน
 *  - แคชแบ็คที่จ่ายแล้ว → เรียกคืนจากผู้ซื้อตามสัดส่วน (ไม่พอ = หนี้) · ส่วนแบ่ง GP (CEO/คีย์แมน/20 ชั้น/กระเป๋ากลาง) + ค่าแนะนำ → เรียกคืนตามสัดส่วนทันที (ไม่พอ = หนี้)
 *  - เงินชดเชย (extra): ร้านกด = ร้านออก · แอดมินกด = แพลตฟอร์มออก (เจ้าของตัดสิน 2026-12-26)
 *  - สต็อก: ผู้กดเลือกเอง (restock) ค่าเริ่มต้นไม่คืน
 *  - ค่าส่งไม่คืน เว้นแต่แอดมินติ๊ก "คืนค่าส่ง" ของออเดอร์ไรเดอร์ที่ส่งสำเร็จแล้ว = แพลตฟอร์มรับภาระ
 *  - คืนครบทุกรายการ = คืนเต็มจำนวนผ่าน RefundService::processFullRefund (หักยอดที่คืนบางส่วนไปแล้วออก)
 *
 * ต้องแบ่งเงินแล้วก่อน (ออเดอร์ปกติ = แบ่งให้ทันที · ไรเดอร์เงินพักที่ยังไม่ส่งมอบ = คืนบางรายการไม่ได้ ยกเลิกทั้งใบแทน)
 * ความปลอดภัย: ล็อกออเดอร์ → รายการ → ledger (ลำดับเดียวกับ SellerPayoutService::releaseLedger) → แถวค่าแนะนำ → กระเป๋า · idempotency key
 */
class ShopRefundService
{
    use NormalizesRefundInput;

    public const REF_REFUND = 'OrderPartialRefund';

    public const REF_REFUND_DELIVERY = 'OrderPartialRefundDelivery';

    public const REF_SELLER_CLAWBACK = 'EarningsLedgerPartialClawback';

    public const REF_CASHBACK_CLAWBACK = 'OrderPartialCashbackClawback';

    public const PLATFORM_GP_REFUND = 'shop_gp_refund';

    public const PLATFORM_VAT_REFUND = 'shop_vat_refund';

    public const PLATFORM_POOL_REFUND = 'shop_pool_refund';

    public const PLATFORM_OFFICIAL_REFUND = 'shop_official_refund';

    public const PLATFORM_ESCROW_REFUND = 'seller_sale_partial_refund';

    public const PLATFORM_DELIVERY_REFUND = 'shop_refund_delivery';

    public const PLATFORM_DISCOUNT_REVERSAL = 'order_discount_partial_reversal';

    /** เงินชดเชยที่แอดมินให้ = แพลตฟอร์มออก */
    public const PLATFORM_GOODWILL = 'shop_refund_goodwill';

    /** เงินชดเชยของแพลตฟอร์มที่ซ้อนกับการคืนรายการภายหลัง → กลับเข้ากระเป๋า fee */
    public const PLATFORM_GOODWILL_RETURN = 'shop_refund_goodwill_return';

    public const PLATFORM_CASHBACK_REVERSAL = 'cashback_expense_partial_reversal';

    /** sub_type ที่การคืนบางส่วนย้อนออกจากกระเป๋าแพลตฟอร์ม (RefundService หักลบตอนคืนส่วนที่เหลือ) */
    public const REVERSAL_SUB_TYPES = [
        self::PLATFORM_GP_REFUND, self::PLATFORM_VAT_REFUND, self::PLATFORM_POOL_REFUND, self::PLATFORM_OFFICIAL_REFUND,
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

    /**
     * ข้อมูลก่อนคืนเงิน (หน้าแอดมิน / แอปร้าน)
     *
     * @param  int|null  $sellerId  ระบุ = แสดงเฉพาะรายการของร้านนี้
     */
    public function preview(Order $order, ?int $sellerId = null): array
    {
        $items = OrderItem::where('order_id', $order->id)->orderBy('id')->get();
        $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_SHOP, (int) $order->id)->get();
        $blocked = null;

        try {
            $this->assertRefundable($order);
        } catch (RefundException $e) {
            $blocked = $e->getMessage();
        }

        $goodsPaid = $this->goodsPaid($order, $items);
        $priorGoods = round((float) $priors->sum(fn (OrderRefund $r) => (float) $r->items_amount + (float) $r->extra_amount), 2);
        $priorDelivery = round((float) $priors->sum('delivery_amount'), 2);
        $deliveryPaid = round(max(0.0, (float) $order->shipping_fee - (float) ($order->shipping_discount ?? 0)), 2);

        return [
            'channel' => OrderRefund::CHANNEL_SHOP,
            'order_id' => (int) $order->id,
            'order_number' => $order->order_number,
            'refundable' => $blocked === null,
            'blocked_reason' => $blocked,
            'refund_status' => $order->getAttribute('refund_status'),
            'payment_method' => $order->payment_method,
            'refund_method' => $this->refundMethodFor($order),
            'goods_paid' => $goodsPaid,
            'goods_refunded' => $priorGoods,
            'goods_remaining' => round(max(0.0, $goodsPaid - $priorGoods), 2),
            'delivery' => [
                'fee' => $deliveryPaid,
                'refunded' => $priorDelivery,
                'remaining' => round(max(0.0, $deliveryPaid - $priorDelivery), 2),
                'refundable' => $order->isRiderDelivery() && RiderJob::forSource($order)->where('status', 'completed')->exists() && $deliveryPaid - $priorDelivery > 0,
                'admin_only' => true,
            ],
            'lines' => $items
                ->filter(fn (OrderItem $i) => $sellerId === null || (int) $i->seller_id === $sellerId)
                ->map(fn (OrderItem $i) => [
                    'item_id' => (int) $i->id,
                    'title' => $i->product_name,
                    'seller_id' => (int) $i->seller_id,
                    'quantity' => (int) $i->quantity,
                    'refunded_quantity' => (int) $i->getAttribute('refunded_quantity'),
                    'remaining_quantity' => max(0, (int) $i->quantity - (int) $i->getAttribute('refunded_quantity')),
                    'unit_price' => round((float) $i->unit_price, 2),
                    'line_total' => round((float) $i->total, 2),
                    'refunded_amount' => round((float) $i->getAttribute('refunded_amount'), 2),
                ])->values()->all(),
            'refunds' => $priors->map(fn (OrderRefund $r) => $r->toApiArray(true))->values()->all(),
        ];
    }

    /**
     * คืนเงินบางรายการ (หรือส่วนที่เหลือทั้งหมด → ส่งต่อ RefundService::processFullRefund)
     *
     * @param  array{lines?: array, all_remaining?: bool, extra_amount?: mixed, refund_delivery?: bool, reason?: string, idempotency_key?: string, request_id?: int}  $input
     * @param  string  $role  admin | seller | system
     *
     * @throws RefundException
     */
    public function refund(Order $order, array $input, string $role, ?User $actor = null): OrderRefund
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
        $lines = $allRemaining ? $this->remainingLines($order, $role === 'seller' ? (int) $actor?->id : null) : $this->normalizeLines($input['lines'] ?? []);

        if ($existing = $this->findByKey($order, $key)) {
            $existing->replayed = true;

            return $existing;
        }

        if ($refundDelivery && $role !== 'admin') {
            throw RefundException::make('FORBIDDEN', 'คืนค่าส่งได้เฉพาะแอดมิน (แพลตฟอร์มเป็นผู้รับภาระ ไม่เรียกคืนจากไรเดอร์)', 403);
        }

        if ($lines === [] && $extra <= 0 && ! $refundDelivery) {
            throw RefundException::make('NOTHING_TO_REFUND', 'กรุณาเลือกรายการสินค้าหรือระบุยอดที่ต้องการคืน', 422);
        }

        $this->assertRefundable($order);

        if ($role === 'seller') {
            $this->assertSellerLines($order, $lines, $actor);

            // ตรวจหน้าต่างเวลาก่อนทุกทาง (รวมทางคืนเต็มจำนวน) — ร้านจะคืนครบทุกรายการเพื่อข้ามการอนุมัติของแอดมินไม่ได้
            $own = EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)
                ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)->where('user_id', $actor->id)->first();
            if (! $this->sellerMayRefund($own)) {
                throw RefundException::make('SELLER_NEEDS_APPROVAL', 'รายได้ของออเดอร์นี้โอนให้ร้านแล้ว การคืนเงินต้องให้แอดมินอนุมัติ — ระบบจะส่งคำขอให้แอดมิน', 403);
            }
        }

        // คืนครบทุกรายการ (ทุกร้านในออเดอร์) → คืนเต็มจำนวนทางเดิม (ยกเลิก+คืนสต็อกถ้ายังไม่ส่ง) ที่หักยอดคืนบางส่วนออกให้แล้ว
        if ($lines !== [] && $this->coversAllRemaining($order, $lines)) {
            // ทางคืนเต็มจำนวนต้องเรียกคอม MLM คืน + ปิดสถานะออเดอร์ → ค่าส่ง/เงินชดเชยให้คืนแยกก่อน (ยอดที่คืนแล้วถูกหักออกให้อัตโนมัติ)
            if ($extra > 0 || $refundDelivery) {
                throw RefundException::make('USE_FULL_REFUND', 'คืนครบทุกรายการ: กรุณาคืนค่าส่ง/เงินชดเชยแยกก่อน แล้วจึงคืนทุกรายการที่เหลือ', 422);
            }

            return $this->refundRemainingInFull($order, $role, $actor, $reason, $key, $requestId, $restock);
        }

        $this->ensureDistributed($order);

        try {
            [$refund, $sellerIds] = DB::transaction(fn () => $this->refundLocked($order, $lines, $extra, $refundDelivery, $role, $actor, $reason, $key, $requestId, $extraPayer, $restock), TransactionGuard::ATTEMPTS);
        } catch (QueryException $e) {
            if ($existing = $this->findByKey($order, $key)) {
                $existing->replayed = true;

                return $existing;
            }

            throw $e;
        }

        if (! $refund->replayed) {
            $this->notifier->refunded($refund, $sellerIds);

            Log::info('ShopRefund: คืนเงินบางรายการแล้ว', [
                'order_id' => $order->id,
                'refund_id' => $refund->id,
                'role' => $role,
                'actor_id' => $actor?->id,
                'total' => (float) $refund->total_amount,
            ]);
        }

        return $refund;
    }

    /**
     * @param  array<int, int>  $lines
     * @return array{0: OrderRefund, 1: array<int, int>}
     */
    protected function refundLocked(Order $order, array $lines, float $extra, bool $refundDelivery, string $role, ?User $actor, string $reason, string $key, ?int $requestId, string $extraPayer = OrderRefund::PAYER_SELLER, bool $restock = false): array
    {
        /** @var Order|null $locked */
        $locked = Order::whereKey($order->id)->lockForUpdate()->first();
        if (! $locked) {
            throw RefundException::make('ORDER_NOT_FOUND', 'ไม่พบคำสั่งซื้อ', 404);
        }

        if ($existing = $this->findByKey($locked, $key)) {
            $existing->replayed = true;

            return [$existing, []];
        }

        $this->assertRefundable($locked);

        $items = OrderItem::where('order_id', $locked->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $ledgers = EarningsLedger::where('source_type', 'Order')
            ->where('source_id', $locked->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (EarningsLedger $l) => (int) $l->user_id);
        $officialId = $this->officialSellerId();
        $snapshot = $this->snapshot($locked, $ledgers);
        $priors = OrderRefund::forOrder(OrderRefund::CHANNEL_SHOP, (int) $locked->id)->get();
        $priorByItem = $this->priorByItem($priors);

        $discount = $this->discountInfo($locked, $items);
        $discShares = RefundMath::allocate($discount['unabsorbed'], $items->mapWithKeys(fn (OrderItem $i) => [(int) $i->id => max(0.0, (float) $i->total)])->all());

        // ---------- ยอดต่อบรรทัด ----------
        $rows = [];
        foreach ($lines as $itemId => $qty) {
            /** @var OrderItem|null $item */
            $item = $items->get($itemId);
            if (! $item) {
                throw RefundException::make('ITEM_NOT_FOUND', 'ไม่พบรายการสินค้านี้ในคำสั่งซื้อ', 422);
            }

            $refundedQty = (int) $item->getAttribute('refunded_quantity');
            $remainingQty = max(0, (int) $item->quantity - $refundedQty);
            if ($qty > $remainingQty) {
                throw RefundException::make('OVER_QUANTITY', 'รายการ "'.$item->product_name.'" คืนได้อีกไม่เกิน '.$remainingQty.' ชิ้น', 422);
            }

            $snap = $snapshot[(int) $item->id] ?? null;
            if ($snap === null) {
                throw RefundException::make('SNAPSHOT_MISSING', 'ไม่พบข้อมูลการแบ่งเงินของรายการ "'.$item->product_name.'" กรุณาติดต่อผู้ดูแลระบบ', 409);
            }

            $p = $priorByItem[$itemId] ?? [];
            $Q = (int) $item->quantity;
            $gross = RefundMath::portion((float) $item->total, $Q, $refundedQty, (float) ($p['gross'] ?? 0), $qty);
            $paidLine = round((float) $item->total - (float) ($discShares[(int) $item->id] ?? 0), 2);
            $amount = RefundMath::portion($paidLine, $Q, $refundedQty, (float) $item->getAttribute('refunded_amount'), $qty);
            $gp = RefundMath::portion((float) $snap['gp'], $Q, $refundedQty, (float) ($p['gp'] ?? 0), $qty);
            $vat = RefundMath::portion((float) $snap['vat'], $Q, $refundedQty, (float) ($p['vat'] ?? 0), $qty);
            $pool = RefundMath::portion((float) $snap['pool'], $Q, $refundedQty, (float) ($p['pool'] ?? 0), $qty);

            $rows[] = [
                'item_id' => (int) $item->id,
                'title' => $item->product_name,
                'seller_id' => (int) $item->seller_id,
                'official' => $officialId !== null && (int) $item->seller_id === $officialId,
                'quantity' => $qty,
                'gross' => $gross,
                'amount' => $amount,
                'gp' => $gp,
                'vat' => $vat,
                'pool' => $pool,
                // ส่วนของร้าน = ยอดเต็มบรรทัด − GP − VAT − ค่าแนะนำ (ตัวถ่วงดุล → ผลรวมทุกครั้งตรงกับ snapshot พอดี)
                'net' => round($gross - $gp - $vat - $pool, 2),
                // ส่วนลดออเดอร์ของบรรทัดนี้ (ผู้ซื้อไม่ได้จ่ายส่วนนี้)
                'discount' => round($gross - $amount, 2),
            ];
        }

        $itemsGross = round(array_sum(array_column($rows, 'amount')), 2);
        $goodsPaid = $this->goodsPaid($locked, $items);
        $priorGoods = round((float) $priors->sum(fn (OrderRefund $r) => (float) $r->items_amount + (float) $r->extra_amount), 2);
        $remainingGoods = round(max(0.0, $goodsPaid - $priorGoods), 2);
        $priorExtraBySeller = $this->priorBySeller($priors, 'extra');
        $priorOverlapBySeller = $this->priorBySeller($priors, 'overlap');

        $platformGoodwillLeft = OrderRefund::platformGoodwillLeft($priors);

        $overlap = 0.0;
        if ($itemsGross > $remainingGoods) {
            $overlap = round($itemsGross - $remainingGoods, 2);
            $availableOverlap = round(array_sum($priorExtraBySeller) - array_sum($priorOverlapBySeller) + $platformGoodwillLeft, 2);
            if ($extra > 0 || $overlap > $availableOverlap + 0.01) {
                throw RefundException::make('OVER_CAP', 'ยอดคืนเกินยอดที่ผู้ซื้อจ่าย (คืนค่าสินค้าได้อีกไม่เกิน ฿'.number_format($remainingGoods, 2).')', 422);
            }
        }
        $itemsToBuyer = round($itemsGross - $overlap, 2);

        if ($extra > round($remainingGoods - $itemsToBuyer, 2) + 0.001) {
            throw RefundException::make('OVER_CAP', 'เงินชดเชยเพิ่มได้ไม่เกิน ฿'.number_format(max(0.0, $remainingGoods - $itemsToBuyer), 2).' (ไม่เกินยอดที่ผู้ซื้อจ่าย)', 422);
        }

        // เงินชดเชย: แอดมินกด = แพลตฟอร์มออก · ร้านกด (หรือร้านยื่นให้แอดมินอนุมัติ) = ร้านออก
        $extraPlatform = $extra > 0 && $extraPayer === OrderRefund::PAYER_PLATFORM ? $extra : 0.0;
        $extraBySeller = [];
        if ($extra > 0 && $extraPlatform <= 0) {
            if ($role === 'seller') {
                $extraBySeller = [(int) $actor->id => $extra];
            } else {
                $weights = [];
                foreach ($rows as $row) {
                    $weights[$row['seller_id']] = ($weights[$row['seller_id']] ?? 0) + max(0.0, $row['net']);
                }
                if (array_sum($weights) <= 0) {
                    $weights = $items->groupBy('seller_id')->map(fn ($g) => (float) $g->sum('total'))->all();
                }
                $extraBySeller = RefundMath::allocate($extra, $weights);
            }
        }

        // ส่วนที่ซ้อนกับเงินชดเชยครั้งก่อน → คืนให้คนที่เคยออกเงินชดเชย (ร้าน/แพลตฟอร์ม) ไม่หักซ้ำ
        $overlapPlatform = 0.0;
        $overlapBySeller = [];
        if ($overlap > 0) {
            $left = [];
            foreach ($priorExtraBySeller as $sid => $amt) {
                $left[$sid] = max(0.0, $amt - ($priorOverlapBySeller[$sid] ?? 0));
            }
            $left[0] = $platformGoodwillLeft; // 0 = แพลตฟอร์ม
            $overlapBySeller = RefundMath::allocate($overlap, $left);
            $overlapPlatform = round((float) ($overlapBySeller[0] ?? 0), 2);
            unset($overlapBySeller[0]);
        }

        $delivery = 0.0;
        if ($refundDelivery) {
            if (! $locked->isRiderDelivery() || ! RiderJob::forSource($locked)->where('status', 'completed')->exists()) {
                throw RefundException::make('DELIVERY_NOT_REFUNDABLE', 'คืนค่าส่งได้เฉพาะออเดอร์ที่ไรเดอร์ส่งสำเร็จแล้ว', 422);
            }
            $deliveryPaid = round(max(0.0, (float) $locked->shipping_fee - (float) ($locked->shipping_discount ?? 0)), 2);
            $delivery = round(max(0.0, $deliveryPaid - (float) $priors->sum('delivery_amount')), 2);
            if ($delivery <= 0) {
                throw RefundException::make('DELIVERY_ALREADY_REFUNDED', 'คืนค่าส่งของออเดอร์นี้ไปแล้ว', 409);
            }
        }

        $total = round($itemsToBuyer + $extra + $delivery, 2);
        if ($total <= 0) {
            throw RefundException::make('NOTHING_TO_REFUND', 'ไม่มียอดที่คืนได้แล้ว', 422);
        }

        // ---------- รวมต่อร้าน ----------
        $bySeller = [];
        $fundedBy = $discount['funded_by'];
        foreach ($rows as $row) {
            $sid = $row['seller_id'];
            $bySeller[$sid] ??= ['gross' => 0.0, 'gp' => 0.0, 'vat' => 0.0, 'pool' => 0.0, 'reverse' => 0.0, 'official' => $row['official']];
            $bySeller[$sid]['gross'] += $row['gross'];
            $bySeller[$sid]['gp'] += $row['gp'];
            $bySeller[$sid]['vat'] += $row['vat'];
            $bySeller[$sid]['pool'] += $row['pool'];
            // คูปองร้าน: ร้านรับภาระส่วนลดอยู่แล้ว → หักร้านเท่าที่ผู้ซื้อจ่ายจริง · คูปองแพลตฟอร์ม: หักร้านเต็ม แพลตฟอร์มได้รายจ่ายโปรคืน
            $bySeller[$sid]['reverse'] += $row['net'] - ($fundedBy === 'store' ? $row['discount'] : 0.0);
        }
        foreach ($extraBySeller as $sid => $amt) {
            $bySeller[$sid] ??= ['gross' => 0.0, 'gp' => 0.0, 'vat' => 0.0, 'pool' => 0.0, 'reverse' => 0.0, 'official' => $officialId !== null && (int) $sid === $officialId];
            $bySeller[$sid]['reverse'] += $amt;
        }
        foreach ($overlapBySeller as $sid => $amt) {
            if (isset($bySeller[$sid])) {
                $bySeller[$sid]['reverse'] -= $amt;
            }
        }

        $refundMethod = $this->refundMethodFor($locked);
        $phases = [];
        foreach (array_keys($bySeller) as $sid) {
            if ($bySeller[$sid]['official']) {
                continue;
            }
            $l = $ledgers->get($sid);
            $phases[] = $l && in_array($l->status, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true)
                ? OrderRefund::PHASE_AFTER_RELEASE : OrderRefund::PHASE_BEFORE_RELEASE;
        }
        $phases = array_values(array_unique($phases));
        $phase = count($phases) > 1 ? OrderRefund::PHASE_MIXED : ($phases[0] ?? OrderRefund::PHASE_BEFORE_RELEASE);

        if ($role === 'seller' && ! $this->sellerMayRefund($ledgers->get((int) $actor->id))) {
            throw RefundException::make('SELLER_NEEDS_APPROVAL', 'รายได้ของออเดอร์นี้โอนให้ร้านแล้ว การคืนเงินต้องให้แอดมินอนุมัติ — ระบบจะส่งคำขอให้แอดมิน', 403);
        }

        $buyer = User::withTrashed()->find($locked->user_id);
        if (! $buyer) {
            throw RefundException::make('BUYER_NOT_FOUND', 'ไม่พบบัญชีลูกค้าของคำสั่งซื้อนี้', 409);
        }

        $isFull = $items->every(fn (OrderItem $i) => (int) $i->getAttribute('refunded_quantity') + (int) ($lines[(int) $i->id] ?? 0) >= (int) $i->quantity);

        $refund = OrderRefund::create([
            'channel' => OrderRefund::CHANNEL_SHOP,
            'order_id' => (int) $locked->id,
            'order_number' => $locked->order_number,
            'buyer_id' => (int) $locked->user_id,
            'request_id' => $requestId,
            'idempotency_key' => $key,
            'phase' => $phase,
            'is_full' => false,
            'items_amount' => $itemsToBuyer,
            'extra_amount' => $extra,
            'extra_funded_by' => $extra > 0 ? $extraPayer : null,
            'restocked' => $restock && $lines !== [],
            'delivery_amount' => $delivery,
            'total_amount' => $total,
            'refund_method' => $refundMethod,
            'payout_status' => $refundMethod === OrderRefund::METHOD_MANUAL ? OrderRefund::PAYOUT_PENDING_MANUAL : OrderRefund::PAYOUT_COMPLETED,
            'initiated_role' => $role,
            'initiated_by' => $actor?->id,
            'reason' => $reason,
            'lines' => $rows,
        ]);

        $meta = ['order_number' => $locked->order_number, 'refund_id' => (int) $refund->id, 'reason' => mb_substr($reason, 0, 255)];
        $ledgerOut = ['wallet_tx' => [], 'platform_tx' => [], 'debts' => [], 'sellers' => [], 'platform_extra' => $extraPlatform, 'platform_overlap' => $overlapPlatform];
        $money = ['gp_reversed' => 0.0, 'vat_reversed' => 0.0, 'pool_reversed' => 0.0, 'cashback_clawback' => 0.0, 'seller_held_reduced' => 0.0,
            'seller_wallet_clawback' => 0.0, 'seller_debt' => 0.0, 'share_clawback' => 0.0, 'platform_borne' => 0.0];

        $gpTotal = round(array_sum(array_map(fn ($s) => $s['official'] ? 0.0 : $s['gp'], $bySeller)), 2);
        $vatTotal = round(array_sum(array_column($bySeller, 'vat')), 2);
        $poolTotal = round(array_sum(array_column($bySeller, 'pool')), 2);

        // ---------- 0) ส่วนแบ่งที่จ่ายออกไปแล้ว (CEO/คีย์แมน/20 ชั้น/ค่าแนะนำ) → เรียกคืนตามสัดส่วนก่อนย้อนกระเป๋าแพลตฟอร์ม ----------
        $poolUnrecovered = $this->clawbackShares($locked, $refund, $gpTotal, $poolTotal, $priors, $meta, $ledgerOut, $money, $actor);

        // ---------- 1) เงินคืนผู้ซื้อ ----------
        $goods = round($itemsToBuyer + $extra, 2);
        if ($refundMethod === OrderRefund::METHOD_WALLET) {
            if ($goods > 0) {
                $tx = $this->ledger->creditUser($buyer, $goods, "คืนเงินบางรายการ คำสั่งซื้อ #{$locked->order_number}: {$reason}", self::REF_REFUND, (int) $locked->id, $meta);
                $ledgerOut['wallet_tx'][] = $tx?->id;
            }
            if ($delivery > 0) {
                $tx = $this->ledger->creditUser($buyer, $delivery, "คืนค่าส่ง คำสั่งซื้อ #{$locked->order_number} (แพลตฟอร์มรับภาระ)", self::REF_REFUND_DELIVERY, (int) $locked->id, $meta);
                $ledgerOut['wallet_tx'][] = $tx?->id;
            }
        }

        if ($delivery > 0) {
            $out = $this->ledger->platformOut(PlatformWallet::getFeeWallet(), $delivery, self::PLATFORM_DELIVERY_REFUND, 'OrderRefund', (int) $refund->id,
                $meta, "คืนค่าส่งผู้ซื้อ (แพลตฟอร์มรับภาระ) คำสั่งซื้อ #{$locked->order_number}", (int) $locked->user_id);
            $ledgerOut['platform_tx'][] = $out['tx_id'];
            $money['platform_borne'] = round($money['platform_borne'] + $delivery, 2);
        }

        if ($extraPlatform > 0) {
            $out = $this->ledger->platformOut(PlatformWallet::getFeeWallet(), $extraPlatform, self::PLATFORM_GOODWILL, 'OrderRefund', (int) $refund->id,
                $meta, "เงินชดเชยลูกค้า (แอดมินให้ แพลตฟอร์มออก) คำสั่งซื้อ #{$locked->order_number}", (int) $locked->user_id);
            $ledgerOut['platform_tx'][] = $out['tx_id'];
            $money['platform_borne'] = round($money['platform_borne'] + $extraPlatform, 2);
        }
        if ($overlapPlatform > 0) {
            $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $overlapPlatform, self::PLATFORM_GOODWILL_RETURN, 'OrderRefund', (int) $refund->id,
                $meta, "เงินชดเชยที่แพลตฟอร์มออกไว้ รวมอยู่ในยอดคืนรายการแล้ว คำสั่งซื้อ #{$locked->order_number}");
            $ledgerOut['platform_tx'][] = $tx?->id;
        }

        // ---------- 2) กระเป๋าแพลตฟอร์ม: GP / VAT / ค่าแนะนำ ----------

        foreach ([
            [PlatformWallet::getFeeWallet(), $gpTotal, self::PLATFORM_GP_REFUND, 'คืนค่า GP', 'gp_reversed'],
            [PlatformWallet::getVatWallet(), $vatTotal, self::PLATFORM_VAT_REFUND, 'คืน VAT', 'vat_reversed'],
            // กองทุนย้อนได้เท่าเงินของออเดอร์ที่ยังอยู่ในกอง — ค่าแนะนำที่ดึงคืนไม่ได้เป็นหนี้ของผู้รับ
            [PlatformWallet::getMlmPoolWallet(), round($poolTotal - $poolUnrecovered, 2), self::PLATFORM_POOL_REFUND, 'คืนกองทุนค่าแนะนำ', 'pool_reversed'],
        ] as [$wallet, $amount, $subType, $label, $field]) {
            if ($amount <= 0) {
                continue;
            }
            $out = $this->ledger->platformOut($wallet, $amount, $subType, 'OrderRefund', (int) $refund->id, $meta + ['source_order_id' => (int) $locked->id],
                "{$label} (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}");
            $ledgerOut['platform_tx'][] = $out['tx_id'];
            $money[$field] = $amount;
            $money['platform_borne'] = round($money['platform_borne'] + $out['unfunded'], 2);
        }
        $money['pool_reversed'] = $poolTotal;

        // ส่วนลดคูปองแพลตฟอร์มของบรรทัดที่คืน → คืนรายจ่ายโปร (เฉพาะที่เคยหักจริง)
        $discountTotal = round(array_sum(array_column($rows, 'discount')), 2);
        $discountReversed = 0.0;
        if ($fundedBy === 'platform' && $discountTotal > 0) {
            $expense = (new PlatformExpenseService)->findExpense('fee', 'order_discount', 'Order', (int) $locked->id);
            if ($expense && $expense->status === 'completed') {
                $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $discountTotal, self::PLATFORM_DISCOUNT_REVERSAL, 'OrderRefund', (int) $refund->id,
                    $meta, "คืนรายจ่ายส่วนลดคูปอง (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}");
                $ledgerOut['platform_tx'][] = $tx?->id;
                $discountReversed = $discountTotal;
            }
        }
        $ledgerOut['discount_reversed'] = $discountReversed;

        // ---------- 3) รายได้ร้าน ----------
        foreach ($bySeller as $sid => $s) {
            $reverse = round($s['reverse'], 2);
            $ledgerRow = $ledgers->get($sid);
            $paid = $ledgerRow && in_array($ledgerRow->status, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true);
            // ledger_paid: true = หักกระเป๋าร้านแทนรายได้ที่โอนไปแล้ว (คืนเต็มจำนวนภายหลังต้องหักลบ) · false = ส่วนที่เงินพักไม่พอ
            $entry = ['reverse' => $reverse, 'held_reduced' => 0.0, 'shortfall' => 0.0, 'clawback' => 0.0, 'debt' => 0.0, 'ledger_paid' => $paid,
                'extra' => round((float) ($extraBySeller[$sid] ?? 0), 2), 'overlap' => round((float) ($overlapBySeller[$sid] ?? 0), 2)];

            if ($reverse > 0 && $s['official']) {
                $out = $this->ledger->platformOut(PlatformWallet::getAdminShopWallet(), $reverse, self::PLATFORM_OFFICIAL_REFUND, 'OrderRefund', (int) $refund->id,
                    $meta + ['source_order_id' => (int) $locked->id], "คืนรายได้ร้านทางการ (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}");
                $ledgerOut['platform_tx'][] = $out['tx_id'];
                $money['platform_borne'] = round($money['platform_borne'] + $out['unfunded'], 2);
                $ledgerOut['sellers'][$sid] = $entry;

                continue;
            }

            $wallet = 0.0;

            if ($reverse > 0 && $ledgerRow && ! $paid && $ledgerRow->status !== EarningsLedger::STATUS_CANCELLED) {
                // ยังไม่จ่ายร้าน: ลดยอด ledger + ดึงเงินพักออกจาก escrow · ไม่พอ (ต้นทุนไรเดอร์/ส่วนลดร้าน) → หักกระเป๋าร้าน
                $reduce = round(min($reverse, max(0.0, (float) $ledgerRow->net_amount)), 2);
                if ($reduce > 0) {
                    $out = $this->ledger->platformOut(SellerPayoutService::escrowWallet(), $reduce, self::PLATFORM_ESCROW_REFUND, 'OrderRefund', (int) $refund->id,
                        $meta + ['ledger_id' => (int) $ledgerRow->id, 'seller_id' => (int) $sid], "ดึงเงินพักผู้ขายคืน (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}", (int) $sid);
                    $ledgerOut['platform_tx'][] = $out['tx_id'];
                    $money['platform_borne'] = round($money['platform_borne'] + $out['unfunded'], 2);
                }
                $entry['held_reduced'] = $reduce;
                $money['seller_held_reduced'] = round($money['seller_held_reduced'] + $reduce, 2);
                $wallet = round($reverse - $reduce, 2);
                $entry['shortfall'] = $wallet;
            } elseif ($reverse > 0) {
                $wallet = $reverse;
            }

            if ($wallet > 0) {
                $res = $this->ledger->deductOrDebt(
                    (int) $sid, $wallet, self::REF_SELLER_CLAWBACK, (int) ($ledgerRow?->id ?? $locked->id),
                    "หักคืนรายได้ผู้ขาย (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}",
                    'SellerClawback', (int) $locked->id,
                    "หักคืนรายได้จากคำสั่งซื้อ #{$locked->order_number} (ลูกค้าได้รับเงินคืนบางรายการ): {$reason}",
                    $actor?->id, $meta + ['ledger_id' => $ledgerRow?->id, 'income_source' => WalletIncomeSource::forLedger($ledgerRow)], 1, Wallet::TYPE_SHOP
                );
                $entry['clawback'] = $res['deducted'];
                $entry['debt'] = $res['debt_amount'];
                $money['seller_wallet_clawback'] = round($money['seller_wallet_clawback'] + $res['deducted'], 2);
                $money['seller_debt'] = round($money['seller_debt'] + $res['debt_amount'], 2);
                $ledgerOut['wallet_tx'][] = $res['wallet_transaction_id'];
                if ($res['debt_id']) {
                    $ledgerOut['debts'][] = ['seller' => $res['debt_id'], 'amount' => $res['debt_amount']];
                }
            }

            if ($ledgerRow) {
                $breakdown = is_array($ledgerRow->breakdown) ? $ledgerRow->breakdown : [];
                $breakdown['partial_refunds'][] = ['refund_id' => (int) $refund->id, 'at' => now()->toIso8601String()] + $entry;
                $update = ['breakdown' => $breakdown];
                if (! $paid) {
                    $update += [
                        'net_amount' => round((float) $ledgerRow->net_amount - $entry['held_reduced'], 4),
                        'gross_amount' => round(max(0.0, (float) $ledgerRow->gross_amount - $s['gross']), 4),
                        'platform_fee' => round(max(0.0, (float) $ledgerRow->platform_fee - $s['gp']), 4),
                        'vat_amount' => round(max(0.0, (float) $ledgerRow->vat_amount - $s['vat']), 4),
                        'mlm_commission' => round(max(0.0, (float) $ledgerRow->mlm_commission - $s['pool']), 4),
                    ];
                }
                $ledgerRow->update($update);
            }

            $ledgerOut['sellers'][$sid] = $entry;
        }

        // ---------- 4) แคชแบ็คที่จ่ายแล้ว → เรียกคืนตามสัดส่วนยอดสินค้าที่คืน ----------
        $money['cashback_clawback'] = $this->clawbackCashback($locked, $refund, $buyer, $itemsGross, round($goodsPaid - (float) $items->sum(fn (OrderItem $i) => (float) $i->getAttribute('refunded_amount')), 2), $priors, $meta, $ledgerOut, $actor);

        // ---------- 5) บันทึก ----------
        foreach ($rows as $row) {
            $item = $items->get($row['item_id']);
            $item->forceFill([
                'refunded_quantity' => (int) $item->getAttribute('refunded_quantity') + $row['quantity'],
                'refunded_amount' => round((float) $item->getAttribute('refunded_amount') + $row['amount'], 2),
            ])->saveQuietly();
        }

        $byProduct = [];
        foreach ($rows as $row) {
            $productId = (int) $items->get($row['item_id'])->product_id;
            $byProduct[$productId] = ($byProduct[$productId] ?? 0) + $row['quantity'];
        }
        $locked->settleRefundedStock($byProduct, $restock);

        $locked->forceFill([
            'refunded_amount' => round((float) $locked->getAttribute('refunded_amount') + $total, 2),
            'refund_status' => $isFull ? 'full' : 'partial',
            'last_refunded_at' => now(),
        ])->saveQuietly();

        $refund->forceFill($money + ['ledger' => $ledgerOut, 'is_full' => $isFull])->save();
        $order->setRawAttributes($locked->getAttributes(), true);

        return [$refund->fresh(), array_values(array_filter(array_keys($bySeller), fn ($sid) => $officialId === null || (int) $sid !== $officialId))];
    }

    /**
     * เรียกส่วนแบ่งที่จ่ายจากออเดอร์นี้คืนตามสัดส่วนของรายการที่คืน (เจ้าของตัดสิน 2026-12-26)
     *  - ส่วนแบ่ง GP (CEO/คีย์แมน/20 ชั้น/กระเป๋ากลาง) → กลับกระเป๋า fee
     *  - ค่าแนะนำของออเดอร์ → ยังไม่จ่าย = ลดยอด · จ่ายแล้ว = กลับกองทุน · ไม่พอ = หนี้
     *
     * @return float ค่าแนะนำที่จ่ายไปแล้วแต่ดึงคืนไม่ได้ (เป็นหนี้) — กองทุนย้อนส่วนนี้ไม่ได้
     */
    protected function clawbackShares(Order $locked, OrderRefund $refund, float $gp, float $pool, Collection $priors, array $meta, array &$ledgerOut, array &$money, ?User $actor): float
    {
        $split = app(GpSplitService::class);
        $gpLeft = round($split->collectedGp((int) $locked->id) - (float) $priors->sum('gp_reversed'), 2);
        if ($gp > 0 && $gpLeft > 0) {
            $report = $split->reversePortion(false, (int) $locked->id, (string) $locked->order_number, $gp / $gpLeft,
                fn (int $userId, float $amount, int $payoutId, string $role) => $this->ledger->recoverShare(
                    $userId, $amount, 'GpSplitClawback', $payoutId, RefundService::DEBT_SOURCE_GP_SPLIT, (int) $locked->id,
                    "คืนเงินบางรายการ คำสั่งซื้อ #{$locked->order_number}", $actor?->id, $meta + ['role' => $role], $ledgerOut
                ));
            $money['share_clawback'] = $report['clawed'];
            $ledgerOut['gp_split'] = $report;
        }

        $poolCollected = (float) PlatformTransaction::where('source_type', 'Order')->where('source_id', $locked->id)
            ->where('sub_type', 'mlm_commission_pool')->where('type', PlatformTransaction::TYPE_INCOME)->where('status', 'completed')->sum('amount');
        $poolLeft = round($poolCollected - (float) $priors->sum('pool_reversed'), 2);
        if ($pool <= 0 || $poolLeft <= 0) {
            return 0.0;
        }

        $report = app(MlmCommissionClawbackService::class)->clawbackOrderPortion($locked, $pool / $poolLeft, $actor?->id);
        if ($report['deducted'] > 0) {
            $tx = $this->ledger->platformIn(PlatformWallet::getMlmPoolWallet(), $report['deducted'], 'mlm_clawback_return', 'OrderRefund', (int) $refund->id,
                $meta, "ค่าแนะนำที่หักคืน (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}");
            $ledgerOut['platform_tx'][] = $tx?->id;
        }
        foreach ($report['debts_created'] as $debtId) {
            $ledgerOut['debts'][] = ['referral' => $debtId];
        }
        $money['share_clawback'] = round($money['share_clawback'] + $report['total_clawback_amount'], 2);
        $unrecovered = round(min($pool, $report['own_unrecovered_amount']), 2);
        $ledgerOut['pool_unrecovered'] = $unrecovered;

        return $unrecovered;
    }

    /**
     * สัดส่วนค่าสินค้าที่ลูกค้ายังไม่ได้รับเงินคืน (1 = ยังไม่เคยคืน) — แคชแบ็คที่จ่ายทีหลังคิดจากส่วนนี้
     */
    public function keptGoodsRatio(Order $order): float
    {
        $items = OrderItem::where('order_id', $order->id)->get();
        $refunded = round((float) $items->sum(fn (OrderItem $i) => (float) $i->getAttribute('refunded_amount')), 2);
        if ($refunded <= 0) {
            return 1.0;
        }

        $paid = $this->goodsPaid($order, $items);

        return $paid > 0 ? max(0.0, 1 - $refunded / $paid) : 0.0;
    }

    /**
     * แคชแบ็คที่ลูกค้าได้ไปแล้ว → เรียกคืนตามสัดส่วนยอดสินค้าที่คืน (ไม่พอ = หนี้) · รายจ่ายโปรที่เคยหักจริงคืนกระเป๋า fee
     */
    protected function clawbackCashback(Order $locked, OrderRefund $refund, User $buyer, float $goods, float $goodsLeft, Collection $priors, array $meta, array &$ledgerOut, ?User $actor): float
    {
        $cashback = round((float) ($locked->cashback_amount ?? 0), 2);
        if (! $locked->cashback_processed || $cashback <= 0 || $goods <= 0 || $goodsLeft <= 0) {
            return 0.0;
        }

        $priorClawed = round((float) $priors->sum('cashback_clawback'), 2);
        // สัดส่วนคิดจากส่วนที่ยังเหลือทั้งสองฝั่ง → คืนกี่ครั้งก็รวมได้พอดี (เงินชดเชยไม่นับ)
        $claw = round(max(0.0, $cashback - $priorClawed) * min(1.0, $goods / $goodsLeft), 2);
        if ($claw <= 0) {
            return 0.0;
        }

        $res = $this->ledger->deductOrDebt(
            (int) $buyer->id, $claw, self::REF_CASHBACK_CLAWBACK, (int) $locked->id,
            "เรียกคืน Cash Back ของรายการที่คืนเงิน คำสั่งซื้อ #{$locked->order_number}",
            'CashbackClawback', (int) $locked->id,
            "เรียกคืน Cash Back จากคำสั่งซื้อ #{$locked->order_number} (คืนเงินบางรายการ)",
            $actor?->id, $meta, 2
        );
        $ledgerOut['wallet_tx'][] = $res['wallet_transaction_id'];
        if ($res['debt_id']) {
            $ledgerOut['debts'][] = ['cashback' => $res['debt_id'], 'amount' => $res['debt_amount']];
        }

        $expense = (new PlatformExpenseService)->findExpense('fee', 'cashback_expense', 'Order', (int) $locked->id);
        if ($res['deducted'] > 0 && $expense && $expense->status === 'completed') {
            $tx = $this->ledger->platformIn(PlatformWallet::getFeeWallet(), $res['deducted'], self::PLATFORM_CASHBACK_REVERSAL, 'OrderRefund', (int) $refund->id,
                $meta, "เรียก Cash Back คืนได้จากลูกค้า (คืนเงินบางรายการ) คำสั่งซื้อ #{$locked->order_number}", (int) $buyer->id);
            $ledgerOut['platform_tx'][] = $tx?->id;
        }

        return $claw;
    }

    /**
     * คืนส่วนที่เหลือทั้งหมด → ยกเลิกคำสั่งซื้อ (ยังไม่จัดส่ง) หรือคืนเต็มจำนวน — RefundService หักยอดคืนบางส่วนออกเอง
     */
    protected function refundRemainingInFull(Order $order, string $role, ?User $actor, string $reason, string $key, ?int $requestId, bool $restock = false): OrderRefund
    {
        $adminId = $role === 'seller' ? null : $actor?->id;

        try {
            if ($order->canBeCancelled()) {
                $order->cancel($reason, $adminId, $role === 'seller' ? 'seller' : 'admin');
            } else {
                app(RefundService::class)->processFullRefund($order, $adminId, $reason, [
                    'idempotency_key' => $key, 'role' => $role, 'actor_id' => $actor?->id, 'request_id' => $requestId, 'restock' => $restock,
                ]);
            }
        } catch (\App\Exceptions\ShopException $e) {
            throw RefundException::make($e->errorCode, $e->getMessage(), $e->httpStatus >= 400 ? $e->httpStatus : 409);
        } catch (\DomainException $e) {
            throw RefundException::make('REFUND_FAILED', $e->getMessage(), 409);
        }

        $full = OrderRefund::forOrder(OrderRefund::CHANNEL_SHOP, (int) $order->id)->get()->last(fn (OrderRefund $r) => (bool) $r->is_full);
        if (! $full) {
            throw RefundException::make('REFUND_FAILED', 'คืนเงินไม่สำเร็จ กรุณาลองใหม่', 409);
        }

        if ($full->idempotency_key !== $key && ! $this->findByKey($order, $key)) {
            $full->forceFill(['ledger' => array_merge($full->ledger ?? [], ['request_key' => $key]), 'request_id' => $full->request_id ?? $requestId])->save();
        }

        return $full;
    }

    // ╔══════════════════════════════════════════╗
    // ║  Helpers                                 ║
    // ╚══════════════════════════════════════════╝

    /**
     * @throws RefundException
     */
    public function assertRefundable(Order $order): void
    {
        if ($order->status === 'refunded' || $order->payment_status === 'refunded' || $order->getAttribute('refund_status') === 'full') {
            throw RefundException::make('ALREADY_REFUNDED', 'คำสั่งซื้อนี้คืนเงินครบแล้ว', 409);
        }

        if ($order->status === 'cancelled') {
            throw RefundException::make('ORDER_CANCELLED', 'คำสั่งซื้อนี้ถูกยกเลิกแล้ว', 409);
        }

        if ($order->payment_status !== 'paid') {
            throw RefundException::make('PAYMENT_NOT_COLLECTED', 'คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน จึงไม่มีเงินให้คืน', 409);
        }
    }

    /**
     * ต้องแบ่งเงินแล้วก่อนคืนบางรายการ (ใช้ snapshot ของการแบ่งเงิน) — ออเดอร์ปกติแบ่งให้ทันที
     *
     * @throws RefundException NOT_DISTRIBUTED
     */
    protected function ensureDistributed(Order $order): void
    {
        $dist = app(OrderDistributionService::class);
        if ($dist->isOrderDistributed($order)) {
            return;
        }

        if ((bool) $order->settlement_deferred && ! in_array($order->status, SellerPayoutService::DELIVERED_STATUSES, true)) {
            throw RefundException::make('NOT_DISTRIBUTED', 'ออเดอร์นี้ส่งด้วยไรเดอร์และยังรอส่งมอบ (เงินพักยังไม่แบ่ง) — คืนบางรายการได้หลังส่งมอบ หรือยกเลิกทั้งคำสั่งซื้อแทน', 409);
        }

        try {
            $dist->processOrderDistribution($order->fresh());
        } catch (\Throwable $e) {
            Log::error('ShopRefund: distribute before partial refund failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        if (! $dist->isOrderDistributed($order)) {
            throw RefundException::make('NOT_DISTRIBUTED', 'ระบบยังแบ่งเงินของคำสั่งซื้อนี้ไม่เสร็จ กรุณาลองใหม่อีกครั้ง', 409);
        }
    }

    /**
     * @param  array<int, int>  $lines
     *
     * @throws RefundException FORBIDDEN
     */
    protected function assertSellerLines(Order $order, array $lines, ?User $actor): void
    {
        if (! $actor) {
            throw RefundException::make('FORBIDDEN', 'ไม่มีสิทธิ์คืนเงินคำสั่งซื้อนี้', 403);
        }

        $sellerIds = OrderItem::where('order_id', $order->id)->pluck('seller_id', 'id');
        if (! $sellerIds->contains((int) $actor->id)) {
            throw RefundException::make('FORBIDDEN', 'คุณไม่ใช่ผู้ขายของคำสั่งซื้อนี้', 403);
        }

        foreach (array_keys($lines) as $itemId) {
            if ((int) ($sellerIds[$itemId] ?? 0) !== (int) $actor->id) {
                throw RefundException::make('FORBIDDEN', 'คืนเงินได้เฉพาะรายการสินค้าของร้านคุณ', 403);
            }
        }
    }

    /**
     * ร้านคืนเงินเองได้ไหม: รายได้ยังไม่โอนให้ร้าน = ได้ · โอนแล้ว = ตามหน้าต่างเวลาที่ตั้งไว้ (นับจากเวลาโอน)
     */
    public function sellerMayRefund(?EarningsLedger $ledger): bool
    {
        if (! $ledger || ! in_array($ledger->status, [EarningsLedger::STATUS_PAID, EarningsLedger::STATUS_PROCESSING], true)) {
            return true;
        }

        return $this->policy->sellerMayRefundAfterRelease($ledger->paid_at);
    }

    /**
     * วิธีคืนเงินตามวิธีชำระ: จ่ายด้วยเหรียญ (ไม่ใช่เงินบาท) = แอดมินโอนเอง · อื่นๆ = เข้า wallet (แบบเดียวกับคืนเต็มจำนวน)
     */
    public function refundMethodFor(Order $order): string
    {
        return PaymentMethod::normalize($order->payment_method) === PaymentMethod::COINS
            ? OrderRefund::METHOD_MANUAL
            : OrderRefund::METHOD_WALLET;
    }

    /**
     * ค่าสินค้าที่ผู้ซื้อจ่ายจริง = ยอดรายการ − ส่วนลดสินค้าที่ยังไม่ถูกหักในรายการ
     */
    public function goodsPaid(Order $order, Collection $items): float
    {
        $info = $this->discountInfo($order, $items);

        return round(max(0.0, (float) $items->sum(fn (OrderItem $i) => (float) $i->total) - $info['unabsorbed']), 2);
    }

    /**
     * @return array{funded_by: string, unabsorbed: float}
     */
    protected function discountInfo(Order $order, Collection $items): array
    {
        $fundedBy = 'platform';
        if ((float) $order->discount_amount > 0) {
            $stored = $order->getAttribute('discount_funded_by');
            if (in_array($stored, ['store', 'platform'], true)) {
                $fundedBy = $stored;
            } else {
                try {
                    $storeIds = DB::table('coupon_usages')->join('coupons', 'coupons.id', '=', 'coupon_usages.coupon_id')
                        ->where('coupon_usages.order_id', $order->id)->pluck('coupons.store_id');
                    if ($storeIds->isNotEmpty() && $storeIds->contains(fn ($id) => $id !== null)) {
                        $fundedBy = 'store';
                    }
                } catch (\Throwable $e) {
                    $fundedBy = 'platform';
                }
            }
        }

        $split = OrderDistributionService::splitDiscount(
            (float) $order->discount_amount,
            (float) $order->shipping_fee,
            (float) $items->sum(fn (OrderItem $i) => (float) $i->discount_amount),
            $order->product_discount !== null ? (float) $order->product_discount : null,
            $order->shipping_discount !== null ? (float) $order->shipping_discount : null,
            $fundedBy
        );

        return [
            'funded_by' => $split['funded_by'],
            'unabsorbed' => round(max(0.0, $split['product_discount'] - $split['item_discount_absorbed']), 2),
        ];
    }

    /**
     * snapshot การแบ่งเงินต่อรายการ (order_item_id => gp/vat/pool) จาก ledger ผู้ขาย + รายได้ร้านทางการ
     *
     * @return array<int, array{gp: float, vat: float, pool: float}>
     */
    protected function snapshot(Order $order, Collection $ledgers): array
    {
        $out = [];
        $rows = [];
        foreach ($ledgers as $ledger) {
            foreach ((array) data_get($ledger->breakdown, 'items', []) as $row) {
                $rows[] = $row;
            }
        }

        $official = PlatformTransaction::where('source_type', 'Order')->where('source_id', $order->id)
            ->where('sub_type', 'admin_shop_sale')->where('type', PlatformTransaction::TYPE_INCOME)->first();
        foreach ((array) data_get($official?->metadata, 'items', []) as $row) {
            $rows[] = $row + ['gp_amount' => 0];
        }

        foreach ($rows as $row) {
            $id = (int) ($row['order_item_id'] ?? 0);
            if ($id > 0) {
                $out[$id] = [
                    'gp' => round((float) ($row['gp_amount'] ?? 0), 2),
                    'vat' => round((float) ($row['vat_amount'] ?? 0), 2),
                    'pool' => round((float) ($row['referral_pool_amount'] ?? 0), 2),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<int, array<string, float>>
     */
    protected function priorByItem(Collection $priors): array
    {
        $out = [];
        foreach ($priors as $prior) {
            foreach ($prior->lines ?? [] as $line) {
                $id = (int) ($line['item_id'] ?? 0);
                foreach (['gross', 'gp', 'vat', 'pool'] as $k) {
                    $out[$id][$k] = round(($out[$id][$k] ?? 0.0) + (float) ($line[$k] ?? 0), 2);
                }
            }
        }

        return $out;
    }

    /**
     * ยอดสะสมต่อร้านจากประวัติการคืน (ledger.sellers.{id}.{field})
     *
     * @return array<int, float>
     */
    public function priorBySeller(Collection $priors, string $field): array
    {
        $out = [];
        foreach ($priors as $prior) {
            foreach ((array) data_get($prior->ledger, 'sellers', []) as $sid => $entry) {
                $out[(int) $sid] = round(($out[(int) $sid] ?? 0.0) + (float) ($entry[$field] ?? 0), 2);
            }
        }

        return $out;
    }

    /**
     * @return array<int, int>
     */
    public function remainingLines(Order $order, ?int $sellerId = null): array
    {
        $out = [];
        foreach (OrderItem::where('order_id', $order->id)->orderBy('id')->get() as $item) {
            if ($sellerId !== null && (int) $item->seller_id !== $sellerId) {
                continue;
            }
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
    protected function coversAllRemaining(Order $order, array $lines): bool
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

    protected function findByKey(Order $order, string $key): ?OrderRefund
    {
        $rows = OrderRefund::where('channel', OrderRefund::CHANNEL_SHOP)->where('order_id', $order->id)->get();

        return $rows->first(fn (OrderRefund $r) => $r->idempotency_key === $key || data_get($r->ledger, 'request_key') === $key);
    }

    protected function officialSellerId(): ?int
    {
        try {
            $id = (int) Product::getOfficialSellerId();

            return $id > 0 ? $id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
