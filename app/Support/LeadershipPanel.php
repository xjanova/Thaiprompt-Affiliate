<?php

namespace App\Support;

use App\Models\User;
use App\Models\ZoneClaim;
use App\Services\ZoneAppointmentService;
use App\Services\ZoneMapService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * แผง CEO (/user/ceo) และแผงผู้จัดการเขต (/user/zone-office) — แยกจากหน้าสมาชิกและแยกจากกัน (เจ้าของสั่ง 2027-01-01)
 *
 * บอกว่าใครเข้าแผงไหนได้ ให้เมนู แถบล่างมือถือ ปุ่มสลับแดชบอร์ด และ controller ใช้คำตอบเดียวกัน
 */
final class LeadershipPanel
{
    public const CEO = 'ceo';

    public const ZONE = 'zone';

    /** อนุมัติแล้ว = ใช้ได้ครบ */
    public const APPROVED = 'approved';

    /** ถือเขตอยู่แต่บริษัทยังไม่อนุมัติ = เห็นเขตและงานของตัวเอง แต่ยังเปิดห้องประชุมและรับส่วนแบ่งไม่ได้ */
    public const WAITING = 'waiting';

    private const SESSION = 'leadership_panel';

    private const SESSION_SUBJECT = 'leadership_zone_subject';

    /** หน้าเครื่องมือเดิมที่เปิดจากแผงแล้วเมนูของแผงต้องอยู่ต่อ (ชื่อเต็ม หรือขึ้นต้นด้วย ถ้าลงท้ายจุด) */
    private const SHARED = [
        'meeting.', 'user.zone-map.', 'user.zone-appointments.',
        'user.mlm.management', 'user.mlm.genealogy', 'user.mlm.team', 'user.mlm.dividend-simulator', 'user.marketing.library.',
    ];

    /** CEO ตามค่าตั้งแบ่ง GP หรือผู้ดูแลระบบสูงสุด (กติกาเดียวกับหน้ารายงานเขต) */
    public static function isCeo(?User $user): bool
    {
        return $user !== null && self::remember('ceo', $user, fn () => app(ZoneAppointmentService::class)->canManage($user));
    }

    /** ขั้นของผู้จัดการเขต: approved · waiting · null = ไม่เกี่ยว */
    public static function zoneStage(?User $user): ?string
    {
        return $user === null ? null : self::remember('zone', $user, function () use ($user) {
            $zones = app(ZoneMapService::class);

            return match (true) {
                $zones->isApproved($user) => self::APPROVED,
                ZoneClaim::query()->where('user_id', $user->id)->exists() && $zones->canManage($user) => self::WAITING,
                default => null,
            };
        });
    }

    public static function allows(string $area, ?User $user): bool
    {
        return $area === self::CEO ? self::isCeo($user) : self::canOpenZone($user);
    }

    /** แผงผู้จัดการเขต: ผู้จัดการเขตเอง หรือผู้ดูแลระบบสูงสุด (เห็นทุกแดชบอร์ด — เจ้าของสั่ง 2027-01-01) */
    public static function canOpenZone(?User $user): bool
    {
        return $user !== null && ($user->isSuperAdmin() || self::zoneStage($user) !== null);
    }

    /**
     * แผงเขตที่กำลังเปิดเป็นของใคร: คนทั่วไป = ตัวเองเสมอ
     * ผู้ดูแลระบบสูงสุด = คนที่เลือกด้วย ?manager= (จำไว้ตอนเปลี่ยนหน้า) ไม่ได้เลือก = เขตของตัวเอง ไม่มีก็คนแรกในทีม
     *
     * @param  array<int, int>  $ids  ไอดีที่เลือกดูได้
     */
    public static function zoneSubject(Request $request, array $ids): User
    {
        $viewer = $request->user();
        if (! $viewer->isSuperAdmin()) {
            return $viewer;
        }

        $asked = $request->integer('manager');
        if (in_array($asked, $ids, true)) {
            $request->session()->put(self::SESSION_SUBJECT, $asked);
        }
        $id = (int) $request->session()->get(self::SESSION_SUBJECT);
        if (! in_array($id, $ids, true)) {
            $id = self::zoneStage($viewer) !== null ? (int) $viewer->id : ($ids[0] ?? 0);
        }

        return $id === (int) $viewer->id ? $viewer : (User::query()->find($id) ?? $viewer);
    }

