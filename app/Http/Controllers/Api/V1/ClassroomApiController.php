<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\User;
use App\Services\Classroom\CertificateName;
use App\Services\Classroom\ClassroomEnrollmentService;
use App\Services\Classroom\ClassroomException;
use App\Services\Classroom\ClassroomExerciseService;
use App\Services\Classroom\ClassroomFirstVisit;
use App\Services\Classroom\ClassroomGuideCatalog;
use App\Services\Classroom\ClassroomLessonMedia;
use App\Services\Classroom\ClassroomPresenter;
use App\Services\Classroom\ClassroomProgressService;
use App\Services\Classroom\ClassroomQuizService;
use App\Services\Classroom\ClassroomRewardService;
use App\Services\Classroom\ClassroomShelves;
use App\Services\Classroom\ExamIntegrity;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 🎓 ห้องเรียน (แอป) — คำตอบ {success, data, message, code?} ข้อความไทยทั้งหมด
 *
 * - GET  /classroom/start                      → ยังไม่เคยเข้าห้องเรียนไหม + คอร์สแรกตามประเภทที่สมัคร (การ์ดเด่นและโฟกัสของน้อง Eve)
 * - POST /classroom/start                      → บันทึกว่าเข้าห้องเรียนแล้ว
 * - GET  /classroom/courses                    → คอร์สที่เปิดอยู่ (1 ต่อบทบาท) + ความคืบหน้า + สถานะใบรับรอง
 * - GET  /classroom/courses/{id}               → บทเรียน + quiz_unlocked + ผลสอบล่าสุด + เวลาที่สอบใหม่ได้
 * - POST /classroom/lessons/{id}/progress      {position_seconds, playing} → heartbeat ทุก 10 วิ (กันกดข้ามฝั่งเซิร์ฟเวอร์)
 * - POST /classroom/courses/{id}/quiz/start    → ชุดข้อสอบ (ไม่มีเฉลย) · 423 QUIZ_LOCKED · 429 QUIZ_COOLDOWN
 * - POST /classroom/attempts/{id}/submit       {answers: {"<question_id>": <choice_index>}} → ผล + ใบรับรอง
 *     410 ATTEMPT_EXPIRED · 409 ATTEMPT_SUBMITTED · ชุดของคนอื่น = 404
 * - GET  /classroom/guides                     → คู่มือทีละขั้นจากหน้าจอจริง (สรุป)
 * - GET  /classroom/guides/{slug}              → คู่มือเต็ม · 404 GUIDE_NOT_FOUND
 *
 * หลักสูตรครบชุด (2026-12-20):
 * - GET  /classroom/catalog?audience=&category=&q=&mine= → หลักสูตรทั่วไป + กลุ่มผู้เรียน + หมวด
 * - GET  /classroom/shelves?q=                → ชั้นเรียน (ขั้นต้น/กลาง/สูง/เสริมความรู้) แยกกลุ่มอาชีพ — ชุดเดียวกับหน้าเว็บ
 * - GET  /classroom/my                         → คอร์สที่ลงทะเบียน + สรุป XP/เลเวล/ตรา/ใบประกาศ
 * - POST /classroom/courses/{id}/enroll        → ลงทะเบียนเรียน (ฟรี)
 * - GET  /classroom/lessons/{id}               → บทเรียนเต็ม (บทความ content_html / แบบฝึกหัดไม่มีเฉลย) + บทก่อน/ถัดไป
 * - POST /classroom/lessons/{id}/complete      → อ่านบทความจบ · 422 READ_TOO_FAST {wait_seconds}
 * - POST /classroom/lessons/{id}/exercise      {answers} → ตรวจแบบฝึกหัด + เฉลย + XP/ตรา
 * - GET  /classroom/achievements               → สรุป + ตราทั้งหมด (ได้แล้ว/ความคืบหน้า) + อันดับ XP
 * - GET  /classroom/certificates               → ใบประกาศของฉัน
 * - GET  /classroom/certificates/{code}        → ใบประกาศใบเดียว (ของตัวเอง)
 * - POST /classroom/certificate-name            → ตั้งชื่อบนใบประกาศ {name}
 */
class ClassroomApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(
        private readonly ClassroomPresenter $presenter,
        private readonly ClassroomProgressService $progress,
        private readonly ClassroomQuizService $quiz,
        private readonly ClassroomGuideCatalog $guides,
        private readonly ClassroomEnrollmentService $enrollments,
        private readonly ClassroomExerciseService $exercises,
        private readonly ClassroomRewardService $rewards,
        private readonly ClassroomFirstVisit $firstVisit,
    ) {}

    /**
     * GET /classroom/start
     */
    public function start(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user) {
            $plan = $this->firstVisit->pending($user) ? $this->firstVisit->plan($user) : null;

            return $this->ok([
                'needed' => $plan !== null,   // ไม่มีหลักสูตรเปิดอยู่ = ไม่พาไปหน้าว่าง
                'lock' => $plan !== null && ! $this->firstVisit->busy($user),
                'known' => $plan['known'] ?? false,
                'audience' => $plan['audience'] ?? null,
                'label' => $plan['label'] ?? null,
                'reason' => $plan['reason'] ?? null,
                'course' => $plan ? ['id' => $plan['course_id'], 'title' => $plan['course']] : null,
            ]);
        });
    }

    /**
     * POST /classroom/start
     */
    public function markStarted(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok(['first' => $this->firstVisit->enter($user)]));
    }

    /**
     * GET /classroom/catalog
     */
    public function catalog(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok($this->presenter->catalog($user, [
            'category' => is_string($request->query('category')) ? $request->query('category') : null,
            'audience' => is_string($request->query('audience')) ? $request->query('audience') : null,
            'q' => is_string($request->query('q')) ? $request->query('q') : null,
            'mine' => $request->boolean('mine'),
        ])));
    }

    /**
     * GET /classroom/shelves
     */
    public function shelves(Request $request, ClassroomShelves $shelves): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok($shelves->build($user, ['q' => is_string($request->query('q')) ? $request->query('q') : null])));
    }

    /**
     * GET /classroom/my
     */
    public function my(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok([
            'summary' => $this->rewards->summary($user),
            'courses' => $this->presenter->myCourses($user),
        ]));
    }

    /**
     * POST /classroom/courses/{id}/enroll
     */
    public function enroll(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id) {
            $course = $this->activeCourse($id);
            $this->enrollments->enroll($user, $course);

            return $this->ok($this->presenter->courseDetail($user, $course), 'ลงทะเบียนเรียนแล้ว เริ่มบทแรกได้เลย');
        });
    }

    /**
     * GET /classroom/lessons/{id}
     */
    public function lesson(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id) {
            $lesson = $this->activeLesson($id);
            $this->progress->open($user, $lesson);
            $this->firstVisit->enter($user);

            $data = $this->presenter->lessonDetail($user, $lesson);
            // แอปแสดง content_html ใน WebView — ใส่ภาพประจำบทไว้ต้นเนื้อหา แอปรุ่นเดิมจึงเห็นภาพโดยไม่ต้องอัปเดต
            $content = app(ClassroomLessonMedia::class)->forApp((string) $data['content_html']);
            if ($content !== '' && $data['image_url'] !== null) {
                $data['content_html'] = '<p><img src="'.e($data['image_url']).'" alt="" width="960" height="540" style="display:block;width:100%;height:auto;border-radius:14px"></p>'."\n".$content;
            } elseif ($content !== '' && $data['screen'] !== null) {
                $label = e($data['screen']['label']);
                $data['content_html'] = '<p style="text-align:center"><img src="'.e($data['screen']['image_url']).'" alt="'.$label.'" width="585" height="1080" style="display:block;width:100%;max-width:280px;height:auto;margin:0 auto 8px;border-radius:22px;border:1px solid rgba(128,128,128,.35)"><small>หน้าจอจริง: '.$label.' (ข้อมูลตัวอย่าง)</small></p>'."\n".$content;
            } elseif ($content !== '') {
                $data['content_html'] = $content;
            }

            return $this->ok($data);
        });
    }

    /**
     * POST /classroom/lessons/{id}/complete — บทความ
     */
    public function completeLesson(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id) {
            $data = $this->progress->completeArticle($user, $this->activeLesson($id));

            return $this->ok($data, 'บันทึกว่าอ่านจบแล้ว');
        });
    }

    /**
     * POST /classroom/lessons/{id}/exercise {answers: {"<question_id>": index | [index, ...]}}
     */
    public function exercise(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'answers' => 'present|array',
        ], [
            'answers.present' => 'กรุณาส่งคำตอบ',
            'answers.array' => 'รูปแบบคำตอบไม่ถูกต้อง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id, $data) {
            $result = $this->exercises->submit($user, $this->activeLesson($id), (array) $data['answers']);

            return $this->ok($result, $result['passed'] ? 'ผ่านแบบฝึกหัดแล้ว เก่งมาก!' : 'ยังไม่ผ่าน ดูเฉลยแล้วลองใหม่ได้เลย');
        });
    }

    /**
     * GET /classroom/achievements
     */
    public function achievements(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok([
            'summary' => $this->rewards->summary($user),
            'badges' => $this->rewards->badgeBoard($user),
            'leaderboard' => $this->rewards->leaderboard($user, 30),
        ]));
    }

    /**
     * GET /classroom/certificates
     */
    public function certificates(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok($this->presenter->certificates($user)));
    }

    /**
     * GET /classroom/certificates/{code}
     */
    public function certificate(Request $request, string $code): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $code) {
            $cert = ClassroomCertificate::query()
                ->where('user_id', $user->id)
                ->where('code', ClassroomCertificate::normalizeCode($code))
                ->first();

            return $cert === null
                ? $this->fail('CERTIFICATE_NOT_FOUND', 'ไม่พบใบประกาศนี้', 404)
                : $this->ok(ClassroomPresenter::certificatePayload($cert));
        });
    }

    /**
     * POST /classroom/certificate-name {name} — ตั้งชื่อบนใบประกาศ (ใบเดิมทุกใบใช้ชื่อนี้ด้วย) → สรุปผู้เรียนล่าสุด
     */
    public function certificateName(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $request) {
            CertificateName::change($user, $request->input('name'));

            return $this->ok($this->rewards->summary($user), 'บันทึกชื่อบนใบประกาศแล้ว');
        });
    }

    /**
     * GET /classroom/guides — คู่มือทีละขั้นจากหน้าจอจริง (สรุป: จำนวนบท/ขั้น + ภาพปก)
     */
    public function guides(): JsonResponse
    {
        return $this->run(fn () => $this->ok($this->guides->allForApp()));
    }

    /**
     * GET /classroom/guides/{slug} — คู่มือเต็ม: บท → ขั้นตอน → image_url + marks[].box (% ของภาพ) + open_url
     */
    public function guide(string $slug): JsonResponse
    {
        $guide = $this->guides->findForApp($slug);

        return $guide === null
            ? $this->fail('GUIDE_NOT_FOUND', 'ไม่พบคู่มือนี้', 404)
            : $this->ok($guide);
    }

    /**
     * GET /classroom/courses
     */
    public function courses(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok($this->presenter->courseList($user)));
    }

    /**
     * GET /classroom/courses/{id}
     */
    public function course(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(fn () => $this->ok($this->presenter->courseDetail($user, $this->activeCourse($id))));
    }

    /**
     * POST /classroom/lessons/{id}/progress {position_seconds:int, playing:bool}
     */
    public function progress(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'position_seconds' => 'required|integer|min:0|max:86400',
            'playing' => 'sometimes|boolean',
        ], [
            'position_seconds.required' => 'กรุณาส่งตำแหน่งวิดีโอ (วินาที)',
            'position_seconds.integer' => 'ตำแหน่งวิดีโอต้องเป็นตัวเลขวินาที',
            'position_seconds.min' => 'ตำแหน่งวิดีโอต้องไม่ติดลบ',
            'position_seconds.max' => 'ตำแหน่งวิดีโอไม่ถูกต้อง',
            'playing.boolean' => 'สถานะการเล่นต้องเป็น true หรือ false',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id, $data) {
            $lesson = ClassroomLesson::query()->find($id);
            if ($lesson === null) {
                throw ClassroomException::lessonNotFound();
            }

            return $this->ok($this->progress->record($user, $lesson, (int) $data['position_seconds'], (bool) ($data['playing'] ?? true)));
        });
    }

    /**
     * POST /classroom/courses/{id}/quiz/start
     */
    public function startQuiz(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id) {
            $attempt = $this->quiz->start($user, $this->activeCourse($id));

            return $this->ok($this->presenter->attemptQuestions($attempt), 'เริ่มสอบได้เลย มีเวลา '.ExamIntegrity::minutesFor((int) $attempt->total).' นาที');
        });
    }

    /**
     * POST /classroom/attempts/{id}/submit {answers: {"<question_id>": <choice_index>}}
     */
    public function submit(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'answers' => 'present|array',
        ], [
            'answers.present' => 'กรุณาส่งคำตอบ',
            'answers.array' => 'รูปแบบคำตอบไม่ถูกต้อง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $request->user();

        return $this->run(function () use ($user, $id, $data, $request) {
            $result = $this->quiz->submit($user, $id, (array) $data['answers'], (array) $request->input('integrity', []), $request->ip());
            $payload = $this->presenter->attemptResult($result['attempt'], $result['certification'], $result['completion'] ?? null);

            $message = $payload['passed']
                ? (($payload['certification']['newly_certified'] ?? false) ? 'ยินดีด้วย! คุณผ่านการอบรมแล้ว' : 'สอบผ่านแล้ว')
                : 'ยังไม่ผ่าน ลองทบทวนบทเรียนแล้วสอบใหม่ได้';

            return $this->ok($payload, $message);
        });
    }

    private function activeCourse(int $id): ClassroomCourse
    {
        $course = ClassroomCourse::query()->active()->find($id);
        if ($course === null) {
            throw ClassroomException::courseNotFound();
        }

        return $course;
    }

    private function activeLesson(int $id): ClassroomLesson
    {
        $lesson = ClassroomLesson::query()->with('course')->find($id);
        if ($lesson === null || ! $lesson->is_active || ! $lesson->course?->is_active) {
            throw ClassroomException::lessonNotFound();
        }

        return $lesson;
    }

    private function run(callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (ClassroomException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), $e->status, $e->data);
        } catch (\Throwable $e) {
            Log::error('ClassroomApi: failed', ['error' => SafeLog::exceptionMessage($e)]);

            return $this->fail('CLASSROOM_ERROR', 'ระบบห้องเรียนขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง', 500);
        }
    }
}
