<?php

namespace App\Services;

use App\Models\DeliveryHandover;
use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\PayoutSetting;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletTransaction;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Wallet\WalletIncomeSource;
use App\Support\TransactionGuard;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * จ่ายรายได้ผู้ขายจริง (audit SELLER-01 / G18)
 *
 * วงจรเงินของผู้ขาย:
 *  1. ออเดอร์ชำระแล้ว → OrderDistributionService สร้าง EarningsLedger (pending) และพักเงินสุทธิของผู้ขาย
 *     ไว้ในกระเป๋าแพลตฟอร์ม "seller_escrow" (เงินพักรอจ่ายผู้ขาย)
 *  2. ออเดอร์ส่งถึงแล้ว (delivered/completed) + ครบ holding_days (หรือส่งพัสดุแล้วเกิน N วันโดยลูกค้าไม่กดยืนยัน,
 *     หรือสินค้าดิจิทัลล้วนที่จ่ายแล้วครบ holding_days) → releaseLedger()
 *  3. releaseLedger: หักเงินพักออกจาก seller_escrow → หักหนี้ค้าง (แต่ละก้อนเข้ากระเป๋าแพลตฟอร์มของมันเอง) → โอนเข้า wallet ผู้ขาย
 *     → ledger = paid (ทำครั้งเดียว: lock ออเดอร์ + ledger และเช็ครายการ wallet ที่อ้างอิง ledger เดิม)
 *  4. ผู้ขายถอนเงินผ่าน WithdrawalService ปกติ (KYC + PIN + แอดมินอนุมัติ)
 *
 * ค่าส่งที่พักไว้กับผู้ขาย: ถ้าออเดอร์ส่งโดยไรเดอร์แพลตฟอร์ม (RiderJob เสร็จแล้ว) ค่าส่งเป็นของไรเดอร์
 * (RiderEarningService จ่ายไรเดอร์แล้ว) → ไม่โอนส่วนค่าส่งให้ผู้ขาย
 */
class SellerPayoutService
{
    public const ESCROW_WALLET_SLUG = 'seller_escrow';

    public const ESCROW_HOLD_SUB_TYPE = 'seller_sale_hold';

    public const ESCROW_RELEASE_SUB_TYPE = 'seller_payout';

    public const ESCROW_REVERSAL_SUB_TYPE = 'seller_sale_refund';

    /** reference_type ของรายการเงินเข้า wallet ผู้ขาย (กันจ่ายซ้ำ) */
    public const WALLET_REFERENCE_TYPE = 'EarningsLedger';

    public const SETTING_SHIPPED_AUTO_RELEASE_DAYS = 'money.shipped_auto_release_days';

    public const DEFAULT_SHIPPED_AUTO_RELEASE_DAYS = 14;

    /** 📦 ส่งของด่วน: คนส่งแจ้งส่งถึงแล้วกี่ชั่วโมงจึงถือว่าผู้ซื้อได้ของ (กรณีไม่กดยืนยันและไม่แจ้งปัญหา) */
    public const SETTING_EXPRESS_CONFIRM_HOURS = 'money.express_confirm_hours';

    public const DEFAULT_EXPRESS_CONFIRM_HOURS = 24;

    /** sub_type ของเงินหักหนี้ที่เข้ากองทุนคืนเงิน */
    public const DEBT_COLLECTED_SUB_TYPE = 'debt_collected_from_earnings';

    /**
     * หนี้ที่ไม่ได้เกิดจากการคืนเงินลูกค้า → เงินที่หักได้ต้องเข้ากระเป๋าของมันเอง ไม่ใช่กองทุนคืนเงิน (2026-12-23)
     * VAT ขายหน้าร้าน = เงินภาษีที่แพลตฟอร์มต้องนำส่ง · GP / ค่าไรเดอร์ตลาดไทยพร้อม = ค่าธรรมเนียมแพลตฟอร์ม
     */
    public const DEBT_SOURCE_WALLETS = [
        PosPlatformVatService::DEBT_SOURCE => 'vat',
        FreshMarketService::DEBT_SOURCE_GP => 'fee',
        FreshMarketService::DEBT_SOURCE_RIDER_COST => 'fee',
    ];

    /** สถานะออเดอร์ที่ถือว่าลูกค้าได้รับของแล้ว */
    public const DELIVERED_STATUSES = ['delivered', 'completed'];

    /** ไรเดอร์รอบ 2: สถานะการส่งมอบที่ถือว่าผู้ซื้อได้รับของแล้ว (สแกนครบ / ปลดเงินอัตโนมัติ / แอดมินปล่อย) */
    public const HANDOVER_DONE_STATUSES = ['completed', 'released'];

    /** releaseEligible: ตรวจ ledger ได้ไม่เกิน limit × ค่านี้ ต่อรอบ (กันรอบเดียวไล่ทั้งตารางเมื่อมีรายการถูกข้ามจำนวนมาก) */
    public const RELEASE_SCAN_FACTOR = 20;

    protected WalletService $wallets;

    protected DebtCollectionService $debts;

    public function __construct(?WalletService $wallets = null, ?DebtCollectionService $debts = null)
    {
        $this->wallets = $wallets ?? app(WalletService::class);
        $this->debts = $debts ?? new DebtCollectionService;
    }

    /**
     * กระเป๋าพักเงินผู้ขาย (สร้างอัตโนมัติครั้งแรก)
     */
    public static function escrowWallet(): PlatformWallet
    {
        return PlatformWallet::firstOrCreate(
            ['slug' => self::ESCROW_WALLET_SLUG],
            [
                'name' => 'เงินพักรอจ่ายผู้ขาย',
                'type' => PlatformWallet::TYPE_RESERVE,
                'description' => 'เงินสุทธิของผู้ขายที่ลูกค้าจ่ายแล้ว พักไว้จนกว่าจะส่งของถึงและครบระยะพักเงิน',
            ]
        );
    }

