<?php

namespace App\Services\AdminApp\LiveOps;

use App\Models\DeliveryHandover;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Services\DeliveryFeeCalculator;
use App\Services\Routing\Polyline;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * 🔎 รายละเอียดของศูนย์ปฏิบัติการสด — งาน 1 งาน (GET live-ops/jobs/{id}) และไรเดอร์ 1 คน (GET live-ops/riders/{id})
 *
 * สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ 10 · อ่านอย่างเดียว · แอดมินเห็นพิกัดจริง
 * เส้นทางย้อนหลังอ่านเฉพาะช่วงที่ยังอยู่ในนโยบายเก็บข้อมูล (rider.location_retention_days) และย่อเหลือ ≤ trail_max_points จุด
 */
class LiveOpsDetail
{
    /** สถานะการส่งมอบ → ข้อความไทย */
    private const HANDOVER_LABELS = [
        DeliveryHandover::STATUS_WAITING => 'รอส่งมอบ',
        DeliveryHandover::STATUS_RIDER_CONFIRMED => 'ไรเดอร์สแกนแล้ว รอผู้ซื้อยืนยัน',
        DeliveryHandover::STATUS_BUYER_CONFIRMED => 'ผู้ซื้อยืนยันแล้ว รอไรเดอร์สแกน',
        DeliveryHandover::STATUS_COMPLETED => 'ส่งมอบสำเร็จ',
        DeliveryHandover::STATUS_FALLBACK_WAITING => 'ถ่ายรูปรอบแรกแล้ว กำลังรอผู้ซื้อ',
        DeliveryHandover::STATUS_FALLBACK_PENDING_RELEASE => 'วางของแล้ว รอปลดเงินอัตโนมัติ',
        DeliveryHandover::STATUS_DISPUTED => 'ผู้ซื้อร้องเรียน รอแอดมินตัดสิน',
        DeliveryHandover::STATUS_RELEASED => 'ปล่อยเงินแล้ว',
        DeliveryHandover::STATUS_REFUNDED => 'คืนเงินผู้ซื้อแล้ว',
    ];

    /** ผลข้อเสนองาน → ข้อความไทย */
    private const ATTEMPT_LABELS = [
        'pending' => 'รอตอบ',
        'accepted' => 'รับงาน',
        'rejected' => 'ปฏิเสธ',
        'expired' => 'หมดเวลา',
        'released' => 'คืนงาน',
    ];

    public function __construct(private readonly LiveOpsSnapshot $snapshot) {}

    // ────────────────────────────────────────────────────────────
    // งาน
    // ────────────────────────────────────────────────────────────

