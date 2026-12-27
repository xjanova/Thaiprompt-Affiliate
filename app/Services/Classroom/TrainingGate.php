<?php

namespace App\Services\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCertification;
use App\Models\ClassroomCourse;
use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Database\Eloquent\Model;

/**
 * 🎓 ด่าน "ต้องสอบผ่านคอร์สเบื้องต้นก่อน" (เจ้าของสั่ง 2026-12-25)
 *
 * - ร้านใหม่ต้องสอบผ่านคอร์สผู้ขาย จึงเปิดร้านได้ · ไรเดอร์ใหม่ต้องสอบผ่านคอร์สไรเดอร์ จึงรับงานได้
 * - "ใหม่" = แถวที่มี training_required = true (แถวที่มีอยู่ก่อนเปิดใช้ถูกตั้งเป็น false ใน migration)
 * - ใบรับรองรุ่นกติกาเก่า (ควรทบทวน) ยังนับว่าผ่าน — ไม่หยุดคนที่ทำงานอยู่
 * - คอร์สของบทบาทนั้นสอบไม่ได้จริง (ปิดคอร์ส / ไม่มีบทเรียน / ไม่มีข้อสอบ) = ไม่บังคับ กันติดตายทั้งระบบ
 *
 * ต่างจาก TrainingBadge (ป้ายประดับ อ่านไม่ได้ = ไม่มีป้าย): ที่นี่อ่านฐานข้อมูลตรง ๆ ไม่จำค่า ไม่กลืน error
 *
 * @example app(TrainingGate::class)->blocks($rider, ClassroomCourse::ROLE_RIDER)
 */
class TrainingGate
{
    public const CODE = 'TRAINING_REQUIRED';

    /**
     * แถวร้าน/ไรเดอร์นี้ยังติดด่านสอบอยู่หรือไม่
     */
    public function blocks(Model $record, string $role): bool
    {
        if (! config('classroom.gate.enabled') || ! $this->isRequired($record)) {
            return false;
        }

        $userId = (int) $record->getAttribute('user_id');

        if ($userId > 0 && $this->hasCertificate($userId, $role)) {
            return false;
        }

        return $this->passableCourse($role) !== null;
    }

    /**
     * กฎที่บังคับใช้อยู่ตอนนี้ของบทบาทนี้ สำหรับอธิบายให้คนที่ยังไม่สมัครฟัง (ไม่ผูกกับผู้ใช้คนไหน)
     *
     * @return array{course_id: int, title: string, lessons: int, questions: int, pass: int, minutes: int, cooldown: int}|null null = ไม่บังคับ
     */
    public function rule(string $role): ?array
    {
        $course = config('classroom.gate.enabled') ? $this->passableCourse($role) : null;
        if ($course === null) {
            return null;
        }

        // คลังข้อสอบมีน้อยกว่าที่ตั้งไว้ = เกณฑ์ผ่านลดตามสัดส่วน (ตัวเดียวกับตอนสอบจริง)
        $questions = min(max(1, (int) $course->question_count), $course->examQuestions()->where('is_active', true)->count());

        return [
            'course_id' => (int) $course->id,
            'title' => (string) $course->title,
            'lessons' => $course->activeLessons()->count(),
            'questions' => $questions,
            'pass' => ClassroomQuizService::requiredScore($course, $questions),
            'minutes' => ClassroomAttempt::TTL_MINUTES,
            'cooldown' => max(0, (int) $course->retry_cooldown_seconds),
        ];
    }

