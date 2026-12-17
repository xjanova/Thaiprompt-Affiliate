<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ผู้ใช้ที่ร้านห้ามคอมเมนต์ในไลฟ์ของร้าน
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property int|null $banned_by
 * @property string|null $reason
 */
class LiveCommentBan extends Model
{
    protected $table = 'live_comment_bans';

    protected $fillable = [
        'store_id',
        'user_id',
        'banned_by',
        'reason',
    ];

    /**
     * ผู้ใช้ที่ถูกห้าม
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
