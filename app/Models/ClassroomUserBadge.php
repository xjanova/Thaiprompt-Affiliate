<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🏅 ตราที่ผู้ใช้ได้รับแล้ว (1 แถวต่อ ผู้ใช้+ตรา)
 *
 * @property int $id
 * @property int $user_id
 * @property int $badge_id
 * @property \Illuminate\Support\Carbon|null $awarded_at
 */
class ClassroomUserBadge extends Model
{
    protected $table = 'classroom_user_badges';

    protected $fillable = ['user_id', 'badge_id', 'awarded_at'];

    protected $casts = [
        'user_id' => 'integer',
        'badge_id' => 'integer',
        'awarded_at' => 'datetime',
    ];

    public function badge(): BelongsTo
    {
        return $this->belongsTo(ClassroomBadge::class, 'badge_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
