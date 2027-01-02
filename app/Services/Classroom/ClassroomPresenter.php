<?php

namespace App\Services\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCategory;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCertification;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomQuestion;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 🎓 แปลงข้อมูลห้องเรียนเป็น payload เดียวกันทั้งแอป (API) และเว็บ (Blade)
 *
 * ห้ามส่งเฉลย (correct_index / answer_key) ออกไปก่อนส่งคำตอบเด็ดขาด
 */
class ClassroomPresenter
{
    public function __construct(private readonly ClassroomQuizService $quiz) {}

    /**
     * คอร์สที่เปิดอยู่ (1 คอร์สต่อบทบาท) + ความคืบหน้าของผู้ใช้ — query คงที่ไม่ขึ้นกับจำนวนคอร์ส
     *
     * @return array<int, array<string, mixed>>
     */
    public function courseList(User $user): array
    {
        $courses = self::activeCourses();
        $lessonIds = $courses->flatMap(fn (ClassroomCourse $c) => $c->activeLessons->pluck('id'))->all();
        $progress = $this->progressFor($user, $lessonIds);
        $certs = ClassroomCertification::query()->where('user_id', $user->id)->get()->keyBy('role');

        return $courses
            ->map(fn (ClassroomCourse $course) => $this->courseSummary($course, $progress, $certs->get($course->role)))
            ->values()
            ->all();
    }

    /**
     * รายละเอียดคอร์ส + บทเรียน + สถานะสอบของผู้ใช้
     *
     * @return array<string, mixed>
     */
    public function courseDetail(User $user, ClassroomCourse $course): array
    {
        $course->loadMissing('activeLessons');
        $lessons = $course->activeLessons;
        $progress = $this->progressFor($user, $lessons->pluck('id')->all());
        $cert = ClassroomCertification::query()->where('user_id', $user->id)->where('role', $course->role)->first();

        $summary = $this->courseSummary($course, $progress, $cert);
        $last = $this->quiz->lastSubmitted($user, $course);
        $open = $this->quiz->openAttempt($user, $course);
        $retryAt = $this->quiz->retryAvailableAt($user, $course);

        $lessonPayloads = $lessons->map(fn (ClassroomLesson $lesson) => $this->lessonPayload($lesson, $progress->get($lesson->id)))->values()->all();
        $enrollment = ClassroomEnrollment::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();
        $certificate = ClassroomCertificate::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();

        return array_merge($summary, [
            'lessons' => $lessonPayloads,
            'modules' => $this->moduleGroups($course, $lessonPayloads),
            'has_exam' => $course->hasExam(),
            'enrolled' => $enrollment !== null,
            'enrolled_at' => $enrollment?->enrolled_at?->toIso8601String(),
            'course_completed' => $enrollment?->completed_at !== null,
            'completed_at' => $enrollment?->completed_at?->toIso8601String(),
            'resume_lesson_id' => $this->resumeLessonId($lessonPayloads, $enrollment?->last_lesson_id),
            'certificate' => $certificate ? self::certificatePayload($certificate) : null,
            'quiz_unlocked' => $summary['lesson_count'] > 0 && $summary['completed_lessons'] >= $summary['lesson_count'],
            'last_attempt' => $last ? [
                'score' => (int) $last->score,
                'total' => (int) $last->total,
                'passed' => (bool) $last->passed,
                'submitted_at' => $last->submitted_at?->toIso8601String(),
            ] : null,
            'retry_available_at' => $retryAt?->toIso8601String(),
            'open_attempt' => $open ? [
                'attempt_id' => (int) $open->id,
                'expires_at' => $open->expires_at?->toIso8601String(),
            ] : null,
            'training_badge' => TrainingBadge::for($user, (string) $course->role),
        ]);
    }

