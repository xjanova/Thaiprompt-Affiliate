<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCertificate;
use App\Models\ClassroomCertification;
use App\Models\ClassroomCourse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * 🏆 ถ้วยเกียรติยศของคนที่เรียนผ่าน — ติดท้ายชื่อบนทุกทำเนียบ (เจ้าของสั่ง 2026-12-27)
 *
 * ถ้วย 1 ใบต่อ 1 สาย (ร้าน e-commerce, ตลาดไทยพร้อม, ไรเดอร์, ผู้ซื้อ, พาร์ทเนอร์, ทุกคน) เลขกำกับ = จำนวนคอร์สที่ผ่านในสายนั้น
 * คอร์สใหม่เข้าสายเองตาม audience ไม่ต้องแก้โค้ด · ได้แล้วไม่หาย แม้คอร์สปิดหรือเพิ่มบทใหม่ทีหลัง
 *
 * ผ่าน = มีใบประกาศของคอร์ส หรือใบรับรองบทบาทที่ออกจากคอร์สนั้น
 *
 * กัน N+1: รายการ → เรียก CourseHonours::prime($userIds) ก่อนวน (จำผลต่อคำขอ)
 */
final class CourseHonours
{
    /** สาย => ชื่อถ้วย — รูปอยู่ที่ public/images/classroom/trophies/{สาย}.webp */
    public const FIELDS = [
        ClassroomCourse::ROLE_SELLER => 'ถ้วยร้าน e-commerce',
        ClassroomCourse::AUDIENCE_MARKET => 'ถ้วยตลาดไทยพร้อม',
        ClassroomCourse::ROLE_RIDER => 'ถ้วยไรเดอร์',
        ClassroomCourse::ROLE_BUYER => 'ถ้วยผู้ซื้อ',
        ClassroomCourse::ROLE_PARTNER => 'ถ้วยพาร์ทเนอร์',
        ClassroomCourse::AUDIENCE_ALL => 'ถ้วยรอบรู้ไทยพร้อม',
    ];

    /**
     * คอร์สที่มีแบบใบประกาศของตัวเอง (seed_key => แบบ, ระดับที่พิมพ์บนใบ) — คอร์สอื่นใช้แบบตามสาย
     *
     * ภาพอยู่ที่ public/images/classroom/certificates/{แบบ}.jpg และ {แบบ}-thumb.webp สีตัวหนังสืออยู่ใน classroom-certificate.css
     */
    public const SPECIAL_CERTIFICATES = [
        'ai-video-basic' => ['design' => 'ai-basic', 'level' => 'ระดับเบสิก'],
        'ai-video-pro' => ['design' => 'ai-pro', 'level' => 'ระดับโปร'],
        'ai-video-advanced' => ['design' => 'ai-advanced', 'level' => 'ระดับแอดวานซ์'],
    ];

    /** @var array<int, array<int, array<string, mixed>>> user_id → ถ้วย (มี key = โหลดแล้ว) */
    private array $loaded = [];

    public static function instance(): self
    {
        $app = app();
        if (! $app->bound(self::class)) {
            $app->scoped(self::class);
        }

        return $app->make(self::class);
    }

    /**
     * ถ้วยของคนนี้ เรียงตามสาย (ไม่มี = array ว่าง)
     *
     * @return array<int, array{field: string, label: string, count: int, courses: array<int, string>, image: string}>
     */
    public static function for(?int $userId): array
    {
        $self = self::instance();
        if ($userId === null || $userId <= 0) {
            return [];
        }
        $self->load([$userId]);

        return $self->loaded[$userId];
    }

    /**
     * โหลดของหลายคนในครั้งเดียว
     *
     * @param  iterable<int|string|null>  $userIds
     */
    public static function prime(iterable $userIds): void
    {
        self::instance()->load($userIds);
    }

    public static function image(string $field): string
    {
        return asset('images/classroom/trophies/'.$field.'.webp');
    }

