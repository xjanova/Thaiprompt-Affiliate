<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * การบล็อกข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * แถวเป็นทางเดียว (ผู้บล็อก → ผู้ถูกบล็อก) แต่การใช้งานตรวจทั้งสองทางเสมอ
 * (PartyBlockService::isBlockedEitherWay / excludedRiderUserIds)
 *
 * @property int $id
 * @property int $blocker_user_id
 * @property string $blocker_role
 * @property int $blocked_user_id
 * @property string $blocked_role
 * @property string|null $reason
 * @property string|null $source_type
 * @property int|null $source_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class PartyBlock extends Model
{
    protected $table = 'party_blocks';

    protected $fillable = [
        'blocker_user_id',
        'blocker_role',
        'blocked_user_id',
        'blocked_role',
        'reason',
        'source_type',
        'source_id',
    ];

    protected $casts = [
        'blocker_user_id' => 'integer',
        'blocked_user_id' => 'integer',
        'source_id' => 'integer',
    ];

    /**
     * ผู้บล็อก
     */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_user_id');
    }

    /**
     * ผู้ถูกบล็อก
     */
    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id');
    }
}
