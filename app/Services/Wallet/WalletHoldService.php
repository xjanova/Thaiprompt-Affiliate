<?php

namespace App\Services\Wallet;

use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;

/**
 * 🔒 ล็อกเงินในกระเป๋าไว้ก่อน แล้วค่อยตัดจริงหรือคืน (ใช้ได้ทุกเรื่อง ไม่ผูกกับงานบริการ)
 *
 * - hold()    ย้ายเงินออกจากยอดใช้ได้ทันที → ใช้ซ้ำ โอน หรือถอนไม่ได้ และแสดงแยกว่า "ล็อกไว้"
 * - capture() ตัดจริง (เงินออกจากยอดใช้ได้ไปแล้วตั้งแต่ตอนล็อก) ผู้เรียกเป็นคนบันทึกว่าเงินไปที่ไหน
 * - reopen()  ตัดไปแล้วแต่เรื่องย้อนกลับมารอใหม่ → กลับเป็นล็อก
 * - release() คืนเข้ายอดใช้ได้เต็มก้อน
 *
 * ทุกคำสั่งล็อกแถวก่อนเปลี่ยนสถานะและทำซ้ำได้ (กดพร้อมกันสองครั้ง = มีผลครั้งเดียว)
 * รายการในประวัติเป็นแถวจริงที่ทำให้ยอดรวมตรงเสมอ ป้ายของแถวเปลี่ยนตามสถานะ (WalletTransaction::holdState)
 */
class WalletHoldService
{
    public function __construct(private WalletService $wallets) {}

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws \Exception กระเป๋าใช้ไม่ได้ / เงินไม่พอ / เรื่องนี้ล็อกอยู่แล้ว
     */
    public function hold(Wallet $wallet, float $amount, string $purpose, string $referenceType, int $referenceId, string $description, array $metadata = []): WalletHold
    {
        return DB::transaction(function () use ($wallet, $amount, $purpose, $referenceType, $referenceId, $description, $metadata) {
            $transaction = $this->wallets->deductForService($wallet, $amount, $description, $referenceType, $referenceId,
                $metadata + ['hold' => WalletHold::HELD, 'hold_purpose' => $purpose]);

            return WalletHold::create([
                'wallet_id' => $transaction->wallet_id,
                'user_id' => $transaction->user_id,
                'amount' => $transaction->amount,
                'purpose' => $purpose,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'open_key' => $this->key($purpose, $referenceType, $referenceId),
                'status' => WalletHold::HELD,
                'hold_transaction_id' => $transaction->id,
            ]);
        }, TransactionGuard::ATTEMPTS);
    }

    /** ก้อนที่ยังไม่คืนของเรื่องนี้ (ล็อกอยู่หรือตัดไปแล้ว) */
    public function find(string $purpose, string $referenceType, int $referenceId): ?WalletHold
    {
        return WalletHold::where('open_key', $this->key($purpose, $referenceType, $referenceId))->first();
    }

    /** ตัดจริง → true เฉพาะครั้งที่เปลี่ยนจากล็อกเป็นตัดแล้ว */
    public function capture(WalletHold $hold): bool
    {
        return $this->move($hold, WalletHold::HELD, WalletHold::CAPTURED, ['captured_at' => now()]);
    }

    /**
     * ตัดจริงแต่คืนบางส่วนให้เจ้าของเงิน (เช่น ทีมงานตัดสินให้คืนครึ่งหนึ่ง) → true เฉพาะครั้งที่ตัดจริง
     * ผู้เรียกบันทึกเฉพาะส่วนที่เหลือ ($hold->amount - $refund) ว่าไปที่ไหน
     *
     * @throws \DomainException กระเป๋าถูกระงับ รับเงินคืนไม่ได้
     */
    public function captureWithRefund(WalletHold $hold, float $refund, string $description, string $refundReferenceType): bool
    {
        $refund = round($refund, 2);
        if ($refund < 0 || $refund >= (float) $hold->amount) {
            throw new \InvalidArgumentException('ยอดคืนบางส่วนต้องน้อยกว่ายอดที่ล็อก');
        }

        return DB::transaction(function () use ($hold, $refund, $description, $refundReferenceType) {
            if (! $this->capture($hold)) {
                return false;
            }
            if ($refund > 0) {
                $wallet = Wallet::findOrFail($hold->wallet_id);
                if (! $wallet->canReceiveRefund()) {
                    throw new \DomainException('กระเป๋าเงินถูกระงับอยู่ กรุณาติดต่อเจ้าหน้าที่เพื่อปลดระงับก่อนคืนเงิน');
                }
                $this->wallets->deposit($wallet, $refund, $description, $refundReferenceType, (int) $hold->reference_id,
                    ['hold_id' => $hold->id, 'hold_partial_refund' => true], 'refund', true);
            }

            return true;
        }, TransactionGuard::ATTEMPTS);
    }

    /** ตัดไปแล้วกลับมารอใหม่ → true เฉพาะครั้งที่เปลี่ยนจริง */
    public function reopen(WalletHold $hold): bool
    {
        return $this->move($hold, WalletHold::CAPTURED, WalletHold::HELD, ['captured_at' => null]);
    }

    /**
     * คืนเข้ายอดใช้ได้เต็มก้อน (คืนได้ทั้งตอนล็อกอยู่และหลังตัดแล้ว) · คืนไปแล้ว = null
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws \DomainException กระเป๋าถูกระงับ รับเงินคืนไม่ได้
     */
    public function release(WalletHold $hold, string $description, string $refundReferenceType, array $metadata = []): ?WalletTransaction
    {
        return DB::transaction(function () use ($hold, $description, $refundReferenceType, $metadata) {
            $locked = WalletHold::whereKey($hold->id)->lockForUpdate()->first();
            if (! $locked || $locked->isReleased()) {
                return null;
            }

            $wallet = Wallet::findOrFail($locked->wallet_id);
            if (! $wallet->canReceiveRefund()) {
                throw new \DomainException('กระเป๋าเงินถูกระงับอยู่ กรุณาติดต่อเจ้าหน้าที่เพื่อปลดระงับก่อนคืนเงิน');
            }

            $wasHeld = $locked->isHeld();
            $transaction = $this->wallets->deposit($wallet, (float) $locked->amount, $description, $refundReferenceType,
                (int) $locked->reference_id, $metadata + ['hold_id' => $locked->id, 'hold_release' => $wasHeld], 'refund', true);

            $locked->update([
                'status' => WalletHold::RELEASED,
                'open_key' => null,
                'released_at' => now(),
                'release_transaction_id' => $transaction->id,
            ]);
            $this->label($locked);
            $hold->setRawAttributes($locked->getAttributes(), true);

            return $transaction;
        }, TransactionGuard::ATTEMPTS);
    }

    private function move(WalletHold $hold, string $from, string $to, array $fields): bool
    {
        return DB::transaction(function () use ($hold, $from, $to, $fields) {
            $locked = WalletHold::whereKey($hold->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== $from) {
                return false;
            }
            $locked->update(['status' => $to] + $fields);
            $this->label($locked);
            $hold->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, TransactionGuard::ATTEMPTS);
    }

    /** ให้แถวในประวัติบอกสถานะล่าสุด (ยอดเงินของแถวไม่เปลี่ยน) */
    private function label(WalletHold $hold): void
    {
        $transaction = $hold->transaction()->first();
        $transaction?->update(['metadata' => array_merge((array) $transaction->metadata, ['hold' => $hold->status])]);
    }

    private function key(string $purpose, string $referenceType, int $referenceId): string
    {
        return "{$purpose}:{$referenceType}:{$referenceId}";
    }
}
