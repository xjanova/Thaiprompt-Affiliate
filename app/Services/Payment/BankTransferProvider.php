<?php

namespace App\Services\Payment;

use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Bank Transfer Payment Provider
 *
 * รองรับการโอนเงินผ่านธนาคารและอัพโหลดสลิปยืนยัน
 */
class BankTransferProvider implements PaymentProviderInterface
{
    protected $gateway;

    public function __construct()
    {
        try {
            $this->gateway = PaymentGateway::findByCode('bank_transfer');
        } catch (\Exception $e) {
            // ⚠️ ถ้า database ไม่พร้อมใช้งาน ให้ข้ามการโหลด config
            Log::debug('BankTransferProvider: Cannot load gateway config - '.$e->getMessage());
            $this->gateway = null;
        }
    }

    /**
     * Validate bank transfer payment
     *
     * @throws Exception
     */
    public function validate(PaymentTransaction $transaction, array $data): bool
    {
        // ตรวจสอบจำนวนเงิน
        if ($transaction->amount <= 0) {
            throw new Exception('Invalid payment amount');
        }

        // 🏦 (2026-12-21) ยังไม่ได้ตั้งบัญชีรับโอนของบริษัท → ห้ามสร้างบิลให้ลูกค้าโอน (เดิมโชว์ "ไม่ได้ระบุเลขบัญชี")
        if (! app(CompanyBankAccount::class)->isConfigured()) {
            throw new Exception('ช่องทางโอนผ่านธนาคารยังไม่พร้อมให้บริการ — กรุณาใช้พร้อมเพย์');
        }

        // ตรวจสอบ limits ถ้ามี gateway config
        [$minDeposit, $maxDeposit] = $this->amountLimits();
        $amount = $transaction->billAmount();

        if ($minDeposit !== null && $amount < $minDeposit) {
            throw new Exception("จำนวนเงินขั้นต่ำคือ {$minDeposit} บาท");
        }

        if ($maxDeposit !== null && $amount > $maxDeposit) {
            throw new Exception("จำนวนเงินสูงสุดคือ {$maxDeposit} บาท");
        }

        return true;
    }

    /**
     * ยอดต่ำสุด/สูงสุดต่อบิล (null = ไม่จำกัด) — หน้าสั่งซื้อใช้ตรวจก่อนสร้างออเดอร์
     *
     * @return array{0: float|int|null, 1: float|int|null}
     */
    public function amountLimits(): array
    {
        if (! $this->gateway) {
            return [null, null];
        }

        $limits = $this->gateway->limits ?? [];

        return [$limits['min_deposit'] ?? 100, $limits['max_deposit'] ?? 500000];
    }

    /**
     * Process bank transfer payment
     */
    public function process(PaymentTransaction $transaction, array $data): array
    {
        // 🏦 (2026-12-21) บัญชีรับโอนมาจากที่เดียวกับหน้าเว็บ (CompanyBankAccount)
        //    เดิมอ่าน credentials ของเกตเวย์อย่างเดียว + ใส่ "ไม่ได้ระบุเลขบัญชี" ให้ลูกค้าเห็นเมื่อยังไม่ตั้งค่า
        $account = app(CompanyBankAccount::class)->resolve();
        if (! $account) {
            throw new Exception('ช่องทางโอนผ่านธนาคารยังไม่พร้อมให้บริการ — กรุณาใช้พร้อมเพย์');
        }
        $bankName = $account['bank_name'];
        $bankCode = $account['bank_code'] ?? '';
        $accountNumber = $account['account_number'];
        $accountName = $account['account_name'];
        $branch = $account['branch'] ?? '';

        // สร้าง reference number
        $refNo = 'BT-'.strtoupper(substr($transaction->transaction_id, -8));

        Log::info('Bank transfer payment initiated', [
            'transaction_id' => $transaction->transaction_id,
            'amount' => $transaction->amount,
            'ref_no' => $refNo,
        ]);

        return [
            'status' => 'processing',
            'gateway' => 'bank_transfer',
            'ref_no' => $refNo,
            'response' => [
                'bank_name' => $bankName,
                'bank_code' => $bankCode,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'branch' => $branch,
                'amount' => $transaction->amount,
                'ref_no' => $refNo,
                'instructions' => $this->gateway?->instructions ?? 'โอนเงินไปยังบัญชีด้านบนและอัพโหลดสลิปเพื่อยืนยัน',
            ],
        ];
    }

    /**
     * Verify bank transfer payment (admin approval)
     */
    public function verify(PaymentTransaction $transaction, array $data): bool
    {
        // Bank transfer ต้องผ่านการอนุมัติจาก admin
        if (isset($data['status']) && in_array($data['status'], ['success', 'approved'])) {
            // ตรวจสอบว่ามี slip หรือหลักฐานการโอน
            if (isset($data['slip_verified']) && $data['slip_verified'] === true) {
                return true;
            }

            // ถ้า admin อนุมัติโดยตรง
            if (isset($data['approved_by'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refund bank transfer payment
     */
    public function refund(PaymentTransaction $transaction, float $amount): array
    {
        // Bank transfer refund ต้องดำเนินการ manual โดย admin
        Log::info('Bank transfer refund requested', [
            'transaction_id' => $transaction->transaction_id,
            'amount' => $amount,
        ]);

        return [
            'status' => 'pending',
            'refund_amount' => $amount,
            'message' => 'Refund request submitted. Admin will process manually.',
            'refunded_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Get bank account information for display
     */
    public function getBankAccountInfo(): array
    {
        $account = app(CompanyBankAccount::class)->resolve();
        if (! $account) {
            return [];
        }

        return [
            'bank_name' => $account['bank_name'],
            'bank_code' => $account['bank_code'],
            'account_number' => $account['account_number'],
            'account_name' => $account['account_name'],
            'branch' => $account['branch'],
        ];
    }
}
