<?php

namespace App\Services\Crypto;

use App\Models\CryptoAddress;
use App\Models\CryptoWithdrawalRequest;
use App\Models\User;
use App\Support\SafeLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * อนุมัติ ส่ง และปิดคำขอถอนคริปโต
 *
 * กติกาเงิน:
 *   - ยอดที่หักจากกระเป๋าไปกันไว้ เก็บที่ `locked_amount` ของคำขอเอง คืนหรือตัดจ่ายแล้วเป็น 0 จึงคืนซ้ำไม่ได้และไม่ติดลบ
 *   - ทุกการเปลี่ยนสถานะล็อกแถวคำขอแล้วอ่านสถานะใหม่ ไม่เชื่อโมเดลที่ผู้เรียกถือมา
 *   - คืนยอดหลังเริ่มส่งได้เฉพาะเมื่อรู้แน่ว่าเหรียญไม่ได้ออกไป นอกนั้นพักที่ send_review ให้คนตรวจ
 */
class WithdrawalProcessingService
{
    /** ส่งนานเกินนี้ถือว่า worker ตายกลางทาง */
    protected const SEND_STUCK_MINUTES = 15;

    protected BlockchainTransactionService $blockchainService;

    protected CryptoWalletService $walletService;

    public function __construct(
        BlockchainTransactionService $blockchainService,
        CryptoWalletService $walletService
    ) {
        $this->blockchainService = $blockchainService;
        $this->walletService = $walletService;
    }

