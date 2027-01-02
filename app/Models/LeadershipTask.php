<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * งานที่ CEO มอบให้ผู้จัดการเขต
 *
 * @property int $id
 * @property string $batch
 * @property int $created_by
 * @property int $assigned_to
 * @property string $title
 * @property string|null $details
 * @property bool $urgent
 * @property \Carbon\Carbon|null $due_date
 * @property string $status todo · doing · done · cancelled
 * @property string|null $report
 * @property \Carbon\Carbon|null $done_at
 */
class LeadershipTask extends Model
{
    public const TODO = 'todo';

    public const DOING = 'doing';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const OPEN = [self::TODO, self::DOING];

    /** ป้ายสถานะ => [ข้อความ, โทนสีของ nvm-chip] */
    public const LABELS = [
        self::TODO => ['ยังไม่เริ่ม', 'warn'],
        self::DOING => ['กำลังทำ', 'info'],
        self::DONE => ['เสร็จแล้ว', 'ok'],
        self::CANCELLED => ['ยกเลิก', ''],
    ];

    protected $fillable = ['batch', 'created_by', 'assigned_to', 'title', 'details', 'urgent', 'due_date', 'status', 'report', 'done_at'];

    protected $casts = [
        'urgent' => 'boolean',
        'due_date' => 'date',
        'done_at' => 'datetime',
    ];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN)->where('due_date', '<', today());
    }

    /** ด่วนก่อน แล้วใกล้ครบกำหนดก่อน งานไม่มีกำหนดอยู่ท้าย */
    public function scopeByUrgency(Builder $query): Builder
    {
        return $query->orderByDesc('urgent')->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderByDesc('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null && $this->due_date->isBefore(today());
    }
}
