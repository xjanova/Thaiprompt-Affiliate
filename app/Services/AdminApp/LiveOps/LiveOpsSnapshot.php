<?php

namespace App\Services\AdminApp\LiveOps;

use App\Models\DeliveryHandover;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\VendorStore;
use App\Services\DeliveryFeeCalculator;
use App\Support\SafeLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🛰️ ภาพรวมศูนย์ปฏิบัติการสด (GET /api/admin/live-ops/snapshot) — ไรเดอร์ + ร้าน + งานส่งของ + สถิติวันนี้ ในก้อนเดียว
 *
 * สัญญา JSON (ล็อกร่วมกับแอปแอดมิน Flutter + Warroom): docs/ADMIN_APP_API.md หัวข้อ 11 — เพิ่มฟิลด์ได้ ห้ามเปลี่ยนชื่อเดิม
 *
 * - อ่านอย่างเดียว ไม่เขียนข้อมูลธุรกิจ · ผลทั้งก้อน cache สั้นๆ ใช้ร่วมกันทุกแอดมิน (ดู LiveOpsController)
 * - เลือกเฉพาะคอลัมน์ที่จอใช้ · ไม่มี N+1 (แต่ละหมวด = 1–3 คำสั่ง SQL) · กรองด้วยคอลัมน์ที่มี index
 * - แอดมินเห็นพิกัดจริง (ไม่ปัด) · ส่งธงความยินยอมไปด้วยเสมอ (location_consent / customer_share_location)
 * - แถวที่พิกัดใช้ไม่ได้ (ไม่มี / 0,0 / นอกช่วง) ถูกตัดออกจากรายการ (ไม่ส่งพิกัด 0) — งานที่ถูกตัดนับใน stats.jobs_without_coordinates
 * - หมวดที่พัง = ค่าว่าง + ชื่อหมวดอยู่ใน degraded[] (จอแยก "ไม่มีข้อมูล" กับ "อ่านไม่ได้" ออก)
 * - มีเพดานจำนวนแถวต่อหมวด (config live_ops.caps) — ตัดแล้วบอกใน truncated[]
 */
class LiveOpsSnapshot
{
    /**
     * ลำดับขั้นของงาน 0..6 ตามเส้นทาง pending → accepted → picking_up → picked_up → delivering → delivered → completed
     * awaiting_release = ขั้น 5 (คู่กับ status ที่บอกว่ารอปลดเงิน) · cancelled/failed = -1 (จบแบบไม่สำเร็จ)
     *
     * @var array<string, int>
     */
    public const STEP_INDEX = [
        'pending' => 0,
        'accepted' => 1,
        'picking_up' => 2,
        'picked_up' => 3,
        'delivering' => 4,
        'delivered' => 5,
        RiderJob::STATUS_AWAITING_RELEASE => 5,
        'completed' => 6,
        'cancelled' => -1,
        'failed' => -1,
    ];

    public const STEPS_TOTAL = 6;

    /** สถานะที่ยังไม่จบ ตามลำดับขั้น (ใช้เติมศูนย์ใน stats.jobs_by_status) */
    public const OPEN_STATUSES = ['pending', 'accepted', 'picking_up', 'picked_up', 'delivering', 'delivered', RiderJob::STATUS_AWAITING_RELEASE];

    /** รหัสแจ้งเตือนต่องาน (jobs[].alerts) */
    public const ALERT_CODES = ['pending_over_sla', 'pickup_too_long', 'delivery_too_long', 'gps_stale', 'awaiting_release_long', 'disputed'];

    /** คอลัมน์งานที่ภาพรวมใช้ (ไม่ดึง route_polyline ทั้งเส้น — ดึงแค่ธง has_route) */
    private const JOB_COLUMNS = [
        'id', 'job_number', 'job_type', 'source_type', 'source_id', 'rider_id', 'status',
        'pickup_contact_name', 'pickup_latitude', 'pickup_longitude',
        'delivery_latitude', 'delivery_longitude', 'delivery_area', 'delivery_address',
        'customer_share_location', 'customer_last_latitude', 'customer_last_longitude', 'customer_location_at',
        'created_at', 'updated_at', 'offer_sent_at', 'offer_expires_at', 'accepted_at', 'picked_up_at',
        'delivered_at', 'completed_at', 'cancelled_at', 'failed_at',
        'distance_km', 'distance_source', 'estimated_duration_minutes',
        'total_fee', 'rider_earnings', 'platform_fee', 'shop_bonus', 'cod_amount',
        'handover_required', 'gps_active', 'gps_warning_count', 'dispatch_type', 'dispatch_round', 'release_count',
    ];

    private const HAS_ROUTE_SQL = "(route_polyline IS NOT NULL AND route_polyline <> '') AS has_route";

    /** คอลัมน์การส่งมอบที่ภาพรวมใช้ (ห้ามดึง secret / code_hash) */
    public const HANDOVER_COLUMNS = [
        'id', 'rider_job_id', 'status', 'method', 'rider_confirmed_at', 'buyer_confirmed_at',
        'arrival_photo_at', 'wait_until', 'waited_photo_at', 'auto_release_at', 'disputed_at',
    ];

    /** ข้อมูล telemetry (ทิศ/ความเร็ว/แบต) ใช้ได้ไม่เกินกี่นาที — เก่ากว่านี้ถือว่าไม่รู้ */
    public const TELEMETRY_FRESH_MINUTES = 10;

    /** @var array<int, string> */
    private array $degraded = [];

