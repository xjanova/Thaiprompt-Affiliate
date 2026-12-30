<?php

namespace App\Services\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomBadge;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomXpEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * 🏁 จบบท / จบหลักสูตร → XP + ตราสัญลักษณ์ + ใบประกาศ
 *
 * จบหลักสูตร = เรียนจบทุกบทที่เปิดอยู่ และ (ไม่มีข้อสอบท้ายคอร์ส หรือ เคยสอบผ่านแล้ว)
 *  → enrollment.completed_at · ใบประกาศ (ถ้าคอร์สเปิดไว้) · XP ของคอร์ส · ตรวจตรา
 * ทุกขั้นทำซ้ำได้ไม่เกิดผลซ้ำ (unique ที่ฐานข้อมูล) — เรียกได้ทุกครั้งที่มีความคืบหน้า
 * ป้าย "ผ่านการอบรม" ต่อบทบาทยังออกโดย ClassroomCertifier เหมือนเดิม (ไฟล์นี้ไม่แตะ)
 */
class ClassroomCompletionService
{
    public function __construct(
        private readonly ClassroomEnrollmentService $enrollments,
        private readonly ClassroomRewardService $rewards,
    ) {}

    /**
     * เรียกหลังบทเรียนเพิ่ง "จบ" (เขียน completed_at แล้ว)
     *
     * @return array{xp_awarded: int, badges: array<int, array<string, mixed>>, course_completed: bool, certificate: ClassroomCertificate|null}
     */
    public function lessonCompleted(User $user, ClassroomLesson $lesson): array
    {
        $lesson->loadMissing('course');
        $course = $lesson->course;
        if ($course === null) {
            return self::emptyOutcome();
        }

        $this->enrollments->touch($user, $course, (int) $lesson->id);

        $xp = 0;
        $lessonXp = max(0, (int) ($lesson->xp_reward ?? 0));
        if ($this->rewards->grantXp($user, ClassroomXpEvent::SOURCE_LESSON, (int) $lesson->id, $lessonXp, 'จบบท: '.$lesson->title)) {
            $xp += $lessonXp;
        }

        $outcome = $this->checkCourse($user, $course);
        $outcome['xp_awarded'] += $xp;

        return $outcome;
    }

    /**
     * เรียกหลังสอบท้ายคอร์สผ่าน (และหลังสอบทุกครั้ง เพื่อตรวจตรา "เต็มร้อย")
     *
     * @return array{xp_awarded: int, badges: array<int, array<string, mixed>>, course_completed: bool, certificate: ClassroomCertificate|null}
     */
    public function examSubmitted(User $user, ClassroomCourse $course, ClassroomAttempt $attempt): array
    {
        $this->enrollments->touch($user, $course);

        return $this->checkCourse($user, $course, $attempt->passed ? $attempt : null);
    }

    /**
     * ตรวจว่าจบหลักสูตรหรือยัง แล้วมอบรางวัลที่ยังไม่ได้
     *
     * @return array{xp_awarded: int, badges: array<int, array<string, mixed>>, course_completed: bool, certificate: ClassroomCertificate|null}
     */
    public function checkCourse(User $user, ClassroomCourse $course, ?ClassroomAttempt $passedAttempt = null): array
    {
        $outcome = self::emptyOutcome();

        if ($this->isCourseComplete($user, $course, $passedAttempt)) {
            $enrollment = $this->enrollments->enroll($user, $course);
            $newlyCompleted = ClassroomEnrollment::query()
                ->whereKey($enrollment->id)
                ->whereNull('completed_at')
                ->update(['completed_at' => now(), 'updated_at' => now()]) === 1;

            $outcome['course_completed'] = true;

            if ($course->certificate_enabled ?? true) {
                $outcome['certificate'] = $this->issueCertificate($user, $course, $passedAttempt ?? $this->bestPassedAttempt($user, $course));
            }

            $courseXp = max(0, (int) ($course->xp_reward ?? 0));
            if ($this->rewards->grantXp($user, ClassroomXpEvent::SOURCE_COURSE, (int) $course->id, $courseXp, 'จบหลักสูตร: '.$course->title)) {
                $outcome['xp_awarded'] += $courseXp;
            }

            $outcome['newly_completed'] = $newlyCompleted;

            // ผู้สมัครผู้จัดการเขตที่ถือเขตอยู่แล้ว: ผ่านหลักสูตรสุดท้าย = เริ่มจับเวลาทำผลงาน (พลาดตรงนี้ หน้าคุณสมบัติเริ่มให้เอง)
            if ($newlyCompleted) {
                rescue(fn () => app(\App\Services\ZoneManagerQualification::class)->startTrialIfReady((int) $user->id));
            }
        }

        $badges = $this->rewards->evaluateBadges($user);
        foreach ($badges as $badge) {
            $outcome['xp_awarded'] += max(0, (int) $badge->xp_reward);
        }
        $outcome['badges'] = array_map(fn (ClassroomBadge $b) => ClassroomRewardService::badgePayload($b), $badges);

        return $outcome;
    }

    public function isCourseComplete(User $user, ClassroomCourse $course, ?ClassroomAttempt $passedAttempt = null): bool
    {
        if (! $this->allLessonsCompleted($user, $course)) {
            return false;
        }

        if (! $course->hasExam()) {
            return true;
        }

        return $passedAttempt !== null || $this->bestPassedAttempt($user, $course) !== null;
    }

    public function allLessonsCompleted(User $user, ClassroomCourse $course): bool
    {
        $lessonIds = $course->activeLessons()->pluck('id');
        if ($lessonIds->isEmpty()) {
            return false;
        }

        $done = ClassroomLessonProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')
            ->count();

        return $done >= $lessonIds->count();
    }

    /**
     * ออกใบประกาศ (ครั้งเดียวต่อ ผู้ใช้+คอร์ส) — มีอยู่แล้วคืนใบเดิม
     */
    public function issueCertificate(User $user, ClassroomCourse $course, ?ClassroomAttempt $attempt = null): ?ClassroomCertificate
    {
        $existing = ClassroomCertificate::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return ClassroomCertificate::create([
                'user_id' => $user->id,
                'course_id' => $course->id,
                'code' => ClassroomCertificate::newCode(),
                'recipient_name' => mb_substr(trim((string) ($user->name ?: 'สมาชิก Thai Prompt')), 0, 150),
                'course_title' => mb_substr((string) $course->title, 0, 200),
                'attempt_id' => $attempt?->id,
                'score' => $attempt?->score,
                'total' => $attempt?->total,
                'issued_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return ClassroomCertificate::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();
        }
    }

    private function bestPassedAttempt(User $user, ClassroomCourse $course): ?ClassroomAttempt
    {
        return ClassroomAttempt::query()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('passed', true)
            ->whereNotNull('submitted_at')
            ->orderByDesc('score')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{xp_awarded: int, badges: array<int, array<string, mixed>>, course_completed: bool, newly_completed: bool, certificate: ClassroomCertificate|null}
     */
    private static function emptyOutcome(): array
    {
        return ['xp_awarded' => 0, 'badges' => [], 'course_completed' => false, 'newly_completed' => false, 'certificate' => null];
    }
}
