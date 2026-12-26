<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ✍️ ทำแบบฝึกหัดท้ายบท 1 ครั้ง (ทำซ้ำได้ไม่จำกัด · ผ่านครั้งแรก = จบบทเรียน)
 *
 * @property int $id
 * @property int $user_id
 * @property int $lesson_id
 * @property array|null $answers
 * @property int $score
 * @property int $total
 * @property bool $passed
 * @property \Illuminate\Support\Carbon|null $submitted_at
 */
class ClassroomExerciseAttempt extends Model
{
    protected $table = 'classroom_exercise_attempts';

    protected $fillable = ['user_id', 'lesson_id', 'answers', 'score', 'total', 'passed', 'submitted_at'];

    protected $casts = [
        'user_id' => 'integer',
        'lesson_id' => 'integer',
        'answers' => 'array',
        'score' => 'integer',
        'total' => 'integer',
        'passed' => 'boolean',
        'submitted_at' => 'datetime',
    ];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(ClassroomLesson::class, 'lesson_id');
    }
}