    /**
     * คำนวณภาพรวมทั้งก้อน
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $now = now();
        $this->degraded = [];
        $cfg = self::config();

        $jobs = $this->section('jobs', fn () => $this->loadJobs($now, $cfg), [
            'live' => collect(), 'recent' => collect(), 'truncated' => false, 'store_keys' => [],
        ]);

        // rider_id → id งานที่กำลังวิ่ง · กุญแจร้าน → จำนวนงานที่ยังไม่จบ
        $riderJob = [];
        $storeCounts = [];
        foreach ($jobs['live'] as $job) {
            if ($job->rider_id !== null && RiderJob::isActiveStatus((string) $job->status)) {
                $riderJob[(int) $job->rider_id] = (int) $job->id;
            }
            $key = $jobs['store_keys'][(int) $job->id] ?? null;
            if ($key !== null) {
                $storeCounts[$key] = ($storeCounts[$key] ?? 0) + 1;
            }
        }

        $riders = $this->section('riders', fn () => $this->riders($now, $cfg, $riderJob), [
            'items' => [], 'all' => [], 'truncated' => false,
        ]);

        $stores = $this->section('stores', fn () => $this->stores($cfg, $storeCounts), [
            'items' => [], 'truncated' => false,
        ]);

        $storeNames = [];
        foreach ($stores['items'] as $store) {
            $storeNames[$store['id']] = $store['name'];
        }

        $jobItems = $this->section('jobs', fn () => $this->jobItems($jobs, $riders['all'], $storeNames, $now, $cfg), [
            'items' => [], 'without_coordinates' => 0,
        ]);

        // ตัวเลขที่คิดจากหมวดอื่น: หมวดนั้นอ่านไม่ได้ → null (ไม่ใช่ 0 ที่ดูเหมือน "ไม่มีไรเดอร์ออนไลน์")
        $statRiders = in_array('riders', $this->degraded, true) ? null : $riders['all'];
        $withoutCoordinates = in_array('jobs', $this->degraded, true) ? null : $jobItems['without_coordinates'];
        $stats = $this->section('stats', fn () => $this->stats($now, $cfg, $statRiders, $withoutCoordinates), null);
        $demand = $this->section('demand_today', fn () => $this->demandToday($now, $cfg), []);

        return [
            'generated_at' => $now->toIso8601String(),
            'server_time' => $now->toIso8601String(),
            'computed_at' => $now->toIso8601String(),
            'timezone' => (string) config('app.timezone'),
            'config' => [
                'stale_after_seconds' => $cfg['stale_after_seconds'],
                'pending_sla_minutes' => $cfg['pending_sla_minutes'],
                'pickup_too_long_minutes' => $cfg['pickup_too_long_minutes'],
                'delivery_too_long_minutes' => $cfg['delivery_too_long_minutes'],
                'awaiting_release_long_hours' => $cfg['awaiting_release_long_hours'],
                'recent_window_minutes' => $cfg['recent_window_minutes'],
                'rider_window_hours' => $cfg['rider_window_hours'],
                'road_factor' => $cfg['road_factor'],
                'cache_ttl_seconds' => $cfg['ttl'],
                'steps_total' => self::STEPS_TOTAL,
                'caps' => $cfg['caps'],
            ],
            'riders' => $riders['items'],
            'stores' => $stores['items'],
            'jobs' => $jobItems['items'],
            'demand_today' => $demand,
            'stats' => $stats,
            'truncated' => [
                'riders' => $riders['truncated'],
                'stores' => $stores['truncated'],
                'jobs' => $jobs['truncated'],
            ],
            'degraded' => array_values(array_unique($this->degraded)),
        ];
    }

    /**
     * เขียนทับค่าที่ขึ้นกับ "เวลาตอบ" ของภาพรวมที่ดึงจาก cache (age_seconds ของงาน) — ข้อมูลอื่นเก่าได้ไม่เกิน TTL
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function refreshClock(array $payload, CarbonInterface $now): array
    {
        $iso = $now->toIso8601String();
        $payload['server_time'] = $iso;
        $payload['generated_at'] = $iso;

        // strtotime อ่าน ISO-8601 พร้อม offset ได้ตรง และเร็วกว่า Carbon::parse มาก (ทำทุกคำตอบ ≤ 1,300 งาน)
        $nowTs = $now->getTimestamp();
        foreach ($payload['jobs'] ?? [] as $i => $job) {
            $created = $job['times']['created_at'] ?? null;
            $ts = $created ? strtotime($created) : false;
            if ($ts !== false) {
                $payload['jobs'][$i]['age_seconds'] = max(0, $nowTs - $ts);
            }
        }

        return $payload;
    }

    /**
     * ค่าตั้งของจอ (config/live_ops.php + ค่าระบบไรเดอร์)
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        $caps = (array) config('live_ops.caps', []);
        $speeds = (array) config('live_ops.avg_speed_kmh', []);

        return [
            'ttl' => max(1, (int) config('live_ops.snapshot_ttl_seconds', 4)),
            'stale_after_seconds' => self::staleAfterSeconds(),
            'pending_sla_minutes' => max(1, (int) config('live_ops.pending_sla_minutes', 5)),
            'pickup_too_long_minutes' => max(1, (int) config('live_ops.pickup_too_long_minutes', 30)),
            'delivery_too_long_minutes' => max(1, (int) config('live_ops.delivery_too_long_minutes', 45)),
            'awaiting_release_long_hours' => max(1, (int) config('live_ops.awaiting_release_long_hours', 24)),
            'recent_window_minutes' => max(1, (int) config('live_ops.recent_window_minutes', 30)),
            'rider_window_hours' => max(1, (int) config('live_ops.rider_window_hours', 24)),
            'road_factor' => self::roadFactor(),
            'avg_speed_kmh' => $speeds,
            'min_moving_speed_kmh' => max(1.0, (float) config('live_ops.min_moving_speed_kmh', 8)),
            'caps' => [
                'riders' => max(1, (int) ($caps['riders'] ?? 3000)),
                'stores' => max(1, (int) ($caps['stores'] ?? 5000)),
                'jobs' => max(1, (int) ($caps['jobs'] ?? 1000)),
                'recent_jobs' => max(0, (int) ($caps['recent_jobs'] ?? 300)),
                'demand_points' => max(0, (int) ($caps['demand_points'] ?? 3000)),
            ],
        ];
    }

    /**
     * พิกัดไรเดอร์เงียบเกินกี่วินาทีถึงถือว่า "สัญญาณหาย" — ใช้ค่าเดียวกับจอแผนที่เดิม (gps_lost_timeout_seconds ของตลาดไทยพร้อม)
     */
    public static function staleAfterSeconds(): int
    {
        try {
            return max(30, (int) (FreshMarketSetting::getSettings()->gps_lost_timeout_seconds ?? 120));
        } catch (\Throwable) {
            return 120;
        }
    }

    /**
     * ตัวคูณระยะถนนจริง (rider.road_factor) — อ่านไม่ได้ใช้ค่าเริ่มต้นของระบบ
     */
    public static function roadFactor(): float
    {
        try {
            return max(1.0, app(DeliveryFeeCalculator::class)->floatSetting('rider.road_factor'));
        } catch (\Throwable) {
            return (float) (DeliveryFeeCalculator::DEFAULTS['rider.road_factor'] ?? 1.3);
        }
    }

    // ────────────────────────────────────────────────────────────
    // ระยะทาง + เวลาถึง (ใช้ร่วมกับหน้ารายละเอียดงาน)
    // ────────────────────────────────────────────────────────────

