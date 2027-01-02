<?php

namespace App\Services\Wallet;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\DebtCollectionService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\Wallet\PayoutRound;
use Illuminate\Support\Facades\DB;

/**
 * ย้ายเงินจากกระเป๋าร้าน/ไรเดอร์ของตัวเองเข้ากระเป๋าส่วนตัว (เจ้าของสั่ง 2027-01-02)
 *
 *  - ทางเดียว: เข้ากระเป๋าส่วนตัวเท่านั้น ย้ายกลับหรือย้ายข้ามร้านไม่ได้
 *  - ค่าธรรมเนียมเท่าการถอนเงินสดจากกระเป๋าส่วนตัว (ค่าตั้งชุดเดียวกัน) นับยอดย้ายรวมทุกกระเป๋าในรอบเดียวกันของกระเป๋าส่วนตัว
 *    หักจากยอดที่ย้าย ซอยย้ายหลายครั้งจึงเสียเท่าย้ายก้อนเดียว
 *  - ไม่หักภาษีตอนย้าย: ที่มาของเงินตามไปด้วย ภาษีจึงคิดอัตราเดิมตอนถอนออกจากกระเป๋าส่วนตัว
 */
class OwnWalletTransferService
{
    /** reference_type ของรายการหักค่าธรรมเนียม (reference_id = รายการย้ายออก) */
    public const FEE_REFERENCE = 'own_wallet_transfer_fee';

    public function __construct(
        private WalletService $wallets,
        private WithdrawalService $withdrawals,
        private WithdrawalTaxService $taxes,
        private WalletFeeLedger $ledger,
    ) {}

    /** กระเป๋าต้นทางที่ย้ายได้ */
    public static function sourceTypes(): array
    {
        return array_values(array_diff(Wallet::TYPES, [Wallet::TYPE_PERSONAL]));
    }

    /**
     * กระเป๋าของสมาชิกที่มีเงินให้ย้ายตอนนี้ (ไรเดอร์หักเงินที่ต้องนำส่งออกแล้ว)
     *
     * @param  array<int, array<string, mixed>>  $cards  ผลของ WalletService::ownWalletCards
     * @return array<string, array{label: string, max: float}>
     */
    public function sources(User $user, array $cards): array
    {
        $sources = [];
        foreach ($cards as $card) {
            if ($card['type'] === Wallet::TYPE_PERSONAL || $card['balance'] <= 0) {
                continue;
            }
            $max = $this->available($this->wallets->walletOfType($user, $card['type']));
            if ($max > 0) {
                $sources[$card['type']] = ['label' => $card['label'], 'max' => $max];
            }
        }

        return $sources;
    }

    /** กติกาค่าธรรมเนียมเป็นข้อความ (จากค่าตั้งจริง) */
    public function feeText(): string
    {
        return $this->withdrawals->feeRule('ย้าย');
    }

    /**
     * ยอดก่อนยืนยัน — สูตรเดียวกับตอนย้ายจริง
     *
     * @return array{amount: float, fee: float, net_amount: float, balance_after: float, can_submit: bool, errors: array<int, string>}
     */
    public function preview(User $user, string $fromType, float $amount): array
    {
        $amount = round($amount, 2);
        $from = $this->sourceWallet($user, $fromType);
        $personal = $this->wallets->getOrCreateWallet($user);
        $fee = $this->fee($personal, $amount);
        $error = $this->blockedReason($from, $personal) ?? $this->amountError($from, $amount, $fee);

        return [
            'amount' => $amount,
            'fee' => $fee,
            'net_amount' => max(0.0, round($amount - $fee, 2)),
            'balance_after' => max(0.0, round($from->availableAmount() - $amount, 2)),
            'can_submit' => $error === null,
            'errors' => $error === null ? [] : [$error],
        ];
    }

