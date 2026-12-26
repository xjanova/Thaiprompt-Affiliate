<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\User;

/**
 * 📝 ลงทะเบียนเรียน — กด "เริ่มเรียน" หรือเปิด/เรียนบทแรกแล้วลงทะเบียนให้อัตโนมัติ (ไม่มีค่าใช้จ่าย)
 */
class ClassroomEnrollmentService
{
    public function enroll(User $user, ClassroomCourse $course): ClassroomEnrollment
    {
        $now = now();

        /** @var ClassroomEnrollment $row */
        $row = ClassroomEnrollment::createOrFirst(
            ['user_id' => $user->id, 'course_id' => $course->id],
            ['enrolled_at' => $now, 'last_activity_at' => $now]
        );

        return $row;
    }

    /**
     * บันทึกว่าเพิ่งเรียนบทนี้ (ใช้ทำปุ่ม "เรียนต่อ")
     */
    public function touch(User $user, ClassroomCourse $course, ?int $lessonId = null): ClassroomEnrollment
    {
        $row = $this->enroll($user, $course);

        $updates = ['last_activity_at' => now()];
        if ($lessonId !== null) {
            $updates['last_lesson_id'] = $lessonId;
        }
        ClassroomEnrollment::query()->whereKey($row->id)->update($updates);

        return $row->fill($updates);
    }

    public function find(User $user, ClassroomCourse $course): ?ClassroomEnrollment
    {
        return ClassroomEnrollment::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();
    }
}
