<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ClassroomAttempt;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\User;
use App\Services\Classroom\CertificateName;
use App\Services\Classroom\ClassroomEnrollmentService;
use App\Services\Classroom\ClassroomException;
use App\Services\Classroom\ClassroomExerciseService;
use App\Services\Classroom\ClassroomFirstVisit;
use App\Services\Classroom\ClassroomGuideCatalog;
use App\Services\Classroom\ClassroomPaths;
use App\Services\Classroom\ClassroomPresenter;
use App\Services\Classroom\ClassroomProgressService;
use App\Services\Classroom\ClassroomQuizService;
use App\Services\Classroom\ClassroomRewardService;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * 🎓 ห้องเรียนบนเว็บ (/user/classroom) — ใช้ service ชุดเดียวกับแอป (ผลเหมือนกันทุกช่องทาง)
 *
 * - index        สรุปผู้เรียน (XP/เลเวล/ตรา/ใบประกาศ) + คอร์สของฉัน + คอร์ส 3 บทบาท + แคตตาล็อกหลักสูตรทั่วไป
 * - course       บทเรียน (จัดตามโมดูล) + ลงทะเบียน/เรียนต่อ + สถานะสอบ + ใบประกาศ
 * - lesson       วิดีโอ (heartbeat ทุก 10 วิ) · บทความ (นับเวลาอ่าน + ปุ่มอ่านจบ) · แบบฝึกหัด (ตรวจทันที)
 * - startQuiz    เริ่มสอบ → พาไปหน้าข้อสอบ · quiz/submit/result (รองรับข้อเลือกได้หลายคำตอบ / ถูก-ผิด)
 * - certificateName ผู้เรียนตั้งชื่อบนใบประกาศเองที่การ์ดแรกของหน้าห้องเรียน
 * - my / achievements / certificates / certificate   คอร์สของฉัน · ตรา+อันดับ XP · ใบประกาศ (หน้าพิมพ์เฉพาะเจ้าของ)
 * - guide        คู่มือใช้งานทีละขั้นพร้อมภาพหน้าจอจริง (ClassroomGuideCatalog)
 *
 * ⚠️ XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน ไม่แลกเหรียญ/กระเป๋าเงิน
 */
class ClassroomController extends Controller
{
    public function __construct(
        private readonly ClassroomPresenter $presenter,
        private readonly ClassroomProgressService $progress,
        private readonly ClassroomQuizService $quiz,
        private readonly ClassroomGuideCatalog $guides,
        private readonly ClassroomEnrollmentService $enrollments,
        private readonly ClassroomExerciseService $exercises,
        private readonly ClassroomRewardService $rewards,
        private readonly ClassroomPaths $paths,
        private readonly ClassroomFirstVisit $firstVisit,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        // 🎒 เข้าครั้งแรก: น้อง Eve ชี้คอร์สที่ตรงกับประเภทที่สมัครมา (x-eve.tour อ่านค่านี้)
        $isFirst = $this->firstVisit->enter($user);
        $request->attributes->set('classroom.first', $isFirst);

        $filters = [
            'category' => is_string($request->query('category')) ? mb_substr(trim($request->query('category')), 0, 120) : '',
            // (2026-12-20) แยกหลักสูตรตามกลุ่ม: market|seller|rider|buyer|partner
            'audience' => is_string($request->query('audience')) && isset(ClassroomPaths::PATHS[$request->query('audience')]) ? $request->query('audience') : '',
            'q' => is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '',
        ];

        // คอร์สที่กำลังเรียน (ยังไม่จบ) ขึ้นก่อน — โชว์บนหน้าแรกไม่เกิน 4 คอร์ส
        $myCourses = collect($this->presenter->myCourses($user))
            ->sortBy(fn (array $c) => $c['course_completed'] ? 1 : 0)
            ->values();

        $catalog = $this->presenter->catalog($user, $filters);
        $filtered = array_filter($filters) !== [];
        // แผนที่การเรียนใช้หลักสูตรทั้งหมดเสมอ ไม่ขึ้นกับตัวกรองของแคตตาล็อก
        $paths = $this->paths->build($filtered ? $this->presenter->catalog($user)['courses'] : $catalog['courses']);
        $suggested = $filters['audience'] !== '' ? $filters['audience'] : $this->paths->suggest($user);

        return view('user.classroom.index', [
            'courses' => $this->presenter->courseList($user),
            'paths' => $paths,
            'activePath' => isset($paths[$suggested]) ? $suggested : (string) array_key_first($paths),
            'guides' => $this->guides->all(),
            'summary' => $this->rewards->summary($user),
            'myCourses' => $myCourses->take(4)->all(),
            'myCourseTotal' => $myCourses->count(),
            'catalog' => $catalog,
            'filters' => $filters,
            'hasGeneral' => ClassroomCourse::query()->active()->general()->exists(),
            // 🎓 คอร์สที่บังคับสอบก่อนเปิดร้าน/รับงาน ขึ้นบนสุด แยกจากคอร์สที่เลือกเรียนเอง
            'requiredRoles' => app(\App\Services\Classroom\TrainingGate::class)->pendingRoles($user),
            'firstPlan' => $isFirst ? $this->firstVisit->plan($user) : null,
            'pageTitle' => 'ห้องเรียนเศรษฐี',
        ]);
    }

