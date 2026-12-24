<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Wallet extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'balance',
        'currency',
        'wallet_address',
        'pin_hash',
        'two_factor_enabled',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'status',
        'last_transaction_at',
        'total_income',
        'total_expense',
        'failed_attempts',
        'locked_until',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'total_income' => 'decimal:2',
        'total_expense' => 'decimal:2',
        'two_factor_enabled' => 'boolean',
        'failed_attempts' => 'integer',
        'last_transaction_at' => 'datetime',
        'locked_until' => 'datetime',
    ];

    protected $hidden = [
        'pin_hash',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($wallet) {
            if (empty($wallet->wallet_address)) {
                $wallet->wallet_address = 'TPW'.strtoupper(Str::random(16));
            }
        });
    }

    /**
     * Get the user that owns the wallet
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get all transactions for this wallet
     */
    public function transactions()
    {
        return $this->hasMany(WalletTransaction::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get all logs for this wallet
     */
    public function logs()
    {
        return $this->hasMany(WalletLog::class)->orderBy('created_at', 'desc');
    }

    /**
     * Check if wallet is active
     */
    public function isActive(): bool
    {
        return $this->status === 'active' &&
               (! $this->locked_until || $this->locked_until->isPast());
    }

    /**
     * รับเงินคืนได้ไหม (เงินเข้าอย่างเดียว)
     *
     * 🔐 (2026-12-22) ล็อกชั่วคราว 30 นาทีเพราะใส่ PIN ผิด กันคนถอน/จ่ายเงินออก ไม่ใช่กันเงินเข้า
     *    เดิมใช้ isActive() → ร้านยกเลิกออเดอร์ไม่ได้ (409) จนกว่ากระเป๋าผู้ซื้อจะปลดล็อก
     *    กระเป๋าที่แอดมินระงับ/ล็อกถาวร (status ไม่ใช่ active) ยังต้องให้แอดมินปลดก่อนเหมือนเดิม
     */
    public function canReceiveRefund(): bool
    {
        return $this->status === 'active';
    }

    /**
     * สาเหตุที่กระเป๋าใช้จ่าย/ถอนไม่ได้ตอนนี้
     *
     * - 'suspended'  = ทีมงานระงับ/ล็อกไว้ → ต้องติดต่อทีมงาน (รอเฉย ๆ ไม่หาย)
     * - 'pin_locked' = ใส่ PIN ผิดครบ 5 ครั้ง → ปลดเองเมื่อถึง locked_until
     * - null         = ใช้งานได้
     */
    public function lockReason(): ?string
    {
        if ($this->status !== 'active') {
            return 'suspended';
        }

        return $this->locked_until && $this->locked_until->isFuture() ? 'pin_locked' : null;
    }

    /**
     * ข้อความไทยของสาเหตุที่กระเป๋าใช้ไม่ได้ (null = ใช้งานได้)
     */
    public function lockMessage(): ?string
    {
        return match ($this->lockReason()) {
            'suspended' => 'กระเป๋าเงินถูกระงับการใช้งาน กรุณาติดต่อทีมงาน',
            'pin_locked' => 'กระเป๋าเงินถูกล็อกชั่วคราวเพราะใส่ PIN ผิดหลายครั้ง ใช้ได้อีกครั้งเวลา '
                .$this->locked_until->timezone(config('app.timezone'))->format('H:i').' น.',
            default => null,
        };
    }

    /**
     * ยอดที่ใช้ได้ตอนนี้ (คำขอถอนหักออกจาก balance ตั้งแต่ตอนส่งคำขอแล้ว)
     */
    public function availableAmount(): float
    {
        return round((float) $this->balance, 2);
    }

    /**
     * ยอดที่รอดำเนินการ = คำขอถอนที่ยังไม่จบ
     */
    public function pendingWithdrawalAmount(): float
    {
        return round((float) WithdrawalRequest::where('user_id', $this->user_id)->open()->sum('amount'), 2);
    }

    /**
     * ยอดสะสมหลังได้เงินคืน — เงินคืนลดรายจ่าย (ไม่ต่ำกว่า 0) และไม่นับเป็นรายรับ
     */
    public function totalExpenseAfterRefund(float $amount): float
    {
        return round(max(0.0, (float) ($this->total_expense ?? 0) - $amount), 2);
    }

    /**
     * Check if wallet is locked
     */
    public function isLocked(): bool
    {
        return $this->status === 'locked' ||
               ($this->locked_until && $this->locked_until->isFuture());
    }

    /**
     * Lock wallet temporarily
     */
    public function lockTemporary(int $minutes = 30): void
    {
        $this->update([
            'locked_until' => now()->addMinutes($minutes),
        ]);
    }

    /**
     * Lock wallet permanently
     */
    public function lockPermanent(): void
    {
        // ไม่ล้าง locked_until: ล็อกเองแล้วปลดเอง ต้องไม่ล้างล็อกที่เกิดจากใส่ PIN ผิด
        $this->update(['status' => 'locked']);
    }

    /**
     * Unlock wallet
     *
     * @param  bool  $keepPinLock  true = เจ้าของปลดของตัวเอง: ตัวนับ PIN ผิดและเวลาล็อกคงอยู่
     */
    public function unlock(bool $keepPinLock = false): void
    {
        $this->update(['status' => 'active'] + ($keepPinLock ? [] : ['locked_until' => null, 'failed_attempts' => 0]));
    }

    /** ใส่ PIN ผิดได้กี่ครั้งก่อนล็อกชั่วคราว */
    public const MAX_PIN_ATTEMPTS = 5;

    /**
     * Increment failed attempts
     *
     * นับบนแถวที่ล็อกไว้ — ยิงหลายคำขอพร้อมกันก็นับครบทุกครั้ง (เดา PIN ได้ไม่เกิน MAX_PIN_ATTEMPTS)
     * 🐛 แก้ 2026-12-23: ล็อก 30 นาทีหมดเวลาแล้วเริ่มนับใหม่จาก 0 — เดิมตัวนับค้างที่ 5
     *    ใส่ผิดครั้งเดียวหลังปลดล็อกก็โดนล็อกอีก 30 นาทีทันที
     */
    public function incrementFailedAttempts(): void
    {
        DB::transaction(function () {
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->first(['id', 'failed_attempts', 'locked_until']);
            if (! $locked) {
                return;
            }

            $attempts = (int) $locked->failed_attempts;
            $lockedUntil = $locked->locked_until;

            // รอบล็อกก่อนหน้าหมดเวลาแล้ว → เริ่มนับรอบใหม่
            if ($lockedUntil && $lockedUntil->isPast()) {
                $attempts = 0;
                $lockedUntil = null;
            }

            $attempts++;
            if ($attempts >= self::MAX_PIN_ATTEMPTS) {
                $lockedUntil = now()->addMinutes(30);
            }

            // เขียนบนแถวที่เพิ่งอ่าน (ค่าในหน่วยความจำของ $this อาจเก่า) แล้วคัดลอกค่ากลับมาให้ผู้เรียกใช้ต่อ
            $locked->forceFill(['failed_attempts' => $attempts, 'locked_until' => $lockedUntil])->save();
            $this->setRawAttributes(array_merge($this->getAttributes(), [
                'failed_attempts' => $locked->getAttributes()['failed_attempts'],
                'locked_until' => $locked->getAttributes()['locked_until'],
            ]), true);
        });
    }

    /**
     * Reset failed attempts
     */
    public function resetFailedAttempts(): void
    {
        $this->update(['failed_attempts' => 0]);
    }

    /** PIN ที่เดาง่ายเกินไป (เลขซ้ำทั้งหมด หรือเลขเรียง) */
    public static function isWeakPin(#[\SensitiveParameter] string $pin): bool
    {
        return preg_match('/^(\d)\1+$/', $pin) === 1
            || in_array($pin, ['123456', '654321', '012345', '543210'], true);
    }

    /**
     * Check if PIN is set
     */
    public function hasPIN(): bool
    {
        return ! empty($this->pin_hash);
    }

    /**
     * Verify PIN
     */
    public function verifyPIN(string $pin): bool
    {
        if (! $this->hasPIN()) {
            return false;
        }

        return password_verify($pin, $this->pin_hash);
    }

    /**
     * Set PIN
     */
    public function setPIN(string $pin): void
    {
        $this->update([
            'pin_hash' => bcrypt($pin),
        ]);
    }

    /**
     * Format balance with currency
     */
    public function getFormattedBalanceAttribute(): string
    {
        return number_format($this->balance, 2).' '.$this->currency;
    }

    /**
     * Format total income with currency
     */
    public function getFormattedTotalIncomeAttribute(): string
    {
        return number_format($this->total_income, 2).' '.$this->currency;
    }

    /**
     * Format total expense with currency
     */
    public function getFormattedTotalExpenseAttribute(): string
    {
        return number_format($this->total_expense, 2).' '.$this->currency;
    }
}
