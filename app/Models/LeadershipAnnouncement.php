<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * ประกาศจาก CEO ถึงผู้จัดการเขต
 *
 * @property int $id
 * @property string $batch
 * @property int $user_id
 * @property string $title
 * @property string $body
 * @property string $audience approved · all
 * @property bool $pinned
 */
class LeadershipAnnouncement extends Model
{
    public const APPROVED = 'approved';

    public const ALL = 'all';

    public const AUDIENCES = [
        self::APPROVED => 'ผู้จัดการเขตที่อนุมัติแล้ว',
        self::ALL => 'ทุกคนที่ดูแลเขต รวมที่รออนุมัติ',
    ];

    protected $fillable = ['batch', 'user_id', 'title', 'body', 'audience', 'pinned'];

    protected $casts = ['pinned' => 'boolean'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'leadership_announcement_reads', 'announcement_id', 'user_id')->withPivot('read_at');
    }

    /** ประกาศที่คนนี้มีสิทธิ์เห็น */
    public function scopeVisibleTo(Builder $query, bool $approved): Builder
    {
        return $query->when(! $approved, fn ($q) => $q->where('audience', self::ALL));
    }

    public function scopeUnreadBy(Builder $query, int $userId): Builder
    {
        return $query->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $userId));
    }
}
