<?php

namespace App\Services\Rider;

use App\Models\RiderJob;
use Illuminate\Support\Facades\Cache;

/**
 * 📊 (เจ้าของสั่ง 2026-12-27) อัตรานำส่งสำเร็จของไรเดอร์ ให้ร้านและลูกค้าเห็น — จากงานจริงเท่านั้น
 *
 * อัตรา = ส่งสำเร็จ ÷ (ส่งสำเร็จ + ส่งไม่สำเร็จที่แอดมินตัดสินว่าไม่อนุมัติ) ย้อนหลัง 6 เดือนปฏิทิน
 * - ส่งไม่สำเร็จที่อนุมัติแล้ว (เหตุจากลูกค้า/ร้าน/ระบบ) ไม่นับเป็นความผิดไรเดอร์
 * - ที่ยังรอตัดสิน ไม่อยู่ในอัตรา แต่บอกจำนวนไว้ตรงๆ
 * - ตัดสินแล้วไม่ถึง MIN_JOBS งาน → ไม่บอกเปอร์เซ็นต์ (งานเดียวพลาด = 0% ทำให้เข้าใจผิด)
 */
class RiderDeliveryStats
{
    public const MONTHS = 6;

    public const MIN_JOBS = 5;

    private const CACHE_MINUTES = 10;

    private const MONTH_NAMES = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    /**
     * @return array{rate: ?int, success: int, failed: int, pending: int, min_jobs: int, months: array<int, array{label: string, success: int, failed: int, rate: ?int}>}
     */
    public function for(int $riderId): array
    {
        return Cache::remember(self::cacheKey($riderId), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->compute($riderId));
    }

    public static function forget(?int $riderId): void
    {
        if ($riderId) {
            Cache::forget(self::cacheKey($riderId));
        }
    }

    private static function cacheKey(int $riderId): string
    {
        return 'rider_delivery_stats_v1_'.$riderId;
    }

    private function compute(int $riderId): array
    {
        $from = now()->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);

        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $from->copy()->addMonthsNoOverflow($i);
            $months[$month->format('Y-m')] = ['label' => self::MONTH_NAMES[$month->month], 'success' => 0, 'failed' => 0, 'rate' => null];
        }

        foreach (['completed' => 'completed_at', 'failed' => 'failed_at'] as $status => $column) {
            $rows = RiderJob::where('rider_id', $riderId)
                ->where('status', $status)
                ->where($column, '>=', $from)
                ->when($status === 'failed', fn ($q) => $q->where('failure_review_status', FailureReviewService::REJECTED))
                ->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as ym, COUNT(*) as total")
                ->groupBy('ym')
                ->pluck('total', 'ym');

            foreach ($rows as $ym => $total) {
                if (isset($months[$ym])) {
                    $months[$ym][$status === 'completed' ? 'success' : 'failed'] = (int) $total;
                }
            }
        }

        foreach ($months as &$month) {
            $month['rate'] = self::rate($month['success'], $month['failed']);
        }
        unset($month);

        $success = array_sum(array_column($months, 'success'));
        $failed = array_sum(array_column($months, 'failed'));

        return [
            'rate' => $success + $failed >= self::MIN_JOBS ? self::rate($success, $failed) : null,
            'success' => $success,
            'failed' => $failed,
            'pending' => RiderJob::where('rider_id', $riderId)
                ->where('status', 'failed')
                ->where('failed_at', '>=', $from)
                ->whereIn('failure_review_status', [FailureReviewService::PENDING, FailureReviewService::EVIDENCE_OK])
                ->count(),
            'min_jobs' => self::MIN_JOBS,
            'months' => array_values($months),
        ];
    }

    /** ปัดลง: พลาดแม้งานเดียวต้องไม่ขึ้น 100% */
    private static function rate(int $success, int $failed): ?int
    {
        $total = $success + $failed;

        return $total > 0 ? intdiv($success * 100, $total) : null;
    }
}
