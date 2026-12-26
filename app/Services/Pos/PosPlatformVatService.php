<?php

namespace App\Services\Pos;

use App\Models\FreshMarketSeller;
use App\Models\PlatformTransaction;
use App\Models\PlatformVatRecord;
use App\Models\PlatformWallet;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\Pricing\PricingEngine;
use App\Services\SellerPayoutService;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ราคาและ VAT ของการขายหน้าร้าน (POS) — เจ้าของสั่ง 2026-12-19
 *
 * 🧭 กติกา:
 *  - ราคาขายหน้าร้าน = ราคาร้าน (products.store_price · ข้อมูลเก่าไม่มี → price) ไม่มี GP
 *  - ร้านจด VAT: ไม่บวก VAT ที่หน้าร้าน แต่หัก VAT 7/107 ของยอดขายจากเงินที่ร้านได้รับผ่านระบบ (แพลตฟอร์มนำส่งแทนร้าน)
 *  - ร้านไม่จด VAT และร้านตลาดไทยพร้อม: ไม่มี VAT ไม่หัก ไม่แสดง (เจ้าของสั่ง 2026-12-25)
 *  - เงินขาย POS เข้ากระเป๋าร้านโดยตรง (เงินสด/บัตร/QR/โอน) จึงบันทึก VAT ที่ต้องหักเป็น "หนี้" ของร้าน
 *    (wallet_debts source_type = pos_vat_withheld) ระบบหักจากรายได้ที่แพลตฟอร์มโอนให้ร้านรอบถัดไป
 *    (SellerPayoutService → DebtCollectionService::collectDebtFromEarning)
 *  - หนี้ VAT ไม่บล็อกการถอนเงิน (อยู่ใน DebtCollectionService::SELF_COLLECTED_DEBT_SOURCES)
 *    เพราะร้านที่ขายหน้าร้านทุกวันจะมีหนี้ VAT ใหม่ทุกวัน — ถ้าบล็อกจะถอนเงินไม่ได้เลย
 *  - บันทึก platform_vat_records (collected_from = seller) ครั้งเดียวต่อรายการขาย ไว้ให้ร้านที่จด VAT ขอใบกำกับภาษี
 *  - ยกเลิก/คืนเงินรายการขาย → ยกเลิกหนี้ VAT คืนส่วนที่หักไปแล้วเข้ากระเป๋าร้าน
 *    และลบแถว VAT ที่ยังไม่ถูกขอใบกำกับ (เรียกซ้ำได้)
 *
 * ใช้งาน: app(PosPlatformVatService::class) — PosTransaction เรียก settle()/reverse() เองตอนบันทึก
 */
class PosPlatformVatService
{
    /** source_type ของหนี้ VAT ขายหน้าร้านใน wallet_debts */
    public const DEBT_SOURCE = 'pos_vat_withheld';

    /**
     * reference_type ของเงิน VAT ที่คืนเข้ากระเป๋าร้าน (reference_id = id ของ wallet_debts → คืนได้ครั้งเดียวต่อหนี้)
     *
     * ลงเป็นประเภท refund และอยู่ใน WalletTransaction::EXTERNAL_REFUND_REFERENCES: เงินก้อนนี้ถูกหักก่อนเข้ากระเป๋า
     * ไม่เคยเป็นรายรับหรือรายจ่ายของกระเป๋า → ตอนคืนจึงไม่แตะยอดสะสมทั้งสองยอด
     */
    public const REFUND_REFERENCE = 'pos_vat_refund';

    /** @var array<int, bool> memo ร้านตลาดไทยพร้อมตาม store_id */
    private array $freshByStore = [];

    /** @var array<int, bool> memo ร้านจด VAT ตาม store_id (เฉพาะที่ถามด้วย id) */
    private array $vatByStore = [];

    public function __construct(private readonly PricingEngine $pricing) {}

    // =====================================================================
    // ราคา
    // =====================================================================

