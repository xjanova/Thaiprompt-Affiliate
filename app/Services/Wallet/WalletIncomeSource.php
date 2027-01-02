<?php

namespace App\Services\Wallet;

use App\Models\EarningsLedger;
use App\Models\Wallet;
use App\Models\WalletTransaction;

/**
 * เงินในกระเป๋ามาจากไหน — ใช้ตัดสินอัตราภาษีหัก ณ ที่จ่ายตอนถอน
 *
 * กระเป๋าหนึ่งใบมีรายได้ได้หลายแบบ อัตราจึงต้องดูจาก "รายการที่เงินเข้ามา"
 * ห้ามดูจากหน้าที่กดถอนหรือให้ผู้ใช้เลือกเอง (ไม่งั้นเลือกแบบที่ภาษีต่ำสุดได้เสมอ)
 *
 * ⚠️ เทียบ reference_type ตรงตัวพิมพ์เสมอ: 'App\Models\Order' = ค่าแนะนำ, 'Order' = เงินคืนออเดอร์,
 *    'order' = ลูกค้าจ่ายออเดอร์ — คนละเรื่องกันหมด
 * ⚠️ เพิ่มจุดที่จ่ายเงินเข้ากระเป๋าใหม่ → ถ้าไม่ลงทะเบียนที่นี่จะนับเป็น general (อัตราหลัก)
 */
final class WalletIncomeSource
{
    /** รายได้อื่นทั้งหมด (ค่าแนะนำ โบนัส ของขวัญ เงินรับโอน ปรับยอดโดยแอดมิน และรายการที่ไม่รู้จัก) */
    public const GENERAL = 'general';

    /** ยอดขายตลาดไทยพร้อม — อัตราเท่า general แยกไว้เพื่อให้ป้ายบอกที่มาชัด */
    public const FRESH = 'fresh';

    /** เงินที่เติมเองหรือได้คืน */
    public const OWN = 'own';

    /** รายได้ไรเดอร์ */
    public const RIDER = 'rider';

    /** ยอดขายร้าน e-commerce ที่คิด VAT แล้ว (ร้านจด VAT · ออเดอร์ก่อน 2026-12-25 ที่ลูกค้าจ่าย VAT ทุกร้าน) */
    public const SHOP = 'shop';

    /**
     * ยอดขายร้าน e-commerce ที่ไม่มี VAT (ร้านไม่จด VAT) — หัก ณ ที่จ่ายอัตราหลักตอนถอนแทน (เจ้าของสั่ง 2026-12-25)
     * รู้จาก metadata.income_source ของรายการเงินเข้า (SellerPayoutService คัดลอกจาก ledger ของออเดอร์)
     */
    public const SHOP_NO_VAT = 'shop_no_vat';

    /** ลำดับคงที่ — ใช้ตัดสินเศษสตางค์ด้วย (เศษเท่ากันให้ตัวหน้าก่อน) ห้ามสลับ */
    public const ALL = [self::GENERAL, self::FRESH, self::OWN, self::RIDER, self::SHOP, self::SHOP_NO_VAT];

    /** เงินที่ลูกค้าจ่ายตรงเพื่อซื้อของ เข้ากระเป๋าก่อนตัดชำระ (reference_id = ออเดอร์) — ดู DirectPaymentWallet */
    public const ORDER_PAYMENT_IN = 'order_payment_topup';

    /** แบบเดียวกันของบิลทำนายไพ่ (reference_id = บิลชำระเงิน) */
    public const TAROT_PAYMENT_IN = 'tarot_payment_topup';

    private const LABELS = [
        self::GENERAL => 'รายได้อื่นและเงินรับโอน',
        self::FRESH => 'ยอดขายตลาดไทยพร้อม',
        self::OWN => 'เงินที่เติมเองหรือได้คืน',
        self::RIDER => 'รายได้ไรเดอร์',
        self::SHOP => 'ยอดขายร้าน e-commerce (คิด VAT แล้ว)',
        self::SHOP_NO_VAT => 'ยอดขายร้าน e-commerce (ร้านไม่จด VAT)',
    ];

