<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCertification;
use App\Models\ClassroomCourse;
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

        if ($userId > 0 && ClassroomCertification::query()->where('user_id', $userId)->where('role', $role)->exists()) {
            return false;
        }

        return $this->passableCourse($role) !== null;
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
