<?php

namespace App\Services\Payout;

use App\Jobs\ProcessWithdrawalPayoutJob;
use App\Models\BankPayoutSetting;
use App\Models\User;
use App\Models\WithdrawalPayout;
use App\Models\WithdrawalRequest;
use App\Services\NotificationService;
use App\Services\Wallet\WalletFeeLedger;
use App\Services\WalletService;
use App\Support\ThaiBankCodes;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 🏦 โอนเงินถอนออกจากบัญชีบริษัทผ่าน SCB API (2026-12-21)
 *
 * กติกาเงิน (ห้ามโอนซ้ำ ห้ามคืนเงินซ้ำ):
 *   - เงินถูกกันจากกระเป๋าตั้งแต่ยื่นคำขอ — ที่นี่แค่ "ส่งเงินจริง" ให้คำขอที่อนุมัติแล้ว
 *   - คำขอ 1 รายการมีการโอนที่ยังไม่ล้มได้ครั้งละ 1 แถว (withdrawal_payouts.active_withdrawal_id unique)
 *   - initiate ล้ม = ธนาคารยังไม่ตัดเงิน → failed สั่งใหม่ได้
 *   - confirm ไม่ได้คำตอบชัด = "ไม่รู้ผล" → ห้ามยิงซ้ำ ถาม inquiry จนได้สถานะสุดท้าย (SCB: ภายใน 45 นาที)
 *   - ระหว่างโอน/หลังโอนสำเร็จ ห้ามตีกลับ (คืนเงิน) หรือปิดรายการด้วยสลิป — WithdrawalService ตรวจ blocksWithdrawal()
 *   - (2026-12-22) "โอนไม่สำเร็จ" จาก inquiry เชื่อได้หลังครบ 45 นาทีและเป็นรหัสที่ปฏิเสธชัดเจนเท่านั้น — นอกนั้นรอคนตรวจรายการเดินบัญชี
 *   - (2026-12-22) Sandbox = ทดสอบล้วน: ไม่ปิดคำขอถอนจริง ไม่ล็อกคำขอ ไม่แจ้งสมาชิก
 */
class WithdrawalPayoutService
{
    /** initiate แล้วยังไม่ confirm เกินนี้ = ธนาคารไม่รับ confirm แล้ว (SCB: confirm ต้องภายใน 10 นาที) */
    public const UNCONFIRMED_GIVE_UP_MINUTES = 15;

    /** รอผลเกินนี้ แจ้งแอดมินให้ตรวจกับธนาคาร และเปิดให้ปิดผลเองได้ */
    public const STUCK_MINUTES = 60;

    /** SCB: สถานะเป็นที่สิ้นสุดหลังครบ 45 นาที — ก่อนนั้น CONFIRM_FAILED ยังเปลี่ยนเป็นสำเร็จได้ */
    public const BANK_FINAL_MINUTES = 45;

    /**
     * รหัส CONFIRM_FAILED ที่ธนาคาร "ปฏิเสธรายการชัดเจน" (เงินไม่ออก) ตามตาราง Inquiry Response Code ของ SCB
     *
     * รหัสที่ไม่อยู่ในนี้ เช่น 000 (success) · 020 (รายการซ้ำ) · 040/041 (timeout) · 111 · 999 · 9xxx
     * แปลว่า "ระบบไม่แน่ใจ" — ห้ามปลดล็อกให้โอนใหม่เอง ต้องให้แอดมินตรวจรายการเดินบัญชีก่อน
     */
    public const DEFINITE_FAILURE_CODES = [
        '112', // รายการไม่ถูกต้อง
        '113', // ยอดเงินไม่ถูกต้อง
        '114', // ฝากผ่านช่องทางนี้ไม่ได้
        '117', // ช่องทางไม่ถูกต้อง
        '125', // ธนาคารปลายทางไม่ถูกต้อง
        '137', // ธนาคารไม่รองรับบริการนี้
        '152', // ข้อมูล AMLO ไม่ครบ
        '165', // เกินวงเงิน/จำนวนรายการ
        '171', // ไม่รองรับรายการนี้
        '176', // เลขบัญชีปลายทางไม่ถูกต้อง
        '182', // ไม่พบบัญชี
        '189', // รายการถูกยกเลิก
        '195', // ปลายทางทำรายการไม่ได้
        '270', // บัญชีผู้รับไม่ใช้งาน
        '330', // บัญชีผู้จ่ายไม่ใช้งาน
        '340', // เงินในบัญชีบริษัทไม่พอ
        '410', // ยืนยันช้าเกินไป
        '460', // ยืนยันตัวตนไม่ผ่าน
        '901', // บัญชีต้นทาง/ปลายทางไม่ถูกต้อง
        '902', // บัญชีถูกอายัด
        '906', // บัญชีถูกระงับ
    ];

    public function __construct(
        protected NotificationService $notifications,
        protected WalletService $walletService,
        protected WalletFeeLedger $feeLedger,
    ) {}

    // ================================================================
    // จุดเริ่ม
    // ================================================================

