<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * สายโทรเสียงผ่านระบบ (WebRTC) ระหว่างผู้ร่วมห้องแชทออเดอร์ 2 คน
 *
 * สถานะ (เปลี่ยนผ่าน App\Services\OrderChat\OrderCallService เท่านั้น):
 *   ringing  → accepted (ผู้รับกดรับ) | declined (ผู้รับปฏิเสธ) | cancelled (ผู้โทรวางก่อนรับ) | missed (ไม่รับจนหมดเวลา)
 *   accepted → ended (ฝั่งใดวาง / ครบเวลาสูงสุด / ฝั่งใดหายไป)
 *   ringing|accepted → failed (เชื่อมต่อเสียงไม่สำเร็จ)
 *
 * SDP/ICE เก็บไว้เชื่อมต่อเท่านั้น (ล้างทิ้งโดย order-chat:purge-media)
 * เสียงสนทนาอยู่ที่ OrderCallRecording — มีได้เฉพาะสายที่ recording_notice = true (จอสายบอกทั้งสองฝั่งแล้วว่าบันทึก)
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $caller_user_id
 * @property string $caller_role
 * @property int $callee_user_id
 * @property string $callee_role
 * @property string $status
 * @property string|null $offer_sdp
 * @property string|null $answer_sdp
 * @property \Illuminate\Support\Carbon|null $ring_expires_at
 * @property \Illuminate\Support\Carbon|null $accepted_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property string|null $end_reason
 * @property int $duration_seconds
 * @property int|null $ended_by_user_id
 * @property \Illuminate\Support\Carbon|null $caller_seen_at
 * @property \Illuminate\Support\Carbon|null $callee_seen_at
 * @property int|null $log_message_id
 * @property bool $recording_notice
 */
class OrderCall extends Model
{
    public const STATUS_RINGING = 'ringing';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_ENDED = 'ended';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_MISSED = 'missed';

    public const STATUS_FAILED = 'failed';

    /** สายที่ยังไม่จบ (ห้องหนึ่งมีได้ครั้งละสายเดียว) */
    public const ACTIVE_STATUSES = [self::STATUS_RINGING, self::STATUS_ACCEPTED];

    /** การเปลี่ยนสถานะที่อนุญาต */
    public const TRANSITIONS = [
        self::STATUS_RINGING => [self::STATUS_ACCEPTED, self::STATUS_DECLINED, self::STATUS_CANCELLED, self::STATUS_MISSED, self::STATUS_FAILED],
        self::STATUS_ACCEPTED => [self::STATUS_ENDED, self::STATUS_FAILED],
        self::STATUS_ENDED => [],
        self::STATUS_DECLINED => [],
        self::STATUS_CANCELLED => [],
        self::STATUS_MISSED => [],
        self::STATUS_FAILED => [],
    ];

    protected $table = 'order_calls';

    protected $fillable = [
        'conversation_id',
        'caller_user_id',
        'caller_role',
        'callee_user_id',
        'callee_role',
        'status',
        'offer_sdp',
        'answer_sdp',
        'ring_expires_at',
        'accepted_at',
        'ended_at',
        'end_reason',
        'duration_seconds',
        'ended_by_user_id',
        'caller_seen_at',
        'callee_seen_at',
        'log_message_id',
        'recording_notice',
    ];

    protected $casts = [
        'conversation_id' => 'integer',
        'caller_user_id' => 'integer',
        'callee_user_id' => 'integer',
        'ring_expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
        'ended_by_user_id' => 'integer',
        'caller_seen_at' => 'datetime',
        'callee_seen_at' => 'datetime',
        'log_message_id' => 'integer',
        'recording_notice' => 'boolean',
    ];

    /**
     * SDP ไม่ส่งออกไปกับ toArray() — ส่งเฉพาะคู่สายผ่าน OrderCallService::present()
     *
     * @var array<int, string>
     */
    protected $hidden = ['offer_sdp', 'answer_sdp'];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(OrderConversation::class, 'conversation_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(OrderCallCandidate::class, 'call_id');
    }

    public function recordings(): HasMany
    {
        return $this->hasMany(OrderCallRecording::class, 'call_id');
    }

    /**
     * ผู้ใช้คนนี้อยู่ในสายนี้หรือไม่
     */
    public function involves(int $userId): bool
    {
        return $userId > 0 && ($this->caller_user_id === $userId || $this->callee_user_id === $userId);
    }

    /**
     * อีกฝั่งของสาย (user_id)
     */
    public function otherPartyOf(int $userId): int
    {
        return $this->caller_user_id === $userId ? $this->callee_user_id : $this->caller_user_id;
    }
}