    /** ประเภท deposit → ที่มา ตาม reference_type */
    private const DEPOSIT_SOURCES = [
        'EarningsLedger' => self::SHOP,
        'fresh_market_payout' => self::FRESH,
        'rider_job' => self::RIDER,
        'rider_job_failed_half' => self::RIDER,
        'brand_errand_comp' => self::RIDER,
        'brand_errand_item' => self::RIDER, // คืนค่าสินค้าที่ไรเดอร์ออกไปก่อน — ไม่ใช่รายได้ แต่ถ้าย้ายเป็น OWN จะโดนอัตราสูงกว่า
        'brand_errand_service_fee' => self::RIDER,
        'service_job_income' => self::GENERAL, // ค่างานบริการหลังหัก GP — อัตราหลักเหมือนรายได้อื่น
        'order_wallet_topup' => self::OWN,
        self::ORDER_PAYMENT_IN => self::OWN,
        self::TAROT_PAYMENT_IN => self::OWN,
        'stripe_payment' => self::OWN,
        'paypal_payment' => self::OWN,
        'tpix_payment' => self::OWN,
    ];

    /** ประเภท refund ที่ไม่ใช่เงินคืนของรายการจ่ายจากกระเป๋า → ที่มาแน่นอน */
    private const REFUND_SOURCES = [
        // VAT ขายหน้าร้านที่หักจากรายได้ร้านก่อนโอน แล้วบิลถูกยกเลิก = เงินของยอดขายร้าน
        'pos_vat_refund' => self::SHOP,
        // คืนค่าไรเดอร์ที่เคยหักร้านไว้ = เงินของยอดขายตลาดไทยพร้อม
        'fresh_market_refund_rider_cost_return' => self::FRESH,
        'unusable_order_payment' => self::OWN,
        'tpix_payment' => self::OWN,
    ];

    /** เงินออกที่ผูกกับรายได้แบบใดแบบหนึ่ง → หักจากที่มานั้นก่อน */
    private const DEBIT_SOURCES = [
        'tarot_payment' => self::OWN, // ตัดจากเงินที่เพิ่งโอนมาจ่ายบิลนี้เสมอ (TAROT_PAYMENT_IN)
        'rider_job_cod' => self::RIDER,
        'rider_deposit' => self::RIDER,
        'rider_deposit_topup' => self::RIDER,
        'EarningsLedgerClawback' => self::SHOP,
        'OrderRiderCostClawback' => self::SHOP,
        'Refund' => self::SHOP,
        'fresh_market_cod_gp' => self::FRESH,
        'fresh_market_rider_cost_clawback' => self::FRESH,
        'GpSplitClawback' => self::GENERAL,
        // คืนเงินบางรายการ (App\Services\Refunds)
        'EarningsLedgerPartialClawback' => self::SHOP,
        'fresh_market_refund_clawback' => self::FRESH,
        'fresh_market_refund_rider_cost' => self::FRESH,
        'FreshGpSplitClawback' => self::GENERAL,
        'OrderPartialCashbackClawback' => self::GENERAL,
        'fresh_market_cashback_clawback' => self::GENERAL,
        'fresh_market_referral_clawback' => self::GENERAL,
        'OrderCashbackClawback' => self::GENERAL,
        'MlmCommissionClawback' => self::GENERAL,
        'MlmCommissionManualClawback' => self::GENERAL,
        'MarketplaceCommissionReversal' => self::GENERAL,
        'App\Models\FortuneCommission' => self::GENERAL,
        'App\Models\WalletDebt' => self::GENERAL,
    ];

    /** เงินคืน → รายการจ่ายที่คู่กัน (reference_id เดียวกัน) นอกเหนือจาก WalletTransaction::REFUND_PAYMENT_REFERENCES */
    private const EXTRA_REFUND_PAIRS = [
        'OrderPartialRefund' => 'order',
        'OrderPartialRefundDelivery' => 'order',
        'fresh_market_refund_delivery' => 'fresh_market_payment',
        'withdrawal_refund' => 'withdrawal_request',
        'withdrawal_cancelled' => 'withdrawal_request',
        'team_transfer_refund' => 'team_transfer_fee',
    ];

