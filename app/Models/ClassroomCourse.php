<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🎓 คอร์สห้องเรียน
 *
 * - อบรมตามบทบาท (seller|rider|buyer): 1 คอร์สที่เปิดอยู่ต่อบทบาท · เรียนครบ → สอบผ่าน → ป้าย "ผ่านการอบรม"
 *   ร้านใหม่/ไรเดอร์ใหม่ต้องสอบผ่านก่อนเปิดร้าน/รับงาน (TrainingGate, 2026-12-25) · ผู้ซื้อ/พาร์ทเนอร์ไม่บังคับ
 * - หลักสูตรทั่วไป (role = general, 2026-12-20): มีได้หลายคอร์ส แบ่งหมวด/โมดูล · เรียนครบ (+สอบท้ายคอร์สถ้ามีข้อสอบ)
 *   → ใบประกาศ (ClassroomCertificate) + XP + ตราสัญลักษณ์
 *
 * @property int $id
 * @property string $role seller|rider|buyer|general
 * @property string $audience seller|rider|buyer|partner|all — กลุ่มผู้เรียน
 * @property string|null $seed_key คอร์สตั้งต้นจาก ClassroomCurriculumSeeder (กันใส่ซ้ำ)
 * @property int|null $category_id
 * @property string $level beginner|intermediate|advanced
 * @property string|null $cover_url
 * @property int $xp_reward XP เมื่อเรียนจบคอร์ส
 * @property bool $certificate_enabled ออกใบประกาศเมื่อเรียนจบ
 * @property bool $is_featured
 * @property string $title
 * @property string|null $description
 * @property string $rules_version รุ่นกติกา เช่น "2026-10"
 * @property int $question_count จำนวนข้อที่สุ่มต่อการสอบ
 * @property int $pass_score ตอบถูกขั้นต่ำเพื่อผ่าน
 * @property int $points_reward คะแนนความประพฤติเมื่อผ่านครั้งแรก
 * @property int $retry_cooldown_seconds ต้องรอกี่วินาทีหลังสอบไม่ผ่าน
 * @property bool $is_active
 * @property int $sort_order
 */
class ClassroomCourse extends Model
{
    public const ROLE_SELLER = 'seller';

    public const ROLE_RIDER = 'rider';

    public const ROLE_BUYER = 'buyer';

    /** (2026-12-20) พาร์ทเนอร์ = สมาชิกเครือข่ายแนะนำเพื่อน (แอฟฟิลิเอต) */
    public const ROLE_PARTNER = 'partner';

    /** หลักสูตรทั่วไป (ไม่ผูกบทบาท ไม่มีป้ายผ่านการอบรม) — มีได้หลายคอร์ส */
    public const ROLE_GENERAL = 'general';

    /** บทบาทที่มีป้าย "ผ่านการอบรม" (ลำดับที่แสดง) — ไม่รวม general */
    public const ROLES = [self::ROLE_SELLER, self::ROLE_RIDER, self::ROLE_BUYER, self::ROLE_PARTNER];

    /** บทบาทที่ต้องสอบผ่านก่อนเปิดร้าน / รับงาน (TrainingGate) */
    public const GATE_ROLES = [self::ROLE_SELLER, self::ROLE_RIDER];

    public const LEVELS = [
        'beginner' => 'ขั้นต้น',
        'intermediate' => 'ขั้นกลาง',
        'advanced' => 'ขั้นสูง',
    ];

    /** ชื่อบทบาทภาษาไทย */
    public const ROLE_LABELS = [
        self::ROLE_SELLER => 'ผู้ขาย',
        self::ROLE_RIDER => 'ไรเดอร์',
        self::ROLE_BUYER => 'ผู้ซื้อ',
        self::ROLE_PARTNER => 'พาร์ทเนอร์',
    ];

    /** ทุกกลุ่มผู้เรียน (หลักสูตรทั่วไปที่ไม่เจาะกลุ่ม) */
    public const AUDIENCE_ALL = 'all';

    /** ร้านในตลาดไทยพร้อม — เรียนคนละเส้นทางกับร้าน e-commerce (audience = seller) แต่ป้ายอบรมใช้คอร์สบทบาทผู้ขายเดียวกัน */
    public const AUDIENCE_MARKET = 'market';

    /**
     * กลุ่มผู้เรียน — หลักสูตรแยกกันตามกลุ่ม (เจ้าของสั่ง 2026-12-20: ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์)
     * คอร์สอบรมตามบทบาท audience = role เสมอ · หลักสูตรทั่วไปเลือกกลุ่มได้ หรือ all
     */
    public const AUDIENCES = [
        self::AUDIENCE_MARKET => 'ร้านตลาดไทยพร้อม',
        self::ROLE_SELLER => 'ร้าน e-commerce',
        self::ROLE_RIDER => 'ไรเดอร์',
        self::ROLE_BUYER => 'ผู้ซื้อ',
        self::ROLE_PARTNER => 'พาร์ทเนอร์',
        self::AUDIENCE_ALL => 'ทุกคน',
    ];