    /**
     * เรียกหลังอนุมัติคำขอถอน — โอนอัตโนมัติถ้าเปิดไว้และยอดไม่เกินเพดาน
     * รอให้ transaction ที่อนุมัติ commit ก่อน แล้วค่อยยิงธนาคารหลังตอบหน้าเว็บ
     */
    public function queueAfterApproval(WithdrawalRequest $withdrawal): void
    {
        $settings = BankPayoutSetting::current();
        if (! $settings->wantsAutoPayout()) {
            return;
        }

        $id = (int) $withdrawal->id;
        if (($reason = $settings->autoPayoutBlockReason((float) $withdrawal->net_amount)) !== null) {
            // ระบบอนุมัติเอง (ไม่มีแอดมินเห็นหน้าคำขอ) แต่โอนอัตโนมัติไม่ได้ → ต้องบอกแอดมิน ไม่งั้นคำขอค้างเงียบ
            if ($withdrawal->approved_by === null) {
                DB::afterCommit(fn () => $this->notifyAutoSkipped($id, $reason));
            }

            return;
        }

        // ยังไม่ถึงวันโอนของรอบ → payouts:reconcile สั่งโอนให้เมื่อถึงวัน (queueDue)
        if (! $withdrawal->isDue()) {
            return;
        }

        DB::afterCommit(function () use ($id) {
            ProcessWithdrawalPayoutJob::dispatchAfterResponse($id, 'auto', null);
        });
    }

    /**
     * สั่งโอนคำขอที่อนุมัติไว้ก่อนวันโอนและถึงรอบวันนี้แล้ว — เรียกจาก payouts:reconcile ทุก 5 นาที
     *
     * คำขอที่เคยสั่งโอนแล้ว (สำเร็จ/ล้ม) ไม่สั่งซ้ำ แอดมินเป็นคนตัดสินต่อ · โอนไม่ได้เพราะเพดาน แอดมินเห็นในคิวถึงวันโอน
     *
     * @return int จำนวนที่สั่งโอน
     */
    public function queueDue(int $limit = 50): int
    {
        $settings = BankPayoutSetting::current();
        if (! $settings->wantsAutoPayout()) {
            return 0;
        }

        $started = 0;
        $due = WithdrawalRequest::approved()
            ->whereNotNull('payout_date')
            ->due()
            ->whereNotIn('id', WithdrawalPayout::query()->select('withdrawal_request_id'))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($due as $withdrawal) {
            if ($settings->autoPayoutBlockReason((float) $withdrawal->net_amount) !== null) {
                continue;
            }
            ProcessWithdrawalPayoutJob::dispatchSync((int) $withdrawal->id, 'auto', null);
            $started++;
        }

        return $started;
    }