    /**
     * พักเงินสุทธิของผู้ขายไว้ใน escrow ตอนแบ่งเงินออเดอร์
     */
    public function holdInEscrow(float $amount, Order $order, int $sellerId, array $metadata = []): ?PlatformTransaction
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $tx = self::escrowWallet()->addFunds(
            $amount,
            self::ESCROW_HOLD_SUB_TYPE,
            'Order',
            (int) $order->id,
            array_merge(['order_number' => $order->order_number, 'seller_id' => $sellerId], $metadata)
        );

        $tx->update([
            'related_user_id' => $sellerId,
            'description' => "พักเงินผู้ขายจากออเดอร์ #{$order->order_number}",
        ]);

        return $tx;
    }

    /**
     * จำนวนวันพักเงินหลังส่งของถึง (payout_settings ของผู้ขาย)
     */
    public function holdingDays(): int
    {
        try {
            return max(0, (int) PayoutSetting::getSellerSetting()->holding_days);
        } catch (\Throwable $e) {
            Log::warning('SellerPayout: read holding_days failed, using 7', ['error' => $e->getMessage()]);

            return 7;
        }
    }

    /**
     * ส่งพัสดุแล้วกี่วันจึงถือว่าลูกค้าได้รับของ (กรณีลูกค้าไม่กดยืนยัน)
     */
    public function shippedAutoReleaseDays(): int
    {
        $value = Setting::get(self::SETTING_SHIPPED_AUTO_RELEASE_DAYS, self::DEFAULT_SHIPPED_AUTO_RELEASE_DAYS);

        return is_numeric($value) ? max(1, (int) $value) : self::DEFAULT_SHIPPED_AUTO_RELEASE_DAYS;
    }

    public function expressConfirmHours(): int
    {
        $value = Setting::get(self::SETTING_EXPRESS_CONFIRM_HOURS, self::DEFAULT_EXPRESS_CONFIRM_HOURS);

        return is_numeric($value) ? max(1, (int) $value) : self::DEFAULT_EXPRESS_CONFIRM_HOURS;
    }

    /**
     * เวลาที่รายได้ของออเดอร์นี้จะพร้อมจ่าย (null = ยังไม่ส่งถึง ยังนับเวลาไม่ได้)
     */
    public function availableAtFor(Order $order): ?Carbon
    {
        $holding = $this->holdingDays();

        // ไรเดอร์รอบ 2: เงินพักที่ส่งมอบสำเร็จแล้ว (สแกนครบ/ปลดเงิน/แอดมินปล่อย) → พร้อมจ่ายทันที
        // 🏪 รับที่ร้าน: ร้านยืนยันรหัสผู้ซื้อต่อหน้าแล้ว → พร้อมจ่ายทันทีเช่นกัน
        if ($this->deferredHandoverDone($order) || $order->storePickupDone()) {
            return $order->delivered_at ? Carbon::parse($order->delivered_at) : now();
        }

        // 📦 ส่งของด่วน: ผู้ซื้อยืนยันว่าได้ของ = พร้อมจ่ายทันที · คนส่งแจ้งส่งถึงแล้วแต่ยังไม่ยืนยัน = รอ 24 ชม.
        if ($order->isExpressDelivery() && in_array($order->status, self::DELIVERED_STATUSES, true)) {
            $base = $order->delivered_at ? Carbon::parse($order->delivered_at) : now();

            return $order->status === 'completed' ? now() : $base->copy()->addHours($this->expressConfirmHours());
        }

        if (in_array($order->status, self::DELIVERED_STATUSES, true)) {
            $base = $order->delivered_at ? Carbon::parse($order->delivered_at) : now();

            return $base->copy()->addDays($holding);
        }

        if ($order->status === 'shipped' && $order->shipped_at) {
            return Carbon::parse($order->shipped_at)->addDays($this->shippedAutoReleaseDays() + $holding);
        }

        return null;
    }

    /**
     * เริ่มนับเวลาพักเงินเมื่อออเดอร์ส่งถึงแล้ว (เรียกจาก OrderObserver)
     *
     * @return int จำนวน ledger ที่ตั้งเวลา
     */
    public function startHoldingClock(Order $order): int
    {
        $availableAt = $this->availableAtFor($order);
        if ($availableAt === null) {
            return 0;
        }

        return EarningsLedger::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->where('status', EarningsLedger::STATUS_PENDING)
            ->update(['available_at' => $availableAt]);
    }

    /**
     * ledger ที่ถึงเวลาจ่ายแล้ว (ตัดสินจากสถานะออเดอร์จริง ไม่ใช่เวลาอย่างเดียว)
     */
    public function eligibleQuery(?Carbon $now = null): Builder
    {
        $now = $now ?? now();
        $holding = $this->holdingDays();
        $deliveredBefore = $now->copy()->subDays($holding);
        $shippedBefore = $now->copy()->subDays($holding + $this->shippedAutoReleaseDays());
        $expressBefore = $now->copy()->subHours($this->expressConfirmHours());

        $orderMorph = (new Order)->getMorphClass();

        return EarningsLedger::query()
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->where('source_type', 'Order')
            ->whereIn('status', [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE])
            ->whereExists(function ($q) use ($deliveredBefore, $shippedBefore, $expressBefore, $orderMorph) {
                $q->selectRaw('1')
                    ->from('orders')
                    ->whereColumn('orders.id', 'earnings_ledger.source_id')
                    ->whereNull('orders.deleted_at')
                    ->where('orders.payment_status', 'paid')
                    // COD ส่งด้วยไรเดอร์: ไรเดอร์ต้องนำส่งเงินเข้าระบบแล้ว (cod_settled_at) จึงปล่อยเงินร้าน
                    ->whereNotExists(function ($r) use ($orderMorph) {
                        $r->selectRaw('1')
                            ->from('rider_jobs')
                            ->where('rider_jobs.source_type', $orderMorph)
                            ->whereColumn('rider_jobs.source_id', 'orders.id')
                            ->where('rider_jobs.cod_amount', '>', 0)
                            ->whereIn('rider_jobs.status', ['delivered', 'completed'])
                            ->whereNull('rider_jobs.cod_settled_at')
                            ->whereNull('rider_jobs.deleted_at');
                    })
                    ->where(function ($w) use ($deliveredBefore, $shippedBefore, $expressBefore, $orderMorph) {
                        // 0) ไรเดอร์รอบ 2: เงินพักที่ส่งมอบสำเร็จแล้ว → จ่ายทันที (ไม่พัก)
                        $w->where(function ($h) use ($orderMorph) {
                            $h->where('orders.settlement_deferred', true)
                                ->whereIn('orders.status', self::DELIVERED_STATUSES)
                                ->whereExists(function ($x) use ($orderMorph) {
                                    $x->selectRaw('1')
                                        ->from('delivery_handovers')
                                        ->join('rider_jobs', 'rider_jobs.id', '=', 'delivery_handovers.rider_job_id')
                                        ->where('rider_jobs.source_type', $orderMorph)
                                        ->whereColumn('rider_jobs.source_id', 'orders.id')
                                        ->whereIn('rider_jobs.status', ['delivered', 'completed'])
                                        ->whereIn('delivery_handovers.status', self::HANDOVER_DONE_STATUSES);
                                });
                        })
                        // 0b) 🏪 รับที่ร้าน: ร้านยืนยันรหัสผู้ซื้อแล้ว → จ่ายทันที (ไม่พัก)
                            ->orWhere(function ($p) {
                                $p->where('orders.delivery_method', Order::DELIVERY_PICKUP)
                                    ->whereNotNull('orders.store_picked_up_at')
                                    ->whereIn('orders.status', self::DELIVERED_STATUSES);
                            })
                        // 0c) 📦 ส่งของด่วน: ผู้ซื้อยืนยันแล้ว หรือคนส่งแจ้งส่งถึงครบ 24 ชม. (คำขอคืนเงินค้างอยู่ = isOrderReleasable กันไว้)
                            ->orWhere(function ($e) use ($expressBefore) {
                                $e->where('orders.delivery_method', Order::DELIVERY_EXPRESS)
                                    ->where(fn ($x) => $x->where('orders.status', 'completed')
                                        ->orWhere(fn ($y) => $y->where('orders.status', 'delivered')->where('orders.delivered_at', '<=', $expressBefore)));
                            })
                        // 1) ส่งถึงแล้ว + ครบระยะพักเงิน
                            ->orWhere(function ($d) use ($deliveredBefore) {
                                $d->whereIn('orders.status', self::DELIVERED_STATUSES)
                                    ->whereRaw('COALESCE(orders.delivered_at, orders.updated_at) <= ?', [$deliveredBefore]);
                            })
                        // 2) ส่งพัสดุแล้วเกินกำหนด ลูกค้าไม่กดยืนยัน
                            ->orWhere(function ($s) use ($shippedBefore) {
                                $s->where('orders.status', 'shipped')
                                    ->whereNotNull('orders.shipped_at')
                                    ->where('orders.shipped_at', '<=', $shippedBefore);
                            })
                        // 3) สินค้าดิจิทัลล้วน (ไม่มีของต้องส่ง) จ่ายแล้วครบระยะพักเงิน
                            ->orWhere(function ($v) use ($deliveredBefore) {
                                $v->whereNotIn('orders.status', ['pending', 'cancelled', 'refunded'])
                                    ->whereNotNull('orders.paid_at')
                                    ->where('orders.paid_at', '<=', $deliveredBefore)
                                    ->whereExists(function ($i) {
                                        $i->selectRaw('1')->from('order_items')->whereColumn('order_items.order_id', 'orders.id');
                                    })
                                    ->whereNotExists(function ($p) {
                                        $p->selectRaw('1')
                                            ->from('order_items')
                                            ->join('products', 'products.id', '=', 'order_items.product_id')
                                            ->whereColumn('order_items.order_id', 'orders.id')
                                            ->where('products.is_virtual', false);
                                    });
                            });
                    });
            })
            ->orderBy('id');
    }

    /**
     * จ่ายรายได้ทุกรายการที่ถึงเวลา (ใช้โดย earnings:release-pending)
     *
     * @return array{checked: int, credited: int, skipped: int, failed: int, total_credited: float, errors: array<int, array{id: int, reason: string}>}
     */
    public function releaseEligible(int $limit = 100, ?Carbon $now = null): array
    {
        $limit = max(1, $limit);

        // 🐛 แก้ 2026-12-18: เดิมหยิบแค่ limit รายการแรก (เรียงตาม id) ทุกรอบ — รายการที่ถูกข้าม/ผิดพลาด
        //    (ร้านถูกระงับ, wallet ปิด, ออเดอร์ยังไม่พร้อม, ไม่พบผู้ขาย) ยังเป็น pending จึงถูกหยิบซ้ำทุกรอบ
        //    พอรายการแบบนี้กองอยู่ที่ id ต้น ๆ ครบ limit ก็ไม่มีผู้ขายคนอื่นได้เงินอีกเลย
        //    ตอนนี้ไล่ต่อด้วย id cursor ข้ามรายการที่จ่ายไม่ได้ จนจ่ายได้ครบ limit หรือหมดรายการ
        //    โดยตรวจไม่เกิน limit × RELEASE_SCAN_FACTOR รายการต่อรอบ
        $maxChecked = $limit * self::RELEASE_SCAN_FACTOR;
        $lastId = 0;

        $result = ['checked' => 0, 'credited' => 0, 'skipped' => 0, 'failed' => 0, 'total_credited' => 0.0, 'errors' => []];

        while ($result['credited'] < $limit && $result['checked'] < $maxChecked) {
            $ids = $this->eligibleQuery($now)
                ->where('earnings_ledger.id', '>', $lastId)
                ->limit($limit)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            foreach ($ids as $id) {
                if ($result['credited'] >= $limit || $result['checked'] >= $maxChecked) {
                    break;
                }

                $lastId = (int) $id;
                $result['checked']++;

                $outcome = $this->releaseLedger((int) $id, $now);

                if ($outcome['status'] === 'credited') {
                    $result['credited']++;
                    $result['total_credited'] = round($result['total_credited'] + $outcome['credited'], 2);
                } elseif ($outcome['status'] === 'failed') {
                    $result['failed']++;
                    $result['errors'][] = ['id' => (int) $id, 'reason' => $outcome['reason']];
                } else {
                    $result['skipped']++;
                }
            }
        }

        return $result;
    }

    /**
     * จ่ายรายได้ 1 ledger เข้า wallet ผู้ขาย — เรียกซ้ำได้ ไม่จ่ายซ้ำ
     *
     * @return array{status: string, reason: string, credited: float, debt_collected: float, rider_shipping: float, wallet_transaction_id: ?int}
     */
    public function releaseLedger(int $ledgerId, ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $notify = null;

        try {
            $outcome = DB::transaction(function () use ($ledgerId, $now, &$notify) {
                $peek = EarningsLedger::find($ledgerId);
                if (! $peek) {
                    return $this->outcome('skipped', 'not_found');
                }
                if ($peek->earning_type !== EarningsLedger::TYPE_SELLER_SALE || $peek->source_type !== 'Order') {
                    return $this->outcome('skipped', 'not_seller_sale');
                }

                // ลำดับ lock เดียวกับการแบ่งเงิน/คืนเงิน: ออเดอร์ก่อน แล้วค่อย ledger (กัน deadlock)
                $order = Order::whereKey($peek->source_id)->lockForUpdate()->first();
                $ledger = EarningsLedger::whereKey($ledgerId)->lockForUpdate()->first();

                if (! $ledger) {
                    return $this->outcome('skipped', 'not_found');
                }
                if ($ledger->status === EarningsLedger::STATUS_PAID) {
                    return $this->outcome('skipped', 'already_paid', 0.0, 0.0, 0.0, $ledger->wallet_transaction_id);
                }
                if (! in_array($ledger->status, [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE], true)) {
                    return $this->outcome('skipped', 'status_'.$ledger->status);
                }
                if (! $order || ! $this->isOrderReleasable($order, $now)) {
                    return $this->outcome('skipped', 'order_not_ready');
                }

                // เคยโอนแล้ว (เช่น process ล้มหลังโอน) → ปิด ledger ให้ตรงกับรายการเดิม ไม่โอนซ้ำ
                $existingTx = WalletTransaction::where('reference_type', self::WALLET_REFERENCE_TYPE)
                    ->where('reference_id', $ledger->id)
                    ->where('type', 'deposit')
                    ->first();
                if ($existingTx) {
                    $ledger->update([
                        'status' => EarningsLedger::STATUS_PAID,
                        'paid_at' => $ledger->paid_at ?? $now,
                        'wallet_transaction_id' => $existingTx->id,
                    ]);

                    return $this->outcome('skipped', 'already_credited', 0.0, 0.0, 0.0, $existingTx->id);
                }

                $seller = User::withTrashed()->find($ledger->user_id);
                if (! $seller) {
                    return $this->outcome('failed', 'seller_not_found');
                }

                // ร้านถูกแอดมินระงับ → พักการจ่ายไว้จนกว่าจะปลดระงับ (ไม่ยกเลิก ledger)
                if ($this->sellerStoreSuspended((int) $seller->id)) {
                    Log::info('SellerPayout: store suspended, payout on hold', ['ledger_id' => $ledger->id, 'user_id' => $seller->id]);

                    return $this->outcome('skipped', 'store_suspended');
                }

                $wallet = $this->wallets->getOrCreateShopWallet($seller);
                if (! $wallet->isActive()) {
                    Log::warning('SellerPayout: seller wallet inactive, payout postponed', [
                        'ledger_id' => $ledger->id,
                        'user_id' => $seller->id,
                    ]);

                    return $this->outcome('skipped', 'wallet_inactive');
                }

                $original = round((float) $ledger->net_amount, 2);
                $riderShipping = min($original, $this->riderShippingShare($ledger, $order));
                $payable = round(max(0.0, $original - $riderShipping), 2);

                // หักหนี้ค้าง (100% ของรายได้ครั้งนี้ ตามนโยบาย DebtCollectionService::INCOME_COLLECTION_RATE)
                $debtCollected = 0.0;
                $debtBySource = [];
                if ($payable > 0) {
                    $debt = $this->debts->collectDebtFromEarning((int) $ledger->user_id, $payable, (int) $ledger->id);
                    $debtCollected = round(min($payable, (float) ($debt['collected'] ?? 0)), 2);
                    $debtBySource = (array) ($debt['by_source'] ?? []);
                }
                $credit = round($payable - $debtCollected, 2);

                // ปล่อยเงินพักทั้งก้อนออกจาก escrow (ก้อนนี้ถูกพักไว้ตอนแบ่งเงิน)
                if ($original > 0) {
                    $release = self::escrowWallet()->deductFunds(
                        $original,
                        self::ESCROW_RELEASE_SUB_TYPE,
                        self::WALLET_REFERENCE_TYPE,
                        (int) $ledger->id,
                        [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'seller_id' => $seller->id,
                            'credited_to_seller' => $credit,
                            'debt_collected' => $debtCollected,
                            'rider_shipping' => $riderShipping,
                        ]
                    );
                    $release->update([
                        'related_user_id' => $seller->id,
                        'description' => "จ่ายรายได้ผู้ขาย ออเดอร์ #{$order->order_number}",
                    ]);
                }

                // เงินที่หักหนี้ → กระเป๋าตามที่มาของหนี้ (VAT หน้าร้าน / GP ตลาดไทยพร้อม / ที่เหลือเข้ากองทุนคืนเงิน)
                if ($debtCollected > 0) {
                    $this->creditCollectedDebt($debtCollected, $debtBySource, (int) $ledger->id, $order, (int) $seller->id);
                }

                $walletTx = null;
                if ($credit > 0) {
                    $walletTx = $this->wallets->deposit(
                        $wallet,
                        $credit,
                        "รายได้จากการขาย ออเดอร์ #{$order->order_number}",
                        self::WALLET_REFERENCE_TYPE,
                        (int) $ledger->id,
                        [
                            'type' => 'seller_sale_payout',
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'ledger_id' => $ledger->id,
                            // 🧾 ร้านไม่จด VAT → หัก ณ ที่จ่ายตอนถอนเงินก้อนนี้ (WithdrawalTaxService)
                            'income_source' => WalletIncomeSource::forLedger($ledger),
                        ]
                    );
                }

                $breakdown = is_array($ledger->breakdown) ? $ledger->breakdown : [];
                $breakdown['payout'] = [
                    'released_at' => $now->toIso8601String(),
                    'ledger_net' => $original,
                    'rider_shipping_withheld' => $riderShipping,
                    'debt_collected' => $debtCollected,
                    'credited' => $credit,
                    'wallet_transaction_id' => $walletTx?->id,
                ];

                $ledger->update([
                    'status' => EarningsLedger::STATUS_PAID,
                    'paid_at' => $now,
                    'available_at' => $ledger->available_at ?? $now,
                    'wallet_transaction_id' => $walletTx?->id,
                    'debt_deduction' => round((float) $ledger->debt_deduction + $debtCollected, 4),
                    'other_deductions' => round((float) $ledger->other_deductions + $riderShipping, 4),
                    'net_amount' => $credit,
                    'breakdown' => $breakdown,
                ]);

                if ($credit > 0) {
                    $notify = [$seller, $credit, $order->order_number, $ledger->id];
                }

                return $this->outcome('credited', 'ok', $credit, $debtCollected, $riderShipping, $walletTx?->id);
            }, TransactionGuard::ATTEMPTS);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('SellerPayout: release ledger failed', [
                'ledger_id' => $ledgerId,
                'error' => $e->getMessage(),
            ]);

            return $this->outcome('failed', 'exception');
        }

        if ($notify !== null) {
            NotificationService::sendAfterCommit(fn () => $this->notifySeller(...$notify));
        }

        return $outcome;
    }

    /**
     * ยกเลิก ledger ที่ยังไม่จ่าย (ตอนคืนเงินออเดอร์) + ดึงเงินพักออกจาก escrow — ครั้งเดียว
     *
     * ผู้เรียกต้อง lock แถวออเดอร์ไว้แล้ว
     *
     * @return array{action: string, escrow_reversed: float, shortfall: float}
     */
    public function reverseUnpaidLedger(EarningsLedger $ledger, Order $order, string $reason): array
    {
        $locked = EarningsLedger::whereKey($ledger->id)->lockForUpdate()->first();
        if (! $locked || ! in_array($locked->status, [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE, EarningsLedger::STATUS_HELD], true)) {
            return ['action' => 'none', 'escrow_reversed' => 0.0, 'shortfall' => 0.0];
        }

        $amount = round((float) $locked->net_amount, 2);
        $reversed = 0.0;
        $shortfall = 0.0;

        if ($amount > 0) {
            $escrow = self::escrowWallet();
            $already = PlatformTransaction::where('platform_wallet_id', $escrow->id)
                ->where('sub_type', self::ESCROW_REVERSAL_SUB_TYPE)
                ->where('source_type', self::WALLET_REFERENCE_TYPE)
                ->where('source_id', $locked->id)
                ->exists();

            if (! $already) {
                try {
                    $tx = $escrow->deductFunds($amount, self::ESCROW_REVERSAL_SUB_TYPE, self::WALLET_REFERENCE_TYPE, (int) $locked->id, [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'reason' => $reason,
                    ]);
                    $tx->update([
                        'related_user_id' => $locked->user_id,
                        'description' => "คืนเงินพักผู้ขาย (ยกเลิก/คืนเงิน) ออเดอร์ #{$order->order_number}",
                    ]);
                    $reversed = $amount;
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    // escrow ไม่มีเงินก้อนนี้ (ledger เก่าก่อนมีระบบพักเงิน) → แพลตฟอร์มออกส่วนต่างเอง
                    $shortfall = $amount;
                    Log::warning('SellerPayout: escrow reversal shortfall', [
                        'ledger_id' => $locked->id,
                        'amount' => $amount,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $locked->update([
            'status' => EarningsLedger::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => mb_substr("คืนเงินออเดอร์ #{$order->order_number}: {$reason}", 0, 255),
        ]);

        return ['action' => 'cancelled', 'escrow_reversed' => $reversed, 'shortfall' => $shortfall];
    }

    /**
     * แบ่งยอดหนี้ที่หักได้ตามกระเป๋าแพลตฟอร์มปลายทาง — คิดเป็นสตางค์ ผลรวมทุกก้อน = $total เสมอ
     *
     * @param  array<string, float>  $bySource  ยอดที่หักได้แยกตาม source_type ของหนี้ (WalletDebt::deductAllDebts)
     * @return array{vat: float, fee: float, refund_pool: float}
     */
    public static function platformWalletSplit(float $total, array $bySource): array
    {
        $left = (int) round($total * 100);
        $parts = ['vat' => 0, 'fee' => 0];

        foreach ($bySource as $source => $amount) {
            $wallet = self::DEBT_SOURCE_WALLETS[$source] ?? null;
            if ($wallet === null) {
                continue;
            }
            $take = min($left, max(0, (int) round((float) $amount * 100)));
            $parts[$wallet] += $take;
            $left -= $take;
        }

        return ['vat' => $parts['vat'] / 100, 'fee' => $parts['fee'] / 100, 'refund_pool' => $left / 100];
    }

    /**
     * ลงเงินที่หักหนี้ได้เข้ากระเป๋าแพลตฟอร์มแต่ละใบ (เรียกใน transaction ของ releaseLedger — จ่ายซ้ำไม่ได้)
     *
     * @param  array<string, float>  $bySource
     */
    private function creditCollectedDebt(float $total, array $bySource, int $ledgerId, Order $order, int $sellerId): void
    {
        $split = self::platformWalletSplit($total, $bySource);
        $meta = ['order_id' => $order->id, 'seller_id' => $sellerId, 'debt_by_source' => $bySource];
        $entries = [];

        if ($split['vat'] > 0) {
            $entries[] = [
                app(PlatformRevenueService::class)->collectVat($split['vat'], self::WALLET_REFERENCE_TYPE, $ledgerId, $meta),
                'VAT ขายหน้าร้านที่ร้านค้างอยู่ หักจากรายได้',
            ];
        }
        if ($split['fee'] > 0) {
            $entries[] = [
                PlatformWallet::getFeeWallet()->addFunds($split['fee'], FreshMarketService::PLATFORM_GP_DEBT, self::WALLET_REFERENCE_TYPE, $ledgerId, $meta),
                'ค่า GP / ค่าไรเดอร์ตลาดไทยพร้อมที่ร้านค้างอยู่ หักจากรายได้',
            ];
        }
        if ($split['refund_pool'] > 0) {
            $entries[] = [
                PlatformWallet::getRefundPoolWallet()->addFunds($split['refund_pool'], self::DEBT_COLLECTED_SUB_TYPE, self::WALLET_REFERENCE_TYPE, $ledgerId, $meta),
                'หักหนี้จากรายได้ผู้ขาย',
            ];
        }

        foreach ($entries as [$tx, $label]) {
            $tx->update([
                'related_user_id' => $sellerId,
                'description' => "{$label} ออเดอร์ #{$order->order_number}",
            ]);
        }
    }

    /**
     * สรุปรายได้ผู้ขาย (หน้า wallet ร้านค้า / API)
     *
     * awaiting_handover_* = ออเดอร์ไรเดอร์ที่ลูกค้าจ่ายแล้วแต่ยังไม่ส่งมอบ (เงินพัก — ยังไม่มีแถวรายได้ จึงไม่รวมใน pending_amount)
     *
     * @return array{pending_amount: float, pending_count: int, waiting_delivery_count: int, awaiting_handover_amount: float, awaiting_handover_count: int, next_release_at: ?string, paid_amount: float, paid_count: int, holding_days: int}
     */
    public function summaryForSeller(int $userId): array
    {
        $base = EarningsLedger::where('user_id', $userId)->where('earning_type', EarningsLedger::TYPE_SELLER_SALE);

        $pending = (clone $base)->whereIn('status', [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE]);
        $nextRelease = (clone $pending)->whereNotNull('available_at')->min('available_at');
        $awaiting = $this->awaitingHandoverFor($userId);

        return [
            'pending_amount' => round((float) (clone $pending)->sum('net_amount'), 2),
            'pending_count' => (int) (clone $pending)->count(),
            'waiting_delivery_count' => (int) (clone $pending)->whereNull('available_at')->count(),
            'awaiting_handover_amount' => $awaiting['amount'],
            'awaiting_handover_count' => $awaiting['count'],
            'next_release_at' => $nextRelease ? Carbon::parse($nextRelease)->toIso8601String() : null,
            'paid_amount' => round((float) (clone $base)->where('status', EarningsLedger::STATUS_PAID)->sum('net_amount'), 2),
            'paid_count' => (int) (clone $base)->where('status', EarningsLedger::STATUS_PAID)->count(),
            'holding_days' => $this->holdingDays(),
        ];
    }

    /**
     * เงินที่ร้านจะได้จากออเดอร์ไรเดอร์ที่จ่ายแล้วแต่ยังไม่ส่งมอบ (settlement_deferred)
     *
     * ออเดอร์แบบนี้ยังไม่มีแถว earnings_ledger จนกว่าจะส่งมอบ → หน้า wallet เคยแสดง "รอโอน 0 บาท" ทั้งที่ลูกค้าจ่ายแล้ว
     * ยอดต่อออเดอร์มาจาก sellerPayoutFor ตัวเดียวกับหน้าออเดอร์ (ประมาณการ — โบนัส/ค่าส่งที่ร้านออกยังเปลี่ยนได้)
     *
     * @return array{amount: float, count: int}
     */
    public function awaitingHandoverFor(int $userId): array
    {
        $satang = 0;
        $count = 0;

        $orders = Order::query()
            ->forSeller($userId)
            ->where('payment_status', 'paid')
            ->where('settlement_deferred', true)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('earnings_ledger')
                ->whereColumn('earnings_ledger.source_id', 'orders.id')
                ->where('earnings_ledger.source_type', 'Order')
                ->where('earnings_ledger.user_id', $userId)
                ->where('earnings_ledger.earning_type', EarningsLedger::TYPE_SELLER_SALE)
                ->where('earnings_ledger.status', '!=', EarningsLedger::STATUS_CANCELLED));

        $distribution = app(OrderDistributionService::class);

        foreach ($orders->lazyById(100) as $order) {
            try {
                $payout = $distribution->sellerPayoutFor($order, $userId);
            } catch (\Throwable $e) {
                Log::warning('SellerPayout: awaiting handover estimate failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

                continue;
            }

            if ($payout === null) {
                continue;
            }

            $satang += (int) round(max(0.0, (float) $payout['net_payout']) * 100);
            $count++;
        }

        return ['amount' => round($satang / 100, 2), 'count' => $count];
    }

    /**
     * ออเดอร์นี้ปล่อยเงินผู้ขายได้หรือยัง (เงื่อนไขเดียวกับ eligibleQuery)
     */
    public function isOrderReleasable(Order $order, ?Carbon $now = null): bool
    {
        $now = $now ?? now();

        if ($order->payment_status !== 'paid' || $order->trashed()) {
            return false;
        }

        // COD ส่งด้วยไรเดอร์: เงินสดยังอยู่กับไรเดอร์ (ยังหักวอลเลตไม่ได้) → ยังไม่ปล่อยเงินร้าน
        if ($this->hasUnsettledRiderCod($order)) {
            return false;
        }

        // ไรเดอร์รอบ 2: เงินพักที่ส่งมอบสำเร็จแล้ว → ปล่อยทันที (ผู้ซื้อยืนยันรับของแล้ว ไม่ต้องพัก)
        // 🏪 รับที่ร้าน: ผู้ซื้อรับของต่อหน้าร้านแล้ว → ปล่อยทันที
        if ($this->deferredHandoverDone($order) || $order->storePickupDone()) {
            return true;
        }

        // 📦 ส่งของด่วน: ร้านได้เงินเมื่อของถึงมือผู้ซื้อ (เจ้าของสั่ง 2026-12-30)
        if ($order->isExpressDelivery()) {
            if ($order->status === 'completed') {
                return true;
            }
            // ผู้ซื้อแจ้งว่าไม่ได้ของ/ของเสีย → พักเงินไว้จนกว่าจะตัดสิน
            if (OrderRefundRequest::where('channel', \App\Models\OrderRefund::CHANNEL_SHOP)->where('order_id', $order->id)->open()->exists()) {
                return false;
            }
            if ($order->status === 'delivered') {
                $base = $order->delivered_at ?? $order->updated_at;

                return $base !== null && Carbon::parse($base)->addHours($this->expressConfirmHours())->lte($now);
            }
        }

        $holding = $this->holdingDays();

        if (in_array($order->status, self::DELIVERED_STATUSES, true)) {
            $base = $order->delivered_at ?? $order->updated_at;

            return $base !== null && Carbon::parse($base)->addDays($holding)->lte($now);
        }

        if ($order->status === 'shipped') {
            return $order->shipped_at !== null
                && Carbon::parse($order->shipped_at)->addDays($holding + $this->shippedAutoReleaseDays())->lte($now);
        }

        if (in_array($order->status, ['pending', 'cancelled', 'refunded'], true) || $order->paid_at === null) {
            return false;
        }

        // สินค้าดิจิทัลล้วน
        $items = $order->items()->with(['product' => fn ($q) => $q->withTrashed()])->get();
        if ($items->isEmpty() || $items->contains(fn ($item) => ! $item->product || ! $item->product->is_virtual)) {
            return false;
        }

        return Carbon::parse($order->paid_at)->addDays($holding)->lte($now);
    }

    /**
     * ไรเดอร์รอบ 2: ปล่อยรายได้ร้านของออเดอร์เงินพักทันทีหลังส่งมอบสำเร็จ (เรียกจาก OrderObserver)
     *
     * ใช้ releaseLedger ตัวเดียวกับ cron (lock ออเดอร์ + ledger, กันจ่ายซ้ำ) — ยังไม่พร้อม = ข้าม ไม่ error
     *
     * @return array{credited: int, total_credited: float}
     */
    public function releaseDeferredOrder(Order $order): array
    {
        return (bool) $order->settlement_deferred ? $this->releaseOrderLedgers($order) : ['credited' => 0, 'total_credited' => 0.0];
    }

    /**
     * 🏪 รับที่ร้าน: ปล่อยรายได้ร้านทันทีหลังร้านยืนยันรหัสผู้ซื้อ (เรียกจาก SellerOrderService หลัง commit)
     *
     * ใช้ releaseLedger ตัวเดียวกับ cron (lock ออเดอร์ + ledger, กันจ่ายซ้ำ) — ยังไม่พร้อม = ข้าม ไม่ error
     *
     * @return array{credited: int, total_credited: float}
     */
    public function releaseStorePickupOrder(Order $order): array
    {
        return $order->storePickupDone() ? $this->releaseOrderLedgers($order) : ['credited' => 0, 'total_credited' => 0.0];
    }

    /**
     * 📦 ส่งของด่วน: ผู้ซื้อยืนยันว่าได้ของแล้ว → ปล่อยรายได้ร้านทันที (เรียกจาก OrderObserver หลัง commit)
     *
     * @return array{credited: int, total_credited: float}
     */
    public function releaseExpressOrder(Order $order): array
    {
        return $order->isExpressDelivery() && $order->status === 'completed'
            ? $this->releaseOrderLedgers($order)
            : ['credited' => 0, 'total_credited' => 0.0];
    }

    /**
     * ปล่อยรายได้ร้านทุกรายการของออเดอร์นี้ที่ยังพักอยู่ (releaseLedger ตรวจเงื่อนไขและกันจ่ายซ้ำเอง)
     *
     * @return array{credited: int, total_credited: float}
     */
    private function releaseOrderLedgers(Order $order): array
    {
        $result = ['credited' => 0, 'total_credited' => 0.0];

        $ids = EarningsLedger::where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->whereIn('status', [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE])
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $outcome = $this->releaseLedger((int) $id);
            if ($outcome['status'] === 'credited') {
                $result['credited']++;
                $result['total_credited'] = round($result['total_credited'] + $outcome['credited'], 2);
            }
        }

        return $result;
    }

    /**
     * ออเดอร์เงินพัก (settlement_deferred) ที่ส่งมอบสำเร็จแล้วหรือยัง
     * = ออเดอร์ส่งถึงแล้ว + งานไรเดอร์ delivered/completed ที่มีการส่งมอบสถานะ completed/released
     *   (delivered: ระหว่าง transaction ส่งมอบ — ออเดอร์เปลี่ยนเป็น delivered ตอนงานอยู่ขั้น delivered)
     * (ส่งด้วยปุ่มแบบเดิมตอนปิดระบบสแกน → false → ใช้กติกาพักเงินเดิม)
     */
    public function deferredHandoverDone(Order $order): bool
    {
        if (! (bool) $order->settlement_deferred || ! in_array($order->status, self::DELIVERED_STATUSES, true)) {
            return false;
        }

        try {
            return DeliveryHandover::query()
                ->whereIn('status', self::HANDOVER_DONE_STATUSES)
                ->whereIn('rider_job_id', RiderJob::forSource($order)->whereIn('status', ['delivered', 'completed'])->select('id'))
                ->exists();
        } catch (\Throwable $e) {
            Log::warning('SellerPayout: handover lookup failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ออเดอร์นี้มีงานไรเดอร์ที่เก็บเงินสด (COD) แล้วแต่ยังนำส่งเข้าระบบไม่ได้หรือไม่
     */
    protected function hasUnsettledRiderCod(Order $order): bool
    {
        try {
            return RiderJob::forSource($order)
                ->where('cod_amount', '>', 0)
                ->whereIn('status', ['delivered', 'completed'])
                ->whereNull('cod_settled_at')
                ->exists();
        } catch (\Throwable $e) {
            // ตรวจไม่ได้ = ไม่ปล่อยเงิน (ปลอดภัยไว้ก่อน) รอบถัดไปลองใหม่
            Log::warning('SellerPayout: rider COD lookup failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return true;
        }
    }

    /**
     * ร้านของผู้ขายถูกแอดมินระงับอยู่หรือไม่ (ระงับ = พักการจ่ายรายได้ไว้ก่อน)
     */
    protected function sellerStoreSuspended(int $sellerId): bool
    {
        return VendorStore::where('user_id', $sellerId)->where('status', 'suspended')->exists();
    }

    /**
     * ส่วนค่าส่งใน ledger ที่ต้องเก็บไว้ให้ไรเดอร์ (ออเดอร์ที่ไรเดอร์แพลตฟอร์มส่งสำเร็จ)
     */
    protected function riderShippingShare(EarningsLedger $ledger, Order $order): float
    {
        $share = round((float) data_get($ledger->breakdown, 'shipping_share', 0), 2);
        if ($share <= 0) {
            return 0.0;
        }

        try {
            $riderDelivered = RiderJob::query()
                ->where('source_type', $order->getMorphClass())
                ->where('source_id', $order->id)
                ->whereIn('status', ['delivered', 'completed'])
                ->exists();
        } catch (\Throwable $e) {
            Log::warning('SellerPayout: rider job lookup failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            $riderDelivered = false;
        }

        return $riderDelivered ? $share : 0.0;
    }

    /**
     * แจ้งผู้ขายว่ารายได้เข้ากระเป๋าแล้ว (in-app — ไม่ใช้ LINE push)
     */
    protected function notifySeller(User $seller, float $amount, ?string $orderNumber, int $ledgerId): void
    {
        try {
            app(NotificationService::class)->create(
                $seller,
                'seller_earning_paid',
                'รายได้จากการขายเข้ากระเป๋าแล้ว',
                'รายได้จากออเดอร์ #'.($orderNumber ?? '-').' จำนวน '.number_format($amount, 2).' บาท เข้ากระเป๋าเงินของคุณแล้ว ถอนเงินได้ที่หน้ากระเป๋าเงินร้านค้า',
                ['ledger_id' => $ledgerId, 'amount' => $amount, 'order_number' => $orderNumber],
                '/seller/wallet'
            );
        } catch (\Throwable $e) {
            Log::warning('SellerPayout: notify seller failed', ['ledger_id' => $ledgerId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{status: string, reason: string, credited: float, debt_collected: float, rider_shipping: float, wallet_transaction_id: ?int}
     */
    private function outcome(string $status, string $reason, float $credited = 0.0, float $debt = 0.0, float $rider = 0.0, ?int $txId = null): array
    {
        return [
            'status' => $status,
            'reason' => $reason,
            'credited' => round($credited, 2),
            'debt_collected' => round($debt, 2),
            'rider_shipping' => round($rider, 2),
            'wallet_transaction_id' => $txId,
        ];
    }
}
