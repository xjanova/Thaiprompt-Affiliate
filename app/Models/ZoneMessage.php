<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ข้อความแชทระหว่างผู้จัดการเขต
 *
 * @property int $id
 * @property int $sender_id
 * @property int $recipient_id
 * @property string $body
 * @property string|null $amp_code อำเภอที่คุยถึง
 * @property \Carbon\Carbon|null $read_at
 */
class ZoneMessage extends Model
{
    protected $table = 'zone_messages';

    protected $fillable = [
        'sender_id',
        'recipient_id',
        'body',
        'amp_code',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    /**
     * ผู้ส่ง
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * ผู้รับ
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