    /**
     * หน้าเครื่องมือร่วม (ห้องประชุม แผนที่ รายงาน ผัง) ใช้เมนูของแผงที่เพิ่งเดินมา
     * ออกไปหน้าสมาชิกหน้าอื่นแล้ว = กลับไปใช้เมนูสมาชิก
     */
    public static function areaFor(string $area, ?string $routeName, ?User $user): string
    {
        $request = request();
        if (! $request->hasSession()) {
            return $area;
        }

        if (in_array($area, [self::CEO, self::ZONE], true)) {
            $request->session()->put(self::SESSION, $area);

            return $area;
        }
        $from = $request->session()->get(self::SESSION);
        if ($from === null) {
            return $area;
        }

        $shared = collect(self::SHARED)->contains(fn ($s) => str_ends_with($s, '.') ? Str::startsWith((string) $routeName, $s) : $routeName === $s);
        if ($area === 'user' && $shared && self::allows($from, $user)) {
            return $from;
        }
        $request->session()->forget(self::SESSION);

        return $area;
    }

    /**
     * ปุ่มแถบล่างมือถือ (รูปแบบเดียวกับ components/nova/member-tabbar)
     *
     * @return array<int, array{route: string, label: string, icon: string, match: array<int, string>, mid?: bool}>
     */
    public static function tabs(string $area, ?User $user): array
    {
        if ($area === self::CEO) {
            return [
                ['route' => 'user.ceo.dashboard', 'label' => 'ภาพรวม', 'icon' => 'grid', 'match' => ['user.ceo.dashboard']],
                ['route' => 'user.ceo.team', 'label' => 'ทีมเขต', 'icon' => 'users', 'match' => ['user.ceo.team', 'user.ceo.team.show']],
                ['route' => 'meeting.index', 'label' => 'ประชุม', 'icon' => 'camera', 'mid' => true, 'match' => ['meeting.']],
                ['route' => 'user.ceo.tasks', 'label' => 'งาน', 'icon' => 'check', 'match' => ['user.ceo.tasks']],
                ['route' => 'user.ceo.org', 'label' => 'ผัง', 'icon' => 'crown', 'match' => ['user.ceo.org']],
            ];
        }

        $approved = self::zoneStage($user) === self::APPROVED || $user?->isSuperAdmin();

        return [
            ['route' => 'user.zone-office.dashboard', 'label' => 'ภาพรวม', 'icon' => 'grid', 'match' => ['user.zone-office.dashboard']],
            ['route' => 'user.zone-office.zones', 'label' => 'เขต', 'icon' => 'pin', 'match' => ['user.zone-office.zones']],
            $approved
                ? ['route' => 'meeting.index', 'label' => 'ประชุม', 'icon' => 'camera', 'mid' => true, 'match' => ['meeting.']]
                : ['route' => 'user.zone-map.qualification', 'label' => 'คุณสมบัติ', 'icon' => 'award', 'mid' => true, 'match' => ['user.zone-map.qualification']],
            ['route' => 'user.zone-office.shops', 'label' => 'ร้านค้า', 'icon' => 'store', 'match' => ['user.zone-office.shops']],
            ['route' => 'user.zone-office.tasks', 'label' => 'งาน', 'icon' => 'check', 'match' => ['user.zone-office.tasks']],
        ];
    }

    /** ตอบครั้งเดียวต่อหนึ่งคำขอ (เมนู แถบบน แถบล่าง และ controller ถามซ้ำกัน) */
    private static function remember(string $key, User $user, \Closure $answer): mixed
    {
        $bag = request()->attributes;
        $key = '_leadership_'.$key.'_'.$user->id;
        if (! $bag->has($key)) {
            $bag->set($key, $answer());
        }

        return $bag->get($key);
    }
}
