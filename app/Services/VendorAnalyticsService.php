<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\VendorAnalytics;
use App\Models\VendorStore;
use App\Models\VendorStoreVisit;
use Carbon\Carbon;

class VendorAnalyticsService
{
    /** ตัวเลขของ "วันนี้" เก่าเกินกี่นาทีจึงคำนวณใหม่ */
    private const TODAY_STALE_MINUTES = 5;

    /**
     * คำนวณและบันทึกสถิติของร้าน 1 วัน (เรียกซ้ำได้ — ทับแถวเดิมของวันนั้น)
     */
    public function recordDailyAnalytics(VendorStore $store, $date = null): VendorAnalytics
    {
        $date = Carbon::parse($date ?? now())->toDateString();
        $startOfDay = Carbon::parse($date)->startOfDay();
        $endOfDay = Carbon::parse($date)->endOfDay();

        // createOrFirst: เปิดหน้าพร้อมกันสองเครื่องไม่ชน unique (store_id, date)
        $analytics = VendorAnalytics::where('store_id', $store->id)->whereDate('date', $date)->first()
            ?? VendorAnalytics::createOrFirst(['store_id' => $store->id, 'date' => $date]);

        // การเข้าชม
        $visits = VendorStoreVisit::where('store_id', $store->id)
            ->whereBetween('visited_at', [$startOfDay, $endOfDay]);

        $analytics->page_views = (clone $visits)->count();
        $analytics->unique_visitors = (clone $visits)->distinct()->count('visitor_id');

        // ต่อ session: ดูกี่หน้า และอยู่นานเท่าไร (query เดียว — ตัวเลขวันนี้คำนวณใหม่ทุก 5 นาที)
        $sessions = (clone $visits)
            ->selectRaw('session_id, COUNT(*) as views, TIMESTAMPDIFF(SECOND, MIN(visited_at), MAX(visited_at)) as seconds')
            ->groupBy('session_id')
            ->toBase()
            ->get();
        $sessionCount = $sessions->count();
        $analytics->avg_session_duration = $sessionCount > 0 ? (int) round($sessions->sum('seconds') / $sessionCount) : 0;
        $analytics->bounce_rate = $sessionCount > 0
            ? round(($sessions->where('views', 1)->count() / $sessionCount) * 100, 2)
            : 0;

        // ยอดขาย
        $items = $this->paidItems($store, $startOfDay, $endOfDay);

        $analytics->total_sales = (clone $items)->sum('seller_earning');
        $analytics->gross_revenue = (clone $items)->sum('total');
        $analytics->commission_paid = (clone $items)->sum('commission_amount');
        $analytics->net_revenue = $analytics->gross_revenue - $analytics->commission_paid;
        $this->fillOrderCounts($analytics, $this->countOrders($store, $startOfDay, $endOfDay));

        // ตัวเลขเท่าเดิมก็ต้องขยับเวลา ไม่งั้นถูกมองว่าเก่าและคำนวณใหม่ทุกครั้งที่เปิดหน้า
        $analytics->updated_at = now();
        $analytics->save();

        return $analytics;
    }

    /**
     * จำนวนออเดอร์ของร้านในช่วงเวลา (นับออเดอร์ไม่ซ้ำ — ออเดอร์ที่มี 3 สินค้าคือ 1 ออเดอร์)
     */
    public function countOrders(VendorStore $store, Carbon $from, Carbon $to): int
    {
        return (int) $this->paidItems($store, $from, $to)->distinct()->count('order_id');
    }

    /**
     * จำนวนออเดอร์ของวันที่ผ่านไปแล้ว ที่ตรงกับยอดขายที่เก็บไว้ในแถว (null = ไม่มีชุดไหนตรง ห้ามแก้แถวนั้น)
     *
     * ยอดขายของแถวเก่าคิดไว้ตั้งแต่คืนนั้น คืนเงินทีหลังไม่ทำให้ลดลง → จำนวนออเดอร์ต้องนับออเดอร์ที่จ่ายในวันนั้น
     * ไม่ว่าต่อมาจะเกิดอะไรขึ้น · ถ้ายอดไม่ตรง (เช่น คืนเงินก่อนสถิติถูกบันทึก) ลองนับแบบออเดอร์ที่ยังจ่ายอยู่ตอนนี้
     */
    public function countPastOrders(VendorStore $store, Carbon $from, Carbon $to, VendorAnalytics $row): ?int
    {
        $paidThatDay = OrderItem::where('seller_id', $store->user_id)
            ->whereHas('order', fn ($q) => $q->where('paid_at', '<=', $to)
                // ออเดอร์เก่าที่ไม่ได้เก็บเวลาจ่าย
                ->orWhere(fn ($w) => $w->whereNull('paid_at')->whereIn('payment_status', ['paid', 'refunded'])))
            ->whereBetween('created_at', [$from, $to]);

        foreach ([$paidThatDay, $this->paidItems($store, $from, $to)] as $items) {
            if (abs((float) (clone $items)->sum('seller_earning') - (float) $row->total_sales) < 0.005) {
                return (int) (clone $items)->distinct()->count('order_id');
            }
        }

        return null;
    }

