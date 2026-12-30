<?php

namespace App\Http\Controllers\HotelAdmin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Services\Analytics\HotelAnalytics;
use App\Services\Analytics\HotelInsights;
use App\Support\Analytics\Metric;
use App\Support\Analytics\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(private readonly HotelAnalytics $analytics, private readonly HotelInsights $insights) {}

    /**
     * ภาพรวมของโรงแรมที่ดูแลอยู่
     */
    public function index(Request $request)
    {
        $hotel = Hotel::findOrFail(Auth::user()->managed_hotel_id);
        $period = Period::fromRequest($request);

        $now = $this->analytics->money($hotel, $period);
        $before = $this->analytics->money($hotel, $period, true);
        $nights = $this->analytics->nights($hotel, $period->from, $period->to);
        $nightsBefore = $this->analytics->nights($hotel, $period->previousFrom, $period->previousTo);
        $demand = $this->analytics->demand($hotel, $period->from, $period->to);
        $demandBefore = $this->analytics->demand($hotel, $period->previousFrom, $period->previousTo);
        $average = fn (array $sum) => $sum['sold'] > 0 ? round($sum['value'] / $sum['sold'], 2) : 0.0;

        return view('hotel-admin.dashboard', [
            'hotel' => $hotel,
            'period' => $period,
            'today' => $this->analytics->today($hotel),
            'metrics' => [
                Metric::make('เงินที่โรงแรมได้', $now['net'], $before['net'], 'baht', note: 'การจองที่จ่ายแล้ว หลังหัก GP และภาษี'),
                Metric::make('อัตราเข้าพัก', $nights['rate'], $nightsBefore['rate'], 'percent', note: $nights['rate'] === null ? 'ยังไม่ได้ใส่จำนวนห้อง' : 'ขายได้ '.number_format($nights['sold']).' จาก '.number_format($nights['rooms'] * $nights['nights']).' ห้องต่อคืน'),
                Metric::make('การจองใหม่', $demand['all'], $demandBefore['all'], 'count', note: 'ยกเลิก '.number_format($demand['cancelled']).' รายการ'),
                Metric::make('ได้เฉลี่ยต่อคืนที่ขายได้', $average($nights), $average($nightsBefore), 'baht', note: 'ต่อห้องต่อคืน'),
            ],
            'reviewStats' => $this->analytics->reviews($hotel),
            'insights' => $this->insights->build($hotel, $period, $now, $before),
            'labels' => array_values($period->buckets()),
            'previousLabels' => array_values($period->buckets(true)),
            'series' => [
                'net' => ['label' => 'เงินที่โรงแรมได้', 'unit' => 'baht', 'now' => array_column($now['buckets'], 'net'), 'before' => array_column($before['buckets'], 'net')],
                'bookings' => ['label' => 'การจองที่จ่ายแล้ว', 'unit' => 'count', 'now' => array_column($now['buckets'], 'bookings'), 'before' => array_column($before['buckets'], 'bookings')],
            ],
            'recentBookings' => $hotel->bookings()->with('roomType:id,name')->latest()->limit(6)->get(),
            'recentReviews' => $hotel->reviews()->latest()->limit(5)->get(),
        ]);
    }

    /**
     * Get hotel location data for map
     */
    public function getMapData()
    {
        $hotels = Hotel::where('id', Auth::user()->managed_hotel_id)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->select('id', 'name', 'address', 'latitude', 'longitude', 'rating', 'main_image')
            ->get();

        return response()->json([
            'success' => true,
            'hotels' => $hotels,
        ]);
    }
}