    /**
     * ราคาต่อหน่วยที่ขายหน้าร้าน (ราคาร้าน ไม่มี GP)
     */
    public function unitPrice(Product $product): float
    {
        return $this->pricing->productUnitPrice($product, PricingEngine::CHANNEL_POS);
    }

    /**
     * ราคาต่อหน่วยของ POS ที่ใช้ไรเดอร์ส่ง = ราคาออนไลน์ (ราคาร้าน + GP)
     * ตอนนี้ POS ยังไม่มีขั้นตอนส่งไรเดอร์ — เตรียมไว้ให้ใช้เมื่อเพิ่มฟีเจอร์
     */
    public function deliveryUnitPrice(Product $product): float
    {
        return $this->pricing->productUnitPrice($product, PricingEngine::CHANNEL_ONLINE);
    }

    // =====================================================================
    // VAT
    // =====================================================================

    /**
     * ร้านนี้เป็นร้านตลาดไทยพร้อมหรือไม่ (ไม่มี VAT)
     *
     * ตัดสินจากเจ้าของร้าน (vendor_stores.user_id) มีบัญชีร้านตลาดไทยพร้อม (fresh_market_sellers) ที่เปิดใช้งานอยู่
     */
    public function isFreshMarketStore(VendorStore|int|null $store): bool
    {
        $storeId = $store instanceof VendorStore ? (int) $store->getKey() : (int) $store;
        if ($storeId <= 0) {
            return false;
        }

        if (! array_key_exists($storeId, $this->freshByStore)) {
            $ownerId = $store instanceof VendorStore
                ? (int) $store->getAttribute('user_id')
                : (int) VendorStore::whereKey($storeId)->value('user_id');

            $this->freshByStore[$storeId] = $ownerId > 0
                && FreshMarketSeller::where('user_id', $ownerId)->where('is_active', true)->exists();
        }

        return $this->freshByStore[$storeId];
    }

    /**
     * ร้านนี้คิด VAT ขายหน้าร้านหรือไม่ = ร้านที่จดทะเบียน VAT และไม่ใช่ร้านตลาดไทยพร้อม
     */
    public function chargesVat(VendorStore|int|null $store): bool
    {
        if ($store === null || $this->isFreshMarketStore($store)) {
            return false;
        }

        if ($store instanceof VendorStore) {
            return $this->pricing->shopVatRegistered($store);
        }

        return $this->vatByStore[$store] ??= $this->pricing->shopVatRegistered(VendorStore::find($store));
    }

    /**
     * อัตรา VAT (%) ที่แพลตฟอร์มหักจากยอดขายหน้าร้านของร้านนี้ (ร้านไม่จด VAT / ตลาดไทยพร้อม = 0)
     */
    public function rateForStore(VendorStore|int|null $store): float
    {
        return $this->chargesVat($store) ? $this->pricing->vatRate() : 0.0;
    }

    /**
     * VAT ที่หักจากยอดขายหน้าร้าน (ถอด 7/107 จากยอดขาย ไม่บวกเพิ่ม)
     *
     * @example vatFor(107, ร้านจด VAT) → 7.00 · ร้านไม่จด VAT / ตลาดไทยพร้อม → 0.00
     */
    public function vatFor(float $saleAmount, VendorStore|int|null $store): float
    {
        return $this->pricing->posVatWithheld($saleAmount, $this->chargesVat($store));
    }

    /**
     * ค่าตั้ง VAT ที่หน้าขาย/จอลูกค้า/ใบเสร็จต้องใช้ (แทนค่าตั้งภาษีเดิมของร้าน)
     *
     * @return array{tax_enabled: bool, tax_percentage: float, tax_inclusive: bool, vat_withheld_by_platform: bool, fresh_market: bool, vat_note_th: string}
     */
    public function displayConfig(VendorStore|int|null $store): array
    {
        $fresh = $this->isFreshMarketStore($store);
        $rate = $this->rateForStore($store);

        return [
            'tax_enabled' => $rate > 0,
            'tax_percentage' => $rate,
            'tax_inclusive' => true,
            'vat_withheld_by_platform' => $rate > 0,
            'fresh_market' => $fresh,
            'vat_note_th' => $rate > 0
                ? 'ราคารวม VAT '.$this->fmtRate($rate).'% แล้ว (แพลตฟอร์มนำส่งแทนร้าน)'
                // ร้านไม่จด VAT: ไม่ขึ้นข้อความเรื่อง VAT เลย (หน้าจอซ่อนบรรทัดนี้เมื่อว่าง)
                : ($fresh ? 'สินค้าตลาดไทยพร้อม ไม่มี VAT' : ''),
        ];
    }