    /**
     * บทเรียน 1 บท + ความคืบหน้า
     *
     * @return array<string, mixed>
     */
    public function lessonPayload(ClassroomLesson $lesson, ?ClassroomLessonProgress $progress): array
    {
        return [
            'id' => (int) $lesson->id,
            'course_id' => (int) $lesson->course_id,
            'module_id' => $lesson->module_id !== null ? (int) $lesson->module_id : null,
            'type' => $lesson->lessonType(),
            'type_label' => $lesson->typeLabel(),
            'title' => (string) $lesson->title,
            'summary' => $lesson->summary,
            'min_read_seconds' => (int) ($lesson->min_read_seconds ?? 0),
            'pass_percent' => (int) ($lesson->pass_percent ?? 60),
            'xp_reward' => (int) ($lesson->xp_reward ?? 0),
            'estimated_seconds' => $lesson->estimatedSeconds(),
            'youtube_id' => (string) $lesson->youtube_id,
            'duration_seconds' => (int) $lesson->duration_seconds,
            'watched_seconds' => (int) ($progress?->watched_seconds ?? 0),
            'completed' => $progress?->completed_at !== null,
            'required_seconds' => $lesson->requiredSeconds(),
            'last_position_seconds' => (int) ($progress?->last_position_seconds ?? 0),
            'thumbnail_url' => $lesson->thumbnailUrl(),
        ];
    }

    /**
     * 📖 หน้าบทเรียนเต็ม (ทุกชนิด) — บทความมี content_html · แบบฝึกหัดมีข้อ (ไม่มีเฉลย) + ผลที่ดีที่สุด · บทก่อน/ถัดไป
     *
     * @return array<string, mixed>
     */
    public function lessonDetail(User $user, ClassroomLesson $lesson): array
    {
        $lesson->loadMissing('course');
        $course = $lesson->course;
        $lessons = $course->activeLessons()->get();
        $position = $lessons->search(fn (ClassroomLesson $l) => (int) $l->id === (int) $lesson->id);
        $progress = ClassroomLessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->first();

        $payload = $this->lessonPayload($lesson, $progress);
        $payload['content_html'] = $lesson->isArticle() ? $lesson->contentHtml() : null;
        $payload['image_url'] = $lesson->isArticle() ? $lesson->artUrl() : null;
        $payload['screen'] = $lesson->isArticle() ? $lesson->screen() : null;
        $payload['read_started_at'] = $lesson->isArticle() ? $progress?->last_heartbeat_at?->toIso8601String() : null;
        $payload['read_wait_seconds'] = 0;
        if ($lesson->isArticle() && $progress?->completed_at === null) {
            $min = max(0, (int) $lesson->min_read_seconds);
            $opened = $progress?->last_heartbeat_at;
            $payload['read_wait_seconds'] = $opened === null ? $min : max(0, $min - (now()->getTimestamp() - $opened->getTimestamp()));
        }

        $payload['exercise'] = null;
        if ($lesson->isExercise()) {
            $exercise = app(ClassroomExerciseService::class);
            $best = $exercise->bestAttempt($user, $lesson);
            $payload['exercise'] = [
                'questions' => $exercise->questionsFor($lesson),
                'pass_percent' => (int) ($lesson->pass_percent ?: 60),
                'best_score' => $best?->score,
                'best_total' => $best?->total,
                'passed' => (bool) ($best?->passed ?? false),
                'attempts' => \App\Models\ClassroomExerciseAttempt::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->count(),
            ];
        }

        $nav = fn (?ClassroomLesson $l) => $l === null ? null : ['id' => (int) $l->id, 'title' => (string) $l->title, 'type' => $l->lessonType()];

        return $payload + [
            'course' => [
                'id' => (int) $course->id,
                'title' => (string) $course->title,
                'kind' => $course->isRoleTraining() ? 'role_training' : 'general',
                'has_exam' => $course->hasExam(),
                'cover_url' => $course->coverImageUrl(),
            ],
            'lesson_number' => $position === false ? null : $position + 1,
            'lesson_total' => $lessons->count(),
            'previous_lesson' => $nav($position !== false && $position > 0 ? $lessons[$position - 1] : null),
            'next_lesson' => $nav($position !== false ? ($lessons[$position + 1] ?? null) : null),
            'quiz_unlocked' => $this->quiz->quizUnlockedFor($user, $course),
        ];
    }