    /**
     * ใส่จำนวนออเดอร์และตัวเลขที่คิดจากจำนวนออเดอร์ (เฉลี่ยต่อออเดอร์ / อัตราซื้อ)
     */
    public function fillOrderCounts(VendorAnalytics $analytics, int $orders): VendorAnalytics
    {
        $visitors = (int) $analytics->unique_visitors;

        $analytics->orders_count = $orders;
        $analytics->avg_order_value = $orders > 0 ? round((float) $analytics->total_sales / $orders, 2) : 0;
        // คอลัมน์ decimal(5,2) — ซื้อซ้ำหลายออเดอร์จากคนเดียวอาจเกิน 100%
        $analytics->conversion_rate = $visitors > 0 ? min(999.99, round(($orders / $visitors) * 100, 2)) : 0;

        return $analytics;
    }

    /**
     * รายการสินค้าของร้านในออเดอร์ที่จ่ายเงินแล้ว
     *
     * @return \Illuminate\Database\Eloquent\Builder<OrderItem>
     */
    private function paidItems(VendorStore $store, Carbon $from, Carbon $to)
    {
        return OrderItem::where('seller_id', $store->user_id)
            ->whereHas('order', fn ($q) => $q->where('payment_status', 'paid'))
            ->whereBetween('created_at', [$from, $to]);
    }

    /**
     * Get analytics summary for a date range
     */
    public function getAnalyticsSummary(VendorStore $store, $startDate, $endDate): array
    {
        $analytics = VendorAnalytics::where('store_id', $store->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();

        return [
            'total_page_views' => $analytics->sum('page_views'),
            'total_unique_visitors' => $analytics->sum('unique_visitors'),
            'avg_bounce_rate' => round($analytics->avg('bounce_rate'), 2),
            'avg_session_duration' => round($analytics->avg('avg_session_duration')),
            'total_orders' => $analytics->sum('orders_count'),
            'total_revenue' => $analytics->sum('total_sales'),
            // เฉลี่ยต่อออเดอร์ทั้งช่วง (เดิมเอาค่าเฉลี่ยรายวันมาเฉลี่ยซ้ำ รวมวันที่ไม่มีออเดอร์)
            'avg_order_value' => $analytics->sum('orders_count') > 0
                ? round((float) $analytics->sum('total_sales') / $analytics->sum('orders_count'), 2)
                : 0,
            'avg_conversion_rate' => round($analytics->avg('conversion_rate'), 2),
            'total_commission_paid' => $analytics->sum('commission_paid'),
            'total_net_revenue' => $analytics->sum('net_revenue'),
        ];
    }

    /**
     * Get daily analytics chart data
     */
    public function getDailyChartData(VendorStore $store, $startDate, $endDate): array
    {
        $analytics = VendorAnalytics::where('store_id', $store->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        return [
            'dates' => $analytics->pluck('date')->map(fn ($d) => Carbon::parse($d)->format('M d'))->toArray(),
            'page_views' => $analytics->pluck('page_views')->toArray(),
            'unique_visitors' => $analytics->pluck('unique_visitors')->toArray(),
            'orders' => $analytics->pluck('orders_count')->toArray(),
            'revenue' => $analytics->pluck('total_sales')->map(fn ($v) => (float) $v)->toArray(),
        ];
    }

    /**
     * Get real-time stats (today)
     */
    public function getRealTimeStats(VendorStore $store): array
    {
        $today = now()->toDateString();

        $analytics = VendorAnalytics::where('store_id', $store->id)
            ->where('date', $today)
            ->first();

        // แถวของวันนี้ต้องคำนวณใหม่เป็นระยะ (งานตี 1 ประมวลผลเฉพาะเมื่อวาน — เดิมตัวเลขวันนี้ค้างตั้งแต่เปิดดูครั้งแรก)
        if (! $analytics || ! $analytics->updated_at || $analytics->updated_at->lt(now()->subMinutes(self::TODAY_STALE_MINUTES))) {
            $analytics = $this->recordDailyAnalytics($store, $today);
        }

        // Get live counts
        $currentVisitors = VendorStoreVisit::where('store_id', $store->id)
            ->where('visited_at', '>=', now()->subMinutes(5))
            ->distinct('visitor_id')
            ->count('visitor_id');

        return [
            'page_views_today' => $analytics->page_views,
            'unique_visitors_today' => $analytics->unique_visitors,
            'orders_today' => $analytics->orders_count,
            'revenue_today' => $analytics->total_sales,
            'current_active_visitors' => $currentVisitors,
        ];
    }
}