    /** หักหนี้จากรายได้ที่เพิ่งเข้า — ที่มาอยู่ใน metadata.income_reference_type */
    public const DEBT_COLLECTION = 'WalletDebtCollection';

    /** แอดมินคืนเงิน/ย้อนรายการ — reference_id = id ของรายการเดิมในกระเป๋าใบเดียวกัน */
    public const BY_TRANSACTION_ID = ['admin_refund', 'rollback'];

    /** ย้ายเงินระหว่างกระเป๋าของตัวเอง (สมาชิกย้ายเข้ากระเป๋าส่วนตัว · migration แยกเงินเดิมไปกระเป๋าร้าน/ไรเดอร์) — ที่มาเดิมอยู่ใน metadata.sources (สตางค์) */
    public const OWN_TRANSFER = 'own_wallet_transfer';

    /** เงินประกันไรเดอร์: คืนรวมทุกงวด ไม่มี id คู่กันเป็นรายงวด */
    public const RIDER_DEPOSIT_REFUND = 'rider_deposit_refund';

    public const RIDER_DEPOSIT_DEBITS = ['rider_deposit', 'rider_deposit_topup'];

    /**
     * ที่มาของเงินเข้า 1 รายการ (ไม่รวมการจับคู่เงินคืนกับรายการจ่าย — ดู refundKeys)
     */
    public static function forCredit(string $type, ?string $referenceType, ?array $metadata = null): string
    {
        // เงินคืนที่หาคู่ไม่เจอ = เงินของสมาชิกเอง (ตลาดไทยพร้อมและฝากซื้อคืนเงินด้วยประเภท deposit จึงตรวจก่อน)
        if (WalletTransaction::isRefundEntry($type, $referenceType)) {
            return self::REFUND_SOURCES[$referenceType ?? ''] ?? self::OWN;
        }

        if ($type === 'deposit') {
            if ($referenceType !== null && $referenceType !== '') {
                return self::shopSource(self::DEPOSIT_SOURCES[$referenceType] ?? self::GENERAL, $metadata);
            }

            // เติมเงินผ่านช่องทางชำระเงิน (PaymentService) ไม่ใส่ reference_type แต่มีเลขรายการชำระเงิน
            return empty($metadata['payment_transaction_id']) ? self::GENERAL : self::OWN;
        }

        // commission / bonus / transfer_in / cashback / ประเภทที่ไม่รู้จัก
        return self::GENERAL;
    }

    /**
     * เงินออกรายการนี้ผูกกับรายได้แบบไหน (null = ไม่ผูก → หักทุกที่มาตามสัดส่วน)
     */
    public static function forDebit(?string $referenceType, ?array $metadata = null): ?string
    {
        if ($referenceType === null) {
            return null;
        }

        if ($referenceType === self::DEBT_COLLECTION) {
            $income = $metadata['income_reference_type'] ?? null;

            return is_string($income) && $income !== '' ? self::forCredit('deposit', $income) : null;
        }

        // ออเดอร์ที่จ่ายด้วยเงินโอน/สแกน/บัตร: ตัดจากเงินก้อนที่เพิ่งเข้ามา ห้ามเฉลี่ยจากรายได้ที่ค้างในกระเป๋า
        // (ไม่งั้นซื้อของด้วยเงินนอกแล้วรายได้กลายเป็น "เงินเติมเอง" ภาษีตอนถอนหายไป)
        if ($referenceType === 'order') {
            return ($metadata['funded_by'] ?? null) === self::ORDER_PAYMENT_IN ? self::OWN : null;
        }

        $source = self::DEBIT_SOURCES[$referenceType] ?? null;

        return $source === null ? null : self::shopSource($source, $metadata);
    }

    /**
     * ยอดขายร้านค้า: แยกก้อนที่ไม่มี VAT ออกมา (metadata.income_source) — ที่มาอื่นคืนค่าเดิม
     *
     * @param  array<string, mixed>|null  $metadata
     */
    private static function shopSource(string $source, ?array $metadata): string
    {
        return $source === self::SHOP && ($metadata['income_source'] ?? null) === self::SHOP_NO_VAT
            ? self::SHOP_NO_VAT
            : $source;
    }

