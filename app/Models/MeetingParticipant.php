<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ผู้เข้าประชุมหนึ่งคนในห้องหนึ่งห้อง
 *
 * @property int $id
 * @property int $meeting_room_id
 * @property int $user_id
 * @property string $role host · cohost · member
 * @property string $state waiting · admitted · denied · removed
 * @property bool|null $mic_allowed null = ตามกติกาห้อง
 * @property bool|null $share_allowed null = ตามกติกาห้อง
 */
class MeetingParticipant extends Model
{
    public const WAITING = 'waiting';

    public const ADMITTED = 'admitted';

    public const DENIED = 'denied';

    public const REMOVED = 'removed';

    protected $fillable = [
        'meeting_room_id', 'user_id', 'role', 'state', 'mic_allowed', 'share_allowed', 'joined_at', 'asked_at',
    ];

    protected $attributes = [
        'role' => 'member',
        'state' => self::WAITING,
    ];

    protected $casts = [
        'mic_allowed' => 'boolean',
        'share_allowed' => 'boolean',
        'joined_at' => 'datetime',
        'asked_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(MeetingRoom::class, 'meeting_room_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** หัวห้องหรือผู้ช่วยหัวห้อง */
    public function isModerator(): bool
    {
        return in_array($this->role, ['host', 'cohost'], true);
    }

    /** ชื่อประจำตัวบนรีเลย์ (ไม่เปิดเผยไอดีสมาชิก) — คนเดียวเข้าหลายเครื่อง = คนละชื่อ เช่น p12-a1b2c3d4 */
    public function identity(?string $device = null): string
    {
        return 'p'.$this->id.($device ? '-'.$device : '');
    }

    /** ชื่อบนรีเลย์นี้เป็นของผู้เข้าประชุมคนไหน (เครื่องใดก็ได้) */
    public static function idFromIdentity(string $identity): int
    {
        return preg_match('/^p(\d+)(-|$)/', $identity, $found) ? (int) $found[1] : 0;
    }
}
