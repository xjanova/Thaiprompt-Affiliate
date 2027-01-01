<?php

namespace App\Services\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomBadge;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomExerciseAttempt;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomUserBadge;
use App\Models\ClassroomXpEvent;
use App\Models\User;
use App\Support\BoardVisibility;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ XP + เลเวล + ตราสัญลักษณ์ของห้องเรียน
 *
 * - XP ได้ครั้งเดียวต่อ แหล่ง+id (unique) — ส่งซ้ำ/ส่งพร้อมกันไม่ได้ XP เพิ่ม
 * - ตรวจตราทุกครั้งที่มีความคืบหน้า (เรียนจบบท / ผ่านแบบฝึกหัด / เรียนจบคอร์ส / สอบ)
 *   ตราที่มี XP → ได้ XP ของตรา → อาจปลดตรา "สะสม XP" ต่อ (วนตรวจสูงสุด 3 รอบ)
 * ⚠️ XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน ไม่แลกเหรียญ ไม่เข้ากระเป๋าเงิน
 */
class ClassroomRewardService
{
    /** XP ต่อเลเวลเพิ่มขึ้นทีละขั้น: เลเวล 2 = 100, 3 = 300, 4 = 600 ... (100 × n(n−1)/2) */
    public const XP_STEP = 100;

    /** ย้อนดูกี่วันตอนคิดวันเรียนต่อเนื่อง */
    public const STREAK_LOOKBACK_DAYS = 120;