    /**
     * reference_type ที่ต้องอ่าน metadata จึงจะรู้ที่มา (WithdrawalTaxService ดึง metadata เฉพาะแถวเหล่านี้)
     */
    public const METADATA_REFERENCES = [
        self::DEBT_COLLECTION,
        self::RIDER_DEPOSIT_REFUND,
        self::OWN_TRANSFER,
        'order',
        'EarningsLedger',
        'EarningsLedgerClawback',
        'OrderRiderCostClawback',
        'EarningsLedgerPartialClawback',
    ];

    /**
     * ที่มาของรายได้ร้านจาก ledger ของออเดอร์ (ledger ก่อน 2026-12-25 ไม่มีข้อมูล = คิด VAT ไปแล้ว)
     */
    public static function forLedger(?EarningsLedger $ledger): string
    {
        return data_get($ledger?->breakdown, 'calculations.income_source') === self::SHOP_NO_VAT
            ? self::SHOP_NO_VAT
            : self::SHOP;
    }

    /**
     * กุญแจของรายการจ่าย — ใช้จำว่าจ่ายจากที่มาไหนเท่าไร เผื่อได้เงินคืน
     */
    public static function paymentKey(?string $referenceType, ?int $referenceId, ?array $metadata = null): ?string
    {
        if ($referenceType === null) {
            // ออเดอร์เก่าจ่ายด้วยกระเป๋าโดยไม่ใส่ reference มีแค่ metadata.order_id
            return empty($metadata['order_id']) ? null : 'order:'.(int) $metadata['order_id'];
        }

        return $referenceId === null ? null : $referenceType.':'.$referenceId;
    }

    /**
     * กุญแจของรายการจ่ายที่เงินคืนก้อนนี้คู่กัน เรียงตามที่ควรลองก่อน (ว่าง = ไม่ใช่เงินคืนที่มีคู่)
     *
     * @return array<int, string>
     */
    public static function refundKeys(string $type, ?string $referenceType, ?int $referenceId, ?array $metadata = null): array
    {
        if ($referenceType !== null && isset(self::REFUND_SOURCES[$referenceType])) {
            return [];
        }

        $paired = $referenceType === null
            ? null
            : (WalletTransaction::REFUND_PAYMENT_REFERENCES[$referenceType] ?? self::EXTRA_REFUND_PAIRS[$referenceType] ?? null);

        if ($type !== 'refund' && $paired === null) {
            return [];
        }

        $keys = [];
        if ($paired !== null && $referenceId !== null) {
            $keys[] = $paired.':'.$referenceId;
        }
        // ระบบอื่นที่คืนเงินโดยอ้าง reference เดียวกับตอนหัก
        if ($type === 'refund' && ($own = self::paymentKey($referenceType, $referenceId, $metadata)) !== null) {
            $keys[] = $own;
        }

        return array_values(array_unique($keys));
    }

    /**
     * ที่มาของเงินที่ย้ายระหว่างกระเป๋าของตัวเอง (null = ไม่ใช่รายการย้าย หรือไม่ได้จดที่มาไว้)
     *
     * @return array<string, int>|null
     */
    public static function transferSources(?string $referenceType, ?array $metadata): ?array
    {
        if ($referenceType !== self::OWN_TRANSFER || ! is_array($metadata['sources'] ?? null)) {
            return null;
        }

        $sources = array_filter(array_map('intval', array_intersect_key($metadata['sources'], array_flip(self::ALL))), fn (int $s) => $s > 0);

        return $sources ?: null;
    }

    /**
     * กระเป๋าที่เงินจากที่มานี้เข้า
     */
    public static function walletType(string $source): string
    {
        return match ($source) {
            self::RIDER => Wallet::TYPE_RIDER,
            self::FRESH => Wallet::TYPE_MARKET,
            self::SHOP, self::SHOP_NO_VAT => Wallet::TYPE_SHOP,
            default => Wallet::TYPE_PERSONAL,
        };
    }

    /**
     * ชื่อที่มาภาษาไทย
     */
    public static function label(string $source): string
    {
        return self::LABELS[$source] ?? self::LABELS[self::GENERAL];
    }
}
