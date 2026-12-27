<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassroomAttempt;
use App\Models\ClassroomCategory;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCertification;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomModule;
use App\Models\ClassroomQuestion;
use App\Services\Classroom\TrainingBadge;
use App\Services\Classroom\YouTubeId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 🎓 หลังบ้านห้องเรียน (/admin/classroom)
 *
 * - คอร์ส 3 บทบาท: แก้ชื่อ/คำอธิบาย/รุ่นกติกา/จำนวนข้อ/เกณฑ์ผ่าน/คะแนน/เวลารอสอบใหม่ (เปิดได้ทีละ 1 คอร์สต่อบทบาท)
 *   เปลี่ยนรุ่นกติกา → ใบรับรองรุ่นเก่ากลายเป็น "ควรทบทวน" อัตโนมัติ (คะแนนไม่หาย)
 * - บทเรียน: วางลิงก์ YouTube แบบไหนก็ได้ (แยกรหัส 11 ตัวเอง) + ความยาว mm:ss · จัดลำดับ · เปิด/ปิด · ลบ (ยืนยันก่อน)
 * - คลังข้อสอบ: เพิ่ม/แก้/เปิดปิด/ลบ (ตัวเลือก 2–6 ข้อ ถูก 1 ข้อ + คำอธิบาย)
 * - สถิติ: ผู้เรียน บทที่จบ การสอบ อัตราผ่าน รายชื่อผู้ผ่านการอบรม
 *
 * (2026-12-20) ระบบหลักสูตรครบชุด:
 * - หลักสูตรทั่วไป (role = general): สร้าง/แก้/ปิด/ลบได้หลายคอร์ส (ลบได้เฉพาะคอร์สที่ยังไม่เคยออกใบประกาศ)
 *   คอร์สอบรมตามบทบาทยังสร้าง/ลบไม่ได้เหมือนเดิม
 * - บทเรียน 3 ชนิด: วิดีโอ · บทความ (Markdown) · แบบฝึกหัด — จัดเข้าโมดูลได้ (โมดูลอยู่ที่ Classroom\ClassroomModuleController)
 * - คลังข้อสอบ: ข้อสอบท้ายคอร์ส (lesson_id = null) แยกจากข้อแบบฝึกหัด (?lesson=ID) · ชนิดข้อ single/multiple/true_false
 * - หมวด ตราสัญลักษณ์ ผู้เรียน ใบประกาศ อยู่ใน app/Http/Controllers/Admin/Classroom/*
 * ⚠️ XP เป็นแต้มประสบการณ์เท่านั้น ไม่ใช่เงิน ไม่แลกเหรียญ/กระเป๋าเงิน
 */
class ClassroomAdminController extends Controller
{
    // =====================================================
    // คอร์ส
    // =====================================================

    public function index(): View
    {
        $courses = ClassroomCourse::query()
            ->roleTraining()
            ->ordered()
            ->withCount([
                'lessons',
                'lessons as active_lessons_count' => fn ($q) => $q->where('is_active', true),
                'examQuestions as active_questions_count' => fn ($q) => $q->where('is_active', true),
                'attempts as submitted_attempts_count' => fn ($q) => $q->whereNotNull('submitted_at'),
                'attempts as passed_attempts_count' => fn ($q) => $q->whereNotNull('submitted_at')->where('passed', true),
            ])
            ->get();

        $certCounts = ClassroomCertification::query()
            ->select('role', DB::raw('COUNT(*) as total'))
            ->groupBy('role')
            ->pluck('total', 'role');

        // หลักสูตรทั่วไป (มีได้หลายคอร์ส)
        $generalCourses = ClassroomCourse::query()
            ->general()
            ->with('category:id,name,icon')
            ->ordered()
            ->withCount([
                'lessons',
                'lessons as active_lessons_count' => fn ($q) => $q->where('is_active', true),
                'enrollments',
                'enrollments as completed_enrollments_count' => fn ($q) => $q->whereNotNull('completed_at'),
                'courseCertificates',
            ])
            ->get();

        return view('admin.classroom.index', [
            'courses' => $courses,
            'certCounts' => $certCounts,
            'generalCourses' => $generalCourses,
            'certificateTotal' => ClassroomCertificate::query()->count(),
        ]);
    }

    public function createCourse(): View
    {
        return view('admin.classroom.course-create', [
            'categories' => ClassroomCategory::query()->ordered()->get(),
        ]);
    }

