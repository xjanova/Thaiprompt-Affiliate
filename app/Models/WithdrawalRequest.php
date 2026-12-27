<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class WithdrawalRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'wallet_id',
        'request_id',
        'amount',
        'fee',
        'tax',
        'net_amount',
        'currency',
        'status',
        'payout_date',
        'payment_method_id',
        'payment_type',
        'payment_details',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'transfer_slip',
        'transfer_completed_at',
        'transfer_note',
        'user_note',
        'admin_note',
        'metadata',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'tax' => 'decimal:2',
        'net_amount' => 'decimal:2',
        // สองช่องนี้คิดจากเซิร์ฟเวอร์เท่านั้น — ตั้งใจไม่ใส่ใน $fillable
        'tax_platform_share' => 'decimal:2',
        'tax_breakdown' => 'array',
        'payment_details' => 'array',
        'payout_date' => 'date:Y-m-d',
        'metadata' => 'array',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'transfer_completed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($request) {
            if (empty($request->request_id)) {
                $request->request_id = 'WDR'.strtoupper(Str::random(20));
            }
            if (empty($request->ip_address)) {
                $request->ip_address = request()->ip();
            }
            if (empty($request->user_agent)) {
                $request->user_agent = request()->userAgent();
            }
        });
    }

    /**
     * Get the user that owns the withdrawal request
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the wallet
     */
    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * ชื่อกระเป๋าที่ถอน (ส่วนตัว / ร้านตลาดไทยพร้อม / ร้าน e-commerce / ไรเดอร์)
     */
    public function getWalletLabelAttribute(): string
    {
        return $this->wallet?->type_label ?? 'กระเป๋าส่วนตัว';
    }

    /**
     * Get the payment method
     *
     * withTrashed: ผู้ใช้ลบบัญชีรับเงินได้หลังรายการจบ — ประวัติ/หน้าแอดมินยังต้องเห็นว่าโอนไปบัญชีไหน
     * (คำขอที่ยังไม่จบใช้บัญชีที่ถูกลบไม่ได้ — PayoutAccountVerificationService::approvalBlockedReason)
     */
    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class)->withTrashed();
    }

    /**
     * Get the admin who approved
     */
    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the admin who rejected
     */
    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * ภาษีแยกตามที่มาของเงินเป็นข้อความ (หนึ่งบรรทัดต่อที่มา) — ใช้ในประวัติถอนของสมาชิก ร้านค้า และหน้าตรวจของแอดมิน
     * ตัวเลขมาจากที่บันทึกไว้ตอนยื่นคำขอ ไม่คิดใหม่ · คำขอเก่าที่ไม่มีรายละเอียด = []
     *
     * @return array<int, string>
     */
    public function taxLineTexts(): array
    {
        $lines = is_array($this->tax_breakdown) ? $this->tax_breakdown : [];

        return array_values(array_map(function (array $line): string {
            $rate = (float) ($line['rate'] ?? 0);
            $platform = (float) ($line['platform_share'] ?? 0);

            return ($line['label'] ?? 'รายได้').' ฿'.number_format((float) ($line['amount'] ?? 0), 2)
                .($rate > 0 ? ' หักภาษี '.rtrim(rtrim(number_format($rate, 2), '0'), '.').'% = ฿'.number_format((float) ($line['tax'] ?? 0), 2) : ' ไม่หักภาษี')
                .($platform > 0 ? ' (แพลตฟอร์มออกให้อีก ฿'.number_format($platform, 2).')' : '');
        }, array_filter($lines, 'is_array')));
    }

    /**
     * Check if request is pending
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if request is processing
     */
    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    /**
     * Check if request is approved
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if request is rejected
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * Check if request is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if request is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'รอดำเนินการ',
            'processing' => 'กำลังดำเนินการ',
            'approved' => 'อนุมัติแล้ว',
            'rejected' => 'ถูกปฏิเสธ',
            'cancelled' => 'ยกเลิก',
            'completed' => 'สำเร็จ',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * Get status color
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'yellow',
            'processing' => 'blue',
            'approved' => 'green',
            'rejected' => 'red',
            'cancelled' => 'gray',
            'completed' => 'green',
            default => 'gray',
        };
    }

    /**
     * Get payment type label
     */
    public function getPaymentTypeLabelAttribute(): string
    {
        return match ($this->payment_type) {
            'promptpay' => 'พร้อมเพย์',
            'bank_transfer' => 'โอนผ่านธนาคาร',
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            default => 'อื่นๆ',
        };
    }

    /**
     * Format amount with currency
     */
    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 2).' '.$this->currency;
    }

    /**
     * Format net amount with currency
     */
    public function getFormattedNetAmountAttribute(): string
    {
        return number_format($this->net_amount, 2).' '.$this->currency;
    }

    /**
     * Get transfer slip URL
     */
    public function getTransferSlipUrlAttribute(): ?string
    {
        return $this->transfer_slip ? asset('storage/'.$this->transfer_slip) : null;
    }

    /**
     * สถานะ "ยังไม่จบ" — หักเงินออกจากกระเป๋าแล้ว แต่ยังไม่โอน/ยังไม่คืน
     */
    public const OPEN_STATUSES = ['pending', 'approved', 'processing'];

    /**
     * เฉพาะคำขอที่ยังไม่จบ (รอตรวจ / อนุมัติแล้วรอโอน / กำลังโอน)
     */
    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /** ยังไม่จบ (กติกาเดียวกับ scopeOpen) — หน้าประวัติการถอนใช้ตัดสินป้าย "ถึงรอบ" */
    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * คำขอที่นับรวมในรอบโอนเดียวกันของกระเป๋านี้ (ไม่นับที่ยกเลิก/ปฏิเสธ)
     */
    public function scopeInRound($query, int $walletId, \DateTimeInterface $payoutDate)
    {
        return $query->where('wallet_id', $walletId)
            ->whereDate('payout_date', $payoutDate->format('Y-m-d'))
            ->whereNotIn('status', ['rejected', 'cancelled']);
    }

    /**
     * ถึงวันโอนแล้ว (คำขอก่อนมีรอบโอน payout_date = null ถือว่าถึงแล้ว)
     */
    public function scopeDue($query)
    {
        return $query->where(fn ($q) => $q->whereNull('payout_date')->orWhere('payout_date', '<=', today()->toDateString()));
    }

    public function isDue(): bool
    {
        return $this->payout_date === null || $this->payout_date->lte(today());
    }

    /**
     * วันโอนเป็นข้อความ (null = คำขอเก่าที่ไม่มีรอบ)
     */
    public function getPayoutDateTextAttribute(): ?string
    {
        return $this->payout_date ? \App\Support\Wallet\PayoutRound::dateText($this->payout_date) : null;
    }

    /**
     * Scope for pending requests
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for processing requests
     */
    public function scopeProcessing($query)
    {
        return $query->where('status', 'processing');
    }

    /**
     * Scope for approved requests
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for completed requests
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope for rejected requests
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * เทียบชื่อบัญชีรับเงินกับชื่อจากบัตร (KYC) — กติกา: ต้องเป็นชื่อเดียวกัน
     *
     * ตัดคำนำหน้า/ช่องว่างก่อนเทียบ ด้วยสูตรกลางเดียวกับ KycAutoCheckService
     *
     * @return array{kyc_name: string, matched: bool|null} matched = null เมื่อขาดชื่อฝั่งใดฝั่งหนึ่ง (เทียบไม่ได้)
     */
    public function accountNameCheck(): array
    {
        $kycName = trim(($this->user->thai_first_name ?? '').' '.($this->user->thai_last_name ?? ''));
        $accountName = (string) ($this->paymentMethod->account_name ?? '');
        $normalize = fn (string $s): string => str_replace(' ', '', \App\Services\KycAutoCheckService::normalizeName($s));

        return [
            'kyc_name' => $kycName,
            'matched' => $kycName !== '' && $accountName !== '' ? $normalize($kycName) === $normalize($accountName) : null,
        ];
    }
}
