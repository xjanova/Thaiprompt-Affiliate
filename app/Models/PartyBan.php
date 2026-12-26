<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * แอดมินแบนผู้ใช้ "ในบทบาทหนึ่ง" ทั้งแพลตฟอร์ม (buyer / store / rider)
 *
 * มีผลเมื่อ lifted_at = null และ (banned_until = null หรือยังไม่ถึง)
 * banned_until = null หมายถึงแบนถาวร
 *
 * @property int $id
 * @property int $user_id
 * @property string $role
 * @property string $reason
 * @property \Carbon\Carbon|null $banned_until
 * @property int|null $admin_id
 * @property \Carbon\Carbon|null $lifted_at
 * @property int|null $lifted_by
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class PartyBan extends Model
{
    protected $table = 'party_bans';

    protected $fillable = [
        'user_id',
        'role',
        'reason',
        'banned_until',
        'admin_id',
        'lifted_at',
        'lifted_by',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'banned_until' => 'datetime',
        'lifted_at' => 'datetime',
        'admin_id' => 'integer',
        'lifted_by' => 'integer',
    ];

    /**
     * ผู้ถูกแบน
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * แอดมินที่แบน
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * แอดมินที่ปลดแบน
     */
    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    /**
     * Scope: แบนที่ยังมีผล
     */
    public function scopeActive($query)
    {
        return $query->whereNull('lifted_at')
            ->where(function ($q) {
                $q->whereNull('banned_until')->orWhere('banned_until', '>', now());
            });
    }

    /**
     * ยังมีผลอยู่หรือไม่
     */
    public function isActive(): bool
    {
        return $this->lifted_at === null && ($this->banned_until === null || $this->banned_until->isFuture());
    }
}