    /**
     * ตู้ถ้วยของตัวเอง: ทุกสายที่มีคอร์สเปิดอยู่ พร้อมจำนวนที่ผ่านและคอร์สที่ยังเหลือ
     *
     * @return array<int, array{field: string, label: string, count: int, total: int, image: string, courses: array<int, array{id: int, title: string, passed: bool}>}>
     */
    public static function cabinet(int $userId): array
    {
        $passed = self::instance()->passedCourses([$userId])[$userId] ?? [];
        $groups = ClassroomCourse::query()->active()->ordered()->get()->groupBy(fn (ClassroomCourse $c) => self::fieldOf($c->audience, $c->role));

        $out = [];
        foreach (self::FIELDS as $field => $label) {
            $courses = $groups->get($field, collect())->map(fn (ClassroomCourse $c) => [
                'id' => (int) $c->id, 'title' => (string) $c->title, 'passed' => isset($passed[$c->id]),
            ])->values()->all();
            if ($courses !== []) {
                $out[] = [
                    'field' => $field,
                    'label' => $label,
                    'count' => count(array_filter($courses, fn (array $c) => $c['passed'])),
                    'total' => count($courses),
                    'image' => self::image($field),
                    'courses' => $courses,
                ];
            }
        }

        return $out;
    }

    /** สายของคอร์ส — ใช้เลือกถ้วยและแบบใบประกาศให้เข้าชุดกัน */
    public static function fieldOf(?string $audience, ?string $role): string
    {
        foreach ([$audience, $role] as $key) {
            if ($key !== null && isset(self::FIELDS[$key])) {
                return $key;
            }
        }

        return ClassroomCourse::AUDIENCE_ALL;
    }

    /**
     * @param  iterable<int|string|null>  $userIds
     */
    private function load(iterable $userIds): void
    {
        $missing = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if ($id > 0 && ! array_key_exists($id, $this->loaded)) {
                $missing[$id] = $id;
            }
        }
        if ($missing === []) {
            return;
        }

        $passed = $this->passedCourses(array_values($missing));
        foreach ($missing as $id) {
            $fields = [];
            foreach ($passed[$id] ?? [] as $course) {
                $fields[$course['field']][] = $course['title'];
            }

            $this->loaded[$id] = [];
            foreach (self::FIELDS as $field => $label) {
                if (isset($fields[$field])) {
                    $this->loaded[$id][] = [
                        'field' => $field,
                        'label' => $label,
                        'count' => count($fields[$field]),
                        'courses' => $fields[$field],
                        'image' => self::image($field),
                    ];
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, array<int, array{title: string, field: string}>> user_id → course_id → คอร์ส
     */
    private function passedCourses(array $userIds): array
    {
        $out = [];

        // ถ้วยเป็นของประดับ — อ่านไม่ได้ต้องไม่ทำให้ทำเนียบพัง
        try {
            foreach ([ClassroomCertificate::class, ClassroomCertification::class] as $model) {
                $table = (new $model)->getTable();
                $rows = $model::query()
                    ->join('classroom_courses as c', 'c.id', '=', $table.'.course_id')
                    ->whereIn($table.'.user_id', $userIds)
                    ->orderBy('c.sort_order')->orderBy('c.id')
                    ->toBase()
                    ->get([$table.'.user_id', 'c.id as course_id', 'c.title', 'c.audience', 'c.role']);
                foreach ($rows as $row) {
                    $out[(int) $row->user_id][(int) $row->course_id] = [
                        'title' => (string) $row->title,
                        'field' => self::fieldOf($row->audience, $row->role),
                    ];
                }
            }
        } catch (QueryException $e) {
            Log::warning('CourseHonours: อ่านถ้วยไม่ได้ แสดงเป็นไม่มีถ้วย', ['error' => class_basename($e)]);
        }

        return $out;
    }
}
