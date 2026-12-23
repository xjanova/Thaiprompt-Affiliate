<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ช่วงเวลาที่ผู้จัดการเขตดูแลอำเภอหนึ่ง (เขียนจาก ZoneMapService ตอนจอง/ยกเลิก)
 *
 * @property int $id
 * @property string $amp_code รหัสอำเภอ 4 หลัก
 * @property int $user_id
 * @property \Carbon\Carbon $started_at
 * @property \Carbon\Carbon|null $ended_at null = ยังดูแลอยู่
 */
class ZoneClaimPeriod extends Model
{
    protected $table = 'zone_claim_periods';

    protected $fillable = [
        'amp_code',
        'user_id',
        'started_at',
        'ended_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * ผู้ดูแลเขตในช่วงนั้น
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
