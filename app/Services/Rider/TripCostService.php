<?php

namespace App\Services\Rider;

use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\RiderTripCost;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * 🧮 ต้นทุนเที่ยววิ่งจาก GPS จริง (2026-12-28)
 *
 * ❗ คำนวณและแสดงผลอย่างเดียว — ไม่แตะค่าส่ง รายได้ กระเป๋าเงิน หรือการแบ่งเงินใด ๆ
 *
 * ส่วนเพิ่มที่แนะนำ (คิดเฉพาะเที่ยวที่ GPS ครบ และวิ่งอยู่ในเส้นทางที่ระบบคำนวณตลอดเที่ยว):
 *   ระยะ       = (ระยะ GPS ไม่เกินเส้นทางที่ยาวสุดในทางเลือก − ระยะที่คิดค่าส่งไว้) × บาท/กม. × ส่วนแบ่งไรเดอร์
 *   เชื้อเพลิง = ระยะ × ส่วนที่แพงกว่ามอเตอร์ไซค์ 125 ซีซี (ตามเครื่อง/ซีซี/เชื้อเพลิง)
 *   รถติด      = (นาทีที่ติด − นาทีที่ไม่คิด) × บาท/นาที
 * วิ่งออกนอกเส้นทาง → ส่วนเพิ่มเป็น 0 ทั้งเที่ยว แต่ค่าวิ่งเดิมได้ครบ (เจ้าของตัดสิน 2026-12-28)
 */
class TripCostService
{
    public const VERSION = 1;

    /** ระยะเกินไม่ถึงเท่านี้ (กม.) = ความคลาดเคลื่อนของ GPS ไม่คิดเพิ่ม */
    private const DISTANCE_SLACK_KM = 0.2;

    /** บริการเส้นทางล่ม → รอได้ถึงกี่ชั่วโมงก่อนบันทึกผลแบบไม่มีเส้นทาง */
    private const ROUTE_RETRY_HOURS = 2;