    /**
     * รายละเอียดงาน 1 งาน — ไม่พบ = null (รวมงานที่ถูกลบแบบ soft delete ด้วย)
     *
     * @return array<string, mixed>|null
     */
    public function job(int $id): ?array
    {
        $job = RiderJob::withTrashed()->with(['rider', 'handover'])->find($id);
        if (! $job) {
            return null;
        }

        $now = now();
        $cfg = LiveOpsSnapshot::config();

        $riderPayload = null;
        if ($job->rider) {
            $telemetry = $this->snapshot->latestTelemetry([(int) $job->rider->id], $now)[(int) $job->rider->id] ?? null;
            $riderPayload = $this->snapshot->riderPayload(
                $job->rider,
                $telemetry,
                RiderJob::isActiveStatus((string) $job->status) ? (int) $job->id : null,
                $now,
                $cfg,
            );
        }

        $storeKey = $this->snapshot->storeKeysFor(collect([$job]))[(int) $job->id] ?? null;
        $job->setAttribute('has_route', ! empty($job->route_polyline));
        $recent = $job->isTerminal();
        $summary = $this->snapshot->jobPayload($job, $storeKey, null, $riderPayload, $recent, $now, $cfg);

        [$routePolyline, $routePoints] = $this->route($job);

        $pickup = LiveOpsGeo::point($job->pickup_latitude, $job->pickup_longitude);
        $drop = LiveOpsGeo::point($job->delivery_latitude, $job->delivery_longitude);
        $legs = LiveOpsSnapshot::legs(
            (string) $job->status,
            $riderPayload,
            $pickup,
            $drop,
            $job->distance_km !== null ? (float) $job->distance_km : null,
            $routePoints,
            $cfg,
        );
        $legs['route_km'] = $routePoints ? round(LiveOpsGeo::pathKm($routePoints), 2) : null;

        return [
            // งานในรูปเดียวกับ snapshot.jobs[] (พิกัดใช้ไม่ได้ = null — หน้ารายละเอียดยังเปิดได้)
            'job' => $summary,
            'detail' => $job->toApiDetail(null),
            'route_polyline' => $routePolyline,
            'route_precision' => 6,
            'trail' => $this->jobTrail($job, $cfg),
            'legs' => $legs,
            'handover' => $this->handoverDetail($job),
            'dispatch_attempts' => $this->dispatchAttempts($job),
            // ── เพิ่มเติม ──
            'rider' => $riderPayload,
            'steps' => $this->steps($job),
            'consent' => [
                'rider_location' => $job->rider?->share_location_consent_at !== null,
                'customer_share_location' => (bool) $job->customer_share_location,
            ],
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /**
     * เส้นทางจริงของงาน → [polyline เดิม (precision 6) | null, จุด [[lat, lng], ...] | null]
     *
     * ถอดไม่ได้ (สตริงเสีย) = ไม่มีเส้นทาง — ไม่ทำให้ทั้งคำขอล้ม
     *
     * @return array{0: ?string, 1: ?array<int, array{0: float, 1: float}>}
     */
    private function route(RiderJob $job): array
    {
        $encoded = is_string($job->route_polyline) && $job->route_polyline !== '' ? $job->route_polyline : null;
        if ($encoded === null) {
            return [null, null];
        }

        try {
            $points = array_values(array_filter(
                Polyline::decode($encoded, 6),
                fn ($p) => LiveOpsGeo::valid($p[0], $p[1]),
            ));
        } catch (\InvalidArgumentException) {
            return [null, null];
        }

        return [$encoded, count($points) >= 2 ? $points : null];
    }

    /**
     * เส้นทาง GPS ของไรเดอร์ระหว่างงานนี้ (ย่อเหลือ ≤ trail_max_points จุด เก็บจุดแรก/สุดท้าย)
     *
     * @param  array<string, mixed>  $cfg
     * @return array<int, array{lat: float, lng: float, at: ?string, speed_kmh: ?float}>
     */
    private function jobTrail(RiderJob $job, array $cfg): array
    {
        $rows = RiderLocation::query()
            ->where('job_id', $job->id)
            ->where('recorded_at', '>=', $this->retentionCutoff())
            ->orderBy('recorded_at')
            ->limit(20000)
            ->get(['latitude', 'longitude', 'speed', 'recorded_at']);

        return $this->trailPoints($rows->all());
    }

    /**
     * แปลงแถว rider_locations เป็นจุดเส้นทาง (ตัดพิกัดใช้ไม่ได้ + ย่อจุด)
     *
     * @param  array<int, RiderLocation>  $rows
     * @return array<int, array{lat: float, lng: float, at: ?string, speed_kmh: ?float}>
     */
    private function trailPoints(array $rows): array
    {
        $points = [];
        foreach ($rows as $row) {
            if (! LiveOpsGeo::valid($row->latitude, $row->longitude)) {
                continue;
            }
            $points[] = [
                'lat' => round((float) $row->latitude, 7),
                'lng' => round((float) $row->longitude, 7),
                'at' => LiveOpsGeo::iso($row->recorded_at),
                'speed_kmh' => $row->speed !== null ? round((float) $row->speed, 1) : null,
            ];
        }

        return LiveOpsGeo::downsample($points, max(2, (int) config('live_ops.trail_max_points', 500)));
    }

    /**
     * ไม่อ่านตำแหน่งเก่ากว่านโยบายเก็บข้อมูล (ปกติถูกลบทุกวันอยู่แล้ว — กันไว้อีกชั้นเผื่อคำสั่งลบไม่ได้รัน)
     */
    private function retentionCutoff(): CarbonInterface
    {
        try {
            $days = app(DeliveryFeeCalculator::class)->intSetting('rider.location_retention_days');
        } catch (\Throwable) {
            $days = (int) (DeliveryFeeCalculator::DEFAULTS['rider.location_retention_days'] ?? 30);
        }

        return now()->subDays(max(1, $days));
    }

    /**
     * การส่งมอบแบบเต็มสำหรับแอดมิน (ไม่มี secret / code_hash · รูปบอกแค่ว่ามีหรือไม่ — ไฟล์อยู่ private disk)
     *
     * @return array<string, mixed>|null
     */
    private function handoverDetail(RiderJob $job): ?array
    {
        if (! $job->handover_required) {
            return null;
        }

        $h = $job->loadedHandover();
        $status = (string) ($h?->status ?? DeliveryHandover::STATUS_WAITING);

        return [
            'required' => true,
            'status' => $status,
            'status_label' => self::HANDOVER_LABELS[$status] ?? $status,
            'method' => $h?->method,
            'rider_confirmed_at' => LiveOpsGeo::iso($h?->rider_confirmed_at),
            'rider_confirm_distance_m' => $h?->rider_confirm_distance_m,
            'buyer_confirmed_at' => LiveOpsGeo::iso($h?->buyer_confirmed_at),
            'arrival_photo_at' => LiveOpsGeo::iso($h?->arrival_photo_at),
            'arrival_distance_m' => $h?->arrival_distance_m,
            'has_arrival_photo' => ! empty($h?->arrival_photo_path),
            'wait_until' => LiveOpsGeo::iso($h?->wait_until),
            'waited_photo_at' => LiveOpsGeo::iso($h?->waited_photo_at),
            'has_waited_photo' => ! empty($h?->waited_photo_path),
            'auto_release_at' => LiveOpsGeo::iso($h?->auto_release_at),
            'disputed_at' => LiveOpsGeo::iso($h?->disputed_at),
            'dispute_reason' => $h?->dispute_reason,
            'resolved_at' => LiveOpsGeo::iso($h?->resolved_at),
            'resolution' => $h?->resolution,
            'completed_at' => LiveOpsGeo::iso($h?->completed_at),
            'is_final' => $h?->isFinal() ?? false,
        ];
    }

    /**
     * ประวัติการเสนองาน (dispatch_attempts) พร้อมชื่อไรเดอร์ — 1 คำสั่งดึงชื่อทั้งหมด
     *
     * @return array<int, array<string, mixed>>
     */
    private function dispatchAttempts(RiderJob $job): array
    {
        $attempts = array_slice(array_values(array_filter((array) ($job->dispatch_attempts ?? []), 'is_array')), -50);
        if ($attempts === []) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map(fn ($a) => (int) ($a['rider_id'] ?? 0), $attempts))));
        $names = $ids === [] ? [] : Rider::withTrashed()->whereIn('id', $ids)->pluck('full_name', 'id')->all();