    public function course(Request $request, int $course): View
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->activeCourseOr404($course);
        $this->firstVisit->enter($user);

        return view('user.classroom.course', [
            'course' => $this->presenter->courseDetail($user, $model),
            'guides' => $model->isRoleTraining() ? $this->guides->forRole((string) $model->role) : [],
            'pageTitle' => $model->title,
        ]);
    }

    /**
     * POST ลงทะเบียนเรียน (ฟรี) → พาไปบทที่ควรเรียนต่อ (ไม่มีบทเรียน = กลับหน้าคอร์ส)
     */
    public function enroll(Request $request, int $course): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->activeCourseOr404($course);

        $this->enrollments->enroll($user, $model);
        $resume = $this->presenter->courseDetail($user, $model)['resume_lesson_id'] ?? null;

        return $resume
            ? redirect()->route('user.classroom.lesson', $resume)->with('success', 'ลงทะเบียนเรียนแล้ว เริ่มบทแรกได้เลย')
            : redirect()->route('user.classroom.course', $model->id)->with('success', 'ลงทะเบียนเรียนแล้ว บทเรียนจะเปิดเร็วๆ นี้');
    }

    /**
     * 📖 คู่มือใช้งานทีละขั้นจากหน้าจอจริง (อ่านได้ทุกคน ไม่ผูกกับการสอบ)
     */
    public function guide(string $guide): View
    {
        $data = $this->guides->find($guide);
        abort_if($data === null, 404);

        return view('user.classroom.guide', [
            'guide' => $data,
            'pageTitle' => $data['title'],
        ]);
    }

    public function lesson(Request $request, int $lesson): View
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->activeLessonOr404($lesson);

        // ทุกชนิด: สร้างแถวความคืบหน้า + ลงทะเบียน + (บทความ) เริ่มนับเวลาอ่าน — เหมือน GET /api/v1/classroom/lessons/{id}
        $this->progress->open($user, $model);
        $this->firstVisit->enter($user);

        if (! $model->isVideo()) {
            $detail = $this->presenter->lessonDetail($user, $model);

            return view($model->isArticle() ? 'user.classroom.lesson-article' : 'user.classroom.lesson-exercise', [
                'lesson' => $detail,
                // หน้าจอของบทนี้มีภาพที่ใส่เลขกำกับไว้ในคู่มือแล้ว → โชว์ชุดนั้นแทนภาพเปล่า
                'topic' => $this->guides->topicForRoute($detail['screen']['route'] ?? null, $detail['screen']['guide'] ?? null),
                'pageTitle' => $model->title,
            ]);
        }

        $course = $model->course;
        $lessons = $course->activeLessons()->get();
        $position = $lessons->search(fn (ClassroomLesson $l) => (int) $l->id === (int) $model->id);
        $progress = ClassroomLessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $model->id)->first();

        return view('user.classroom.lesson', [
            'course' => $course,
            'lesson' => $this->presenter->lessonPayload($model, $progress),
            'lessonNumber' => $position === false ? null : $position + 1,
            'lessonTotal' => $lessons->count(),
            'previousLesson' => $position !== false && $position > 0 ? $lessons[$position - 1] : null,
            'nextLesson' => $position !== false ? ($lessons[$position + 1] ?? null) : null,
            'quizUnlocked' => $this->progress->quizUnlocked($user, $course),
            'pageTitle' => $model->title,
        ]);
    }

    /**
     * POST heartbeat จากหน้าเล่นวิดีโอ (session + CSRF) → JSON เดียวกับแอป
     */
    public function progress(Request $request, int $lesson): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'position_seconds' => 'required|integer|min:0|max:86400',
            'playing' => 'sometimes|boolean',
        ], [
            'position_seconds.required' => 'กรุณาส่งตำแหน่งวิดีโอ (วินาที)',
            'position_seconds.integer' => 'ตำแหน่งวิดีโอต้องเป็นตัวเลขวินาที',
            'position_seconds.min' => 'ตำแหน่งวิดีโอต้องไม่ติดลบ',
            'position_seconds.max' => 'ตำแหน่งวิดีโอไม่ถูกต้อง',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => (string) $validator->errors()->first()], 422);
        }

        /** @var User $user */
        $user = $request->user();

        try {
            $model = ClassroomLesson::query()->find($lesson);
            if ($model === null) {
                throw ClassroomException::lessonNotFound();
            }
            $data = $this->progress->record($user, $model, (int) $request->input('position_seconds'), $request->boolean('playing', true));

            return response()->json(['success' => true, 'message' => 'สำเร็จ', 'data' => $data]);
        } catch (ClassroomException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            Log::error('Classroom web progress failed', ['error' => SafeLog::exceptionMessage($e)]);

            return response()->json(['success' => false, 'code' => 'CLASSROOM_ERROR', 'message' => 'บันทึกเวลาดูไม่สำเร็จ กรุณาลองใหม่'], 500);
        }
    }

    /**
     * POST อ่านบทความจบ (fetch + CSRF) → JSON เดียวกับ POST /api/v1/classroom/lessons/{id}/complete
     * อ่านยังไม่ครบเวลา = 422 READ_TOO_FAST {data.wait_seconds}
     */
    public function completeLesson(Request $request, int $lesson): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->json(function () use ($user, $lesson) {
            $data = $this->progress->completeArticle($user, $this->activeLessonOrFail($lesson));
            $data['certificate_url'] = $data['certificate_code'] ? route('user.classroom.certificate', $data['certificate_code']) : null;

            return response()->json(['success' => true, 'message' => 'บันทึกว่าอ่านจบแล้ว', 'data' => $data]);
        }, 'บันทึกการอ่านไม่สำเร็จ กรุณาลองใหม่');
    }

    /**
     * POST ส่งแบบฝึกหัด {answers: {"<question_id>": index | [index, ...]}} → ผล + เฉลย (เหมือนแอป)
     * พร้อม html = เฉลยรายข้อที่เรนเดอร์จากเซิร์ฟเวอร์ (หน้าเว็บไม่ต้องอ่านคีย์เฉลยเอง)
     */
    public function exercise(Request $request, int $lesson): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'answers' => 'present|array',
        ], [
            'answers.present' => 'กรุณาส่งคำตอบ',
            'answers.array' => 'รูปแบบคำตอบไม่ถูกต้อง',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => (string) $validator->errors()->first()], 422);
        }

        /** @var User $user */
        $user = $request->user();

        return $this->json(function () use ($user, $lesson, $request) {
            $result = $this->exercises->submit($user, $this->activeLessonOrFail($lesson), (array) $request->input('answers', []));
            $result['certificate_url'] = $result['certificate_code'] ? route('user.classroom.certificate', $result['certificate_code']) : null;

            return response()->json([
                'success' => true,
                'message' => $result['passed'] ? 'ผ่านแบบฝึกหัดแล้ว เก่งมาก!' : 'ยังไม่ผ่าน ดูเฉลยแล้วลองใหม่ได้เลย',
                'data' => $result,
                'html' => view('user.classroom.partials.exercise-review', ['results' => $result['results']])->render(),
            ]);
        }, 'ตรวจแบบฝึกหัดไม่สำเร็จ กรุณาลองใหม่');
    }

    public function startQuiz(Request $request, int $course): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->activeCourseOr404($course);

        try {
            $attempt = $this->quiz->start($user, $model);
        } catch (ClassroomException $e) {
            return redirect()->route('user.classroom.course', $model->id)->with('error', $e->getMessage());
        }

        return redirect()->route('user.classroom.attempt', $attempt->id);
    }

    public function attempt(Request $request, int $attempt): View|RedirectResponse
    {
        $model = $this->ownAttemptOr404($request, $attempt);

        if ($model->isSubmitted()) {
            return redirect()->route('user.classroom.result', $model->id);
        }
        if ($model->isExpired()) {
            return redirect()->route('user.classroom.course', $model->course_id)
                ->with('error', 'หมดเวลาทำข้อสอบชุดนี้แล้ว กรุณาเริ่มสอบใหม่');
        }

        return view('user.classroom.quiz', [
            'course' => $model->course,
            'quiz' => $this->presenter->attemptQuestions($model),
            'pageTitle' => 'สอบ: '.$model->course?->title,
        ]);
    }

    public function submit(Request $request, int $attempt): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $answers = $request->input('answers', []);

        try {
            $result = $this->quiz->submit($user, $attempt, is_array($answers) ? $answers : [], (array) $request->input('integrity', []), $request->ip());
        } catch (ClassroomException $e) {
            if ($e->errorCode === 'ATTEMPT_SUBMITTED') {
                return redirect()->route('user.classroom.result', $attempt);
            }
            if ($e->errorCode === 'ATTEMPT_NOT_FOUND') {
                abort(404);
            }

            $courseId = ClassroomAttempt::query()->whereKey($attempt)->where('user_id', $user->id)->value('course_id');

            return $courseId
                ? redirect()->route('user.classroom.course', $courseId)->with('error', $e->getMessage())
                : redirect()->route('user.classroom.index')->with('error', $e->getMessage());
        }

        $certification = $result['certification'];
        $completion = is_array($result['completion'] ?? null) ? $result['completion'] : null;

        return redirect()->route('user.classroom.result', $result['attempt']->id)
            ->with('classroom_outcome', [
                'newly_certified' => (bool) ($certification['newly_certified'] ?? false),
                'refreshed' => (bool) ($certification['refreshed'] ?? false),
                'points_awarded' => (int) ($certification['points_awarded'] ?? 0),
            ])
            // เก็บเฉพาะค่าธรรมดาใน session (ไม่เก็บโมเดล) — ใบประกาศให้ presenter ค้นจาก ผู้ใช้+คอร์ส เอง
            ->with('classroom_completion', $completion === null ? null : [
                'xp_awarded' => (int) ($completion['xp_awarded'] ?? 0),
                'badges' => array_values(array_filter((array) ($completion['badges'] ?? []), 'is_array')),
                'course_completed' => (bool) ($completion['course_completed'] ?? false),
            ]);
    }

    public function result(Request $request, int $attempt): View|RedirectResponse
    {
        $model = $this->ownAttemptOr404($request, $attempt);
        if (! $model->isSubmitted()) {
            return redirect()->route('user.classroom.attempt', $model->id);
        }

        $flash = $request->session()->get('classroom_outcome');
        $outcome = is_array($flash) ? array_merge(['certification' => null], $flash) : null;
        $completion = $request->session()->get('classroom_completion');

        return view('user.classroom.result', [
            'course' => $model->course,
            'result' => $this->presenter->attemptResult($model, $outcome, is_array($completion) ? $completion : null),
            'pageTitle' => 'ผลสอบ: '.$model->course?->title,
        ]);
    }

    /**
     * 📚 คอร์สของฉัน + ใบประกาศ
     */
    public function my(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('user.classroom.my', [
            'summary' => $this->rewards->summary($user),
            'courses' => $this->presenter->myCourses($user),
            'certificates' => $this->presenter->certificates($user),
            'pageTitle' => 'คอร์สของฉัน',
        ]);
    }

    /**
     * 🏅 ความสำเร็จ: สรุป + ตราทั้งหมด (ความคืบหน้า) + อันดับ XP 30 วันล่าสุด
     */
    public function achievements(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('user.classroom.achievements', [
            'summary' => $this->rewards->summary($user),
            'badges' => $this->rewards->badgeBoard($user),
            'leaderboard' => $this->rewards->leaderboard($user, 30),
            'pageTitle' => 'ความสำเร็จในห้องเรียนเศรษฐี',
        ]);
    }

    /**
     * 📜 ใบประกาศของฉัน
     */
    public function certificates(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('user.classroom.certificates', [
            'certificates' => $this->presenter->certificates($user),
            'pageTitle' => 'ใบประกาศของฉัน',
        ]);
    }

    /**
     * 🖨️ ใบประกาศใบเดียว (หน้าพิมพ์ A4 แนวนอน) — เฉพาะเจ้าของ · ของคนอื่น/ไม่มี = 404
     */
    public function certificate(Request $request, string $code): View
    {
        $cert = ClassroomCertificate::query()
            ->where('user_id', $request->user()->id)
            ->where('code', ClassroomCertificate::normalizeCode($code))
            ->first();
        abort_if($cert === null, 404);

        return view('user.classroom.certificate', [
            'certificate' => ClassroomPresenter::certificatePayload($cert),
            'pageTitle' => 'ใบประกาศ: '.$cert->course_title,
        ]);
    }

    /**
     * ✍️ ตั้งชื่อบนใบประกาศ (การ์ดแรกของห้องเรียน) — ใบเดิมทุกใบใช้ชื่อนี้ด้วย
     */
    public function certificateName(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $card = redirect()->to(route('user.classroom.index').'#certificate-name');

        try {
            $changed = CertificateName::change($user, $request->input('certificate_name'));
        } catch (ClassroomException $e) {
            return $card->withInput()->withErrors(['certificate_name' => $e->getMessage()]);
        }

        return $card->with('success', 'บันทึกชื่อบนใบประกาศแล้ว'.($changed > 0 ? ' ใบเดิม '.$changed.' ใบเปลี่ยนตามแล้ว' : ''));
    }

    private function activeCourseOr404(int $id): ClassroomCourse
    {
        $course = ClassroomCourse::query()->active()->find($id);
        abort_if($course === null, 404);

        return $course;
    }

    private function activeLessonOr404(int $id): ClassroomLesson
    {
        $lesson = ClassroomLesson::query()->with('course')->find($id);
        abort_if($lesson === null || ! $lesson->is_active || ! $lesson->course?->is_active, 404);

        return $lesson;
    }

    /**
     * เหมือน activeLessonOr404 แต่โยน ClassroomException (ปลายทาง JSON ตอบ 404 LESSON_NOT_FOUND)
     */
    private function activeLessonOrFail(int $id): ClassroomLesson
    {
        $lesson = ClassroomLesson::query()->with('course')->find($id);
        if ($lesson === null || ! $lesson->is_active || ! $lesson->course?->is_active) {
            throw ClassroomException::lessonNotFound();
        }

        return $lesson;
    }

    /**
     * ห่อปลายทาง JSON: ClassroomException → {success:false, code, message, data?} · อื่นๆ → 500 ข้อความไทย
     */
    private function json(callable $callback, string $fallbackMessage): JsonResponse
    {
        try {
            return $callback();
        } catch (ClassroomException $e) {
            $body = ['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()];
            if ($e->data !== []) {
                $body['data'] = $e->data;
            }

            return response()->json($body, $e->status);
        } catch (\Throwable $e) {
            Log::error('Classroom web JSON failed', ['error' => SafeLog::exceptionMessage($e)]);

            return response()->json(['success' => false, 'code' => 'CLASSROOM_ERROR', 'message' => $fallbackMessage], 500);
        }
    }

    private function ownAttemptOr404(Request $request, int $id): ClassroomAttempt
    {
        $attempt = ClassroomAttempt::query()->with('course')->whereKey($id)->where('user_id', $request->user()->id)->first();
        abort_if($attempt === null, 404);

        return $attempt;
    }
}
