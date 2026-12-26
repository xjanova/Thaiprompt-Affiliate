<?php

namespace App\Models;

use App\Services\Moderation\PartyCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * รายงานพฤติกรรมข้ามฝ่าย (ต้องมีธุรกรรมร่วมกัน)
 *
 * สถานะ: open (รอแอดมิน) → upheld (ยืนยัน) | dismissed (ไม่ผิด) | voided (แอดมินปลดคะแนน)
 * penalty_points = คะแนนที่หัก (ตั้งต้นตามหมวด แอดมินปรับได้ตอนยืนยัน) — นับเฉพาะ open/upheld
 *
 * @property int $id
 * @property int $reporter_user_id
 * @property string $reporter_role
 * @property int $target_user_id
 * @property string $target_role
 * @property string $category
 * @property string|null $detail
 * @property string $source_type
 * @property int $source_id
 * @property array|null $evidence
 * @property string $status
 * @property int $penalty_points
 * @property int|null $admin_id
 * @property string|null $admin_note
 * @property \Carbon\Carbon|null $resolved_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class PartyReport extends Model
{
    protected $table = 'party_reports';

    protected $fillable = [
        'reporter_user_id',
        'reporter_role',
        'target_user_id',
        'target_role',
        'category',
        'detail',
        'source_type',
        'source_id',
        'evidence',
        'status',
        'penalty_points',
        'admin_id',
        'admin_note',
        'resolved_at',
    ];

    protected $casts = [
        'reporter_user_id' => 'integer',
        'target_user_id' => 'integer',
        'source_id' => 'integer',
        'evidence' => 'array',
        'penalty_points' => 'integer',
        'admin_id' => 'integer',
        'resolved_at' => 'datetime',
    ];

    /**
     * ผู้รายงาน
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /**
     * ผู้ถูกรายงาน
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /**
     * แอดมินที่ตัดสิน
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Scope: รายงานที่ยังนับคะแนน (open + upheld)
     */
    public function scopeCounted($query)
    {
        return $query->whereIn('status', PartyCatalog::COUNTED_STATUSES);
    }

    /**
     * ชื่อหมวดภาษาไทย
     */
    public function getCategoryLabelAttribute(): string
    {
        return PartyCatalog::categoryLabel($this->target_role, $this->category);
    }

    /**
     * ชื่อสถานะภาษาไทย
     */
    public function getStatusLabelAttribute(): string
    {
        return PartyCatalog::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /**
     * ชื่อย่อของธุรกรรม (shop / fresh-market / rider-job)
     */
    public function getSourceAliasAttribute(): ?string
    {
        return PartyCatalog::sourceAlias($this->source_type);
    }
}
