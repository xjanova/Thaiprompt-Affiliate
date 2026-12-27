<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) หนึ่งใบต่อหนึ่งรายการโอน
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $source_type withdrawal|owner_payout
 * @property int $source_id
 * @property string $status awaiting = รอข้อมูล · issued = ออกแล้ว · cancelled = ยกเลิก
 * @property string|null $certificate_number
 * @property string $payee_kind
 * @property \Carbon\Carbon $paid_on
 * @property array<int, array{text: string, amount: float, tax: float, platform_tax: float}> $lines
 * @property string $income_total
 * @property string $tax_total
 * @property string $platform_tax
 * @property array<string, string|null>|null $payer
 * @property \Carbon\Carbon|null $issued_at
 */
class WithholdingCertificate extends Model
{
    public const AWAITING = 'awaiting';

    public const ISSUED = 'issued';

    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::AWAITING => 'รอข้อมูล',
        self::ISSUED => 'ออกแล้ว',
        self::CANCELLED => 'ยกเลิกแล้ว',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['payee_tax_id'];

    protected $casts = [
        'paid_on' => 'date',
        'lines' => 'array',
        'payer' => 'array',
        'income_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'platform_tax' => 'decimal:2',
        'payee_tax_id' => 'encrypted',
        'issued_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function isIssued(): bool
    {
        return $this->status === self::ISSUED;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** แบบที่บริษัทใช้ยื่นภาษีของใบนี้ */
    public function formLabel(): string
    {
        return $this->payee_kind === TaxPayeeProfile::COMPANY ? 'ภ.ง.ด.53' : 'ภ.ง.ด.3';
    }
}
