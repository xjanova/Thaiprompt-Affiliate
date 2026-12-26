<?php

namespace App\Services;

use App\Models\User;

/**
 * ใครเห็นส่วนแบ่งก้อนไหนในหน้าจำลองรายได้/ปันผล (เจ้าของสั่ง 2026-12-26)
 *
 *  - สมาชิกทั่วไป: ไรเดอร์ · สายงานนักธุรกิจ · ค่าแนะนำ PV · ดูดวง (หน้าจำลองไม่แสดงส่วนของคีย์แมนและ CEO)
 *    ห้องเรียนและน้อง Eve ยังสอนเรื่องผู้จัดการเขตให้ทุกคน เพื่อให้นักธุรกิจเรียนรู้และก้าวขึ้นไป (เจ้าของสั่ง 2026-12-26) ห้ามซ่อนบทเรียน
 *  - คีย์แมน/ผู้จัดการเขตที่อนุมัติแล้ว: เห็นเพิ่มเฉพาะส่วนของผู้จัดการเขต
 *  - CEO และแอดมิน: เห็นทุกก้อน (แอดมินเห็นตัวเลขชุดนี้ที่หน้าแบ่ง GP อยู่แล้ว)
 *
 * ค่าที่ไม่มีสิทธิ์เห็นถูกตัดที่ server (IncomePlanRates::forAudience) ไม่ใช่แค่ซ่อนบนจอ
 */
class IncomePlanAudience
{
    public const MEMBER = 'member';

    public const KEYMAN = 'keyman';

    public const LEAD = 'lead';

    /** เรียงจากเห็นน้อยไปเห็นมาก */
    public const ALL = [self::MEMBER, self::KEYMAN, self::LEAD];

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneAppointmentService $appointments,
    ) {}

    /**
     * สิทธิ์จริงของผู้ใช้ — จองเขตเองโดยยังไม่ได้รับอนุมัติยังนับเป็นสมาชิกทั่วไป
     */
    public function of(?User $user): string
    {
        return match (true) {
            $user === null => self::MEMBER,
            $this->appointments->canManage($user), in_array($user->role, ['admin', 'super_admin'], true) => self::LEAD,
            $this->zones->isApproved($user) => self::KEYMAN,
            default => self::MEMBER,
        };
    }

    /**
     * มุมมองที่ขอดู — ดูแทนคนที่สิทธิ์ต่ำกว่าได้ ขอสูงกว่าสิทธิ์ตัวเองได้แค่สิทธิ์จริง
     */
    public function viewing(?User $user, mixed $requested): string
    {
        return in_array($requested, $this->choices($user), true) ? $requested : $this->of($user);
    }

    /**
     * มุมมองที่ผู้ใช้คนนี้เลือกดูได้
     *
     * @return array<int, string>
     */
    public function choices(?User $user): array
    {
        return array_slice(self::ALL, 0, (int) array_search($this->of($user), self::ALL, true) + 1);
    }
}