    /**
     * ให้ XP (ครั้งเดียวต่อแหล่ง+id) — คืน true ถ้าเป็นรายการใหม่
     */
    public function grantXp(User $user, string $source, int $sourceId, int $xp, ?string $note = null): bool
    {
        if ($xp <= 0) {
            return false;
        }

        try {
            $row = ClassroomXpEvent::createOrFirst(
                ['user_id' => $user->id, 'source' => $source, 'source_id' => $sourceId],
                ['xp' => $xp, 'note' => $note !== null ? mb_substr($note, 0, 200) : null]
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return $row->wasRecentlyCreated;
    }

    public function totalXp(User|int $user): int
    {
        return (int) ClassroomXpEvent::query()->where('user_id', self::id($user))->sum('xp');
    }

    /**
     * เลเวลจาก XP + ช่วงของเลเวลปัจจุบัน
     *
     * @return array{level: int, xp: int, level_floor: int, next_level_xp: int, progress_pct: int}
     */
    public static function levelFor(int $xp): array
    {
        $xp = max(0, $xp);
        $level = 1;
        while (self::xpForLevel($level + 1) <= $xp && $level < 99) {
            $level++;
        }

        $floor = self::xpForLevel($level);
        $next = self::xpForLevel($level + 1);
        $span = max(1, $next - $floor);

        return [
            'level' => $level,
            'xp' => $xp,
            'level_floor' => $floor,
            'next_level_xp' => $next,
            'progress_pct' => (int) min(100, floor(($xp - $floor) * 100 / $span)),
        ];
    }

    public static function xpForLevel(int $level): int
    {
        $n = max(1, $level);

        return intdiv(self::XP_STEP * $n * ($n - 1), 2);
    }

    /**
     * ตรวจตราที่ยังไม่ได้แล้วมอบให้ — คืนตราที่ได้ใหม่ในรอบนี้
     *
     * @return array<int, ClassroomBadge>
     */
    public function evaluateBadges(User $user): array
    {
        $awarded = [];

        for ($round = 0; $round < 3; $round++) {
            $owned = ClassroomUserBadge::query()->where('user_id', $user->id)->pluck('badge_id')->all();
            $candidates = ClassroomBadge::query()->active()->ordered()->whereNotIn('id', $owned)->get();
            if ($candidates->isEmpty()) {
                break;
            }

            $metrics = $this->metrics($user);
            $newThisRound = 0;

            foreach ($candidates as $badge) {
                if (! $this->qualifies($badge, $metrics)) {
                    continue;
                }

                $row = ClassroomUserBadge::createOrFirst(
                    ['user_id' => $user->id, 'badge_id' => $badge->id],
                    ['awarded_at' => now()]
                );
                if (! $row->wasRecentlyCreated) {
                    continue;
                }

                $awarded[] = $badge;
                $newThisRound++;
                if ((int) $badge->xp_reward > 0) {
                    $this->grantXp($user, ClassroomXpEvent::SOURCE_BADGE, (int) $badge->id, (int) $badge->xp_reward, 'ตรา: '.$badge->name);
                }
            }

            if ($newThisRound === 0) {
                break;
            }
        }

        return $awarded;
    }

    /**
     * ตัวเลขที่ใช้ตรวจตรา (query คงที่ ไม่ขึ้นกับจำนวนตรา)
     *
     * @return array{lessons_completed: int, exercises_passed: int, courses_completed: int, completed_course_ids: array<int, int>, perfect_exams: int, streak_days: int, xp_total: int}
     */
    public function metrics(User|int $user): array
    {
        $userId = self::id($user);

        $completedCourseIds = ClassroomEnrollment::query()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->pluck('course_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return [
            'lessons_completed' => ClassroomLessonProgress::query()->where('user_id', $userId)->whereNotNull('completed_at')->count(),
            'exercises_passed' => (int) ClassroomExerciseAttempt::query()->where('user_id', $userId)->where('passed', true)->distinct()->count('lesson_id'),
            'courses_completed' => count($completedCourseIds),
            'completed_course_ids' => $completedCourseIds,
            'perfect_exams' => ClassroomAttempt::query()
                ->where('user_id', $userId)
                ->whereNotNull('submitted_at')
                ->where('passed', true)
                ->where('total', '>', 0)
                ->whereColumn('score', '>=', 'total')
                ->count(),
            'streak_days' => $this->bestStreak($userId),
            'xp_total' => $this->totalXp($userId),
        ];
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    public function qualifies(ClassroomBadge $badge, array $metrics): bool
    {
        $threshold = max(1, (int) $badge->threshold);

        return match ((string) $badge->rule) {
            ClassroomBadge::RULE_LESSONS => $metrics['lessons_completed'] >= $threshold,
            ClassroomBadge::RULE_EXERCISES => $metrics['exercises_passed'] >= $threshold,
            ClassroomBadge::RULE_COURSES => $metrics['courses_completed'] >= $threshold,
            ClassroomBadge::RULE_COURSE => $badge->course_id !== null && in_array((int) $badge->course_id, $metrics['completed_course_ids'], true),
            ClassroomBadge::RULE_PERFECT => $metrics['perfect_exams'] >= $threshold,
            ClassroomBadge::RULE_STREAK => $metrics['streak_days'] >= $threshold,
            ClassroomBadge::RULE_XP => $metrics['xp_total'] >= $threshold,
            default => false,
        };
    }

    /**
     * ความคืบหน้าสู่ตรา (สำหรับแสดงหลอด) — [ค่าปัจจุบัน, เป้า]
     *
     * @param  array<string, mixed>  $metrics
     * @return array{0: int, 1: int}
     */
    public function progressToward(ClassroomBadge $badge, array $metrics): array
    {
        $threshold = max(1, (int) $badge->threshold);

        $current = match ((string) $badge->rule) {
            ClassroomBadge::RULE_LESSONS => $metrics['lessons_completed'],
            ClassroomBadge::RULE_EXERCISES => $metrics['exercises_passed'],
            ClassroomBadge::RULE_COURSES => $metrics['courses_completed'],
            ClassroomBadge::RULE_COURSE => in_array((int) $badge->course_id, $metrics['completed_course_ids'], true) ? 1 : 0,
            ClassroomBadge::RULE_PERFECT => $metrics['perfect_exams'],
            ClassroomBadge::RULE_STREAK => $metrics['streak_days'],
            ClassroomBadge::RULE_XP => $metrics['xp_total'],
            default => 0,
        };

        $target = (string) $badge->rule === ClassroomBadge::RULE_COURSE ? 1 : $threshold;

        return [min((int) $current, $target), $target];
    }

    /**
     * จำนวนวันติดกันสูงสุดที่มีความคืบหน้า (จบบท / ส่งแบบฝึกหัด / ส่งข้อสอบ) ภายใน 120 วันล่าสุด
     */
    public function bestStreak(int $userId): int
    {
        return self::longestRun($this->activityDates($userId));
    }

    /**
     * วันติดกันที่ต่อเนื่องถึงวันนี้หรือเมื่อวาน (ใช้แสดง "🔥 เรียนต่อเนื่อง N วัน")
     */
    public function currentStreak(int $userId): int
    {
        $dates = $this->activityDates($userId);
        if ($dates === []) {
            return 0;
        }

        $set = array_flip($dates);
        $day = Carbon::today();
        if (! isset($set[$day->toDateString()])) {
            $day = $day->subDay();
        }

        $count = 0;
        while (isset($set[$day->toDateString()])) {
            $count++;
            $day = $day->subDay();
        }

        return $count;
    }

    /**
     * @return array<int, string> วันที่ (Y-m-d ตามเขตเวลาแอป) เรียงจากเก่าไปใหม่ ไม่ซ้ำ
     */
    private function activityDates(int $userId): array
    {
        $since = now()->subDays(self::STREAK_LOOKBACK_DAYS);

        $stamps = collect()
            ->merge(ClassroomLessonProgress::query()->where('user_id', $userId)->where('completed_at', '>=', $since)->pluck('completed_at'))
            ->merge(ClassroomExerciseAttempt::query()->where('user_id', $userId)->where('submitted_at', '>=', $since)->pluck('submitted_at'))
            ->merge(ClassroomAttempt::query()->where('user_id', $userId)->where('submitted_at', '>=', $since)->pluck('submitted_at'));

        return $stamps
            ->filter()
            ->map(fn ($at) => Carbon::parse($at)->toDateString())
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $sortedDates
     */
    public static function longestRun(array $sortedDates): int
    {
        $best = 0;
        $run = 0;
        $prev = null;

        foreach ($sortedDates as $date) {
            $current = Carbon::parse($date)->startOfDay();
            $run = ($prev !== null && (int) $prev->diffInDays($current) === 1) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $current;
        }

        return $best;
    }

    /**
     * ตราทั้งหมด + ได้แล้วหรือยัง + ความคืบหน้า
     *
     * @return array<int, array<string, mixed>>
     */
    public function badgeBoard(User $user): array
    {
        $owned = ClassroomUserBadge::query()->where('user_id', $user->id)->get()->keyBy('badge_id');
        $metrics = $this->metrics($user);

        return ClassroomBadge::query()->active()->ordered()->get()
            ->map(function (ClassroomBadge $badge) use ($owned, $metrics) {
                [$current, $target] = $this->progressToward($badge, $metrics);
                $award = $owned->get($badge->id);

                return self::badgePayload($badge) + [
                    'earned' => $award !== null,
                    'awarded_at' => $award?->awarded_at?->toIso8601String(),
                    'progress_current' => $award !== null ? $target : $current,
                    'progress_target' => $target,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function badgePayload(ClassroomBadge $badge): array
    {
        return [
            'id' => (int) $badge->id,
            'key' => (string) $badge->key,
            'name' => (string) $badge->name,
            'description' => $badge->description,
            'icon' => (string) $badge->icon,
            'color' => (string) $badge->color,
            'rule' => (string) $badge->rule,
            'rule_label' => $badge->ruleLabel(),
            'xp_reward' => (int) $badge->xp_reward,
        ];
    }

    /**
     * สรุปของผู้ใช้: XP / เลเวล / จำนวนตรา / ใบประกาศ / เรียนต่อเนื่อง
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $xp = $this->totalXp($user);
        $certificateName = CertificateName::of($user);
        $printed = \App\Models\ClassroomCertificate::query()->where('user_id', $user->id)->pluck('recipient_name');

        return [
            'xp' => $xp,
            'level' => self::levelFor($xp),
            'badges_earned' => ClassroomUserBadge::query()->where('user_id', $user->id)->count(),
            'badges_total' => ClassroomBadge::query()->active()->count(),
            'certificates' => $printed->count(),
            'certificate_name' => $certificateName,
            // ใบเดิมที่ยังพิมพ์ชื่ออื่นอยู่ (แก้ชื่อบัญชีหลังได้ใบ)
            'certificates_other_name' => $printed->reject(fn (?string $name) => $name === $certificateName)->count(),
            'courses_completed' => ClassroomEnrollment::query()->where('user_id', $user->id)->whereNotNull('completed_at')->count(),
            'current_streak' => $this->currentStreak((int) $user->id),
        ];
    }

    /**
     * อันดับ XP (ทั้งหมด หรือย้อนหลัง N วัน) — ชื่อแสดงแบบย่อเพื่อความเป็นส่วนตัว
     *
     * @return array<int, array{rank: int, user_id: int, name: string, xp: int, is_me: bool}>
     */
    public function leaderboard(?User $viewer = null, ?int $days = 30, int $limit = 20): array
    {
        $query = BoardVisibility::exclude(ClassroomXpEvent::query())
            ->select('user_id', DB::raw('SUM(xp) as total_xp'))
            ->groupBy('user_id')
            ->orderByDesc('total_xp')
            ->orderBy('user_id')
            ->limit(max(1, min(100, $limit)));

        if ($days !== null) {
            $query->where('created_at', '>=', now()->subDays($days));
        }

        /** @var Collection<int, object{user_id: int, total_xp: int|string}> $rows */
        $rows = $query->get();
        $names = User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('name', 'id');

        CourseHonours::prime($rows->pluck('user_id'));
        $rank = 0;

        return $rows->map(function ($row) use (&$rank, $names, $viewer) {
            $rank++;

            return [
                'rank' => $rank,
                'user_id' => (int) $row->user_id,
                'name' => self::shortName((string) ($names[$row->user_id] ?? 'สมาชิก')),
                'xp' => (int) $row->total_xp,
                'is_me' => $viewer !== null && (int) $viewer->id === (int) $row->user_id,
                'honours' => CourseHonours::for((int) $row->user_id),
            ];
        })->values()->all();
    }

    /**
     * "สมชาย ใจดี" → "สมชาย ใ." (ไม่โชว์นามสกุลเต็มในตารางอันดับ)
     */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));
        if ($parts === []) {
            return 'สมาชิก';
        }
        if (count($parts) === 1) {
            return mb_substr($parts[0], 0, 20);
        }

        return mb_substr($parts[0], 0, 20).' '.mb_substr($parts[1], 0, 1).'.';
    }

    private static function id(User|int $user): int
    {
        return $user instanceof User ? (int) $user->id : $user;
    }
}
