<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 📂 โมดูล (บท) ในคอร์ส — จัดกลุ่มบทเรียน · ลบโมดูลแล้วบทเรียนยังอยู่ (module_id → null)
 *
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property string|null $description
 * @property int $sort_order
 */
class ClassroomModule extends Model
{
    protected $table = 'classroom_modules';

    protected $fillable = ['course_id', 'title', 'description', 'sort_order'];

    protected $casts = [
        'course_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(ClassroomLesson::class, 'module_id')->orderBy('sort_order')->orderBy('id');
    }
}
