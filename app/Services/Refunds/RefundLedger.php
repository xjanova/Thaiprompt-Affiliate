<?php

namespace App\Services\Refunds;

use App\Exceptions\RefundException;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\NotificationService;
use App\Services\PlatformExpenseService;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ตัวเคลื่อนเงินของระบบคืนเงินบางส่วน — ทุกบาทเป็นแถวบัญชี (wallet_transactions / platform_transactions / wallet_debts)
 *
 * ต้องเรียกภายใน transaction ที่ล็อกแถวออเดอร์แล้วเท่านั้น (ผู้เรียกคุมลำดับ lock: ออเดอร์ → รายการ → wallet)
 * กระเป๋าที่ใช้: ผู้ซื้อ/ผู้รับส่วนแบ่ง = ส่วนตัว · ร้าน e-commerce = กระเป๋าร้าน · ร้านตลาดไทยพร้อม = กระเป๋าตลาด (ส่ง $walletType)
 */
class RefundLedger
{
    protected WalletService $wallets;

    protected PlatformExpenseService $expenses;

    public function __construct(?WalletService $wallets = null, ?PlatformExpenseService $expenses = null)
    {
        $this->wallets = $wallets ?? app(WalletService::class);
        $this->expenses = $expenses ?? new PlatformExpenseService;
    }

    /**
     * ฝากเงินคืนเข้ากระเป๋าผู้ใช้ (สร้างกระเป๋าให้ถ้ายังไม่มี)
     *
     * @throws RefundException WALLET_INACTIVE (กระเป๋าถูกระงับ → ไม่มีเงินขยับ)
     */
    public function creditUser(User $user, float $amount, string $description, string $refType, int $refId, array $meta = [], string $type = 'refund', string $walletType = Wallet::TYPE_PERSONAL): ?WalletTransaction
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $wallet = $this->wallets->walletOfType($user, $walletType);
        if (! $wallet->canReceiveRefund()) {
            throw RefundException::make('WALLET_INACTIVE', 'กระเป๋าเงินของผู้ซื้อถูกระงับอยู่ กรุณาปลดระงับก่อนคืนเงิน', 409);
        }

