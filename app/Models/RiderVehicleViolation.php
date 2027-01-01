<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * บันทึกที่แอดมินตรวจพบว่าไรเดอร์ใช้รถไม่ตรงกับคันที่ลงทะเบียน
 *
 * @property int $id
 * @property int $rider_id
 * @property string $penalty block|ban
 * @property string|null $registered_vehicle รถที่ลงทะเบียนไว้ตอนตรวจพบ
 * @property string|null $note สิ่งที่ตรวจพบ
 * @property \Carbon\Carbon|null $blocked_until
 * @property int|null $recorded_by
 * @property \Carbon\Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 */
class RiderVehicleViolation extends Model
{
    public const PENALTY_BLOCK = 'block';

    public const PENALTY_BAN = 'ban';

    protected $table = 'rider_vehicle_violations';

    protected $fillable = [
        'rider_id', 'penalty', 'registered_vehicle', 'note', 'blocked_until', 'recorded_by', 'cancelled_at', 'cancelled_by',
    ];

    protected $casts = [
        'blocked_until' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** รายการที่ยังนับโทษอยู่ (ไม่ถูกแอดมินยกเลิก) */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
