<?php

namespace App\Services\Meeting;

use App\Models\User;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;

/**
 * ใครเปิดห้องประชุมได้: ผู้ดูแลระบบสูงสุด · CEO · ผู้จัดการเขตที่อนุมัติแล้ว (เจ้าของสั่ง 2026-12-30)
 *
 * แอดมินทั่วไปเปิดไม่ได้ · คนที่จองเขตไว้แต่ยังไม่ผ่านเกณฑ์ยังไม่นับเป็นผู้จัดการเขต (ZoneMapService::isApproved)
 */
class MeetingAccess
{
    public function __construct(
        private readonly GpSplitService $gpSplit,
        private readonly ZoneMapService $zones,
    ) {}

    public function canHost(?User $user): bool
    {
        if (! $user || $user->blocked_at) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        $config = $this->gpSplit->config();

        return (int) $user->id === $config['ceo_user_id'] || $this->zones->isApproved($user, $config['keymen_user_ids']);
    }
}
