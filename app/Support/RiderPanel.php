<?php

namespace App\Support;

use App\Models\Rider;
use App\Models\User;

/**
 * แผงไรเดอร์ (/rider) — พื้นที่ของไรเดอร์ที่แยกจากหน้าสมาชิก
 *
 * บอกว่าผู้ใช้อยู่ขั้นไหนของการเป็นไรเดอร์ ให้เมนูข้าง แถบล่างมือถือ และปุ่มสลับแดชบอร์ดใช้คำตอบเดียวกัน
 */
final class RiderPanel
{
    /** ยังไม่เคยสมัคร */
    public const STAGE_NONE = 'none';

    /** รอตรวจ / ถูกปฏิเสธ / ไม่ใช้งาน */
    public const STAGE_APPLYING = 'applying';

    /** อนุมัติแล้ว */
    public const STAGE_APPROVED = 'approved';

    /** ถูกระงับ (ยังดูงานและรายได้ย้อนหลังได้) */
    public const STAGE_SUSPENDED = 'suspended';

    private const CACHE_ATTRIBUTE = '_rider_panel';

    /**
     * ไรเดอร์ของผู้ใช้คนนี้ (ถามฐานข้อมูลครั้งเดียวต่อหนึ่งคำขอ)
     */
    public static function riderOf(?User $user): ?Rider
    {
        if (! $user) {
            return null;
        }

        $bag = request()->attributes;
        $cached = $bag->get(self::CACHE_ATTRIBUTE);

        if (! is_array($cached) || $cached['user_id'] !== (int) $user->id) {
            $cached = [
                'user_id' => (int) $user->id,
                'rider' => Rider::where('user_id', (int) $user->id)->first(),
            ];
            $bag->set(self::CACHE_ATTRIBUTE, $cached);
        }

        return $cached['rider'];
    }

    public static function stage(?User $user): string
    {
        $rider = self::riderOf($user);

        return match (true) {
            $rider === null => self::STAGE_NONE,
            $rider->status === 'approved' => self::STAGE_APPROVED,
            $rider->status === 'suspended' => self::STAGE_SUSPENDED,
            default => self::STAGE_APPLYING,
        };
    }

    /**
     * ปุ่มแถบล่างมือถือของแผงไรเดอร์ (รูปแบบเดียวกับ components/nova/member-tabbar)
     *
     * @return array<int, array{route: string, label: string, icon: string, match: array<int, string>, mid?: bool}>
     */
    public static function tabs(?User $user): array
    {
        $documents = ['route' => 'user.rider.documents', 'label' => 'เอกสาร', 'icon' => 'id', 'match' => ['user.rider.documents']];

        return match (self::stage($user)) {
            self::STAGE_NONE => [],
            self::STAGE_APPLYING => [
                ['route' => 'user.rider.status', 'label' => 'สถานะ', 'icon' => 'clock', 'match' => ['user.rider.status']],
                array_merge($documents, ['mid' => true]),
                ['route' => 'user.rider.register', 'label' => 'ใบสมัคร', 'icon' => 'send', 'match' => ['user.rider.register']],
            ],
            default => [
                ['route' => 'user.rider.dashboard', 'label' => 'แดชบอร์ด', 'icon' => 'grid', 'match' => ['user.rider.dashboard']],
                ['route' => 'user.rider.earnings', 'label' => 'รายได้', 'icon' => 'cash', 'match' => ['user.rider.earnings']],
                ['route' => 'user.rider.jobs', 'label' => 'งาน', 'icon' => 'scooter', 'mid' => true, 'match' => ['user.rider.jobs', 'user.rider.jobs.']],
                // บัตรใช้ได้เฉพาะตอนบัญชีอนุมัติอยู่
                self::stage($user) === self::STAGE_APPROVED
                    ? ['route' => 'user.rider.card', 'label' => 'บัตร', 'icon' => 'qr', 'match' => ['user.rider.card']]
                    : $documents,
                ['route' => 'user.rider.settings', 'label' => 'ตั้งค่า', 'icon' => 'gear', 'match' => ['user.rider.settings']],
            ],
        };
    }
}
