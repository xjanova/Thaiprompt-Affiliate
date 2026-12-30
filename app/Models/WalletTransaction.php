<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class WalletTransaction extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * 💰 (2026-12-23) ประเภท "เงินเข้า" — ใช้ร่วมกันทุกที่ (ประวัติในแอป / เครื่องหมาย + - บนเว็บ / สรุปรายรับ)
     *
     * คอลัมน์ amount เก็บเป็นค่าบวกทุกประเภท → ห้ามดูทิศทางจากเครื่องหมายของ amount
     * ('cashback' กับ 'carbon_credit_*' ไม่อยู่ใน enum ปัจจุบัน แต่มีโค้ดที่เขียน/แสดงค่าเหล่านี้อยู่)
     */
    public const INCOMING_TYPES = ['deposit', 'transfer_in', 'commission', 'refund', 'bonus', 'cashback', 'carbon_credit_sale'];

    /** ป้ายของรายการซื้อสินค้า (reference_type → ป้าย) — ใช้ก่อนป้ายตามประเภท */
    public const PURCHASE_LABELS = [
        'order' => 'ชำระค่าสินค้า',
        'order_payment_topup' => 'เงินเข้าเพื่อชำระค่าสินค้า',
        'tarot_payment' => 'ชำระค่าบริการ',
        'tarot_payment_topup' => 'เงินเข้าเพื่อชำระค่าบริการ',
    ];

    /** ประเภท "เงินออก" — คู่กับ INCOMING_TYPES */
    public const OUTGOING_TYPES = ['withdrawal', 'transfer_out', 'fee', 'carbon_credit_purchase'];

    /**
     * รายการ "คืนเงิน" ที่ถูกบันทึกเป็นประเภท deposit (ตลาดไทยพร้อม / ฝากซื้อ) — ไม่ใช่รายได้
     */
    public const REFUND_DEPOSIT_REFERENCES = ['fresh_market_refund', 'brand_errand_refund'];

    /**
     * เงินคืนของเงินที่ "ไม่เคยออกจากกระเป๋า" (จ่ายจากธนาคาร/บัตร/เหรียญ หรือถูกหักก่อนเงินเข้ากระเป๋า) → ไม่ลดรายจ่ายกระเป๋า
     * pos_vat_refund = VAT ขายหน้าร้านที่หักจากรายได้ร้านก่อนโอน แล้วบิลถูกยกเลิก (PosPlatformVatService)
     */
    public const EXTERNAL_REFUND_REFERENCES = ['unusable_order_payment', 'tpix_payment', 'pos_vat_refund'];

    /**
     * reference_type ของเงินคืน → reference_type ของรายการจ่ายจากกระเป๋าที่คู่กัน (reference_id เดียวกัน)
     *
     * ไม่มีรายการจ่ายคู่กัน = ลูกค้าจ่ายช่องทางอื่น (เช่น พร้อมเพย์) → ไม่ลดรายจ่ายกระเป๋า
     */
    public const REFUND_PAYMENT_REFERENCES = [
        'Order' => 'order',
        'fresh_market_refund' => 'fresh_market_payment',
        'brand_errand_refund' => 'brand_errand_payment',
        'service_booking_refund' => 'service_booking',
        'service_job_refund' => 'service_job_payment',
        'eve_product_refund' => 'eve_product_fee',
    ];

    protected $fillable = [
        'wallet_id',
        'user_id',
        'transaction_id',
        'type',
        'amount',
        'balance_before',
        'balance_after',
        'currency',
        'description',
        'reference_type',
        'reference_id',
        'related_wallet_id',
        'status',
        'ip_address',
        'user_agent',
        'metadata',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'metadata' => 'array',
        'completed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($transaction) {
            if (empty($transaction->transaction_id)) {
                $transaction->transaction_id = 'TXN'.strtoupper(Str::random(20));
            }
            if (empty($transaction->ip_address)) {
                $transaction->ip_address = request()->ip();
            }
            if (empty($transaction->user_agent)) {
                $transaction->user_agent = request()->userAgent();
            }
        });
    }

    /**
     * Get the wallet that owns the transaction
     */
    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Get the user that owns the transaction
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the related wallet (for transfers)
     */
    public function relatedWallet()
    {
        return $this->belongsTo(Wallet::class, 'related_wallet_id');
    }

    /**
     * รายการนี้เป็นเงินเข้าหรือไม่
     *
     * ประเภทที่ระบบไม่รู้จัก → เทียบยอดก่อน/หลัง (ไม่เดาว่าเป็นรายรับ)
     */
    public function isIncoming(): bool
    {
        if (in_array($this->type, self::INCOMING_TYPES, true)) {
            return true;
        }

        if (in_array($this->type, self::OUTGOING_TYPES, true)) {
            return false;
        }

        return (float) $this->balance_after > (float) $this->balance_before;
    }

    /**
     * เฉพาะเงินเข้า (กติกาเดียวกับ isIncoming)
     */
    public function scopeIncoming($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('type', self::INCOMING_TYPES)
                ->orWhere(function ($unknown) {
                    $unknown->whereNotIn('type', array_merge(self::INCOMING_TYPES, self::OUTGOING_TYPES))
                        ->whereColumn('balance_after', '>', 'balance_before');
                });
        });
    }

    /**
     * เฉพาะเงินออก (กติกาเดียวกับ isIncoming)
     */
    public function scopeOutgoing($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('type', self::OUTGOING_TYPES)
                ->orWhere(function ($unknown) {
                    $unknown->whereNotIn('type', array_merge(self::INCOMING_TYPES, self::OUTGOING_TYPES))
                        ->whereColumn('balance_after', '<=', 'balance_before');
                });
        });
    }

    /**
     * ประเภท + อ้างอิงนี้เป็น "เงินคืน" หรือไม่ (เงินคืนไม่ใช่รายได้)
     */
    public static function isRefundEntry(?string $type, ?string $referenceType): bool
    {
        return $type === 'refund'
            || ($type === 'deposit' && in_array($referenceType, self::REFUND_DEPOSIT_REFERENCES, true));
    }

    /**
     * รายการนี้เป็นเงินคืนหรือไม่
     */
    public function isRefund(): bool
    {
        return self::isRefundEntry($this->type, $this->reference_type);
    }

    /**
     * เฉพาะเงินคืน (กติกาเดียวกับ isRefund)
     */
    public function scopeRefunds($query)
    {
        return $query->where(function ($q) {
            $q->where('type', 'refund')
                ->orWhere(function ($deposit) {
                    $deposit->where('type', 'deposit')->whereIn('reference_type', self::REFUND_DEPOSIT_REFERENCES);
                });
        });
    }

    /**
     * ตัดเงินคืนออก (ใช้รวมรายรับ)
     */
    public function scopeNotRefunds($query)
    {
        return $query->where('type', '!=', 'refund')
            ->where(function ($q) {
                $q->where('type', '!=', 'deposit')
                    ->orWhereNull('reference_type')
                    ->orWhereNotIn('reference_type', self::REFUND_DEPOSIT_REFERENCES);
            });
    }

    /** สถานะของเงินที่ล็อกไว้ (null = รายการทั่วไป) — ดู WalletHoldService */
    public function holdState(): ?string
    {
        return is_array($this->metadata) && is_string($this->metadata['hold'] ?? null) ? $this->metadata['hold'] : null;
    }

    /**
     * Get transaction type icon
     */
    public function getTypeIconAttribute(): string
    {
        return match ($this->type) {
            'deposit' => '💵',
            'withdrawal' => '💸',
            'transfer_in' => '📥',
            'transfer_out' => '📤',
            'commission' => '💰',
            'refund' => '↩️',
            'fee' => '💳',
            'bonus' => '🎁',
            'cashback' => '💸',
            default => '📊',
        };
    }

    /**
     * Get transaction type label
     */
    public function getTypeLabelAttribute(): string
    {
        // ซื้อของไม่ใช่ "ถอนเงิน" หรือ "ค่าธรรมเนียม" — ป้ายตามเรื่องที่เกิดจริง
        if ($label = self::PURCHASE_LABELS[$this->reference_type] ?? null) {
            return $label;
        }
        if ($this->holdState() !== null) {
            return match (true) {
                $this->holdState() !== WalletHold::CAPTURED => 'ล็อกเงินไว้',
                $this->reference_type === 'service_job_payment' => 'จ่ายค่างาน',
                default => 'ค่าธรรมเนียม',
            };
        }
        if (! empty($this->metadata['hold_release'])) {
            return 'ปลดล็อกเงิน';
        }
        if ($this->reference_type === 'service_job_income') {
            return 'ค่างาน';
        }

        return match ($this->type) {
            'deposit' => 'ฝากเงิน',
            'withdrawal' => 'ถอนเงิน',
            'transfer_in' => 'รับโอน',
            'transfer_out' => 'โอนออก',
            'commission' => 'คอมมิชชั่น',
            'refund' => 'คืนเงิน',
            'fee' => 'ค่าธรรมเนียม',
            'bonus' => 'โบนัส',
            'cashback' => 'เงินคืน (Cashback)',
            default => 'อื่นๆ',
        };
    }

    /**
     * Get status badge color
     */
    public function getStatusColorAttribute(): string
    {
        if ($this->holdState() === WalletHold::HELD) {
            return 'yellow';
        }

        return match ($this->status) {
            'completed' => 'green',
            'processing' => 'yellow',
            'pending' => 'blue',
            'failed' => 'red',
            'cancelled' => 'gray',
            default => 'gray',
        };
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'completed' && $this->holdState() !== null) {
            return match ($this->holdState()) {
                WalletHold::HELD => 'ล็อกไว้',
                WalletHold::RELEASED => 'คืนแล้ว',
                default => 'จ่ายแล้ว',
            };
        }

        return match ($this->status) {
            'completed' => 'สำเร็จ',
            'processing' => 'กำลังดำเนินการ',
            'pending' => 'รอดำเนินการ',
            'failed' => 'ล้มเหลว',
            'cancelled' => 'ยกเลิก',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * Format amount with currency
     */
    public function getFormattedAmountAttribute(): string
    {
        $sign = $this->isIncoming() ? '+' : '-';

        return $sign.number_format(abs($this->amount), 2).' '.$this->currency;
    }

    /**
     * Check if transaction is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if transaction is pending
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if transaction is failed
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
