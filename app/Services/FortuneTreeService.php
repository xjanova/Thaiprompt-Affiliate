<?php

namespace App\Services;

use App\Models\FortuneCommission;
use App\Models\MlmMember;

/**
 * ผังสายงานดูดวงบนไทยพร้อม (หน้าสมาชิก + หลังบ้าน) — ที่เดียวที่ประกอบข้อมูลผัง
 *
 * เดินผังตาม unilevel_sponsor_id เพราะค่าแนะนำดูดวงจ่ายตามสายนี้ (FortuneCommissionService)
 * และจันทรา.online ก็วาดตามสายนี้ → คนที่เห็นในผัง = คนที่บิลของเขาปันมาถึงเราจริง
 * (original_sponsor_id = ผู้ชวนตอนสมัคร อาจต่างกันเมื่อล้นผังหรือถูกย้ายสาย)
 */
class FortuneTreeService
{
    /**
     * ดึงสมาชิกทีละชั้น และรวมค่าคอมมิชชั่นครั้งเดียว (ไม่ยิง query ต่อสมาชิก)
     *
     * @param  MlmMember  $root  สมาชิกตั้งต้น
     * @param  int  $maxDepth  ความลึกสูงสุด
     */
    public function build(MlmMember $root, int $maxDepth): array
    {
        $root->loadMissing('user.currentRank');

        $members = collect([$root->id => $root]);
        $childrenOf = [];
        $level = [$root->id];

        for ($depth = 0; $depth < $maxDepth && $level; $depth++) {
            $children = MlmMember::with('user.currentRank')
                ->whereIn('unilevel_sponsor_id', $level)
                ->whereNotIn('id', $members->keys()) // กันวงวนจากข้อมูลเสีย
                ->orderBy('created_at')
                ->get();

            foreach ($children as $child) {
                $members->put($child->id, $child);
                $childrenOf[$child->unilevel_sponsor_id][] = $child->id;
            }
            $level = $children->pluck('id')->all();
        }

        // เฉพาะรายได้จริง — ไม่รวมรายการที่ถูกยกเลิก/ดึงคืน
        $stats = FortuneCommission::earned()
            ->whereIn('user_id', $members->pluck('user_id')->filter()->unique())
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as total_count, COALESCE(SUM(amount), 0) as total_amount')
            ->get()
            ->keyBy('user_id');

        $node = function (int $id) use (&$node, $members, $childrenOf, $stats): array {
            $member = $members[$id];
            $stat = $stats->get($member->user_id);

            return [
                'id' => $member->id,
                'name' => $member->user?->name ?? 'Unknown',
                'code' => $member->member_code ?? '-',
                'avatar' => $member->user?->profile_picture_url,
                'status' => $member->status ?? 'active',
                'rank' => $member->user?->currentRank?->name ?? '-',
                'pv' => (float) ($member->total_pv ?? 0),
                'total_earnings' => (float) ($stat->total_amount ?? 0),
                'commission_count' => (int) ($stat->total_count ?? 0),
                'children' => array_map($node, $childrenOf[$id] ?? []),
            ];
        };

        return $node($root->id);
    }
}
