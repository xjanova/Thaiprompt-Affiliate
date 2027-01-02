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
 * เนื้อหาชุดพื้นฐานอยู่ที่ database/seeders/data/ClassroomCurriculum.php (เขียนจากโค้ด/กติกาจริง ไม่ใส่อัตราเงินที่ตั้งค่าได้)
 * ชุดเส้นทางเศรษฐี + เครื่องมือครบทุกหน้า (เจ้าของสั่ง 2026-12-25) อยู่ที่ database/seeders/data/classroom/{seed_key}.php
 * ตัวเลขของแผนเขียนเป็น [[...]] และลิงก์เป็น (page:ชื่อ route) เติมค่าจริงตอนเปิดอ่าน (ClassroomLiveText)
 *
 * - idempotent: คอร์สที่มี seed_key อยู่แล้ว = ข้ามทั้งคอร์ส (ไม่ทับที่แอดมินแก้)
 * - คอร์สอบรมตามบทบาทที่ยังไม่มีบทเรียนเลย → ผู้ขาย/ไรเดอร์ใส่ 2 บทบังคับ (ClassroomGateCourses) บทบาทอื่นใส่บทความจากหลักสูตรแรกของกลุ่ม
 *   (มีบทเรียนอยู่แล้ว เช่น แอดมินวางวิดีโอไว้ = ไม่แตะ)
 */
