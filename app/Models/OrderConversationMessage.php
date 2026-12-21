<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ข้อความในห้องแชทออเดอร์
 *
 * type: text | image | voice | location | quick | call | system
 * sender_role: buyer | store | rider | system
 *
 * ไฟล์ (รูป/เสียง) เป็นไฟล์ส่วนตัว — เปิดผ่านลิงก์ลงชื่ออายุสั้นจาก OrderChatMediaStorage เท่านั้น
 * ไฟล์ถูกลบอัตโนมัติหลัง N วัน (order-chat:purge-media) → media_deleted_at มีค่า, media_path = null
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $sender_user_id
 * @property string $sender_role
 * @property string $type
 * @property string|null $body
 * @property string|null $media_disk
 * @property string|null $media_path
 * @property string|null $media_mime
 * @property int|null $media_size
 * @property int|null $media_duration_ms
 * @property \Illuminate\Support\Carbon|null $media_deleted_at
 * @property string|null $latitude
 * @property string|null $longitude
 * @property array|null $meta
 * @property string|null $client_uuid
 * @property \Illuminate\Support\Carbon|null $hidden_at
 */
class OrderConversationMessage extends Model
{
    public const TYPE_TEXT = 'text';

    public const TYPE_IMAGE = 'image';

    public const TYPE_VOICE = 'voice';

    public const TYPE_LOCATION = 'location';

    public const TYPE_QUICK = 'quick';

    public const TYPE_CALL = 'call';

    public const TYPE_SYSTEM = 'system';

    /** ชนิดที่ผู้ใช้ส่งเองได้ */
    public const USER_TYPES = [self::TYPE_TEXT, self::TYPE_IMAGE, self::TYPE_VOICE, self::TYPE_LOCATION, self::TYPE_QUICK];

    protected $table = 'order_conversation_messages';

    protected $fillable = [
        'conversation_id',
        'sender_user_id',
        'sender_role',
        'type',
        'body',
        'media_disk',
        'media_path',
        'media_mime',
        'media_size',
        'media_duration_ms',
        'media_deleted_at',
        'latitude',
        'longitude',
        'meta',
        'client_uuid',
        'hidden_at',
    ];

    protected $casts = [
        'conversation_id' => 'integer',
        'sender_user_id' => 'integer',
        'media_size' => 'integer',
        'media_duration_ms' => 'integer',
        'media_deleted_at' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'meta' => 'array',
        'hidden_at' => 'datetime',
    ];

    /**
     * ไม่ส่ง path ภายในของไฟล์ออกไปกับ toArray()/JSON
     *
     * @var array<int, string>
     */
    protected $hidden = ['media_path', 'media_disk', 'client_uuid'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(OrderConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id')->withTrashed();
    }

    /**
     * ข้อความนี้มีไฟล์ที่ยังเปิดได้อยู่หรือไม่
     */
    public function hasMedia(): bool
    {
        return $this->media_path !== null && $this->media_deleted_at === null;
    }
}
