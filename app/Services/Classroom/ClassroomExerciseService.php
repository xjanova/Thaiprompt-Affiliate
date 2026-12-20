<?php

namespace App\Services\Classroom;

use App\Models\ClassroomExerciseAttempt;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomQuestion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ✍️ แบบฝึกหัดท้ายบท (บทเรียนชนิด exercise)
 *
 * - ข้อมาจาก classroom_questions ที่ lesson_id = บทนี้ · แสดงตามลำดับในคลัง ไม่สุ่ม ไม่จับเวลา
 * - ทำซ้ำได้ไม่จำกัด ตรวจทันทีพร้อมเฉลยและคำอธิบาย (ฝึกฝน ไม่ใช่สอบ)
 * - ตอบถูก ≥ pass_percent ครั้งแรก → จบบท (completed_at) → XP / ตรา / ตรวจจบหลักสูตร
 * - เฉลยไม่ถูกส่งออกไปก่อนส่งคำตอบ (questionsFor ไม่มี correct_*)
 */
class ClassroomExerciseService
{
    public function __construct(private readonly ClassroomCompletionService $completion) {}

    /**
     * @return Collection<int, ClassroomQuestion>
     */
    public function activeQuestions(ClassroomLesson $lesson): Collection
    {
        return ClassroomQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->active()
            ->orderBy('id')
            ->get()
            ->filter(fn (ClassroomQuestion $q) => $q->isUsable())
            ->values();
    }

    /**
     * ข้อแบบฝึกหัดสำหรับแสดง (ไม่มีเฉลย)
     *
     * @return array<int, array{id: int, question: string, type: string, choices: array<int, string>}>
     */
    public function questionsFor(ClassroomLesson $lesson): array
    {
        return $this->activeQuestions($lesson)
            ->map(fn (ClassroomQuestion $q) => [
                'id' => (int) $q->id,
                'question' => (string) $q->question,
                'type' => $q->questionType(),
                'choices' => $q->choiceList(),
            ])
            ->values()
            ->all();
    }

    /**
     * ส่งคำตอบแบบฝึกหัด
     *
     * @param  array<string|int, mixed>  $answers  {"<question_id>": index | [index, ...]}
     * @return array<string, mixed>
     *
     * @throws ClassroomException
     */
    public function submit(User $user, ClassroomLesson $lesson, array $answers): array
    {
        $lesson->loadMissing('course');
        if (! $lesson->is_active || ! $lesson->isExercise() || ! $lesson->course?->is_active) {
            throw ClassroomException::lessonNotFound();
        }

        $questions = $this->activeQuestions($lesson);
        if ($questions->isEmpty()) {
            throw new ClassroomException('EXERCISE_EMPTY', 'แบบฝึกหัดบทนี้ยังไม่มีข้อ กรุณาลองใหม่ภายหลัง', 423);
        }

        $results = [];
        $clean = [];
        $score = 0;

        foreach ($questions as $q) {
            $choiceCount = count($q->choiceList());
            $raw = $answers[(string) $q->id] ?? $answers[$q->id] ?? null;
            $chosen = QuestionGrader::normalize($raw, $choiceCount, $q->isMultiple());
            $key = $q->isMultiple() ? $q->correctIndexes() : ($q->correctIndexes()[0] ?? null);
            $correct = QuestionGrader::isCorrect($chosen, $key);
            if ($correct) {
                $score++;
            }
            $clean[(string) $q->id] = $chosen;

            $results[] = [
                'question_id' => (int) $q->id,
                'question' => (string) $q->question,
                'type' => $q->questionType(),
                'choices' => $q->choiceList(),
                'chosen' => $chosen,
                'correct' => $correct,
                'correct_indexes' => $q->correctIndexes(),
                'explanation' => $q->explanation,
            ];
        }

        $total = $questions->count();
        $passPercent = max(1, min(100, (int) ($lesson->pass_percent ?: 60)));
        $required = (int) ceil($total * $passPercent / 100);
        $passed = $score >= $required;

        $newlyCompleted = false;
        DB::transaction(function () use ($user, $lesson, $clean, $score, $total, $passed, &$newlyCompleted) {
            ClassroomExerciseAttempt::create([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
                'answers' => $clean,
                'score' => $score,
                'total' => $total,
                'passed' => $passed,
                'submitted_at' => now(),
            ]);

            if ($passed) {
                $newlyCompleted = self::markCompleted($user, $lesson);
            }
        });

        $outcome = $newlyCompleted
            ? $this->completion->lessonCompleted($user, $lesson)
            : $this->completion->checkCourse($user, $lesson->course);

        return [
            'lesson_id' => (int) $lesson->id,
            'score' => $score,
            'total' => $total,
            'required' => $required,
            'pass_percent' => $passPercent,
            'passed' => $passed,
            'lesson_completed' => self::isCompleted($user, $lesson),
            'results' => $results,
            'xp_awarded' => (int) $outcome['xp_awarded'],
            'badges' => $outcome['badges'],
            'course_completed' => (bool) $outcome['course_completed'],
            'certificate_code' => $outcome['certificate']?->code,
        ];
    }

    public function bestAttempt(User $user, ClassroomLesson $lesson): ?ClassroomExerciseAttempt
    {
        return ClassroomExerciseAttempt::query()
            ->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->orderByDesc('passed')
            ->orderByDesc('score')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * เขียน completed_at ของบท (ครั้งแรกเท่านั้น) — คืน true ถ้าเพิ่งจบ
     */
    public static function markCompleted(User $user, ClassroomLesson $lesson): bool
    {
        $now = now();
        $row = ClassroomLessonProgress::createOrFirst(
            ['user_id' => $user->id, 'lesson_id' => $lesson->id],
            ['watched_seconds' => 0, 'last_position_seconds' => 0]
        );

        return ClassroomLessonProgress::query()
            ->whereKey($row->id)
            ->whereNull('completed_at')
            ->update(['completed_at' => $now, 'updated_at' => $now]) === 1;
    }

    private static function isCompleted(User $user, ClassroomLesson $lesson): bool
    {
        return ClassroomLessonProgress::query()
            ->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->whereNotNull('completed_at')
            ->exists();
    }
}
