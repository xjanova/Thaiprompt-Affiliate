<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomStart;
use App\Models\User;
use App\Services\Eve\EveTrainingRule;
use App\Support\RiderPanel;
use App\Support\SignupIntent;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 🎓 การเข้าห้องเรียนเศรษฐีครั้งแรก (เจ้าของสั่ง 2026-12-28)
 *
 * - ยังไม่เคยเข้า → เมนูห้องเรียนมีลูกศรชี้ และน้อง Eve ล็อกโฟกัสพาเข้าเรียนก่อน ตามประเภทที่สมัครมา
 * - เข้าแล้ว 1 ครั้ง (เว็บหรือแอป) → ไม่บังคับอีก
 *
 * โฟกัสขึ้นเฉพาะหน้าแรกของแต่ละแผง (PAGES) ไม่ขึ้นหน้าจ่ายเงิน/ออเดอร์/แจ้งปัญหา และไม่ขึ้นระหว่างไรเดอร์กำลังส่งงาน
 * ห้องเรียนมีปัญหา = ไม่พาไปไหน หน้าเว็บต้องใช้ได้ตามปกติเสมอ
 */
class ClassroomFirstVisit
{
    public const TOUR_ENTER = 'learn.first';

    public const TOUR_COURSE = 'learn.first-course';

    /** หน้าที่น้อง Eve พาเข้าห้องเรียน → ประเภทที่หน้านั้นบอกเรา (null = ดูจากที่สมัครไว้) */
    private const PAGES = [
        'user.home' => null,
        'user.dashboard' => null,
        'user.seller-apply.index' => ClassroomCourse::ROLE_SELLER,
        'user.rider.register' => ClassroomCourse::ROLE_RIDER,
        'user.rider.status' => ClassroomCourse::ROLE_RIDER,
        'user.rider.dashboard' => ClassroomCourse::ROLE_RIDER,
        'seller.dashboard' => ClassroomCourse::ROLE_SELLER,
    ];

    private const INTENTS = [
        SignupIntent::USER => ClassroomCourse::ROLE_BUYER,
        SignupIntent::SHOP => ClassroomCourse::ROLE_SELLER,
        SignupIntent::RIDER => ClassroomCourse::ROLE_RIDER,
    ];

    private const REASONS = [
        ClassroomCourse::ROLE_BUYER => 'เตรียมบทเรียนสั่งซื้อของและสิทธิ์ของผู้ซื้อไว้ให้แล้ว',
        ClassroomCourse::ROLE_SELLER => 'เตรียมบทเรียนเปิดร้านและดูแลออเดอร์ไว้ให้แล้ว',
        ClassroomCourse::AUDIENCE_MARKET => 'เตรียมบทเรียนขายในตลาดไทยพร้อมไว้ให้แล้ว',
        ClassroomCourse::ROLE_RIDER => 'เตรียมบทเรียนรับงานและส่งของอย่างปลอดภัยไว้ให้แล้ว',
        ClassroomCourse::ROLE_PARTNER => 'เตรียมบทเรียนพื้นฐานและวิธีใช้เครื่องมือไว้ให้แล้ว',
    ];

    public function __construct(
        private readonly ClassroomPaths $paths,
        private readonly ClassroomInvite $invite,
        private readonly EveTrainingRule $training,
    ) {}

    /** ยังไม่เคยเข้าห้องเรียนใช่ไหม (ทีมงานหลังบ้านไม่ต้อง) */
    public function pending(?User $user): bool
    {
        if ($user === null || ! config('classroom.first_visit') || $user->hasRole(User::STAFF_ROLES)) {
            return false;
        }

        // เมนู ปุ่มบนแถบ และน้อง Eve ถามซ้ำในหน้าเดียวกัน → ถามฐานข้อมูลครั้งเดียว
        $bag = request()->attributes;
        $key = '_classroom_first_visit_'.$user->id;
        if (! $bag->has($key)) {
            try {
                $bag->set($key, ! ClassroomStart::query()->where('user_id', $user->id)->whereNotNull('entered_at')->exists());
            } catch (Throwable $e) {
                report($e);
                $bag->set($key, false);
            }
        }

        return (bool) $bag->get($key);
    }

    /** ไรเดอร์กำลังส่งงานอยู่ — ห้ามบังหน้าจอ */
    public function busy(User $user): bool
    {
        return RiderPanel::riderOf($user)?->availability === 'busy';
    }

    /** จำประเภทที่เลือกตอนสมัคร */
    public function rememberIntent(User $user, mixed $intent): void
    {
        $audience = self::INTENTS[SignupIntent::normalize($intent) ?? ''] ?? null;
        if ($audience !== null) {
            $this->rememberAudience($user, $audience);
        }
    }