    /**
     * สั่งโอน 1 คำขอ (อัตโนมัติหรือแอดมินกดปุ่ม)
     *
     * @throws Exception เงื่อนไขไม่ผ่าน (ยังไม่เปิดระบบ / สถานะคำขอไม่ใช่อนุมัติแล้ว / มีรายการโอนอยู่แล้ว)
     */
    public function start(WithdrawalRequest $withdrawal, string $trigger = 'manual', ?User $by = null): WithdrawalPayout
    {
        $settings = BankPayoutSetting::current();
        if (! $settings->is_enabled) {
            throw new Exception('ยังไม่ได้เปิดใช้การโอนผ่าน SCB (Admin → กระเป๋าเงิน THB → โอนเงินถอนผ่าน SCB)');
        }
        if ($missing = $settings->missingFields()) {
            throw new Exception('ตั้งค่า SCB ยังไม่ครบ: '.implode(', ', $missing));
        }
        $sandbox = $settings->isSandbox();
        if ($sandbox && $trigger === 'auto') {
            throw new Exception('โหมดทดสอบ (Sandbox) ไม่โอนอัตโนมัติ');
        }

        // 🛡️ แยกหน้าที่: แอดมินห้ามสั่งโอนคำขอของตัวเอง
        if ($by && (int) $by->id === (int) $withdrawal->user_id) {
            throw new Exception('ห้ามสั่งโอนคำขอถอนเงินของตัวเอง');
        }

        try {
            $payout = DB::transaction(function () use ($withdrawal, $trigger, $by, $settings, $sandbox) {
                // โอนอัตโนมัติ: ล็อกแถวค่าตั้งก่อนอ่านอย่างอื่น — คำขอหลายรายการพร้อมกันต้องต่อคิวคิดเพดานรวมต่อวัน
                $capSettings = $trigger === 'auto'
                    ? BankPayoutSetting::whereKey($settings->id)->lockForUpdate()->first()
                    : null;

                $locked = WithdrawalRequest::whereKey($withdrawal->id)->lockForUpdate()->first();
                if (! $locked || ! $locked->isApproved()) {
                    throw new Exception('คำขอนี้ไม่ได้อยู่ในสถานะ "อนุมัติแล้ว รอโอน"');
                }
                if (WithdrawalPayout::blocksWithdrawal((int) $locked->id)) {
                    throw new Exception('คำขอนี้มีรายการโอนผ่าน SCB อยู่แล้ว (กำลังโอนหรือโอนสำเร็จ)');
                }

                $amount = round((float) $locked->net_amount, 2);
                if ($trigger === 'auto' && ($reason = $capSettings?->autoPayoutBlockReason($amount) ?? null) !== null) {
                    throw new Exception('ไม่ได้โอนอัตโนมัติ: '.$reason);
                }
                $payee = $this->resolvePayee($locked);

                $base = [
                    'withdrawal_request_id' => $locked->id,
                    'provider' => 'scb',
                    'environment' => $sandbox ? BankPayoutSetting::ENV_SANDBOX : BankPayoutSetting::ENV_PRODUCTION,
                    'partner_transaction_id' => $this->newPartnerTransactionId(),
                    'amount' => $amount,
                    'currency' => 'THB',
                    'trigger' => $trigger,
                    'triggered_by' => $by?->id,
                    'payee_bank_code' => $payee['bank_code'] ?? null,
                    'payee_account_no' => $payee['account_no'] ?? null,
                    'payee_proxy_type' => $payee['proxy_type'] ?? null,
                    'payee_proxy_id' => $payee['proxy_id'] ?? null,
                ];

                // บัญชีปลายทางใช้กับ API ไม่ได้ → บันทึกเป็นล้ม (แอดมินเห็นเหตุผล แล้วโอนเอง/ตีกลับ)
                if (! $payee['ok'] || $amount <= 0) {
                    return WithdrawalPayout::create($base + [
                        'status' => WithdrawalPayout::STATUS_FAILED,
                        'active_withdrawal_id' => null,
                        'error_code' => 'payee',
                        'error_message' => $amount <= 0 ? 'ยอดโอนสุทธิเป็นศูนย์' : $payee['message'],
                        'failed_at' => now(),
                    ]);
                }

                return WithdrawalPayout::create($base + [
                    'status' => WithdrawalPayout::STATUS_INITIATING,
                    // Sandbox ไม่มีเงินออกจริง → ไม่ล็อกคำขอ (แอดมินยังโอนจริง/แนบสลิป/ตีกลับได้ตามปกติ)
                    'active_withdrawal_id' => $sandbox ? null : $locked->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // สั่งพร้อมกัน 2 ทาง (อัตโนมัติ + แอดมินกด) — อีกทางได้ไปแล้ว
            throw new Exception('คำขอนี้มีรายการโอนผ่าน SCB อยู่แล้ว (กำลังโอนหรือโอนสำเร็จ)');
        }

        if ($payout->isFailed()) {
            $this->notifyProblem($payout, 'โอนผ่าน SCB ไม่ได้: '.$payout->error_message);

            return $payout;
        }

        $this->runTransfer($payout, $settings);

        return $payout->fresh();
    }

    // ================================================================
    // คุยกับธนาคาร
    // ================================================================

    protected function runTransfer(WithdrawalPayout $payout, BankPayoutSetting $settings): void
    {
        $lock = Cache::lock('withdrawal-payout:'.$payout->id, 180);
        if (! $lock->get()) {
            return;
        }

        try {
            $client = new ScbPayoutClient($settings);

            $init = $client->initiate($payout->partner_transaction_id, (float) $payout->amount, [
                'bank_code' => $payout->payee_bank_code,
                'account_no' => $payout->payee_account_no,
                'proxy_type' => $payout->payee_proxy_type,
                'proxy_id' => $payout->payee_proxy_id,
            ]);
            $payout->appendLog('initiate', $this->logFields($init));

            if (! $init['ok']) {
                // initiate ยังไม่ตัดเงินเสมอ (ตัดตอน confirm เท่านั้น) — ล้มได้อย่างปลอดภัย
                $payout->save();
                $this->markFailed($payout, (string) ($init['code'] ?? 'initiate'), 'ธนาคารไม่รับรายการ: '.($init['message'] ?? '-'));

                return;
            }

            $payout->fill([
                'tokenizer_id' => $init['tokenizer_id'],
                'status' => WithdrawalPayout::STATUS_INITIATED,
                'initiated_at' => now(),
            ])->save();

            // บันทึกลง DB ก่อนยิง confirm เสมอ: confirmed_at = "ส่งคำยืนยันออกไปแล้ว"
            // ถ้าโปรเซสตาย/timeout ระหว่าง confirm แถวนี้จะไม่ถูกปิดเป็น "ล้ม" เอง (กันจ่ายซ้ำ/คืนเงินทั้งที่เงินออกไปแล้ว)
            $payout->fill([
                'status' => WithdrawalPayout::STATUS_PROCESSING,
                'confirmed_at' => now(),
            ])->save();

            $confirm = $client->confirm((string) $payout->tokenizer_id);
            $payout->appendLog('confirm', $this->logFields($confirm));

            if ($confirm['ok']) {
                $this->markCompleted($payout);

                return;
            }

            // ไม่รู้ผลแน่ชัด — ห้ามยิงซ้ำ ให้ inquiry ตัดสิน
            // เขียนแบบมีเงื่อนไข: ถ้า reconcile ปิดผลไปแล้ว (เช่นล็อกหมดอายุ) ห้ามทับสถานะ
            WithdrawalPayout::whereKey($payout->id)
                ->whereIn('status', WithdrawalPayout::OPEN_STATUSES)
                ->update([
                    'error_code' => $this->clip((string) ($confirm['code'] ?? ''), 50) ?: null,
                    'error_message' => $this->clip('ยืนยันรายการแล้วยังไม่ได้ผลชัด: '.($confirm['message'] ?? '-'), 500),
                    'log' => json_encode($payout->log, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
        } catch (\Throwable $e) {
            // ล้มระหว่างทาง: ยังไม่มี tokenizer = ยังไม่ได้ confirm → ไม่มีการตัดเงิน · มีแล้ว = ให้ inquiry ตัดสิน
            Log::error('WithdrawalPayoutService: โอนผ่าน SCB สะดุด', ['payout_id' => $payout->id, 'error' => $e->getMessage()]);
            $payout->refresh();
            if ($payout->isOpen() && $payout->tokenizer_id) {
                $payout->fill(['status' => WithdrawalPayout::STATUS_PROCESSING, 'error_message' => $this->clip('ระบบสะดุดระหว่างโอน: '.$e->getMessage(), 500)])->save();
            } elseif ($payout->status === WithdrawalPayout::STATUS_INITIATING) {
                $this->markFailed($payout, 'exception', 'ระบบสะดุดก่อนธนาคารรับรายการ: '.$e->getMessage());
            }
        } finally {
            $lock->release();
        }

        // ได้ผลไม่ชัด → ถามสถานะทันที 1 ครั้ง (ล้มแน่นอนจะได้รู้เร็ว) ที่เหลือคำสั่ง payouts:reconcile ถามต่อทุก 5 นาที
        $payout->refresh();
        if ($payout->status === WithdrawalPayout::STATUS_PROCESSING) {
            $this->reconcile($payout, $settings);
        }
    }

    /**
     * ถามสถานะรายการที่ยังไม่จบ แล้วปิดผลตามที่ธนาคารตอบ
     */
    public function reconcile(WithdrawalPayout $payout, ?BankPayoutSetting $settings = null): WithdrawalPayout
    {
        // รายการในไฟล์โอนไม่มีเลขให้ถามผ่าน API — ห้ามให้รอบเช็กอัตโนมัติปิดเป็น "ล้ม" เอง
        if (! $payout->isOpen() || $payout->isFile()) {
            return $payout;
        }

        $lock = Cache::lock('withdrawal-payout:'.$payout->id, 120);
        if (! $lock->get()) {
            return $payout;
        }

        try {
            $payout->refresh();
            if (! $payout->isOpen()) {
                return $payout;
            }

            $startedAt = $payout->initiated_at ?? $payout->created_at;
            $ageMinutes = $startedAt ? (int) $startedAt->diffInMinutes(now(), true) : 0;

            // ไม่เคยได้เลขอ้างอิงจากธนาคาร = ยังไม่มีใคร confirm ได้ → ไม่มีเงินออก
            if (! $payout->tokenizer_id) {
                if ((int) $payout->created_at->diffInMinutes(now(), true) >= self::UNCONFIRMED_GIVE_UP_MINUTES) {
                    $this->markFailed($payout, 'no_tokenizer', 'เริ่มรายการกับธนาคารไม่สำเร็จ (ไม่ได้รับเลขอ้างอิง) — ไม่มีการตัดเงิน');
                }

                return $payout->fresh();
            }

            // ได้เลขอ้างอิงแต่ไม่เคยส่ง confirm (confirmed_at ว่าง) = ธนาคารไม่มีทางตัดเงิน
            // เลยหน้าต่าง confirm 10 นาทีของ SCB แล้ว → ปิดเป็นล้มได้เลย ไม่ต้องรอ inquiry (แม้ inquiry จะเรียกไม่ติด)
            if ($payout->confirmed_at === null && $ageMinutes >= self::UNCONFIRMED_GIVE_UP_MINUTES) {
                $this->markFailed($payout, 'not_confirmed', 'ยังไม่ได้ส่งคำยืนยันให้ธนาคารภายในเวลา — ไม่มีการตัดเงิน');

                return $payout->fresh();
            }

            $settings ??= BankPayoutSetting::current();
            if ($payout->isSandbox() && ! $settings->isSandbox()) {
                // เปลี่ยนไปใช้เงินจริงแล้ว รายการทดสอบที่ค้างไม่มีความหมาย — ปิดทิ้ง (ไม่มีเงินเกี่ยวข้อง)
                $this->markFailed($payout, 'sandbox_closed', 'ปิดรายการทดสอบ เพราะเปลี่ยนไปใช้ Production แล้ว');

                return $payout->fresh();
            }
            if ($payout->environment && $settings->environment !== $payout->environment) {
                // ตั้งค่าถูกสลับ sandbox/production ระหว่างรอผล — ห้ามถามผิดเซิร์ฟเวอร์ (คำตอบ "ไม่พบ/ล้ม" จะหลอกให้คืนเงินผิด)
                $payout->appendLog('inquiry_skipped', ['reason' => 'environment_changed', 'current' => $settings->environment]);
                $payout->save();

                return $payout->fresh();
            }

            $client = new ScbPayoutClient($settings);
            $res = $client->inquiry((string) $payout->tokenizer_id, $startedAt ?? now());
            $payout->appendLog('inquiry', $this->logFields($res) + ['bank_status' => $res['status'] ?? null]);
            $payout->inquiry_attempts = (int) $payout->inquiry_attempts + 1;
            $payout->last_inquiry_at = now();
            $payout->save();

            $bankStatus = $res['ok'] ? (string) ($res['status'] ?? '') : '';

            if ($bankStatus === 'CONFIRM_COMPLETED') {
                $this->markCompleted($payout);
            } elseif (in_array($bankStatus, ['CONFIRM_FAILED', 'CANCELED', 'CANCELLED'], true)) {
                $this->handleBankFailure($payout, $bankStatus, $res, $startedAt);
            }

            if ($payout->isOpen() && $ageMinutes >= self::STUCK_MINUTES && ! $this->hasLogStep($payout, 'stuck_notified')) {
                $payout->appendLog('stuck_notified');
                // ธนาคารตอบอะไรมาแล้ว (เช่น timeout/รายการซ้ำ) → คงข้อความนั้นไว้ให้แอดมินเห็น
                if (! in_array($bankStatus, ['CONFIRM_FAILED', 'CANCELED', 'CANCELLED'], true)) {
                    $payout->error_message = $this->clip('รอผลจากธนาคารเกิน '.self::STUCK_MINUTES.' นาที — ตรวจรายการเดินบัญชีบริษัทแล้วปิดผลเองในหน้าคำขอ', 500);
                }
                $payout->save();
                $this->notifyProblem($payout, 'โอนผ่าน SCB ยังไม่ทราบผลเกิน '.self::STUCK_MINUTES.' นาที — กรุณาตรวจรายการเดินบัญชีแล้วปิดผลเอง');
            }
        } catch (\Throwable $e) {
            Log::error('WithdrawalPayoutService: ถามสถานะ SCB ไม่สำเร็จ', ['payout_id' => $payout->id, 'error' => $e->getMessage()]);
        } finally {
            $lock->release();
        }

        return $payout->fresh();
    }

    /**
     * ธนาคารตอบว่า "ไม่สำเร็จ" — ตัดสินว่าเชื่อได้แล้วหรือยัง
     *
     * 🐛 แก้ 2026-12-22: เดิมปิดเป็นล้มทันทีที่เห็น CONFIRM_FAILED → ปลดล็อกให้โอนใหม่/คืนเงินได้เลย
     *    แต่ SCB ระบุว่าสถานะเป็นที่สิ้นสุดหลัง 45 นาที และรหัส timeout/รายการซ้ำอาจตัดเงินไปแล้ว = จ่ายสองรอบ
     *
     * @param  array<string, mixed>  $res  คำตอบจาก ScbPayoutClient::inquiry()
     */
    protected function handleBankFailure(WithdrawalPayout $payout, string $bankStatus, array $res, ?\DateTimeInterface $startedAt): void
    {
        $code = trim((string) ($res['error_code'] ?? ''));
        $reason = trim(($res['error_message'] ?? '').($code !== '' ? " (code {$code})" : ''));
        $text = 'ธนาคารแจ้งว่าโอนไม่สำเร็จ'.($reason !== '' ? ': '.$reason : '');

        $confirmedAt = $payout->confirmed_at ?? $startedAt;
        $isFinal = $confirmedAt && \Illuminate\Support\Carbon::instance($confirmedAt)->diffInMinutes(now(), true) >= self::BANK_FINAL_MINUTES;
        $isDefinite = $bankStatus !== 'CONFIRM_FAILED' || in_array($code, self::DEFINITE_FAILURE_CODES, true);

        // Sandbox ไม่มีเงินจริง ไม่ต้องรอ
        if ($payout->isSandbox() || ($isFinal && $isDefinite)) {
            $this->markFailed($payout, $code !== '' ? $code : $bankStatus, $text);

            return;
        }

        $payout->error_code = $this->clip($code !== '' ? $code : $bankStatus, 50);
        $payout->error_message = $this->clip($text.($isDefinite
            ? ' — รอครบ '.self::BANK_FINAL_MINUTES.' นาทีให้ผลเป็นที่สิ้นสุดก่อน ระบบจะปลดให้สั่งใหม่เอง (กันจ่ายซ้ำ)'
            : ' — รหัสนี้ยืนยันไม่ได้ว่าเงินไม่ออก ต้องตรวจรายการเดินบัญชีบริษัทแล้วปิดผลเอง (กันจ่ายซ้ำ)'), 500);
        $payout->save();
    }

    /**
     * แอดมินปิดผลเอง หลังตรวจรายการเดินบัญชีบริษัท — ใช้เมื่อธนาคารไม่ตอบสถานะเกิน STUCK_MINUTES
     *
     * @param  string  $outcome  completed | failed
     */
    public function resolveManually(WithdrawalPayout $payout, string $outcome, User $admin, string $note): WithdrawalPayout
    {
        // ล็อกตัวเดียวกับ runTransfer/reconcile — ห้ามปิดผลเองทับรายการที่กำลังคุยกับธนาคารอยู่
        $lock = Cache::lock('withdrawal-payout:'.$payout->id, 60);
        if (! $lock->get()) {
            throw new Exception('ระบบกำลังถามสถานะรายการนี้กับธนาคาร กรุณารอสักครู่แล้วลองใหม่');
        }

        try {
            return $this->resolveLocked($payout, $outcome, $admin, $note);
        } finally {
            $lock->release();
        }
    }

    /**
     * ปิดผลเอง (ถือล็อกของรายการไว้แล้ว)
     */
    protected function resolveLocked(WithdrawalPayout $payout, string $outcome, User $admin, string $note): WithdrawalPayout
    {
        $payout->refresh();
        if (! $payout->isOpen()) {
            throw new Exception('รายการโอนนี้ปิดผลไปแล้ว');
        }
        if ($payout->isFile()) {
            throw new Exception('รายการนี้อยู่ในไฟล์โอน ให้บันทึกผลในหน้ารอบโอนด้วยไฟล์');
        }
        if (! in_array($outcome, ['completed', 'failed'], true)) {
            throw new Exception('ผลที่เลือกไม่ถูกต้อง');
        }
        $startedAt = $payout->initiated_at ?? $payout->created_at;
        if ($startedAt && (int) $startedAt->diffInMinutes(now(), true) < self::STUCK_MINUTES) {
            throw new Exception('ยังปิดผลเองไม่ได้ — รอให้ธนาคารตอบสถานะก่อน (อย่างน้อย '.self::STUCK_MINUTES.' นาทีหลังเริ่มโอน)');
        }
        if ((int) $admin->id === (int) $payout->withdrawalRequest?->user_id) {
            throw new Exception('ห้ามปิดผลการโอนของคำขอตัวเอง');
        }

        $payout->resolved_by = $admin->id;
        $payout->appendLog('manual_resolve', ['outcome' => $outcome, 'admin_id' => $admin->id, 'note' => $this->clip($note, 300)]);
        $payout->save();

        if ($outcome === 'completed') {
            $this->markCompleted($payout, 'แอดมินยืนยันจากรายการเดินบัญชี: '.$this->clip($note, 200));
        } else {
            $this->markFailed($payout, 'manual', 'แอดมินยืนยันว่าไม่มีเงินออก: '.$this->clip($note, 300), notify: false);
        }

        return $payout->fresh();
    }

    // ================================================================
    // ปิดผล
    // ================================================================

    /**
     * 🏦 (2027-01-02) ปิดผลรายการที่โอนด้วยไฟล์ — WithdrawalPayoutBatchService เรียกใน transaction ที่ล็อกรอบโอนไว้แล้ว
     *
     * @param  string  $outcome  completed | failed
     *
     * @throws Exception
     */
    public function settleFilePayout(WithdrawalPayout $payout, string $outcome, User $admin, string $note): void
    {
        if (! $payout->isFile() || ! $payout->isOpen()) {
            throw new Exception('รายการโอนนี้ปิดผลไปแล้ว');
        }
        if ((int) $admin->id === (int) $payout->withdrawalRequest?->user_id) {
            throw new Exception('ห้ามปิดผลการโอนของคำขอตัวเอง');
        }

        $payout->resolved_by = $admin->id;
        $payout->appendLog('file_result', ['outcome' => $outcome, 'admin_id' => $admin->id, 'note' => $this->clip($note, 300)]);
        $payout->save();

        if ($outcome === 'completed') {
            $this->markCompleted($payout, $this->clip($note, 300));
            // คำขอถูกเปลี่ยนสถานะจากทางอื่น = เงินออกแล้วแต่ปิดคำขอไม่ได้ → ยกเลิกทั้งชุดให้คนตรวจก่อน
            if ($payout->withdrawalRequest()->value('status') !== 'completed') {
                throw new Exception('คำขอ '.$payout->withdrawalRequest?->request_id.' ไม่อยู่ในสถานะรอโอนแล้ว ตรวจสอบก่อนบันทึกผล');
            }
        } else {
            $this->markFailed($payout, 'file', $note, notify: false);
        }
    }

    protected function markCompleted(WithdrawalPayout $payout, ?string $extraNote = null): void
    {
        $notifyWithdrawal = null;

        DB::transaction(function () use ($payout, $extraNote, &$notifyWithdrawal) {
            $p = WithdrawalPayout::whereKey($payout->id)->lockForUpdate()->first();
            if (! $p || $p->isCompleted()) {
                return;
            }

            $p->fill([
                'status' => WithdrawalPayout::STATUS_COMPLETED,
                'completed_at' => now(),
                'error_code' => null,
                'error_message' => null,
                'log' => $payout->log,
                'resolved_by' => $payout->resolved_by,
                'confirmed_at' => $payout->confirmed_at ?? $p->confirmed_at,
            ])->save();

            // 🐛 แก้ 2026-12-22: เดิมผลจาก Sandbox ปิดคำขอถอนจริงเป็น "โอนแล้ว" ทั้งที่ไม่มีเงินออก
            //    ตอนนี้บันทึกผลไว้ที่รายการทดสอบอย่างเดียว คำขอยังรอโอนจริง
            if ($p->isSandbox()) {
                return;
            }

            $w = WithdrawalRequest::whereKey($p->withdrawal_request_id)->lockForUpdate()->first();
            if (! $w || ! $w->isApproved()) {
                // ไม่ควรเกิด (ตีกลับ/ปิดด้วยสลิปถูกกันไว้ระหว่างโอน) — เงินออกแล้วแต่คำขอไม่อยู่ในสถานะรอโอน
                Log::critical('WithdrawalPayoutService: SCB โอนสำเร็จแต่คำขอถอนไม่อยู่ในสถานะอนุมัติ', [
                    'payout_id' => $p->id,
                    'withdrawal_id' => $p->withdrawal_request_id,
                    'withdrawal_status' => $w?->status,
                ]);
                $this->notifyProblem($p, 'SCB โอนสำเร็จ แต่คำขอถอนอยู่ในสถานะ "'.($w?->status ?? 'ไม่พบ').'" — ตรวจด่วน อาจจ่ายซ้ำ');

                return;
            }

            $note = ($p->isFile() ? 'โอนด้วยไฟล์ SCB Business Anywhere' : 'โอนผ่าน SCB API').' · เลขอ้างอิง '.$p->partner_transaction_id.($p->tokenizer_id ? ' / '.$p->tokenizer_id : '');
            if ($extraNote) {
                $note .= ' · '.$extraNote;
            }

            $w->update([
                'status' => 'completed',
                'transfer_completed_at' => now(),
                'transfer_note' => $this->clip($note, 500),
                'metadata' => array_merge($w->metadata ?? [], [
                    'bank_payout' => [
                        'provider' => $p->provider,
                        'payout_id' => $p->id,
                        'partner_transaction_id' => $p->partner_transaction_id,
                        'tokenizer_id' => $p->tokenizer_id,
                        'environment' => $p->environment,
                    ],
                ]),
            ]);

            // 🧾 ค่าธรรมเนียม/ภาษีที่หักไว้ → ลงบัญชีระบบ (transaction เดียวกับการปิดคำขอ)
            $this->feeLedger->recordWithdrawal($w);

            $this->walletService->logAction(
                $w->wallet,
                'transaction_success',
                'Withdrawal paid via '.($p->isFile() ? 'SCB file' : 'SCB API').": {$w->request_id}",
                'info',
                ['request_id' => $w->id, 'payout_id' => $p->id]
            );

            $notifyWithdrawal = $w;
        });

        if ($notifyWithdrawal) {
            try {
                $this->notifications->notifyWithdrawalCompleted($notifyWithdrawal->user, $notifyWithdrawal);
            } catch (\Throwable $e) {
                Log::warning('WithdrawalPayoutService: แจ้งผู้ใช้ไม่สำเร็จ', ['withdrawal_id' => $notifyWithdrawal->id, 'error' => $e->getMessage()]);
            }
        }

        $payout->refresh();
    }

    protected function markFailed(WithdrawalPayout $payout, string $code, string $message, bool $notify = true): void
    {
        // 🔒 (2026-12-22) ล็อกแถว + ปิดเป็นล้มได้เฉพาะรายการที่ยังเปิดอยู่ — ห้ามทับรายการที่ปิดเป็น "สำเร็จ" ไปแล้ว
        $closed = DB::transaction(function () use ($payout, $code, $message) {
            $p = WithdrawalPayout::whereKey($payout->id)->lockForUpdate()->first();
            if (! $p || ! $p->isOpen()) {
                return false;
            }

            return $p->fill([
                'status' => WithdrawalPayout::STATUS_FAILED,
                'active_withdrawal_id' => null,
                'failed_at' => now(),
                'error_code' => $this->clip($code, 50),
                'error_message' => $this->clip($message, 500),
                'log' => $payout->log,
            ])->save();
        });
        $payout->refresh();

        if ($closed && $notify) {
            $this->notifyProblem($payout, 'โอนผ่าน SCB ไม่สำเร็จ: '.$message.' — คำขอยังรอโอน (สั่งโอนใหม่ / โอนเองแนบสลิป / ตีกลับคืนเงิน)');
        }
    }

    // ================================================================
    // ตัวช่วย
    // ================================================================

    /**
     * แปลงบัญชีรับเงินของคำขอเป็นปลายทางของ SCB
     * ใช้ข้อมูลที่บันทึกไว้ตอนยื่นคำขอ (ชุดเดียวกับที่ผ่านการยืนยันบัญชี) ไม่ใช่บัญชีปัจจุบัน
     *
     * @return array{ok: bool, message?: string, bank_code?: string, account_no?: string, proxy_type?: string, proxy_id?: string}
     */
    public function resolvePayee(WithdrawalRequest $withdrawal): array
    {
        $details = is_array($withdrawal->payment_details) ? $withdrawal->payment_details : [];
        $method = $withdrawal->paymentMethod;
        $type = (string) ($withdrawal->payment_type ?: ($details['type'] ?? ($method?->type ?? '')));
        $number = preg_replace('/\D+/', '', (string) ($details['account_number'] ?? $method?->account_number ?? '')) ?? '';

        if ($type === 'bank_transfer') {
            // bank_code ของบัญชีปัจจุบันใช้ได้เฉพาะเมื่อยังเป็นเลขบัญชีเดียวกับตอนยื่นคำขอ
            $sameAccount = $method && (preg_replace('/\D+/', '', (string) $method->account_number) === $number);
            $code = ThaiBankCodes::resolve(
                $details['bank_code'] ?? ($sameAccount ? $method->bank_code : null),
                $details['bank_name'] ?? ($sameAccount ? $method->bank_name : null)
            );

            if ($code === null) {
                return ['ok' => false, 'message' => 'ระบุรหัสธนาคารปลายทางไม่ได้ ("'.($details['bank_name'] ?? $method?->bank_name ?? '-').'")'];
            }
            if (strlen($number) < 10 || strlen($number) > 15) {
                return ['ok' => false, 'message' => 'เลขบัญชีปลายทางไม่ถูกต้อง ('.strlen($number).' หลัก)'];
            }

            return ['ok' => true, 'bank_code' => $code, 'account_no' => $number];
        }

        if ($type === 'promptpay') {
            // SCB API โอนพร้อมเพย์ได้เฉพาะเลขประจำตัวประชาชน/ผู้เสียภาษี (proxyType CID)
            if (strlen($number) === 13) {
                return ['ok' => true, 'proxy_type' => 'CID', 'proxy_id' => $number];
            }

            return ['ok' => false, 'message' => 'SCB API โอนพร้อมเพย์ได้เฉพาะเลขบัตรประชาชน 13 หลัก — พร้อมเพย์เบอร์มือถือต้องโอนเอง'];
        }

        return ['ok' => false, 'message' => 'ช่องทางรับเงิน "'.($type ?: '-').'" โอนผ่าน SCB API ไม่ได้'];
    }

    protected function newPartnerTransactionId(): string
    {
        // SCB จำกัด 25 ตัว: TP + yymmddHHiiss (12) + สุ่ม 11
        return 'TP'.now('Asia/Bangkok')->format('ymdHis').Str::upper(Str::random(11));
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array<string, mixed>
     */
    protected function logFields(array $res): array
    {
        return array_filter([
            'ok' => (bool) ($res['ok'] ?? false),
            'http' => $res['http'] ?? null,
            'code' => $res['code'] ?? null,
            'message' => isset($res['message']) ? $this->clip((string) $res['message'], 300) : null,
            'transport_error' => $res['transport_error'] ?? null,
        ], fn ($v) => $v !== null);
    }

    protected function hasLogStep(WithdrawalPayout $payout, string $step): bool
    {
        foreach ($payout->log ?? [] as $row) {
            if (($row['step'] ?? null) === $step) {
                return true;
            }
        }

        return false;
    }

    /**
     * แจ้งแอดมินว่าคำขอที่ระบบอนุมัติเองไม่ได้ถูกโอนอัตโนมัติ (เกินเพดาน/ยังไม่ผ่านทดสอบ)
     */
    protected function notifyAutoSkipped(int $withdrawalId, string $reason): void
    {
        try {
            if ($withdrawal = WithdrawalRequest::find($withdrawalId)) {
                $this->notifications->notifyAdminPayoutProblem($withdrawal, 'ไม่ได้โอนอัตโนมัติ: '.$reason.' — กรุณาเปิดคำขอแล้วสั่งโอนเอง');
            }
        } catch (\Throwable $e) {
            Log::warning('WithdrawalPayoutService: แจ้งแอดมินไม่สำเร็จ', ['withdrawal_id' => $withdrawalId, 'error' => $e->getMessage()]);
        }
    }

    protected function notifyProblem(WithdrawalPayout $payout, string $message): void
    {
        // รายการทดสอบไม่มีเงินเกี่ยวข้อง — แอดมินเห็นผลในหน้าคำขอแล้ว ไม่ต้องแจ้งเตือน
        if ($payout->isSandbox()) {
            return;
        }

        try {
            $withdrawal = $payout->withdrawalRequest;
            if ($withdrawal) {
                $this->notifications->notifyAdminPayoutProblem($withdrawal, $message);
            }
        } catch (\Throwable $e) {
            Log::warning('WithdrawalPayoutService: แจ้งแอดมินไม่สำเร็จ', ['payout_id' => $payout->id, 'error' => $e->getMessage()]);
        }
    }

    protected function clip(string $text, int $max): string
    {
        return mb_substr($text, 0, $max);
    }
}
