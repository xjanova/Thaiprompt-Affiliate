<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🏦 การโอนเงินถอน 1 ครั้งผ่าน API ธนาคาร
 *
 * วงจร: initiating → initiated (ได้ tokenizerId) → completed
 *                                   ↘ processing (ยืนยันแล้วแต่ยังไม่รู้ผล → ถามสถานะซ้ำ) → completed | failed
 *       ล้มก่อนธนาคารตัดเงิน → failed (สั่งโอนใหม่ได้)
 *
 * active_withdrawal_id ตั้งไว้ตลอดที่สถานะยังไม่ใช่ failed ⇒ unique index กันโอนซ้ำ
 */
class WithdrawalPayout extends Model
{
    protected $table = 'withdrawal_payouts';

    public const STATUS_INITIATING = 'initiating';

    public const STATUS_INITIATED = 'initiated';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /** สถานะที่ยังไม่จบ — ต้องถามธนาคารต่อ */
    public const OPEN_STATUSES = [self::STATUS_INITIATING, self::STATUS_INITIATED, self::STATUS_PROCESSING];

    protected $fillable = [
        'withdrawal_request_id',
        'batch_id',
        'active_withdrawal_id',
        'provider',
        'environment',
        'partner_transaction_id',
        'tokenizer_id',
        'status',
        'amount',
        'currency',
        'payee_bank_code',
        'payee_account_no',
        'payee_proxy_type',
        'payee_proxy_id',
        'payee_name',
        'error_code',
        'error_message',
        'inquiry_attempts',
        'last_inquiry_at',
        'initiated_at',
        'confirmed_at',
        'completed_at',
        'failed_at',
        'trigger',
        'triggered_by',
        'resolved_by',
        'log',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'log' => 'array',
        'last_inquiry_at' => 'datetime',
        'initiated_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function withdrawalRequest(): BelongsTo
    {
        return $this->belongsTo(WithdrawalRequest::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(WithdrawalPayoutBatch::class, 'batch_id');
    }

    /**
     * โอนด้วยไฟล์ (SCB Business Anywhere) — ไม่มีสถานะให้ถามผ่าน API ต้องบันทึกผลในหน้ารอบโอน
     */
    public function isFile(): bool
    {
        return $this->batch_id !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    /**
     * รายการทดสอบ (Sandbox) — ไม่มีเงินออกจริง ห้ามใช้ปิด/ล็อกคำขอถอน
     */
    public function isSandbox(): bool
    {
        return $this->environment === BankPayoutSetting::ENV_SANDBOX;
    }

    /**
     * เฉพาะรายการเงินจริง (ไม่นับ Sandbox)
     */
    public function scopeRealMoney($query)
    {
        return $query->where('environment', '!=', BankPayoutSetting::ENV_SANDBOX);
    }

    /**
     * คำขอถอนนี้มีการโอนที่ยังไม่ล้มอยู่หรือไม่ (กำลังโอน หรือโอนสำเร็จแล้ว)
     */
    public static function blocksWithdrawal(int $withdrawalId): bool
    {
        return self::query()->where('active_withdrawal_id', $withdrawalId)->exists();
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->isSandbox() && $this->isCompleted()) {
            return 'ทดสอบสำเร็จ (ไม่มีเงินออก)';
        }

        if ($this->isFile() && $this->isOpen()) {
            return 'อยู่ในไฟล์โอน รอบันทึกผล';
        }

        return match ($this->status) {
            self::STATUS_INITIATING => 'กำลังเริ่มรายการ',
            self::STATUS_INITIATED => 'ธนาคารรับรายการแล้ว รอยืนยัน',
            self::STATUS_PROCESSING => 'รอผลจากธนาคาร',
            self::STATUS_COMPLETED => 'โอนสำเร็จ',
            self::STATUS_FAILED => 'โอนไม่สำเร็จ',
            default => $this->status,
        };
    }

    /**
     * เพิ่มบรรทัดลงร่องรอย (เก็บล่าสุด 30 บรรทัด)
     *
     * @param  array<string, mixed>  $data
     */
    public function appendLog(string $step, array $data = []): void
    {
        $log = $this->log ?? [];
        $log[] = ['at' => now()->toIso8601String(), 'step' => $step] + $data;
        $this->log = array_slice($log, -30);
    }
}
