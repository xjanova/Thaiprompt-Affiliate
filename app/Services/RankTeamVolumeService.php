<?php

namespace App\Services;

use App\Models\MlmMember;
use App\Models\MlmPvTransaction;

/**
 * ยอดทีม (team_sales) สำหรับเงื่อนไขเลื่อนยศ — คำนวณสดจาก PV ของลูกทีมในผังผู้บริโภค
 *
 * เดิมอ่าน mlm_members.total_team_pv ซึ่งไม่มีโค้ดไหนเขียนแล้ว (ค่าค้าง/เป็น 0 ตลอด)
 *
 * นิยามตอนนี้ (เจ้าของระบบตัดสินใจเปลี่ยนได้):
 * - ลูกทีมตามสาย unilevel ลึก 5 ชั้น เท่ากับความลึกที่จ่ายคอม PV (ConsumerTreeReadService::MAX_LEVELS)
 * - PV สะสมทั้งหมด (ไม่จำกัดช่วงเวลา) เฉพาะแถวที่นับรักษายอด (ซื้อสินค้า/ดูดวง ยกเว้นออเดอร์ที่คืนเงิน)
 * - ไม่รวม PV ของตัวสมาชิกเอง
 */
class RankTeamVolumeService
{
    public function __construct(private ?ConsumerTreeReadService $tree = null)
    {
        $this->tree ??= new ConsumerTreeReadService;
    }

    /**
     * PV สะสมของลูกทีม 5 ชั้น
     */
    public function teamPv(MlmMember $member): float
    {
        $ids = collect($this->tree->downlineLevels($member, ConsumerTreeReadService::MAX_LEVELS))
            ->flatten()
            ->all();

        $total = 0.0;
        foreach (array_chunk($ids, ConsumerTreeReadService::CHUNK) as $chunk) {
            $total += (float) MlmPvTransaction::query()
                ->whereIn('mlm_member_id', $chunk)
                ->countsForRetention()
                ->sum('pv_amount');
        }

        return round($total, 2);
    }
}
