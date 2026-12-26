<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * เงินสดที่ใส่เข้า / หยิบออกจากลิ้นชักระหว่างกะ (ไม่ใช่การขาย)
 *
 * @property int $id
 * @property int $pos_session_id
 * @property string $type in = ใส่เงินเข้า, out = หยิบเงินออก
 * @property string $amount
 * @property string $reason
 */
class PosCashMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    protected $fillable = [
        'pos_session_id',
        'store_id',
        'type',
        'amount',
        'reason',
        'user_id',
        'pos_staff_assignment_id',
        'client_ref',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * พนักงานที่กด (ลบพนักงานไปแล้วยังต้องเห็นชื่อในรายงานเก่า)
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(PosStaffAssignment::class, 'pos_staff_assignment_id')->withTrashed();
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_IN ? 'ใส่เงินเข้า' : 'หยิบเงินออก';
    }
}
