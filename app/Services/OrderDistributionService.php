<?php

namespace App\Services;

use App\Models\EarningsLedger;
use App\Models\MlmCommissionFailure;
use App\Models\MlmMember;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformTransaction;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Pricing\PriceBreakdown;
use App\Services\Pricing\PricingEngine;
use App\Services\Wallet\WalletIncomeSource;
use App\Support\TransactionGuard;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * OrderDistributionService — แบ่งเงินออเดอร์ e-commerce ที่ชำระแล้ว
 *
 * ใช้สูตรเดียวของระบบคือ PricingEngine (ตัวเดียวกับตัวจำลองราคาที่ผู้ขายเห็น):
 *  - GP: อัตราที่แพลตฟอร์มกำหนด (admin_gp_rate → แพ็กเกจร้าน → ค่ากลาง ไม่ต่ำกว่าขั้นต่ำ)
 *    products.commission_rate ที่ผู้ขายส่งมาเองไม่ถูกใช้คิดเงิน
 *  - VAT 7/107 เฉพาะร้านที่จด VAT (vendor_stores.vat_registered)
 *  - ค่าแนะนำ (MLM pool) เฉพาะเมื่อเปิดระบบ MLM และสินค้าตั้ง PV ไว้ — ไม่มี PV = 0 บาท
 *    (เดิม fallback ราคา × global_pv_rate ทำให้หัก 100% ของยอดขาย — audit G2/SELLER-04)
 *
 * ผลการแบ่งเงินต่อผู้ขาย 1 ราย:
 *  - GP → กระเป๋า fee, VAT → กระเป๋า vat, ค่าแนะนำ → กระเป๋า mlm_pool
 *  - เงินสุทธิผู้ขาย + ค่าส่งส่วนของร้าน → พักใน seller_escrow + EarningsLedger (pending)
 *    แล้วจ่ายเข้า wallet ผู้ขายหลังส่งของถึง + ครบ holding days (SellerPayoutService)
 * ร้านทางการ (Official Shop) ไม่มี GP — รายได้สุทธิเข้ากระเป๋า admin_shop
 *
 * ไรเดอร์รอบ 2 (2026-10-04): ออเดอร์เงินพัก (settlement_deferred — ส่งด้วยไรเดอร์) แบ่งได้หลังส่งมอบสำเร็จเท่านั้น
 *  - ค่าส่งของผู้ซื้อไม่เข้ารายได้ร้าน (เป็นของไรเดอร์/แพลตฟอร์มผ่าน RiderEarningService)
 *  - โบนัสไรเดอร์ + ค่าส่งที่ร้านออกให้ + ส่วนลดค่าส่งจากคูปองร้าน → หักจากรายได้ร้าน (other_deductions)
 *
 * ความปลอดภัย: lock แถวออเดอร์ก่อนตรวจว่าแบ่งแล้วหรือยัง → เรียกซ้ำ/พร้อมกันก็แบ่งครั้งเดียว
 * unique key ของ earnings_ledger รวม user_id แล้ว → ออเดอร์หลายผู้ขายแบ่งได้ครบ (audit G3)
 */
class OrderDistributionService
{
    /**
     * sub_type ของรายการเงินเข้า (income) ที่เกิดจากการแบ่งเงิน — ใช้ตัดสินว่าออเดอร์ถูกแบ่งแล้ว
     * (ไม่นับรายจ่ายโปรโมชัน/คืนเงิน ที่ใช้ source Order เหมือนกัน)
     */
    public const DISTRIBUTION_SUB_TYPES = [
        'order_fee',
        'vat_collection',
        'mlm_commission_pool',
        'admin_shop_sale',
        SellerPayoutService::ESCROW_HOLD_SUB_TYPE,
    ];

    /** Setting: cron แบ่งเงินย้อนหลังหยิบเฉพาะออเดอร์ที่ชำระตั้งแต่เวลานี้ */
    public const SETTING_BACKFILL_FROM = 'money.distribution_backfill_from';

    protected PlatformRevenueService $revenueService;

    protected MlmCommissionService $mlmCommissionService;

    protected SellerPayoutService $payoutService;

    protected PlatformExpenseService $expenseService;

    public function __construct(
        ?PlatformRevenueService $revenueService = null,
        ?MlmCommissionService $mlmCommissionService = null,
        ?SellerPayoutService $payoutService = null,
        ?PlatformExpenseService $expenseService = null
    ) {
        $this->revenueService = $revenueService ?? new PlatformRevenueService;
        $this->mlmCommissionService = $mlmCommissionService ?? new MlmCommissionService;
        $this->payoutService = $payoutService ?? new SellerPayoutService;
        $this->expenseService = $expenseService ?? new PlatformExpenseService;
    }

