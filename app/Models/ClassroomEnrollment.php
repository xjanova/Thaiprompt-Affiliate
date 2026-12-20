<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 📝 การลงทะเบียนเรียน 1 แถวต่อ ผู้ใช้+คอร์ส (unique) · completed_at = เรียนจบหลักสูตร
 *
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property int|null $last_lesson_id
 * @property \Illuminate\Support\Carbon|null $enrolled_at
 * @property \Illuminate\Support\Carbon|null $last_activity_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 */
class ClassroomEnrollment extends Model
{
    protected $table = 'classroom_enrollments';

    protected $fillable = ['user_id', 'course_id', 'last_lesson_id', 'enrolled_at', 'last_activity_at', 'completed_at'];

    protected $casts = [
        'user_id' => 'integer',
        'course_id' => 'integer',
        'last_lesson_id' => 'integer',
        'enrolled_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }
}