    /**
     * ชุดข้อสอบที่ส่งให้ผู้สอบ (ตัวเลือกตามลำดับที่สลับแล้ว ไม่มีเฉลย)
     *
     * @return array<string, mixed>
     */
    public function attemptQuestions(ClassroomAttempt $attempt): array
    {
        $questions = $this->questionsOf($attempt);
        $orders = is_array($attempt->choice_order) ? $attempt->choice_order : [];

        $items = [];
        foreach ($attempt->questionIds() as $id) {
            $question = $questions->get($id);
            if ($question === null) {
                continue; // แอดมินลบข้อนี้ไประหว่างสอบ
            }
            $items[] = [
                'id' => $id,
                'question' => (string) $question->question,
                'type' => $question->questionType(),
                'choices' => self::displayedChoices($question, $orders[(string) $id] ?? null),
            ];
        }

        return [
            'attempt_id' => (int) $attempt->id,
            'course_id' => (int) $attempt->course_id,
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'time_left_seconds' => $attempt->expires_at ? max(0, $attempt->expires_at->getTimestamp() - now()->getTimestamp()) : 0,
            'total' => (int) $attempt->total,
            'pass_score' => (int) $attempt->pass_score,
            'questions' => $items,
        ];
    }

    /**
     * ผลสอบ (หลังส่งแล้วเท่านั้น) — ถูก/ผิดรายข้อ + บทที่ต้องทบทวน (ไม่มีเฉลย) + ใบรับรอง + เวลาที่สอบใหม่ได้
     *
     * @param  array{certification: ClassroomCertification|null, newly_certified: bool, refreshed: bool, points_awarded: int}|null  $outcome  ผลจากการส่งครั้งนี้ (null = เปิดดูทีหลัง)
     * @param  array<string, mixed>|null  $completion  ผลจาก ClassroomCompletionService (XP / ตรา / ใบประกาศ) ของการส่งครั้งนี้
     * @return array<string, mixed>
     */
    public function attemptResult(ClassroomAttempt $attempt, ?array $outcome = null, ?array $completion = null): array
    {
        $questions = $this->questionsOf($attempt);
        $orders = is_array($attempt->choice_order) ? $attempt->choice_order : [];
        $key = is_array($attempt->answer_key) ? $attempt->answer_key : [];
        $answers = is_array($attempt->answers) ? $attempt->answers : [];
        $lessonIds = ClassroomLesson::query()->where('course_id', $attempt->course_id)->where('is_active', true)->pluck('id', 'title')->all();

        $results = [];
        foreach ($attempt->questionIds() as $id) {
            $question = $questions->get($id);
            $expected = $key[(string) $id] ?? null;
            $multiple = is_array($expected);
            $rawChosen = $answers[(string) $id] ?? null;
            $chosenList = $rawChosen === null ? [] : array_values(array_map('intval', (array) $rawChosen));
            $chosen = $multiple ? ($chosenList === [] ? null : $chosenList) : ($chosenList[0] ?? null);
            $isRight = QuestionGrader::isCorrect($chosen, $expected);

            $results[] = [
                'question_id' => $id,
                'question' => $question ? (string) $question->question : 'ข้อนี้ถูกลบออกจากคลังแล้ว',
                'type' => $question ? $question->questionType() : ClassroomQuestion::TYPE_SINGLE,
                'choices' => $question ? self::displayedChoices($question, $orders[(string) $id] ?? null) : [],
                // แอปรุ่นเก่าอ่าน chosen_index / correct_index (ตัวเลขตัวเดียว) — ข้อหลายคำตอบส่งตัวแรกไว้ให้
                'chosen_index' => $chosenList[0] ?? null,
                'chosen_indexes' => $chosenList,
                'correct' => $isRight,
                // 🛡️ ข้อสอบไม่บอกคำตอบที่ถูก (กันส่งเฉลยต่อกัน) — บอกบทที่ต้องกลับไปอ่านแทน · เฉลยเต็มมีเฉพาะแบบฝึกหัด
                'correct_index' => null,
                'correct_indexes' => [],
                'explanation' => ! $isRight && $question?->topic ? 'ทบทวนบท: '.$question->topic : null,
                'topic' => $question?->topic,
                'lesson_id' => $question?->topic ? ($lessonIds[$question->topic] ?? null) : null,
            ];
        }

        $course = $attempt->relationLoaded('course') ? $attempt->course : ClassroomCourse::query()->find($attempt->course_id);
        $role = (string) ($course?->role ?? '');

        $certification = null;
        if ($attempt->passed && $role !== '') {
            $cert = $outcome['certification']
                ?? ClassroomCertification::query()->where('user_id', $attempt->user_id)->where('role', $role)->first();
            if ($cert !== null) {
                $certification = [
                    'role' => $role,
                    'label' => TrainingBadge::label($role),
                    'certified_at' => $cert->certified_at?->toIso8601String(),
                    'points_awarded' => (int) ($outcome['points_awarded'] ?? 0),
                    'newly_certified' => (bool) ($outcome['newly_certified'] ?? false),
                    'refreshed' => (bool) ($outcome['refreshed'] ?? false),
                ];
            }
        }

        $certificate = null;
        if ($attempt->passed && $course !== null) {
            $cert = $completion['certificate'] ?? ClassroomCertificate::query()->where('user_id', $attempt->user_id)->where('course_id', $course->id)->first();
            $certificate = $cert instanceof ClassroomCertificate ? self::certificatePayload($cert) : null;
        }

        $retryAt = null;
        if (! $attempt->passed && $attempt->submitted_at !== null && $course !== null) {
            $user = $attempt->user;
            $retryAt = $user !== null ? $this->quiz->retryAvailableAt($user, $course)?->toIso8601String() : null;
        }

        return [
            'attempt_id' => (int) $attempt->id,
            'course_id' => (int) $attempt->course_id,
            'score' => (int) $attempt->score,
            'total' => (int) $attempt->total,
            'pass_score' => (int) $attempt->pass_score,
            'passed' => (bool) $attempt->passed,
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'results' => $results,
            'certification' => $certification,
            'certificate' => $certificate,
            'course_completed' => (bool) ($completion['course_completed'] ?? false),
            'xp_awarded' => (int) ($completion['xp_awarded'] ?? 0),
            'badges_awarded' => $completion['badges'] ?? [],
            'retry_available_at' => $retryAt,
            'training_badge' => $role !== '' ? TrainingBadge::for((int) $attempt->user_id, $role) : null,
        ];
    }