    /**
     * แบ่งเงินออเดอร์ที่ชำระแล้ว (idempotent)
     *
     * @return array{order_id: int, total_amount: float, distributions: array, platform_collections: array, seller_earnings: array, mlm_commissions: array, skipped?: bool, reason?: string, summary?: array}
     *
     * @throws \DomainException เมื่อออเดอร์ยังไม่ชำระเงิน
     */
    public function processOrderDistribution(Order $order): array
    {
        if ($order->payment_status !== 'paid') {
            throw new \DomainException('Order ยังไม่ได้ชำระเงิน');
        }

        // สร้าง engine ใหม่ทุกออเดอร์ → ค่าตั้งล่าสุดมีผลทันทีแม้ใน process ที่รันนาน (queue/cron)
        $engine = app(PricingEngine::class);

        return DB::transaction(function () use ($order, $engine) {
            /** @var Order|null $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== 'paid') {
                throw new \DomainException('Order ยังไม่ได้ชำระเงิน');
            }

            if (in_array($locked->status, ['cancelled', 'refunded'], true)) {
                return $this->skippedResult($locked, 'order_cancelled_or_refunded');
            }

            // 💵 ร้านรับเงินสดเองที่หน้าร้าน ระบบไม่เคยถือเงินก้อนนี้ → ถึงมีคนตั้งเป็น "จ่ายแล้ว" ก็ห้ามจ่ายร้านซ้ำ
            if ($locked->isCashAtShop()) {
                return $this->skippedResult($locked, 'cash_at_shop');
            }

            if ($this->isOrderDistributed($locked)) {
                Log::info('Order already distributed, skipping', ['order_id' => $locked->id]);

                return $this->skippedResult($locked, 'already_distributed');
            }

            // ไรเดอร์รอบ 2: เงินพัก — ห้ามแบ่งให้ใครจนกว่าส่งมอบสำเร็จ (ออเดอร์เป็น delivered/completed)
            if ((bool) $locked->settlement_deferred
                && ! in_array($locked->status, SellerPayoutService::DELIVERED_STATUSES, true)) {
                return $this->skippedResult($locked, 'settlement_deferred');
            }

            $items = OrderItem::where('order_id', $locked->id)
                ->with(['product' => fn ($q) => $q->withTrashed()])
                ->orderBy('id')
                ->get();

            if ($items->isEmpty()) {
                // OrderItems อาจยังไม่ถูกสร้าง (ถูกเรียกกลาง transaction ของ checkout) → ไม่บันทึกอะไร ให้ cron ลองใหม่
                Log::warning('Order distribution: order has no items yet', ['order_id' => $locked->id]);

                return $this->skippedResult($locked, 'no_items');
            }

            $officialSellerId = $this->officialSellerId();

            // คำนวณทีละรายการด้วย PricingEngine
            // 🪙 M15: จ่ายด้วย Coins → PV 0 ทุกบรรทัด (ไม่มี PV ไม่มีเงินกอง ไม่มีคอม)
            //    เดิมออเดอร์ Coins ราคา 0 บาท ได้ PV เต็ม เพราะ lineSaleRatio คืน 1 เมื่อยอดก่อนส่วนลดเป็น 0
            $noPv = $locked->isPaidWithCoins();
            $vatRateInPrices = $locked->vatRateInPrices();
            $computed = $items->map(fn (OrderItem $item) => $this->computeItem($engine, $item, $officialSellerId, $noPv, $vatRateInPrices));
            $groups = $computed->groupBy(fn (array $row) => (int) $row['item']->seller_id);

            // ส่วนลดของออเดอร์: ใครออกเงิน (คูปองร้าน = ร้านรับภาระ / คูปองแพลตฟอร์ม = แพลตฟอร์มรับภาระ)
            $discount = $this->discountSplitFor($locked, $items);

            // ไรเดอร์รอบ 2: ออเดอร์เงินพักส่งด้วยไรเดอร์ — ค่าส่งของผู้ซื้อเป็นของไรเดอร์/แพลตฟอร์ม (RiderEarningService)
            // ห้ามเข้ารายได้ร้าน + หักโบนัสไรเดอร์/ค่าส่งที่ร้านออกให้ จากรายได้ร้าน
            $riderCosts = $this->riderCostsFor($locked, $discount);

            // แบ่งค่าส่งให้ร้านที่ส่งของ — คูปองส่งฟรีของร้าน: ร้านได้เฉพาะค่าส่งที่ผู้ซื้อจ่ายจริง
            $shippingShares = $this->allocateShippingShares(
                $riderCosts['deferred_rider'] ? 0.0 : $discount['seller_shipping_base'],
                $this->shippingWeights($groups)
            );

            // ส่วนลดของร้านที่ยังไม่ถูกหักใน order_items.total (ข้อมูลเก่า/ไม่ครบ) → หักจากรายได้ร้านตามสัดส่วนยอดขาย
            $grossWeights = $groups->map(fn ($rows) => round($rows->sum(fn ($r) => $r['breakdown']->gross), 2))->all();
            $discountDeductions = $this->allocateShippingShares($discount['seller_deduction'], $grossWeights);
            $riderDeductions = $this->allocateShippingShares($riderCosts['total'], $grossWeights);

            $results = [
                'order_id' => (int) $locked->id,
                'total_amount' => (float) $locked->total_amount,
                'distributions' => [],
                'platform_collections' => [],
                'seller_earnings' => [],
                'mlm_commissions' => [],
            ];

            $summary = ['gp' => 0.0, 'vat' => 0.0, 'pool' => 0.0, 'pv' => 0.0, 'seller_net' => 0.0];

            foreach ($groups as $sellerId => $rows) {
                $share = (float) ($shippingShares[(int) $sellerId] ?? 0.0);
                $deduction = (float) ($discountDeductions[(int) $sellerId] ?? 0.0);
                $riderDeduction = (float) ($riderDeductions[(int) $sellerId] ?? 0.0);

                $groupResult = ($officialSellerId !== null && (int) $sellerId === $officialSellerId)
                    ? $this->processAdminShopItems($locked, $rows, $share, $deduction, $riderDeduction, $riderCosts)
                    : $this->processSellerItems($locked, (int) $sellerId, $rows, $share, $engine, $deduction, $riderDeduction, $riderCosts);

                $results['distributions'][] = $groupResult;
                if (($groupResult['type'] ?? '') === 'seller') {
                    $results['seller_earnings'][] = $groupResult;
                }

                $summary['gp'] += (float) ($groupResult['platform_fee'] ?? 0);
                // ราคารวม VAT: VAT ของทุกบรรทัด + ค่าส่ง อยู่ใน orders.tax_amount แล้ว (บวกครั้งเดียวข้างล่าง)
                $summary['vat'] += $locked->vat_included ? 0.0 : (float) ($groupResult['vat_amount'] ?? 0);
                $summary['pool'] += (float) ($groupResult['mlm_commission'] ?? 0);
                $summary['pv'] += (float) ($groupResult['pv_total'] ?? 0);
                $summary['seller_net'] += (float) ($groupResult['net_amount'] ?? 0);
            }

            // VAT ที่ผู้ซื้อจ่าย (orders.tax_amount) → กระเป๋า vat ครั้งเดียวต่อออเดอร์
            // ร้านจด VAT = รวมอยู่ในราคาและค่าส่ง · ออเดอร์ก่อน 2026-12-25 = บวกบนยอดชำระ · ร้านไม่จด VAT = 0
            // sub_type vat_collection อยู่ใน DISTRIBUTION_SUB_TYPES → คืนเงินแล้ว RefundService ดึงกลับให้เอง
            $buyerVat = round(max(0.0, (float) $locked->tax_amount), 2);
            if ($buyerVat > 0) {
                $this->revenueService->collectVat($buyerVat, 'Order', (int) $locked->id, [
                    'order_number' => $locked->order_number,
                    'source' => 'buyer_vat',
                    'vat_rate' => (float) $locked->vat_percentage,
                ]);
                $summary['vat'] += $buyerVat;
                $results['platform_collections'][] = ['type' => 'buyer_vat', 'amount' => $buyerVat];
                $this->recordBuyerVatForTaxInvoice($locked, $buyerVat, $groups->keys()->all());
            }

            // ส่วนลดที่แพลตฟอร์มออกเงินจริง (คูปองแพลตฟอร์มเท่านั้น) → รายจ่ายโปรฯ กระเป๋า fee
            // คูปองของร้าน: ร้านรับภาระแล้ว (หักใน order_items.total / ค่าส่งส่วนของร้าน) → ไม่ลงรายจ่ายแพลตฟอร์ม
            $platformDiscount = $discount['platform_expense'];
            if ($platformDiscount > 0) {
                $this->expenseService->recordPromoExpense(
                    'fee',
                    $platformDiscount,
                    'order_discount',
                    'Order',
                    (int) $locked->id,
                    "ส่วนลดคูปองที่แพลตฟอร์มออกให้ ออเดอร์ #{$locked->order_number}",
                    [
                        'order_number' => $locked->order_number,
                        'product_discount' => $discount['product_discount'],
                        'shipping_discount' => $discount['shipping_discount'],
                    ],
                    (int) $locked->user_id
                );
                $results['platform_collections'][] = ['type' => 'order_discount_expense', 'amount' => $platformDiscount];
            }
            $results['discount'] = $discount;

            // ค่าคอมแนะนำ (เฉพาะเมื่อเปิดระบบ MLM)
            if ($engine->mlmEnabled()) {
                $results['mlm_commissions'] = $this->processMlmCommissions($locked, $this->pvData($computed));
            }

            // เขียนค่าสรุปกลับลงออเดอร์ (ใช้ query builder → ไม่ยิง OrderObserver ซ้ำ)
            $summary = array_map(fn ($v) => round($v, 2), $summary);
            Order::whereKey($locked->id)->update([
                'vat_amount' => $summary['vat'],
                'mlm_pv_total' => $summary['pv'],
                'mlm_commission_total' => $summary['pool'],
                'seller_net_earnings' => $summary['seller_net'],
            ]);
            $results['summary'] = $summary;

            Log::info('Order distribution processed', [
                'order_id' => $locked->id,
                'sellers' => $groups->count(),
                'summary' => $summary,
            ]);

            return $results;
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * บันทึก VAT ผู้ซื้อของออเดอร์ลง platform_vat_records (ร้านที่จด VAT ขอใบกำกับภาษีที่แพลตฟอร์มชำระแล้วได้ — 2026-12-19)
     *
     * - VAT ผู้ซื้ออยู่ที่ orders.tax_amount (checkout เขียน) · ยอดขายรวม VAT = orders.total_amount
     * - 1 ออเดอร์ = 1 แถว (unique source) เรียกซ้ำได้ไม่ซ้ำ · ไม่แตะเงินที่แบ่งให้ร้าน
     * - ออเดอร์หลายร้าน (เส้นทางเว็บเดิม) แบ่ง VAT ให้ร้านเดียวไม่ได้ → ข้าม (log ไว้)
     * - บันทึกไม่ได้ต้องไม่ทำให้การแบ่งเงินล้ม (MySQL: query ที่ล้มไม่ยกเลิก transaction ทั้งก้อน)
     *
     * @param  array<int, int|string>  $sellerIds  ผู้ขายของบรรทัดในออเดอร์ (order_items.seller_id)
     */
    protected function recordBuyerVatForTaxInvoice(Order $order, float $buyerVat, array $sellerIds): void
    {
        $sellerIds = array_values(array_unique(array_filter(array_map('intval', $sellerIds), fn (int $id) => $id > 0)));

        if ($buyerVat <= 0 || count($sellerIds) !== 1) {
            if ($buyerVat > 0) {
                Log::info('Buyer VAT record skipped: order has multiple sellers', ['order_id' => $order->id, 'seller_ids' => $sellerIds]);
            }

            return;
        }

        try {
            $storeId = $order->store_id ?: \App\Models\VendorStore::currentQuery((int) $sellerIds[0])->value('id');
            $rate = (float) $order->vat_percentage > 0 ? (float) $order->vat_percentage : PricingEngine::DEFAULT_VAT_RATE;

            \App\Models\PlatformVatRecord::recordOnce(
                $sellerIds[0],
                $storeId ? (int) $storeId : null,
                \App\Models\PlatformVatRecord::SOURCE_ORDER,
                (int) $order->id,
                round((float) $order->total_amount, 2),
                $buyerVat,
                $rate,
                \App\Models\PlatformVatRecord::FROM_BUYER,
                $order->paid_at ?? $order->created_at ?? now()
            );
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::warning('Buyer VAT record failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * คำนวณการแบ่งเงินของ 1 รายการสินค้าด้วย PricingEngine
     *
     * @param  float  $vatRateInPrices  อัตรา VAT ที่รวมอยู่ในราคาของออเดอร์ (Order::vatRateInPrices · 0 = ราคาไม่รวม VAT)
     * @return array{item: OrderItem, breakdown: PriceBreakdown, gp_source: string, snapshot_gp_rate: float, pv_per_unit: float, official: bool}
     */
    protected function computeItem(PricingEngine $engine, OrderItem $item, ?int $officialSellerId, bool $noPv = false, float $vatRateInPrices = 0.0): array
    {
        $gross = max(0.0, round((float) $item->total, 2));
        $qty = max(1, (int) $item->quantity);
        $official = $officialSellerId !== null && (int) $item->seller_id === $officialSellerId;
        $product = $item->product;

        // 🧾 กติกา (2026-12-18): บรรทัดที่มี snapshot ครบ (pv_per_unit ไม่เป็น null — เขียนโดย PricingEngine::itemSnapshot ตอนสั่งซื้อ)
        //    → แบ่งเงินด้วย GP และ PV ณ เวลาสั่งซื้อ ร้านเปลี่ยน/หมดแพ็กเกจ แอดมินแก้ GP หรือแก้ PV ภายหลังไม่กระทบออเดอร์ที่สั่งไปแล้ว
        //    บรรทัดเก่า/บรรทัดที่ไม่ได้สร้างผ่าน itemSnapshot (pv_per_unit = null) → ใช้ค่าปัจจุบันเหมือนเดิม
        //    (commission_rate ของบรรทัดเก่าเชื่อไม่ได้ — เคยเป็นค่าที่ผู้ขายกรอกเอง)
        $hasSnapshot = $item->pv_per_unit !== null;
        $snapshotGpRate = $official ? 0.0 : max(0.0, (float) $item->commission_rate);
        $snapshotPv = $hasSnapshot ? max(0.0, (float) $item->pv_per_unit) : 0.0;

        if ($product instanceof Product) {
            $opts = $engine->optionsForProduct($product);
            $gpInfo = $engine->gpRateInfoForProduct($product);
            $gpSource = $gpInfo['source'];

            if ($hasSnapshot) {
                $opts['gp_rate'] = $snapshotGpRate;
                $opts['pv'] = $snapshotPv;
                $gpSource = 'order_item_snapshot';
            }
        } else {
            // สินค้าถูกลบถาวร → ใช้อัตรา GP ตอนซื้อ (บรรทัดเก่าไม่มี snapshot: ไม่ต่ำกว่าขั้นต่ำ) และสถานะ VAT ของร้านผู้ขาย
            $store = VendorStore::currentFor((int) $item->seller_id);
            $opts = [
                'gp_rate' => $hasSnapshot
                    ? $snapshotGpRate
                    : ($official ? 0.0 : max($engine->minGpRate(), (float) $item->commission_rate)),
                'pv' => $snapshotPv,
                'vat_registered' => $engine->buyerVatEnabled()
                    ? false
                    : ($official ? $engine->officialShopVatRegistered() : $engine->storeVatRegistered($store)),
            ];
            $gpSource = 'order_item_snapshot';
        }

        // 🧭 วิธีคิด GP ตามที่ล็อกไว้บนบรรทัด (2026-12-19): ออเดอร์ใหม่ = markup (GP บวกบนราคาร้าน)
        //    บรรทัดเก่า (gp_mode = null) = inclusive แบบเดิม — ออเดอร์ที่สั่งไปแล้วแบ่งเงินเหมือนเดิมทุกบาท
        $opts['gp_mode'] = $item->getAttribute('gp_mode') === PricingEngine::GP_MODE_MARKUP
            ? PricingEngine::GP_MODE_MARKUP
            : PricingEngine::GP_MODE_INCLUSIVE;
        // ลูกค้าเป็นผู้จ่าย VAT (รวมในราคา / บวกบนยอดชำระ) → ไม่ถอดจากเงินร้านแบบเดิม
        if ($opts['gp_mode'] === PricingEngine::GP_MODE_MARKUP) {
            $opts['vat_registered'] = false;
        }
        // 🧾 ร้านจด VAT ณ ตอนสั่ง: ราคารวม VAT แล้ว → ถอด VAT ก่อนคิด GP ด้วยอัตราที่ล็อกบนออเดอร์
        //    (ร้านเปลี่ยนสถานะ VAT ทีหลังไม่กระทบออเดอร์ที่สั่งไปแล้ว)
        $opts['vat_included'] = $vatRateInPrices > 0;
        if ($opts['vat_included']) {
            $opts['vat_registered'] = false;
            $opts['vat_rate'] = $vatRateInPrices;
        }

        // คิดทั้งบรรทัดเป็นก้อนเดียว (ยอดหลังส่วนลดรายการ) → PV ต้องเป็นยอดรวมของบรรทัด
        unset($opts['cost_per_unit']);
        $pvPerUnit = $noPv ? 0.0 : max(0.0, (float) ($opts['pv'] ?? 0));
        // 🛡️ F7: PV เฉลี่ยตามส่วนลดของบรรทัด (ยอดหลังส่วนลด ÷ ยอดก่อนส่วนลด)
        //    เดิมคูปองร้าน 970 จากสินค้า 1,070 ยังได้ PV 1,070 → คอมคิดจาก PV เต็มแต่เงินเข้ากองแค่ 50
        $opts['pv'] = round($pvPerUnit * $qty * self::lineSaleRatio($item, $gross), 2);

        return [
            'item' => $item,
            'breakdown' => $engine->breakdown($gross, 1, $opts),
            'gp_source' => $gpSource,
            'snapshot_gp_rate' => (float) $item->commission_rate,
            'pv_per_unit' => $pvPerUnit,
            'official' => $official,
        ];
    }

    /**
     * สัดส่วนยอดขายจริงของบรรทัด = ยอดหลังส่วนลด ÷ ยอดก่อนส่วนลด (0..1) — ใช้เฉลี่ย PV ตามส่วนลด (audit F7)
     *
     * ยอดก่อนส่วนลด = order_items.subtotal (ไม่มี = unit_price × quantity) · หาไม่ได้/เป็น 0 → 1 (ไม่ลด PV)
     * หมายเหตุ: คูปองแพลตฟอร์มไม่หักใน order_items.total — ร้านได้ราคาเต็มและเงินเข้ากองเต็ม PV จึงไม่ลด
     */
    public static function lineSaleRatio(OrderItem $item, float $lineTotal): float
    {
        $before = (float) $item->subtotal;
        if ($before <= 0) {
            $before = (float) $item->unit_price * max(1, (int) $item->quantity);
        }

        if ($before <= 0) {
            return 1.0;
        }

        return max(0.0, min(1.0, $lineTotal / $before));
    }

    /**
     * แบ่งเงินส่วนของผู้ขาย 1 ราย
     *
     * @param  Collection<int, array>  $rows  ผลจาก computeItem ของผู้ขายรายนี้
     */
    protected function processSellerItems(
        Order $order,
        int $sellerId,
        Collection $rows,
        float $shippingShare,
        PricingEngine $engine,
        float $discountDeduction = 0.0,
        float $riderDeduction = 0.0,
        array $riderCosts = [],
    ): array {
        $seller = User::withTrashed()->find($sellerId);
        if (! $seller) {
            // order_items.seller_id มี FK cascade → ไม่ควรเกิด ถ้าเกิดให้ rollback ทั้งออเดอร์แล้วให้แอดมินตรวจ
            throw new \RuntimeException("Seller #{$sellerId} not found for order #{$order->id}");
        }

        $gross = round($rows->sum(fn ($r) => $r['breakdown']->gross), 2);
        $gp = round($rows->sum(fn ($r) => $r['breakdown']->gp_amount), 2);
        $vat = round($rows->sum(fn ($r) => $r['breakdown']->vat_amount), 2);
        $pool = round($rows->sum(fn ($r) => $r['breakdown']->referral_pool_amount), 2);
        $pv = round($rows->sum(fn ($r) => $r['breakdown']->pv_total), 2);
        $net = round($gross - $gp - $vat - $pool, 2);

        if ($net < 0) {
            // GP+VAT เกินยอดขาย (อัตราผิดปกติ) → ลด GP ลงให้ผู้ขายไม่ติดลบ และบัญชีรวมยังเท่ายอดขาย
            Log::warning('Order distribution: seller net negative, GP reduced', [
                'order_id' => $order->id,
                'seller_id' => $sellerId,
                'gross' => $gross,
                'gp' => $gp,
                'vat' => $vat,
                'pool' => $pool,
            ]);
            $gp = round(max(0.0, $gp + $net), 2);
            $net = 0.0;
        }

        $shippingShare = round(max(0.0, $shippingShare), 2);
        $ledgerGross = round($gross + $shippingShare, 2);
        // ส่วนลดของร้านที่ยังไม่ถูกหักในยอดสินค้า → หักจากรายได้ร้าน (ไม่ให้ติดลบ)
        $discountDeduction = round(min(max(0.0, $discountDeduction), $net + $shippingShare), 2);
        // ไรเดอร์รอบ 2: โบนัสไรเดอร์ + ค่าส่งที่ร้านออกให้ → หักจากรายได้ร้าน (ไม่ให้ติดลบ)
        $riderDeduction = $this->capRiderDeduction($order, $sellerId, $riderDeduction, $net + $shippingShare - $discountDeduction);
        $ledgerNet = round($net + $shippingShare - $discountDeduction - $riderDeduction, 2);

        $meta = [
            'order_number' => $order->order_number,
            'seller_id' => $sellerId,
            'items_count' => $rows->count(),
            'gross_amount' => $gross,
        ];

        if ($gp > 0) {
            $this->revenueService->collectPlatformFee($gp, 'Order', (int) $order->id, $sellerId, $meta);
        }
        // ราคารวม VAT: เก็บเข้ากระเป๋า vat ครั้งเดียวทั้งออเดอร์จาก orders.tax_amount (processOrderDistribution) — ห้ามเก็บซ้ำที่นี่
        if ($vat > 0 && ! $order->vat_included) {
            $this->revenueService->collectVat($vat, 'Order', (int) $order->id, $meta);
        }
        if ($pool > 0) {
            $this->revenueService->collectMlmPool($pool, 'Order', (int) $order->id, $meta);
        }
        if ($ledgerNet > 0) {
            $this->payoutService->holdInEscrow($ledgerNet, $order, $sellerId, ['shipping_share' => $shippingShare]);
        }

        $availableAt = $this->payoutService->availableAtFor($order);
        $vatRegistered = $rows->contains(fn ($r) => $r['breakdown']->vat_rate > 0);
        // 🧾 (2026-12-25) ออเดอร์ที่ไม่ได้คิด VAT เลย (ร้านไม่จด VAT ตอนลูกค้าสั่ง) → หัก ณ ที่จ่ายตอนร้านถอนเงินก้อนนี้
        //    ออเดอร์ที่คิด VAT ไปแล้ว (ร้านจด VAT หรือสั่งก่อนเปลี่ยนกติกา) ไม่หักซ้ำ
        $incomeSource = $vat <= 0 && (float) $order->tax_amount <= 0
            ? WalletIncomeSource::SHOP_NO_VAT
            : WalletIncomeSource::SHOP;

        $ledger = EarningsLedger::create([
            'user_id' => $sellerId,
            'earning_type' => EarningsLedger::TYPE_SELLER_SALE,
            'source_type' => 'Order',
            'source_id' => $order->id,
            'gross_amount' => $ledgerGross,
            'platform_fee' => $gp,
            'vat_amount' => $vat,
            'mlm_commission' => $pool,
            'other_deductions' => round($discountDeduction + $riderDeduction, 2),
            'debt_deduction' => 0,
            'net_amount' => $ledgerNet,
            'status' => EarningsLedger::STATUS_PENDING,
            'available_at' => $availableAt,
            'description' => mb_substr("รายได้จากการขาย ออเดอร์ #{$order->order_number}", 0, 255),
            'breakdown' => [
                'version' => 2,
                'formula' => 'pricing_engine',
                'items' => $rows->map(fn ($r) => $this->itemBreakdownRow($r))->values()->all(),
                'rider_costs' => $this->riderCostsBreakdown($riderCosts, $riderDeduction),
                'calculations' => [
                    'items_gross' => $gross,
                    'shipping_share' => $shippingShare,
                    'store_discount_deduction' => $discountDeduction,
                    'rider_cost_deduction' => $riderDeduction,
                    'gross_amount' => $ledgerGross,
                    'platform_fee' => $gp,
                    'vat_amount' => $vat,
                    'mlm_commission' => $pool,
                    'pv_total' => $pv,
                    'net_amount' => $ledgerNet,
                    'vat_registered' => $vatRegistered,
                    'income_source' => $incomeSource,
                    'mlm_enabled' => $engine->mlmEnabled(),
                ],
                'shipping_share' => $shippingShare,
                'release_rule' => ! empty($riderCosts['deferred_rider']) ? 'after_handover' : 'after_delivery_plus_holding_days',
                'holding_days' => ! empty($riderCosts['deferred_rider']) ? 0 : $this->payoutService->holdingDays(),
            ],
        ]);

        return [
            'type' => 'seller',
            'seller_id' => $sellerId,
            'seller_name' => $seller->name,
            'gross_amount' => $ledgerGross,
            'items_gross' => $gross,
            'shipping_share' => $shippingShare,
            'platform_fee' => $gp,
            'vat_amount' => $vat,
            'mlm_commission' => $pool,
            'pv_total' => $pv,
            'rider_cost_deduction' => $riderDeduction,
            'net_amount' => $ledgerNet,
            'earning_entry_id' => $ledger->id,
            'available_at' => $availableAt?->toDateTimeString(),
        ];
    }

    /**
     * สินค้าร้านทางการ (แพลตฟอร์มขายเอง) — ไม่มี GP, VAT ตามการจดทะเบียนของร้านทางการ
     *
     * @param  Collection<int, array>  $rows
     */
    protected function processAdminShopItems(
        Order $order,
        Collection $rows,
        float $shippingShare,
        float $discountDeduction = 0.0,
        float $riderDeduction = 0.0,
        array $riderCosts = [],
    ): array {
        $gross = round($rows->sum(fn ($r) => $r['breakdown']->gross), 2);
        $vat = round($rows->sum(fn ($r) => $r['breakdown']->vat_amount), 2);
        $pool = round($rows->sum(fn ($r) => $r['breakdown']->referral_pool_amount), 2);
        $pv = round($rows->sum(fn ($r) => $r['breakdown']->pv_total), 2);
        $shippingShare = round(max(0.0, $shippingShare), 2);
        $net = round(max(0.0, $gross - $vat - $pool) + $shippingShare, 2);
        $discountDeduction = round(min(max(0.0, $discountDeduction), $net), 2);
        $net = round($net - $discountDeduction, 2);
        // ไรเดอร์รอบ 2: ร้านทางการก็จ่ายโบนัสไรเดอร์/ค่าส่งที่ออกให้จากรายได้ของตัวเอง
        $riderDeduction = $this->capRiderDeduction($order, 0, $riderDeduction, $net);
        $net = round($net - $riderDeduction, 2);

        $meta = ['order_number' => $order->order_number, 'source' => 'admin_shop'];

        if ($vat > 0 && ! $order->vat_included) {
            $this->revenueService->collectVat($vat, 'Order', (int) $order->id, $meta);
        }
        if ($pool > 0) {
            $this->revenueService->collectMlmPool($pool, 'Order', (int) $order->id, $meta);
        }

        // บันทึกเสมอแม้เป็น 0 → เป็นหลักฐานว่าแบ่งแล้ว (cron จะไม่หยิบซ้ำ)
        $this->revenueService->recordIncome(
            'admin_shop',
            $net,
            'admin_shop_sale',
            "รายได้ร้านทางการ ออเดอร์ #{$order->order_number}",
            'Order',
            (int) $order->id,
            null,
            [
                'items_count' => $rows->count(),
                'gross_amount' => $gross,
                'shipping_share' => $shippingShare,
                'store_discount_deduction' => $discountDeduction,
                'rider_cost_deduction' => $riderDeduction,
                'rider_costs' => $this->riderCostsBreakdown($riderCosts, $riderDeduction),
                'vat_amount' => $vat,
                'mlm_commission' => $pool,
                'items' => $rows->map(fn ($r) => $this->itemBreakdownRow($r))->values()->all(),
            ]
        );

        return [
            'type' => 'admin_shop',
            'gross_amount' => round($gross + $shippingShare, 2),
            'items_gross' => $gross,
            'shipping_share' => $shippingShare,
            'platform_fee' => 0.0,
            'vat_amount' => $vat,
            'mlm_commission' => $pool,
            'pv_total' => $pv,
            'net_amount' => $net,
            'items_count' => $rows->count(),
        ];
    }

    /**
     * ค่าคอมแนะนำ/MLM ของออเดอร์ (เรียกเมื่อเปิดระบบ MLM เท่านั้น)
     *
     * @param  array{total_pv: float, pv_amount_thb: float, items: array}  $pvData
     */
    protected function processMlmCommissions(Order $order, array $pvData): array
    {
        try {
            if ($pvData['total_pv'] > 0) {
                // ใช้เงื่อนไขเดียวกับ engine (สมาชิกทุกสถานะ) — เดิมกรองเฉพาะ active แต่ engine ยังลง PV ขา binary
                // ให้ upline ของผู้ซื้อที่ไม่ active → ไม่มีแถว PV ให้จดว่าลงขาให้ใคร คืนเงินแล้วย้อน PV ขาไม่ได้
                // และไม่มีตัวกันลง PV ขาซ้ำ · สถานะไม่ active ยังทำให้ตัวเองไม่ได้รับคอม (MlmRetentionHelper)
                $buyerMember = MlmMember::where('user_id', $order->user_id)->first();

                if ($buyerMember) {
                    (new MlmPvService)->recordPvTransaction($buyerMember, $order, $pvData);
                    $buyerMember->increment('total_pv', $pvData['total_pv']);
                    $buyerMember->update(['last_purchase_at' => now()]);
                }
            }

            $result = $this->mlmCommissionService->processOrderCommissions($order, $pvData);

            if (! empty($result['failed'])) {
                // เงินผู้ขายแบ่งต่อได้ แต่คอมสายงานต้องลองใหม่ (mlm:retry-order-commissions) — ไม่ใช่หายเงียบ
                MlmCommissionFailure::record($order, $pvData, (string) ($result['error'] ?? 'unknown'));
            }

            return [
                'success' => empty($result['failed']),
                'direct_referral' => $result['direct_referral'],
                'unilevel' => $result['unilevel'],
                'binary' => $result['binary'],
                'total_pv' => $pvData['total_pv'],
                'pv_amount_thb' => $pvData['pv_amount_thb'],
            ];
        } catch (\Throwable $e) {
            // deadlock: InnoDB ย้อนทั้ง transaction แล้ว → ให้การแบ่งเงินทั้งออเดอร์ล้ม cron ลองใหม่ทั้งก้อน
            if ($this->mlmCommissionService->isConcurrencyError($e)) {
                throw $e;
            }

            // คอม MLM ล้มต้องไม่ทำให้เงินผู้ขายไม่ถูกแบ่ง — log ไว้ให้แอดมินตรวจ + จำไว้ลองใหม่
            Log::error('MLM Commission processing failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            try {
                MlmCommissionFailure::record($order, $pvData, $e->getMessage());
            } catch (\Throwable $recordError) {
                TransactionGuard::rethrowIfAborted($recordError);

                Log::critical('Could not record MLM commission failure for retry', [
                    'order_id' => $order->id,
                    'error' => $recordError->getMessage(),
                ]);
            }

            return [
                'success' => false,
                'direct_referral' => null,
                'unilevel' => [],
                'binary' => [],
            ];
        }
    }

    /**
     * ข้อมูล PV ของออเดอร์ (จาก PricingEngine — PV ที่ตั้งไว้จริงเท่านั้น)
     *
     * @param  Collection<int, array>  $computed
     * @return array{total_pv: float, pv_amount_thb: float, items: array}
     */
    protected function pvData(Collection $computed): array
    {
        $items = [];
        $totalPv = 0.0;
        $amount = 0.0;

        foreach ($computed as $row) {
            /** @var PriceBreakdown $b */
            $b = $row['breakdown'];
            if ($b->pv_total <= 0) {
                continue;
            }

            $totalPv += $b->pv_total;
            $amount += $b->referral_pool_amount;
            $items[] = [
                'product_id' => $row['item']->product_id,
                'product_name' => $row['item']->product_name,
                'quantity' => (int) $row['item']->quantity,
                'total' => (float) $row['item']->total,
                'pv_source' => 'pricing_engine',
                'pv_points' => round($b->pv_total, 2),
                'pv_amount_thb' => round($b->referral_pool_amount, 2),
            ];
        }

        return [
            'total_pv' => round($totalPv, 2),
            'pv_amount_thb' => round($amount, 2),
            'items' => $items,
        ];
    }

    /**
     * น้ำหนักสำหรับแบ่งค่าส่งต่อร้าน = ค่าส่งตามตั้งค่าสินค้าของแต่ละร้าน (สินค้าดิจิทัล = 0)
     * ถ้าคำนวณไม่ได้หรือเป็น 0 ทั้งหมด → ใช้ยอดขายของสินค้าที่ต้องส่ง
     *
     * @param  Collection<int, Collection<int, array>>  $groups
     * @return array<int, float>
     */
    protected function shippingWeights(Collection $groups): array
    {
        $byFee = [];
        $byGross = [];
        $shipping = new ShippingService;

        foreach ($groups as $sellerId => $rows) {
            $fee = 0.0;
            $gross = 0.0;
            $lines = collect();

            foreach ($rows as $row) {
                $product = $row['item']->product;
                if ($product instanceof Product && $product->is_virtual) {
                    continue;
                }

                $gross += (float) $row['breakdown']->gross;

                if ($product instanceof Product) {
                    $lines->push((object) ['product' => $product, 'quantity' => max(1, (int) $row['item']->quantity)]);
                }
            }

            // สูตรเดียวกับตะกร้า: ค่าส่งของร้านคิดครั้งเดียวต่อร้าน + เกณฑ์ส่งฟรีของร้าน
            if ($lines->isNotEmpty()) {
                try {
                    $fee = (float) ($shipping->calculateForCart($lines)['total_shipping'] ?? 0);
                } catch (\Throwable $e) {
                    Log::debug('Order distribution: shipping weight fallback', ['seller_id' => (int) $sellerId]);
                }
            }

            $byFee[(int) $sellerId] = round($fee, 2);
            $byGross[(int) $sellerId] = round($gross, 2);
        }

        return array_sum($byFee) > 0 ? $byFee : $byGross;
    }

    /**
     * แบ่งค่าส่งของออเดอร์ตามน้ำหนัก (ปัดเป็นสตางค์ ผลรวมเท่าค่าส่งพอดี — เศษไปอยู่ร้านสุดท้ายที่มีน้ำหนัก)
     *
     * ฟังก์ชันบริสุทธิ์ (ไม่แตะฐานข้อมูล) — ทดสอบได้โดยตรง
     *
     * @param  array<int, float>  $weights  seller_id => น้ำหนัก
     * @return array<int, float> seller_id => ค่าส่งที่ได้
     */
    public static function allocateShippingShares(float $shippingFee, array $weights): array
    {
        $shares = array_fill_keys(array_keys($weights), 0.0);
        $shippingFee = round(max(0.0, $shippingFee), 2);

        if ($shippingFee <= 0 || $weights === []) {
            return $shares;
        }

        $positive = array_filter($weights, fn ($w) => is_numeric($w) && (float) $w > 0);
        if ($positive === []) {
            // ไม่มีน้ำหนักเลย (เช่น ทุกร้านเป็นสินค้าดิจิทัล) → แบ่งเท่าๆ กัน
            $positive = array_fill_keys(array_keys($weights), 1.0);
        }

        $totalWeight = array_sum($positive);
        $remaining = $shippingFee;
        $keys = array_keys($positive);
        $lastKey = end($keys);

        foreach ($positive as $sellerId => $weight) {
            if ($sellerId === $lastKey) {
                $shares[$sellerId] = round($remaining, 2);
                break;
            }

            $part = round($shippingFee * (float) $weight / $totalWeight, 2);
            $part = min($part, $remaining);
            $shares[$sellerId] = $part;
            $remaining = round($remaining - $part, 2);
        }

        return $shares;
    }

    /**
     * แยกส่วนลดของออเดอร์ว่าใครออกเงิน และผลต่อการแบ่งเงิน
     *
     * - คูปองของร้าน (store): ร้านรับภาระทั้งหมด
     *     · ส่วนลดสินค้าถูกหักใน order_items.total แล้ว (item_discount_absorbed) — ส่วนที่ยังไม่หัก → seller_deduction
     *     · ส่วนลดค่าส่ง → ร้านได้ค่าส่งเฉพาะที่ผู้ซื้อจ่ายจริง (seller_shipping_base = ค่าส่ง − ส่วนลดค่าส่ง)
     *     · แพลตฟอร์มไม่ลงรายจ่าย (platform_expense = 0)
     * - คูปองของแพลตฟอร์ม (platform): ร้านได้ราคาเต็ม + ค่าส่งเต็ม แพลตฟอร์มลงรายจ่ายเท่าส่วนลดที่ร้านไม่ได้รับภาระ
     *
     * ฟังก์ชันบริสุทธิ์ (ไม่แตะฐานข้อมูล) — ทดสอบได้โดยตรง · ผลรวมเงินทุกฝ่ายเท่ายอดที่ผู้ซื้อจ่ายเสมอ
     *
     * @param  float|null  $productDiscount  orders.product_discount (null = ออเดอร์เก่า → คำนวณย้อน)
     * @param  float|null  $shippingDiscount  orders.shipping_discount (null = ออเดอร์เก่า → คำนวณย้อน)
     * @param  string  $fundedBy  store | platform
     * @return array{funded_by: string, product_discount: float, shipping_discount: float, item_discount_absorbed: float, seller_shipping_base: float, seller_deduction: float, platform_expense: float}
     */
    public static function splitDiscount(
        float $discountAmount,
        float $shippingFee,
        float $itemDiscountAbsorbed,
        ?float $productDiscount,
        ?float $shippingDiscount,
        string $fundedBy
    ): array {
        $discountAmount = round(max(0.0, $discountAmount), 2);
        $shippingFee = round(max(0.0, $shippingFee), 2);
        $absorbed = round(max(0.0, $itemDiscountAbsorbed), 2);

        if ($shippingDiscount !== null) {
            $shipping = round(min(max(0.0, $shippingDiscount), $shippingFee), 2);
        } else {
            // ออเดอร์เก่า: ส่วนที่เกินส่วนลดสินค้า = ส่วนลดค่าส่ง (ไม่เกินค่าส่ง)
            $knownProduct = $productDiscount !== null ? max(0.0, $productDiscount) : $absorbed;
            $shipping = round(min(max(0.0, $discountAmount - $knownProduct), $shippingFee), 2);
        }

        $product = $productDiscount !== null
            ? round(max(0.0, $productDiscount), 2)
            : round(max(0.0, $discountAmount - $shipping), 2);

        // ส่วนลดสินค้าที่ยังไม่ถูกหักใน order_items.total
        $unabsorbed = round(max(0.0, $product - $absorbed), 2);
        $fundedBy = $fundedBy === 'store' ? 'store' : 'platform';

        if ($fundedBy === 'store') {
            return [
                'funded_by' => 'store',
                'product_discount' => $product,
                'shipping_discount' => $shipping,
                'item_discount_absorbed' => $absorbed,
                'seller_shipping_base' => round($shippingFee - $shipping, 2),
                'seller_deduction' => $unabsorbed,
                'platform_expense' => 0.0,
            ];
        }

        return [
            'funded_by' => 'platform',
            'product_discount' => $product,
            'shipping_discount' => $shipping,
            'item_discount_absorbed' => $absorbed,
            'seller_shipping_base' => $shippingFee,
            'seller_deduction' => 0.0,
            'platform_expense' => round($unabsorbed + $shipping, 2),
        ];
    }

    /**
     * ส่วนลดของออเดอร์นี้แยกตามผู้ออกเงิน — ใช้ร่วมกันทั้งตอนแบ่งเงินจริงและตอนประมาณยอดร้าน
     *
     * 🧾 ออเดอร์ที่ราคารวม VAT: ค่าส่งและส่วนลดที่ยังไม่หักรายบรรทัดถอด VAT ออกก่อน
     *    (VAT ส่วนนั้นอยู่ใน orders.tax_amount แล้ว — ไม่ถอด = จ่ายออกเกินเงินที่รับมา)
     *
     * @param  Collection<int, OrderItem>  $items
     * @return array{funded_by: string, product_discount: float, shipping_discount: float, item_discount_absorbed: float, seller_shipping_base: float, seller_deduction: float, platform_expense: float}
     */
    protected function discountSplitFor(Order $order, Collection $items): array
    {
        $absorbed = round((float) $items->sum(fn (OrderItem $item) => (float) $item->discount_amount), 2);
        $productDiscount = $order->product_discount !== null ? (float) $order->product_discount : null;
        $shippingDiscount = $order->shipping_discount !== null ? (float) $order->shipping_discount : null;

        if ($order->vat_included) {
            $productDiscount = round($absorbed + $order->withoutVat(max(0.0, (float) $productDiscount - $absorbed)), 2);
            $shippingDiscount = $order->shippingDiscountWithoutVat();
        }

        return self::splitDiscount(
            (float) $order->discount_amount,
            $order->withoutVat((float) $order->shipping_fee),
            $absorbed,
            $productDiscount,
            $shippingDiscount,
            (float) $order->discount_amount > 0 ? $this->discountFundedBy($order) : 'platform'
        );
    }

    /**
     * ผู้ออกเงินส่วนลดของออเดอร์: store | platform
     *
     * orders.discount_funded_by (ออเดอร์ใหม่) → ไม่มีให้ดูคูปองที่ใช้ (coupons.store_id ไม่ว่าง = คูปองร้าน)
     * → ไม่พบคูปอง = ส่วนลดเก่าของแพลตฟอร์ม (โค้ดส่วนลดระบบเดิม)
     */
    protected function discountFundedBy(Order $order): string
    {
        $stored = $order->getAttribute('discount_funded_by');
        if (in_array($stored, ['store', 'platform'], true)) {
            return $stored;
        }

        try {
            $storeIds = DB::table('coupon_usages')
                ->join('coupons', 'coupons.id', '=', 'coupon_usages.coupon_id')
                ->where('coupon_usages.order_id', $order->id)
                ->pluck('coupons.store_id');

            if ($storeIds->isNotEmpty()) {
                return $storeIds->contains(fn ($id) => $id !== null) ? 'store' : 'platform';
            }
        } catch (\Throwable $e) {
            Log::warning('Order distribution: resolve coupon owner failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        return 'platform';
    }

    /**
     * ยอดที่ร้าน "ได้รับจริง" จากออเดอร์นี้ (อ่านอย่างเดียว — ไม่ล็อก ไม่บันทึก) สำหรับแสดงในแอป/หน้าร้านของผู้ขาย
     *
     * ทำไมต้องมี (2026-11-13): แอปร้านโชว์ "รายรับสุทธิ" = ผลรวม order_items.seller_earning (ยอดสินค้า − GP)
     * แต่เงินที่เข้าร้านจริง = ยอดสินค้า − VAT ในราคา − GP − ค่าแนะนำ + ค่าส่งพัสดุที่ร้านได้ (ก่อน VAT)
     *                            − ส่วนลดคูปองร้านที่ยังไม่หัก − โบนัสไรเดอร์ − ค่าส่งที่ร้านออกแทนผู้ซื้อ − คูปองค่าส่งของร้าน
     * ร้านตั้งโบนัส 10 + ส่งฟรี 35 บนออเดอร์ 200 (GP 10%) → จอขึ้น 180 แต่เงินเข้าจริง 135
     *
     * - แบ่งเงินแล้ว → อ่านจาก EarningsLedger ของออเดอร์ (ยอดที่จ่ายจริง · final = true)
     * - ยังไม่แบ่ง → คิดด้วยสูตรเดียวกับ processOrderDistribution จากอัตราปัจจุบัน (ยอดประมาณการ · final = false)
     *   ※ ส่วนนี้ต้องให้ผลเท่ากับ processSellerItems เสมอ — มีเทสต์เทียบกับ ledger จริง (SellerPayoutPreviewTest)
     *
     * @return array{final: bool, items_gross: float, platform_fee: float, vat_amount: float, referral_amount: float, shipping_income: float, store_discount_deduction: float, rider_bonus: float, delivery_subsidy: float, store_shipping_discount: float, rider_cost_deduction: float, net_payout: float}|null
     *                                                                                                                                                                                                                                                                                                           null = ร้านทางการ / ออเดอร์ไม่มีสินค้าของร้านนี้ / ออเดอร์ยกเลิกหรือคืนเงิน
     */
    public function sellerPayoutFor(Order $order, int $sellerId): ?array
    {
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return null;
        }

        $ledger = EarningsLedger::query()
            ->where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('user_id', $sellerId)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->where('status', '!=', EarningsLedger::STATUS_CANCELLED)
            ->latest('id')
            ->first();

        if ($ledger) {
            return $this->payoutFromLedger($ledger);
        }

        $officialSellerId = $this->officialSellerId();
        if ($officialSellerId !== null && $sellerId === $officialSellerId) {
            return null;
        }

        $items = OrderItem::where('order_id', $order->id)
            ->with(['product' => fn ($q) => $q->withTrashed()])
            ->orderBy('id')
            ->get();

        $engine = app(PricingEngine::class);
        $noPv = $order->isPaidWithCoins();
        $groups = $items
            ->map(fn (OrderItem $item) => $this->computeItem($engine, $item, $officialSellerId, $noPv, $order->vatRateInPrices()))
            ->groupBy(fn (array $row) => (int) $row['item']->seller_id);

        $rows = $groups->get($sellerId);
        if (! $rows || $rows->isEmpty()) {
            return null;
        }

        // ===== ลำดับเดียวกับ processOrderDistribution =====
        $discount = $this->discountSplitFor($order, $items);
        $riderCosts = $this->riderCostsFor($order, $discount);

        $shippingShares = self::allocateShippingShares(
            $riderCosts['deferred_rider'] ? 0.0 : $discount['seller_shipping_base'],
            $this->shippingWeights($groups)
        );
        $grossWeights = $groups->map(fn ($g) => round($g->sum(fn ($r) => $r['breakdown']->gross), 2))->all();
        $discountDeductions = self::allocateShippingShares($discount['seller_deduction'], $grossWeights);
        $riderDeductions = self::allocateShippingShares($riderCosts['total'], $grossWeights);

        // ===== ลำดับเดียวกับ processSellerItems =====
        $gross = round($rows->sum(fn ($r) => $r['breakdown']->gross), 2);
        $gp = round($rows->sum(fn ($r) => $r['breakdown']->gp_amount), 2);
        $vat = round($rows->sum(fn ($r) => $r['breakdown']->vat_amount), 2);
        $pool = round($rows->sum(fn ($r) => $r['breakdown']->referral_pool_amount), 2);
        $net = round($gross - $gp - $vat - $pool, 2);
        if ($net < 0) {
            $gp = round(max(0.0, $gp + $net), 2);
            $net = 0.0;
        }

        $shippingShare = round(max(0.0, (float) ($shippingShares[$sellerId] ?? 0.0)), 2);
        $discountDeduction = round(min(max(0.0, (float) ($discountDeductions[$sellerId] ?? 0.0)), $net + $shippingShare), 2);
        $riderRequested = round(max(0.0, (float) ($riderDeductions[$sellerId] ?? 0.0)), 2);
        $riderDeduction = min($riderRequested, round(max(0.0, $net + $shippingShare - $discountDeduction), 2));

        return $this->payoutPayload(
            false,
            $gross,
            $gp,
            $vat,
            $pool,
            $shippingShare,
            $discountDeduction,
            $riderCosts,
            $riderDeduction,
            round($net + $shippingShare - $discountDeduction - $riderDeduction, 2),
        );
    }

    /**
     * ยอดที่จ่ายจริงจาก EarningsLedger (หลังแบ่งเงินแล้ว)
     *
     * @return array<string, mixed>
     */
    protected function payoutFromLedger(EarningsLedger $ledger): array
    {
        $breakdown = is_array($ledger->breakdown) ? $ledger->breakdown : [];
        $calc = is_array($breakdown['calculations'] ?? null) ? $breakdown['calculations'] : [];
        $rider = is_array($breakdown['rider_costs'] ?? null) ? $breakdown['rider_costs'] : [];

        $shippingShare = round((float) ($calc['shipping_share'] ?? $breakdown['shipping_share'] ?? 0), 2);
        $discountDeduction = round((float) ($calc['store_discount_deduction'] ?? 0), 2);
        // ledger รุ่นเก่าไม่มี rider_cost_deduction → ส่วนหักอื่นที่เหลือจากส่วนลดร้าน
        $riderDeduction = round((float) ($calc['rider_cost_deduction'] ?? max(0.0, (float) $ledger->other_deductions - $discountDeduction)), 2);

        return $this->payoutPayload(
            true,
            round((float) ($calc['items_gross'] ?? ((float) $ledger->gross_amount - $shippingShare)), 2),
            round((float) $ledger->platform_fee, 2),
            round((float) $ledger->vat_amount, 2),
            round((float) $ledger->mlm_commission, 2),
            $shippingShare,
            $discountDeduction,
            [
                'bonus' => (float) ($rider['rider_bonus'] ?? 0),
                'subsidy' => (float) ($rider['delivery_subsidy'] ?? 0),
                'shipping_discount' => (float) ($rider['store_shipping_discount'] ?? 0),
            ],
            $riderDeduction,
            round((float) $ledger->net_amount, 2),
        );
    }

    /**
     * รูปเดียวของ "ยอดที่ร้านได้รับ" — ต้นทุนไรเดอร์ที่หักจริงแจกตามลำดับ: ค่าส่งที่ร้านออก → คูปองค่าส่งร้าน → โบนัสไรเดอร์
     * (หักได้ไม่ครบเพราะเกินรายได้ร้าน = แพลตฟอร์มรับส่วนเกิน → แถวที่แสดงรวมกันเท่ายอดที่หักจริงเสมอ)
     *
     * @param  array<string, mixed>  $riderCosts  bonus, subsidy, shipping_discount (ยอดที่ล็อกบนออเดอร์)
     * @return array<string, mixed>
     */
    protected function payoutPayload(
        bool $final,
        float $gross,
        float $gp,
        float $vat,
        float $pool,
        float $shippingShare,
        float $discountDeduction,
        array $riderCosts,
        float $riderDeduction,
        float $netPayout,
    ): array {
        $left = round(max(0.0, $riderDeduction), 2);
        $take = function (float $want) use (&$left): float {
            $got = round(min(max(0.0, $want), $left), 2);
            $left = round($left - $got, 2);

            return $got;
        };

        $subsidy = $take((float) ($riderCosts['subsidy'] ?? 0));
        $shippingDiscount = $take((float) ($riderCosts['shipping_discount'] ?? 0));
        $bonus = $take((float) ($riderCosts['bonus'] ?? 0));
        // ออเดอร์หลายร้าน: ส่วนที่ปันมาอาจไม่ลงตัวกับลำดับข้างบน → เศษที่เหลือรวมเข้าโบนัสไรเดอร์ ให้ผลรวมเท่ายอดหักจริง
        $bonus = round($bonus + $left, 2);

        return [
            'final' => $final,
            'items_gross' => round($gross, 2),
            'platform_fee' => round($gp, 2),
            'vat_amount' => round($vat, 2),
            'referral_amount' => round($pool, 2),
            'shipping_income' => round($shippingShare, 2),
            'store_discount_deduction' => round($discountDeduction, 2),
            'rider_bonus' => $bonus,
            'delivery_subsidy' => $subsidy,
            'store_shipping_discount' => $shippingDiscount,
            'rider_cost_deduction' => round($riderDeduction, 2),
            'net_payout' => round($netPayout, 2),
        ];
    }

    /**
     * ออเดอร์นี้แบ่งเงินแล้วหรือยัง
     *
     * มี EarningsLedger ของออเดอร์ หรือมีรายการเงินเข้ากระเป๋าแพลตฟอร์มจากการแบ่งเงิน
     * (ออเดอร์ร้านทางการล้วนไม่มี ledger — ดูจาก admin_shop_sale)
     */
    public function isOrderDistributed(Order $order): bool
    {
        if (EarningsLedger::withTrashed()
            ->where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->exists()) {
            return true;
        }

        return PlatformTransaction::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('type', PlatformTransaction::TYPE_INCOME)
            ->whereIn('sub_type', self::DISTRIBUTION_SUB_TYPES)
            ->exists();
    }

    /**
     * ออเดอร์ที่ชำระแล้วแต่ยังไม่ถูกแบ่งเงิน
     *
     * @param  bool  $respectCutoff  true = ข้ามออเดอร์ที่ชำระก่อน money.distribution_backfill_from
     */
    public function pendingOrdersQuery(bool $respectCutoff = true)
    {
        $query = Order::query()
            ->where('payment_status', 'paid')
            ->whereNotIn('status', ['cancelled', 'refunded'])
            // ไรเดอร์รอบ 2: เงินพักแบ่งได้หลังส่งมอบสำเร็จเท่านั้น
            ->where(function ($q) {
                $q->where('settlement_deferred', false)
                    ->orWhereIn('status', SellerPayoutService::DELIVERED_STATUSES);
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('earnings_ledger')
                    ->whereColumn('earnings_ledger.source_id', 'orders.id')
                    ->where('earnings_ledger.source_type', 'Order');
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('platform_transactions')
                    ->whereColumn('platform_transactions.source_id', 'orders.id')
                    ->where('platform_transactions.source_type', 'Order')
                    ->where('platform_transactions.type', PlatformTransaction::TYPE_INCOME)
                    ->whereIn('platform_transactions.sub_type', self::DISTRIBUTION_SUB_TYPES);
            });

        $cutoff = $respectCutoff ? $this->backfillCutoff() : null;
        if ($cutoff !== null) {
            $query->where(function ($q) use ($cutoff) {
                $q->where('paid_at', '>=', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff) {
                        $q2->whereNull('paid_at')->where('created_at', '>=', $cutoff);
                    });
            });
        }

        return $query->orderBy('id');
    }

    /**
     * @return Collection<int, Order>
     */
    public function getPendingOrders(int $limit = 100, bool $respectCutoff = true)
    {
        return $this->pendingOrdersQuery($respectCutoff)->limit(max(1, $limit))->get();
    }

    /**
     * แบ่งเงินออเดอร์ที่ค้าง (cron)
     *
     * @return array{processed: int, skipped: int, failed: int, errors: array<int, array{order_id: int, error: string}>}
     */
    public function processPendingOrders(int $limit = 100, bool $respectCutoff = true): array
    {
        $results = ['processed' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        foreach ($this->getPendingOrders($limit, $respectCutoff) as $order) {
            try {
                $outcome = $this->processOrderDistribution($order);
                if (! empty($outcome['skipped'])) {
                    $results['skipped']++;
                } else {
                    $results['processed']++;
                }
            } catch (\Throwable $e) {
                $results['failed']++;
                $results['errors'][] = ['order_id' => (int) $order->id, 'error' => $e->getMessage()];

                Log::error('Order distribution failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * เวลาเริ่มต้นของการแบ่งเงินย้อนหลัง (null = ไม่จำกัด)
     */
    public function backfillCutoff(): ?Carbon
    {
        try {
            $value = Setting::get(self::SETTING_BACKFILL_FROM);

            return $value ? Carbon::parse((string) $value) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * แถวสรุปของ 1 รายการสินค้า (เก็บใน breakdown ของ ledger)
     */
    protected function itemBreakdownRow(array $row): array
    {
        /** @var PriceBreakdown $b */
        $b = $row['breakdown'];
        $item = $row['item'];

        return [
            'order_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'quantity' => (int) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'total' => $b->gross,
            'gp_rate' => $b->gp_rate,
            'gp_source' => $row['gp_source'],
            'snapshot_gp_rate' => $row['snapshot_gp_rate'],
            'gp_amount' => $b->gp_amount,
            'vat_amount' => $b->vat_amount,
            'pv_per_unit' => $row['pv_per_unit'],
            'pv_total' => $b->pv_total,
            'referral_pool_amount' => $b->referral_pool_amount,
            'seller_net' => $b->seller_net,
        ];
    }

    /**
     * ไรเดอร์รอบ 2: ต้นทุนไรเดอร์ที่ร้านรับภาระ (ออเดอร์เงินพักที่ส่งด้วยไรเดอร์เท่านั้น)
     *
     * - bonus      = rider_bonus_amount (ร้านเติมให้ไรเดอร์ — ไรเดอร์ได้เต็มจำนวนผ่าน RiderEarningService)
     * - subsidy    = delivery_subsidy_amount (ร้านออกค่าส่งให้ผู้ซื้อ — "ส่งฟรี")
     * - shipping_discount = ส่วนลดค่าส่งจากคูปองของร้าน (ไรเดอร์ได้ค่าส่งเต็ม ร้านเป็นคนออกส่วนที่ลดให้ผู้ซื้อ)
     *
     * @param  array<string, mixed>  $discount  ผลจาก splitDiscount()
     * @return array{deferred_rider: bool, bonus: float, subsidy: float, shipping_discount: float, total: float}
     */
    protected function riderCostsFor(Order $order, array $discount): array
    {
        $deferredRider = (bool) $order->settlement_deferred && $order->isRiderDelivery();

        if (! $deferredRider) {
            return ['deferred_rider' => false, 'bonus' => 0.0, 'subsidy' => 0.0, 'shipping_discount' => 0.0, 'total' => 0.0];
        }

        $bonus = round(max(0.0, (float) $order->rider_bonus_amount), 2);
        $subsidy = round(max(0.0, (float) $order->delivery_subsidy_amount), 2);
        $shippingDiscount = ($discount['funded_by'] ?? 'platform') === 'store'
            ? round(max(0.0, (float) ($discount['shipping_discount'] ?? 0)), 2)
            : 0.0;

        return [
            'deferred_rider' => true,
            'bonus' => $bonus,
            'subsidy' => $subsidy,
            'shipping_discount' => $shippingDiscount,
            'total' => round($bonus + $subsidy + $shippingDiscount, 2),
        ];
    }

    /**
     * หักต้นทุนไรเดอร์ได้ไม่เกินรายได้ที่เหลือของร้าน (ด่านสำรอง — ส่วนเกินแพลตฟอร์มรับภาระ, log ไว้ให้ตรวจ)
     *
     * ปกติไม่ควรเกิด: ตอนสั่งซื้อจำกัดโบนัส/ค่าส่งที่ร้านออกไม่ให้เกินรายได้ร้านแล้ว (DeliveryFeeCalculator::capShopCosts)
     * แต่อัตรา GP/VAT/ค่าแนะนำอาจเปลี่ยนระหว่างสั่งกับส่งมอบ → หักได้น้อยกว่าค่าที่ล็อกไว้ ไรเดอร์ยังได้ shop_bonus เต็ม
     */
    protected function capRiderDeduction(Order $order, int $sellerId, float $requested, float $available): float
    {
        $requested = round(max(0.0, $requested), 2);
        $available = round(max(0.0, $available), 2);

        if ($requested > $available) {
            Log::warning('Order distribution: rider costs exceed seller earnings (less than the checkout snapshot), platform absorbs the rest', [
                'order_id' => $order->id,
                'seller_id' => $sellerId,
                'requested' => $requested,
                'available' => $available,
                'shortfall' => round($requested - $available, 2),
                'rider_bonus_amount' => round((float) $order->rider_bonus_amount, 2),
                'delivery_subsidy_amount' => round((float) $order->delivery_subsidy_amount, 2),
            ]);
        }

        return min($requested, $available);
    }

    /**
     * @param  array<string, mixed>  $riderCosts
     * @return array<string, mixed>|null
     */
    protected function riderCostsBreakdown(array $riderCosts, float $deducted): ?array
    {
        if (empty($riderCosts['deferred_rider'])) {
            return null;
        }

        return [
            'rider_bonus' => (float) ($riderCosts['bonus'] ?? 0),
            'delivery_subsidy' => (float) ($riderCosts['subsidy'] ?? 0),
            'store_shipping_discount' => (float) ($riderCosts['shipping_discount'] ?? 0),
            'deducted' => round($deducted, 2),
        ];
    }

    protected function skippedResult(Order $order, string $reason): array
    {
        return [
            'order_id' => (int) $order->id,
            'total_amount' => (float) $order->total_amount,
            'distributions' => [],
            'platform_collections' => [],
            'seller_earnings' => [],
            'mlm_commissions' => [],
            'skipped' => true,
            'reason' => $reason,
        ];
    }

    protected function officialSellerId(): ?int
    {
        try {
            return Product::findOfficialSellerId();
        } catch (\Throwable $e) {
            Log::warning('Order distribution: resolve official seller failed', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
