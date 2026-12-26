<?php

namespace App\Jobs;

use App\Models\PaymentTransaction;
use App\Services\Wallet\WalletSlipAutoApprover;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * 🧾 ตรวจสลิปเติมกระเป๋าด้วย SlipOK หลังลูกค้ากดส่ง (2026-12-21)
 *
 * ส่งด้วย dispatchAfterResponse() — ตอบหน้าเว็บก่อน (ลูกค้าไปหน้าสถานะที่เช็คซ้ำทุก 5 วินาที)
 * แล้วค่อยยิง SlipOK ใน process เดิม ไม่ต้องรอ queue worker
 * ล้มกลางทาง/process ตาย = บิลค้าง pending ให้แอดมินในคิว "สลิปเติมเงินรอตรวจ" (กดตรวจซ้ำได้)
 */
class VerifyWalletTopupSlipJob
{
    use Dispatchable;

    public function __construct(public int $transactionId) {}

    public function handle(WalletSlipAutoApprover $approver): void
    {
        $transaction = PaymentTransaction::find($this->transactionId);
        if (! $transaction) {
            return;
        }

        try {
            $approver->check($transaction, 'auto');
        } catch (\Throwable $e) {
            // ห้ามทำให้หน้าเว็บ/คำขอล้ม — บิลยังรอแอดมินตามเดิม
            Log::error('VerifyWalletTopupSlipJob: ตรวจสลิปไม่สำเร็จ', [
                'transaction_id' => $transaction->transaction_id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
