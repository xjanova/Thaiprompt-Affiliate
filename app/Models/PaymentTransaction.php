<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'user_id',
        'store_id',
        'type',
        'payment_method',
        'status',
        'amount',
        'currency',
        'order_id',
        'wallet_transaction_id',
        'gateway',
        'gateway_transaction_id',
        'gateway_response',
        'promptpay_qr_code',
        'promptpay_ref_no',
        'metadata',
        'notes',
        'paid_at',
        'expired_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gateway_response' => 'array',
        'metadata' => 'array',
        'paid_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->transaction_id)) {
                $model->transaction_id = self::generateBillReference($model->store_id);
            }
        });

        // Auto-generate unique amount สำหรับ SMS Checker matching
        // ทำงานหลังจาก transaction ถูกสร้างเสร็จ (มี ID แล้ว)
        static::created(function ($model) {
            $model->generateUniqueAmountIfNeeded();
        });

        // 💳 (2026-12-22) บิลเลิกรอจ่าย (ยกเลิก/หมดเวลา/ถูกปฏิเสธ) ไม่ว่าจากทางไหน → ปิดหน้าจ่ายบัตรที่เปิดค้างด้วย
        static::updated(function ($model) {
            if ($model->wasChanged('status') && in_array($model->status, ['failed', 'cancelled'], true)) {
                $model->closeCardPage();
            }
        });
    }

    /**
     * 💳 (2026-12-22) สั่งปิดหน้าจ่ายบัตรของ Stripe ที่ผูกกับบิลนี้ (ทำในคิวหลังบันทึกสำเร็จ)
     *
     * ไม่ปิด = ลูกค้ายังรูดบัตรให้บิลที่ปิดแล้วได้อีกราว 31 นาที · บิลที่ไม่ได้จ่ายผ่านหน้าบัตร = ไม่ทำอะไร
     */
    public function closeCardPage(): void
    {
        $sessionId = (string) $this->gateway_transaction_id;
        if ($this->type !== 'order_payment' || $this->gateway !== 'stripe' || ! str_starts_with($sessionId, 'cs_')
            || data_get($this->metadata, 'stripe_session_expired')) {
            return;
        }

        \App\Jobs\CloseStripeCheckoutSessionJob::dispatch($sessionId)->afterCommit();
    }

    /**
     * 🔔 (2026-12-22) จองสิทธิ์แจ้งแอดมินเรื่องเงินก้อนนี้ — true เฉพาะครั้งแรก
     *
     * เงินที่ใช้กับออเดอร์ไม่ได้ถูกพบซ้ำได้หลายทาง (webhook · หน้ากลับจากบัตร · ตัวสำรองทุก 5 นาที)
     * เดิมแอดมินทุกคนได้แจ้งเตือนเรื่องเดิมซ้ำทุกรอบ
     *
     * @param  string  $moneyRef  เลขรับเงินของผู้ให้บริการ หรือคำที่ระบุก้อนเงินนั้น
     */
    public function claimMoneyReport(string $moneyRef): bool
    {
        return DB::transaction(function () use ($moneyRef) {
            $locked = static::whereKey($this->getKey())->lockForUpdate()->first();
            $reported = (array) data_get($locked?->metadata, 'reported_payments', []);
            if (! $locked || in_array($moneyRef, $reported, true)) {
                return false;
            }

            $locked->update(['metadata' => array_merge($locked->metadata ?? [], ['reported_payments' => [...$reported, $moneyRef]])]);

            return true;
        });
    }

    /**
     * สร้างเลขที่บิล (transaction_id) ตาม store prefix
     *
     * - Platform store (admin) → PRE-{YYMMDD}-{XXXXX}
     * - Vendor store            → SEL-{storeId}-{YYMMDD}-{XXXXX}
     * - Legacy (backward compat) → TXN-{random12} (เมื่อ store_id = null)
     */
    public static function generateBillReference(?int $storeId): string
    {
        $datePart = now()->format('ymd');
        $platformStoreId = VendorStore::getPlatformStoreId();

        if ($storeId === null || (int) $storeId === (int) $platformStoreId) {
            $prefix = 'PRE';
        } else {
            $prefix = "SEL-{$storeId}";
        }

        for ($i = 0; $i < 10; $i++) {
            $random = strtoupper(Str::random(5));
            $ref = "{$prefix}-{$datePart}-{$random}";
            if (! self::where('transaction_id', $ref)->exists()) {
                return $ref;
            }
        }

        // Fallback: ใช้ microtime
        $uniquePart = strtoupper(substr(md5(microtime()), 0, 5));

        return "{$prefix}-{$datePart}-{$uniquePart}";
    }

    /**
     * สร้าง unique amount (เพิ่มทศนิยม) สำหรับ SMS Checker auto-matching
     *
     * เฉพาะ promptpay/bank_transfer ที่ status = pending
     * และยังไม่มี unique amount (ไม่มี unique_amount_id ใน metadata)
     */
    public function generateUniqueAmountIfNeeded(): void
    {
        // เฉพาะ promptpay และ bank_transfer
        if (! in_array($this->payment_method, ['promptpay', 'bank_transfer'])) {
            return;
        }

        // เฉพาะ pending transactions
        if ($this->status !== 'pending') {
            return;
        }

        // ตรวจสอบว่ายังไม่มี unique amount
        $metadata = $this->metadata ?? [];
        if (! empty($metadata['unique_amount_id'])) {
            return; // มี unique amount แล้ว
        }

        // ตรวจสอบว่า SMS Checker เปิดใช้งาน
        if (! config('smschecker.enabled', true)) {
            // ตรวจสอบแบบ fallback
            try {
                $hasDevice = SmsCheckerDevice::where('status', 'active')->exists();
                if (! $hasDevice) {
                    return;
                }
            } catch (\Exception $e) {
                return;
            }
        }

        try {
            $uniqueAmount = UniquePaymentAmount::generate(
                (float) $this->amount,
                $this->id,
                $this->type ?? 'order_payment',
                config('smschecker.unique_amount_expiry', 30)
            );

            if ($uniqueAmount) {
                // เก็บยอดเดิมใน metadata แล้วอัพเดทยอดชำระเป็น unique amount
                $metadata['original_amount'] = (float) $this->amount;
                $metadata['unique_amount_id'] = $uniqueAmount->id;
                $metadata['decimal_suffix'] = $uniqueAmount->decimal_suffix;

                // ใช้ update แบบ silent เพื่อไม่ trigger events ซ้ำ
                static::withoutEvents(function () use ($uniqueAmount, $metadata) {
                    $this->update([
                        'amount' => $uniqueAmount->unique_amount,
                        'metadata' => $metadata,
                    ]);
                });

                Log::info('SMS Checker: Auto-generated unique amount on create', [
                    'transaction_id' => $this->id,
                    'original_amount' => $metadata['original_amount'],
                    'unique_amount' => $uniqueAmount->unique_amount,
                    'suffix' => $uniqueAmount->decimal_suffix,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('SMS Checker: Failed to generate unique amount on create', [
                'transaction_id' => $this->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ยอดบิลก่อนเติมเศษสตางค์ของ SMS Checker (ใช้เทียบยอดต่ำสุด/สูงสุด — เศษสตางค์ที่ระบบเติมเองต้องไม่ทำให้บิลพอดีเพดานจ่ายไม่ได้)
     */
    public function billAmount(): float
    {
        return round((float) data_get($this->metadata, 'original_amount', $this->amount), 2);
    }

    /**
     * Get the user that owns the transaction
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the order associated with the transaction
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the wallet transaction
     */
    public function walletTransaction()
    {
        return $this->belongsTo(WalletTransaction::class);
    }

    /**
     * UniquePaymentAmount ที่เชื่อมโยง (ใช้สำหรับ SMS Checker matching)
     *
     * UniquePaymentAmount.transaction_id → PaymentTransaction.id
     */
    public function uniquePaymentAmount()
    {
        return $this->hasOne(UniquePaymentAmount::class, 'transaction_id');
    }

    /**
     * Scope for pending transactions
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for completed transactions
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope for failed transactions
     */
    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    /**
     * Mark transaction as completed
     *
     * ตรวจสอบ status transition: เฉพาะ pending/processing เท่านั้นที่สามารถ complete ได้
     */
    public function markAsCompleted()
    {
        // ป้องกันการ complete transaction ที่ failed/cancelled/refunded
        if (! in_array($this->status, ['pending', 'processing'])) {
            Log::warning('PaymentTransaction: พยายาม complete transaction ที่ไม่ใช่ pending/processing', [
                'transaction_id' => $this->transaction_id,
                'current_status' => $this->status,
            ]);

            return;
        }

        $this->update([
            'status' => 'completed',
            'paid_at' => now(),
        ]);
    }

    /**
     * Mark transaction as failed
     *
     * 🔒 (2026-12-22) เปลี่ยนได้เฉพาะบิลที่ยังรอจ่าย — เทียบกับสถานะล่าสุดในฐานข้อมูล ไม่ใช่สำเนาที่โหลดไว้
     *    เดิมสำเนาเก่าทับบิลที่เพิ่งจ่ายสำเร็จเป็น failed ได้ แล้วบิลเดิมถูกเปิดให้เติม/รับเงินซ้ำ
     *
     * @return bool true = เปลี่ยนเป็น failed ในคำสั่งนี้
     */
    public function markAsFailed($reason = null)
    {
        $changed = static::whereKey($this->getKey())
            ->whereIn('status', ['pending', 'processing'])
            ->update([
                'status' => 'failed',
                'notes' => $reason,
                'updated_at' => now(),
            ]) > 0;

        if (! $changed) {
            Log::warning('PaymentTransaction: ไม่ตั้งเป็น failed เพราะบิลไม่ได้รอจ่ายแล้ว', [
                'transaction_id' => $this->transaction_id,
                'reason' => $reason,
            ]);
        }

        $this->refresh();

        if ($changed) {
            $this->closeCardPage(); // แก้ผ่าน query จึงไม่ผ่าน event updated ด้านบน
        }

        return $changed;
    }

    /**
     * Check if transaction is expired
     */
    public function isExpired()
    {
        return $this->expired_at && $this->expired_at->isPast();
    }

    /**
     * Check if transaction is completed
     */
    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    /**
     * Check if transaction is pending
     */
    public function isPending()
    {
        return $this->status === 'pending';
    }
}