    /**
     * บันทึกว่าเข้าห้องเรียนแล้ว
     *
     * @return bool true = ครั้งนี้เป็นครั้งแรก
     */
    public function enter(User $user): bool
    {
        if (! $this->pending($user)) {
            return false;
        }

        try {
            ClassroomStart::query()->insertOrIgnore(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $first = ClassroomStart::query()->where('user_id', $user->id)->whereNull('entered_at')->update(['entered_at' => now()]) > 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        request()->attributes->set('_classroom_first_visit_'.$user->id, false);

        return $first;
    }

    /**
     * คอร์สแรกของคนนี้ — คอร์สบังคับสอบของบทบาทมาก่อน แล้วจึงหลักสูตรแรกในเส้นทาง
     *
     * @return array{audience: string, label: string, known: bool, reason: string, course: string, course_id: int, url: string}|null
     */
    public function plan(User $user): ?array
    {
        try {
            $stored = ClassroomStart::query()->where('user_id', $user->id)->value('audience');
            $audience = $this->paths->suggest($user);
            $role = $audience === ClassroomCourse::AUDIENCE_MARKET ? ClassroomCourse::ROLE_SELLER : $audience;

            $required = in_array($role, EveTrainingRule::ROLES, true) ? $this->training->courseFor($user, $role) : null;
            $next = $required === null ? $this->invite->for($user, $audience) : null;
            $course = $required['title'] ?? $next['course'] ?? null;
            if ($course === null) {
                return null;
            }

            return [
                'audience' => $audience,
                'label' => (string) ClassroomPaths::label($audience),
                'known' => $stored !== null || $audience !== ClassroomCourse::ROLE_PARTNER,
                'reason' => self::REASONS[$audience],
                'course' => $course,
                'course_id' => (int) ($required['course_id'] ?? $next['course_id']),
                'url' => $required['url'] ?? $next['url'],
            ];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * บทนำทางของน้อง Eve ในหน้านี้ (โครงเดียวกับ EveTourCatalog · locked = ไม่มีปุ่มยกเลิก) — null = หน้านี้ไม่ต้องพา
     *
     * @return array<string, mixed>|null
     */
    public function tour(?User $user, ?string $route): ?array
    {
        if ($user === null || $route === null) {
            return null;
        }
        if ($route === 'user.classroom.index') {
            return request()->attributes->get('classroom.first') === true ? $this->courseTour($user) : null;
        }
        if (! array_key_exists($route, self::PAGES) || ! Route::has('user.classroom.index') || ! $this->pending($user)
            || $this->busy($user)) {
            return null;
        }

        // สมัครด้วย LINE/Google ไม่ได้ส่งประเภทมา แต่ถูกพามาหน้าสมัครร้าน/ไรเดอร์ → จำจากหน้านี้
        if (self::PAGES[$route] !== null) {
            $this->rememberAudience($user, self::PAGES[$route], false);
        }
        $plan = $this->plan($user);
        if ($plan === null) {
            return null;   // ไม่มีหลักสูตรเปิดอยู่ ไม่พาไปหน้าว่าง
        }

        return $this->wrap(self::TOUR_ENTER, [[
            'id' => 'enter',
            'title' => 'เข้าเรียนก่อนเริ่มใช้งานนะคะ',
            'body' => ($plan['known'] ? 'สำหรับ'.$plan['label'].' ' : '').'น้อง Eve '.$plan['reason']." เรียนฟรีค่ะ\nกดเมนู ห้องเรียนเศรษฐี ที่ลูกศรชี้อยู่ได้เลย",
            'target' => 'learn.nav.classroom',
            'action' => 'click',
            'navigates' => true,
        ]]);
    }

    /** @return array<string, mixed>|null */
    private function courseTour(User $user): ?array
    {
        $plan = $this->plan($user);
        if ($plan === null) {
            return null;
        }
        if ($plan['known']) {
            return $this->wrap(self::TOUR_COURSE, [[
                'id' => 'course',
                'title' => 'เริ่มที่คอร์สนี้ค่ะ',
                'body' => 'คอร์ส "'.$plan['course'].'" เหมาะกับ'.$plan['label']."ที่สุด\nกดปุ่มที่ลูกศรชี้อยู่เพื่อเปิดคอร์สได้เลยค่ะ",
                'target' => 'learn.first.start',
                'action' => 'click',
                'navigates' => true,
            ]]);
        }

        // ไม่รู้ว่าสมัครมาทำอะไร → ให้เลือกกลุ่มในขั้นต้นเองก่อน
        return $this->wrap(self::TOUR_COURSE, [
            [
                'id' => 'goal',
                'title' => 'อยากใช้งานแบบไหนคะ',
                'body' => "แตะกลุ่มของคุณในกรอบนี้ แล้วกด ถัดไป\nเปลี่ยนใจทีหลังได้เสมอค่ะ",
                'target' => 'learn.classroom.goals',
                'action' => 'select',
            ],
            [
                'id' => 'course',
                'title' => 'เริ่มที่คอร์สนี้ค่ะ',
                'body' => 'นี่คือหลักสูตรแรกที่ควรเรียนของกลุ่มนี้ กดตรงที่ลูกศรชี้อยู่เพื่อเปิดได้เลยค่ะ',
                'target' => 'learn.first.path',
                'action' => 'click',
                'navigates' => true,
            ],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<string, mixed>
     */
    private function wrap(string $id, array $steps): array
    {
        return [
            'id' => $id,
            'group' => 'learn',
            'group_label' => 'ช่วยเหลือและเรียนรู้',
            'title' => 'ห้องเรียนเศรษฐี',
            'summary' => '',
            'locked' => true,
            'steps' => array_map(fn (array $s) => $s + ['require' => false, 'navigates' => false, 'optional' => false], $steps),
        ];
    }

    private function rememberAudience(User $user, string $audience, bool $replace = true): void
    {
        try {
            ClassroomStart::query()->insertOrIgnore(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            ClassroomStart::query()->where('user_id', $user->id)
                ->when(! $replace, fn ($q) => $q->where(fn ($w) => $w->whereNull('audience')->orWhere('audience', ClassroomCourse::ROLE_BUYER)))
                ->update(['audience' => $audience]);
        } catch (Throwable $e) {
            report($e);   // จำไม่ได้ต้องไม่ทำให้สมัครสมาชิกล้ม
        }
    }
}
