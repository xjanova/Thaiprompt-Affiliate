<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * คำขอใบกำกับภาษี (VAT ที่แพลตฟอร์มชำระแทนร้านแล้ว) ของร้านที่จด VAT
 *
 * @property int $id
 * @property string $request_number
 * @property int $seller_id
 * @property int|null $store_id
 * @property \Carbon\Carbon $period_from
 * @property \Carbon\Carbon $period_to
 * @property int $record_count
 * @property string $sale_total
 * @property string $base_total
 * @property string $vat_total
 * @property string $tax_id
 * @property string $taxpayer_name
 * @property string $taxpayer_address
 * @property string|null $branch
 * @property string $status pending|issued|rejected|cancelled
 * @property string|null $document_number
 * @property \Carbon\Carbon|null $issued_at
 * @property int|null $issued_by
 * @property string|null $reject_reason
 * @property string|null $admin_note
 */
class TaxInvoiceRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'request_number',
        'seller_id',
        'store_id',
        'period_from',
        'period_to',
        'record_count',
        'sale_total',
        'base_total',
        'vat_total',
        'tax_id',
        'taxpayer_name',
        'taxpayer_address',
        'branch',
        'status',
        'document_number',
        'issued_at',
        'issued_by',
        'reject_reason',
        'admin_note',
    ];

    protected $casts = [
        'period_from' => 'date',
        'period_to' => 'date',
        'sale_total' => 'decimal:2',
        'base_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    /**
     * ชื่อสถานะภาษาไทย
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'รอตรวจสอบ',
            self::STATUS_ISSUED => 'ออกเอกสารแล้ว',
            self::STATUS_REJECTED => 'ไม่อนุมัติ',
            self::STATUS_CANCELLED => 'ยกเลิกแล้ว',
            default => $this->status,
        };
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * รายการ VAT ที่ผูกกับคำขอนี้
     */
    public function records(): HasMany
    {
        return $this->hasMany(PlatformVatRecord::class, 'tax_invoice_request_id');
    }
}
