<?php

namespace App\Services\Pos;

use App\Models\FreshMarketSeller;
use App\Models\PlatformVatRecord;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\VendorStore;
use App\Models\WalletDebt;
use App\Services\Pricing\PricingEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ราคาและ VAT ของการขายหน้าร้าน (POS) — เจ้าของสั่ง 2026-12-19
 *
 * 🧭 กติกา:
 *  - ราคาขายหน้าร้าน = ราคาร้าน (products.store_price · ข้อมูลเก่าไม่มี → price) ไม่มี GP
 *  - ไม่บวก VAT ที่หน้าร้าน แต่หัก VAT 7/107 ของยอดขายจากเงินที่ร้านได้รับผ่านระบบ
 *    (แพลตฟอร์มนำส่งแทนร้าน แม้ร้านไม่ได้จด VAT) — ร้านตลาดสดไม่มี VAT
 *  - เงินขาย POS เข้ากระเป๋าร้านโดยตรง (เงินสด/บัตร/QR/โอน) จึงบันทึก VAT ที่ต้องหักเป็น "หนี้" ของร้าน
 *    (wallet_debts source_type = pos_vat_withheld) ระบบหักจากรายได้ที่แพลตฟอร์มโอนให้ร้านรอบถัดไป
 *    (SellerPayoutService → DebtCollectionService::collectDebtFromEarning)
 *  - หนี้ VAT ไม่บล็อกการถอนเงิน (อยู่ใน DebtCollectionService::SELF_COLLECTED_DEBT_SOURCES)
 *    เพราะร้านที่ขายหน้าร้านทุกวันจะมีหนี้ VAT ใหม่ทุกวัน — ถ้าบล็อกจะถอนเงินไม่ได้เลย
 *  - บันทึก platform_vat_records (collected_from = seller) ครั้งเดียวต่อรายการขาย ไว้ให้ร้านที่จด VAT ขอใบกำกับภาษี
 *  - ยกเลิก/คืนเงินรายการขาย → ยกเลิกหนี้ VAT และลบแถว VAT ที่ยังไม่ถูกขอใบกำกับ (เรียกซ้ำได้)
 *
 * ใช้งาน: app(PosPlatformVatService::class) — PosTransaction เรียก settle()/reverse() เองตอนบันทึก
 */
class PosPlatformVatService
{
    /** source_type ของหนี้ VAT ขายหน้าร้านใน wallet_debts */
    public const DEBT_SOURCE = 'pos_vat_withheld';

    /** @var array<int, bool> memo ร้านตลาดสดตาม store_id */
    private array $freshByStore = [];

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
     * ร้านนี้เป็นร้านตลาดสดหรือไม่ (ไม่มี VAT)
     *
     * ตัดสินจากเจ้าของร้าน (vendor_stores.user_id) มีบัญชีร้านตลาดสด (fresh_market_sellers) ที่เปิดใช้งานอยู่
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
     * อัตรา VAT (%) ที่แพลตฟอร์มหักจากยอดขายหน้าร้านของร้านนี้ (ตลาดสด = 0)
     */
    public function rateForStore(VendorStore|int|null $store): float
    {
        return $this->isFreshMarketStore($store) ? 0.0 : $this->pricing->vatRate();
    }

    /**
     * VAT ที่หักจากยอดขายหน้าร้าน (ถอด 7/107 จากยอดขาย ไม่บวกเพิ่ม)
     *
     * @example vatFor(107, storeId) → 7.00 · ร้านตลาดสด → 0.00
     */
    public function vatFor(float $saleAmount, VendorStore|int|null $store): float
    {
        return $this->pricing->posVatWithheld($saleAmount, $this->isFreshMarketStore($store));
    }

    /**
     * ค่าตั้ง VAT ที่หน้าขาย/จอลูกค้า/ใบเสร็จต้องใช้ (แทนค่าตั้งภาษีเดิมของร้าน)
     *
     * @return array{tax_enabled: bool, tax_percentage: float, tax_inclusive: bool, vat_withheld_by_platform: bool, fresh_market: bool, vat_note_th: string}
     */
    public function displayConfig(VendorStore|int|null $store): array
    {
        $fresh = $this->isFreshMarketStore($store);
        $rate = $fresh ? 0.0 : $this->pricing->vatRate();

        return [
            'tax_enabled' => $rate > 0,
            'tax_percentage' => $rate,
            'tax_inclusive' => true,
            'vat_withheld_by_platform' => $rate > 0,
            'fresh_market' => $fresh,
            'vat_note_th' => $rate > 0
                ? 'ราคารวม VAT '.$this->fmtRate($rate).'% แล้ว (แพลตฟอร์มนำส่งแทนร้าน)'
                : 'สินค้าตลาดสด ไม่มี VAT',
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
     * - หนี้ที่ถูกหักจากรายได้ไปแล้วบางส่วน/ทั้งหมด → ยกเลิกส่วนที่เหลือ และบันทึกยอดที่ต้องคืนร้านให้แอดมินตรวจ
     *   (ยังไม่คืนเงินอัตโนมัติ เพราะเงินที่หักไปแล้วอยู่ในกระเป๋ากองทุนคืนเงินของแพลตฟอร์ม)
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
                ->whereIn('status', [WalletDebt::STATUS_ACTIVE, WalletDebt::STATUS_PAID])
                ->lockForUpdate()
                ->get();

            foreach ($debts as $debt) {
                $collected = round((float) $debt->deducted_amount, 2);
                $meta = array_merge($debt->metadata ?? [], [
                    'reversed_at' => now()->toIso8601String(),
                    'reversed_reason' => 'pos_transaction_'.$transaction->status,
                ]);

                if ($collected > 0) {
                    // TODO(platform accounting): คืนยอดที่หักไปแล้วเข้ากระเป๋าร้านอัตโนมัติ เมื่อมีกระเป๋า VAT ของแพลตฟอร์มแยก
                    $meta['refund_due_to_seller'] = $collected;
                    Log::warning('POS VAT: ยกเลิกรายการขายที่หัก VAT จากรายได้ร้านไปแล้ว ต้องคืนเงินร้าน', [
                        'pos_transaction_id' => $id,
                        'debt_id' => $debt->id,
                        'seller_id' => $debt->user_id,
                        'refund_due' => $collected,
                    ]);
                }

                $debt->forceFill([
                    'status' => WalletDebt::STATUS_CANCELLED,
                    'metadata' => $meta,
                ])->save();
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
        });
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