    /**
     * สร้างหลักสูตรทั่วไป — ตั้งค่าข้อสอบท้ายคอร์สทีหลังได้ในหน้าแก้ไข (ไม่มีข้อสอบ = เรียนครบก็จบ)
     */
    public function storeCourse(Request $request): RedirectResponse
    {
        $data = $request->validate($this->courseMetaRules() + [
            'is_active' => 'sometimes|boolean',
        ], $this->courseMessages());

        $course = ClassroomCourse::create([
            'role' => ClassroomCourse::ROLE_GENERAL,
            'audience' => $data['audience'] ?? ClassroomCourse::AUDIENCE_ALL,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'level' => $data['level'] ?? 'beginner',
            'cover_url' => $data['cover_url'] ?? null,
            'xp_reward' => (int) ($data['xp_reward'] ?? 50),
            'certificate_enabled' => $request->boolean('certificate_enabled', true),
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active'),
            // ค่าข้อสอบท้ายคอร์สตั้งต้น (ใช้เมื่อเพิ่มข้อสอบแล้วเท่านั้น)
            'rules_version' => now()->format('Y-m'),
            'question_count' => 10,
            'pass_score' => 7,
            'points_reward' => 0,
            'retry_cooldown_seconds' => 0,
            'sort_order' => (int) ClassroomCourse::query()->general()->max('sort_order') + 1,
        ]);

        return redirect()->route('admin.classroom.courses.edit', $course)
            ->with('success', 'สร้างหลักสูตร "'.$course->title.'" แล้ว — เพิ่มโมดูลและบทเรียนได้เลย');
    }

    /**
     * ลบหลักสูตรทั่วไป — คอร์สอบรมตามบทบาทลบไม่ได้ · ออกใบประกาศไปแล้วให้ปิดคอร์สแทน
     */
    public function destroyCourse(ClassroomCourse $course): RedirectResponse
    {
        if ($course->role !== ClassroomCourse::ROLE_GENERAL) {
            return redirect()->route('admin.classroom.courses.edit', $course)
                ->with('error', 'คอร์สอบรมตามบทบาทลบไม่ได้ — ถ้าไม่ใช้แล้วให้ปิดคอร์สแทน');
        }

        $issued = $course->courseCertificates()->count();
        if ($issued > 0) {
            return redirect()->route('admin.classroom.courses.edit', $course)
                ->with('error', 'หลักสูตรนี้ออกใบประกาศไปแล้ว '.number_format($issued).' ใบ จึงลบไม่ได้ — ให้ปิดหลักสูตรแทน (ใบประกาศเดิมยังตรวจสอบได้)');
        }

        $title = $course->title;
        $course->delete();

        return redirect()->route('admin.classroom.index')->with('success', 'ลบหลักสูตร "'.$title.'" แล้ว');
    }

    public function editCourse(ClassroomCourse $course): View
    {
        $course->load([
            'lessons' => fn ($q) => $q->withCount('exerciseQuestions')->orderBy('sort_order')->orderBy('id'),
            'modules',
            'category',
        ]);

        $completedByLesson = ClassroomLessonProgress::query()
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->whereNotNull('completed_at')
            ->select('lesson_id', DB::raw('COUNT(*) as total'))
            ->groupBy('lesson_id')
            ->pluck('total', 'lesson_id');

        return view('admin.classroom.edit', [
            'course' => $course,
            'completedByLesson' => $completedByLesson,
            'certifiedCount' => $course->isRoleTraining()
                ? ClassroomCertification::query()->where('role', $course->role)->count()
                : $course->courseCertificates()->count(),
            'categories' => ClassroomCategory::query()->ordered()->get(),
            'examQuestionCount' => $course->examQuestions()->where('is_active', true)->count(),
        ]);
    }

