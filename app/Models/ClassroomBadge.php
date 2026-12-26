<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🏅 ตราสัญลักษณ์ห้องเรียน + กติกาการได้รับ (ระบบตรวจให้อัตโนมัติหลังเรียน/สอบ)
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $icon
 * @property string $color
 * @property string $rule
 * @property int $threshold
 * @property int|null $course_id
 * @property int $xp_reward
 * @property bool $is_active
 * @property int $sort_order
 */
class ClassroomBadge extends Model
{
    public const RULE_LESSONS = 'lessons_completed';

    public const RULE_COURSES = 'courses_completed';

    public const RULE_COURSE = 'course_completed';

    public const RULE_EXERCISES = 'exercises_passed';

    public const RULE_PERFECT = 'perfect_exam';

    public const RULE_STREAK = 'streak_days';

    public const RULE_XP = 'xp_total';

    /** กติกาทั้งหมด + คำอธิบายภาษาไทย (ใช้ในฟอร์มหลังบ้าน) */
    public const RULES = [
        self::RULE_LESSONS => 'เรียนจบครบ N บท',
        self::RULE_EXERCISES => 'ทำแบบฝึกหัดผ่านครบ N บท',
        self::RULE_COURSES => 'เรียนจบครบ N หลักสูตร',
        self::RULE_COURSE => 'เรียนจบหลักสูตรที่เลือก',
        self::RULE_PERFECT => 'สอบท้ายหลักสูตรได้คะแนนเต็ม N ครั้ง',
        self::RULE_STREAK => 'เรียนต่อเนื่อง N วันติดกัน',
        self::RULE_XP => 'สะสม XP ครบ N',
    ];

    public const COLORS = ['amber', 'teal', 'violet', 'rose', 'sky', 'emerald'];

    protected $table = 'classroom_badges';

    protected $fillable = ['key', 'name', 'description', 'icon', 'color', 'rule', 'threshold', 'course_id', 'xp_reward', 'is_active', 'sort_order'];

    protected $casts = [
        'threshold' => 'integer',
        'course_id' => 'integer',
        'xp_reward' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }

    public function awards(): HasMany
    {
        return $this->hasMany(ClassroomUserBadge::class, 'badge_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function ruleLabel(): string
    {
        $label = self::RULES[$this->rule] ?? $this->rule;

        return str_replace('N', (string) max(1, $this->threshold), $label);
    }
}
