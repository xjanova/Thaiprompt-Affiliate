<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\Analytics\EcommerceAnalytics;
use App\Services\Analytics\PlatformIncome;
use App\Services\Analytics\SalesBySource;
use App\Support\Analytics\Period;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin Mobile API: Analytics
 *
 * รวมตัวเลขสำหรับหน้า Analytics: revenue trend, user growth, top categories
 */
class AnalyticsController extends Controller
{
    /**
     * GET /api/admin/analytics/overview
     */
    public function overview(Request $request): JsonResponse
    {
        // today = วันนี้ · week = 7 วันล่าสุด · month = 30 วันล่าสุด — ทุกตัวเลขในคำตอบใช้ช่วงเดียวกัน
        $key = in_array($request->input('period'), ['today', 'week'], true) ? $request->input('period') : 'month';
        $period = Period::preset(['today' => 'today', 'week' => '7d', 'month' => '30d'][$key]);

        return response()->json([
            'success' => true,
            'data' => [
                'revenue_trend' => $this->getRevenueTrend($period),
                'user_growth' => $this->getUserGrowth($period),
                'top_metrics' => $this->getTopMetrics($period),
                'period' => $key,
            ],
        ]);
    }

    /**
     * รายได้ของแพลตฟอร์มรายวัน (นิยามเดียวกับหน้าภาพรวม ไม่ใช่ค่าคอมมิชชันที่จ่ายออก)
     */
    private function getRevenueTrend(Period $period): array
    {
        try {
            $dates = $this->dates($period);
            $buckets = app(PlatformIncome::class)->between($period->from, $period->to, fn (string $column) => "DATE_FORMAT({$column}, '%Y-%m-%d')", $dates)['buckets'];

            return array_map(fn ($date) => ['date' => $date, 'value' => $buckets[$date]['revenue']], $dates);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * ยอดสมาชิกใหม่รายวัน
     */
    private function getUserGrowth(Period $period): array
    {
        try {
            $joined = User::whereBetween('created_at', [$period->from, $period->to])->toBase()
                ->selectRaw('DATE(created_at) as date, COUNT(*) as total')->groupBy('date')->pluck('total', 'date');

            return array_map(fn ($date) => ['date' => $date, 'value' => (int) ($joined[$date] ?? 0)], $this->dates($period));
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** ออเดอร์ร้านค้าออนไลน์ · ค่าเฉลี่ยและจำนวนคนซื้อคิดจากออเดอร์ที่จ่ายแล้วเท่านั้น */
    private function getTopMetrics(Period $period): array
    {
        $metrics = ['orders_count' => 0, 'orders_revenue_thb' => 0.0, 'avg_order_value_thb' => 0.0, 'unique_buyers' => 0];

        try {
            $sales = app(SalesBySource::class)->source('shop', $period);

            return [
                'orders_count' => Order::whereBetween('created_at', [$period->from, $period->to])->count(),
                'orders_revenue_thb' => $sales['net'] ?? 0.0,
                'avg_order_value_thb' => ($sales['orders'] ?? 0) > 0 ? round($sales['net'] / $sales['orders'], 2) : 0.0,
                'unique_buyers' => app(EcommerceAnalytics::class)->customers($period)['all'],
            ];
        } catch (\Throwable $e) {
            report($e);

            return $metrics;
        }
    }

    /** @return array<int, string> ทุกวันในช่วง */
    private function dates(Period $period): array
    {
        return array_map(fn ($i) => $period->from->addDays($i)->toDateString(), range(0, $period->days() - 1));
    }
}
