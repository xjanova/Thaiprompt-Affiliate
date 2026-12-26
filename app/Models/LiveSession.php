<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ไลฟ์สดขายของ 1 ครั้ง
 *
 * @property int $id
 * @property int $store_id ร้านเจ้าของไลฟ์
 * @property int $user_id ผู้ไลฟ์ (เจ้าของร้าน)
 * @property string $title ชื่อไลฟ์
 * @property string $status scheduled | live | ended | cancelled
 * @property string $ingest_mode rtmps | whip
 * @property string|null $cf_input_uid รหัส live input ของ Cloudflare Stream
 * @property string|null $cf_stream_key คีย์ส่งภาพ (เข้ารหัส ห้ามส่งให้คนดู)
 * @property \Carbon\Carbon|null $scheduled_at
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $ended_at
 */
class LiveSession extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_LIVE = 'live';

    public const STATUS_ENDED = 'ended';

    public const STATUS_CANCELLED = 'cancelled';

    public const INGEST_RTMPS = 'rtmps';

    public const INGEST_WHIP = 'whip';

    protected $table = 'live_sessions';

    protected $fillable = [
        'store_id',
        'user_id',
        'title',
        'description',
        'cover_image',
        'status',
        'ingest_mode',
        'scheduled_at',
        'comments_enabled',
    ];

    /**
     * คีย์และ URL ส่งภาพเป็นความลับของผู้ไลฟ์ — ซ่อนจาก toArray()/JSON เสมอ
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'cf_rtmps_url',
        'cf_stream_key',
        'cf_whip_url',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'recording_purged_at' => 'datetime',
        'followers_notified_at' => 'datetime',
        'comments_enabled' => 'boolean',
        'cf_rtmps_url' => 'encrypted',
        'cf_stream_key' => 'encrypted',
        'cf_whip_url' => 'encrypted',
        'viewer_count' => 'integer',
        'peak_viewers' => 'integer',
        'total_viewers' => 'integer',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
    ];

    /**
     * ร้านเจ้าของไลฟ์
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * ผู้ไลฟ์
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * สินค้าในไลฟ์ เรียงตามลำดับที่ร้านจัด
     */
    public function products(): HasMany
    {
        return $this->hasMany(LiveSessionProduct::class, 'live_session_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * คอมเมนต์ในไลฟ์
     */
    public function comments(): HasMany
    {
        return $this->hasMany(LiveComment::class, 'live_session_id');
    }

    /**
     * ปลายทางส่งต่อของไลฟ์นี้
     */
    public function outputs(): HasMany
    {
        return $this->hasMany(LiveSessionOutput::class, 'live_session_id');
    }

    /**
     * ออเดอร์ที่เกิดจากไลฟ์นี้
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'live_session_id');
    }

    /**
     * เฉพาะไลฟ์ที่กำลังออกอากาศ
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_LIVE);
    }

    public function isLive(): bool
    {
        return $this->status === self::STATUS_LIVE;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_ENDED, self::STATUS_CANCELLED], true);
    }

    /**
     * ส่งต่อไปแพลตฟอร์มอื่นได้เฉพาะโหมด RTMPS (ข้อจำกัดของ Cloudflare Stream)
     */
    public function supportsRestream(): bool
    {
        return $this->ingest_mode === self::INGEST_RTMPS;
    }

    /**
     * ที่อยู่เครื่องเล่นของ Cloudflare (iframe) — null เมื่อยังไม่ได้เตรียมช่องส่งภาพ หรือไฟล์อัดถูกลบแล้ว
     */
    public function playerUrl(): ?string
    {
        if (! $this->cf_input_uid || ! $this->cf_playback_host || $this->recording_purged_at) {
            return null;
        }

        return 'https://'.$this->cf_playback_host.'/'.$this->cf_input_uid.'/iframe';
    }

    /**
     * ที่อยู่ HLS สำหรับเครื่องเล่นของแอป (ใช้ได้เฉพาะโหมด RTMPS)
     */
    public function hlsUrl(): ?string
    {
        if (! $this->supportsRestream() || ! $this->cf_input_uid || ! $this->cf_playback_host || $this->recording_purged_at) {
            return null;
        }

        return 'https://'.$this->cf_playback_host.'/'.$this->cf_input_uid.'/manifest/video.m3u8';
    }
}