    /**
     * ถ้าคนนี้จะเริ่มบทบาทนี้ ต้องสอบไหม (ยังไม่ล็อกอิน / ยังไม่สมัคร = ต้องสอบ · สอบผ่านแล้วหรือได้รับยกเว้น = ไม่ต้อง)
     */
    public function appliesTo(?User $user, string $role): bool
    {
        if ($user === null) {
            return config('classroom.gate.enabled') && $this->passableCourse($role) !== null;
        }
        if ($this->certified($user, $role)) {
            return false;
        }

        $records = $role === ClassroomCourse::ROLE_RIDER
            ? Rider::query()->where('user_id', $user->id)->get()
            : VendorStore::query()->where('user_id', $user->id)->get()
                ->concat(FreshMarketSeller::query()->where('user_id', $user->id)->get());

        return $records->isEmpty()
            ? $this->appliesTo(null, $role)
            : $records->contains(fn (Model $record) => $this->blocks($record, $role));
    }

    public function certified(User $user, string $role): bool
    {
        return $this->hasCertificate((int) $user->id, $role);
    }

    /**
     * ข้อความบอกเจ้าของร้าน/ไรเดอร์ว่าต้องทำอะไร
     */
    public function message(string $role): string
    {
        $title = $this->passableCourse($role)?->title ?? 'อบรม'.(ClassroomCourse::ROLE_LABELS[$role] ?? '');
        $then = $role === ClassroomCourse::ROLE_RIDER ? 'เปิดรับงาน' : 'เปิดร้าน';

        return 'กรุณาเข้าห้องเรียน เรียนและสอบผ่านคอร์ส "'.$title.'" ก่อน จึงจะ'.$then.'ได้';
    }

    /**
     * คอร์สเดียวที่คนใหม่ของบทบาทนี้ต้องสอบผ่าน + ความคืบหน้าของผู้ใช้ (ใช้แสดง "เหลืออะไรบ้าง" บนเว็บ)
     *
     * @return array<string, mixed>|null ข้อมูลจาก ClassroomPresenter::courseDetail · null = ไม่บังคับ หรือสอบผ่านแล้ว
     */
    public function requirementFor(?User $user, string $role): ?array
    {
        if ($user === null || ! config('classroom.gate.enabled')) {
            return null;
        }

        $course = $this->passableCourse($role);
        if ($course === null) {
            return null;
        }

        $detail = app(ClassroomPresenter::class)->courseDetail($user, $course);

        return $detail['certified'] ? null : $detail;
    }

    /**
     * บทบาทที่ผู้ใช้สมัครไว้แล้วแต่ยังติดด่านสอบ (หน้าห้องเรียนใช้บอกว่าคอร์สไหนบังคับ)
     *
     * @return array<int, string>
     */
    public function pendingRoles(User $user): array
    {
        $stores = VendorStore::query()->where('user_id', $user->id)->where('status', 'pending')->get();
        $shops = FreshMarketSeller::query()->where('user_id', $user->id)->get();
        $riders = Rider::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])->get();

        $roles = [];
        if ($stores->concat($shops)->contains(fn (Model $shop) => $this->blocks($shop, ClassroomCourse::ROLE_SELLER))) {
            $roles[] = ClassroomCourse::ROLE_SELLER;
        }
        if ($riders->contains(fn (Rider $rider) => $this->blocks($rider, ClassroomCourse::ROLE_RIDER))) {
            $roles[] = ClassroomCourse::ROLE_RIDER;
        }

        return $roles;
    }

    private function hasCertificate(int $userId, string $role): bool
    {
        return ClassroomCertification::query()->where('user_id', $userId)->where('role', $role)->exists();
    }

    private function isRequired(Model $record): bool
    {
        $attributes = $record->getAttributes();

        // เพิ่งสร้าง / เลือกมาบางคอลัมน์ = ยังไม่มีค่าในโมเดล → ถามฐานข้อมูล
        $value = array_key_exists('training_required', $attributes)
            ? $attributes['training_required']
            : $record->newQueryWithoutScopes()->whereKey($record->getKey())->value('training_required');

        return (bool) $value;
    }

    private function passableCourse(string $role): ?ClassroomCourse
    {
        $course = ClassroomCourse::activeForRole($role);

        if ($course === null || ! $course->activeLessons()->exists() || ! $course->hasExam()) {
            return null;
        }

        return $course;
    }
}
