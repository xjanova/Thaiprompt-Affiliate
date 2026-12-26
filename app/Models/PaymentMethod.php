<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentMethod extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'type',
        'name',
        'is_default',
        'is_active',
        'account_name',
        'account_number',
        'bank_name',
        'bank_code',
        'branch',
        'paypal_email',
        'stripe_customer_id',
        'stripe_payment_method_id',
        'qr_code',
        'metadata',
        'notes',
        'wallet_types',
        // 🔒 (2026-12-21) is_verified / verified_at / verification_* / verified_by / rejection_reason
        //    ห้ามอยู่ใน $fillable — สถานะการยืนยันเขียนได้จาก PayoutAccountVerificationService (แอดมิน) เท่านั้น
        //    เดิม is_verified อยู่ในนี้ = ถ้ามี controller ไหนส่ง input ทั้งก้อนเข้า create()/update() ลูกค้ารับรองบัญชีตัวเองได้
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
        'metadata' => 'array',
        'wallet_types' => 'array',
        'verified_at' => 'datetime',
        'verification_submitted_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** พาธรูปหลักฐานอยู่บน private disk — ไม่ส่งออกไปกับ toArray()/JSON */
    protected $hidden = [
        'verification_proof_path',
    ];

    /** สถานะการตรวจบัญชีรับเงิน (คอลัมน์ verification_status) */
    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    /** สถานะที่คำนวณได้: รอตรวจแต่ยังไม่ส่งรูป (ไม่เก็บในคอลัมน์) */
    public const STATE_NEEDS_PROOF = 'needs_proof';

    /**
     * ช่องที่ระบุ "ปลายทางเงิน" — แก้ช่องไหนก็ตามบนบัญชีเดิม = ต้องตรวจใหม่ทั้งหมด (รูปเดิมใช้ไม่ได้แล้ว)
     */
    public const IDENTITY_FIELDS = [
        'type',
        'account_name',
        'account_number',
        'bank_name',
        'bank_code',
        'paypal_email',
    ];

    /** รูปหลักฐานเดิมที่ต้องลบหลังบันทึก (ไม่ใช่คอลัมน์) */
    protected ?string $staleProofPath = null;

    protected static function boot()
    {
        parent::boot();

        static::saving(function (PaymentMethod $method) {
            // 🏦 (2026-12-21) แก้เลขบัญชี/ธนาคาร/ชื่อบัญชีของบัญชีที่มีอยู่แล้ว → กลับเป็นรอตรวจ + ต้องส่งรูปใหม่
            //    บังคับที่ model เพื่อให้ทุกเส้นทาง (เว็บ/แอป/แอดมิน/โค้ดในอนาคต) โดนกฎเดียวกัน
            if ($method->exists && $method->isDirty(self::IDENTITY_FIELDS)) {
                $method->staleProofPath = $method->getOriginal('verification_proof_path') ?: null;
                $method->forceFill([
                    'is_verified' => false,
                    'verified_at' => null,
                    'verified_by' => null,
                    'verification_status' => self::STATUS_PENDING,
                    'verification_proof_path' => null,
                    'verification_submitted_at' => null,
                    'rejection_reason' => null,
                    'rejected_at' => null,
                ]);
            }

            // When setting a payment method as default, unset other defaults
            if ($method->is_default) {
                static::where('user_id', $method->user_id)
                    ->where('id', '!=', $method->id)
                    ->update(['is_default' => false]);
            }
        });

        static::saved(function (PaymentMethod $method) {
            // ลบรูปหลักฐานของข้อมูลบัญชีชุดเก่า (หลังบันทึกสำเร็จเท่านั้น)
            if ($method->staleProofPath !== null) {
                $stale = $method->staleProofPath;
                $method->staleProofPath = null;
                app(\App\Services\PayoutAccountVerificationService::class)->deleteProofFile($stale);
            }
        });
    }

    /**
     * ใช้รับเงินจากกระเป๋านี้ได้ไหม (wallet_types ว่าง = ใช้บัญชีเดียวกันทุกกระเป๋า)
     */
    public function allowsWallet(string $walletType): bool
    {
        return empty($this->wallet_types) || in_array($walletType, $this->wallet_types, true);
    }

    /**
     * ค่าที่ผู้ใช้เลือก → ค่าที่เก็บ: ติ๊ก "ใช้บัญชีเดียวกันทั้งหมด" ไม่เลือกเลย หรือเลือกครบทุกใบ = null
     *
     * @return array<int, string>|null
     */
    public static function walletTypesFrom(bool $all, mixed $types): ?array
    {
        $picked = array_values(array_intersect(Wallet::TYPES, is_array($types) ? $types : []));

        return $all || $picked === [] || count($picked) === count(Wallet::TYPES) ? null : $picked;
    }

    public function getWalletTypesLabelAttribute(): string
    {
        return empty($this->wallet_types)
            ? 'ทุกกระเป๋า'
            : implode(' · ', array_map(fn (string $type) => Wallet::typeLabel($type), $this->wallet_types));
    }

    /**
     * Get the user that owns the payment method
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get withdrawal requests using this payment method
     */
    public function withdrawalRequests()
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    /**
     * Get type label
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'promptpay' => 'พร้อมเพย์',
            'bank_transfer' => 'โอนผ่านธนาคาร',
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'other' => 'อื่นๆ',
            default => $this->type,
        };
    }

    /**
     * Get type icon
     */
    public function getTypeIconAttribute(): string
    {
        return match ($this->type) {
            'promptpay' => '💳',
            'bank_transfer' => '🏦',
            'stripe' => '💰',
            'paypal' => '💵',
            'other' => '📝',
            default => '💼',
        };
    }

    /**
     * Get display name (for dropdowns)
     */
    public function getDisplayNameAttribute(): string
    {
        $parts = [$this->name];

        if ($this->type === 'promptpay' || $this->type === 'bank_transfer') {
            if ($this->account_number) {
                $parts[] = '('.$this->getMaskedAccountNumberAttribute().')';
            }
        } elseif ($this->type === 'paypal' && $this->paypal_email) {
            $parts[] = '('.$this->paypal_email.')';
        }

        return implode(' ', $parts);
    }

    /**
     * Get masked account number
     */
    public function getMaskedAccountNumberAttribute(): string
    {
        if (! $this->account_number) {
            return '';
        }

        $length = strlen($this->account_number);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        $visible = substr($this->account_number, -4);
        $masked = str_repeat('*', $length - 4);

        return $masked.$visible;
    }

    /**
     * Check if method is PromptPay
     */
    public function isPromptPay(): bool
    {
        return $this->type === 'promptpay';
    }

    /**
     * Check if method is Bank Transfer
     */
    public function isBankTransfer(): bool
    {
        return $this->type === 'bank_transfer';
    }

    /**
     * Check if method is Stripe
     */
    public function isStripe(): bool
    {
        return $this->type === 'stripe';
    }

    /**
     * Check if method is PayPal
     */
    public function isPayPal(): bool
    {
        return $this->type === 'paypal';
    }

    /**
     * Scope for active payment methods
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for verified payment methods
     */
    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    /**
     * บัญชีที่รอแอดมินตรวจ (ส่งรูปแล้ว ยังไม่ยืนยัน ยังใช้งานอยู่)
     */
    public function scopePendingVerification($query)
    {
        return $query->where('verification_status', self::STATUS_PENDING)
            ->where('is_verified', false)
            ->where('is_active', true)
            ->whereNotNull('verification_proof_path');
    }

    /**
     * สถานะการยืนยันสำหรับแสดงผล: verified | pending | rejected | needs_proof
     *
     * is_verified เป็นตัวตัดสินจริง (ใช้ตอนถอน) — verification_status ใช้แยก รอตรวจ/ไม่ผ่าน
     */
    public function getVerificationStateAttribute(): string
    {
        if ($this->is_verified) {
            return self::STATUS_VERIFIED;
        }

        if ($this->verification_status === self::STATUS_REJECTED) {
            return self::STATUS_REJECTED;
        }

        return blank($this->verification_proof_path) ? self::STATE_NEEDS_PROOF : self::STATUS_PENDING;
    }

    /**
     * ป้ายสถานะภาษาไทย
     */
    public function getVerificationLabelAttribute(): string
    {
        return match ($this->verification_state) {
            self::STATUS_VERIFIED => 'ยืนยันแล้ว',
            self::STATUS_REJECTED => 'ไม่ผ่าน',
            self::STATE_NEEDS_PROOF => 'ยังไม่ได้ส่งรูปหน้าสมุดบัญชี',
            default => 'รอตรวจสอบ',
        };
    }

    /**
     * Scope for default payment method
     */
    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Scope by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
