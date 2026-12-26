<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🚨 สถานะการเตือนงานของแอปแอดมิน — 1 แถวต่อ 1 ชนิดงาน (ดู WorkAlertEngine)
 *
 * @property int $id
 * @property string $type ชนิดงาน (คีย์ใน WorkAlertCatalog::TYPES)
 * @property array<string, int>|null $known_items งานที่เคยเห็น → unix time ที่เห็นล่าสุด
 * @property string|null $alert_uid รหัสการเตือนรอบปัจจุบัน
 * @property array<int, string>|null $alert_items งานที่ทำให้เตือนรอบนี้
 * @property string $level alarm | notice
 * @property string|null $title
 * @property string|null $body
 * @property string|null $route หน้าในแอปที่เปิดเมื่อกดจัดการ
 * @property int $item_count งานค้างทั้งหมดของชนิดนี้ตอนเตือน
 * @property int $ring_count เตือนไปแล้วกี่ครั้งในรอบนี้
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $last_sent_at
 * @property int|null $claimed_by แอดมินที่กดจัดการ
 * @property \Carbon\Carbon|null $claimed_at
 * @property \Carbon\Carbon|null $reminded_at
 * @property \Carbon\Carbon|null $closed_at งานรอบนี้หมดแล้ว
 */
class AdminWorkAlert extends Model
{
    /**
     * ชื่อตาราง
     *
     * @var string
     */
    protected $table = 'admin_work_alerts';

    /**
     * ไม่มีทางเข้าจากผู้ใช้ — เขียนจาก WorkAlertEngine เท่านั้น
     *
     * @var array<int, string>
     */
    protected $guarded = ['id'];

    /**
     * การ cast ประเภทข้อมูล
     *
     * @var array<string, string>
     */
    protected $casts = [
        'known_items' => 'array',
        'alert_items' => 'array',
        'item_count' => 'integer',
        'ring_count' => 'integer',
        'claimed_by' => 'integer',
        'started_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'claimed_at' => 'datetime',
        'reminded_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /**
     * การเตือนที่งานยังไม่หมด
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('alert_uid')->whereNull('closed_at');
    }

    /**
     * งานรอบนี้ยังไม่หมด
     */
    public function isActive(): bool
    {
        return $this->alert_uid !== null && $this->closed_at === null;
    }

    /**
     * แอดมินที่กดจัดการ
     */
    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }
}