    /**
     * Process pending withdrawal requests
     */
    public function processPendingWithdrawals(): array
    {
        $results = [
            'processed' => 0,
            'approved' => 0,
            'rejected' => 0,
            'sent' => 0,
            'errors' => 0,
        ];

        $this->flagStuckSends();

        // Get pending withdrawal requests
        $withdrawals = CryptoWithdrawalRequest::where('status', 'pending')
            ->with(['user', 'cryptoWallet', 'currency'])
            ->orderBy('created_at', 'asc')
            ->limit(50) // Process in batches
            ->get();

        foreach ($withdrawals as $withdrawal) {
            $results['processed']++;

            try {
                // Auto-approve or send for manual review based on risk
                if ($this->shouldAutoApprove($withdrawal)) {
                    if ($this->approveWithdrawal($withdrawal)) {
                        $results['approved']++;

                        // Execute withdrawal
                        if ($this->executeWithdrawal($withdrawal)) {
                            $results['sent']++;
                        }
                    }
                } else {
                    // ส่งให้แอดมินตรวจ เฉพาะเมื่อยังรออยู่จริง (ผู้ใช้อาจเพิ่งยกเลิก)
                    CryptoWithdrawalRequest::whereKey($withdrawal->id)->where('status', 'pending')->update([
                        'status' => 'reviewing',
                        'admin_note' => 'Flagged for manual review due to risk score: '.$withdrawal->risk_score,
                    ]);
                }

            } catch (\Throwable $e) {
                $results['errors']++;
                Log::error('Withdrawal processing failed', [
                    'withdrawal_id' => $withdrawal->id,
                    'error' => SafeLog::exceptionMessage($e),
                ]);

                // เฉพาะรายการที่ยังไม่ถูกหักยอด — ห้ามทับสถานะที่ worker อื่นอนุมัติหรือกำลังส่งอยู่
                CryptoWithdrawalRequest::whereKey($withdrawal->id)->where('status', 'pending')->update([
                    'status' => 'failed',
                    'error_message' => SafeLog::exceptionMessage($e),
                    'failed_at' => now(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Determine if withdrawal should be auto-approved
     */
    protected function shouldAutoApprove(CryptoWithdrawalRequest $withdrawal): bool
    {
        // Check risk score
        if ($withdrawal->risk_score > 70) {
            return false; // High risk - needs manual review
        }

        // Check amount limits
        $maxAutoApprove = config('crypto.max_auto_approve_amount', 100000); // 100k THB
        if ($withdrawal->amount_thb > $maxAutoApprove) {
            return false; // Large amount - needs manual review
        }

        // Check user verification status
        if (! $withdrawal->user->isKycVerified()) {
            return false; // Unverified user - needs manual review
        }

        // Check for recent suspicious activity
        if ($this->hasRecentSuspiciousActivity($withdrawal->user)) {
            return false;
        }

        return true;
    }

    /**
     * Check for suspicious activity
     */
    protected function hasRecentSuspiciousActivity($user): bool
    {
        // Check for multiple failed withdrawal attempts
        $recentFailures = CryptoWithdrawalRequest::where('user_id', $user->id)
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        if ($recentFailures >= 3) {
            return true;
        }

        // Check for rapid withdrawal requests
        $recentRequests = CryptoWithdrawalRequest::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHours(1))
            ->count();

        if ($recentRequests >= 5) {
            return true;
        }

        return false;
    }

    /**
     * อนุมัติคำขอ: หักยอดจากกระเป๋ามากันไว้ในคำขอ
     *
     * @return bool false = ยอดไม่พอ (คำขอเป็น failed และไม่มีการหักยอด)
     *
     * @throws \RuntimeException คำขอถูกดำเนินการไปแล้ว
     */
    public function approveWithdrawal(CryptoWithdrawalRequest $withdrawal): bool
    {
        return DB::transaction(function () use ($withdrawal) {
            $row = $this->lockRequest($withdrawal);
            $this->assertStatus($row, ['pending', 'reviewing'], 'อนุมัติไม่ได้ เพราะสถานะคำขอเปลี่ยนไปแล้ว');

            $total = bcadd((string) $row->amount, (string) $row->total_fee, 18);
            if (bccomp((string) $row->amount, '0', 18) <= 0 || bccomp($total, '0', 18) <= 0) {
                throw new \RuntimeException('อนุมัติไม่ได้ เพราะจำนวนที่ถอนไม่ถูกต้อง');
            }

            // เหรียญออกได้จากที่อยู่เดียวต่อธุรกรรม จึงต้องมีแถวเดียวที่ยอดพอ
            $address = CryptoAddress::where('crypto_wallet_id', $row->crypto_wallet_id)
                ->where('crypto_currency_id', $row->crypto_currency_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->first(fn (CryptoAddress $a) => bccomp((string) $a->balance, $total, 18) >= 0);

            if (! $address) {
                $this->save($withdrawal, $row, [
                    'status' => 'failed',
                    'error_message' => 'Insufficient balance',
                    'failed_at' => now(),
                ]);

                return false;
            }

            $address->decrement('balance', $total);

            $this->save($withdrawal, $row, [
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => auth()->id(), // null = ระบบอนุมัติอัตโนมัติ
                'locked_amount' => $total,
                'locked_address_id' => $address->id,
            ]);

            Log::info('Withdrawal approved', [
                'withdrawal_id' => $row->id,
                'amount' => $row->amount,
                'crypto_currency_id' => $row->crypto_currency_id,
            ]);

            return true;
        });
    }

    /**
     * ส่งคำขอที่อนุมัติแล้วขึ้นบล็อกเชน
     *
     * คืน true เฉพาะเมื่อส่งแล้วและบันทึกครบ ถ้าได้ false ให้ดู `$withdrawal->status`:
     *   - failed       ยังไม่ได้ส่ง คืนยอดให้ผู้ใช้แล้ว
     *   - send_review  ส่งแล้วหรืออาจส่งแล้ว ยอดยังกันไว้ รอคนตรวจ
     *   - อื่น ๆ        คำขอนี้ไม่ได้อยู่ในสถานะที่ส่งได้ (มีคนอื่นทำอยู่หรือทำไปแล้ว)
     */
    public function executeWithdrawal(CryptoWithdrawalRequest $withdrawal): bool
    {
        // 1) จองสิทธิ์ส่งแล้ว commit ก่อน — ระหว่างเรียกบล็อกเชนไม่มี transaction ฐานข้อมูลค้าง
        if (! $this->claimForSending($withdrawal)) {
            Log::warning('Withdrawal send skipped: not in approved status', [
                'withdrawal_id' => $withdrawal->id,
                'status' => $withdrawal->status,
            ]);

            return false;
        }

        // 2) ส่ง
        $txHash = null;
        $notSent = false;

        try {
            $wallet = $withdrawal->cryptoWallet;
            $currency = $withdrawal->currency;

            if (! $wallet || ! $currency) {
                $notSent = true;
                $error = 'Wallet or currency not found';
            } else {
                $result = $this->blockchainService->sendTransaction(
                    $wallet,
                    $withdrawal->to_address,
                    (float) $withdrawal->amount,
                    $currency,
                    $withdrawal->network
                );

                $txHash = ($result['tx_hash'] ?? null) ?: null;
                $error = (string) ($result['error'] ?? 'Transaction failed');
                // ต้องบอกมาชัดเจนว่ายังไม่ส่งเท่านั้น คีย์หายหรือค่าแปลก = ไม่แน่ใจ
                $notSent = $txHash === null
                    && empty($result['success'])
                    && ($result['broadcast'] ?? null) === BlockchainTransactionService::BROADCAST_NOT_SENT;
            }
        } catch (\Throwable $e) {
            // หลุดออกมาจากขั้นส่ง (timeout ฯลฯ) = ไม่รู้ว่าเหรียญออกไปหรือยัง
            $error = SafeLog::exceptionMessage($e);
        }

        // 3) บันทึกผล
        if ($txHash !== null) {
            return $this->recordSent($withdrawal, $txHash);
        }

        if ($notSent) {
            $this->refundUnsent($withdrawal, $error);
        } else {
            $this->markForSendReview($withdrawal, $error);
        }

        return false;
    }

    /**
     * จองสิทธิ์ส่ง: approved → sending ภายใต้ล็อกแถว ผู้ที่มาทีหลังจะได้ false
     */
    protected function claimForSending(CryptoWithdrawalRequest $withdrawal): bool
    {
        return DB::transaction(function () use ($withdrawal) {
            $row = $this->lockRequest($withdrawal);

            // ไม่มียอดกันไว้ = ไม่เคยหักเงินผู้ใช้ ห้ามส่ง
            $claimable = $row->status === 'approved' && bccomp((string) $row->locked_amount, '0', 18) > 0;

            $this->save($withdrawal, $row, $claimable ? [
                'status' => CryptoWithdrawalRequest::STATUS_SENDING,
                'send_started_at' => now(),
            ] : []);

            return $claimable;
        });
    }

    /**
     * เหรียญออกไปแล้ว: เก็บ tx_hash ให้ได้ก่อนอย่างอื่น และไม่คืนยอดไม่ว่ากรณีใด
     *
     * ยอดที่กันไว้ยังอยู่จนกว่าเชนจะยืนยัน (updateWithdrawalConfirmations เป็นคนตัดจ่ายหรือคืน)
     */
    protected function recordSent(CryptoWithdrawalRequest $withdrawal, string $txHash): bool
    {
        try {
            DB::transaction(function () use ($withdrawal, $txHash) {
                $row = $this->lockRequest($withdrawal);
                $this->assertStatus($row, [CryptoWithdrawalRequest::STATUS_SENDING, CryptoWithdrawalRequest::STATUS_SEND_REVIEW], 'สถานะคำขอเปลี่ยนระหว่างส่ง');

                $this->save($withdrawal, $row, [
                    'status' => 'processing',
                    'tx_hash' => $txHash,
                    'processed_at' => now(),
                    'error_message' => null,
                ]);
            });
        } catch (\Throwable $e) {
            // log ก่อนเสมอ: ถ้าฐานข้อมูลล่มทั้งตัว บรรทัดนี้คือที่เดียวที่มี tx_hash
            Log::critical('Crypto withdrawal SENT but not recorded', [
                'withdrawal_id' => $withdrawal->id,
                'tx_hash' => $txHash,
                'error' => SafeLog::exceptionMessage($e),
            ]);
            $this->markForSendReview($withdrawal, 'Sent but not recorded: '.SafeLog::exceptionMessage($e), $txHash);

            return false;
        }

        Log::info('Withdrawal executed', [
            'withdrawal_id' => $withdrawal->id,
            'tx_hash' => $txHash,
        ]);

        $this->notifyUserOfWithdrawal($withdrawal);

        return true;
    }

    /**
     * รู้แน่ว่ายังไม่ได้ส่ง: คืนยอดแล้วปิดคำขอเป็น failed ใน transaction เดียว
     */
    protected function refundUnsent(CryptoWithdrawalRequest $withdrawal, string $error): void
    {
        Log::error('Withdrawal execution failed before broadcast', [
            'withdrawal_id' => $withdrawal->id,
            'error' => $error,
        ]);

        try {
            DB::transaction(function () use ($withdrawal, $error) {
                $row = $this->lockRequest($withdrawal);
                $this->assertStatus($row, [CryptoWithdrawalRequest::STATUS_SENDING, CryptoWithdrawalRequest::STATUS_SEND_REVIEW], 'สถานะคำขอเปลี่ยนระหว่างส่ง');

                $this->unlockWithdrawalBalance($row);
                $this->save($withdrawal, $row, [
                    'status' => 'failed',
                    'error_message' => $error,
                    'failed_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            $this->markForSendReview($withdrawal, 'Not sent, refund failed: '.SafeLog::exceptionMessage($e));
        }
    }

    /**
     * พักคำขอให้คนตรวจบนเชน ยอดยังกันไว้
     *
     * ใช้คำสั่งเดียวตรงถึงตาราง ไม่ผ่าน event ของโมเดล เพราะมักถูกเรียกหลังการบันทึกปกติล้ม
     * ถ้าบันทึกไม่ได้อีก แถวจะค้างที่ sending ซึ่งส่งซ้ำ/คืนยอดไม่ได้เหมือนกัน แล้ว flagStuckSends มาเก็บทีหลัง
     */
    protected function markForSendReview(CryptoWithdrawalRequest $withdrawal, string $error, ?string $txHash = null): void
    {
        Log::critical('Crypto withdrawal needs manual review', [
            'withdrawal_id' => $withdrawal->id,
            'tx_hash' => $txHash,
            'error' => $error,
        ]);

        $values = ['status' => CryptoWithdrawalRequest::STATUS_SEND_REVIEW, 'error_message' => $error];
        if ($txHash !== null) {
            $values += ['tx_hash' => $txHash, 'processed_at' => now()];
        }

        try {
            $updated = DB::table('crypto_withdrawal_requests')
                ->where('id', $withdrawal->id)
                ->whereIn('status', [CryptoWithdrawalRequest::STATUS_SENDING, CryptoWithdrawalRequest::STATUS_SEND_REVIEW])
                ->update($values + ['updated_at' => now()]);

            if ($updated > 0) {
                $withdrawal->forceFill($values)->syncOriginal();
            }
        } catch (\Throwable $e) {
            Log::critical('Crypto withdrawal review flag not saved', [
                'withdrawal_id' => $withdrawal->id,
                'tx_hash' => $txHash,
                'error' => SafeLog::exceptionMessage($e),
            ]);
        }
    }

    /**
     * worker ตายระหว่างส่ง (แถวค้างที่ sending) → ให้คนตรวจ ไม่ส่งซ้ำและไม่คืนยอดเอง
     */
    protected function flagStuckSends(): void
    {
        $stuck = CryptoWithdrawalRequest::where('status', CryptoWithdrawalRequest::STATUS_SENDING)
            ->where('send_started_at', '<', now()->subMinutes(self::SEND_STUCK_MINUTES))
            ->get();

        foreach ($stuck as $withdrawal) {
            $this->markForSendReview($withdrawal, 'Send started but no result was recorded');
        }
    }

    /**
     * แอดมินปิดคำขอที่ค้างตรวจ หลังตรวจบนบล็อกเชนด้วยตัวเองแล้ว
     *
     * @param  bool  $sent  true = ธุรกรรมสำเร็จบนเชน (ตัดยอดที่กันไว้ ไม่คืน) · false = เหรียญไม่ได้ออก (คืนยอดที่กันไว้)
     * @param  string  $note  หลักฐานที่ตรวจพบ เก็บไว้กับคำขอพร้อมชื่อผู้ปิดและเวลา
     * @param  string|null  $txHash  ต้องใส่เมื่อ $sent และระบบยังไม่มี tx hash (ค่าที่ระบบเก็บไว้แล้วจะไม่ถูกแทน)
     *
     * @throws \RuntimeException ปิดไม่ได้ (ข้อความไทย แสดงให้แอดมินได้)
     */
    public function resolveSendReview(CryptoWithdrawalRequest $withdrawal, bool $sent, User $admin, string $note, ?string $txHash = null): void
    {
        DB::transaction(function () use ($withdrawal, $sent, $admin, $note, $txHash) {
            $row = $this->lockRequest($withdrawal);
            $this->assertStatus($row, [CryptoWithdrawalRequest::STATUS_SEND_REVIEW], 'ปิดรายการไม่ได้ เพราะสถานะคำขอเปลี่ยนไปแล้ว');

            // แยกหน้าที่เหมือนถอนเงินบาท: ห้ามตัดสินเงินของตัวเอง
            if ((int) $row->user_id === (int) $admin->id) {
                throw new \RuntimeException('ห้ามปิดคำขอถอนของตัวเอง');
            }

            if ($sent) {
                $hash = $row->tx_hash ?: strtolower(trim((string) $txHash));
                if ($hash === '') {
                    throw new \RuntimeException('ต้องใส่ tx hash ของธุรกรรมที่ส่งสำเร็จ');
                }
                // เทียบทั้งแบบมีและไม่มี 0x เพราะเป็นธุรกรรมเดียวกัน
                $bare = preg_replace('/^0x/i', '', $hash);
                if (CryptoWithdrawalRequest::withTrashed()->whereIn('tx_hash', [$bare, '0x'.$bare])->whereKeyNot($row->id)->exists()) {
                    throw new \RuntimeException('tx hash นี้เป็นของคำขออื่นแล้ว กรุณาตรวจอีกครั้ง');
                }

                $values = [
                    'status' => 'completed',
                    'tx_hash' => $hash,
                    'locked_amount' => '0',
                    'processed_at' => $row->processed_at ?? now(),
                    'completed_at' => now(),
                ];
            } else {
                $this->unlockWithdrawalBalance($row);
                $values = ['status' => 'failed', 'failed_at' => now()];
            }

            $this->save($withdrawal, $row, $values + [
                'metadata' => array_merge($row->metadata ?? [], ['send_review' => [
                    'result' => $sent ? 'sent' : 'not_sent',
                    'note' => $note,
                    'admin_id' => $admin->id,
                    'admin_name' => $admin->name,
                    'at' => now()->toDateTimeString(),
                ]]),
            ]);
        });

        Log::warning('Crypto withdrawal send review closed', [
            'withdrawal_id' => $withdrawal->id,
            'result' => $sent ? 'sent' : 'not_sent',
            'tx_hash' => $withdrawal->tx_hash,
            'admin_id' => $admin->id,
        ]);
    }

    /**
     * ปฏิเสธคำขอที่ยังไม่ได้เริ่มส่ง และคืนยอดถ้าเคยกันไว้
     *
     * @throws \RuntimeException คำขอเริ่มส่งหรือปิดไปแล้ว
     */
    public function rejectWithdrawal(CryptoWithdrawalRequest $withdrawal, string $reason): bool
    {
        DB::transaction(function () use ($withdrawal, $reason) {
            $row = $this->lockRequest($withdrawal);
            $this->assertStatus($row, ['pending', 'verifying', 'reviewing', 'approved'], 'ไม่สามารถปฏิเสธคำขอนี้ได้ เพราะสถานะเปลี่ยนไปแล้ว');

            $this->unlockWithdrawalBalance($row);
            $this->save($withdrawal, $row, [
                'status' => 'rejected',
                'rejected_at' => now(),
                'rejected_by' => auth()->id(),
                'rejection_reason' => $reason,
            ]);
        });

        // แจ้งหลัง commit — ถ้า transaction ถูกย้อน ผู้ใช้ต้องไม่ได้ข้อความว่าถูกปฏิเสธ
        $this->notifyUserOfRejection($withdrawal, $reason);

        Log::info('Withdrawal rejected', [
            'withdrawal_id' => $withdrawal->id,
            'reason' => $reason,
        ]);

        return true;
    }

    /**
     * คืนยอดที่กันไว้เข้ากระเป๋า — ต้องเรียกใน transaction และ $row ต้องล็อกแถวอยู่
     *
     * คืนเท่ากับ locked_amount แล้วตั้งเป็น 0 เรียกซ้ำจึงไม่คืนเพิ่ม
     */
    protected function unlockWithdrawalBalance(CryptoWithdrawalRequest $row): void
    {
        $held = (string) $row->locked_amount;
        if (bccomp($held, '0', 18) <= 0) {
            return;
        }

        // withTrashed: ผู้ใช้ลบกระเป๋าที่ยอดเหลือ 0 ได้ทั้งที่ยังมีคำขอค้าง ยอดต้องกลับแถวเดิม
        $address = CryptoAddress::withTrashed()->whereKey($row->locked_address_id)->lockForUpdate()->first();
        if (! $address) {
            throw new \RuntimeException('ไม่พบกระเป๋าที่หักยอดไว้ จึงยังคืนยอดไม่ได้');
        }

        $address->increment('balance', $held);
        $row->forceFill(['locked_amount' => '0'])->save();
    }

    /**
     * ล็อกแถวคำขอแล้วอ่านค่าล่าสุด
     */
    protected function lockRequest(CryptoWithdrawalRequest $withdrawal): CryptoWithdrawalRequest
    {
        return CryptoWithdrawalRequest::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  string[]  $allowed
     */
    protected function assertStatus(CryptoWithdrawalRequest $row, array $allowed, string $message): void
    {
        if (! in_array($row->status, $allowed, true)) {
            throw new \RuntimeException($message);
        }
    }

    /**
     * บันทึกแถวที่ล็อกไว้ แล้วให้โมเดลของผู้เรียกเห็นค่าเดียวกัน
     */
    protected function save(CryptoWithdrawalRequest $withdrawal, CryptoWithdrawalRequest $row, array $values): void
    {
        $row->forceFill($values)->save();
        $withdrawal->setRawAttributes($row->getAttributes(), true);
    }

    /**
     * Update withdrawal confirmations
     */
    public function updateWithdrawalConfirmations(): array
    {
        $results = [
            'checked' => 0,
            'confirmed' => 0,
            'failed' => 0,
        ];

        $processingWithdrawals = CryptoWithdrawalRequest::where('status', 'processing')
            ->whereNotNull('tx_hash')
            ->with(['currency'])
            ->get();

        foreach ($processingWithdrawals as $withdrawal) {
            $results['checked']++;

            try {
                $status = $this->blockchainService->checkTransactionStatus(
                    $withdrawal->tx_hash,
                    $withdrawal->currency->network
                );

                if ($status['status'] === 'confirmed') {
                    // เชนยืนยันแล้ว ยอดที่กันไว้ถือว่าจ่ายออกไป
                    if ($this->settleProcessing($withdrawal, 'completed', ['locked_amount' => '0', 'completed_at' => now()])) {
                        $results['confirmed']++;

                        Log::info('Withdrawal confirmed', [
                            'withdrawal_id' => $withdrawal->id,
                            'tx_hash' => $withdrawal->tx_hash,
                        ]);
                    }

                } elseif ($status['status'] === 'failed') {
                    // ธุรกรรมถูกบันทึกบนเชนแต่ล้มเหลว เหรียญไม่ได้ออก คืนยอดได้
                    if ($this->settleProcessing($withdrawal, 'failed', [
                        'error_message' => 'Transaction failed on blockchain',
                        'failed_at' => now(),
                    ])) {
                        $results['failed']++;
                    }
                }

            } catch (\Throwable $e) {
                Log::error('Failed to update withdrawal confirmation', [
                    'withdrawal_id' => $withdrawal->id,
                    'error' => SafeLog::exceptionMessage($e),
                ]);
            }
        }

        return $results;
    }

    /**
     * ปิดคำขอที่รอเชนยืนยัน ครั้งเดียว — cron ซ้อนกันสองตัว ตัวหลังได้ false
     */
    protected function settleProcessing(CryptoWithdrawalRequest $withdrawal, string $status, array $values): bool
    {
        return DB::transaction(function () use ($withdrawal, $status, $values) {
            $row = $this->lockRequest($withdrawal);
            if ($row->status !== 'processing') {
                return false;
            }

            if ($status === 'failed') {
                $this->unlockWithdrawalBalance($row);
            }

            $this->save($withdrawal, $row, ['status' => $status] + $values);

            return true;
        });
    }

    /**
     * Notify user of withdrawal
     */
    protected function notifyUserOfWithdrawal(CryptoWithdrawalRequest $withdrawal): void
    {
        try {
            $withdrawal->user->notify(
                new \App\Notifications\CryptoWithdrawalProcessed($withdrawal)
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to send withdrawal notification', [
                'withdrawal_id' => $withdrawal->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Notify user of rejection
     */
    protected function notifyUserOfRejection(CryptoWithdrawalRequest $withdrawal, string $reason): void
    {
        try {
            $withdrawal->user->notify(
                new \App\Notifications\CryptoWithdrawalRejected($withdrawal, $reason)
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to send rejection notification', [
                'withdrawal_id' => $withdrawal->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ยกเลิกคำขอที่ยังไม่ได้เริ่มส่ง และคืนยอดถ้าเคยกันไว้
     *
     * @param  string[]  $allowed  สถานะที่ยอมให้ยกเลิก (ผู้ใช้ยกเลิกเองได้เฉพาะ pending)
     *
     * @throws \RuntimeException คำขอถูกดำเนินการไปแล้ว
     */
    public function cancelWithdrawal(CryptoWithdrawalRequest $withdrawal, array $allowed = ['pending', 'approved']): bool
    {
        DB::transaction(function () use ($withdrawal, $allowed) {
            $row = $this->lockRequest($withdrawal);
            $this->assertStatus($row, $allowed, 'ไม่สามารถยกเลิกได้ เนื่องจากคำขอถูกดำเนินการแล้ว');

            $this->unlockWithdrawalBalance($row);
            $this->save($withdrawal, $row, ['status' => 'cancelled']);
        });

        Log::info('Withdrawal cancelled', [
            'withdrawal_id' => $withdrawal->id,
        ]);

        return true;
    }

    /**
     * Get withdrawal statistics
     */
    public function getWithdrawalStats(): array
    {
        return [
            'pending' => CryptoWithdrawalRequest::where('status', 'pending')->count(),
            'reviewing' => CryptoWithdrawalRequest::where('status', 'reviewing')->count(),
            'approved' => CryptoWithdrawalRequest::where('status', 'approved')->count(),
            'processing' => CryptoWithdrawalRequest::where('status', 'processing')->count(),
            'send_review' => CryptoWithdrawalRequest::where('status', CryptoWithdrawalRequest::STATUS_SEND_REVIEW)->count(),
            'completed_24h' => CryptoWithdrawalRequest::where('status', 'completed')
                ->where('completed_at', '>=', now()->subHours(24))
                ->count(),
            'failed_24h' => CryptoWithdrawalRequest::where('status', 'failed')
                ->where('updated_at', '>=', now()->subHours(24))
                ->count(),
        ];
    }
}
