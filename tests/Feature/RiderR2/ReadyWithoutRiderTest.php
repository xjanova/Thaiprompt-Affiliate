<?php

namespace Tests\Feature\RiderR2;

use App\Events\Marketplace\NoRiderOrderCancelled;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSetting;
use App\Models\Notification;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\FreshMarketService;
use App\Services\RiderGpsTrackingService;
use App\Services\RiderJobService;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;

/**
 * 🛵 (2026-12-22) อาหารพร้อมแล้วแต่ไม่มีงานไรเดอร์ / ไรเดอร์เงียบหน้าร้าน → ต้องไม่ค้างตลอดไป (ต้องใช้ MySQL)
 *
 * ใช้เวลาเดียวกับกติกา "หาไรเดอร์ไม่ได้": 30 นาทีผู้ซื้อยกเลิกได้ · 60 นาทีระบบยกเลิก คืนเงินเต็ม
 */
#[Group('rider-r2')]
class ReadyWithoutRiderTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freshMarketWorld();
        $this->admin = $this->makeAdmin();
    }

    /** @return array{0: FreshMarketOrder, 1: User, 2: RiderJob, 3: User} [ออเดอร์, ผู้ซื้อ, งาน, ร้าน] */
    private function readyOrder(bool $ready = true): array
    {
        [, $sellerUser, $listing] = $this->makeFreshShop();
        $buyer = $this->makeUser('ผู้ซื้อรอไรเดอร์', 1000);
        $order = $this->placeFreshRiderOrder($buyer, $listing);
        $service = app(FreshMarketService::class);
        $service->applyAction($order, 'accept', 'seller', $sellerUser);
        if ($ready) {
            $service->applyAction($order->fresh(), 'ready', 'seller', $sellerUser);
        }

        return [$order->fresh(), $buyer, RiderJob::forSource($order)->latest('id')->first() ?? new RiderJob, $sellerUser];
    }

    private function sweep(): void
    {
        $this->artisan('fresh-market:sweep-orders')->assertSuccessful();
    }

    public function test_order_whose_rider_job_was_cancelled_is_refunded_instead_of_waiting_forever(): void
    {
        Event::fake([NoRiderOrderCancelled::class]);
        [$order, $buyer, $job] = $this->readyOrder();
        $this->travel(20)->minutes();
        app(RiderJobService::class)->cancel($job, 'admin', 'ทดสอบ');
        $this->assertSame(FreshMarketOrder::STATUS_READY, $order->fresh()->order_status);

        // นับจากตอนงานถูกยกเลิก ไม่ใช่ตอนอาหารพร้อม
        Sanctum::actingAs($buyer);
        $this->travel(29)->minutes();
        $this->getJson("/api/v1/fresh-market/orders/{$order->id}")->assertOk()->assertJsonPath('data.buyer_can_cancel', false);
        $this->travel(1)->minutes();
        $this->getJson("/api/v1/fresh-market/orders/{$order->id}")->assertOk()->assertJsonPath('data.buyer_can_cancel', true);

        $this->travel(29)->minutes();
        $this->sweep();
        $this->assertSame(FreshMarketOrder::STATUS_READY, $order->fresh()->order_status);

        $this->travel(1)->minutes();
        $this->sweep();
        $cancelled = $order->fresh();
        $this->assertSame(FreshMarketOrder::STATUS_CANCELLED, $cancelled->order_status);
        $this->assertSame('system', $cancelled->cancelled_by);
        $this->assertEqualsWithDelta(1000.0, $this->walletOf($buyer), 0.001, 'คืนเต็มรวมค่าส่ง');
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'like', '%ไม่มีไรเดอร์%')->count());
        Event::assertDispatchedTimes(NoRiderOrderCancelled::class, 1);

        $this->sweep();
        $this->assertEqualsWithDelta(1000.0, $this->walletOf($buyer), 0.001, 'กวาดซ้ำไม่คืนซ้ำ');
    }

    public function test_buyer_can_cancel_an_order_that_never_got_a_rider_job(): void
    {
        [$order, $buyer, $job] = $this->readyOrder();
        // เรียกไรเดอร์ไม่สำเร็จตั้งแต่แรก
        FreshMarketOrder::whereKey($order->id)->update(['rider_job_id' => null]);
        $job->delete();

        Sanctum::actingAs($buyer);
        $this->travel(29)->minutes();
        $this->postJson("/api/v1/fresh-market/orders/{$order->id}/cancel")->assertStatus(409);
        $this->travel(1)->minutes();
        $this->postJson("/api/v1/fresh-market/orders/{$order->id}/cancel")->assertOk();
        $this->assertEqualsWithDelta(1000.0, $this->walletOf($buyer), 0.001);
    }

    public function test_calling_a_rider_again_restarts_the_clock(): void
    {
        [$order, , $job, $seller] = $this->readyOrder();
        app(RiderJobService::class)->cancel($job, 'admin', 'ทดสอบ');
        $this->travel(50)->minutes();
        app(FreshMarketService::class)->redispatchRider($order->fresh(), $seller, 'seller');
        $new = RiderJob::forSource($order)->latest('id')->firstOrFail();
        $this->assertNotSame((int) $job->id, (int) $new->id);
        app(RiderJobService::class)->cancel($new, 'admin', 'ทดสอบ');

        $this->travel(20)->minutes();
        $this->sweep();
        $this->assertSame(FreshMarketOrder::STATUS_READY, $order->fresh()->order_status);

        $this->travel(41)->minutes();
        $this->sweep();
        $this->assertSame(FreshMarketOrder::STATUS_CANCELLED, $order->fresh()->order_status);
    }

    /** ร้านกดเรียกไรเดอร์แล้วเรียกไม่สำเร็จ (เช่น ปิดระบบไรเดอร์อยู่) = ไม่มีไรเดอร์เพิ่ม → เวลาของผู้ซื้อต้องเดินต่อ */
    public function test_a_failed_call_for_a_rider_does_not_restart_the_clock(): void
    {
        [$order, $buyer, $job, $seller] = $this->readyOrder();
        app(RiderJobService::class)->cancel($job, 'admin', 'ทดสอบ');
        FreshMarketSetting::query()->update(['rider_enabled' => false]);
        FreshMarketSetting::clearCache();

        foreach ([20, 11] as $minutes) {
            $this->travel($minutes)->minutes();
            Sanctum::actingAs($seller);
            $this->postJson("/api/v1/fresh-market/seller/orders/{$order->id}/action", ['action' => 'call_rider'])->assertStatus(422);
        }
        $this->assertSame(1, RiderJob::forSource($order)->count());

        Sanctum::actingAs($buyer);
        $this->getJson("/api/v1/fresh-market/orders/{$order->id}")->assertOk()->assertJsonPath('data.buyer_can_cancel', true);

        $this->travel(29)->minutes();
        $this->sweep();
        $this->assertSame(FreshMarketOrder::STATUS_CANCELLED, $order->fresh()->order_status, '60 นาทีหลังไม่มีไรเดอร์');
        $this->assertEqualsWithDelta(1000.0, $this->walletOf($buyer), 0.001);
    }

    private function riderAtShop(RiderJob $job): Rider
    {
        $rider = $this->onlineRider();
        $rider->forceFill(['availability' => 'busy', 'last_latitude' => 13.7291, 'last_longitude' => 100.5210, 'last_location_update' => now()])->save();
        $job->forceFill(['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now(), 'gps_active' => true])->save();

        return $rider;
    }

    private function gpsWatch(): void
    {
        $this->artisan('rider:gps-watch')->assertSuccessful();
    }

    public function test_rider_who_goes_silent_at_the_shop_loses_the_job_after_the_grace_period(): void
    {
        [, , $job] = $this->readyOrder();
        $rider = $this->riderAtShop($job);

        $this->travel(RiderGpsTrackingService::WAIT_POINT_SILENT_MINUTES - 1)->minutes();
        $this->gpsWatch();
        $this->assertSame((int) $rider->id, (int) $job->fresh()->rider_id, 'รอหน้าร้านเก็บมือถือไว้ในกระเป๋า = ยังไม่คืนงาน');

        $this->travel(2)->minutes();
        $this->gpsWatch();
        $this->assertNull($job->fresh()->rider_id);
        $this->assertSame('pending', $job->fresh()->status, 'กลับไปหาไรเดอร์คนใหม่');
    }

    public function test_rider_waiting_for_food_that_is_not_ready_keeps_the_job(): void
    {
        // เรียกไรเดอร์ตั้งแต่ร้านรับออเดอร์ → ไรเดอร์มาถึงก่อนอาหารเสร็จ
        Setting::set('fresh_market.rider_dispatch_on_accept', '1', 'boolean', 'fresh_market');
        [$order, , $job, $seller] = $this->readyOrder(false);
        $this->assertTrue($job->exists);
        $rider = $this->riderAtShop($job);

        $this->travel(40)->minutes();
        $this->gpsWatch();
        $this->assertSame((int) $rider->id, (int) $job->fresh()->rider_id);

        // อาหารพร้อมแล้ว นับ 30 นาทีจากตอนพร้อม
        app(FreshMarketService::class)->applyAction($order->fresh(), 'ready', 'seller', $seller);
        $this->travel(29)->minutes();
        $this->gpsWatch();
        $this->assertSame((int) $rider->id, (int) $job->fresh()->rider_id);
        $this->travel(2)->minutes();
        $this->gpsWatch();
        $this->assertNull($job->fresh()->rider_id);
    }
}