    /**
     * ระยะแต่ละช่วงของงาน + เวลาถึงโดยประมาณ
     *
     * - pickup_straight_km / pickup_est_km: ไรเดอร์ → ร้าน (เส้นตรง / × road_factor) — เฉพาะก่อนรับของ
     * - delivery_km: ร้าน → ผู้รับ ตามถนน (distance_km ของงาน; ไม่มีค่า = เส้นตรง × road_factor)
     * - remaining_km / remaining_target: ระยะถึง "เป้าหมายตอนนี้" (store ก่อนรับของ · drop หลังรับของ)
     *     หลังรับของ ถ้ามีเส้นทางจริงและไรเดอร์อยู่ห่างเส้นไม่เกิน 300 ม. = นับตามเส้นทางที่เหลือ ไม่งั้น เส้นตรง × road_factor
     * - eta_minutes: เวลาถึงเป้าหมายตอนนี้ · eta_drop_minutes: เวลาถึงผู้รับ (ก่อนรับของ = รวมช่วงร้าน → ผู้รับ)
     * - ความเร็ว: GPS ล่าสุด (ถ้าเร็วกว่า min_moving_speed_kmh) ไม่งั้นความเร็วเฉลี่ยตามประเภทรถ
     *
     * @param  array{lat: ?float, lng: ?float, speed_kmh?: ?float, vehicle?: ?string}|null  $rider
     * @param  array{lat: ?float, lng: ?float}  $pickup
     * @param  array{lat: ?float, lng: ?float}  $drop
     * @param  array<int, array{0: float, 1: float}>|null  $route  จุดเส้นทาง [[lat, lng], ...]
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    public static function legs(string $status, ?array $rider, array $pickup, array $drop, ?float $distanceKm, ?array $route, array $cfg): array
    {
        $factor = (float) $cfg['road_factor'];
        $riderOk = $rider !== null && LiveOpsGeo::valid($rider['lat'] ?? null, $rider['lng'] ?? null);

        $deliveryKm = $distanceKm !== null && $distanceKm > 0
            ? $distanceKm
            : (($straight = LiveOpsGeo::km($pickup['lat'], $pickup['lng'], $drop['lat'], $drop['lng'])) !== null ? $straight * $factor : null);

        $beforePickup = in_array($status, ['accepted', 'picking_up'], true);
        $afterPickup = in_array($status, ['picked_up', 'delivering'], true);

        $pickupStraight = ($riderOk && $beforePickup)
            ? LiveOpsGeo::km($rider['lat'], $rider['lng'], $pickup['lat'], $pickup['lng'])
            : null;
        $pickupEst = $pickupStraight !== null ? $pickupStraight * $factor : null;

        $remainingKm = null;
        $target = null;
        $method = null;
        $dropKm = null;

        if ($beforePickup) {
            $target = 'store';
            $remainingKm = $pickupEst;
            $method = $pickupEst !== null ? 'straight_x_road_factor' : null;
            $dropKm = ($pickupEst !== null && $deliveryKm !== null) ? $pickupEst + $deliveryKm : null;
        } elseif ($afterPickup) {
            $target = 'drop';
            if ($riderOk) {
                $alongRoute = $route ? self::remainingAlongRoute((float) $rider['lat'], (float) $rider['lng'], $route) : null;
                if ($alongRoute !== null) {
                    $remainingKm = $alongRoute;
                    $method = 'route';
                } elseif (($straight = LiveOpsGeo::km($rider['lat'], $rider['lng'], $drop['lat'], $drop['lng'])) !== null) {
                    $remainingKm = $straight * $factor;
                    $method = 'straight_x_road_factor';
                }
            }
            $dropKm = $remainingKm;
        }

        [$speed, $speedSource] = self::speedFor($rider, $cfg);

        return [
            'pickup_straight_km' => self::round2($pickupStraight),
            'pickup_est_km' => self::round2($pickupEst),
            'delivery_km' => self::round2($deliveryKm),
            'remaining_km' => self::round2($remainingKm),
            'remaining_target' => $target,
            'eta_minutes' => $remainingKm !== null ? (int) ceil($remainingKm / $speed * 60) : null,
            // ── เพิ่มเติม ──
            'remaining_method' => $method,
            'eta_drop_minutes' => $dropKm !== null ? (int) ceil($dropKm / $speed * 60) : null,
            'speed_kmh_used' => round($speed, 1),
            'speed_source' => $speedSource,
            'road_factor' => $factor,
        ];
    }

    /**
     * ความเร็วที่ใช้คิดเวลาถึง → [กม./ชม., 'gps' | 'average']
     *
     * @param  array<string, mixed>|null  $rider
     * @param  array<string, mixed>  $cfg
     * @return array{0: float, 1: string}
     */
    private static function speedFor(?array $rider, array $cfg): array
    {
        $gps = $rider['speed_kmh'] ?? null;
        if (is_numeric($gps) && (float) $gps >= (float) $cfg['min_moving_speed_kmh'] && (float) $gps <= 150) {
            return [(float) $gps, 'gps'];
        }

        $vehicle = (string) ($rider['vehicle'] ?? 'motorcycle');
        $avg = (float) ($cfg['avg_speed_kmh'][$vehicle] ?? $cfg['avg_speed_kmh']['motorcycle'] ?? 25);

        return [max(1.0, $avg), 'average'];
    }

    /**
     * ระยะที่เหลือตามเส้นทาง (กม.) จากจุดเส้นทางที่ใกล้ไรเดอร์ที่สุด — ไรเดอร์ห่างเส้นเกิน 300 ม. = null (ออกนอกเส้นทาง)
     *
     * @param  array<int, array{0: float, 1: float}>  $route
     */
    public static function remainingAlongRoute(float $lat, float $lng, array $route): ?float
    {
        $count = count($route);
        if ($count < 2) {
            return null;
        }

        $best = null;
        $bestIndex = 0;
        foreach ($route as $i => [$pLat, $pLng]) {
            $d = DeliveryFeeCalculator::haversineKm($lat, $lng, $pLat, $pLng);
            if ($best === null || $d < $best) {
                $best = $d;
                $bestIndex = $i;
            }
        }

        if ($best === null || $best > 0.3) {
            return null;
        }

        return $best + LiveOpsGeo::pathKm(array_slice($route, $bestIndex));
    }

    private static function round2(?float $v): ?float
    {
        return $v === null ? null : round($v, 2);
    }

    // ────────────────────────────────────────────────────────────
    // งาน
    // ────────────────────────────────────────────────────────────

