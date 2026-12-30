<?php

namespace App\Models;

use App\Services\Classroom\ClassroomLessonMedia;
use App\Services\Classroom\ClassroomLiveText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🎬 บทเรียนในคอร์สห้องเรียน — 3 ชนิด (2026-12-20)
 *
 * - video    วิดีโอ YouTube (unlisted) · จบเมื่อดูสะสม ≥ 90% (กันกดข้าม — ClassroomProgressService)
 * - article  บทความ Markdown · จบเมื่อกด "อ่านจบแล้ว" หลังเปิดอ่านครบ min_read_seconds
 * - exercise แบบฝึกหัดท้ายบท (ข้อที่ lesson_id = บทนี้) · จบเมื่อทำผ่าน pass_percent (ทำซ้ำได้)
 * ทุกชนิดจบแล้วเขียน classroom_lesson_progress.completed_at แถวเดียวกัน → การปลดล็อกสอบใช้ตรรกะเดิม
 * บทความ/แบบฝึกหัดเก็บ youtube_id = '' (คอลัมน์เดิมเป็น NOT NULL)
 *
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property string $youtube_id รหัสวิดีโอ 11 ตัว
 * @property int $duration_seconds ความยาวที่แอดมินกรอก (ใช้คิดเกณฑ์ดูครบ 90%)
 * @property int $sort_order
 * @property bool $is_active
 */
class ClassroomLesson extends Model
{
    /** ดูครบกี่ส่วนของความยาว ถึงนับว่าเรียนบทนี้จบ */
    public const COMPLETE_RATIO = 0.9;

    public const TYPE_VIDEO = 'video';

    public const TYPE_ARTICLE = 'article';

    public const TYPE_EXERCISE = 'exercise';

    public const TYPES = [
        self::TYPE_VIDEO => 'วิดีโอ',
        self::TYPE_ARTICLE => 'บทความ',
        self::TYPE_EXERCISE => 'แบบฝึกหัด',
    ];

    protected $table = 'classroom_lessons';

    protected $fillable = [
        'course_id',
        'module_id',
        'title',
        'type',
        'summary',
        'content',
        'youtube_id',
        'duration_seconds',
        'min_read_seconds',
        'pass_percent',
        'xp_reward',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'course_id' => 'integer',
        'module_id' => 'integer',
        'duration_seconds' => 'integer',
        'min_read_seconds' => 'integer',
        'pass_percent' => 'integer',
        'xp_reward' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ClassroomLessonProgress::class, 'lesson_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(ClassroomModule::class, 'module_id');
    }

    /**
     * ข้อแบบฝึกหัดของบทนี้ (เฉพาะบทชนิด exercise)
     */
    public function exerciseQuestions(): HasMany
    {
        return $this->hasMany(ClassroomQuestion::class, 'lesson_id');
    }

    public function lessonType(): string
    {
        return array_key_exists((string) $this->type, self::TYPES) ? (string) $this->type : self::TYPE_VIDEO;
    }

    public function isVideo(): bool
    {
        return $this->lessonType() === self::TYPE_VIDEO;
    }

    public function isArticle(): bool
    {
        return $this->lessonType() === self::TYPE_ARTICLE;
    }

