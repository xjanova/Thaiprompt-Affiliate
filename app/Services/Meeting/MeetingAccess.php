<?php

namespace App\Services\Meeting;

use App\Models\User;
use App\Services\GpSplitService;

/**
 * ใครเปิดห้องประชุมได้: แอดมิน · CEO · คีย์แมน (เจ้าของสั่ง 2026-12-30)
 */
class MeetingAccess
{
    public function __construct(private readonly GpSplitService $gpSplit) {}

    public function canHost(?User $user): bool
    {
        if (! $user || $user->blocked_at) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->hasRole(['admin', 'super_admin'])) {
            return true;
        }

        $config = $this->gpSplit->config();
        $id = (int) $user->id;

        return $id === $config['ceo_user_id'] || in_array($id, $config['keymen_user_ids'], true);
    }
}