    /**
     * งานที่ยังไม่จบทั้งหมด (รวม awaiting_release) + งานที่จบไม่เกิน recent_window_minutes
     *
     * @param  array<string, mixed>  $cfg
     * @return array{live: Collection<int, RiderJob>, recent: Collection<int, RiderJob>, truncated: bool, store_keys: array<int, string>}
     */
    private function loadJobs(CarbonInterface $now, array $cfg): array
    {
        $cap = $cfg['caps']['jobs'];

        $live = $this->jobQuery()
            ->whereNotIn('status', RiderJob::TERMINAL_STATUSES)
            ->orderByDesc('id')
            ->limit($cap + 1)
            ->get();

        $truncated = $live->count() > $cap;
        $live = $live->take($cap)->values();

        $recentCap = min($cfg['caps']['recent_jobs'], max(0, $cap - $live->count()));
        $cutoff = $now->copy()->subMinutes($cfg['recent_window_minutes']);
        $recent = collect();

        if ($recentCap > 0) {
            // updated_at ≥ เวลาจบงานเสมอ (แถวถูกแตะตอนจบ) → ใช้ index updated_at กรองหยาบ แล้วเช็คเวลาจบจริงอีกชั้น
            $recent = $this->jobQuery()
                ->whereIn('status', RiderJob::TERMINAL_STATUSES)
                ->where('updated_at', '>=', $cutoff)
                ->orderByDesc('updated_at')
                ->limit($recentCap * 2)
                ->get()
                ->filter(function (RiderJob $job) use ($cutoff) {
                    $ended = self::endedAt($job);

                    return $ended !== null && $ended->gte($cutoff);
                })
                ->take($recentCap)
                ->values();
        }

        return [
            'live' => $live,
            'recent' => $recent,
            'truncated' => $truncated,
            'store_keys' => $this->storeKeysFor($live->concat($recent)),
        ];
    }

    /**
     * งานบนจอ (รูปตามสัญญา) + ETA + แจ้งเตือน — งานที่พิกัดร้าน/ผู้รับใช้ไม่ได้ถูกตัดออก (นับไว้)
     *
     * @param  array{live: Collection<int, RiderJob>, recent: Collection<int, RiderJob>, store_keys: array<int, string>}  $jobs
     * @param  array<int, array<string, mixed>>  $riders  rider_id → ไรเดอร์ (รวมคนที่พิกัดใช้ไม่ได้)
     * @param  array<string, string>  $storeNames
     * @param  array<string, mixed>  $cfg
     * @return array{items: array<int, array<string, mixed>>, without_coordinates: int}
     */
    private function jobItems(array $jobs, array $riders, array $storeNames, CarbonInterface $now, array $cfg): array
    {
        $items = [];
        $without = 0;

        foreach ([[$jobs['live'], false], [$jobs['recent'], true]] as [$list, $recent]) {
            foreach ($list as $job) {
                $storeKey = $jobs['store_keys'][(int) $job->id] ?? null;
                $rider = $job->rider_id !== null ? ($riders[(int) $job->rider_id] ?? null) : null;
                $payload = $this->jobPayload($job, $storeKey, $storeNames[$storeKey] ?? null, $rider, $recent, $now, $cfg);

                if ($payload === null) {
                    if (! $recent) {
                        $without++;
                    }

                    continue;
                }
                $items[] = $payload;
            }
        }

        return ['items' => $items, 'without_coordinates' => $without];
    }

    /**
     * คำสั่งดึงงานแบบเลือกคอลัมน์ + การส่งมอบ (1 คำสั่งเพิ่ม ไม่ใช่ต่อแถว)
     */
    public function jobQuery()
    {
        return RiderJob::query()
            ->select(self::JOB_COLUMNS)
            ->selectRaw(self::HAS_ROUTE_SQL)
            ->with(['handover' => fn ($q) => $q->select(self::HANDOVER_COLUMNS)]);
    }

    /**
     * เวลาที่งานจบ (completed/cancelled/failed) — ยังไม่จบ = null
     */
    public static function endedAt(RiderJob $job): ?CarbonInterface
    {
        return match ((string) $job->status) {
            'completed' => $job->completed_at ?? $job->updated_at,
            'cancelled' => $job->cancelled_at ?? $job->updated_at,
            'failed' => $job->failed_at ?? $job->updated_at,
            default => null,
        };
    }

    /**
     * งาน → กุญแจร้าน ("shop:{vendor_stores.id}" | "fresh:{fresh_market_sellers.id}") ตรงกับ stores[].id
     *
     * ออเดอร์ร้านค้า → orders.store_id · ออเดอร์ตลาดไทยพร้อม → fresh_market_orders.seller_id
     * (+ ลิงก์เก่า fresh_market_orders.rider_job_id ของงานที่ไม่มี source)
     *
     * @param  Collection<int, RiderJob>  $jobs
     * @return array<int, string>
     */
    public function storeKeysFor(Collection $jobs): array
    {
        if ($jobs->isEmpty()) {
            return [];
        }

        $orderClass = (new Order)->getMorphClass();
        $freshClass = (new FreshMarketOrder)->getMorphClass();

        $orderIds = [];
        $freshIds = [];
        $unlinked = [];
        foreach ($jobs as $job) {
            if ($job->source_id && $job->source_type === $orderClass) {
                $orderIds[] = (int) $job->source_id;
            } elseif ($job->source_id && $job->source_type === $freshClass) {
                $freshIds[] = (int) $job->source_id;
            } elseif (! $job->source_id) {
                $unlinked[] = (int) $job->id;
            }
        }

        $orderStores = $orderIds === [] ? [] : DB::table('orders')
            ->whereIn('id', array_values(array_unique($orderIds)))
            ->whereNotNull('store_id')
            ->pluck('store_id', 'id')->all();

        $freshSellers = $freshIds === [] ? [] : DB::table('fresh_market_orders')
            ->whereIn('id', array_values(array_unique($freshIds)))
            ->pluck('seller_id', 'id')->all();

        $legacySellers = $unlinked === [] ? [] : DB::table('fresh_market_orders')
            ->whereIn('rider_job_id', $unlinked)
            ->pluck('seller_id', 'rider_job_id')->all();

        $keys = [];
        foreach ($jobs as $job) {
            $id = (int) $job->id;
            if ($job->source_type === $orderClass && isset($orderStores[(int) $job->source_id])) {
                $keys[$id] = 'shop:'.(int) $orderStores[(int) $job->source_id];
            } elseif ($job->source_type === $freshClass && isset($freshSellers[(int) $job->source_id])) {
                $keys[$id] = 'fresh:'.(int) $freshSellers[(int) $job->source_id];
            } elseif (isset($legacySellers[$id])) {
                $keys[$id] = 'fresh:'.(int) $legacySellers[$id];
            }
        }

        return $keys;
    }