    protected $table = 'classroom_courses';

    protected $fillable = [
        'role',
        'audience',
        'seed_key',
        'category_id',
        'title',
        'description',
        'level',
        'cover_url',
        'rules_version',
        'question_count',
        'pass_score',
        'points_reward',
        'xp_reward',
        'certificate_enabled',
        'retry_cooldown_seconds',
        'is_active',
        'is_featured',
        'sort_order',
    ];

    protected $casts = [
        'question_count' => 'integer',
        'pass_score' => 'integer',
        'points_reward' => 'integer',
        'category_id' => 'integer',
        'xp_reward' => 'integer',
        'certificate_enabled' => 'boolean',
        'retry_cooldown_seconds' => 'integer',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function lessons(): HasMany
    {
        return $this->hasMany(ClassroomLesson::class, 'course_id');
    }

    /**
     * บทเรียนที่เปิดอยู่ เรียงตามลำดับที่แอดมินจัด
     */
    public function activeLessons(): HasMany
    {
        return $this->hasMany(ClassroomLesson::class, 'course_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ClassroomQuestion::class, 'course_id');
    }

    /**
     * ข้อสอบท้ายคอร์ส (ไม่รวมแบบฝึกหัดท้ายบท ที่มี lesson_id)
     */
    public function examQuestions(): HasMany
    {
        return $this->hasMany(ClassroomQuestion::class, 'course_id')->whereNull('lesson_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassroomCategory::class, 'category_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(ClassroomModule::class, 'course_id')->orderBy('sort_order')->orderBy('id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(ClassroomEnrollment::class, 'course_id');
    }

    public function courseCertificates(): HasMany
    {
        return $this->hasMany(ClassroomCertificate::class, 'course_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ClassroomAttempt::class, 'course_id');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(ClassroomCertification::class, 'course_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * คอร์สที่เปิดอยู่ของบทบาทนี้ (มีได้ทีละ 1 — ถ้ามีหลายตัวใช้ตัวแรกตามลำดับ)
     */
    public static function activeForRole(string $role): ?self
    {
        if (! self::isValidRole($role)) {
            return null;
        }

        return static::query()->active()->where('role', $role)->ordered()->first();
    }

    public function roleLabel(): string
    {
        if ($this->role === self::ROLE_GENERAL) {
            return 'หลักสูตรทั่วไป';
        }

        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }

    /**
     * คอร์สอบรมตามบทบาท (มีป้าย "ผ่านการอบรม")
     */
    public function isRoleTraining(): bool
    {
        return self::isValidRole($this->role);
    }

    /**
     * กลุ่มผู้เรียนของคอร์ส — คอร์สอบรมตามบทบาทใช้บทบาทเสมอ
     */
    public function audienceKey(): string
    {
        if ($this->isRoleTraining()) {
            return (string) $this->role;
        }

        return array_key_exists((string) $this->audience, self::AUDIENCES) ? (string) $this->audience : self::AUDIENCE_ALL;
    }

    public function audienceLabel(): string
    {
        // คอร์สอบรมผู้ขายใช้ร่วมกันทั้งสองแบบร้าน
        return $this->isRoleTraining() && $this->role === self::ROLE_SELLER ? 'ร้านค้า' : self::AUDIENCES[$this->audienceKey()];
    }

    /**
     * รูปปกที่ใช้แสดง: รูปที่แอดมินใส่มาก่อน ไม่มีจึงใช้ภาพประจำหลักสูตรตั้งต้น (public/images/classroom/covers/{seed_key}.webp)
     */
    public function coverImageUrl(): ?string
    {
        if (filled($this->cover_url)) {
            return (string) $this->cover_url;
        }

        $key = (string) $this->seed_key;
        if ($key === '' || ! preg_match('/^[a-z0-9-]+$/', $key) || ! is_file(public_path("images/classroom/covers/{$key}.webp"))) {
            return null;
        }

        return asset("images/classroom/covers/{$key}.webp");
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level ?? 'beginner'] ?? self::LEVELS['beginner'];
    }

    /**
     * มีข้อสอบท้ายคอร์สที่เปิดอยู่หรือไม่ (คอร์สทั่วไปไม่มีข้อสอบ = เรียนครบก็จบ)
     */
    public function hasExam(): bool
    {
        return $this->examQuestions()->where('is_active', true)->exists();
    }

    public function scopeGeneral(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_GENERAL);
    }

    public function scopeRoleTraining(Builder $query): Builder
    {
        return $query->whereIn('role', self::ROLES);
    }

    public static function isValidRole(?string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }
}