class ClassroomCurriculumSeeder extends Seeder
{
    /** ชุดเส้นทางเศรษฐี + เครื่องมือ เรียงตามลำดับที่อยากให้เรียน (ต่อท้ายชุดพื้นฐานเสมอ) */
    public const PATH_COURSES = ['path-heart', 'business-pro', 'partner-tools', 'market-shop', 'seller-growth', 'seller-tools', 'member-tools', 'seller-rules', 'ethics-pro', 'sales-craft', 'system-pro', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced'];

    /**
     * หมวดที่มากับหลักสูตรชุดหลัง: slug => ค่าเริ่มต้น สร้างตอนเพิ่มหลักสูตรแรกของหมวด
     * (หมวดพื้นฐานมากับ migration extend_classroom_lms)
     */
    private const NEW_CATEGORIES = [
        'ai-video' => ['name' => 'สร้างคอนเทนต์วิดีโอด้วย AI', 'icon' => '🎬', 'sort_order' => 5, 'is_active' => true, 'is_extra' => true],
        'sales-skill' => ['name' => 'เทคนิคการขาย', 'icon' => '💬', 'sort_order' => 6, 'is_active' => true, 'is_extra' => true],
    ];

    /**
     * หลักสูตรตั้งต้นทั้งหมดตามลำดับ
     *
     * @return array<int, array<string, mixed>>
     */
    public static function curricula(): array
    {
        return array_merge(
            require __DIR__.'/data/ClassroomCurriculum.php',
            array_map(fn (string $key): array => require __DIR__.'/data/classroom/'.$key.'.php', self::PATH_COURSES)
        );
    }

    public function run(): void
    {
        if (! Schema::hasTable('classroom_modules') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            $this->command?->warn('ยังไม่มีตารางหลักสูตรครบชุด — ข้าม (รัน migrate ก่อน)');

            return;
        }

        $curricula = self::curricula();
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
                $slug = $data['category'];
                if (! isset($categories[$slug]) && isset(self::NEW_CATEGORIES[$slug])) {
                    $category = self::NEW_CATEGORIES[$slug];
                    if (! Schema::hasColumn('classroom_categories', 'is_extra')) {
                        unset($category['is_extra']);   // migration รุ่นก่อนเรียก seeder นี้ก่อนมีคอลัมน์
                    }
                    $categories[$slug] = ClassroomCategory::query()->firstOrCreate(['slug' => $slug], $category)->id;
                }

                $hasExam = ! empty($data['exam']);
                $course = ClassroomCourse::create([
                    'role' => ClassroomCourse::ROLE_GENERAL,
                    'audience' => $data['audience'],
                    'seed_key' => $data['seed_key'],
                    'category_id' => $categories[$slug] ?? null,
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'level' => $data['level'] ?? 'beginner',
                    'xp_reward' => (int) ($data['xp_reward'] ?? 50),
                    'certificate_enabled' => true,
                    'is_featured' => (bool) ($data['featured'] ?? false),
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

            DB::transaction(fn () => in_array($role, ClassroomCourse::GATE_ROLES, true)
                ? self::addGateLessons($roleCourse)
                : self::addModules($roleCourse, $source['modules'] ?? [], false));
            $this->command?->info('  ✅ ใส่บทเรียนอ่านให้คอร์สอบรม'.ClassroomCourse::ROLE_LABELS[$role]);
        }
    }

    /**
     * ใส่บทบังคับ (จรรยาบรรณ + ข้อตกลง) ของคอร์สผู้ขาย/ไรเดอร์ — มีบทชื่อนั้นแล้ว = ข้าม รันซ้ำได้
     */
    public static function addGateLessons(ClassroomCourse $course): int
    {
        $data = ClassroomSeeder::gate((string) $course->role)['module'];
        $have = $course->lessons()->pluck('title')->all();
        $data['lessons'] = array_values(array_filter($data['lessons'], fn (array $l): bool => ! in_array($l['title'], $have, true)));
        self::addModules($course, [$data], false);

        return count($data['lessons']);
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
                self::createLesson($course, $module, $lessonData, ++$lessonSort);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $lessonData
     */
    private static function createLesson(ClassroomCourse $course, ClassroomModule $module, array $lessonData, int $sort): void
    {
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
            'sort_order' => $sort,
            'is_active' => true,
        ]);

        if ($type === ClassroomLesson::TYPE_EXERCISE) {
            foreach ($lessonData['questions'] ?? [] as $question) {
                self::addQuestion($course, $lesson, $question);
            }
        }
    }

    /**
     * เพิ่มบทเรียนใหม่เข้าหลักสูตรที่ลงเว็บไปแล้ว โดยไม่แตะบทเดิม (id และความคืบหน้าของผู้เรียนอยู่ครบ)
     *
     * วางต่อจากบทที่อยู่ก่อนหน้าในไฟล์เนื้อหา · มีชื่อบทนั้นแล้ว = ข้าม จึงรันซ้ำได้
     *
     * @param  array<int, string>  $titles
     */
    public static function addMissingLessons(string $seedKey, array $titles): int
    {
        $course = ClassroomCourse::query()->where('seed_key', $seedKey)->first();
        $data = collect(self::curricula())->firstWhere('seed_key', $seedKey);
        if ($course === null || $data === null) {
            return 0;
        }

        return DB::transaction(function () use ($course, $data, $titles): int {
            $added = 0;
            $lessonSort = 0;
            $moduleSort = 0;

            foreach ($data['modules'] as $moduleData) {
                $module = $course->modules()->where('title', $moduleData['title'])->first();
                foreach ($moduleData['lessons'] as $lessonData) {
                    $existing = $course->lessons()->where('title', $lessonData['title'])->first();
                    if ($existing !== null) {
                        $lessonSort = (int) $existing->sort_order;

                        continue;
                    }
                    if (! in_array($lessonData['title'], $titles, true)) {
                        continue;
                    }

                    if ($module === null) {
                        $course->modules()->where('sort_order', '>', $moduleSort)->increment('sort_order');
                        $module = ClassroomModule::create(['course_id' => $course->id, 'title' => $moduleData['title'], 'sort_order' => $moduleSort + 1]);
                    }
                    $course->lessons()->where('sort_order', '>', $lessonSort)->increment('sort_order');
                    self::createLesson($course, $module, $lessonData, ++$lessonSort);
                    $added++;
                }
                $moduleSort = $module !== null ? (int) $module->sort_order : $moduleSort;
            }

            return $added;
        });
    }

    /**
     * เพิ่มข้อคำถามใหม่เข้าแบบฝึกหัด/ข้อสอบของหลักสูตรที่ลงเว็บไปแล้ว — มีคำถามนั้นแล้ว = ข้าม จึงรันซ้ำได้
     *
     * แบบฝึกหัดที่แอดมินลบหรือเปลี่ยนชื่อไปแล้ว = ไม่เพิ่ม
     *
     * @param  array<int, string>  $texts  ข้อความคำถามตามไฟล์เนื้อหา
     */
    public static function addMissingQuestions(string $seedKey, array $texts): int
    {
        $course = ClassroomCourse::query()->where('seed_key', $seedKey)->first();
        $data = collect(self::curricula())->firstWhere('seed_key', $seedKey);
        if ($course === null || $data === null) {
            return 0;
        }

        return DB::transaction(function () use ($course, $data, $texts): int {
            $added = 0;
            $add = function (?ClassroomLesson $lesson, array $rows) use ($course, $texts, &$added): void {
                foreach ($rows as $row) {
                    if (! in_array($row[0], $texts, true)
                        || ClassroomQuestion::query()->where('course_id', $course->id)->where('question', $row[0])->exists()) {
                        continue;
                    }
                    self::addQuestion($course, $lesson, $row);
                    $added++;
                }
            };

            foreach ($data['modules'] as $moduleData) {
                foreach ($moduleData['lessons'] as $lessonData) {
                    $lesson = empty($lessonData['questions']) ? null : $course->lessons()
                        ->where('type', ClassroomLesson::TYPE_EXERCISE)->where('title', $lessonData['title'])->first();
                    if ($lesson !== null) {
                        $add($lesson, $lessonData['questions']);
                    }
                }
            }
            $add(null, $data['exam'] ?? []);

            return $added;
        });
    }

    /**
     * กระจายตำแหน่งคำตอบที่ถูก (ไฟล์เนื้อหาเขียนคำตอบไว้ข้อแรกให้อ่านตรวจง่าย)
     *
     * ข้อสอบท้ายคอร์สสลับตัวเลือกตอนเปิดชุดอยู่แล้ว แต่แบบฝึกหัดแสดงตามลำดับที่เก็บ ไม่กระจาย = กดข้อแรกก็ถูกเกือบทุกข้อ
     * หมุนตามข้อความของข้อ ผลจึงเหมือนเดิมทุกเครื่องและทุกครั้งที่รัน
     *
     * @param  array<int, string>  $choices
     * @param  array<int, int>  $indexes
     * @return array{0: array<int, string>, 1: array<int, int>}
     */
    public static function spreadChoices(string $text, array $choices, array $indexes): array
    {
        $choices = array_values($choices);
        $count = count($choices);
        if ($count < 2) {
            return [$choices, $indexes];
        }

        $shift = crc32($text) % $count;
        $moved = [];
        foreach ($choices as $i => $choice) {
            $moved[($i + $shift) % $count] = $choice;
        }
        ksort($moved);
        $indexes = array_map(fn (int $i): int => ($i + $shift) % $count, $indexes);
        sort($indexes);

        return [array_values($moved), $indexes];
    }

    /**
     * กระจายคำตอบของแบบฝึกหัดที่ใส่ไว้ก่อนหน้านี้ — เฉพาะข้อที่ตัวเลือกยังตรงกับไฟล์เนื้อหาทุกตัว (แอดมินแก้แล้ว = ไม่แตะ)
     *
     * รันซ้ำได้: ข้อที่กระจายแล้วลำดับไม่ตรงกับไฟล์ จึงถูกข้าม
     */
    public static function spreadExistingExercises(): int
    {
        $changed = 0;

        foreach (self::curricula() as $data) {
            $course = ClassroomCourse::query()->where('seed_key', $data['seed_key'])->first();
            if ($course === null) {
                continue;
            }

            foreach ($data['modules'] ?? [] as $module) {
                foreach ($module['lessons'] ?? [] as $lesson) {
                    foreach ($lesson['questions'] ?? [] as $row) {
                        [$text, $choices, $correct] = $row;
                        if (($row[4] ?? null) === ClassroomQuestion::TYPE_TRUE_FALSE) {
                            continue;
                        }
                        $indexes = array_values(array_map('intval', (array) $correct));
                        [$newChoices, $newIndexes] = self::spreadChoices($text, $choices, $indexes);
                        if ($newChoices === array_values($choices)) {
                            continue;
                        }

                        $question = ClassroomQuestion::query()->where('course_id', $course->id)
                            ->whereNotNull('lesson_id')->where('question', $text)->first();
                        if ($question === null || $question->choices !== array_values($choices) || $question->correctIndexes() !== $indexes) {
                            continue;
                        }

                        $question->update([
                            'choices' => $newChoices,
                            'correct_index' => $newIndexes[0] ?? 0,
                            'correct_indexes' => $question->isMultiple() ? $newIndexes : null,
                        ]);
                        $changed++;
                    }
                }
            }
        }

        return $changed;
    }

    /**
     * @param  array{0: string, 1: array<int, string>, 2: int|array<int, int>, 3?: string, 4?: string}  $row
     */
    public static function addQuestion(ClassroomCourse $course, ?ClassroomLesson $lesson, array $row): void
    {
        [$text, $choices, $correct] = $row;
        $type = $row[4] ?? (is_array($correct) ? ClassroomQuestion::TYPE_MULTIPLE : ClassroomQuestion::TYPE_SINGLE);
        if ($type === ClassroomQuestion::TYPE_TRUE_FALSE) {
            $choices = ClassroomQuestion::TRUE_FALSE_CHOICES;
        }
        $indexes = array_values(array_map('intval', (array) $correct));
        if ($type !== ClassroomQuestion::TYPE_TRUE_FALSE) {
            [$choices, $indexes] = self::spreadChoices($text, $choices, $indexes);
        }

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
        ] + (isset($row[5]) && Schema::hasColumn('classroom_questions', 'topic') ? ['topic' => $row[5]] : []));
    }
}