    /**
     * งาน 1 งาน (รูปตามสัญญา snapshot.jobs[]) — พิกัดร้านหรือผู้รับใช้ไม่ได้ → null (ตัดออก)
     *
     * @param  array<string, mixed>|null  $rider  ไรเดอร์ในรูป snapshot.riders[] (ใช้คิด ETA / gps_stale)
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>|null
     */
    public function jobPayload(RiderJob $job, ?string $storeKey, ?string $storeName, ?array $rider, bool $recent, CarbonInterface $now, array $cfg): ?array
    {
        $pickup = LiveOpsGeo::point($job->pickup_latitude, $job->pickup_longitude);
        $drop = LiveOpsGeo::point($job->delivery_latitude, $job->delivery_longitude);
        if ($pickup['lat'] === null || $drop['lat'] === null) {
            return null;
        }

        $status = (string) $job->status;
        $live = $job->customerLiveLocation();
        $distance = $job->distance_km !== null ? (float) $job->distance_km : null;
        $legs = $recent ? null : self::legs($status, $rider, $pickup, $drop, $distance, null, $cfg);
        $handover = self::handoverBrief($job);

        return [
            'id' => (int) $job->id,
            'code' => (string) $job->job_number,
            'status' => $status,
            'status_label' => $job->status_text,
            'step' => self::STEP_INDEX[$status] ?? 0,
            'rider_id' => $job->rider_id !== null ? (int) $job->rider_id : null,
            'store_name' => $storeName ?? $job->pickup_contact_name,
            'pickup' => $pickup,
            'drop' => $drop,
            'customer_live' => $live && LiveOpsGeo::valid($live['latitude'], $live['longitude']) ? [
                'lat' => round((float) $live['latitude'], 7),
                'lng' => round((float) $live['longitude'], 7),
                'at' => $live['updated_at'],
            ] : null,
            'distance_km' => $distance,
            'distance_source' => $job->distance_source,
            'eta_minutes' => $legs['eta_minutes'] ?? null,
            'total_fee' => (float) $job->total_fee,
            'rider_earnings' => (float) $job->rider_earnings,
            'shop_bonus' => round((float) $job->shop_bonus, 2),
            'rider_total' => round((float) $job->rider_earnings + (float) $job->shop_bonus, 2),
            'has_route' => (bool) $job->getAttribute('has_route'),
            'handover_status' => $handover['status'] ?? null,
            'recent' => $recent,
            'age_seconds' => $job->created_at ? max(0, (int) $job->created_at->diffInSeconds($now, false)) : 0,
            'alerts' => $recent ? [] : $this->alertsFor($job, $rider, $handover, $now, $cfg),
            'times' => [
                'created_at' => LiveOpsGeo::iso($job->created_at),
                'offer_sent_at' => LiveOpsGeo::iso($job->offer_sent_at),
                'accepted_at' => LiveOpsGeo::iso($job->accepted_at),
                'picked_up_at' => LiveOpsGeo::iso($job->picked_up_at),
                'delivered_at' => LiveOpsGeo::iso($job->delivered_at),
                'completed_at' => LiveOpsGeo::iso($job->completed_at),
                'cancelled_at' => LiveOpsGeo::iso($job->cancelled_at),
                'failed_at' => LiveOpsGeo::iso($job->failed_at),
                // ── เพิ่มเติม ──
                'offer_expires_at' => LiveOpsGeo::iso($job->offer_expires_at),
                'updated_at' => LiveOpsGeo::iso($job->updated_at),
            ],
            // ── เพิ่มเติม (นอกสัญญาหลัก) ──
            'job_type' => (string) $job->job_type,
            'job_type_label' => $job->job_type_text,
            'store_id' => $storeKey,
            'pickup_name' => $job->pickup_contact_name,
            'drop_area' => $job->delivery_area ?: RiderJob::deriveArea($job->delivery_address),
            'customer_share_location' => (bool) $job->customer_share_location,
            'estimated_minutes' => $job->estimated_duration_minutes !== null ? (int) $job->estimated_duration_minutes : null,
            'eta_drop_minutes' => $legs['eta_drop_minutes'] ?? null,
            'remaining_km' => $legs['remaining_km'] ?? null,
            'remaining_target' => $legs['remaining_target'] ?? null,
            'platform_fee' => (float) $job->platform_fee,
            'cod_amount' => (float) $job->cod_amount,
            'gps_active' => (bool) $job->gps_active,
            'gps_warning_count' => (int) $job->gps_warning_count,
            'dispatch_type' => $job->dispatch_type,
            'dispatch_round' => (int) $job->dispatch_round,
            'release_count' => (int) $job->release_count,
            'handover' => $handover,
        ];
    }

    /**
     * รหัสแจ้งเตือนของงาน (ดู ALERT_CODES) — เกณฑ์อยู่ใน config/live_ops.php
     *
     * @param  array<string, mixed>|null  $rider
     * @param  array<string, mixed>|null  $handover
     * @param  array<string, mixed>  $cfg
     * @return array<int, string>
     */
    private function alertsFor(RiderJob $job, ?array $rider, ?array $handover, CarbonInterface $now, array $cfg): array
    {
        $status = (string) $job->status;
        $alerts = [];

        if ($status === 'pending' && $job->created_at && $job->created_at->lt($now->copy()->subMinutes($cfg['pending_sla_minutes']))) {
            $alerts[] = 'pending_over_sla';
        }

        if (in_array($status, ['accepted', 'picking_up'], true)) {
            $since = $job->accepted_at ?? $job->created_at;
            if ($since && $since->lt($now->copy()->subMinutes($cfg['pickup_too_long_minutes']))) {
                $alerts[] = 'pickup_too_long';
            }
        }

        if (in_array($status, ['picked_up', 'delivering'], true)) {
            $since = $job->picked_up_at ?? $job->accepted_at;
            if ($since && $since->lt($now->copy()->subMinutes($cfg['delivery_too_long_minutes']))) {
                $alerts[] = 'delivery_too_long';
            }
        }

        // งานวิ่งอยู่แต่ GPS ไรเดอร์เงียบ (หรือระบบหยุดงานชั่วคราวเพราะ GPS หาย)
        // อ่านหมวดไรเดอร์ไม่ได้ = ไม่รู้ว่าเงียบไหม → ดูเฉพาะธงบนตัวงาน ไม่งั้นทุกงานจะขึ้นเตือนพร้อมกัน
        $riderSilent = $rider === null ? ! in_array('riders', $this->degraded, true) : $rider['stale'];
        if (RiderJob::isActiveStatus($status) && ($riderSilent || ! $job->gps_active)) {
            $alerts[] = 'gps_stale';
        }

        if ($status === RiderJob::STATUS_AWAITING_RELEASE) {
            $since = $job->delivered_at ?? $job->updated_at;
            if ($since && $since->lt($now->copy()->subHours($cfg['awaiting_release_long_hours']))) {
                $alerts[] = 'awaiting_release_long';
            }
        }

        if ($handover !== null && $handover['disputed']) {
            $alerts[] = 'disputed';
        }

        return $alerts;
    }

