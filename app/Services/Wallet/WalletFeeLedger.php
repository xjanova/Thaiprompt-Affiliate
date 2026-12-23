<?php

namespace App\Services\Wallet;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\PlatformExpenseService;

/**
 * 🧾 (2026-12-22) บันทึกค่าธรรมเนียม/ภาษีที่หักจากกระเป๋าสมาชิกลงบัญชีระบบ
 *
 * เดิมค่าธรรมเนียมโอน ค่าธรรมเนียมถอน และภาษีหัก ณ ที่จ่าย ถูกหักจากสมาชิกแล้วไม่ไปโผล่ที่ไหนเลย
 * → รายได้แพลตฟอร์มต่ำกว่าจริง และไม่รู้ว่ามีภาษีค้างนำส่งเท่าไร
 *
 * - ค่าธรรมเนียม → กระเป๋า fee (รายได้)
 * - ภาษีหัก ณ ที่จ่าย → กระเป๋า withholding_tax (เงินรอนำส่งสรรพากร ไม่ใช่รายได้)
 * - ภาษีส่วนที่แพลตฟอร์มออกให้ไรเดอร์ → รายจ่ายของกระเป๋า fee คู่กับเงินเข้ากระเป๋า withholding_tax
 *
 * เรียกใน DB transaction เดียวกับการหักเงิน/ปิดคำขอเสมอ และบันทึกซ้ำไม่ได้ (sub_type + ที่มา)
 */
class WalletFeeLedger
{
    public const SUB_TRANSFER_FEE = 'wallet_transfer_fee';

    public const SUB_WITHDRAWAL_FEE = 'withdrawal_fee';

    public const SUB_WITHHOLDING_TAX = 'withholding_tax';

    /** ฝั่งรายจ่ายของแพลตฟอร์ม (ภาษีที่ออกให้ไรเดอร์) */
    public const SUB_TAX_SUBSIDY = 'rider_tax_subsidy';

    /** ฝั่งเงินเข้ากระเป๋าภาษีรอนำส่ง ส่วนที่แพลตฟอร์มออกให้ */
    public const SUB_WITHHOLDING_TAX_PLATFORM = 'withholding_tax_platform';

    public function __construct(protected PlatformExpenseService $expenses) {}

    /**
     * ค่าธรรมเนียมโอนระหว่างกระเป๋า (อ้างอิงรายการหักค่าธรรมเนียมของผู้โอน)
     */
    public function recordTransferFee(WalletTransaction $feeTransaction): void
    {
        $this->record(
            PlatformWallet::getFeeWallet(),
            self::SUB_TRANSFER_FEE,
            (float) $feeTransaction->amount,
            'WalletTransaction',
            (int) $feeTransaction->id,
            (int) $feeTransaction->user_id,
            'ค่าธรรมเนียมโอนเงินระหว่างกระเป๋า'
        );
    }

    /**
     * ค่าธรรมเนียม + ภาษีของคำขอถอน — เรียกเมื่อโอนเงินให้สมาชิกสำเร็จแล้วเท่านั้น
     * (คำขอที่ถูกปฏิเสธ/ยกเลิกคืนเงินเต็มจำนวน จึงไม่มีอะไรให้บันทึก)
     */
    public function recordWithdrawal(WithdrawalRequest $withdrawal): void
    {
        if ((float) $withdrawal->fee > 0) {
            $this->record(
                PlatformWallet::getFeeWallet(),
                self::SUB_WITHDRAWAL_FEE,
                (float) $withdrawal->fee,
                'WithdrawalRequest',
                (int) $withdrawal->id,
                (int) $withdrawal->user_id,
                'ค่าธรรมเนียมถอนเงิน '.$withdrawal->request_id
            );
        }

        // หักจากกระเป๋า fee ก่อนแตะกระเป๋าภาษีเสมอ — ทุกคำขอล็อกสองกระเป๋านี้ลำดับเดียวกัน ไม่รอกันเป็นวง
        $platformShare = round((float) $withdrawal->tax_platform_share, 2);
        $subsidy = $platformShare > 0
            ? $this->expenses->recordPromoExpense(
                'fee',
                $platformShare,
                self::SUB_TAX_SUBSIDY,
                'WithdrawalRequest',
                (int) $withdrawal->id,
                'ภาษีที่แพลตฟอร์มออกให้ไรเดอร์ คำขอถอน '.$withdrawal->request_id,
                [],
                (int) $withdrawal->user_id
            )
            : null;

        if ((float) $withdrawal->tax > 0) {
            $this->record(
                PlatformWallet::getWithholdingTaxWallet(),
                self::SUB_WITHHOLDING_TAX,
                (float) $withdrawal->tax,
                'WithdrawalRequest',
                (int) $withdrawal->id,
                (int) $withdrawal->user_id,
                'ภาษีหัก ณ ที่จ่าย คำขอถอน '.$withdrawal->request_id
            );
        }

        // ยอดที่ต้องนำส่งเกิดขึ้นแล้วแม้กระเป๋า fee เงินไม่พอ (ฝั่งรายจ่ายจะค้างจ่ายไว้) จึงลงเต็มเสมอ
        if ($subsidy !== null) {
            $this->record(
                PlatformWallet::getWithholdingTaxWallet(),
                self::SUB_WITHHOLDING_TAX_PLATFORM,
                $platformShare,
                'WithdrawalRequest',
                (int) $withdrawal->id,
                (int) $withdrawal->user_id,
                'ภาษีหัก ณ ที่จ่าย ส่วนที่แพลตฟอร์มออกให้ คำขอถอน '.$withdrawal->request_id
            );
        }
    }

    protected function record(
        PlatformWallet $wallet,
        string $subType,
        float $amount,
        string $sourceType,
        int $sourceId,
        int $userId,
        string $description
    ): void {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return;
        }

        // กันบันทึกซ้ำ: ผู้เรียกถือล็อกของรายการต้นทางอยู่แล้ว ตรวจตรงนี้จึงพอ
        $exists = PlatformTransaction::where('sub_type', $subType)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->exists();
        if ($exists) {
            return;
        }

        $wallet->addFunds($amount, $subType, $sourceType, $sourceId)
            ->update(['related_user_id' => $userId, 'description' => $description]);
    }
}
