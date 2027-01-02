<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCategory;
use App\Models\ClassroomCourse;
use App\Models\User;
use App\Services\ZoneManagerQualification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * 🗄️ ชั้นเรียนของห้องเรียนเศรษฐี (เจ้าของสั่ง 2027-01-03) — หมวดใหญ่ตามระดับ แล้วแยกตามอาชีพข้างใน
 *
 *   ขั้นต้น / ขั้นกลาง / ขั้นสูง → ทุกคน · ไรเดอร์ · คนซื้อ · คนขาย · นักธุรกิจ · ผู้จัดการเขต
 *   เสริมความรู้               → แยกตามหมวดหลักสูตรที่แอดมินติ๊ก "เสริมความรู้" (เช่น ทำคลิปด้วย AI)
 *
 * เว็บ (/user/classroom) และแอป (GET /api/v1/classroom/shelves) ใช้ผลชุดนี้ชุดเดียวกัน หมวดจึงตรงกันเสมอ
 * - ระดับมาจากช่อง "ระดับ" ของหลักสูตร · กลุ่มมาจากช่อง "หลักสูตรนี้สำหรับ" · แอดมินย้ายชั้นเองได้โดยไม่ต้องแก้โค้ด
 * - ผู้จัดการเขต = หลักสูตรที่ต้องสอบผ่านตามเกณฑ์ผู้จัดการเขต (ZoneManagerQualification) ไม่มีรายชื่อแยกอีกชุด
 * - คอร์สเดียวอยู่ได้หลายกลุ่ม: home_ids = กลุ่มหลักของมัน (ใช้ตอนดูทั้งหมด จะได้ไม่เห็นซ้ำ) · course_ids = ครบทุกคอร์สของกลุ่ม
 * - ชั้นหรือกลุ่มที่ไม่มีคอร์ส = ไม่ส่งไป ผู้เรียนจึงไม่กดไปเจอหน้าว่าง
 */
class ClassroomShelves
{
    public const EXTRA = 'extra';

    public const GROUP_ZONE = 'zone';

    /** ชั้นเรียนตามลำดับที่แสดง — ภาพอยู่ที่ public/images/classroom/levels/{key}.webp */
    public const LEVELS = [
        'beginner' => ['label' => 'ขั้นต้น', 'hint' => 'เพิ่งเริ่ม ทำตามได้เลย'],
        'intermediate' => ['label' => 'ขั้นกลาง', 'hint' => 'ใช้เป็นแล้ว อยากทำให้ดีขึ้น'],
        'advanced' => ['label' => 'ขั้นสูง', 'hint' => 'ขยายงานและแก้เรื่องยาก'],
        self::EXTRA => ['label' => 'เสริมความรู้', 'hint' => 'ทำคลิปด้วย AI และฝึกการขาย'],
    ];

    /** กลุ่มในแต่ละชั้นตามลำดับที่แสดง — ภาพอยู่ที่ public/images/classroom/levels/group-{key}.webp */
    public const GROUPS = [
        ClassroomCourse::AUDIENCE_ALL => ['label' => 'ทุกคน', 'hint' => 'พื้นฐานที่ใช้ได้กับทุกอาชีพ'],
        ClassroomCourse::ROLE_RIDER => ['label' => 'ไรเดอร์', 'hint' => 'รับงาน ส่งของ และดูรายได้'],
        ClassroomCourse::ROLE_BUYER => ['label' => 'คนซื้อ', 'hint' => 'สั่งของและรักษาสิทธิ์ของตัวเอง'],
        ClassroomCourse::ROLE_SELLER => ['label' => 'คนขาย', 'hint' => 'ร้านตลาดไทยพร้อมและร้าน e-commerce'],
        ClassroomCourse::ROLE_PARTNER => ['label' => 'นักธุรกิจ', 'hint' => 'แนะนำเพื่อนและดูแลทีม'],
        self::GROUP_ZONE => ['label' => 'ผู้จัดการเขต', 'hint' => 'หลักสูตรที่ต้องสอบผ่านก่อนดูแลเขต'],
    ];

    /** หลักสูตรของทุกคนที่กลุ่มนี้ควรเห็นในชั้นของตัวเองด้วย (seed_key => กลุ่ม) */
    private const ALSO_FOR = [
        'system-pro' => [ClassroomCourse::ROLE_RIDER, ClassroomCourse::ROLE_BUYER],
    ];

    public function __construct(
        private readonly ClassroomPresenter $presenter,
        private readonly TrainingGate $gate,
        private readonly ZoneManagerQualification $zone,
    ) {}

    /** ลิงก์เดิมที่ส่ง audience มา (market / seller / ...) → กลุ่มในชั้นเรียน · ไม่รู้จัก = '' */
    public static function groupFor(?string $audience): string
    {
        $group = $audience === ClassroomCourse::AUDIENCE_MARKET ? ClassroomCourse::ROLE_SELLER : (string) $audience;

        return isset(self::GROUPS[$group]) ? $group : '';
    }

