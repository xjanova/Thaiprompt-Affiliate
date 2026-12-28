<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 🎓 ข้อมูลของป้ายชวนเข้าห้องเรียนบนแดชบอร์ด — คนใหม่เริ่มบทแรก / คนที่ค้างไว้เรียนต่อ / จบแล้วไปหลักสูตรถัดไป
 *
 * แดชบอร์ดเปิดบ่อย จึงใช้ query น้อยและไม่โหลดเนื้อหาบทเรียน
 * ห้องเรียนมีปัญหา = คืน null ป้ายไม่แสดง แต่แดชบอร์ดต้องเปิดได้เสมอ
 */
class ClassroomInvite
{
    public const STATE_NEW = 'new';

    public const STATE_RESUME = 'resume';

    public const STATE_EXAM = 'exam';

    public const STATE_NEXT = 'next';

    public const STATE_DONE = 'done';

    /**
     * @param  string|null  $audience  เส้นทางของหน้านั้น (seller / rider / ...) — ไม่ส่ง = ดูจากสิ่งที่ผู้ใช้ทำอยู่
     * @return array{state: string, audience: string, courses: int, lessons: int, course: string|null, course_id: int|null, done: int, total: int, progress_pct: int, url: string, map_url: string}|null
     */
    public function for(User $user, ?string $audience = null): ?array
    {
        if (! Route::has('user.classroom.index')) {
            return null;
        }

        try {
            return $this->build($user, $audience);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * ลิงก์หลักสูตรสอนเครื่องมือของบทบาทนั้น (ปิดหลักสูตรไว้ = พาไปหน้ารวมของกลุ่มนั้นแทน)
     */
    public function toolsCourseUrl(string $audience): ?string
    {
        if (! Route::has('user.classroom.index')) {
            return null;
        }

        $seed = match ($audience) {
            ClassroomCourse::AUDIENCE_MARKET => 'market-shop',
            ClassroomCourse::ROLE_SELLER => 'seller-tools',
            ClassroomCourse::ROLE_PARTNER => 'partner-tools',
            default => 'member-tools',
        };

        try {
            $id = ClassroomCourse::query()->active()->general()->where('seed_key', $seed)->value('id');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $id ? route('user.classroom.course', $id) : route('user.classroom.index', ['audience' => $audience]);
    }

    private function build(User $user, ?string $audience): ?array
    {
        $courses = ClassroomCourse::query()->active()->general()->ordered()
            ->withCount('activeLessons')
            ->get(['id', 'seed_key', 'title', 'audience', 'sort_order'])
            ->filter(fn (ClassroomCourse $c) => $c->active_lessons_count > 0)
            ->keyBy('id');
        if ($courses->isEmpty()) {
            return null;
        }

        if ($audience === null || ! isset(ClassroomPaths::PATHS[$audience])) {
            $audience = app(ClassroomPaths::class)->suggest($user);
        }

        $enrollments = ClassroomEnrollment::query()
            ->where('user_id', $user->id)
            ->whereIn('course_id', $courses->keys())
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get();

        $base = [
            'audience' => $audience,
            'courses' => $courses->count(),
            'lessons' => (int) $courses->sum('active_lessons_count'),
            'course' => null,
            'course_id' => null,
            'done' => 0,
            'total' => 0,
            'progress_pct' => 0,
            'map_url' => route('user.classroom.index', ['audience' => $audience]),
        ];

        $open = $enrollments->first(fn (ClassroomEnrollment $e) => $e->completed_at === null);
        if ($open !== null) {
            return $this->resume($user, $courses->get($open->course_id)) + $base;
        }

        // หลักสูตรแรกในเส้นทางที่ยังไม่เคยเรียนจบ
        $finished = $enrollments->pluck('course_id');
        $next = $this->pathCourses($courses, $audience)->first(fn (ClassroomCourse $c) => ! $finished->contains($c->id));
        if ($next === null) {
            return ['state' => self::STATE_DONE, 'url' => route('user.classroom.achievements')] + $base;
        }

        return [
            'state' => $enrollments->isEmpty() ? self::STATE_NEW : self::STATE_NEXT,
            'course' => $next->title,
            'course_id' => (int) $next->id,
            'total' => (int) $next->active_lessons_count,
            'url' => route('user.classroom.course', $next->id),
        ] + $base;
    }

    /**
     * หลักสูตรที่เรียนค้างไว้ — ไปบทแรกที่ยังไม่จบ อ่านครบทุกบทแล้วเหลือสอบ = ไปหน้าหลักสูตร
     *
     * @return array<string, mixed>
     */
    private function resume(User $user, ClassroomCourse $course): array
    {
        $lessonIds = ClassroomLesson::query()
            ->where('course_id', $course->id)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('id');
        $done = ClassroomLessonProgress::query()
            ->where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')
            ->pluck('lesson_id');
        $nextLesson = $lessonIds->diff($done)->first();
        $total = $lessonIds->count();

        return [
            'state' => $nextLesson === null ? self::STATE_EXAM : self::STATE_RESUME,
            'course' => $course->title,
            'course_id' => (int) $course->id,
            'done' => $done->count(),
            'total' => $total,
            'progress_pct' => $total > 0 ? (int) floor($done->count() * 100 / $total) : 0,
            'url' => $nextLesson === null ? route('user.classroom.course', $course->id) : route('user.classroom.lesson', $nextLesson),
        ];
    }

    /**
     * @param  Collection<int, ClassroomCourse>  $courses
     * @return Collection<int, ClassroomCourse>
     */
    private function pathCourses(Collection $courses, string $audience): Collection
    {
        $bySeed = $courses->whereNotNull('seed_key')->keyBy('seed_key');
        $path = collect(ClassroomPaths::PATHS[$audience]['courses'])->map(fn (string $seed) => $bySeed->get($seed))->filter();

        return $path->concat($courses->where('audience', $audience))->unique('id')->values();
    }
}