    /**
     * สถานะส่งมอบแบบย่อ (null = งานแบบเดิมที่ไม่ต้องสแกน)
     *
     * @return array<string, mixed>|null
     */
    public static function handoverBrief(RiderJob $job): ?array
    {
        if (! $job->handover_required) {
            return null;
        }

        $handover = $job->relationLoaded('handover') ? $job->getRelation('handover') : $job->loadedHandover();
        $status = (string) ($handover?->status ?? DeliveryHandover::STATUS_WAITING);

        return [
            'status' => $status,
            'method' => $handover?->method,
            'disputed' => $status === DeliveryHandover::STATUS_DISPUTED,
            'rider_confirmed' => $handover?->rider_confirmed_at !== null,
            'buyer_confirmed' => $handover?->buyer_confirmed_at !== null,
            'arrival_photo_at' => LiveOpsGeo::iso($handover?->arrival_photo_at),
            'wait_until' => LiveOpsGeo::iso($handover?->wait_until),
            'auto_release_at' => LiveOpsGeo::iso($handover?->auto_release_at),
            'disputed_at' => LiveOpsGeo::iso($handover?->disputed_at),
        ];
    }

    // ────────────────────────────────────────────────────────────
    // ไรเดอร์
    // ────────────────────────────────────────────────────────────

    /** คอลัมน์ไรเดอร์ที่จอใช้ */
    public const RIDER_COLUMNS = [
        'id', 'full_name', 'vehicle_type', 'vehicle_plate', 'availability', 'status',
        'last_latitude', 'last_longitude', 'last_location_update', 'share_location_consent_at', 'show_on_nearby',
    ];

    /**
     * ไรเดอร์ที่ส่งตำแหน่งมาภายใน rider_window_hours + ไรเดอร์ที่มีงานวิ่งอยู่ (แม้สัญญาณหายนาน)
     *
     * items = รายการบนจอ (ตัดคนที่พิกัดใช้ไม่ได้) · all = ทุกคนที่โหลด keyed ด้วย id (ใช้คิดแจ้งเตือนงาน)
     *
     * @param  array<string, mixed>  $cfg
     * @param  array<int, int>  $riderJob  rider_id → job id ของงานที่กำลังวิ่ง
     * @return array{items: array<int, array<string, mixed>>, all: array<int, array<string, mixed>>, truncated: bool}
     */
    private function riders(CarbonInterface $now, array $cfg, array $riderJob): array
    {
        $cap = $cfg['caps']['riders'];
        $since = $now->copy()->subHours($cfg['rider_window_hours']);
        $activeIds = array_keys($riderJob);

        $rows = Rider::query()
            ->select(self::RIDER_COLUMNS)
            ->where(function ($q) use ($since, $activeIds) {
                $q->where(function ($q2) use ($since) {
                    $q2->where('last_location_update', '>=', $since)
                        ->whereNotNull('last_latitude')
                        ->whereNotNull('last_longitude');
                });
                if ($activeIds !== []) {
                    $q->orWhereIn('id', $activeIds);
                }
            })
            ->orderByDesc('last_location_update')
            ->limit($cap + 1)
            ->get();

        $truncated = $rows->count() > $cap;
        $rows = $rows->take($cap)->values();

        $telemetry = $this->latestTelemetry($rows->pluck('id')->map(fn ($id) => (int) $id)->all(), $now);

        $items = [];
        $all = [];
        foreach ($rows as $rider) {
            $payload = $this->riderPayload($rider, $telemetry[(int) $rider->id] ?? null, $riderJob[(int) $rider->id] ?? null, $now, $cfg);
            $all[(int) $rider->id] = $payload;
            if ($payload['lat'] !== null) {
                $items[] = $payload;
            }
        }

        return ['items' => $items, 'all' => $all, 'truncated' => $truncated];
    }

    /**
     * ไรเดอร์ 1 คน (รูปตามสัญญา snapshot.riders[]) — พิกัดใช้ไม่ได้ = lat/lng null (ผู้เรียกตัดออกจากรายการเอง)
     *
     * @param  array<string, mixed>|null  $t  telemetry ล่าสุด
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    public function riderPayload(Rider $rider, ?array $t, ?int $currentJobId, CarbonInterface $now, array $cfg): array
    {
        $point = LiveOpsGeo::point($rider->last_latitude, $rider->last_longitude);
        $staleCutoff = $now->copy()->subSeconds($cfg['stale_after_seconds']);

        return [
            'id' => (int) $rider->id,
            'name' => (string) $rider->full_name,
            'vehicle' => (string) $rider->vehicle_type,
            'lat' => $point['lat'],
            'lng' => $point['lng'],
            'heading' => $t['heading'] ?? null,
            'speed_kmh' => $t['speed_kmh'] ?? null,
            'accuracy_m' => $t['accuracy_m'] ?? null,
            'battery' => $t['battery'] ?? null,
            'availability' => (string) $rider->availability,
            'stale' => $rider->last_location_update === null || $rider->last_location_update->lt($staleCutoff),
            'last_ping_at' => LiveOpsGeo::iso($rider->last_location_update),
            'current_job_id' => $currentJobId,
            // ── เพิ่มเติม ──
            'vehicle_plate' => $rider->vehicle_plate,
            'account_status' => (string) $rider->status,
            'charging' => $t['charging'] ?? null,
            'activity' => $t['activity'] ?? null,
            'telemetry_at' => $t['at'] ?? null,
            'location_consent' => $rider->share_location_consent_at !== null,
            'show_on_nearby' => (bool) ($rider->show_on_nearby ?? true),
        ];
    }

    /**
     * telemetry ล่าสุดของไรเดอร์แต่ละคน (ทิศ/ความเร็ว/ความแม่น/แบต) ภายใน TELEMETRY_FRESH_MINUTES
     *
     * rider_locations มีเฉพาะช่วงที่ไรเดอร์มีงาน — คนว่างจึงไม่มี telemetry (null) เป็นเรื่องปกติ
     * 1 คำสั่งต่อ 1,000 คน: MAX(id) ต่อไรเดอร์ในช่วงเวลา (index rider_id+recorded_at) แล้ว join แถวนั้น
     *
     * @param  array<int, int>  $riderIds
     * @return array<int, array<string, mixed>>
     */
    public function latestTelemetry(array $riderIds, CarbonInterface $now): array
    {
        if ($riderIds === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk($riderIds, 1000) as $chunk) {
            $latest = DB::table('rider_locations')
                ->selectRaw('rider_id, MAX(id) AS mid')
                ->whereIn('rider_id', $chunk)
                ->where('recorded_at', '>=', $now->copy()->subMinutes(self::TELEMETRY_FRESH_MINUTES))
                ->groupBy('rider_id');

            $rows = DB::table('rider_locations as rl')
                ->joinSub($latest, 'x', 'x.mid', '=', 'rl.id')
                ->get(['rl.rider_id', 'rl.heading', 'rl.speed', 'rl.accuracy', 'rl.battery_level', 'rl.is_charging', 'rl.activity_type', 'rl.recorded_at']);

            foreach ($rows as $row) {
                $out[(int) $row->rider_id] = [
                    'heading' => $row->heading !== null ? round((float) $row->heading, 1) : null,
                    // แอปส่งความเร็วเป็น กม./ชม. (ฝั่งแอปคูณ 3.6 จาก m/s แล้ว)
                    'speed_kmh' => $row->speed !== null ? round((float) $row->speed, 1) : null,
                    'accuracy_m' => $row->accuracy !== null ? round((float) $row->accuracy, 1) : null,
                    'battery' => $row->battery_level !== null ? (int) $row->battery_level : null,
                    'charging' => $row->is_charging !== null ? (bool) $row->is_charging : null,
                    'activity' => $row->activity_type,
                    'at' => $row->recorded_at ? Carbon::parse($row->recorded_at)->toIso8601String() : null,
                ];
            }
        }

        return $out;
    }

