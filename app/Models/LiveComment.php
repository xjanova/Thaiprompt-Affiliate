<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คอมเมนต์ในไลฟ์
 *
 * @property int $id
 * @property int $live_session_id
 * @property int $user_id
 * @property string $body ข้อความ (ผ่านการกรองแล้ว แสดงผลต้อง escape เสมอ)
 * @property bool $is_seller เป็นข้อความของร้านเจ้าของไลฟ์
 * @property bool $is_hidden ร้านหรือแอดมินซ่อนแล้ว
 */
class LiveComment extends Model
{
    protected $table = 'live_comments';

    protected $fillable = [
        'live_session_id',
        'user_id',
        'body',
        'is_seller',
    ];

    protected $casts = [
        'is_seller' => 'boolean',
        'is_hidden' => 'boolean',
    ];

    /**
     * ไลฟ์ของคอมเมนต์นี้
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    /**
     * ผู้เขียนคอมเมนต์
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
