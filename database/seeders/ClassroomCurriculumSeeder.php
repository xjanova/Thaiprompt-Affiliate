<?php

namespace Database\Seeders;

use App\Models\ClassroomCategory;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomModule;
use App\Models\ClassroomQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 📚 หลักสูตรตั้งต้นแยกกลุ่ม ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์ (เจ้าของสั่ง 2026-12-20)
 *
 * เนื้อหาอยู่ที่ database/seeders/data/ClassroomCurriculum.php (เขียนจากโค้ด/กติกาจริง ไม่ใส่อัตราเงินที่ตั้งค่าได้)
 *
 * - idempotent: คอร์สที่มี seed_key อยู่แล้ว = ข้ามทั้งคอร์ส (ไม่ทับที่แอดมินแก้)
 * - คอร์สอบรมตามบทบาทที่ยังไม่มีบทเรียนเลย → ใส่บทความจากหลักสูตรแรกของกลุ่มนั้นให้ เรียนจบแล้วสอบได้ทันที
 *   (มีบทเรียนอยู่แล้ว เช่น แอดมินวางวิดีโอไว้ = ไม่แตะ)
 */
class ClassroomCurriculumSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('classroom_modules') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            $this->command?->warn('ยังไม่มีตารางหลักสูตรครบชุด — ข้าม (รัน migrate ก่อน)');

            return;
        }

        /** @var array<int, array<string, mixed>> $curricula */
        $curricula = require __DIR__.'/data/ClassroomCurriculum.php';
        $categories = ClassroomCategory::query()->pluck('id', 'slug');
        $sort = (int) ClassroomCourse::query()->general()->max('sort_order');
        $firstByAudience = [];

        foreach ($curricula as $data) {
            $firstByAudience[$data['audience']] ??= $data;

            if (ClassroomCourse::query()->where('seed_key', $data['seed_key'])->exists()) {
                $this->command?->info('  ⏭️  มีหลักสูตร '.$data['seed_key'].' แล้ว ข้าม');

                continue;
            }

            DB::transaction(function () use ($data, $categories, &$sort) {
                $hasExam = ! empty($data['exam']);
                $course = ClassroomCourse::create([
                    'role' => ClassroomCourse::ROLE_GENERAL,
                    'audience' => $data['audience'],
                    'seed_key' => $data['seed_key'],
                    'category_id' => $categories[$data['category']] ?? null,
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'level' => $data['level'] ?? 'beginner',
                    'xp_reward' => (int) ($data['xp_reward'] ?? 50),
                    'certificate_enabled' => true,
                    'is_featured' => false,
                    'is_active' => true,
                    'rules_version' => '2026-12',
                    'question_count' => $hasExam ? (int) ($data['exam_question_count'] ?? 8) : 10,
                    'pass_score' => $hasExam ? (int) ($data['exam_pass_score'] ?? 6) : 7,
                    'points_reward' => 0,
                    'retry_cooldown_seconds' => 60,
                    'sort_order' => ++$sort,
                ]);

                self::addModules($course, $data['modules'] ?? [], true);

                foreach ($data['exam'] ?? [] as $question) {
                    self::addQuestion($course, null, $question);
                }
            });

            $this->command?->info('  ✅ เพิ่มหลักสูตร '.$data['title']);
        }

        // คอร์สอบรมตามบทบาทที่ยังว่าง → บทความจากหลักสูตรแรกของกลุ่ม (ไม่มีแบบฝึกหัด — มีสอบท้ายคอร์สอยู่แล้ว)
        foreach (ClassroomCourse::ROLES as $role) {
            $roleCourse = ClassroomCourse::activeForRole($role);
            $source = $firstByAudience[$role] ?? null;
            if ($roleCourse === null || $source === null || $roleCourse->lessons()->exists()) {
                continue;
            }

            DB::transaction(fn () => self::addModules($roleCourse, $source['modules'] ?? [], false));
            $this->command?->info('  ✅ ใส่บทเรียนอ่านให้คอร์สอบรม'.ClassroomCourse::ROLE_LABELS[$role]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $modules
     */
    private static function addModules(ClassroomCourse $course, array $modules, bool $withExercises): void
    {
        $lessonSort = (int) $course->lessons()->max('sort_order');
        $moduleSort = (int) $course->modules()->max('sort_order');

        foreach ($modules as $moduleData) {
            $lessons = array_values(array_filter(
                $moduleData['lessons'] ?? [],
                fn (array $l) => $withExercises || ($l['type'] ?? 'article') !== ClassroomLesson::TYPE_EXERCISE
            ));
            if ($lessons === []) {
                continue;
            }

            $module = ClassroomModule::create([
                'course_id' => $course->id,
                'title' => $moduleData['title'],
                'sort_order' => ++$moduleSort,
            ]);

            foreach ($lessons as $lessonData) {
                $type = $lessonData['type'] ?? ClassroomLesson::TYPE_ARTICLE;
                $lesson = ClassroomLesson::create([
                    'course_id' => $course->id,
                    'module_id' => $module->id,
                    'title' => mb_substr((string) $lessonData['title'], 0, 200),
                    'type' => $type,
                    'summary' => isset($lessonData['summary']) ? mb_substr((string) $lessonData['summary'], 0, 500) : null,
                    'content' => $type === ClassroomLesson::TYPE_ARTICLE ? ($lessonData['content'] ?? '') : null,
                    'youtube_id' => '',
                    'duration_seconds' => 0,
                    'min_read_seconds' => $type === ClassroomLesson::TYPE_ARTICLE ? (int) ($lessonData['min_read_seconds'] ?? 30) : 0,
                    'pass_percent' => (int) ($lessonData['pass_percent'] ?? 60),
                    'xp_reward' => $type === ClassroomLesson::TYPE_EXERCISE ? 15 : 10,
                    'sort_order' => ++$lessonSort,
                    'is_active' => true,
                ]);

                if ($type === ClassroomLesson::TYPE_EXERCISE) {
                    foreach ($lessonData['questions'] ?? [] as $question) {
                        self::addQuestion($course, $lesson, $question);
                    }
                }
            }
        }
    }

    /**
     * @param  array{0: string, 1: array<int, string>, 2: int|array<int, int>, 3?: string, 4?: string}  $row
     */
    private static function addQuestion(ClassroomCourse $course, ?ClassroomLesson $lesson, array $row): void
    {
        [$text, $choices, $correct] = $row;
        $type = $row[4] ?? (is_array($correct) ? ClassroomQuestion::TYPE_MULTIPLE : ClassroomQuestion::TYPE_SINGLE);
        if ($type === ClassroomQuestion::TYPE_TRUE_FALSE) {
            $choices = ClassroomQuestion::TRUE_FALSE_CHOICES;
        }
        $indexes = array_values(array_map('intval', (array) $correct));

        ClassroomQuestion::create([
            'course_id' => $course->id,
            'lesson_id' => $lesson?->id,
            'question' => $text,
            'type' => $type,
            'choices' => array_values($choices),
            'correct_index' => $indexes[0] ?? 0,
            'correct_indexes' => $type === ClassroomQuestion::TYPE_MULTIPLE ? $indexes : null,
            'explanation' => $row[3] ?? null,
            'is_active' => true,
        ]);
    }
}