    // =====================================================================
    // บันทึก / ยกเลิก
    // =====================================================================

    /**
     * บันทึก VAT ที่หักของรายการขายที่สำเร็จ: แถว platform_vat_records + หนี้ VAT ของร้าน
     *
     * เรียกซ้ำได้ (รวมกรณี sync ออฟไลน์ส่งซ้ำ / request retry) — แหล่งเดิมไม่ถูกบันทึกซ้ำ
     */
    public function settle(PosTransaction $transaction): void
    {
        if (! $transaction->exists || ! $transaction->getKey()) {
            return;
        }

        DB::transaction(function () use ($transaction) {
            // ล็อกแถวรายการขายก่อน กันสองคำขอบันทึกหนี้ซ้ำพร้อมกัน
            $locked = PosTransaction::withTrashed()->whereKey($transaction->getKey())->lockForUpdate()->first();
            if (! $locked || ($locked->status ?? 'completed') !== 'completed') {
                return;
            }

            $vat = round((float) $locked->tax_amount, 2);
            if ($vat <= 0) {
                return;
            }

            $store = $locked->store_id ? VendorStore::find($locked->store_id) : null;
            $sellerId = (int) ($store?->user_id ?? 0);
            if ($sellerId <= 0) {
                Log::warning('POS VAT: ไม่พบเจ้าของร้าน บันทึก VAT ที่หักไม่ได้', [
                    'pos_transaction_id' => $locked->id,
                    'store_id' => $locked->store_id,
                    'vat' => $vat,
                ]);

                return;
            }

            $soldAt = $locked->transaction_date ?? $locked->created_at ?? now();
            $rate = round((float) $locked->tax_percentage, 2);

            PlatformVatRecord::recordOnce(
                $sellerId,
                (int) $store->id,
                PlatformVatRecord::SOURCE_POS,
                (int) $locked->id,
                (float) $locked->total_amount,
                $vat,
                $rate,
                PlatformVatRecord::FROM_SELLER,
                $soldAt,
            );

            $debtExists = WalletDebt::withTrashed()
                ->where('source_type', self::DEBT_SOURCE)
                ->where('source_id', $locked->id)
                ->exists();

            if (! $debtExists) {
                WalletDebt::createDebt(
                    $sellerId,
                    $vat,
                    self::DEBT_SOURCE,
                    (int) $locked->id,
                    mb_substr('VAT '.$this->fmtRate($rate).'% ขายหน้าร้าน (แพลตฟอร์มนำส่งแทนร้าน) ใบเสร็จ #'.$locked->receipt_number, 0, 255),
                    null,
                    2,
                    [
                        'store_id' => (int) $store->id,
                        'receipt_number' => $locked->receipt_number,
                        'sale_amount' => round((float) $locked->total_amount, 2),
                        'vat_rate' => $rate,
                    ]
                );
            }
        });
    }