    /** งานเก่ากว่านี้ไม่คำนวณย้อนหลัง */
    private const LOOKBACK_DAYS = 2;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly TripRouteFinder $routes,
    ) {}

    /** งานที่ส่งถึงแล้วแต่ยังไม่มีผลคำนวณ */
    public function dueQuery(): Builder
    {
        return RiderJob::query()
            ->whereNotNull('rider_id')
            ->whereNotNull('picked_up_at')
            ->where('delivered_at', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->whereNotIn('status', ['cancelled', 'failed'])
            ->whereNotIn('id', RiderTripCost::query()->select('job_id'));
    }

    /** คำนวณงานที่ค้าง (คำสั่งรายนาที) → จำนวนที่บันทึก */
    public function calculateDue(int $limit = 50): int
    {
        if (! $this->config->boolSetting('rider.trip_cost_enabled')) {
            return 0;
        }

        $saved = 0;
        foreach ($this->dueQuery()->with('rider')->orderBy('delivered_at')->limit($limit)->get() as $job) {
            try {
                $saved += $this->calculate($job) ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning('TripCost: calculate failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            }
        }

        return $saved;
    }

    /**
     * คำนวณและบันทึก 1 งาน — null = ยังคำนวณไม่ได้ (รอบริการเส้นทางกลับมา)
     */
    public function calculate(RiderJob $job): ?RiderTripCost
    {
        $rider = $job->rider;
        if (! $rider || ! $job->picked_up_at || ! $job->delivered_at) {
            return null;
        }

        $spec = VehicleSpec::fromRider($rider);
        $from = [(float) $job->pickup_latitude, (float) $job->pickup_longitude];
        $to = [(float) $job->delivery_latitude, (float) $job->delivery_longitude];
        $hasPlaces = DeliveryFeeCalculator::isValidCoordinate(...$from) && DeliveryFeeCalculator::isValidCoordinate(...$to);

        $found = $hasPlaces ? $this->routes->find($spec['vehicle_type'], $from[0], $from[1], $to[0], $to[1]) : [];
        if ($found === null) {
            if ($job->delivered_at->gt(now()->subHours(self::ROUTE_RETRY_HOURS))) {
                return null;
            }
            $found = [];
        }

        // เส้นที่ใช้คิดค่าส่งตอนสร้างงานต้องนับว่าอยู่ในเส้นทางเสมอ
        $plannedKm = (float) $job->distance_km;
        $stored = TripRouteFinder::decode($job->route_polyline);
        if (count($stored) >= 2) {
            $found[] = ['km' => $plannedKm, 'points' => $stored];
        }

        $points = $this->points($job);
        $trip = TripGpsAnalyzer::analyze(
            $points->where('time', '>=', $job->picked_up_at->getTimestamp())->where('time', '<=', $job->delivered_at->getTimestamp())->values()->all(),
            $from,
            $to,
            array_column($found, 'points'),
            $this->config->floatSetting('rider.trip_route_tolerance_m'),
            $this->config->floatSetting('rider.trip_off_route_max_m'),
        );
        $approach = TripGpsAnalyzer::analyze(
            $points->where('time', '<', $job->picked_up_at->getTimestamp())->values()->all(),
            $from,
            $from,
            [],
            0,
            0,
        );

        if (! $hasPlaces && $trip['quality'] === RiderTripCost::QUALITY_GOOD) {
            $trip['quality'] = RiderTripCost::QUALITY_PARTIAL;
        }

        $extras = $this->extras($spec, $trip, $plannedKm, $found === [] ? 0.0 : (float) max(array_column($found, 'km')), $job);
        $quoted = round((float) $job->rider_earnings, 2);
        $perKm = VehicleRunningCost::perKm($spec, $this->config);

        return RiderTripCost::updateOrCreate(['job_id' => $job->id], [
            'rider_id' => $rider->id,
            'vehicle' => $spec + ['text' => trim(VehicleSpec::valueText('vehicle_type', $spec['vehicle_type']).' '.VehicleSpec::engineText($spec))],
            'quality' => $trip['quality'],
            'on_route' => $trip['on_route'],
            'points_count' => $trip['points'],
            'approach_km' => $approach['distance_km'],
            'gps_km' => $trip['distance_km'],
            'planned_km' => $plannedKm,
            'off_route_m' => $trip['off_route_m'],
            'duration_minutes' => round(max(0, $job->delivered_at->getTimestamp() - $job->picked_up_at->getTimestamp()) / 60, 1),
            'traffic_minutes' => round($trip['traffic_seconds'] / 60, 1),
            'fuel_cost' => round(($approach['distance_km'] + $trip['distance_km']) * (float) $perKm, 2),
            'distance_extra' => $extras['distance'],
            'fuel_extra' => $extras['fuel'],
            'traffic_extra' => $extras['traffic'],
            'extra_total' => $total = round(array_sum($extras), 2),
            'quoted_earnings' => $quoted,
            'suggested_earnings' => round($quoted + $total, 2),
            'rates' => [
                'cost_per_km' => $perKm === null ? null : round($perKm, 3),
                'traffic_rate' => $this->config->floatSetting('rider.trip_traffic_rate'),
                'traffic_free_minutes' => $this->config->floatSetting('rider.trip_traffic_free_minutes'),
            ],
            'version' => self::VERSION,
        ]);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $trip
     * @return array{distance: float, fuel: float, traffic: float}
     */
    private function extras(array $spec, array $trip, float $plannedKm, float $longestRouteKm, RiderJob $job): array
    {
        $none = ['distance' => 0.0, 'fuel' => 0.0, 'traffic' => 0.0];

        if ($trip['quality'] !== RiderTripCost::QUALITY_GOOD || $trip['on_route'] !== true) {
            return $none;
        }

        // วิ่งวนอยู่ในเส้นทางเดิมไม่ได้เพิ่ม: ระยะที่คิดไม่เกินเส้นทางที่ระบบคำนวณได้ยาวสุด
        $billedKm = max($plannedKm, min((float) $trip['distance_km'], $longestRouteKm));
        $overKm = $billedKm - $plannedKm;
        $total = (float) $job->total_fee;
        $share = $total > 0 ? min(1.0, (float) $job->rider_earnings / $total) : 0.0;

        $minutes = VehicleSpec::isMotor($spec['vehicle_type'] ?? null)
            ? max(0.0, $trip['traffic_seconds'] / 60 - $this->config->floatSetting('rider.trip_traffic_free_minutes'))
            : 0.0;

        return [
            'distance' => $overKm > self::DISTANCE_SLACK_KM ? round($overKm * $this->config->floatSetting('rider.per_km_fee') * $share, 2) : 0.0,
            'fuel' => round($billedKm * VehicleRunningCost::extraPerKm($spec, $this->config), 2),
            'traffic' => round($minutes * $this->config->floatSetting('rider.trip_traffic_rate'), 2),
        ];
    }

    /**
     * รอย GPS ของงานนี้ (เฉพาะของไรเดอร์คนที่ส่งสำเร็จ)
     *
     * @return Collection<int, array{lat: float, lng: float, accuracy: ?float, time: int}>
     */
    private function points(RiderJob $job): Collection
    {
        return RiderLocation::query()
            ->where('job_id', $job->id)
            ->where('rider_id', $job->rider_id)
            ->when($job->accepted_at, fn ($q) => $q->where('recorded_at', '>=', $job->accepted_at))
            ->where('recorded_at', '<=', $job->delivered_at)
            ->orderBy('recorded_at')
            ->limit(5000)
            ->toBase()
            ->get(['latitude', 'longitude', 'accuracy', 'recorded_at'])
            ->map(fn ($row) => [
                'lat' => (float) $row->latitude,
                'lng' => (float) $row->longitude,
                'accuracy' => $row->accuracy === null ? null : (float) $row->accuracy,
                'time' => \Illuminate\Support\Carbon::parse($row->recorded_at)->getTimestamp(),
            ]);
    }

    /**
     * ผลของงานสำหรับหน้ารายละเอียด — null = ปิดระบบ/ยังไม่ส่ง/ยังไม่คำนวณ (ไม่ทำให้หน้าพัง)
     *
     * @return array<string, mixed>|null
     */
    public function payloadFor(RiderJob $job): ?array
    {
        if (! $job->delivered_at) {
            return null;
        }

        try {
            return $this->config->boolSetting('rider.trip_cost_enabled')
                ? RiderTripCost::where('job_id', $job->id)->first()?->toPayload()
                : null;
        } catch (\Throwable $e) {
            Log::warning('TripCost: payload failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * สรุปย้อนหลังสำหรับแอดมินตัดสินใจก่อนเปิดจ่ายจริง
     *
     * @return array<string, float|int>
     */
    public function summary(int $days = 30): array
    {
        $row = RiderTripCost::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->toBase()
            ->selectRaw("COUNT(*) as trips, SUM(quality = 'good') as good_trips, SUM(on_route = 0) as off_route_trips, SUM(extra_total > 0) as extra_trips")
            ->selectRaw('COALESCE(SUM(quoted_earnings), 0) as quoted, COALESCE(SUM(suggested_earnings), 0) as suggested, COALESCE(SUM(extra_total), 0) as extra')
            ->selectRaw('COALESCE(SUM(distance_extra), 0) as distance_extra, COALESCE(SUM(fuel_extra), 0) as fuel_extra, COALESCE(SUM(traffic_extra), 0) as traffic_extra')
            ->first();

        $summary = ['days' => $days];
        foreach (['trips', 'good_trips', 'off_route_trips', 'extra_trips'] as $key) {
            $summary[$key] = (int) ($row->{$key} ?? 0);
        }
        foreach (['quoted', 'suggested', 'extra', 'distance_extra', 'fuel_extra', 'traffic_extra'] as $key) {
            $summary[$key] = round((float) ($row->{$key} ?? 0), 2);
        }

        return $summary;
    }
}
