<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ❓ ข้อสอบในคลังของคอร์ส (ตัวเลือก 2–6 ข้อ · คำอธิบายสั้น)
 *
 * lesson_id = null → ข้อสอบท้ายคอร์ส · มีค่า → แบบฝึกหัดท้ายบทของบทนั้น (2026-12-20)
 * type: single (ถูก 1 ข้อ = correct_index) · true_false (ตัวเลือก ถูก/ผิด) · multiple (ถูกหลายข้อ = correct_indexes ต้องเลือกครบพอดี)
 *
 * correct_index ห้ามส่งออกไปกับข้อสอบ — เฉลยอยู่ฝั่งเซิร์ฟเวอร์เท่านั้น
 *
 * @property int $id
 * @property int $course_id
 * @property string $question
 * @property array<int, string> $choices
 * @property int $correct_index
 * @property string|null $explanation
 * @property string|null $topic ชื่อบทเรียนที่มีคำตอบ
 * @property bool $is_active
 */
class ClassroomQuestion extends Model
{
    public const MIN_CHOICES = 2;

    public const MAX_CHOICES = 6;

    public const TYPE_SINGLE = 'single';

    public const TYPE_MULTIPLE = 'multiple';

    public const TYPE_TRUE_FALSE = 'true_false';

    public const TYPES = [
        self::TYPE_SINGLE => 'เลือกตอบ 1 ข้อ',
        self::TYPE_MULTIPLE => 'เลือกได้หลายข้อ',
        self::TYPE_TRUE_FALSE => 'ถูก / ผิด',
    ];

    /** ตัวเลือกคงที่ของข้อ ถูก/ผิด */
    public const TRUE_FALSE_CHOICES = ['ถูก', 'ผิด'];

    protected $table = 'classroom_questions';

    protected $fillable = [
        'course_id',
        'lesson_id',
        'question',
        'type',
        'choices',
        'correct_index',
        'correct_indexes',
        'explanation',
        'topic',
        'is_active',
    ];

    protected $casts = [
        'course_id' => 'integer',
        'choices' => 'array',
        'lesson_id' => 'integer',
        'correct_index' => 'integer',
        'correct_indexes' => 'array',
        'is_active' => 'boolean',
    ];

    protected $hidden = ['correct_index', 'correct_indexes'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * ตัวเลือกเป็นรายการข้อความล้วน (กันข้อมูลเก่า/แก้มือที่ไม่ใช่ array)
     *
     * @return array<int, string>
     */
    public function choiceList(): array
    {
        return array_values(array_map('strval', is_array($this->choices) ? $this->choices : []));
    }

    public function correctChoice(): ?string
    {
        return $this->choiceList()[$this->correct_index] ?? null;
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(ClassroomLesson::class, 'lesson_id');
    }

    public function scopeExam(Builder $query): Builder
    {
        return $query->whereNull('lesson_id');
    }

    public function questionType(): string
    {
        return array_key_exists((string) $this->type, self::TYPES) ? (string) $this->type : self::TYPE_SINGLE;
    }

    public function isMultiple(): bool
    {
        return $this->questionType() === self::TYPE_MULTIPLE;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->questionType()];
    }

    /**
     * ตำแหน่งที่ถูกทั้งหมด (ตามลำดับในคลัง) — single/true_false ได้ 1 ตัว · multiple ได้ ≥ 1 ตัว เรียงน้อยไปมาก
     *
     * @return array<int, int>
     */
    public function correctIndexes(): array
    {
        $count = count($this->choiceList());

        if ($this->isMultiple()) {
            $raw = is_array($this->correct_indexes) ? $this->correct_indexes : [];
            $list = array_values(array_unique(array_filter(
                array_map('intval', $raw),
                fn (int $i) => $i >= 0 && $i < $count
            )));
            sort($list);

            return $list;
        }

        $index = (int) $this->correct_index;

        return ($index >= 0 && $index < $count) ? [$index] : [];
    }

    /**
     * ข้อนี้นำไปใช้สอบได้ (ตัวเลือกพอ + มีคำตอบที่ถูกอยู่ในช่วง)
     */
    public function isUsable(): bool
    {
        return count($this->choiceList()) >= self::MIN_CHOICES && $this->correctIndexes() !== [];
    }
}
