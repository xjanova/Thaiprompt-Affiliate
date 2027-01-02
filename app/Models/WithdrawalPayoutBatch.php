<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🏦 รอบโอนเงินถอนด้วยไฟล์ 1 ไฟล์ (SCB Business Anywhere → Import Files)
 */
class WithdrawalPayoutBatch extends Model
{
    public const PRODUCT_SCB = 'scb';

    public const PRODUCT_ORFT = 'orft';

    public const PRODUCT_PROMPTPAY = 'promptpay';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    /** บริการโอน => [ชื่อไทย, ปุ่มที่ต้องเลือกในเทมเพลต, รายการย่อยที่ต้องเลือกในเทมเพลต] */
    public const PRODUCTS = [
        self::PRODUCT_SCB => ['บัญชี SCB', 'SCB Transfer', '3rd Party Transfer'],
        self::PRODUCT_ORFT => ['ต่างธนาคาร เข้าทันที', 'Other Bank Transfer', 'Other Bank Transfer (ORFT)'],
        self::PRODUCT_PROMPTPAY => ['พร้อมเพย์', 'PromptPay', null],
    ];

    protected $fillable = [
        'batch_ref',
        'product',
        'status',
        'payer_account_no',
        'value_date',
        'items_count',
        'total_amount',
        'download_count',
        'first_downloaded_at',
        'closed_at',
        'created_by',
    ];

    protected $casts = [
        'value_date' => 'date:Y-m-d',
        'total_amount' => 'decimal:2',
        'first_downloaded_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function payouts(): HasMany
    {
        return $this->hasMany(WithdrawalPayout::class, 'batch_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function getProductLabelAttribute(): string
    {
        return self::PRODUCTS[$this->product][0] ?? $this->product;
    }

    public function getStatusLabelAttribute(): string
    {
        return match (true) {
            $this->status === self::STATUS_CLOSED => 'บันทึกผลครบแล้ว',
            $this->status === self::STATUS_CANCELLED => 'ยกเลิก',
            $this->first_downloaded_at === null => 'รอดาวน์โหลด',
            default => 'รอบันทึกผลโอน',
        };
    }
}