    public function updateCourse(Request $request, ClassroomCourse $course): RedirectResponse
    {
        $roleTraining = $course->isRoleTraining();

        // บทบาทของคอร์สแก้ไม่ได้ (ไม่รับฟิลด์ role)
        $rules = $this->courseMetaRules() + [
            'rules_version' => [$roleTraining ? 'required' : 'sometimes', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/'],
            'question_count' => 'required|integer|min:1|max:100',
            'pass_score' => 'required|integer|min:1|lte:question_count',
            'points_reward' => ($roleTraining ? 'required' : 'sometimes').'|integer|min:0|max:1000',
            'retry_cooldown_seconds' => 'required|integer|min:0|max:86400',
            'is_active' => 'sometimes|boolean',
        ];

        $data = $request->validate($rules, $this->courseMessages() + [
            'rules_version.required' => 'กรุณากรอกรุ่นกติกา เช่น 2026-10',
            'rules_version.regex' => 'รุ่นกติกาใช้ได้เฉพาะตัวอักษรอังกฤษ ตัวเลข จุด ขีด เช่น 2026-10',
            'question_count.min' => 'จำนวนข้อสอบต้องอย่างน้อย 1 ข้อ',
            'question_count.max' => 'จำนวนข้อสอบต้องไม่เกิน 100 ข้อ',
            'pass_score.lte' => 'เกณฑ์ผ่านต้องไม่มากกว่าจำนวนข้อสอบ',
            'pass_score.min' => 'เกณฑ์ผ่านต้องอย่างน้อย 1 ข้อ',
            'points_reward.max' => 'คะแนนรางวัลต้องไม่เกิน 1,000',
            'retry_cooldown_seconds.max' => 'เวลารอสอบใหม่ต้องไม่เกิน 86,400 วินาที (1 วัน)',
        ]);

        $oldVersion = (string) $course->rules_version;
        $active = $request->boolean('is_active');

        DB::transaction(function () use ($course, $data, $active, $request, $roleTraining) {
            $course->fill(collect($data)->except(['is_active', 'certificate_enabled', 'is_featured'])->all());
            if ($roleTraining) {
                $course->audience = (string) $course->role; // คอร์สอบรมตามบทบาท = กลุ่มของบทบาทนั้นเสมอ
            }
            // ช่องติ๊กที่ไม่ได้ส่งมา (ฟอร์มรุ่นเก่า/เรียกจากที่อื่น) = คงค่าเดิม
            if ($request->has('certificate_enabled')) {
                $course->certificate_enabled = $request->boolean('certificate_enabled');
            }
            if ($request->has('is_featured')) {
                $course->is_featured = $request->boolean('is_featured');
            }
            $course->is_active = $active;
            $course->save();

            // เปิดได้ทีละ 1 คอร์สต่อบทบาท — เฉพาะคอร์สอบรมตามบทบาท (หลักสูตรทั่วไปเปิดพร้อมกันได้หลายคอร์ส)
            if ($active && $roleTraining) {
                ClassroomCourse::query()->where('role', $course->role)->whereKeyNot($course->id)->update(['is_active' => false]);
            }
        });

        if ($roleTraining) {
            TrainingBadge::forget();
        }

        $message = $roleTraining ? 'บันทึกคอร์สเรียบร้อยแล้ว' : 'บันทึกหลักสูตรเรียบร้อยแล้ว';
        if ($roleTraining && $oldVersion !== (string) $course->rules_version) {
            $stale = ClassroomCertification::query()
                ->where('role', $course->role)
                ->where('rules_version', '!=', (string) $course->rules_version)
                ->count();
            $message .= ' · เปลี่ยนรุ่นกติกาเป็น '.$course->rules_version.' แล้ว ผู้ผ่านการอบรม '.number_format($stale).' คนจะขึ้นว่า "ควรทบทวน" (คะแนนเดิมไม่หาย)';
        }

        return redirect()->route('admin.classroom.courses.edit', $course)->with('success', $message);
    }

    // =====================================================
    // บทเรียน
    // =====================================================

    public function storeLesson(Request $request, ClassroomCourse $course): RedirectResponse
    {
        $data = $this->validatedLesson($request, $course);
        $data['course_id'] = $course->id;
        $data['sort_order'] = (int) $course->lessons()->max('sort_order') + 1;

        ClassroomLesson::create($data);

        return redirect()->route('admin.classroom.courses.edit', $course)->with('success', 'เพิ่มบทเรียน "'.$data['title'].'" แล้ว');
    }

    public function updateLesson(Request $request, ClassroomLesson $lesson): RedirectResponse
    {
        $lesson->update($this->validatedLesson($request, $lesson->course, 'lesson_'.$lesson->id, $lesson));

        return redirect()->route('admin.classroom.courses.edit', $lesson->course_id)->with('success', 'แก้ไขบทเรียนเรียบร้อยแล้ว');
    }

    public function toggleLesson(ClassroomLesson $lesson): RedirectResponse
    {
        $lesson->update(['is_active' => ! $lesson->is_active]);

        return redirect()->route('admin.classroom.courses.edit', $lesson->course_id)
            ->with('success', $lesson->is_active ? 'เปิดบทเรียนแล้ว' : 'ปิดบทเรียนแล้ว (ไม่นับในเงื่อนไขปลดล็อกสอบ)');
    }

    /**
     * เลื่อนบทเรียนขึ้น/ลง ภายในโมดูลเดียวกัน (บทที่ไม่อยู่ในโมดูลเลื่อนในกลุ่ม "ไม่อยู่ในโมดูล")
     * เรียงเลขลำดับทั้งคอร์สใหม่เป็น 1..N ก่อน แล้วสลับเลขกับบทข้างเคียงในกลุ่ม — ลำดับรวมของคอร์สยังต่อเนื่อง
     */
    public function moveLesson(Request $request, ClassroomLesson $lesson): RedirectResponse
    {
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';

        DB::transaction(function () use ($lesson, $direction) {
            $lessons = ClassroomLesson::query()->where('course_id', $lesson->course_id)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();

            foreach ($lessons as $position => $row) {
                if ((int) $row->sort_order !== $position + 1) {
                    $row->sort_order = $position + 1;
                    $row->save();
                }
            }

            $moduleIds = ClassroomModule::query()->where('course_id', $lesson->course_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $groupOf = fn (ClassroomLesson $l) => ($l->module_id !== null && in_array((int) $l->module_id, $moduleIds, true)) ? (int) $l->module_id : 0;

            $current = $lessons->first(fn (ClassroomLesson $l) => (int) $l->id === (int) $lesson->id);
            if ($current === null) {
                return;
            }
            $group = $lessons->filter(fn (ClassroomLesson $l) => $groupOf($l) === $groupOf($current))->values();
            $index = $group->search(fn (ClassroomLesson $l) => (int) $l->id === (int) $current->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || $target < 0 || $target >= $group->count()) {
                return;
            }

            $other = $group[$target];
            [$a, $b] = [(int) $current->sort_order, (int) $other->sort_order];
            $current->update(['sort_order' => $b]);
            $other->update(['sort_order' => $a]);
        });

        return redirect()->route('admin.classroom.courses.edit', $lesson->course_id)->with('success', 'จัดลำดับบทเรียนแล้ว');
    }

    public function destroyLesson(ClassroomLesson $lesson): RedirectResponse
    {
        $courseId = $lesson->course_id;
        $title = $lesson->title;
        $lesson->delete();

        return redirect()->route('admin.classroom.courses.edit', $courseId)->with('success', 'ลบบทเรียน "'.$title.'" แล้ว');
    }

    // =====================================================
    // คลังข้อสอบ
    // =====================================================

    /**
     * คลังข้อสอบท้ายคอร์ส (lesson_id = null) · ?lesson=ID = ข้อแบบฝึกหัดของบทชนิด exercise ในคอร์สนี้
     */
    public function questions(Request $request, ClassroomCourse $course): View
    {
        $lesson = $this->exerciseLessonFromQuery($request, $course);
        $status = $request->query('status');
        $search = trim((string) $request->query('q', ''));

        $base = fn () => $lesson !== null
            ? ClassroomQuestion::query()->where('course_id', $course->id)->where('lesson_id', $lesson->id)
            : $course->examQuestions();

        $questions = $base()
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($search !== '', fn ($q) => $q->where('question', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.classroom.questions', [
            'course' => $course,
            'lesson' => $lesson,
            'questions' => $questions,
            'status' => $status,
            'search' => $search,
            'activeCount' => $base()->where('is_active', true)->count(),
            'exerciseLessons' => $course->lessons()->where('type', ClassroomLesson::TYPE_EXERCISE)->orderBy('sort_order')->orderBy('id')->get(['id', 'title']),
        ]);
    }

    public function createQuestion(Request $request, ClassroomCourse $course): View
    {
        return view('admin.classroom.question-form', [
            'course' => $course,
            'lesson' => $this->exerciseLessonFromQuery($request, $course),
            'question' => new ClassroomQuestion(['type' => ClassroomQuestion::TYPE_SINGLE, 'choices' => ['', '', '', ''], 'correct_index' => 0, 'is_active' => true]),
        ]);
    }

    public function storeQuestion(Request $request, ClassroomCourse $course): RedirectResponse
    {
        $lesson = $this->exerciseLessonFromInput($request, $course);
        $data = $this->validatedQuestion($request);
        $data['course_id'] = $course->id;
        $data['lesson_id'] = $lesson?->id;
        ClassroomQuestion::create($data);

        $params = $lesson !== null ? [$course, 'lesson' => $lesson->id] : [$course];
        $next = $request->input('after') === 'new'
            ? redirect()->route('admin.classroom.questions.create', $params)
            : redirect()->route('admin.classroom.questions.index', $params);

        return $next->with('success', $lesson !== null ? 'เพิ่มข้อแบบฝึกหัดแล้ว' : 'เพิ่มข้อสอบแล้ว');
    }

    public function editQuestion(ClassroomQuestion $question): View
    {
        return view('admin.classroom.question-form', [
            'course' => $question->course,
            'lesson' => $question->lesson_id !== null ? $question->lesson : null,
            'question' => $question,
        ]);
    }

    public function updateQuestion(Request $request, ClassroomQuestion $question): RedirectResponse
    {
        // ข้อสอบ/แบบฝึกหัดย้ายข้ามกันไม่ได้ — lesson_id คงเดิม
        $question->update($this->validatedQuestion($request));

        return redirect()->route('admin.classroom.questions.index', $this->questionListParams($question))
            ->with('success', $question->lesson_id !== null ? 'แก้ไขข้อแบบฝึกหัดแล้ว' : 'แก้ไขข้อสอบแล้ว');
    }

    public function toggleQuestion(ClassroomQuestion $question): RedirectResponse
    {
        $question->update(['is_active' => ! $question->is_active]);

        return back()->with('success', $question->is_active ? 'เปิดใช้ข้อสอบแล้ว' : 'ปิดข้อสอบแล้ว (ไม่ถูกสุ่มออกสอบ)');
    }

    public function destroyQuestion(ClassroomQuestion $question): RedirectResponse
    {
        $params = $this->questionListParams($question);
        $question->delete();

        return redirect()->route('admin.classroom.questions.index', $params)->with('success', 'ลบข้อสอบแล้ว');
    }

    /**
     * @return array<int|string, mixed>
     */
    private function questionListParams(ClassroomQuestion $question): array
    {
        return $question->lesson_id !== null
            ? [$question->course_id, 'lesson' => $question->lesson_id]
            : [$question->course_id];
    }

    /**
     * ?lesson=ID → บทชนิดแบบฝึกหัดของคอร์สนี้ (ไม่ใช่ = 404) · ไม่ส่งมา = null (ข้อสอบท้ายคอร์ส)
     */
    private function exerciseLessonFromQuery(Request $request, ClassroomCourse $course): ?ClassroomLesson
    {
        return $this->findExerciseLesson($request->query('lesson'), $course);
    }

    private function exerciseLessonFromInput(Request $request, ClassroomCourse $course): ?ClassroomLesson
    {
        return $this->findExerciseLesson($request->input('lesson_id'), $course);
    }

    private function findExerciseLesson(mixed $id, ClassroomCourse $course): ?ClassroomLesson
    {
        if ($id === null || $id === '') {
            return null;
        }
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            abort(404);
        }

        return ClassroomLesson::query()
            ->where('course_id', $course->id)
            ->where('type', ClassroomLesson::TYPE_EXERCISE)
            ->findOrFail((int) $id);
    }

    // =====================================================
    // สถิติ
    // =====================================================

    public function stats(ClassroomCourse $course): View
    {
        $course->load(['lessons' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')]);
        $lessonIds = $course->lessons->pluck('id');
        $activeLessonIds = $course->lessons->where('is_active', true)->pluck('id');

        // ผู้เรียน = มีความคืบหน้าบทใดบทหนึ่ง หรือเคยเริ่มสอบ
        $learners = DB::table('classroom_lesson_progress')
            ->whereIn('lesson_id', $lessonIds->isEmpty() ? [0] : $lessonIds)
            ->select('user_id')
            ->union(DB::table('classroom_attempts')->where('course_id', $course->id)->select('user_id'));
        $enrolled = (int) DB::query()->fromSub($learners, 'learners')->count();

        $perLesson = ClassroomLessonProgress::query()
            ->whereIn('lesson_id', $lessonIds->isEmpty() ? [0] : $lessonIds)
            ->select('lesson_id', DB::raw('COUNT(*) as started'), DB::raw('SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed'))
            ->groupBy('lesson_id')
            ->get()
            ->keyBy('lesson_id');

        $finishedAll = 0;
        if ($activeLessonIds->isNotEmpty()) {
            $finishedAll = (int) DB::query()->fromSub(
                ClassroomLessonProgress::query()
                    ->whereIn('lesson_id', $activeLessonIds)
                    ->whereNotNull('completed_at')
                    ->select('user_id')
                    ->groupBy('user_id')
                    ->havingRaw('COUNT(*) >= ?', [$activeLessonIds->count()]),
                'done'
            )->count();
        }

        $attempts = ClassroomAttempt::query()->where('course_id', $course->id)->whereNotNull('submitted_at');
        $submitted = (clone $attempts)->count();
        $passed = (clone $attempts)->where('passed', true)->count();
        $avgScore = $submitted > 0 ? round((float) (clone $attempts)->avg('score'), 1) : 0.0;

        $certified = ClassroomCertification::query()
            ->with('user:id,name,email')
            ->where('role', $course->role)
            ->latest('certified_at')
            ->latest('id')
            ->paginate(25);

        $needsRefresh = ClassroomCertification::query()
            ->where('role', $course->role)
            ->where('rules_version', '!=', (string) $course->rules_version)
            ->count();

        return view('admin.classroom.stats', [
            'course' => $course,
            'enrolled' => $enrolled,
            'finishedAll' => $finishedAll,
            'perLesson' => $perLesson,
            'submitted' => $submitted,
            'passed' => $passed,
            'passRate' => $submitted > 0 ? round($passed * 100 / $submitted, 1) : 0.0,
            'avgScore' => $avgScore,
            'certified' => $certified,
            'certifiedTotal' => $certified->total(),
            'needsRefresh' => $needsRefresh,
            // 🛡️ การสอบที่มีสัญญาณน่าดู (ExamIntegrity) — ให้คนตัดสิน ระบบไม่ตัดสิทธิ์เอง
            'flagged' => (clone $attempts)->with('user:id,name')->whereJsonLength('integrity->flags', '>', 0)->latest('id')->limit(30)->get(),
        ]);
    }

    // =====================================================
    // ตรวจข้อมูล
    // =====================================================

    /**
     * กติกาตรวจข้อมูลหลักสูตรที่ใช้ทั้งตอนสร้างและแก้ไข (ชื่อ คำอธิบาย หมวด ระดับ ปก XP ใบประกาศ แนะนำ)
     *
     * @return array<string, mixed>
     */
    private function courseMetaRules(): array
    {
        return [
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:3000',
            'category_id' => 'nullable|integer|exists:classroom_categories,id',
            // (2026-12-20) กลุ่มผู้เรียน ร้านค้า/ไรเดอร์/ผู้ซื้อ/พาร์ทเนอร์/ทุกคน (คอร์สอบรมตามบทบาทใช้บทบาทเสมอ)
            'audience' => ['sometimes', 'string', Rule::in(array_keys(ClassroomCourse::AUDIENCES))],
            'level' => ['sometimes', 'string', Rule::in(array_keys(ClassroomCourse::LEVELS))],
            'cover_url' => 'nullable|string|max:500|url:http,https',
            'xp_reward' => 'sometimes|integer|min:0|max:1000',
            'certificate_enabled' => 'sometimes|boolean',
            'is_featured' => 'sometimes|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function courseMessages(): array
    {
        return [
            'title.required' => 'กรุณากรอกชื่อคอร์ส',
            'title.max' => 'ชื่อคอร์สยาวเกิน 150 ตัวอักษร',
            'description.max' => 'คำอธิบายยาวเกิน 3,000 ตัวอักษร',
            'category_id.exists' => 'ไม่พบหมวดที่เลือก',
            'category_id.integer' => 'ไม่พบหมวดที่เลือก',
            'level.in' => 'ระดับไม่ถูกต้อง',
            'audience.in' => 'กลุ่มผู้เรียนไม่ถูกต้อง',
            'cover_url.url' => 'ลิงก์รูปปกต้องเป็น URL ที่ขึ้นต้นด้วย http:// หรือ https://',
            'cover_url.max' => 'ลิงก์รูปปกยาวเกิน 500 ตัวอักษร',
            'xp_reward.integer' => 'XP ต้องเป็นตัวเลข',
            'xp_reward.min' => 'XP ต้องไม่ติดลบ',
            'xp_reward.max' => 'XP ต้องไม่เกิน 1,000',
        ];
    }

    /**
     * ตรวจฟอร์มบทเรียน 3 ชนิด — ไม่ส่ง type มา = วิดีโอ (ฟอร์มเดิม) หรือชนิดเดิมของบทตอนแก้ไข
     *
     * - video    ลิงก์ YouTube + ความยาว mm:ss (เหมือนเดิม)
     * - article  เนื้อหา Markdown + เวลาอ่านขั้นต่ำ (วินาที) · youtube_id = ''
     * - exercise เกณฑ์ผ่าน % · youtube_id = '' · ข้ออยู่ในคลังข้อสอบ (?lesson=ID)
     *
     * @return array<string, mixed>
     */
    private function validatedLesson(Request $request, ClassroomCourse $course, string $bag = 'lesson', ?ClassroomLesson $lesson = null): array
    {
        $type = (string) $request->input('type', $lesson?->lessonType() ?? ClassroomLesson::TYPE_VIDEO);

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:200',
            'type' => ['sometimes', 'string', Rule::in(array_keys(ClassroomLesson::TYPES))],
            'module_id' => ['nullable', 'integer', Rule::exists('classroom_modules', 'id')->where('course_id', $course->id)],
            'summary' => 'nullable|string|max:500',
            'xp_reward' => 'sometimes|nullable|integer|min:0|max:1000',
            'youtube_url' => ($type === ClassroomLesson::TYPE_VIDEO ? 'required' : 'nullable').'|string|max:500',
            'duration' => ($type === ClassroomLesson::TYPE_VIDEO ? 'required' : 'nullable').'|string|max:12',
            'content' => ($type === ClassroomLesson::TYPE_ARTICLE ? 'required' : 'nullable').'|string|max:100000',
            'min_read_seconds' => 'nullable|integer|min:0|max:7200',
            'pass_percent' => ($type === ClassroomLesson::TYPE_EXERCISE ? 'required' : 'nullable').'|integer|min:1|max:100',
            'is_active' => 'sometimes|boolean',
        ], [
            'title.required' => 'กรุณากรอกชื่อบทเรียน',
            'title.max' => 'ชื่อบทเรียนยาวเกิน 200 ตัวอักษร',
            'type.in' => 'ชนิดบทเรียนไม่ถูกต้อง',
            'module_id.exists' => 'ไม่พบโมดูลนี้ในคอร์ส',
            'module_id.integer' => 'ไม่พบโมดูลนี้ในคอร์ส',
            'summary.max' => 'สรุปสั้นยาวเกิน 500 ตัวอักษร',
            'xp_reward.integer' => 'XP ต้องเป็นตัวเลข',
            'xp_reward.min' => 'XP ต้องไม่ติดลบ',
            'xp_reward.max' => 'XP ต้องไม่เกิน 1,000',
            'youtube_url.required' => 'กรุณาวางลิงก์ YouTube',
            'duration.required' => 'กรุณากรอกความยาววิดีโอ เช่น 5:30',
            'content.required' => 'กรุณากรอกเนื้อหาบทความ',
            'content.max' => 'เนื้อหาบทความยาวเกิน 100,000 ตัวอักษร',
            'min_read_seconds.integer' => 'เวลาอ่านขั้นต่ำต้องเป็นจำนวนวินาที',
            'min_read_seconds.min' => 'เวลาอ่านขั้นต่ำต้องไม่ติดลบ',
            'min_read_seconds.max' => 'เวลาอ่านขั้นต่ำต้องไม่เกิน 7,200 วินาที (2 ชั่วโมง)',
            'pass_percent.required' => 'กรุณากรอกเกณฑ์ผ่าน (%)',
            'pass_percent.integer' => 'เกณฑ์ผ่านต้องเป็นตัวเลข 1–100',
            'pass_percent.min' => 'เกณฑ์ผ่านต้องอย่างน้อย 1%',
            'pass_percent.max' => 'เกณฑ์ผ่านต้องไม่เกิน 100%',
        ]);

        $isVideo = $type === ClassroomLesson::TYPE_VIDEO;
        $youtubeId = $isVideo ? YouTubeId::parse((string) $request->input('youtube_url')) : null;
        $duration = $isVideo ? ClassroomLesson::parseDuration((string) $request->input('duration')) : null;

        $validator->after(function ($v) use ($youtubeId, $duration, $request, $isVideo, $type, $lesson) {
            if ($isVideo && $request->filled('youtube_url') && $youtubeId === null) {
                $v->errors()->add('youtube_url', 'ลิงก์ YouTube ไม่ถูกต้อง — วางลิงก์วิดีโอ เช่น https://youtu.be/xxxxxxxxxxx');
            }
            if ($isVideo && $request->filled('duration') && ($duration === null || $duration < 1 || $duration > 86400)) {
                $v->errors()->add('duration', 'ความยาววิดีโอต้องเป็น นาที:วินาที เช่น 5:30 (หรือ ชั่วโมง:นาที:วินาที)');
            }
            // บทแบบฝึกหัดที่มีข้ออยู่แล้ว ห้ามเปลี่ยนชนิด (ข้อจะค้างโดยไม่มีที่ใช้)
            if ($lesson !== null && $lesson->isExercise() && $type !== ClassroomLesson::TYPE_EXERCISE) {
                $count = $lesson->exerciseQuestions()->count();
                if ($count > 0) {
                    $v->errors()->add('type', 'บทนี้มีข้อแบบฝึกหัด '.number_format($count).' ข้อ — ลบข้อออกก่อนจึงเปลี่ยนชนิดบทได้');
                }
            }
        });

        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag($bag);
        }

        $moduleId = $request->filled('module_id') ? (int) $request->input('module_id') : null;
        $xp = $request->filled('xp_reward') ? (int) $request->input('xp_reward') : ($lesson?->xp_reward ?? 10);

        $data = [
            'title' => (string) $request->input('title'),
            'type' => $type,
            'module_id' => $moduleId,
            'summary' => $request->filled('summary') ? trim((string) $request->input('summary')) : null,
            'xp_reward' => $xp,
            'is_active' => $request->boolean('is_active', true),
        ];

        return $data + match ($type) {
            ClassroomLesson::TYPE_ARTICLE => [
                'youtube_id' => '',
                'duration_seconds' => 0,
                'content' => (string) $request->input('content'),
                'min_read_seconds' => (int) $request->input('min_read_seconds', 0),
            ],
            ClassroomLesson::TYPE_EXERCISE => [
                'youtube_id' => '',
                'duration_seconds' => 0,
                'content' => null,
                'min_read_seconds' => 0,
                'pass_percent' => (int) $request->input('pass_percent'),
            ],
            default => [
                'youtube_id' => (string) $youtubeId,
                'duration_seconds' => (int) $duration,
                'content' => null,
                'min_read_seconds' => 0,
            ],
        };
    }

    /**
     * ตรวจฟอร์มข้อสอบ 3 ชนิด — ตัวเลือกช่องว่างถูกตัดทิ้ง และตำแหน่งคำตอบที่ถูกถูกเลื่อนตามให้ตรงกับรายการที่เหลือ
     *
     * - single     choices[] + correct_index (วงกลม) — ฟิลด์เดิม ไม่ส่ง type = single
     * - multiple   choices[] + correct_indexes[] (ช่องติ๊ก ≥ 1) → correct_index = ตัวแรกที่ถูก
     * - true_false ตัวเลือกคงที่ ถูก/ผิด + correct_index 0|1
     *
     * @return array<string, mixed>
     */
    private function validatedQuestion(Request $request): array
    {
        $type = (string) $request->input('type', ClassroomQuestion::TYPE_SINGLE);
        $isTrueFalse = $type === ClassroomQuestion::TYPE_TRUE_FALSE;
        $isMultiple = $type === ClassroomQuestion::TYPE_MULTIPLE;

        $correctRaw = $request->input('correct_index');
        $multiRaw = array_map('strval', array_filter((array) $request->input('correct_indexes', []), 'is_scalar'));
        $choices = [];
        $correct = null;
        $corrects = [];

        if ($isTrueFalse) {
            $choices = ClassroomQuestion::TRUE_FALSE_CHOICES;
            if (is_scalar($correctRaw) && in_array((string) $correctRaw, ['0', '1'], true)) {
                $correct = (int) $correctRaw;
            }
        } else {
            foreach ((array) $request->input('choices', []) as $index => $text) {
                $text = trim(is_scalar($text) ? (string) $text : '');
                if ($text === '') {
                    continue;
                }
                if (! $isMultiple && is_scalar($correctRaw) && (string) $index === (string) $correctRaw) {
                    $correct = count($choices);
                }
                if ($isMultiple && in_array((string) $index, $multiRaw, true)) {
                    $corrects[] = count($choices);
                }
                $choices[] = $text;
            }
            if ($isMultiple && $corrects !== []) {
                $correct = $corrects[0];
            }
        }

        $rules = [
            'question' => 'required|string|max:1000',
            'type' => ['sometimes', 'string', Rule::in(array_keys(ClassroomQuestion::TYPES))],
            'explanation' => 'nullable|string|max:1000',
            'topic' => 'nullable|string|max:190',
            'is_active' => 'sometimes|boolean',
        ];
        if ($isTrueFalse) {
            $rules['correct_index'] = 'required';
        } else {
            $rules['choices'] = 'required|array|max:'.ClassroomQuestion::MAX_CHOICES;
            $rules['choices.*'] = 'nullable|string|max:300';
            if ($isMultiple) {
                $rules['correct_indexes'] = 'required|array';
            } else {
                $rules['correct_index'] = 'required';
            }
        }

        $validator = Validator::make($request->all(), $rules, [
            'question.required' => 'กรุณากรอกคำถาม',
            'question.max' => 'คำถามยาวเกิน 1,000 ตัวอักษร',
            'type.in' => 'ชนิดข้อสอบไม่ถูกต้อง',
            'choices.required' => 'กรุณากรอกตัวเลือก',
            'choices.max' => 'ตัวเลือกได้ไม่เกิน '.ClassroomQuestion::MAX_CHOICES.' ข้อ',
            'choices.*.max' => 'ตัวเลือกแต่ละข้อยาวไม่เกิน 300 ตัวอักษร',
            'correct_index.required' => 'กรุณาเลือกคำตอบที่ถูก',
            'correct_indexes.required' => 'กรุณาติ๊กคำตอบที่ถูกอย่างน้อย 1 ข้อ',
            'correct_indexes.array' => 'กรุณาติ๊กคำตอบที่ถูกอย่างน้อย 1 ข้อ',
            'explanation.max' => 'คำอธิบายยาวเกิน 1,000 ตัวอักษร',
            'topic.max' => 'ชื่อหัวข้อยาวเกิน 190 ตัวอักษร',
        ]);

        $validator->after(function ($v) use ($choices, $correct, $corrects, $isMultiple, $isTrueFalse) {
            if (! $isTrueFalse && count($choices) < ClassroomQuestion::MIN_CHOICES) {
                $v->errors()->add('choices', 'ต้องมีตัวเลือกอย่างน้อย '.ClassroomQuestion::MIN_CHOICES.' ข้อ');
            }
            if ($isMultiple && $corrects === []) {
                $v->errors()->add('correct_indexes', 'ต้องติ๊กคำตอบที่ถูกอย่างน้อย 1 ข้อ และเป็นตัวเลือกที่มีข้อความ');
            } elseif (! $isMultiple && $correct === null) {
                $v->errors()->add('correct_index', $isTrueFalse ? 'กรุณาเลือกว่าข้อความนี้ ถูก หรือ ผิด' : 'คำตอบที่ถูกต้องเป็นตัวเลือกที่มีข้อความ');
            }
        });

        $validator->validate();

        return [
            'question' => trim((string) $request->input('question')),
            'type' => array_key_exists($type, ClassroomQuestion::TYPES) ? $type : ClassroomQuestion::TYPE_SINGLE,
            'choices' => array_values($choices),
            'correct_index' => (int) $correct,
            'correct_indexes' => $isMultiple ? $corrects : null,
            'explanation' => $request->filled('explanation') ? trim((string) $request->input('explanation')) : null,
            'is_active' => $request->boolean('is_active', true),
            // ฟอร์มที่ไม่มีช่องนี้ต้องไม่ล้างหัวข้อเดิม
            ...($request->has('topic') ? ['topic' => trim((string) $request->input('topic')) ?: null] : []),
        ];
    }
}