    // ────────────────────────────────────────────────────────────
    // ร้าน
    // ────────────────────────────────────────────────────────────

    /**
     * ร้านทั้งสองแบบที่มีพิกัด: ร้านค้า (vendor_stores.pickup_*) + ร้านตลาดไทยพร้อม (ร้านประจำ / ร้านเคลื่อนที่)
     *
     * @param  array<string, mixed>  $cfg
     * @param  array<string, int>  $storeCounts  กุญแจร้าน → จำนวนงานที่ยังไม่จบ
     * @return array{items: array<int, array<string, mixed>>, truncated: bool}
     */
    private function stores(array $cfg, array $storeCounts): array
    {
        $cap = $cfg['caps']['stores'];
        $items = [];

        $shops = VendorStore::query()
            ->select(['id', 'store_name', 'status', 'is_active', 'rider_delivery_enabled', 'pickup_latitude', 'pickup_longitude'])
            ->whereNotNull('pickup_latitude')
            ->whereNotNull('pickup_longitude')
            ->orderBy('id')
            ->limit($cap + 1)
            ->get();

        $truncated = $shops->count() > $cap;

        foreach ($shops->take($cap) as $shop) {
            $point = LiveOpsGeo::point($shop->pickup_latitude, $shop->pickup_longitude);
            if ($point['lat'] === null) {
                continue;
            }
            $key = 'shop:'.(int) $shop->id;
            $items[] = [
                'id' => $key,
                'kind' => 'shop',
                'name' => (string) $shop->store_name,
                'lat' => $point['lat'],
                'lng' => $point['lng'],
                'open' => (bool) $shop->is_active && $shop->status === 'active',
                'mobile' => false,
                'active_jobs' => $storeCounts[$key] ?? 0,
                // ── เพิ่มเติม ──
                'store_id' => (int) $shop->id,
                'live' => false,
                'location_at' => null,
                'location_label' => null,
                'rider_delivery' => (bool) $shop->rider_delivery_enabled,
            ];
        }

        $remaining = $cap - count($items);
        if ($remaining <= 0) {
            return ['items' => $items, 'truncated' => true];
        }

        $sellers = FreshMarketSeller::query()
            ->select([
                'id', 'shop_name', 'latitude', 'longitude', 'is_active', 'is_suspended',
                'is_mobile', 'current_latitude', 'current_longitude', 'location_label', 'location_updated_at',
                'live_location_sharing', 'is_open', 'opened_at', 'closes_at',
            ])
            ->where(function ($q) {
                $q->where(fn ($q2) => $q2->whereNotNull('latitude')->whereNotNull('longitude'))
                    ->orWhere(fn ($q2) => $q2->whereNotNull('current_latitude')->whereNotNull('current_longitude'));
            })
            ->orderBy('id')
            ->limit($remaining + 1)
            ->get();

        $truncated = $truncated || $sellers->count() > $remaining;

        foreach ($sellers->take($remaining) as $seller) {
            $mobileHere = $seller->isMobileShop() && $seller->hasCurrentLocation();
            $point = $mobileHere
                ? LiveOpsGeo::point($seller->current_latitude, $seller->current_longitude)
                : LiveOpsGeo::point($seller->latitude, $seller->longitude);
            if ($point['lat'] === null) {
                continue;
            }

            $key = 'fresh:'.(int) $seller->id;
            $items[] = [
                'id' => $key,
                'kind' => 'fresh_market',
                'name' => (string) $seller->shop_name,
                'lat' => $point['lat'],
                'lng' => $point['lng'],
                'open' => (bool) $seller->is_active && ! $seller->is_suspended && $seller->isOpenNow(),
                'mobile' => $seller->isMobileShop(),
                'active_jobs' => $storeCounts[$key] ?? 0,
                // ── เพิ่มเติม ──
                'store_id' => (int) $seller->id,
                'live' => $mobileHere && (bool) $seller->live_location_sharing && ! $seller->isLiveLocationStale(),
                'location_at' => $mobileHere ? LiveOpsGeo::iso($seller->location_updated_at) : null,
                'location_label' => $mobileHere ? $seller->location_label : null,
                'rider_delivery' => null,
            ];
        }

        return ['items' => $items, 'truncated' => $truncated];
    }

    // ────────────────────────────────────────────────────────────
    // สถิติ
    // ────────────────────────────────────────────────────────────

