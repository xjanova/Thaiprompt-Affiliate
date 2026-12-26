<?php

namespace App\Http\Controllers\Admin\Classroom;

use App\Http\Controllers\Controller;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLessonProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 👥 ผู้เรียนรายคอร์ส + 📜 ใบประกาศทั้งหมด (ดูอย่างเดียว — ยังไม่มีเพิกถอนใบ)
 */
class ClassroomLearnerController extends Controller
{
    /**
     * ผู้ลงทะเบียนเรียนในคอร์ส: ชื่อ · ลงทะเบียนเมื่อ · ความคืบหน้า (บทที่จบ / บทที่เปิด) · เรียนจบเมื่อ · รหัสใบประกาศ
     */
    public function learners(Request $request, ClassroomCourse $course): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $like = '%'.addcslashes($search, '%_\\').'%';

        $enrollments = ClassroomEnrollment::query()
            ->where('course_id', $course->id)
            ->with('user:id,name,email')
            ->when($status === 'completed', fn ($q) => $q->whereNotNull('completed_at'))
            ->when($status === 'learning', fn ($q) => $q->whereNull('completed_at'))
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))))
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $activeLessonIds = $course->lessons()->where('is_active', true)->pluck('id');
        $userIds = $enrollments->getCollection()->pluck('user_id')->unique()->values();

        $completedByUser = collect();
        $certificateByUser = collect();
        if ($userIds->isNotEmpty()) {
            if ($activeLessonIds->isNotEmpty()) {
                $completedByUser = ClassroomLessonProgress::query()
                    ->whereIn('user_id', $userIds)
                    ->whereIn('lesson_id', $activeLessonIds)
                    ->whereNotNull('completed_at')
                    ->select('user_id', DB::raw('COUNT(*) as total'))
                    ->groupBy('user_id')
                    ->pluck('total', 'user_id');
            }

            $certificateByUser = ClassroomCertificate::query()
                ->where('course_id', $course->id)
                ->whereIn('user_id', $userIds)
                ->pluck('code', 'user_id');
        }

        $totals = ClassroomEnrollment::query()->where('course_id', $course->id)
            ->selectRaw('COUNT(*) as enrolled, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed')
            ->first();

        return view('admin.classroom.learners', [
            'course' => $course,
            'enrollments' => $enrollments,
            'activeLessonCount' => $activeLessonIds->count(),
            'completedByUser' => $completedByUser,
            'certificateByUser' => $certificateByUser,
            'enrolledTotal' => (int) ($totals->enrolled ?? 0),
            'completedTotal' => (int) ($totals->completed ?? 0),
            'certificateTotal' => $course->courseCertificates()->count(),
            'search' => $search,
            'status' => $status,
        ]);
    }

    /**
     * ใบประกาศทั้งหมด — ค้นด้วยรหัสใบ หรือชื่อผู้รับ (ชื่อที่พิมพ์บนใบ ณ วันออก)
     */
    public function certificates(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $code = ClassroomCertificate::normalizeCode($search);
        $like = '%'.addcslashes($search, '%_\\').'%';
        $codeLike = '%'.addcslashes($code, '%_\\').'%';

        $certificates = ClassroomCertificate::query()
            ->with(['user:id,name,email', 'course:id,title,role'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $codeLike)->orWhere('recipient_name', 'like', $like)))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.classroom.certificates', [
            'certificates' => $certificates,
            'search' => $search,
            'total' => ClassroomCertificate::query()->count(),
        ]);
    }
}
