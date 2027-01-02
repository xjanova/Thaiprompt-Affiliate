<?php

namespace Tests\Feature\AdminApp;

use App\Http\Controllers\Api\Admin\LiveOps\LiveOpsController;
use App\Models\DeliveryHandover;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\User;
use App\Services\Routing\Polyline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 🛰️ ศูนย์ปฏิบัติการสด (GET /api/admin/live-ops/*) — สิทธิ์ · รูป JSON ตามสัญญา (docs/ADMIN_APP_API.md หัวข้อ 11)
 * · เพดาน · ธงสัญญาณหาย · ตัดงานที่จบแล้ว/พิกัดเสีย · หน้าต่าง recent · รายละเอียดงาน/ไรเดอร์
 *
 * ต้องใช้ MySQL (TIMESTAMPDIFF + enum สถานะงาน) — เวลาถูกตรึงไว้เที่ยงวันเวลาไทย กันขอบวันทำเทสต์เพี้ยน
 */
#[Group('admin-app')]
#[Group('rider')]
class AdminAppLiveOpsTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    private const STORE_LAT = 13.7465;

    private const STORE_LNG = 100.5348;

    private const DROP_LAT = 13.7300;

    private const DROP_LNG = 100.5400;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-10 12:00:00', 'Asia/Bangkok'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminAppWorld();

        parent::tearDown();
    }

    // ────────────────────────────────────────────────────────────
    // สิทธิ์
    // ────────────────────────────────────────────────────────────

    public function test_endpoints_reject_guests_members_and_tokens_without_admin_ability(): void
    {
        $rider = $this->makeRider();
        $job = $this->makeJob(['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $endpoints = [
            '/api/admin/live-ops/snapshot',
            "/api/admin/live-ops/jobs/{$job->id}",
            "/api/admin/live-ops/riders/{$rider->id}",
        ];

        foreach ($endpoints as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }

        $this->actAs($this->makeMember());
        foreach ($endpoints as $uri) {
            $this->getJson($uri)->assertStatus(403)->assertJsonPath('error_code', 'NOT_ADMIN');
        }

        // แอดมินตัวจริงแต่ใช้ token ที่ไม่มี ability admin (เช่น token แอปผู้ใช้) → ห้าม
        Sanctum::actingAs($this->makeAdmin(), ['user']);
        foreach ($endpoints as $uri) {
            $this->getJson($uri)->assertStatus(403)->assertJsonPath('error_code', 'INSUFFICIENT_TOKEN_SCOPE');
        }

        $this->actAs($this->makeAdmin());
        foreach ($endpoints as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonPath('success', true);
        }

        $this->getJson('/api/admin/live-ops/jobs/999999')->assertStatus(404)->assertJsonPath('error_code', 'NOT_FOUND');
        $this->getJson('/api/admin/live-ops/riders/999999')->assertStatus(404)->assertJsonPath('error_code', 'NOT_FOUND');
    }

    // ────────────────────────────────────────────────────────────
    // ภาพรวม
    // ────────────────────────────────────────────────────────────

    public function test_snapshot_matches_contract_flags_stale_and_excludes_terminal_and_bad_coordinates(): void
    {
        // ── ไรเดอร์ ──
        $busy = $this->makeRider(['availability' => 'busy', 'full_name' => 'ไรเดอร์กำลังวิ่ง']);
        $stale = $this->makeRider(['availability' => 'online', 'last_location_update' => now()->subMinutes(5)]);
        $gone = $this->makeRider(['availability' => 'offline', 'last_location_update' => now()->subDays(2)]);
        $zero = $this->makeRider(['last_latitude' => 0, 'last_longitude' => 0]);

        // ── ร้าน ──
        $shopId = $this->makeShop('ร้านกาแฟทดสอบ', self::STORE_LAT, self::STORE_LNG);
        $zeroShopId = $this->makeShop('ร้านไม่มีพิกัด', 0, 0);
        $freshId = $this->makeFreshSeller(['shop_name' => 'แผงผักป้าแดง', 'latitude' => 13.75, 'longitude' => 100.52]);
        $mobileId = $this->makeFreshSeller([
            'shop_name' => 'รถเข็นผลไม้',
            'latitude' => 13.70, 'longitude' => 100.50,
            'is_mobile' => true, 'current_latitude' => 13.7611, 'current_longitude' => 100.5122,
            'location_updated_at' => now()->subMinute(), 'live_location_sharing' => true,
            'is_open' => true, 'opened_at' => now()->subHour(),
        ]);

        // ── งาน ──
        $orderId = $this->makeOrder($shopId);
        $pendingOld = $this->makeJob(['created_at' => now()->subMinutes(10)]);
        $accepted = $this->makeJob([
            'rider_id' => $busy->id, 'status' => 'accepted',
            'source_type' => (new Order)->getMorphClass(), 'source_id' => $orderId,
            'created_at' => now()->subMinutes(10), 'accepted_at' => now()->subMinutes(8),
        ]);
        $awaiting = $this->makeJob([
            'rider_id' => $stale->id, 'status' => RiderJob::STATUS_AWAITING_RELEASE, 'handover_required' => true,
            'created_at' => now()->subHours(31), 'accepted_at' => now()->subHours(31),
            'picked_up_at' => now()->subHours(30)->subMinutes(20), 'delivered_at' => now()->subHours(30),
            'updated_at' => now()->subHours(30),
        ]);
        DeliveryHandover::query()->forceCreate([
            'rider_job_id' => $awaiting->id, 'status' => DeliveryHandover::STATUS_DISPUTED, 'secret' => 'test-secret',
            'disputed_at' => now()->subHours(2),
        ]);
        $completedRecent = $this->makeJob([
            'rider_id' => $busy->id, 'status' => 'completed',
            'created_at' => now()->subMinutes(50), 'picked_up_at' => now()->subMinutes(30),
            'delivered_at' => now()->subMinutes(12), 'completed_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10),
        ]);
        $completedOld = $this->makeJob([
            'rider_id' => $busy->id, 'status' => 'completed',
            'created_at' => now()->subHours(3), 'picked_up_at' => now()->subMinutes(150),
            'delivered_at' => now()->subMinutes(125), 'completed_at' => now()->subHours(2), 'updated_at' => now()->subHours(2),
        ]);
        $cancelledRecent = $this->makeJob([
            'status' => 'cancelled', 'cancelled_at' => now()->subMinutes(5), 'updated_at' => now()->subMinutes(5),
        ]);
        $zeroDrop = $this->makeJob(['delivery_latitude' => 0, 'delivery_longitude' => 0]);

        // telemetry ล่าสุดของไรเดอร์ที่วิ่งงาน (แอปส่งความเร็วเป็น กม./ชม.)
        RiderLocation::create([
            'rider_id' => $busy->id, 'job_id' => $accepted->id, 'latitude' => 13.7563, 'longitude' => 100.5018,
            'heading' => 90, 'speed' => 32, 'accuracy' => 6.5, 'battery_level' => 77, 'recorded_at' => now()->subSeconds(20),
        ]);

        $this->actAs($this->makeAdmin());
        $res = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->assertJsonPath('success', true);

        $res->assertJsonStructure(['data' => [
            'generated_at', 'server_time',
            'riders' => ['*' => ['id', 'name', 'vehicle', 'lat', 'lng', 'heading', 'speed_kmh', 'accuracy_m', 'battery', 'availability', 'stale', 'last_ping_at', 'current_job_id']],
            'stores' => ['*' => ['id', 'kind', 'name', 'lat', 'lng', 'open', 'mobile', 'active_jobs']],
            'jobs' => ['*' => [
                'id', 'code', 'status', 'status_label', 'step', 'rider_id', 'store_name', 'pickup' => ['lat', 'lng'], 'drop' => ['lat', 'lng'],
                'customer_live', 'distance_km', 'distance_source', 'eta_minutes', 'total_fee', 'rider_earnings', 'shop_bonus', 'rider_total',
                'has_route', 'handover_status', 'recent', 'age_seconds', 'alerts',
                'times' => ['created_at', 'offer_sent_at', 'accepted_at', 'picked_up_at', 'delivered_at', 'completed_at', 'cancelled_at', 'failed_at'],
            ]],
            'stats' => ['riders_online', 'riders_busy', 'riders_stale', 'jobs_by_status', 'pending_over_sla', 'delivered_today',
                'avg_accept_seconds_today', 'avg_delivery_minutes_today', 'delivery_fees_today'],
        ]]);

        $data = $res->json('data');
        $this->assertMatchesRegularExpression('/\+07:00$/', $data['server_time']);
        $this->assertSame([], $data['degraded']);

        // ── ไรเดอร์: เกิน 24 ชม. และพิกัด 0,0 ถูกตัด · ธงสัญญาณหาย · telemetry ──
        $riders = collect($data['riders'])->keyBy('id');
        $this->assertEqualsCanonicalizing([$busy->id, $stale->id], $riders->keys()->all());
        $this->assertFalse($riders[$busy->id]['stale']);
        $this->assertTrue($riders[$stale->id]['stale']);
        $this->assertSame('motorcycle', $riders[$busy->id]['vehicle']);
        $this->assertEquals(90, $riders[$busy->id]['heading']);
        $this->assertEquals(32, $riders[$busy->id]['speed_kmh']);
        $this->assertSame(77, $riders[$busy->id]['battery']);
        $this->assertSame($accepted->id, $riders[$busy->id]['current_job_id']);
        $this->assertNull($riders[$stale->id]['current_job_id'], 'awaiting_release ไม่ใช่งานที่กำลังวิ่ง');
        $this->assertArrayNotHasKey($gone->id, $riders->all());
        $this->assertArrayNotHasKey($zero->id, $riders->all());

        // ── ร้าน: กุญแจ shop:/fresh: · ร้านพิกัด 0,0 ถูกตัด · ร้านเคลื่อนที่ใช้ตำแหน่งปัจจุบัน ──
        $stores = collect($data['stores'])->keyBy('id');
        $this->assertTrue($stores->has("shop:{$shopId}"));
        $this->assertFalse($stores->has("shop:{$zeroShopId}"));
        $this->assertSame(1, $stores["shop:{$shopId}"]['active_jobs']);
        $this->assertSame('shop', $stores["shop:{$shopId}"]['kind']);
        $this->assertSame('fresh_market', $stores["fresh:{$freshId}"]['kind']);
        $this->assertTrue($stores["fresh:{$mobileId}"]['mobile']);
        $this->assertTrue($stores["fresh:{$mobileId}"]['open']);
        $this->assertEqualsWithDelta(13.7611, $stores["fresh:{$mobileId}"]['lat'], 0.00001);

        // ── งาน: จบนานแล้ว/พิกัดเสียถูกตัด · จบไม่เกิน 30 นาที = recent ──
        $jobs = collect($data['jobs'])->keyBy('id');
        $this->assertEqualsCanonicalizing(
            [$pendingOld->id, $accepted->id, $awaiting->id, $completedRecent->id, $cancelledRecent->id],
            $jobs->keys()->all(),
        );
        $this->assertSame(0, $jobs[$pendingOld->id]['step']);
        $this->assertSame(1, $jobs[$accepted->id]['step']);
        $this->assertSame(5, $jobs[$awaiting->id]['step']);
        $this->assertSame('awaiting_release', $jobs[$awaiting->id]['status']);
        $this->assertSame(6, $jobs[$completedRecent->id]['step']);
        $this->assertSame(-1, $jobs[$cancelledRecent->id]['step']);
        $this->assertFalse($jobs[$accepted->id]['recent']);
        $this->assertTrue($jobs[$completedRecent->id]['recent']);
        $this->assertTrue($jobs[$cancelledRecent->id]['recent']);
        $this->assertSame('ร้านกาแฟทดสอบ', $jobs[$accepted->id]['store_name']);
        $this->assertSame(600, $jobs[$pendingOld->id]['age_seconds']);
        $this->assertSame('รอไรเดอร์รับงาน', $jobs[$pendingOld->id]['status_label']);
        $this->assertEquals(48, $jobs[$accepted->id]['rider_total']);
        $this->assertNotNull($jobs[$accepted->id]['eta_minutes'], 'มีไรเดอร์ + พิกัดร้าน → มีเวลาถึงร้าน');
        $this->assertSame('disputed', $jobs[$awaiting->id]['handover_status']);

        // ── แจ้งเตือนต่องาน ──
        $this->assertSame(['pending_over_sla'], $jobs[$pendingOld->id]['alerts']);
        $this->assertSame([], $jobs[$accepted->id]['alerts']);
        $this->assertEqualsCanonicalizing(['awaiting_release_long', 'disputed'], $jobs[$awaiting->id]['alerts']);
        $this->assertSame([], $jobs[$completedRecent->id]['alerts']);

        // ── สถิติ (นับจากฐานข้อมูลทั้งหมด ไม่ใช่รายการที่ถูกตัด) ──
        $stats = $data['stats'];
        // ไรเดอร์พิกัด 0,0 ไม่อยู่บนแผนที่ แต่ยังออนไลน์จริง → นับในสถิติ (stale + zero = 2)
        $this->assertSame(2, $stats['riders_online']);
        $this->assertSame(1, $stats['riders_busy']);
        $this->assertSame(1, $stats['riders_stale']);
        $this->assertSame(2, $stats['jobs_by_status']['pending']);
        $this->assertSame(1, $stats['jobs_by_status']['accepted']);
        $this->assertSame(1, $stats['jobs_by_status']['awaiting_release']);
        $this->assertSame(1, $stats['pending_over_sla']);
        $this->assertSame(2, $stats['delivered_today']);
        $this->assertSame(120, $stats['avg_accept_seconds_today']);
        $this->assertEquals(21.5, $stats['avg_delivery_minutes_today']);
        $this->assertEquals(90, $stats['delivery_fees_today']);
        $this->assertSame(1, $stats['jobs_without_coordinates']);
        $this->assertArrayNotHasKey($zeroDrop->id, $jobs->all());
        $this->assertArrayNotHasKey($completedOld->id, $jobs->all());
    }

    public function test_snapshot_caps_rows_and_reports_truncation(): void
    {
        config(['live_ops.caps.riders' => 2, 'live_ops.caps.jobs' => 2]);

        foreach (range(1, 3) as $i) {
            $this->makeRider(['last_location_update' => now()->subSeconds($i)]);
            $this->makeJob();
        }

        $this->actAs($this->makeAdmin());
        $data = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');

        $this->assertCount(2, $data['riders']);
        $this->assertCount(2, $data['jobs']);
        $this->assertTrue($data['truncated']['riders']);
        $this->assertTrue($data['truncated']['jobs']);
        $this->assertFalse($data['truncated']['stores']);
        // สถิตินับทั้งหมดเสมอ แม้รายการถูกตัด
        $this->assertSame(3, $data['stats']['jobs_by_status']['pending']);
    }

    public function test_unreadable_riders_are_null_in_stats_not_zero(): void
    {
        $this->makeRider();
        $this->makeJob();
        $this->actAs($this->makeAdmin());
        Rider::retrieved(fn () => throw new \RuntimeException('riders unreadable'));

        $data = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');

        $this->assertSame(['riders'], $data['degraded']);
        $this->assertSame([], $data['riders']);
        foreach (['riders_online', 'riders_busy', 'riders_stale', 'riders_offline', 'riders_tracked'] as $key) {
            $this->assertArrayHasKey($key, $data['stats']);
            $this->assertNull($data['stats'][$key], $key);
        }
        $this->assertSame(1, $data['stats']['jobs_by_status']['pending'], 'สถิติงานยังอ่านได้ตามปกติ');
    }

    public function test_unreadable_riders_do_not_flag_every_running_job_as_gps_stale(): void
    {
        $running = $this->makeJob(['status' => 'delivering', 'rider_id' => $this->makeRider()->id, 'gps_active' => true]);
        $paused = $this->makeJob(['status' => 'delivering', 'rider_id' => $this->makeRider()->id, 'gps_active' => false]);
        $this->actAs($this->makeAdmin());
        Rider::retrieved(fn () => throw new \RuntimeException('riders unreadable'));

        $data = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');

        $this->assertSame(['riders'], $data['degraded']);
        $alerts = array_column($data['jobs'], 'alerts', 'id');
        $this->assertNotContains('gps_stale', $alerts[$running->id], 'ไม่รู้ว่า GPS เงียบ = ห้ามเตือน');
        $this->assertContains('gps_stale', $alerts[$paused->id], 'ระบบหยุดงานเพราะ GPS หาย ยังต้องเตือน');
    }

    public function test_snapshot_is_cached_and_shared_but_clock_is_fresh(): void
    {
        $this->makeRider();
        $this->actAs($this->makeAdmin());

        $first = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');
        $this->assertCount(1, $first['riders']);

        // แอดมินอีกคนเรียกภายใน TTL → ได้ก้อนเดิม (ไรเดอร์ใหม่ยังไม่โผล่) แต่ server_time เป็นเวลาตอบจริง
        $this->makeRider();
        $this->travel(2)->seconds();
        $this->actAs($this->makeAdmin());
        $second = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');
        $this->assertCount(1, $second['riders']);
        $this->assertSame($first['computed_at'], $second['computed_at']);
        $this->assertNotSame($first['server_time'], $second['server_time']);

        Cache::forget(LiveOpsController::CACHE_KEY);
        $third = $this->getJson('/api/admin/live-ops/snapshot')->assertOk()->json('data');
        $this->assertCount(2, $third['riders']);
    }

    // ────────────────────────────────────────────────────────────
    // รายละเอียดงาน
    // ────────────────────────────────────────────────────────────

    public function test_job_detail_has_route_trail_legs_handover_and_dispatch_timeline(): void
    {
        $route = [[self::STORE_LAT, self::STORE_LNG], [13.7400, 100.5370], [self::DROP_LAT, self::DROP_LNG]];
        $rider = $this->makeRider(['availability' => 'busy', 'last_latitude' => 13.7401, 'last_longitude' => 100.5371]);
        $other = $this->makeRider(['full_name' => 'ไรเดอร์ที่ปฏิเสธ']);

        $job = $this->makeJob([
            'rider_id' => $rider->id, 'status' => 'delivering', 'handover_required' => true,
            'route_polyline' => Polyline::encode($route, 6),
            'created_at' => now()->subMinutes(40), 'offer_sent_at' => now()->subMinutes(39),
            'accepted_at' => now()->subMinutes(38), 'picked_up_at' => now()->subMinutes(20),
            'dispatch_attempts' => [
                ['rider_id' => $other->id, 'sent_at' => now()->subMinutes(39)->toIso8601String(), 'status' => 'rejected', 'responded_at' => now()->subMinutes(39)->addSeconds(15)->toIso8601String()],
                ['rider_id' => $rider->id, 'sent_at' => now()->subMinutes(38)->subSeconds(30)->toIso8601String(), 'status' => 'accepted', 'responded_at' => now()->subMinutes(38)->toIso8601String()],
            ],
        ]);
        DeliveryHandover::query()->forceCreate([
            'rider_job_id' => $job->id, 'status' => DeliveryHandover::STATUS_RIDER_CONFIRMED, 'secret' => 'test-secret',
            'rider_confirmed_at' => now()->subMinute(), 'rider_confirm_distance_m' => 18,
        ]);

        // เส้นทาง GPS 1,200 จุดของงานนี้ + จุดเก่ากว่านโยบายเก็บข้อมูล + จุดของงานอื่น (ต้องไม่ปน)
        $rows = [];
        $start = now()->subMinutes(20);
        foreach (range(0, 1199) as $i) {
            $rows[] = [
                'rider_id' => $rider->id, 'job_id' => $job->id,
                'latitude' => self::STORE_LAT - $i * 0.000005, 'longitude' => self::STORE_LNG + $i * 0.000001,
                'speed' => 28, 'recorded_at' => $start->copy()->addSeconds($i), 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        $rows[] = ['rider_id' => $rider->id, 'job_id' => $job->id, 'latitude' => 13.9, 'longitude' => 100.9, 'speed' => null,
            'recorded_at' => now()->subDays(40), 'created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('rider_locations')->insert($chunk);
        }

        $this->actAs($this->makeAdmin());
        $res = $this->getJson("/api/admin/live-ops/jobs/{$job->id}")->assertOk();

        $res->assertJsonStructure(['data' => [
            'job' => ['id', 'code', 'status', 'step', 'pickup', 'drop', 'alerts', 'times'],
            'detail' => ['id', 'job_number', 'timeline', 'pickup', 'dropoff'],
            'route_polyline', 'route_precision',
            'trail' => ['*' => ['lat', 'lng', 'at', 'speed_kmh']],
            'legs' => ['pickup_straight_km', 'pickup_est_km', 'delivery_km', 'remaining_km', 'remaining_target', 'eta_minutes'],
            'handover',
            'dispatch_attempts' => ['*' => ['rider_id', 'rider_name', 'sent_at', 'status']],
        ]]);

        $data = $res->json('data');
        $this->assertSame($job->id, $data['job']['id']);
        $this->assertSame(4, $data['job']['step']);
        $this->assertSame($job->id, $data['detail']['id']);
        $this->assertSame(Polyline::encode($route, 6), $data['route_polyline']);
        $this->assertSame(6, $data['route_precision']);

        // ย่อเหลือ ≤ 500 จุด เก็บจุดแรก/สุดท้าย · จุดเก่ากว่านโยบายเก็บข้อมูลไม่ถูกอ่าน
        $this->assertLessThanOrEqual(500, count($data['trail']));
        $this->assertGreaterThan(100, count($data['trail']));
        $this->assertEqualsWithDelta(self::STORE_LAT, $data['trail'][0]['lat'], 0.0000001);
        $this->assertEqualsWithDelta(self::STORE_LAT - 1199 * 0.000005, end($data['trail'])['lat'], 0.0000001);
        $this->assertNotContains(13.9, array_column($data['trail'], 'lat'));

        // หลังรับของ: เป้าหมาย = ผู้รับ · ไรเดอร์อยู่บนเส้นทาง → นับตามเส้นทางที่เหลือ
        $legs = $data['legs'];
        $this->assertSame('drop', $legs['remaining_target']);
        $this->assertSame('route', $legs['remaining_method']);
        $this->assertNull($legs['pickup_straight_km']);
        $this->assertEquals(2.4, $legs['delivery_km']);
        $this->assertGreaterThan(0.5, $legs['remaining_km']);
        $this->assertLessThan(2.0, $legs['remaining_km']);
        $this->assertNotNull($legs['eta_minutes']);

        $this->assertSame('rider_confirmed', $data['handover']['status']);
        $this->assertSame(18, $data['handover']['rider_confirm_distance_m']);
        $this->assertArrayNotHasKey('secret', $data['handover']);

        $this->assertSame('ไรเดอร์ที่ปฏิเสธ', $data['dispatch_attempts'][0]['rider_name']);
        $this->assertSame('rejected', $data['dispatch_attempts'][0]['status']);
        $this->assertSame(15, $data['dispatch_attempts'][0]['response_seconds']);
        $this->assertSame('accepted', $data['dispatch_attempts'][1]['status']);

        $steps = collect($data['steps'])->keyBy('key');
        $this->assertSame('done', $steps['picked_up']['state']);
        $this->assertSame('current', $steps['delivered']['state']);
        $this->assertSame(18 * 60, $steps['picked_up']['seconds_from_prev']);
    }

    public function test_job_detail_before_pickup_reports_store_leg_with_road_factor(): void
    {
        // ไรเดอร์อยู่เหนือร้าน ~1.11 กม. (0.01 องศาละติจูด)
        $rider = $this->makeRider(['availability' => 'busy', 'last_latitude' => self::STORE_LAT + 0.01, 'last_longitude' => self::STORE_LNG]);
        $job = $this->makeJob(['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()->subMinutes(2)]);

        $this->actAs($this->makeAdmin());
        $legs = $this->getJson("/api/admin/live-ops/jobs/{$job->id}")->assertOk()->json('data.legs');

        $this->assertSame('store', $legs['remaining_target']);
        $this->assertEqualsWithDelta(1.11, $legs['pickup_straight_km'], 0.02);
        $this->assertEqualsWithDelta($legs['pickup_straight_km'] * $legs['road_factor'], $legs['pickup_est_km'], 0.02);
        $this->assertEquals($legs['pickup_est_km'], $legs['remaining_km']);
        // ความเร็วเฉลี่ยมอเตอร์ไซค์ 25 กม./ชม. (ไม่มี GPS)
        $this->assertSame('average', $legs['speed_source']);
        $this->assertSame((int) ceil($legs['remaining_km'] / 25 * 60), $legs['eta_minutes']);
    }

    // ────────────────────────────────────────────────────────────
    // รายละเอียดไรเดอร์
    // ────────────────────────────────────────────────────────────

    public function test_rider_detail_profile_today_stats_and_trail_window(): void
    {
        $rider = $this->makeRider(['phone' => '0812345678', 'availability' => 'online', 'rating' => 4.8, 'rating_count' => 12]);

        foreach ([0, 1] as $i) {
            $this->makeJob([
                'rider_id' => $rider->id, 'status' => 'completed', 'rider_earnings' => 38, 'shop_bonus' => 10, 'distance_km' => 3,
                'picked_up_at' => now()->subHours(3), 'delivered_at' => now()->subHours(2)->subMinutes($i),
                'completed_at' => now()->subHours(2), 'updated_at' => now()->subHours(2),
            ]);
        }
        // งานเมื่อวาน — ไม่นับ
        $this->makeJob([
            'rider_id' => $rider->id, 'status' => 'completed', 'rider_earnings' => 99,
            'delivered_at' => now()->subDay(), 'completed_at' => now()->subDay(), 'updated_at' => now()->subDay(),
            'created_at' => now()->subDay(),
        ]);

        // 5 จุดใน 30 นาทีล่าสุด (ห่างกันจุดละ ~111 ม.) + 1 จุดเมื่อ 2 ชม. ก่อน (นับระยะวันนี้ แต่ไม่อยู่ในเส้นทาง 30 นาที)
        RiderLocation::create(['rider_id' => $rider->id, 'latitude' => 13.70, 'longitude' => 100.50, 'recorded_at' => now()->subHours(2)]);
        foreach (range(0, 4) as $i) {
            RiderLocation::create([
                'rider_id' => $rider->id, 'latitude' => 13.7563 + $i * 0.001, 'longitude' => 100.5018,
                'speed' => 20, 'recorded_at' => now()->subMinutes(20 - $i),
            ]);
        }

        $this->actAs($this->makeAdmin());
        $res = $this->getJson("/api/admin/live-ops/riders/{$rider->id}")->assertOk();

        $res->assertJsonStructure(['data' => [
            'rider' => ['id', 'name', 'vehicle', 'lat', 'lng', 'availability', 'stale', 'last_ping_at', 'current_job_id', 'phone', 'phone_masked', 'joined_at', 'rating'],
            'today' => ['completed_jobs', 'earnings_total', 'distance_km'],
            'trail' => ['*' => ['lat', 'lng', 'at', 'speed_kmh']],
        ]]);

        $data = $res->json('data');
        $this->assertSame('0812345678', $data['rider']['phone']);
        $this->assertSame('081•••5678', $data['rider']['phone_masked']);
        $this->assertEquals(4.8, $data['rider']['rating']);
        $this->assertSame(2, $data['today']['completed_jobs']);
        $this->assertEquals(96, $data['today']['earnings_total']);
        $this->assertEquals(6, $data['today']['job_distance_km']);
        $this->assertGreaterThan(5, $data['today']['distance_km'], 'ระยะ GPS วันนี้รวมจุดเมื่อ 2 ชม. ก่อน');
        $this->assertCount(5, $data['trail']);
        $this->assertEquals(20, $data['trail'][0]['speed_kmh']);
    }

    // ────────────────────────────────────────────────────────────
    // ตัวช่วย
    // ────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function makeRider(array $attrs = []): Rider
    {
        $user = User::factory()->create(['role' => 'user']);

        $rider = new Rider;
        $rider->forceFill(array_merge([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'online',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'last_latitude' => 13.7563,
            'last_longitude' => 100.5018,
            'last_location_update' => now(),
            'share_location_consent_at' => now(),
            'approved_at' => now(),
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ], $attrs))->save();

        return $rider->fresh();
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function makeJob(array $attrs = []): RiderJob
    {
        $job = new RiderJob;
        $job->forceFill(array_merge([
            'job_type' => 'shop_delivery',
            'title' => 'ส่งสินค้าร้านค้า',
            'status' => 'pending',
            'pickup_address' => 'ร้านทดสอบ ถ.พระราม 1',
            'pickup_contact_name' => 'ร้านทดสอบ',
            'pickup_latitude' => self::STORE_LAT,
            'pickup_longitude' => self::STORE_LNG,
            'delivery_address' => '99 แขวงลุมพินี เขตปทุมวัน กรุงเทพมหานคร 10330',
            'delivery_latitude' => self::DROP_LAT,
            'delivery_longitude' => self::DROP_LNG,
            'distance_km' => 2.4,
            'distance_source' => 'valhalla',
            'total_fee' => 45,
            'rider_earnings' => 38,
            'platform_fee' => 7,
            'shop_bonus' => 10,
            'created_at' => now(),
        ], $attrs))->save();

        return $job->fresh();
    }

    private function makeShop(string $name, float $lat, float $lng): int
    {
        $owner = User::factory()->create(['role' => 'user']);

        return (int) DB::table('vendor_stores')->insertGetId([
            'user_id' => $owner->id,
            'store_name' => $name,
            'store_slug' => 'live-ops-'.$owner->id,
            'status' => 'active',
            'is_active' => true,
            'rider_delivery_enabled' => true,
            'pickup_latitude' => $lat,
            'pickup_longitude' => $lng,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function makeFreshSeller(array $attrs): int
    {
        $owner = User::factory()->create(['role' => 'user']);

        return (int) DB::table('fresh_market_sellers')->insertGetId(array_merge([
            'user_id' => $owner->id,
            'shop_name' => 'ร้านตลาดไทยพร้อม',
            'is_active' => true,
            'is_open' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));
    }

    private function makeOrder(int $storeId): int
    {
        $buyer = User::factory()->create(['role' => 'user']);

        return (int) DB::table('orders')->insertGetId([
            'order_number' => 'ORD-LIVE-'.$buyer->id,
            'user_id' => $buyer->id,
            'store_id' => $storeId,
            'subtotal' => 120,
            'total_amount' => 165,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * ตรวจว่า FreshMarketOrder ยังเป็นคลาส morph ที่ภาพรวมรู้จัก (กันเปลี่ยนชื่อคลาสแล้วกุญแจร้านหายเงียบ)
     */
    public function test_fresh_market_order_morph_class_is_stable(): void
    {
        $this->assertSame(FreshMarketOrder::class, (new FreshMarketOrder)->getMorphClass());
        $this->assertSame(Order::class, (new Order)->getMorphClass());
    }
}
