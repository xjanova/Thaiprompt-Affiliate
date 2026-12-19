<?php

namespace App\Services\Moderation;

use App\Models\PartyBan;
use App\Models\PartyReport;

/**
 * คะแนนความน่าไว้ใจของฝ่ายหนึ่ง (user_id + role) จากรายงานข้ามฝ่าย
 *
 * วิธีคิดคะแนน (0-100 เริ่มที่ 100):
 *   - upheld (แอดมินยืนยัน)     → หักเต็ม penalty_points
 *   - open (ยังไม่ตัดสิน)        → หักครึ่งเดียว (ปัดขึ้น) และรวมกันหักได้ไม่เกิน OPEN_DEDUCTION_CAP
 *                                   (กันกลั่นแกล้งรุมรายงานก่อนแอดมินตรวจ)
 *   - dismissed / voided         → ไม่หัก (voided = แอดมิน "ปลดคะแนน")
 *   - ต่ำสุด 0
 * ระดับ: ≥ 80 good (น่าไว้ใจ) · 50-79 watch (ควรระวัง) · < 50 risk (เสี่ยงสูง)
 *        ถูกแบนบทบาทนี้อยู่ = risk เสมอ
 * reports_total / by_category นับเฉพาะรายงานที่ยังนับคะแนน (open + upheld)
 *
 * ไม่เปิดเผยผู้รายงานหรือรายละเอียด — ให้เห็นแค่ "โดนเรื่องอะไร กี่ครั้ง"
 */
class PartyReputationService
{
    public const START_SCORE = 100;

    /** สัดส่วนการหักของรายงานที่ยังไม่ตัดสิน */
    public const OPEN_WEIGHT = 0.5;

    /** หักจากรายงานที่ยังไม่ตัดสินรวมกันได้ไม่เกิน */
    public const OPEN_DEDUCTION_CAP = 30;

    public const LEVEL_GOOD_MIN = 80;

    public const LEVEL_WATCH_MIN = 50;

    /**
     * สรุปคะแนนของฝ่ายเดียว
     *
     * @return array{score: int, reports_total: int, by_category: array<string, int>, level: string, label_th: string, upheld_total: int, open_total: int, banned: bool}
     */
    public function summaryFor(int $userId, string $role): array
    {
        return $this->summariesFor([$userId], $role)[$userId] ?? $this->build([], false);
    }

    /**
     * สรุปคะแนนหลายคนในบทบาทเดียว (2 query รวม ไม่มี N+1)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{score: int, reports_total: int, by_category: array<string, int>, level: string, label_th: string, upheld_total: int, open_total: int, banned: bool}>
     */
    public function summariesFor(array $userIds, string $role): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn ($id) => $id > 0)));
        if ($userIds === [] || ! PartyCatalog::isRole($role)) {
            return [];
        }

        $rows = PartyReport::query()
            ->selectRaw('target_user_id, status, category, COUNT(*) as cnt, COALESCE(SUM(penalty_points), 0) as pts')
            ->whereIn('target_user_id', $userIds)
            ->where('target_role', $role)
            ->whereIn('status', PartyCatalog::COUNTED_STATUSES)
            ->groupBy('target_user_id', 'status', 'category')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->target_user_id][] = [
                'status' => (string) $row->status,
                'category' => (string) $row->category,
                'cnt' => (int) $row->cnt,
                'pts' => (int) $row->pts,
            ];
        }

        $banned = array_flip(
            PartyBan::active()->where('role', $role)->whereIn('user_id', $userIds)->pluck('user_id')->map(fn ($id) => (int) $id)->all()
        );

        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = $this->build($grouped[$id] ?? [], isset($banned[$id]), $role);
        }

        return $out;
    }

    /**
     * ประกอบผลจากแถวสรุป
     *
     * @param  array<int, array{status: string, category: string, cnt: int, pts: int}>  $rows
     */
    private function build(array $rows, bool $banned, string $role = PartyCatalog::ROLE_BUYER): array
    {
        $upheldPoints = 0;
        $openDeduction = 0;
        $upheldTotal = 0;
        $openTotal = 0;
        $byCategory = [];

        foreach ($rows as $row) {
            if ($row['status'] === PartyCatalog::STATUS_UPHELD) {
                $upheldPoints += $row['pts'];
                $upheldTotal += $row['cnt'];
            } else {
                $openDeduction += (int) ceil($row['pts'] * self::OPEN_WEIGHT);
                $openTotal += $row['cnt'];
            }

            $label = PartyCatalog::categoryLabel($role, $row['category']);
            $byCategory[$label] = ($byCategory[$label] ?? 0) + $row['cnt'];
        }

        arsort($byCategory);

        $score = self::START_SCORE - $upheldPoints - min($openDeduction, self::OPEN_DEDUCTION_CAP);
        $score = max(0, min(self::START_SCORE, $score));

        if ($banned) {
            $level = 'risk';
            $label = 'ถูกระงับโดยแอดมิน';
        } elseif ($score >= self::LEVEL_GOOD_MIN) {
            $level = 'good';
            $label = 'น่าไว้ใจ';
        } elseif ($score >= self::LEVEL_WATCH_MIN) {
            $level = 'watch';
            $label = 'ควรระวัง';
        } else {
            $level = 'risk';
            $label = 'เสี่ยงสูง';
        }

        return [
            'score' => $score,
            'reports_total' => $upheldTotal + $openTotal,
            'by_category' => $byCategory,
            'level' => $level,
            'label_th' => $label,
            'upheld_total' => $upheldTotal,
            'open_total' => $openTotal,
            'banned' => $banned,
        ];
    }
}