    /**
     * คอร์สที่เปิดอยู่ 1 ตัวต่อบทบาท (ตัวแรกตามลำดับ) พร้อมบทเรียนที่เปิดอยู่ — เฉพาะอบรมตามบทบาท
     *
     * @return Collection<int, ClassroomCourse>
     */
    public static function activeCourses(): Collection
    {
        return ClassroomCourse::query()
            ->active()
            ->roleTraining()
            ->ordered()
            ->with('activeLessons')
            ->get()
            ->unique('role')
            ->values();
    }

    /**
     * @param  array<int, int>  $lessonIds
     * @return Collection<int, ClassroomLessonProgress>
     */
    private function progressFor(User $user, array $lessonIds): Collection
    {
        if ($lessonIds === []) {
            return collect();
        }

        return ClassroomLessonProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');
    }

    /**
     * @param  Collection<int, ClassroomLessonProgress>  $progress
     * @return array<string, mixed>
     */
    private function courseSummary(ClassroomCourse $course, Collection $progress, ?ClassroomCertification $cert): array
    {
        $lessons = $course->activeLessons;
        $count = $lessons->count();
        $completed = $lessons->filter(fn (ClassroomLesson $l) => $progress->get($l->id)?->completed_at !== null)->count();

        return [
            'id' => (int) $course->id,
            'role' => (string) $course->role,
            'role_label' => $course->roleLabel(),
            'title' => (string) $course->title,
            'description' => $course->description,
            'rules_version' => (string) $course->rules_version,
            'lesson_count' => $count,
            'total_seconds' => (int) $lessons->sum('duration_seconds'),
            'completed_lessons' => $completed,
            'progress_pct' => $count > 0 ? (int) floor($completed * 100 / $count) : 0,
            'question_count' => (int) $course->question_count,
            'pass_score' => (int) $course->pass_score,
            'points_reward' => (int) $course->points_reward,
            'certified' => $cert !== null,
            'certified_at' => $cert?->certified_at?->toIso8601String(),
            'needs_refresh' => $cert !== null && (string) $cert->rules_version !== (string) $course->rules_version,
            'kind' => $course->isRoleTraining() ? 'role_training' : 'general',
            'audience' => $course->audienceKey(),
            'audience_label' => $course->audienceLabel(),
            'category' => $course->category_id ? self::categoryPayload($course->relationLoaded('category') ? $course->category : $course->category()->first()) : null,
            'level' => (string) ($course->level ?: 'beginner'),
            'level_label' => $course->levelLabel(),
            'cover_url' => $course->coverImageUrl(),
            'is_featured' => (bool) ($course->is_featured ?? false),
            'xp_reward' => (int) ($course->xp_reward ?? 0),
            'certificate_enabled' => (bool) ($course->certificate_enabled ?? true),
            'estimated_seconds' => (int) $lessons->sum(fn (ClassroomLesson $l) => $l->estimatedSeconds()),
            'lesson_types' => $lessons->countBy(fn (ClassroomLesson $l) => $l->lessonType())->all(),
            'exam_minutes' => ExamIntegrity::minutesFor((int) $course->question_count),
        ];
    }

