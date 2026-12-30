<?php

namespace App\Http\Controllers\HotelAdmin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Services\Analytics\HotelAnalytics;
use App\Support\Analytics\Metric;
use App\Support\Analytics\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * รายงานรายได้และอัตราเข้าพักของโรงแรมที่ดูแลอยู่ (นิยามตัวเลขอยู่ที่ HotelAnalytics)
 */
class ReportController extends Controller
{
    /** ดูคืนข้างหน้ากี่คืน */
    private const AHEAD = 28;

    public function __construct(private readonly HotelAnalytics $analytics) {}

    public function revenue(Request $request)
    {
        $hotel = $this->hotel();
        $period = $this->period($request);
        $now = $this->analytics->money($hotel, $period);
        $before = $this->analytics->money($hotel, $period, true);
        $average = fn (array $sum) => $sum['bookings'] > 0 ? round($sum['net'] / $sum['bookings'], 2) : 0.0;

        return view('hotel-admin.reports.revenue', [
            'hotel' => $hotel, 'period' => $period, 'now' => $now,
            'metrics' => [
                Metric::make('เงินที่โรงแรมได้', $now['net'], $before['net'], 'baht', note: 'หลังหัก GP ภาษี และเงินคืน'),
                Metric::make('การจองที่จ่ายแล้ว', $now['bookings'], $before['bookings'], 'count'),
                Metric::make('เฉลี่ยต่อการจอง', $average($now), $average($before), 'baht'),
            ],
            'labels' => array_values($period->buckets()),
            'previousLabels' => array_values($period->buckets(true)),
            'series' => ['net' => ['label' => 'เงินที่โรงแรมได้', 'unit' => 'baht', 'now' => array_column($now['buckets'], 'net'), 'before' => array_column($before['buckets'], 'net')]],
        ]);
    }

    public function occupancy(Request $request)
    {
        $hotel = $this->hotel();
        $period = $this->period($request);
        $now = $this->analytics->nights($hotel, $period->from, $period->to);
        $before = $this->analytics->nights($hotel, $period->previousFrom, $period->previousTo);
        $average = fn (array $sum) => $sum['sold'] > 0 ? round($sum['value'] / $sum['sold'], 2) : 0.0;
        $perRoom = fn (array $sum) => $sum['rooms'] > 0 ? round($sum['value'] / ($sum['rooms'] * $sum['nights']), 2) : 0.0;

        return view('hotel-admin.reports.occupancy', [
            'hotel' => $hotel, 'period' => $period, 'now' => $now,
            'metrics' => [
                Metric::make('อัตราเข้าพัก', $now['rate'], $before['rate'], 'percent', note: 'ขายได้ '.number_format($now['sold']).' จาก '.number_format($now['rooms'] * $now['nights']).' ห้องต่อคืน'),
                Metric::make('ได้เฉลี่ยต่อคืนที่ขายได้', $average($now), $average($before), 'baht'),
                Metric::make('ได้เฉลี่ยต่อห้องที่มี', $perRoom($now), $perRoom($before), 'baht', note: 'รวมห้องที่ว่างด้วย'),
            ],
            'types' => $this->analytics->byRoomType($hotel, $now),
            'ahead' => $this->analytics->nights($hotel, today(), today()->addDays(self::AHEAD - 1)),
            'demand' => $this->analytics->demand($hotel, $period->from, $period->to),
        ]);
    }

    /** แบบห้องที่เปิดขาย พร้อมผลงาน 30 วันล่าสุด */
    public function rooms()
    {
        $hotel = $this->hotel();

        return view('hotel-admin.rooms.index', ['types' => $this->analytics->byRoomType($hotel, $this->analytics->nights($hotel, today()->subDays(29), today()))]);
    }

    /** ดาวน์โหลดรายได้และอัตราเข้าพักรายวันของช่วงที่เลือก (ตัวเลขชุดเดียวกับบนหน้า) */
    public function export(Request $request)
    {
        $hotel = $this->hotel();
        $period = $this->period($request);
        $now = $this->analytics->money($hotel, $period);
        $nights = $this->analytics->nights($hotel, $period->from, $period->to);
        $sold = [];
        foreach ($nights['days'] as $date => $rooms) {
            $key = $period->unit === 'month' ? substr($date, 0, 7) : $date;
            $sold[$key] = ($sold[$key] ?? 0) + $rooms;
        }

        return response()->streamDownload(function () use ($period, $now, $sold, $nights) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM ให้ Excel เปิดภาษาไทยได้ถูกต้อง
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, [$period->unit === 'month' ? 'เดือน' : 'วันที่', 'โรงแรมได้ (บาท)', 'ลูกค้าจ่าย (บาท)', 'การจองที่จ่ายแล้ว', 'ห้องที่มีคนพัก (ห้องต่อคืน)']);
            foreach ($now['buckets'] as $key => $sum) {
                fputcsv($file, [$key, $sum['net'], $sum['guest'], $sum['bookings'], $sold[$period->unit === 'hour' ? substr($key, 0, 10) : $key] ?? 0]);
            }
            fputcsv($file, ['รวม', $now['net'], $now['guest'], $now['bookings'], $nights['sold']]);
            fclose($file);
        }, "hotel-{$hotel->id}-{$period->from->toDateString()}-to-{$period->to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function hotel(): Hotel
    {
        return Hotel::findOrFail(Auth::user()->managed_hotel_id);
    }

    /** ลิงก์เดิมของสองรายงานนี้ใช้ date_from กับ date_to */
    private function period(Request $request): Period
    {
        if (! $request->query('period') && $request->query('date_from')) {
            $request->query->add(['start_date' => $request->query('date_from'), 'end_date' => $request->query('date_to')]);
        }

        return Period::fromRequest($request);
    }
}
