<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomStart;
use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\User;

/**
 * 🧭 แผนที่การเรียน — หลักสูตรไหนมาก่อนหลังสำหรับแต่ละเป้าหมาย (นักธุรกิจ / ร้านตลาดไทยพร้อม / ร้าน e-commerce / ไรเดอร์ / ผู้ซื้อ)
 *
 * ทุกเส้นทางเริ่มจาก "หัวใจธุรกิจ" ให้เห็นทิศทางก่อน แล้วค่อยลงมือ และจบด้วยเครื่องมือ
 * หลักสูตรที่แอดมินปิดหรือลบจะหายจากเส้นทางเอง · หลักสูตรที่แอดมินสร้างเพิ่มให้กลุ่มนั้นต่อท้ายเส้นทาง
 */
class ClassroomPaths
{
    /**
     * @var array<string, array{label: string, goal: string, icon: string, courses: array<int, string>}>
     */
    public const PATHS = [
        ClassroomCourse::ROLE_PARTNER => [
            'label' => 'นักธุรกิจ',
            'goal' => 'เข้าใจเส้นทางรายได้ สร้างทีมที่ซื้อขายจริง และใช้เครื่องมือชวนคนเป็น',
            'icon' => 'chart',
            'courses' => ['path-heart', 'partner-basics', 'partner-team', 'business-pro', 'partner-tools', 'member-tools', 'sales-craft', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced', 'ethics-pro', 'system-pro'],
        ],
        ClassroomCourse::AUDIENCE_MARKET => [
            'label' => 'ร้านตลาดไทยพร้อม',
            'goal' => 'ขายอาหารและของสดใกล้บ้าน สอบผ่านแล้วขายได้เลย เปิดปิดร้านรายวัน และใช้ร้านเคลื่อนที่เป็น',
            'icon' => 'shop',
            'courses' => ['market-shop', 'path-heart', 'member-tools', 'sales-craft', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced', 'ethics-pro', 'system-pro'],
        ],
        ClassroomCourse::ROLE_SELLER => [
            'label' => 'ร้าน e-commerce',
            'goal' => 'เปิดร้านออนไลน์เต็มรูปแบบ ตั้งราคาแล้วยังมีกำไร ใช้ POS ไลฟ์สด และเครื่องมือเพิ่มยอด',
            'icon' => 'phone',
            'courses' => ['path-heart', 'seller-start', 'seller-orders-money', 'seller-rules', 'seller-growth', 'seller-tools', 'member-tools', 'sales-craft', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced', 'ethics-pro', 'system-pro'],
        ],
        ClassroomCourse::ROLE_RIDER => [
            'label' => 'ไรเดอร์',
            'goal' => 'สมัครให้ผ่าน รับงานอย่างปลอดภัย และรู้ที่มาของค่าส่งทุกบาท',
            'icon' => 'compass',
            'courses' => ['rider-start', 'rider-delivery', 'path-heart', 'member-tools', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced', 'ethics-pro', 'system-pro'],
        ],
        ClassroomCourse::ROLE_BUYER => [
            'label' => 'ผู้ซื้อ',
            'goal' => 'สั่งของครั้งแรกได้มั่นใจ รู้สิทธิ์ของตัวเอง และใช้กระเป๋าเงินเป็น',
            'icon' => 'gift',
            'courses' => ['buyer-first-order', 'buyer-rights', 'member-tools', 'path-heart', 'ai-video-basic', 'ai-video-pro', 'ai-video-advanced', 'ethics-pro', 'system-pro'],
        ],
    ];

    /**
     * ชื่อกลุ่มที่ใช้บนหน้าเว็บ (partner = นักธุรกิจ ตามคำที่ใช้ในแผนรายได้)
     */
    public static function label(string $audience): ?string
    {
        return self::PATHS[$audience]['label'] ?? null;
    }

    /**
     * เส้นทางทั้งหมดของผู้ใช้ พร้อมความคืบหน้าและหลักสูตรถัดไปที่ควรเรียน
     *
     * @param  array<int, array<string, mixed>>  $courses  ClassroomPresenter::catalog($user)['courses'] แบบไม่กรอง
     * @return array<string, array<string, mixed>>
     */
    public function build(array $courses): array
    {
        $byId = collect($courses)->keyBy('id');
        $seeded = ClassroomCourse::query()->whereIn('id', $byId->keys())->whereNotNull('seed_key')->pluck('id', 'seed_key');

        $out = [];
        foreach (self::PATHS as $key => $path) {
            $ids = collect($path['courses'])->map(fn (string $seed) => $seeded->get($seed))->filter();
            // หลักสูตรที่แอดมินสร้างเพิ่มให้กลุ่มนี้โดยตรง
            $extra = $byId->where('audience', $key)->keys()->diff($ids);
            $steps = $ids->concat($extra)->map(fn ($id) => $byId->get($id))->filter()->values();
            if ($steps->isEmpty()) {
                continue;
            }

            $lessons = (int) $steps->sum('lesson_count');
            $done = (int) $steps->sum('completed_lessons');
            $out[$key] = [
                'key' => $key,
                'label' => $path['label'],
                'goal' => $path['goal'],
                'icon' => $path['icon'],
                'steps' => $steps->all(),
                'finished' => $steps->where('course_completed', true)->count(),
                'lessons' => $lessons,
                'seconds' => (int) $steps->sum('estimated_seconds'),
                'progress_pct' => $lessons > 0 ? (int) floor($done * 100 / $lessons) : 0,
                'next' => $steps->first(fn (array $c) => empty($c['course_completed']) && $c['lesson_count'] > 0),
            ];
        }

        return $out;
    }

    /**
     * เส้นทางที่เปิดให้ก่อนตามสิ่งที่ผู้ใช้ทำอยู่ (เปลี่ยนเองได้) — ร้าน e-commerce → ร้าน e-commerce, ร้านตลาดไทยพร้อม → ร้านตลาดไทยพร้อม, เป็นไรเดอร์ → ไรเดอร์, ที่เหลือ → ตามประเภทที่เลือกตอนสมัคร ไม่มี = นักธุรกิจ
     */
    public function suggest(User $user): string
    {
        if ($user->role === 'seller') {
            return ClassroomCourse::ROLE_SELLER;
        }
        if (FreshMarketSeller::query()->where('user_id', $user->id)->exists()) {
            return ClassroomCourse::AUDIENCE_MARKET;
        }
        if ($user->role === 'rider' || Rider::query()->where('user_id', $user->id)->exists()) {
            return ClassroomCourse::ROLE_RIDER;
        }
        $chosen = (string) ClassroomStart::query()->where('user_id', $user->id)->value('audience');

        return isset(self::PATHS[$chosen]) ? $chosen : ClassroomCourse::ROLE_PARTNER;
    }
}