    /**
     * สถิติรวม (รูปตามสัญญา snapshot.stats) — งานนับทั้งหมดไม่ติดเพดาน · "วันนี้" = ตั้งแต่เที่ยงคืนเวลาไทย
     * ไรเดอร์นับจากรายชื่อที่โหลดมา (ติดเพดาน riders) · null = หมวดต้นทางอ่านไม่ได้ → ตัวเลขนั้นเป็น null
     *
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array<string, mixed>>|null  $riders
     * @return array<string, mixed>
     */
    private function stats(CarbonInterface $now, array $cfg, ?array $riders, ?int $withoutCoordinates): array
    {
        $counts = ['online' => 0, 'busy' => 0, 'offline' => 0];
        $stale = 0;
        foreach ($riders ?? [] as $r) {
            $a = $r['availability'];
            if (isset($counts[$a])) {
                $counts[$a]++;
            }
            if ($r['stale'] && $a !== 'offline') {
                $stale++;
            }
        }

        $byStatus = RiderJob::query()
            ->whereNotIn('status', RiderJob::TERMINAL_STATUSES)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) AS n')
            ->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();

        $jobsByStatus = [];
        foreach (self::OPEN_STATUSES as $s) {
            $jobsByStatus[$s] = $byStatus[$s] ?? 0;
        }

        $pendingOverSla = RiderJob::query()
            ->where('status', 'pending')
            ->where('created_at', '<', $now->copy()->subMinutes($cfg['pending_sla_minutes']))
            ->count();

        $start = $now->copy()->startOfDay();
        $done = "status IN ('delivered','awaiting_release','completed') AND COALESCE(delivered_at, completed_at) >= ?";

        // แถวที่เกิดเหตุการณ์วันนี้ถูกแตะวันนี้เสมอ → กรองด้วย index updated_at แล้วรวมแบบมีเงื่อนไข
        $row = RiderJob::query()
            ->where('updated_at', '>=', $start)
            ->selectRaw(implode(', ', [
                "SUM(CASE WHEN {$done} THEN 1 ELSE 0 END) AS delivered_today",
                "SUM(CASE WHEN status = 'completed' AND completed_at >= ? THEN 1 ELSE 0 END) AS completed_today",
                "SUM(CASE WHEN status = 'cancelled' AND cancelled_at >= ? THEN 1 ELSE 0 END) AS cancelled_today",
                "SUM(CASE WHEN status = 'failed' AND failed_at >= ? THEN 1 ELSE 0 END) AS failed_today",
                'AVG(CASE WHEN accepted_at >= ? AND accepted_at >= created_at THEN TIMESTAMPDIFF(SECOND, created_at, accepted_at) END) AS avg_accept_seconds',
                'AVG(CASE WHEN delivered_at >= ? AND picked_up_at IS NOT NULL AND delivered_at >= picked_up_at THEN TIMESTAMPDIFF(SECOND, picked_up_at, delivered_at) END) AS avg_delivery_seconds',
                "SUM(CASE WHEN {$done} THEN total_fee ELSE 0 END) AS fees_today",
                "SUM(CASE WHEN {$done} THEN rider_earnings ELSE 0 END) AS rider_earnings_today",
                "SUM(CASE WHEN {$done} THEN shop_bonus ELSE 0 END) AS shop_bonus_today",
                "SUM(CASE WHEN {$done} THEN platform_fee ELSE 0 END) AS platform_fee_today",
            ]), array_fill(0, 10, $start))
            ->first();

        $avgAccept = $row?->avg_accept_seconds;
        $avgDelivery = $row?->avg_delivery_seconds;

        return [
            'riders_online' => $riders === null ? null : $counts['online'],
            'riders_busy' => $riders === null ? null : $counts['busy'],
            'riders_stale' => $riders === null ? null : $stale,
            'jobs_by_status' => $jobsByStatus,
            'pending_over_sla' => $pendingOverSla,
            'delivered_today' => (int) ($row?->delivered_today ?? 0),
            'avg_accept_seconds_today' => $avgAccept !== null ? (int) round((float) $avgAccept) : null,
            'avg_delivery_minutes_today' => $avgDelivery !== null ? round((float) $avgDelivery / 60, 1) : null,
            'delivery_fees_today' => round((float) ($row?->fees_today ?? 0), 2),
            // ── เพิ่มเติม ──
            'riders_offline' => $riders === null ? null : $counts['offline'],
            'riders_tracked' => $riders === null ? null : count($riders),
            'jobs_open' => array_sum($jobsByStatus),
            'jobs_active' => $jobsByStatus['accepted'] + $jobsByStatus['picking_up'] + $jobsByStatus['picked_up'] + $jobsByStatus['delivering'],
            'jobs_without_coordinates' => $withoutCoordinates,
            'created_today' => RiderJob::query()->where('created_at', '>=', $start)->count(),
            'completed_today' => (int) ($row?->completed_today ?? 0),
            'cancelled_today' => (int) ($row?->cancelled_today ?? 0),
            'failed_today' => (int) ($row?->failed_today ?? 0),
            'rider_earnings_today' => round((float) ($row?->rider_earnings_today ?? 0), 2),
            'shop_bonus_today' => round((float) ($row?->shop_bonus_today ?? 0), 2),
            'platform_fee_today' => round((float) ($row?->platform_fee_today ?? 0), 2),
            'today_date' => $start->toDateString(),
            'currency' => 'THB',
        ];
    }

    /**
     * จุดส่งของงานที่สร้างวันนี้ (ปัด 3 ตำแหน่ง ≈ 100 ม.) สำหรับชั้นแผนที่ "ความหนาแน่นความต้องการ" — [[lng, lat], ...]
     *
     * @param  array<string, mixed>  $cfg
     * @return array<int, array{0: float, 1: float}>
     */
    private function demandToday(CarbonInterface $now, array $cfg): array
    {
        $cap = $cfg['caps']['demand_points'];
        if ($cap <= 0) {
            return [];
        }

        $rows = RiderJob::query()
            ->where('created_at', '>=', $now->copy()->startOfDay())
            ->orderByDesc('id')
            ->limit($cap)
            ->get(['delivery_latitude', 'delivery_longitude']);

        $out = [];
        foreach ($rows as $row) {
            if (LiveOpsGeo::valid($row->delivery_latitude, $row->delivery_longitude)) {
                $out[] = [round((float) $row->delivery_longitude, 3), round((float) $row->delivery_latitude, 3)];
            }
        }

        return $out;
    }

    /**
     * ห่อหมวด: พัง = ค่าสำรอง + ชื่อหมวดเข้า degraded (ไม่หลุดข้อความ exception ดิบออกไป)
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @param  T  $fallback
     * @return T
     */
    private function section(string $name, callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            $this->degraded[] = $name;
            Log::warning('LiveOps snapshot: section failed', [
                'section' => $name,
                'error' => SafeLog::exceptionMessage($e),
            ]);

            return $fallback;
        }
    }
}