    public function isExercise(): bool
    {
        return $this->lessonType() === self::TYPE_EXERCISE;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->lessonType()];
    }

    /**
     * เนื้อหาบทความเป็น HTML ที่ปลอดภัย (Markdown · HTML ดิบถูก escape · ลิงก์อันตรายถูกตัด)
     *
     * ตัวเลขของแผนและลิงก์หน้าเครื่องมือเติมจากค่าจริงตอนเปิดอ่าน (ClassroomLiveText) · ภาพและกล่องพรอมต์ (ClassroomLessonMedia)
     */
    public function contentHtml(): string
    {
        $content = (string) ($this->content ?? '');
        if (trim($content) === '') {
            return '';
        }

        $media = app(ClassroomLessonMedia::class);

        return $media->dress((string) \Illuminate\Support\Str::markdown($media->fill(app(ClassroomLiveText::class)->fill($content)), [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]));
    }

    /**
     * ภาพประกอบประจำบท (config/classroom_art.php จับคู่จากชื่อบท) — ไม่มีภาพหรือแอดมินเปลี่ยนชื่อบท = null
     */
    public function artUrl(): ?string
    {
        $file = (string) (((array) config('classroom_art.images', []))[(string) $this->title] ?? '');
        if ($file === '' || ! is_file(public_path("images/classroom/lessons/{$file}.webp"))) {
            return null;
        }

        return asset("images/classroom/lessons/{$file}.webp");
    }

    /**
     * ภาพหน้าจอจริงของระบบประจำบท (config/classroom_art.php) — บทที่สอนใช้เว็บหรือแอป
     *
     * @return array{image_url: string, label: string, route: string|null, guide: string|null, open_url: string|null}|null ไม่มีภาพ = null
     */
    public function screen(): ?array
    {
        $key = (string) (((array) config('classroom_art.lesson_screens', []))[(string) $this->title] ?? '');
        $file = "images/classroom/screens/{$key}.webp";
        if ($key === '' || ! is_file(public_path($file))) {
            return null;
        }

        [$label, $route, $guide] = array_pad((array) config("classroom_art.screens.{$key}", []), 3, null);

        return [
            // เวลาแก้ไฟล์ต่อท้าย — ถ่ายหน้าจอใหม่แล้วผู้เรียนเห็นภาพใหม่ทันที
            'image_url' => asset($file).'?v='.filemtime(public_path($file)),
            'label' => (string) $label,
            'route' => $route,
            'guide' => $guide,
            'open_url' => $route && \Illuminate\Support\Facades\Route::has($route) ? route($route) : null,
        ];
    }

    /**
     * เวลาโดยประมาณของบทนี้ (วินาที) — วิดีโอ = ความยาว · บทความ = เวลาอ่านขั้นต่ำ · แบบฝึกหัด = 0
     */
    public function estimatedSeconds(): int
    {
        return match ($this->lessonType()) {
            self::TYPE_VIDEO => max(0, (int) $this->duration_seconds),
            self::TYPE_ARTICLE => max(0, (int) $this->min_read_seconds),
            default => 0,
        };
    }

    /**
     * เวลาดูขั้นต่ำ (วินาที) ที่ต้องสะสมให้ครบจึงนับว่าจบบท
     */
    public function requiredSeconds(): int
    {
        return max(1, (int) ceil(max(0, $this->duration_seconds) * self::COMPLETE_RATIO));
    }

    /**
     * ความยาวแบบ mm:ss (หรือ h:mm:ss) สำหรับแสดงผล
     */
    public function durationLabel(): string
    {
        return self::formatDuration($this->duration_seconds);
    }

    /**
     * เวลาแบบอ่านง่าย "13 นาที" / "1 ชม. 5 นาที" (ปัดขึ้นเป็นนาที)
     */
    public static function minutesText(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));
        $hours = intdiv($minutes, 60);

        return $hours > 0 ? trim($hours.' ชม. '.($minutes % 60 > 0 ? ($minutes % 60).' นาที' : '')) : $minutes.' นาที';
    }

    /**
     * ความยาวแบบ นาที:วินาที (วิดีโอ / เวลานับถอยหลัง)
     */
    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }

    /**
     * แปลง "mm:ss" / "h:mm:ss" / "ss" เป็นวินาที — รูปแบบผิดคืน null
     */
    public static function parseDuration(?string $text): ?int
    {
        $text = trim((string) $text);
        if ($text === '' || ! preg_match('/^\d{1,4}(:\d{1,2}){0,2}$/', $text)) {
            return null;
        }

        $parts = array_map('intval', explode(':', $text));
        foreach (array_slice($parts, 1) as $part) {
            if ($part > 59) {
                return null;
            }
        }

        $seconds = 0;
        foreach ($parts as $part) {
            $seconds = $seconds * 60 + $part;
        }

        return $seconds;
    }

    public function thumbnailUrl(): string
    {
        if (! $this->isVideo() || (string) $this->youtube_id === '') {
            return '';
        }

        return 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg';
    }
}