    /**
     * 📚 แคตตาล็อกหลักสูตรทั่วไป (role = general) + สถานะของผู้ใช้ · กรองหมวด/คำค้น/เฉพาะที่ลงทะเบียน
     *
     * audience = ร้านค้า/ไรเดอร์/ผู้ซื้อ/พาร์ทเนอร์ → คอร์สของกลุ่มนั้น + คอร์ส "ทุกคน"
     *
     * @param  array{category?: string|null, q?: string|null, mine?: bool, audience?: string|null}  $filters
     * @return array{audiences: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>, courses: array<int, array<string, mixed>>}
     */
    public function catalog(User $user, array $filters = []): array
    {
        $query = ClassroomCourse::query()->active()->general()->with(['activeLessons', 'category'])
            ->orderByDesc('is_featured')->ordered();

        $audience = trim((string) ($filters['audience'] ?? ''));
        if ($audience !== '' && $audience !== ClassroomCourse::AUDIENCE_ALL && array_key_exists($audience, ClassroomCourse::AUDIENCES)) {
            $query->whereIn('audience', [$audience, ClassroomCourse::AUDIENCE_ALL]);
        }

        $categorySlug = trim((string) ($filters['category'] ?? ''));
        if ($categorySlug !== '') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like));
        }

        $enrollments = ClassroomEnrollment::query()->where('user_id', $user->id)->get()->keyBy('course_id');
        if (! empty($filters['mine'])) {
            $query->whereIn('id', $enrollments->keys()->all());
        }

        $courses = $query->get();
        $progress = $this->progressFor($user, $courses->flatMap(fn (ClassroomCourse $c) => $c->activeLessons->pluck('id'))->all());

        $audienceCounts = ClassroomCourse::query()->active()->general()
            ->selectRaw('audience, COUNT(*) as aggregate')->groupBy('audience')->pluck('aggregate', 'audience');
        $allCount = (int) ($audienceCounts[ClassroomCourse::AUDIENCE_ALL] ?? 0);

        return [
            'audiences' => collect([ClassroomCourse::AUDIENCE_MARKET, ...ClassroomCourse::ROLES])
                ->map(fn (string $key) => [
                    'key' => $key,
                    'label' => ClassroomCourse::AUDIENCES[$key],
                    'course_count' => (int) ($audienceCounts[$key] ?? 0) + $allCount,
                    'role_course_id' => ClassroomCourse::activeForRole($key === ClassroomCourse::AUDIENCE_MARKET ? ClassroomCourse::ROLE_SELLER : $key)?->id,
                ])
                ->values()
                ->all(),
            'categories' => ClassroomCategory::query()->active()->ordered()
                ->withCount(['courses' => fn ($q) => $q->active()->general()])
                ->get()
                ->filter(fn (ClassroomCategory $c) => $c->courses_count > 0)
                ->map(fn (ClassroomCategory $c) => self::categoryPayload($c) + ['course_count' => (int) $c->courses_count])
                ->values()
                ->all(),
            'courses' => $courses->map(fn (ClassroomCourse $course) => $this->courseSummary($course, $progress, null) + [
                'enrolled' => $enrollments->has($course->id),
                'course_completed' => $enrollments->get($course->id)?->completed_at !== null,
            ])->values()->all(),
        ];
    }

    /**
     * 🗄️ ข้อมูลการ์ดของคอร์สทุกชนิดในชั้นเรียน (ClassroomShelves) — จบแล้ว = เรียนครบ หรือสอบผ่านคอร์สอบรม
     *
     * @param  Collection<int, ClassroomCourse>  $courses  โหลด activeLessons + category มาแล้ว
     * @return array<int, array<string, mixed>> course_id => ข้อมูล
     */
    public function shelfCourses(User $user, Collection $courses): array
    {
        $progress = $this->progressFor($user, $courses->flatMap(fn (ClassroomCourse $c) => $c->activeLessons->pluck('id'))->all());
        $enrollments = ClassroomEnrollment::query()->where('user_id', $user->id)->get()->keyBy('course_id');
        $certs = ClassroomCertification::query()->where('user_id', $user->id)->get()->keyBy('role');

        $out = [];
        foreach ($courses as $course) {
            $cert = $course->isRoleTraining() ? $certs->get($course->role) : null;
            $out[(int) $course->id] = $this->courseSummary($course, $progress, $cert) + [
                'enrolled' => $enrollments->has($course->id),
                'course_completed' => $cert !== null || $enrollments->get($course->id)?->completed_at !== null,
            ];
        }

        return $out;
    }

    /**
     * 📖 คอร์สที่ลงทะเบียนไว้ทั้งหมด (ทุกชนิด) เรียงตามที่เรียนล่าสุด
     *
     * @return array<int, array<string, mixed>>
     */
    public function myCourses(User $user): array
    {
        $enrollments = ClassroomEnrollment::query()
            ->where('user_id', $user->id)
            ->with(['course' => fn ($q) => $q->with(['activeLessons', 'category'])])
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (ClassroomEnrollment $e) => $e->course !== null && $e->course->is_active);

        $progress = $this->progressFor($user, $enrollments->flatMap(fn (ClassroomEnrollment $e) => $e->course->activeLessons->pluck('id'))->all());
        $certificates = ClassroomCertificate::query()->with('course')->where('user_id', $user->id)->get()->keyBy('course_id');

        return $enrollments->map(function (ClassroomEnrollment $e) use ($progress, $certificates) {
            $course = $e->course;
            $lessonPayloads = $course->activeLessons->map(fn (ClassroomLesson $l) => ['id' => (int) $l->id, 'completed' => $progress->get($l->id)?->completed_at !== null])->all();
            $cert = $certificates->get($course->id);

            return $this->courseSummary($course, $progress, null) + [
                'enrolled' => true,
                'course_completed' => $e->completed_at !== null,
                'completed_at' => $e->completed_at?->toIso8601String(),
                'last_activity_at' => $e->last_activity_at?->toIso8601String(),
                'resume_lesson_id' => $this->resumeLessonId($lessonPayloads, $e->last_lesson_id),
                'certificate' => $cert ? self::certificatePayload($cert) : null,
            ];
        })->values()->all();
    }

    /**
     * ใบประกาศทั้งหมดของผู้ใช้ (ใหม่สุดก่อน)
     *
     * @return array<int, array<string, mixed>>
     */
    public function certificates(User $user): array
    {
        return ClassroomCertificate::query()
            ->with('course')
            ->where('user_id', $user->id)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ClassroomCertificate $c) => self::certificatePayload($c))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function certificatePayload(ClassroomCertificate $cert): array
    {
        $field = $cert->field();
        $special = CourseHonours::SPECIAL_CERTIFICATES[(string) $cert->course?->seed_key] ?? null;
        $design = $special['design'] ?? $field;

        return [
            'id' => (int) $cert->id,
            'code' => (string) $cert->code,
            'course_id' => $cert->course_id !== null ? (int) $cert->course_id : null,
            'course_title' => (string) $cert->course_title,
            'recipient_name' => (string) $cert->recipient_name,
            'score' => $cert->score,
            'total' => $cert->total,
            'issued_at' => $cert->issued_at?->toIso8601String(),
            'verify_url' => \Illuminate\Support\Facades\Route::has('classroom.verify') ? route('classroom.verify', $cert->code) : null,
            'field' => $field,
            'field_label' => $field === ClassroomCourse::AUDIENCE_ALL ? 'ความรู้สำหรับทุกคน' : 'สาย'.ClassroomCourse::AUDIENCES[$field],
            'is_core' => $cert->isCoreCourse(),
            'design' => $design,
            'level_label' => $special['level'] ?? null,
            'design_url' => asset('images/classroom/certificates/'.$design.'.jpg'),
            'thumb_url' => asset('images/classroom/certificates/'.$design.'-thumb.webp'),
            'trophy_url' => CourseHonours::image($field),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function categoryPayload(?ClassroomCategory $category): ?array
    {
        if ($category === null) {
            return null;
        }

        return [
            'id' => (int) $category->id,
            'name' => (string) $category->name,
            'slug' => (string) $category->slug,
            'icon' => $category->icon,
        ];
    }

    /**
     * บทเรียนจัดกลุ่มตามโมดูล (บทที่ไม่มีโมดูลอยู่กลุ่ม "บทเรียน" ท้ายสุด · ไม่มีโมดูลเลย = กลุ่มเดียว)
     *
     * @param  array<int, array<string, mixed>>  $lessonPayloads
     * @return array<int, array{id: int|null, title: string, description: string|null, lessons: array<int, array<string, mixed>>}>
     */
    private function moduleGroups(ClassroomCourse $course, array $lessonPayloads): array
    {
        $modules = $course->modules()->get();
        $groups = [];
        foreach ($modules as $module) {
            $items = array_values(array_filter($lessonPayloads, fn ($l) => $l['module_id'] === (int) $module->id));
            if ($items !== []) {
                $groups[] = ['id' => (int) $module->id, 'title' => (string) $module->title, 'description' => $module->description, 'lessons' => $items];
            }
        }

        $moduleIds = $modules->pluck('id')->map(fn ($id) => (int) $id)->all();
        $loose = array_values(array_filter($lessonPayloads, fn ($l) => $l['module_id'] === null || ! in_array($l['module_id'], $moduleIds, true)));
        if ($loose !== []) {
            $groups[] = ['id' => null, 'title' => $groups === [] ? 'บทเรียนทั้งหมด' : 'บทเรียนเพิ่มเติม', 'description' => null, 'lessons' => $loose];
        }

        return $groups;
    }

    /**
     * บทที่ควรเรียนต่อ: บทแรกที่ยังไม่จบ (ถ้าจบหมดแล้ว = บทล่าสุดที่เปิด หรือบทแรก)
     *
     * @param  array<int, array<string, mixed>>  $lessonPayloads
     */
    private function resumeLessonId(array $lessonPayloads, ?int $lastLessonId): ?int
    {
        foreach ($lessonPayloads as $lesson) {
            if (empty($lesson['completed'])) {
                return (int) $lesson['id'];
            }
        }

        if ($lastLessonId !== null) {
            foreach ($lessonPayloads as $lesson) {
                if ((int) $lesson['id'] === $lastLessonId) {
                    return $lastLessonId;
                }
            }
        }

        return isset($lessonPayloads[0]['id']) ? (int) $lessonPayloads[0]['id'] : null;
    }

    /**
     * @return Collection<int, ClassroomQuestion>
     */
    private function questionsOf(ClassroomAttempt $attempt): Collection
    {
        $ids = $attempt->questionIds();
        if ($ids === []) {
            return collect();
        }

        return ClassroomQuestion::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * ตัวเลือกตามลำดับที่แสดงให้ผู้สอบคนนี้
     *
     * @param  array<int, int>|null  $order
     * @return array<int, string>
     */
    private static function displayedChoices(ClassroomQuestion $question, ?array $order): array
    {
        $choices = $question->choiceList();
        if (! is_array($order) || $order === []) {
            return $choices;
        }

        $out = [];
        foreach ($order as $originalIndex) {
            if (array_key_exists((int) $originalIndex, $choices)) {
                $out[] = $choices[(int) $originalIndex];
            }
        }

        return $out;
    }
}