    /**
     * ย้ายเงินจริง — ⚠️ เรียกนอก DB transaction (ตัวนับ PIN ผิดต้องไม่ถูก rollback)
     *
     * @param  float  $expectedNet  ยอดเข้ากระเป๋าส่วนตัวที่หน้าจอแสดงไว้ — ไม่ตรง = ให้ดูยอดใหม่ก่อน
     * @return array{amount: float, fee: float, net_amount: float}
     *
     * @throws \DomainException ข้อความไทยที่แสดงผู้ใช้ได้
     */
    public function transfer(User $user, string $fromType, float $amount, #[\SensitiveParameter] ?string $pin, float $expectedNet): array
    {
        $amount = round($amount, 2);
        $from = $this->sourceWallet($user, $fromType);
        $personal = $this->wallets->getOrCreateWallet($user);

        // ตรวจทุกอย่างก่อน PIN — ยอดไม่ผ่านต้องไม่กินจำนวนครั้ง PIN (ตรวจซ้ำหลังล็อกด้านล่าง)
        if ($error = $this->blockedReason($from, $personal) ?? $this->amountError($from, $amount, $this->fee($personal, $amount))) {
            throw new \DomainException($error);
        }
        if ($from->hasPIN() && ($error = $this->wallets->pinError($from, (string) $pin, 'Invalid PIN attempt (own wallet transfer)'))) {
            throw new \DomainException($error);
        }

        return DB::transaction(function () use ($from, $personal, $amount, $expectedNet) {
            // ล็อกทั้งสองใบเรียงตาม id ก่อนอ่านอะไร — ย้ายพร้อมกันหลายรายการต้องนับยอดรวมของรอบครบ
            $locked = Wallet::whereIn('id', [$from->id, $personal->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $locked[$from->id];
            $personal = $locked[$personal->id];

            $fee = $this->fee($personal, $amount);
            if ($error = $this->blockedReason($from, $personal) ?? $this->amountError($from, $amount, $fee)) {
                throw new \DomainException($error);
            }
            $net = round($amount - $fee, 2);
            if (abs(round($expectedNet, 2) - $net) >= 0.005) {
                throw new \DomainException(WithdrawalService::AMOUNTS_CHANGED_MESSAGE);
            }

            $out = $this->wallets->writeOwnMove(
                $from,
                $personal,
                $net,
                $this->taxes->sourcesFor($from, $net),
                'ย้ายเงินจาก'.$from->type_label.'เข้ากระเป๋าส่วนตัว',
                ['fee' => $fee]
            );

            if ($fee > 0) {
                $this->ledger->recordTransferFee($this->wallets->deductForService(
                    $from->fresh(),
                    $fee,
                    'ค่าธรรมเนียมย้ายเงินเข้ากระเป๋าส่วนตัว',
                    self::FEE_REFERENCE,
                    (int) $out->id
                ));
            }

            return ['amount' => $amount, 'fee' => $fee, 'net_amount' => $net];
        });
    }

    private function sourceWallet(User $user, string $fromType): Wallet
    {
        if (! in_array($fromType, self::sourceTypes(), true)) {
            throw new \DomainException('กรุณาเลือกกระเป๋าที่จะย้ายเงินออก');
        }

        return $this->wallets->walletOfType($user, $fromType);
    }

    /** ค่าธรรมเนียมของครั้งนี้ = ของยอดรวมทั้งรอบ − ที่เก็บไปแล้วในรอบเดียวกัน */
    private function fee(Wallet $personal, float $amount): float
    {
        $moved = WalletTransaction::where('wallet_id', $personal->id)
            ->where('reference_type', WalletIncomeSource::OWN_TRANSFER)
            ->where('type', 'transfer_in')
            ->where('status', 'completed')
            ->where('created_at', '>=', PayoutRound::start($personal->type))
            ->get(['id', 'amount', 'metadata']);
        $paid = round((float) $moved->sum(fn (WalletTransaction $tx) => (float) ($tx->metadata['fee'] ?? 0)), 2);
        $total = round((float) $moved->sum('amount') + $paid + $amount, 2);

        return round(max(0.0, WalletSetting::calculateWithdrawalFee($total) - $paid), 2);
    }

    /** เหตุผลที่ย้ายไม่ได้ทุกยอด (null = ย้ายได้) */
    private function blockedReason(Wallet $from, Wallet $personal): ?string
    {
        return $from->lockMessage()
            ?? $personal->lockMessage()
            ?? DebtCollectionService::withdrawalBlockedMessage((int) $from->user_id);
    }

    private function amountError(Wallet $from, float $amount, float $fee): ?string
    {
        if ($amount <= 0) {
            return 'จำนวนเงินต้องมากกว่า 0';
        }
        if ($amount > $from->availableAmount()) {
            return 'ยอดใน'.$from->type_label.'ไม่พอ มีอยู่ '.number_format($from->availableAmount(), 2).' บาท';
        }
        if ($held = $this->wallets->codReserveBlocks($from, $amount)) {
            return $held;
        }

        return $amount - $fee < 0.005 ? 'ยอดน้อยเกินไป หักค่าธรรมเนียม '.number_format($fee, 2).' บาทแล้วไม่เหลือเงินเข้ากระเป๋า' : null;
    }

    private function available(Wallet $wallet): float
    {
        return max(0.0, round($wallet->availableAmount() - $this->wallets->codReserve($wallet), 2));
    }
}
