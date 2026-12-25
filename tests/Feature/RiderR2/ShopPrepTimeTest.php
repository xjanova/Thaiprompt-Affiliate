<?php

namespace Tests\Feature\RiderR2;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Notification;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\RiderJobService;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;

/**
 * ⏱️ (2026-12-25) ร้านตลาดไทยพร้อมรับออเดอร์พร้อมบอกเวลา + เรียกไรเดอร์ล่วงหน้า (ต้องใช้ MySQL)
 *
 * - กดครั้งเดียว (accept + prep_minutes) = รับ + เริ่มทำ + ตั้งเวลาเรียกไรเดอร์ก่อนของเสร็จ 10 นาที
 * - กดซ้ำทุกทาง (แตะรัว / ปุ่มบนแจ้งเตือน / แอปส่งซ้ำหลังเน็ตกลับมา) = ผลเดิม
 * - ไม่ส่งเวลา (แอปเก่า / เว็บ / LINE) = ทำงานแบบเดิมทุกอย่าง
 */
#[Group('rider-r2')]
class ShopPrepTimeTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    private FreshMarketSeller $seller;

    private User $sellerUser;

    private FreshMarketListing $listing;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freshMarketWorld();
        $this->travelTo(now()->startOfDay()->addHours(11));
        [$this->seller, $this->sellerUser, $this->listing] = $this->makeFreshShop();
        $this->buyer = $this->makeUser('ผู้ซื้อหิวข้าว', 5000);
    }

    private function newOrder(): FreshMarketOrder
    {
        return $this->placeFreshRiderOrder($this->buyer, $this->listing);
    }

    /** @param  array<string, mixed>  $body */
    private function act(FreshMarketOrder $order, string $action, array $body = []): TestResponse
    {
        Sanctum::actingAs($this->sellerUser);

        return $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", ['action' => $action] + $body);
    }

    private function jobs(FreshMarketOrder $order): int
    {
        return RiderJob::forSource($order)->count();
    }

    private function callRiders(): void
    {
        $this->artisan('fresh-market:sweep-orders', ['--only' => 'riders'])->assertSuccessful();
    }

    /** ไรเดอร์กดรับงานของออเดอร์ */
    private function acceptJob(FreshMarketOrder $order): RiderJob
    {
        $rider = $this->onlineRider();
        app(RiderJobService::class)->accept(RiderJob::forSource($order)->latest('id')->firstOrFail(), $rider);

        return RiderJob::forSource($order)->latest('id')->firstOrFail();
    }

    // =====================================================
    // ข้อ 7: รับออเดอร์พร้อมบอกเวลา
    // =====================================================

    public function test_one_tap_accepts_starts_cooking_and_tells_the_buyer_when(): void
    {
        $order = $this->newOrder();

        $this->act($order, 'accept', ['prep_minutes' => 20])
            ->assertOk()
            ->assertJsonPath('data.order_status', 'preparing')
            ->assertJsonPath('data.prep_minutes', 20)
            ->assertJsonPath('data.can_extend_prep', true)
            ->assertJsonPath('data.can_call_rider_early', true)
            ->assertJsonPath('data.can_call_rider', false);

        $order->refresh();
        $this->assertSame('11:20', $order->prep_due_at->format('H:i'));
        $this->assertSame('11:10', $order->rider_call_at->format('H:i'), 'เรียกไรเดอร์ก่อนเสร็จ 10 นาที');
        $this->assertNotNull($order->accepted_at);
        $this->assertNotNull($order->preparing_at);
        $this->assertSame(0, $this->jobs($order), 'ยังไม่ถึงเวลาเรียกไรเดอร์');

        $note = Notification::where('user_id', $this->buyer->id)->where('title', 'like', 'ร้านรับออเดอร์%')->sole();
        $this->assertStringContainsString('11:20 น.', $note->message);

        Sanctum::actingAs($this->buyer);
        $buyerView = $this->getJson("/api/v1/fresh-market/orders/{$order->id}")->assertOk();
        $this->assertNotNull($buyerView->json('data.prep_due_at'));
        $this->assertFalse((bool) $buyerView->json('data.can_extend_prep'));
    }

    public function test_repeated_taps_change_nothing(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 15])->assertOk();
        $before = $order->fresh();

        $this->travel(3)->minutes();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk()->assertJsonPath('data.prep_minutes', 15);
        $after = $order->fresh();

        $this->assertTrue($before->prep_due_at->equalTo($after->prep_due_at));
        $this->assertTrue($before->accepted_at->equalTo($after->accepted_at));
        $this->assertCount(count($before->status_history), $after->status_history);
        $this->assertSame(1, Notification::where('user_id', $this->buyer->id)->where('title', 'like', 'ร้านรับออเดอร์%')->count());

        // เลยขั้นทำไปแล้ว (แอปส่งคำสั่งเก่าที่ค้างอยู่) = ปฏิเสธ ไม่ย้อนสถานะ
        $this->act($order, 'ready')->assertOk();
        $this->act($order, 'accept', ['prep_minutes' => 15])->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->assertSame('ready', $order->fresh()->order_status);
    }

    public function test_old_apps_without_a_time_keep_the_old_flow(): void
    {
        $order = $this->newOrder();

        $this->act($order, 'accept')->assertOk()
            ->assertJsonPath('data.order_status', 'accepted')
            ->assertJsonPath('data.prep_due_at', null)
            ->assertJsonPath('data.can_extend_prep', false)
            ->assertJsonPath('data.can_call_rider_early', false);
        $this->travel(30)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order));

        // บอกเวลาทีหลังได้ (เช่น กดรับจาก LINE แล้วมาตั้งเวลาในแอป) โดยไม่แจ้งผู้ซื้อว่า "รับออเดอร์" ซ้ำ
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk()->assertJsonPath('data.order_status', 'preparing');
        $this->assertSame('11:40', $order->fresh()->prep_due_at->format('H:i'));
        $this->assertSame(1, Notification::where('user_id', $this->buyer->id)->where('title', 'like', 'ร้านรับออเดอร์%')->count());
    }

    public function test_time_is_validated_and_never_beyond_the_buyer_cancel_rule(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 0])->assertStatus(422);
        $this->act($order, 'accept', ['prep_minutes' => 'abc'])->assertStatus(422);
        $this->assertSame('pending', $order->fresh()->order_status);

        $this->act($order, 'accept', ['prep_minutes' => 120])->assertOk()->assertJsonPath('data.prep_minutes', 45);
        $this->assertSame('11:45', $order->fresh()->prep_due_at->format('H:i'));
    }

    public function test_another_shop_cannot_touch_the_order(): void
    {
        $order = $this->newOrder();
        [, $stranger] = $this->makeFreshShop();
        Sanctum::actingAs($stranger);

        foreach (['accept', 'extend_prep', 'call_rider'] as $action) {
            $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", ['action' => $action, 'prep_minutes' => 10])->assertStatus(404);
        }
        $this->assertSame('pending', $order->fresh()->order_status);
    }

    // =====================================================
    // ข้อ 8: เรียกไรเดอร์ล่วงหน้า
    // =====================================================

    public function test_rider_is_called_ahead_exactly_once(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk();

        $this->travel(9)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order));

        $this->travel(1)->minutes();
        $this->callRiders();
        $this->callRiders();
        $this->assertSame(1, $this->jobs($order));

        $order->refresh();
        $this->assertSame('preparing', $order->order_status);
        $this->assertNull($order->rider_call_at);
        $this->assertNotNull($order->rider_job_id);

        // กดพร้อม = ใช้งานเดิม ไม่สร้างงานซ้ำ
        $this->act($order, 'ready')->assertOk()->assertJsonPath('data.order_status', 'ready');
        $this->assertSame(1, $this->jobs($order));
    }

    public function test_short_cooking_calls_the_rider_right_away(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk()->assertJsonPath('data.can_call_rider_early', false);
        $this->assertSame(1, $this->jobs($order));
    }

    public function test_ready_before_the_planned_time_calls_the_rider_then(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 30])->assertOk();
        $this->travel(5)->minutes();
        $this->act($order, 'ready')->assertOk();

        $this->assertSame(1, $this->jobs($order));
        $this->assertNull($order->fresh()->rider_call_at);
        $this->travel(20)->minutes();
        $this->callRiders();
        $this->assertSame(1, $this->jobs($order));
    }

    public function test_lead_time_zero_turns_the_early_call_off(): void
    {
        Setting::set('fresh_market.rider_call_lead_minutes', '0', 'integer', 'fresh_market');
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk();
        $this->travel(15)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order));

        $this->act($order, 'ready')->assertOk();
        $this->assertSame(1, $this->jobs($order));
    }

    public function test_cancelled_order_never_gets_a_rider(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk();
        $this->act($order, 'cancel', ['reason' => 'ของหมด'])->assertOk();
        $this->travel(15)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order));
        $this->assertNull($order->fresh()->rider_call_at);
    }

    public function test_failed_early_call_is_silent_and_ready_reports_it(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk();
        $this->seller->forceFill(['latitude' => null, 'longitude' => null])->save();

        $this->travel(10)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order));
        $this->assertSame(0, Notification::where('user_id', $this->sellerUser->id)->where('title', 'like', '%ไรเดอร์%')->count());
        $this->assertTrue($order->fresh()->sellerCanCallRiderEarly(), 'ร้านยังกดเรียกเองได้');

        $this->act($order, 'ready')->assertOk()->assertJsonPath('data.can_call_rider', true);
        $this->assertGreaterThan(0, Notification::where('user_id', $this->sellerUser->id)->where('title', 'like', '%ไรเดอร์%')->count());
    }

    public function test_shop_can_call_a_rider_while_still_cooking(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 30])->assertOk();

        $this->act($order, 'call_rider')->assertOk()
            ->assertJsonPath('data.order_status', 'preparing')
            ->assertJsonPath('data.can_call_rider_early', false);
        $this->act($order, 'call_rider')->assertStatus(409)->assertJsonPath('code', 'RIDER_JOB_ACTIVE');

        $this->travel(25)->minutes();
        $this->callRiders();
        $this->assertSame(1, $this->jobs($order));
    }

    public function test_heavy_goods_wait_for_the_shop_to_agree_to_the_surcharge(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk();
        $order->forceFill(['rider_package_weight_kg' => 60])->save();
        $this->assertTrue(app(\App\Services\Rider\RiderSenderBoostService::class)->needsShopDecision($order->fresh()));

        $this->travel(10)->minutes();
        $this->callRiders();
        $this->assertSame(0, $this->jobs($order), 'ห้ามหักค่าของหนักจากร้านโดยร้านไม่ได้กดเอง');
        $this->assertEquals(0, (float) $order->fresh()->rider_bonus_amount);
    }

    // =====================================================
    // ขอเวลาเพิ่ม + บอกไรเดอร์
    // =====================================================

    public function test_extra_time_moves_the_due_time_and_the_rider_call(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 20])->assertOk();
        $this->travel(5)->minutes();

        $this->act($order, 'extend_prep', ['prep_minutes' => 5])->assertOk()->assertJsonPath('data.prep_minutes', 25);
        $order->refresh();
        $this->assertSame('11:25', $order->prep_due_at->format('H:i'));
        $this->assertSame('11:15', $order->rider_call_at->format('H:i'));
        $this->assertSame(1, Notification::where('user_id', $this->buyer->id)->where('title', 'like', '%ขอเวลาอีกนิด%')->count());

        // เลยเวลาแล้ว = นับจากตอนนี้ · ไม่เกิน 45 นาทีจากตอนรับ
        $this->travel(25)->minutes();
        $this->act($order, 'extend_prep')->assertOk();
        $this->assertSame('11:35', $order->fresh()->prep_due_at->format('H:i'));
        $this->act($order, 'extend_prep', ['prep_minutes' => 60])->assertOk();
        $this->assertSame('11:45', $order->fresh()->prep_due_at->format('H:i'));
        $this->act($order, 'extend_prep')->assertStatus(409)->assertJsonPath('code', 'PREP_TIME_LIMIT');
    }

    public function test_extra_time_needs_a_running_clock(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'extend_prep')->assertStatus(409)->assertJsonPath('code', 'PREP_TIME_NOT_SET');
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk();
        $this->act($order, 'ready')->assertOk();
        $this->act($order, 'extend_prep')->assertStatus(409)->assertJsonPath('code', 'PREP_TIME_NOT_SET');
    }

    public function test_assigned_rider_sees_when_the_food_is_ready(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk();
        $job = $this->acceptJob($order);
        $riderUser = $job->rider->user;

        Sanctum::actingAs($riderUser);
        $this->getJson("/api/v1/rider/jobs/{$job->id}")->assertOk()
            ->assertJsonPath('data.job.shop_prep.ready', false)
            ->assertJsonPath('data.job.shop_prep.due_at', $order->fresh()->prep_due_at->toIso8601String());

        $this->act($order, 'extend_prep')->assertOk();
        $this->assertSame(1, Notification::where('user_id', $riderUser->id)->where('title', 'ร้านขอเวลาเพิ่ม')->count());

        $this->act($order, 'ready')->assertOk();
        $this->assertSame(1, Notification::where('user_id', $riderUser->id)->where('title', 'ของพร้อมแล้ว')->count());
        $this->assertStringContainsString(
            'ไรเดอร์กำลังไปรับ',
            Notification::where('user_id', $this->buyer->id)->where('title', 'like', '%พร้อมแล้ว')->sole()->message
        );

        Sanctum::actingAs($riderUser);
        $this->getJson("/api/v1/rider/jobs/{$job->id}")->assertOk()->assertJsonPath('data.job.shop_prep.ready', true);
    }

    public function test_rider_arriving_early_can_get_the_pickup_code_while_the_shop_cooks(): void
    {
        $order = $this->newOrder();
        $this->act($order, 'accept', ['prep_minutes' => 10])->assertOk();
        $job = $this->acceptJob($order);
        app(RiderJobService::class)->markPickingUp($job, $job->rider);

        Sanctum::actingAs($this->sellerUser);
        $this->getJson("/api/v1/seller/rider-pickup/fresh-market/{$order->id}")->assertOk();
    }

    public function test_admin_can_set_the_lead_time(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.fresh-market.settings'))->assertOk()->assertSee('market[rider_call_lead_minutes]', false);
    }
}