        return array_map(function (array $a) use ($names) {
            $riderId = isset($a['rider_id']) ? (int) $a['rider_id'] : null;
            $status = isset($a['status']) ? (string) $a['status'] : null;
            $sent = $this->parseTime($a['sent_at'] ?? null);
            $responded = $this->parseTime($a['responded_at'] ?? null);

            return [
                'rider_id' => $riderId,
                'rider_name' => $riderId !== null ? ($names[$riderId] ?? null) : null,
                'sent_at' => LiveOpsGeo::iso($sent),
                'status' => $status,
                // ── เพิ่มเติม ──
                'status_label' => $status !== null ? (self::ATTEMPT_LABELS[$status] ?? $status) : null,
                'responded_at' => LiveOpsGeo::iso($responded),
                'response_seconds' => LiveOpsGeo::seconds($sent, $responded),
            ];
        }, $attempts);
    }

    /**
     * ขั้นตอนงานตามลำดับเวลา พร้อมระยะเวลาจากขั้นก่อนหน้า (state: done | current | upcoming | skipped)
     *
     * @return array<int, array<string, mixed>>
     */
    private function steps(RiderJob $job): array
    {
        $firstOffer = null;
        foreach ((array) ($job->dispatch_attempts ?? []) as $a) {
            if (is_array($a) && ($t = $this->parseTime($a['sent_at'] ?? null)) && ($firstOffer === null || $t->lt($firstOffer))) {
                $firstOffer = $t;
            }
        }

        $status = (string) $job->status;
        $defs = [
            ['created', 'สร้างงาน', $job->created_at],
            ['offered', 'เสนองานให้ไรเดอร์', $firstOffer ?? $job->offer_sent_at],
            ['accepted', 'ไรเดอร์รับงาน', $job->accepted_at],
            ['picked_up', 'รับของจากร้าน', $job->picked_up_at],
            ['delivered', 'ส่งถึงผู้รับ', $job->delivered_at],
            ['completed', 'ปิดงาน / ปลดเงิน', $job->completed_at],
        ];
        if ($job->cancelled_at || $status === 'cancelled') {
            $defs[] = ['cancelled', 'ยกเลิก', $job->cancelled_at];
        }
        if ($job->failed_at || $status === 'failed') {
            $defs[] = ['failed', 'ส่งไม่สำเร็จ', $job->failed_at];
        }

        $currentKey = match ($status) {
            'pending' => 'offered',
            'accepted', 'picking_up' => 'picked_up',
            'picked_up', 'delivering' => 'delivered',
            'delivered', RiderJob::STATUS_AWAITING_RELEASE => 'completed',
            default => null,
        };

        $out = [];
        $prev = null;
        $reachedCurrent = false;
        foreach ($defs as [$key, $label, $at]) {
            $isCurrent = $key === $currentKey;
            if ($isCurrent) {
                $reachedCurrent = true;
            }
            $state = $at !== null ? 'done' : ($isCurrent ? 'current' : ($reachedCurrent || $currentKey !== null ? 'upcoming' : 'skipped'));

            $out[] = [
                'key' => $key,
                'label' => $label,
                'at' => LiveOpsGeo::iso($at),
                'seconds_from_prev' => $at !== null ? LiveOpsGeo::seconds($prev, $at) : null,
                'state' => $state,
            ];
            if ($at !== null) {
                $prev = $at;
            }
        }

        return $out;
    }

    // ────────────────────────────────────────────────────────────
    // ไรเดอร์
    // ────────────────────────────────────────────────────────────

    /**
     * รายละเอียดไรเดอร์ 1 คน — ไม่พบ = null
     *
     * @return array<string, mixed>|null
     */
    public function rider(int $id): ?array
    {
        $rider = Rider::withTrashed()->find($id);
        if (! $rider) {
            return null;
        }

        $now = now();
        $cfg = LiveOpsSnapshot::config();
        $start = $now->copy()->startOfDay();

        $currentJob = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->first(['id', 'job_number', 'status']);

        $telemetry = $this->snapshot->latestTelemetry([(int) $rider->id], $now)[(int) $rider->id] ?? null;
        $payload = $this->snapshot->riderPayload($rider, $telemetry, $currentJob ? (int) $currentJob->id : null, $now, $cfg);

        $today = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->where('updated_at', '>=', $start)
            ->get(['id', 'status', 'delivered_at', 'completed_at', 'cancelled_at', 'picked_up_at', 'distance_km', 'rider_earnings', 'shop_bonus']);

        $done = $today->filter(fn (RiderJob $j) => in_array($j->status, ['delivered', RiderJob::STATUS_AWAITING_RELEASE, 'completed'], true)
            && ($j->delivered_at ?? $j->completed_at)?->gte($start));
        $completed = $today->filter(fn (RiderJob $j) => $j->status === 'completed' && $j->completed_at?->gte($start));
        $earnings = (float) $completed->sum(fn (RiderJob $j) => (float) $j->rider_earnings);
        $bonus = (float) $completed->sum(fn (RiderJob $j) => (float) $j->shop_bonus);

        $pointsToday = RiderLocation::query()
            ->where('rider_id', $rider->id)
            ->where('recorded_at', '>=', $this->later($start, $this->retentionCutoff()))
            ->orderBy('recorded_at')
            ->limit(20000)
            ->get(['latitude', 'longitude']);
        $gpsKm = LiveOpsGeo::pathKm($pointsToday
            ->filter(fn ($p) => LiveOpsGeo::valid($p->latitude, $p->longitude))
            ->map(fn ($p) => [(float) $p->latitude, (float) $p->longitude])
            ->values()
            ->all());

        $trailRows = RiderLocation::query()
            ->where('rider_id', $rider->id)
            ->where('recorded_at', '>=', $this->later($now->copy()->subMinutes(max(1, (int) config('live_ops.rider_trail_minutes', 30))), $this->retentionCutoff()))
            ->orderBy('recorded_at')
            ->limit(5000)
            ->get(['latitude', 'longitude', 'speed', 'recorded_at']);

        return [
            'rider' => array_merge($payload, [
                'phone' => $rider->phone,
                'phone_masked' => self::maskPhone($rider->phone),
                'joined_at' => LiveOpsGeo::iso($rider->approved_at ?? $rider->created_at),
                'rating' => (int) $rider->rating_count > 0 ? round((float) $rider->rating, 2) : null,
                // ── เพิ่มเติม ──
                'rating_count' => (int) $rider->rating_count,
                'hearts_count' => (int) ($rider->hearts_count ?? 0),
                'vehicle_label' => $rider->vehicle_type_text,
                'vehicle_brand' => $rider->vehicle_brand,
                'vehicle_color' => $rider->vehicle_color,
                'total_jobs' => (int) $rider->total_jobs,
                'completed_jobs' => (int) $rider->completed_jobs,
                'cancelled_jobs' => (int) $rider->cancelled_jobs,
                'location_consent_at' => LiveOpsGeo::iso($rider->share_location_consent_at),
                'deleted' => $rider->trashed(),
            ]),
            'today' => [
                'completed_jobs' => $completed->count(),
                'earnings_total' => round($earnings + $bonus, 2),
                'distance_km' => round($gpsKm, 2),
                // ── เพิ่มเติม ──
                'delivered_jobs' => $done->count(),
                'cancelled_jobs' => $today->filter(fn (RiderJob $j) => $j->status === 'cancelled' && $j->cancelled_at?->gte($start))->count(),
                'earnings' => round($earnings, 2),
                'shop_bonus' => round($bonus, 2),
                'job_distance_km' => round((float) $done->sum(fn (RiderJob $j) => (float) $j->distance_km), 2),
                'distance_source' => 'gps',
                'date' => $start->toDateString(),
            ],
            'trail' => $this->trailPoints($trailRows->all()),
            // ── เพิ่มเติม ──
            'current_job' => $currentJob ? [
                'id' => (int) $currentJob->id,
                'code' => (string) $currentJob->job_number,
                'status' => (string) $currentJob->status,
                'status_label' => $currentJob->status_text,
            ] : null,
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /**
     * เบอร์โทรแบบปิดบัง เช่น 0812345678 → 081•••5678
     */
    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) <= 6) {
            return str_repeat('•', strlen($digits));
        }

        return substr($digits, 0, 3).str_repeat('•', strlen($digits) - 7).substr($digits, -4);
    }

    /**
     * เวลาที่ช้ากว่าของสองค่า (ใช้เลือกจุดเริ่มอ่านตำแหน่งที่ไม่เก่ากว่านโยบายเก็บข้อมูล)
     */
    private function later(CarbonInterface $a, CarbonInterface $b): CarbonInterface
    {
        return $a->gt($b) ? $a : $b;
    }

    /**
     * แปลงเวลาจาก JSON (dispatch_attempts) — อ่านไม่ได้ = null
     */
    private function parseTime(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