    /**
     * @param  array{q?: string|null, category?: string|null}  $filters  คำค้นและหมวด (มี = ส่ง results เรียงรวมทุกชั้น)
     * @return array{levels: array<int, array<string, mixed>>, courses: array<int, array<string, mixed>>, results: array<int, int>|null}
     */
    public function build(User $user, array $filters = []): array
    {
        $models = ClassroomCourse::query()->active()->with(['activeLessons', 'category'])
            ->orderByDesc('is_featured')->ordered()->get();
        // คอร์สบังคับของบทบาทมาก่อนในกลุ่มของมัน (มีได้ทีละ 1 คอร์สต่อบทบาท)
        [$role, $general] = $models->partition(fn (ClassroomCourse $c) => $c->isRoleTraining());
        $models = $role->unique('role')->concat($general)->keyBy('id');

        $courses = $this->presenter->shelfCourses($user, $models);
        $zoneIds = $this->zoneIds();

        $shelves = [];
        foreach ($models as $id => $model) {
            [$level, $home, $also] = $this->place($model, $zoneIds);
            $gate = $model->isRoleTraining() && in_array($model->role, ClassroomCourse::GATE_ROLES, true) && $this->gate->appliesTo($user, $model->role);
            $courses[$id] += ['shelf' => $level, 'shelf_label' => self::LEVELS[$level]['label'], 'required' => $gate];

            $shelves[$level][$home]['home'][] = $id;
            foreach ([$home, ...$also] as $group) {
                $shelves[$level][$group]['ids'][] = $id;
            }
        }

        $levels = [];
        foreach (self::LEVELS as $key => $level) {
            $groups = $this->groups($key, $shelves[$key] ?? [], $models);
            $ids = collect($groups)->pluck('course_ids')->flatten()->unique();
            if ($ids->isNotEmpty()) {
                $levels[] = [
                    'key' => $key,
                    'label' => $level['label'],
                    'hint' => $level['hint'],
                    'image' => asset('images/classroom/levels/'.$key.'.webp'),
                    'course_count' => $ids->count(),
                    'completed_count' => $ids->filter(fn (int $id) => $courses[$id]['course_completed'])->count(),
                    'groups' => $groups,
                ];
            }
        }

        return [
            'levels' => $levels,
            'courses' => array_values($courses),
            'results' => $this->search($models, $levels, $filters),
        ];
    }

    /**
     * ชั้นและกลุ่มของคอร์ส
     *
     * @param  array<int, int>  $zoneIds
     * @return array{0: string, 1: string, 2: array<int, string>} [ชั้น, กลุ่มหลัก, กลุ่มอื่นที่เห็นคอร์สนี้ด้วย]
     */
    private function place(ClassroomCourse $course, array $zoneIds): array
    {
        if ($course->category?->is_extra) {
            return [self::EXTRA, (string) $course->category->slug, []];
        }

        $level = isset(ClassroomCourse::LEVELS[$course->level]) ? (string) $course->level : 'beginner';
        $also = self::ALSO_FOR[(string) $course->seed_key] ?? [];
        if (in_array((int) $course->id, $zoneIds, true)) {
            $also[] = self::GROUP_ZONE;
        }

        return [$level, self::groupFor($course->audienceKey()) ?: ClassroomCourse::AUDIENCE_ALL, $also];
    }

    /**
     * @param  array<string, array{home?: array<int, int>, ids?: array<int, int>}>  $shelf
     * @param  Collection<int, ClassroomCourse>  $models
     * @return array<int, array<string, mixed>>
     */
    private function groups(string $level, array $shelf, Collection $models): array
    {
        $meta = $level !== self::EXTRA
            ? self::GROUPS
            : $models->pluck('category')->filter(fn (?ClassroomCategory $c) => (bool) $c?->is_extra)->unique('id')
                ->sortBy('sort_order')->mapWithKeys(fn (ClassroomCategory $c) => [$c->slug => ['label' => $c->name, 'hint' => '']])->all();

        $out = [];
        foreach ($meta as $key => $group) {
            if (! empty($shelf[$key]['ids'])) {
                $image = 'images/classroom/levels/group-'.$key.'.webp';
                $out[] = [
                    'key' => (string) $key,
                    'label' => $group['label'],
                    'hint' => $group['hint'],
                    'image' => asset(is_file(public_path($image)) ? $image : 'images/classroom/icons/book.webp'),
                    'course_ids' => $shelf[$key]['ids'],
                    'home_ids' => $shelf[$key]['home'] ?? [],
                ];
            }
        }

        return $out;
    }

    /**
     * ค้นทุกชั้นพร้อมกัน: ชื่อหลักสูตร คำอธิบาย หมวด ชั้น กลุ่ม และชื่อบทเรียนข้างใน
     *
     * @param  Collection<int, ClassroomCourse>  $models
     * @param  array<int, array<string, mixed>>  $levels
     * @param  array{q?: string|null, category?: string|null}  $filters
     * @return array<int, int>|null null = ไม่ได้ค้น
     */
    private function search(Collection $models, array $levels, array $filters): ?array
    {
        $words = preg_split('/\s+/u', mb_strtolower(mb_substr(trim((string) ($filters['q'] ?? '')), 0, 100)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $category = trim((string) ($filters['category'] ?? ''));
        if ($words === [] && $category === '') {
            return null;
        }

        $labels = [];
        foreach ($levels as $level) {
            foreach ($level['groups'] as $group) {
                foreach ($group['course_ids'] as $id) {
                    $labels[$id] = ($labels[$id] ?? '').' '.$level['label'].' '.$group['label'];
                }
            }
        }

        return $models->filter(function (ClassroomCourse $c) use ($words, $category, $labels) {
            if ($category !== '' && $c->category?->slug !== $category) {
                return false;
            }
            $text = mb_strtolower(implode(' ', [$c->title, $c->description, $c->category?->name, $labels[$c->id] ?? '', $c->activeLessons->pluck('title')->implode(' ')]));

            return collect($words)->every(fn (string $w) => str_contains($text, $w));
        })->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @return array<int, int> */
    private function zoneIds(): array
    {
        try {
            return $this->zone->requiredCourses()->pluck('id')->map(fn ($id) => (int) $id)->all();
        } catch (Throwable $e) {
            report($e);   // เกณฑ์เขตมีปัญหา ห้องเรียนต้องเปิดได้ตามปกติ

            return [];
        }
    }
}