    /**
     * ยกเลิก VAT ของรายการขายที่ถูกยกเลิก/คืนเงิน (เรียกซ้ำได้)
     *
     * - หนี้ VAT ที่ยังไม่ถูกหัก → ยกเลิก
     * - หนี้ที่ถูกหักจากรายได้ไปแล้วบางส่วน/ทั้งหมด → ยกเลิกส่วนที่เหลือ แล้วคืนส่วนที่หักไปเข้ากระเป๋าร้านทันที
     *   (payBackVoidedVat) · กระเป๋าแพลตฟอร์มเงินไม่พอ = ค้างไว้ใน metadata.refund_due_to_seller ไม่ทำให้การคืนเงินลูกค้าล้ม
     * - แถว platform_vat_records ที่ยังไม่ถูกขอใบกำกับภาษี → ลบ · ถูกขอไปแล้ว → เก็บไว้และ log ให้ออกใบลดหนี้
     */
    public function reverse(PosTransaction $transaction): void
    {
        if (! $transaction->getKey()) {
            return;
        }

        DB::transaction(function () use ($transaction) {
            $id = (int) $transaction->getKey();

            $debts = WalletDebt::where('source_type', self::DEBT_SOURCE)
                ->where('source_id', $id)
                ->lockForUpdate()
                ->get();

            foreach ($debts as $debt) {
                if (! isset($debt->metadata['reversed_at'])) {
                    $collected = round((float) $debt->deducted_amount, 2);

                    $debt->forceFill([
                        // หนี้ที่แอดมินยกเว้น/ยกเลิกส่วนที่เหลือไปแล้วคงสถานะเดิม แต่ส่วนที่หักไปก่อนนั้นยังต้องคืนร้าน
                        'status' => in_array($debt->status, [WalletDebt::STATUS_ACTIVE, WalletDebt::STATUS_PAID], true)
                            ? WalletDebt::STATUS_CANCELLED
                            : $debt->status,
                        'metadata' => array_merge($debt->metadata ?? [], [
                            'reversed_at' => now()->toIso8601String(),
                            'reversed_reason' => 'pos_transaction_'.$transaction->status,
                        ], $collected > 0 ? ['refund_due_to_seller' => $collected] : []),
                    ])->save();
                }

                $this->payBackVoidedVat((int) $debt->id);
            }

            $records = PlatformVatRecord::where('source_type', PlatformVatRecord::SOURCE_POS)
                ->where('source_id', $id)
                ->lockForUpdate()
                ->get();

            foreach ($records as $record) {
                if ($record->tax_invoice_request_id !== null) {
                    Log::warning('POS VAT: รายการขายที่ออกใบกำกับภาษีแล้วถูกยกเลิก ต้องออกใบลดหนี้', [
                        'pos_transaction_id' => $id,
                        'platform_vat_record_id' => $record->id,
                        'tax_invoice_request_id' => $record->tax_invoice_request_id,
                    ]);

                    continue;
                }

                $record->delete();
            }
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * คืน VAT ที่หักไปแล้วของบิลที่ถูกยกเลิก (metadata.refund_due_to_seller) เข้ากระเป๋าร้าน — ครั้งเดียวต่อหนี้ 1 ก้อน
     *
     * ใช้ทั้งตอนยกเลิกบิล (reverse) และตอนไล่จ่ายก้อนที่ค้าง (platform:refund-voided-pos-vat)
     * แถวหนี้ถูกล็อกก่อนเสมอ → สองคำขอพร้อมกันหรือเรียกซ้ำก็จ่ายครั้งเดียว · จ่ายไม่ได้ = ไม่แตะเงิน ยอดค้างอยู่ครบ
     *
     * @return array{status: 'paid'|'nothing'|'short'|'unknown_wallet'|'failed', amount: float}
     */
    public function payBackVoidedVat(int $debtId): array
    {
        $due = 0.0;

        try {
            $status = DB::transaction(function () use ($debtId, &$due): string {
                $debt = WalletDebt::where('source_type', self::DEBT_SOURCE)->lockForUpdate()->find($debtId);
                $due = round((float) ($debt?->metadata['refund_due_to_seller'] ?? 0), 2);
                if ($due <= 0) {
                    return 'nothing';
                }

                // กันชั้นสอง: มีรายการเงินเข้าที่อ้างหนี้ก้อนนี้แล้ว = จ่ายไปแล้ว
                $paid = WalletTransaction::where('reference_type', self::REFUND_REFERENCE)->where('reference_id', $debt->id)->first();
                if ($paid) {
                    $this->markVatPaidBack($debt, $due, $paid);

                    return 'nothing';
                }

                $sources = $this->voidedVatWallets($debt);
                $seller = User::withTrashed()->find($debt->user_id);
                if ($sources === null || ! $seller) {
                    return 'unknown_wallet';
                }

                // ล็อกและตรวจยอดให้ครบทุกใบก่อนตัด — ห้ามตัดได้ใบเดียวแล้วจ่ายไม่ครบ
                $wallets = [];
                foreach ($sources as $slug => $amount) {
                    $wallets[$slug] = PlatformWallet::where('slug', $slug)->lockForUpdate()->first();
                    if (round((float) $wallets[$slug]?->balance, 2) < $amount) {
                        return 'short';
                    }
                }

                $receipt = (string) ($debt->metadata['receipt_number'] ?? $debt->source_id);
                foreach ($sources as $slug => $amount) {
                    $wallets[$slug]
                        ->deductFunds($amount, self::REFUND_REFERENCE, 'WalletDebt', (int) $debt->id, [
                            'pos_transaction_id' => (int) $debt->source_id,
                            'seller_id' => (int) $debt->user_id,
                        ])
                        ->update([
                            'related_user_id' => $debt->user_id,
                            'description' => mb_substr("คืน VAT ขายหน้าร้านให้ร้าน บิลถูกยกเลิก ใบเสร็จ #{$receipt}", 0, 255),
                        ]);
                }

                $ledger = app(WalletService::class);
                $entry = $ledger->deposit(
                    $ledger->getOrCreateShopWallet($seller),
                    $due,
                    "คืน VAT ที่หักไว้ ใบเสร็จ #{$receipt} (บิลถูกยกเลิกหรือคืนเงินลูกค้าแล้ว)",
                    self::REFUND_REFERENCE,
                    (int) $debt->id,
                    ['pos_transaction_id' => (int) $debt->source_id, 'receipt_number' => $receipt],
                    'refund',
                    true // เงินที่ระบบหักไว้เอง — กระเป๋าถูกระงับก็ต้องได้คืน
                );

                $this->markVatPaidBack($debt, $due, $entry);

                return 'paid';
            }, TransactionGuard::ATTEMPTS);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ให้การคืนเงินบิลเริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);
            report($e);
            $status = 'failed';
        }

        if (! in_array($status, ['paid', 'nothing'], true)) {
            Log::warning('POS VAT: ยังคืน VAT ของบิลที่ยกเลิกให้ร้านไม่ได้ ค้างไว้ให้ platform:refund-voided-pos-vat', [
                'debt_id' => $debtId,
                'refund_due' => $due,
                'reason' => $status,
            ]);
        }

        return ['status' => $status, 'amount' => $due];
    }

    /** จดว่าหนี้ก้อนนี้คืนร้านแล้ว (ยอดค้างคืนหายไป → ไม่ถูกหยิบมาจ่ายหรือย้ายอีก) */
    private function markVatPaidBack(WalletDebt $debt, float $amount, WalletTransaction $entry): void
    {
        $meta = (array) $debt->metadata;
        unset($meta['refund_due_to_seller']);

        $debt->forceFill(['metadata' => array_merge($meta, [
            'refunded_to_seller' => $amount,
            'refunded_to_seller_at' => now()->toIso8601String(),
            'refund_wallet_transaction_id' => $entry->id,
        ])])->save();
    }

    /**
     * VAT ที่ต้องคืนร้านของหนี้ก้อนนี้อยู่ในกระเป๋าแพลตฟอร์มใบไหน เท่าไร (null = หาไม่พบ ห้ามเดา)
     *
     * - หักด้วยโค้ดปัจจุบัน หรือถูก platform:move-collected-debt ย้ายแล้ว → กระเป๋า VAT
     * - หักก่อน 2026-12-23 และยังไม่ถูกย้าย → กองทุนคืนเงิน
     *
     * @return array<string, float>|null [slug กระเป๋า => ยอด]
     */
    public function voidedVatWallets(WalletDebt $debt): ?array
    {
        $satang = ['vat' => 0, 'refund_pool' => 0];

        foreach ((array) ($debt->metadata['deduction_history'] ?? []) as $entry) {
            $amount = (int) round((float) ($entry['amount'] ?? 0) * 100);
            if ($amount <= 0) {
                continue;
            }
            $slug = $this->walletHoldingVat($debt, (int) ($entry['from_earning_id'] ?? 0));
            if ($slug === null) {
                return null;
            }
            $satang[$slug] += $amount;
        }

        $due = (int) round((float) ($debt->metadata['refund_due_to_seller'] ?? 0) * 100);
        if (array_sum($satang) !== $due) {
            return null;
        }

        return array_map(fn (int $amount) => round($amount / 100, 2), array_filter($satang));
    }

    /**
     * slug ของกระเป๋าแพลตฟอร์มที่ถือ VAT ซึ่งหักจากรายได้ก้อนนี้ (null = ไม่มีรายการรองรับ)
     */
    private function walletHoldingVat(WalletDebt $debt, int $ledgerId): ?string
    {
        if ($ledgerId <= 0) {
            return null;
        }

        $query = fn () => PlatformTransaction::where('source_type', SellerPayoutService::WALLET_REFERENCE_TYPE)
            ->where('source_id', $ledgerId)
            ->where('type', PlatformTransaction::TYPE_INCOME)
            ->whereIn('sub_type', ['vat_collection', SellerPayoutService::DEBT_COLLECTED_SUB_TYPE]);

        // ไม่พบ = อาจเพิ่งหักเสร็จหลัง transaction นี้เริ่ม → อ่านแบบล็อกจึงเห็นค่าล่าสุด
        $rows = $query()->get();
        $rows = $rows->isEmpty() ? $query()->lockForUpdate()->get() : $rows;

        $old = $rows->first(fn (PlatformTransaction $tx) => $tx->sub_type === SellerPayoutService::DEBT_COLLECTED_SUB_TYPE
            && ! array_key_exists('debt_by_source', (array) $tx->metadata));

        if ($old) {
            // ล็อกแถวเดียวกับที่คำสั่งย้ายล็อก → เห็นแน่ว่าหนี้ก้อนนี้ถูกย้ายไปแล้วหรือยัง (หนี้ที่ยกเลิกก่อนย้ายไม่ถูกย้าย)
            $old = PlatformTransaction::whereKey($old->id)->lockForUpdate()->first();
            $moved = (array) ($old?->metadata['moved_to_own_wallet']['debt_ids'] ?? []);

            return in_array((int) $debt->id, array_map('intval', $moved), true) ? 'vat' : 'refund_pool';
        }

        return $rows->contains('sub_type', 'vat_collection') ? 'vat' : null;
    }

    // =====================================================================
    // สรุปยอดให้ร้านเห็น
    // =====================================================================

    /**
     * สรุปยอดขายหน้าร้านที่สำเร็จ: ยอดขาย, VAT ที่แพลตฟอร์มหัก, ร้านได้จริง
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query  รายการขายที่กรองแล้ว
     * @return array{sales: float, vat: float, net: float}
     */
    public static function summarize($query): array
    {
        $base = clone $query;
        if ($base instanceof \Illuminate\Database\Eloquent\Builder) {
            $base->setEagerLoads([]);
        }

        $row = $base->reorder()
            ->where('status', 'completed')
            ->selectRaw('COALESCE(SUM(total_amount),0) as sales, COALESCE(SUM(tax_amount),0) as vat')
            ->first();

        $sales = round((float) ($row->sales ?? 0), 2);
        $vat = round((float) ($row->vat ?? 0), 2);

        return ['sales' => $sales, 'vat' => $vat, 'net' => round($sales - $vat, 2)];
    }

    private function fmtRate(float $rate): string
    {
        $text = rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');

        return $text === '' ? '0' : $text;
    }
}