        return $this->wallets->deposit($wallet, $amount, mb_substr($description, 0, 500), $refType, $refId, $meta, $type);
    }

    /**
     * หักเงินจากกระเป๋าเท่าที่มี ส่วนที่เหลือสร้างเป็นหนี้ (WalletDebt) — แบบเดียวกับ RefundService::deductOrDebt
     *
     * @return array{deducted: float, debt_id: ?int, debt_amount: float, wallet_transaction_id: ?int}
     */
    public function deductOrDebt(
        int $userId,
        float $amount,
        string $refType,
        int $refId,
        string $walletDescription,
        string $debtSource,
        int $debtSourceId,
        string $debtReason,
        ?int $createdBy,
        array $meta = [],
        int $priority = 1,
        string $walletType = Wallet::TYPE_PERSONAL
    ): array {
        $amount = round($amount, 2);
        $result = ['deducted' => 0.0, 'debt_id' => null, 'debt_amount' => 0.0, 'wallet_transaction_id' => null];

        if ($amount <= 0) {
            return $result;
        }

        $user = User::withTrashed()->find($userId);
        $wallet = $user ? $this->wallets->walletOfType($user, $walletType) : null;
        $locked = $wallet ? Wallet::whereKey($wallet->id)->lockForUpdate()->first() : null;

        // ล็อก PIN ชั่วคราวก็หักคืนได้ (กติกาเดียวกับ RefundService::deductOrDebt)
        if ($locked && $locked->status === 'active') {
            $take = round(min(max(0.0, (float) $locked->balance), $amount), 2);

            if ($take > 0) {
                try {
                    $tx = $this->wallets->deductForService($locked, $take, mb_substr($walletDescription, 0, 500), $refType, $refId, $meta, 'fee', true);
                    $result['deducted'] = $take;
                    $result['wallet_transaction_id'] = (int) $tx->id;
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    Log::warning('Partial refund: wallet deduction failed, converting to debt', [
                        'user_id' => $userId,
                        'amount' => $take,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $remaining = round($amount - $result['deducted'], 2);
        if ($remaining > 0) {
            $debt = WalletDebt::createDebt(
                $userId,
                $remaining,
                $debtSource,
                $debtSourceId,
                mb_substr($debtReason, 0, 1000),
                $createdBy,
                $priority,
                array_merge($meta, ['partial_deducted' => $result['deducted']])
            );
            $result['debt_id'] = (int) $debt->id;
            $result['debt_amount'] = $remaining;
            $this->notifyDebtAfterCommit($userId, $debt);
        }

        return $result;
    }

    /**
     * เรียกส่วนแบ่ง GP คืนจากผู้รับ (กระเป๋าส่วนตัว · ไม่พอ = หนี้ หักจากรายได้ครั้งถัดไป)
     *
     * @param  array<string, mixed>  $ledgerOut  บันทึกบัญชีของการคืนเงินครั้งนี้ (order_refunds.ledger)
     * @return float ยอดที่หักได้จริง
     */
    public function recoverShare(int $userId, float $amount, string $refType, int $payoutId, string $debtSource, int $orderId, string $label, ?int $createdBy, array $meta, array &$ledgerOut): float
    {
        $res = $this->deductOrDebt($userId, $amount, $refType, $payoutId, "หักคืนส่วนแบ่ง GP — {$label}", $debtSource, $orderId,
            "หักคืนส่วนแบ่ง GP — {$label}", $createdBy, $meta + ['gp_split_payout_id' => $payoutId], 2);
        $ledgerOut['wallet_tx'][] = $res['wallet_transaction_id'];
        if ($res['debt_id']) {
            $ledgerOut['debts'][] = ['share' => $res['debt_id'], 'amount' => $res['debt_amount']];
        }

        return $res['deducted'];
    }

    /**
     * เงินเข้ากระเป๋าแพลตฟอร์ม (เช่น เรียกแคชแบ็ค/ค่าแนะนำคืนได้)
     */
    public function platformIn(
        PlatformWallet $wallet,
        float $amount,
        string $subType,
        string $sourceType,
        int $sourceId,
        array $meta,
        string $description,
        ?int $relatedUserId = null
    ): ?PlatformTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $tx = $wallet->addFunds($amount, $subType, $sourceType, $sourceId, $meta);
        $tx->update(['description' => mb_substr($description, 0, 255), 'related_user_id' => $relatedUserId]);

        return $tx;
    }

    /**
     * เงินออกจากกระเป๋าแพลตฟอร์ม — เงินในกระเป๋าไม่พอ = บันทึกรายจ่ายค้างจ่าย (แพลตฟอร์มรับภาระ แต่การคืนเงินไม่ล้ม)
     *
     * ใช้ PlatformExpenseService::recordPromoExpense → กันบันทึกซ้ำด้วย (กระเป๋า, sub_type, source) — source = OrderRefund#id
     *
     * @return array{tx_id: ?int, deducted: float, unfunded: float}
     */
    public function platformOut(
        PlatformWallet $wallet,
        float $amount,
        string $subType,
        string $sourceType,
        int $sourceId,
        array $meta,
        string $description,
        ?int $relatedUserId = null
    ): array {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return ['tx_id' => null, 'deducted' => 0.0, 'unfunded' => 0.0];
        }

        $tx = DB::transaction(function () use ($wallet, $amount, $subType, $sourceType, $sourceId, $meta, $description, $relatedUserId) {
            $locked = PlatformWallet::whereKey($wallet->id)->lockForUpdate()->first();

            if ($locked && round((float) $locked->balance, 4) + 0.00001 >= $amount) {
                $tx = $locked->deductFunds($amount, $subType, $sourceType, $sourceId, $meta);
                $tx->update(['description' => mb_substr($description, 0, 255), 'related_user_id' => $relatedUserId]);

                return $tx;
            }

            Log::warning('Partial refund: platform wallet short, recorded as unfunded expense', [
                'wallet' => $wallet->slug,
                'sub_type' => $subType,
                'amount' => $amount,
                'source_id' => $sourceId,
            ]);

            return PlatformTransaction::create([
                'platform_wallet_id' => $wallet->id,
                'type' => PlatformTransaction::TYPE_EXPENSE,
                'sub_type' => $subType.'_unfunded',
                'amount' => $amount,
                'balance_before' => (float) ($locked?->balance ?? 0),
                'balance_after' => (float) ($locked?->balance ?? 0),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'related_user_id' => $relatedUserId,
                'description' => mb_substr($description.' (ค้างจ่าย: เงินในกระเป๋าไม่พอ)', 0, 255),
                'metadata' => array_merge($meta, ['unfunded' => true]),
                'status' => 'pending',
            ]);
        });

        $unfunded = $tx->status === 'pending';

        return [
            'tx_id' => (int) $tx->id,
            'deducted' => $unfunded ? 0.0 : $amount,
            'unfunded' => $unfunded ? $amount : 0.0,
        ];
    }

    protected function notifyDebtAfterCommit(int $userId, WalletDebt $debt): void
    {
        $callback = function () use ($userId, $debt) {
            try {
                $user = User::find($userId);
                if ($user) {
                    app(NotificationService::class)->notifyDebtCreated($user, $debt);
                }
            } catch (\Throwable $e) {
                Log::warning('Partial refund: notify debt failed', ['debt_id' => $debt->id, 'error' => $e->getMessage()]);
            }
        };

        try {
            DB::afterCommit($callback);
        } catch (\Throwable $e) {
            $callback();
        }
    }
}
