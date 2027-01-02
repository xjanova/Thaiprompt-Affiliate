<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ห้องประชุมไทยพร้อม
 *
 * @property int $id
 * @property string $code รหัสในลิงก์เชิญ
 * @property int $host_id หัวห้อง
 * @property string $title ชื่อห้อง
 * @property \Carbon\Carbon|null $starts_at เวลานัด
 * @property string $status open · live · closing · ended
 * @property string $theme royal · pavilion · market
 * @property bool $waiting_room ต้องรอหัวห้องอนุมัติก่อนเข้า
 * @property bool $mute_on_join ปิดไมค์ทุกคนตอนเข้าห้อง
 * @property bool $allow_unmute สมาชิกเปิดไมค์เองได้
 * @property bool $allow_camera สมาชิกเปิดกล้องได้
 * @property bool $allow_share สมาชิกแชร์หน้าจอได้
 * @property bool $allow_chat สมาชิกพิมพ์แชทได้
 * @property bool $locked ปิดรับคนใหม่
 * @property bool $multi_device ไอดีเดียวเข้าห้องพร้อมกันได้หลายเครื่อง
 * @property bool $spotlight จอใหญ่ตามคนที่กำลังพูด ทุกคนเห็นเหมือนกัน
 * @property array<string, mixed>|null $clip คลิป YouTube ที่กำลังฉาย (โครงสร้างอยู่ที่ MeetingClips)
 * @property array<string, mixed>|null $activities โพล วงล้อ และจับเวลาพูด (โครงสร้างอยู่ที่ MeetingActivities)
 * @property \Carbon\Carbon|null $reminded_at ส่งแจ้งเตือนก่อนประชุมแล้ว
 */
class MeetingRoom extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_LIVE = 'live';

    public const STATUS_CLOSING = 'closing';

    public const STATUS_ENDED = 'ended';

    /** ธีมที่หัวห้องเลือกได้ */
    public const THEMES = [
        'royal' => 'คืนทองหรู',
        'pavilion' => 'ศาลากลางน้ำ',
        'market' => 'ตลาดยามเช้า',
    ];

    /** สวิตช์ที่หัวห้องปรับได้ */
    public const SWITCHES = [
        'waiting_room', 'mute_on_join', 'allow_unmute', 'allow_camera', 'allow_share', 'allow_chat', 'locked', 'multi_device', 'spotlight',
    ];

    protected $fillable = [
        'code', 'host_id', 'title', 'starts_at', 'status', 'theme', 'duration_minutes', 'expected_people',
        'waiting_room', 'mute_on_join', 'allow_unmute', 'allow_camera', 'allow_share', 'allow_chat', 'locked', 'multi_device', 'spotlight',
        'slides_path', 'slides_name', 'slides_page', 'slides_showing', 'clip', 'activities', 'reminded_at', 'started_at', 'ended_at',
    ];

    protected $attributes = [
        'multi_device' => true,
        'spotlight' => false,
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'waiting_room' => 'boolean',
        'mute_on_join' => 'boolean',
        'allow_unmute' => 'boolean',
        'allow_camera' => 'boolean',
        'allow_share' => 'boolean',
        'allow_chat' => 'boolean',
        'locked' => 'boolean',
        'multi_device' => 'boolean',
        'spotlight' => 'boolean',
        'slides_showing' => 'boolean',
        'slides_page' => 'integer',
        'clip' => 'array',
        'activities' => 'array',
        'reminded_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function isEnded(): bool
    {
        return $this->status === self::STATUS_ENDED;
    }

    public function isClosing(): bool
    {
        return $this->status === self::STATUS_CLOSING;
    }

    public function pastBookingDay(): bool
    {
        return ($this->starts_at ?? $this->created_at)->isBefore(today());
    }

    /** เมื่อยังไม่มีข้อมูลรีเลย์ ให้ตรวจห้อง live อีกครั้งก่อนออกบัตรข้ามวัน */
    public function bookingExpired(?bool $occupied = null): bool
    {
        return $this->pastBookingDay() && ($this->status !== self::STATUS_LIVE || $occupied === false);
    }

    /** นับห้องทันทีตามวันสร้าง ยกเลิกก่อนมีคนเข้าไม่กินโควตา */
    public function scopeScheduledBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where(fn ($q) => $q->where('status', '!=', self::STATUS_ENDED)
            ->orWhereNotNull('started_at')
            ->orWhereHas('participants', fn ($p) => $p->whereNotNull('joined_at')))
            ->where(fn ($q) => $q->where(fn ($booked) => $booked->where('starts_at', '>=', $from)->where('starts_at', '<', $until))
                ->orWhere(fn ($instant) => $instant->whereNull('starts_at')->where('created_at', '>=', $from)->where('created_at', '<', $until)));
    }

    /** ชื่อห้องบนรีเลย์ */
    public function relayName(): string
    {
        return 'meet-'.$this->code;
    }

    /** ลิงก์เชิญ — LINE เปิดในเบราว์เซอร์ของเครื่อง เพราะเบราว์เซอร์ใน LINE มักไม่ให้ใช้กล้องและไมค์ */
    public function inviteUrl(): string
    {
        return route('meeting.show', ['room' => $this->code, 'openExternalBrowser' => 1]);
    }

    /**
     * สถานะห้องที่ทุกคนในห้องเห็นตรงกัน (ส่งไปกับ metadata ของห้องบนรีเลย์)
     *
     * @return array<string, mixed>
     */
    public function sharedState(): array
    {
        $state = ['title' => $this->title, 'theme' => $this->theme];
        foreach (self::SWITCHES as $key) {
            $state[$key] = (bool) $this->{$key};
        }
        $state['slides'] = $this->slides_path ? [
            'url' => route('meeting.slides', ['room' => $this->code, 'v' => substr(md5($this->slides_path), 0, 10)], false),
            'name' => $this->slides_name,
            'page' => max(1, (int) $this->slides_page),
            'showing' => (bool) $this->slides_showing,
        ] : null;
        // รายการที่ฉายไปแล้วใช้สุ่มฝั่งเซิร์ฟเวอร์เท่านั้น
        $state['clip'] = $this->clip ? array_diff_key($this->clip, ['seen' => 1]) : null;
        foreach (['poll', 'draw', 'timer'] as $key) {
            $state[$key] = $this->activities[$key] ?? null;
        }
        // ชื่อคนที่ได้ไปแล้ว (ไม่ส่งไอดี) แสดงเฉพาะตอนวงล้ออยู่บนจอ
        $state['won'] = $state['draw'] ? array_slice(array_column($this->activities['won'] ?? [], 'name'), -10) : [];

        return $state;
    }
}
