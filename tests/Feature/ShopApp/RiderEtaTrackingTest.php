<?php

namespace Tests\Feature\ShopApp;

use App\Models\FreshMarketSeller;
use App\Models\Notification;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderGpsTrackingService;
use App\Support\RiderEta;
use App\Support\RiderWebUi;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * ⏱️ (2026-12-23) เวลาถึงของไรเดอร์ + พิกัดหยาบ (eta-3 ถึง eta-7, eta-11, eta-13) — ต้องใช้ MySQL
 *
 * - ก่อนรับของบอกเวลาถึงร้าน หลังรับของบอกเวลาถึงจุดส่ง · ตำแหน่งเก่า/งานจบ/ไม่ยินยอม = ไม่บอก
 * - หน้าชำระเงินได้ช่วงเวลา (เตรียมของ + ไปร้าน + วิ่งส่ง) ไม่ใช่เวลาวิ่งส่งอย่างเดียว
 * - พิกัดคลาดเคลื่อนเกิน 1 กม. ไม่ถือเป็นตำแหน่ง · แอปที่ไม่ส่ง accuracy ใช้ได้เหมือนเดิม
 */
class RiderEtaTrackingTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    /** ห่างร้าน (13.7291, 100.5210) ~2.2 กม. */
    private const AWAY = ['last_latitude' => 13.7491, 'last_longitude' => 100.5210];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Setting::set('rider.avg_speed_kmh', '25', 'float', 'rider');
        Setting::set('rider.road_factor', '1.3', 'float', 'rider');
    }

    // =====================================================
    // เวลาถึงบนแผนที่ติดตาม
    // =====================================================

    public function test_eta_targets_the_shop_before_pickup_and_the_buyer_after(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        // 2.22 กม. × 1.3 ÷ 25 × 60 = 6.94 → 7 นาที
        $this->riderLocation($buyer, $order)->assertJsonPath('data.eta_minutes', 7)->assertJsonPath('data.eta_target', 'pickup');
        $this->trackLocation($job)->assertJsonPath('eta_minutes', 7)->assertJsonPath('eta_target', 'pickup');

        $job->forceFill(['status' => 'delivering', 'picked_up_at' => now()])->save();
        $expected = RiderEta::between(13.7491, 100.5210, self::DROP_LAT, self::DROP_LNG);
        $this->assertNotSame(7, $expected);
        $this->riderLocation($buyer, $order)->assertJsonPath('data.eta_minutes', $expected)->assertJsonPath('data.eta_target', 'dropoff');
        $this->trackLocation($job)->assertJsonPath('eta_target', 'dropoff');
    }

    public function test_no_eta_when_position_is_old_consent_missing_or_job_finished(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        Rider::whereKey($rider->id)->update(['last_location_update' => now()->subMinutes(6)]);
        $this->riderLocation($buyer, $order)->assertJsonPath('data.eta_minutes', null)->assertJsonPath('data.eta_target', null);

        // ถอนความยินยอมแชร์ตำแหน่ง → เวลาถึงต้องหายด้วย (เวลาบอกระยะห่างได้)
        Rider::whereKey($rider->id)->update(['last_location_update' => now(), 'share_location_consent_at' => null]);
        $this->riderLocation($buyer, $order)->assertJsonPath('data.eta_minutes', null)->assertJsonPath('data.rider_location', null);
        $this->assertNull(RiderEta::forJob($job->fresh())['eta_minutes']);

        Rider::whereKey($rider->id)->update(['share_location_consent_at' => now()]);
        $job->forceFill(['status' => 'completed', 'picked_up_at' => now(), 'completed_at' => now()])->save();
        $this->riderLocation($buyer, $order)->assertJsonPath('data.eta_minutes', null);
        $this->trackLocation($job)->assertJsonPath('eta_minutes', null)->assertJsonPath('is_active', false);

        // คนอื่นดูตำแหน่ง/เวลาถึงของออเดอร์นี้ไม่ได้
        Sanctum::actingAs(User::factory()->create());
        $this->assertContains($this->getJson("/api/v1/orders/shop/{$order->id}/rider-location")->getStatusCode(), [403, 404]);
    }

    public function test_merchant_order_payload_carries_the_same_eta(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $summary = app(\App\Services\Shop\ShopPresenter::class)->riderSummary($order->fresh());
        $this->assertSame(7, $summary['eta_minutes']);
        $this->assertSame('pickup', $summary['eta_target']);
    }

    // =====================================================
    // ช่วงเวลาได้ของที่หน้าชำระเงิน
    // =====================================================

    public function test_quote_gives_a_range_that_includes_preparation_and_rider_travel(): void
    {
        config(['rider.eta' => ['prep_minutes_food' => 15, 'prep_minutes_parcel' => 10, 'rider_to_shop_minutes' => 10]]);
        $fees = app(DeliveryFeeCalculator::class);

        $food = $fees->quoteForDistance(5.0, new FreshMarketSeller);
        // วิ่งส่ง 5 ÷ 25 × 60 = 12 (+ รับของ 5 = 17) · เร็วสุด max(15,10)+12 = 27 → 25 · ช้าสุด 15+10+12+5 = 42 → 45
        $this->assertSame(17, $food['estimated_duration_minutes'], 'ค่าเดิมต้องไม่เปลี่ยน (แอปรุ่นเก่า)');
        $this->assertSame([15, 10, 25, 45], [$food['prep_minutes'], $food['rider_to_shop_minutes'], $food['eta_min_minutes'], $food['eta_max_minutes']]);

        $parcel = $fees->quoteForDistance(5.0);
        $this->assertSame([10, 20, 40], [$parcel['prep_minutes'], $parcel['eta_min_minutes'], $parcel['eta_max_minutes']]);
        $this->assertGreaterThan($parcel['estimated_duration_minutes'], $parcel['eta_max_minutes']);
    }

    // =====================================================
    // พิกัดหยาบ
    // =====================================================

    public function test_coarse_ping_is_not_used_as_a_position(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);
        Rider::whereKey($rider->id)->update(['last_location_update' => now()->subMinutes(3)]);

        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7291, 'longitude' => 100.5210, 'accuracy' => 1800])
            ->assertOk()
            ->assertJsonPath('data.location_ignored', true)
            ->assertJsonPath('data.ignored_reason', 'low_accuracy');

        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(13.7491, (float) $fresh->last_latitude, 0.00001, 'ตำแหน่งเดิมต้องไม่ถูกทับ');
        $this->assertTrue($fresh->last_location_update->lt(now()->subMinutes(2)), 'ไม่ต่ออายุตำแหน่ง');
        $this->assertSame(0, $this->voiceCount($seller, 'seller_rider_near') + $this->voiceCount($seller, 'seller_rider_arrived'));
        $this->assertSame(1, RiderLocation::where('job_id', $job->id)->count(), 'เก็บประวัติไว้ตรวจสอบ');

        // ค่าคลาดเคลื่อนเพี้ยนมากๆ ต้องไม่ทำให้คำขอล้ม
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7291, 'longitude' => 100.5210, 'accuracy' => 9.9e12])->assertOk();
    }

    public function test_ping_without_accuracy_or_with_normal_accuracy_still_works(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        Sanctum::actingAs($rider->user);
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7391, 'longitude' => 100.5210, 'accuracy' => 1000])
            ->assertOk()->assertJsonPath('data.location_ignored', false);
        $this->assertEqualsWithDelta(13.7391, (float) $rider->fresh()->last_latitude, 0.00001);

        // แอปรุ่นเก่าไม่ส่ง accuracy → ใช้เป็นตำแหน่งและแจ้งร้านว่าถึงแล้วเหมือนเดิม
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.72915, 'longitude' => 100.52105])
            ->assertOk()->assertJsonPath('data.location_ignored', false);
        $this->assertSame(1, $this->voiceCount($seller, 'seller_rider_arrived'));
    }

    public function test_coarse_pings_do_not_count_as_a_lost_rider(): void
    {
        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $this->travel(15)->minutes();
        (new RiderGpsTrackingService)->recordRiderLocation($rider->fresh(), ['latitude' => 13.76, 'longitude' => 100.52, 'accuracy' => 3000]);
        $this->artisan('rider:gps-watch')->assertSuccessful();

        $this->assertSame((int) $rider->id, (int) $job->fresh()->rider_id, 'เครื่องยังติดต่อได้ ห้ามปลดงานและนับเป็นการยกเลิก');
        $this->assertSame(0, (int) $rider->fresh()->cancelled_jobs);
    }

    public function test_rider_with_only_coarse_location_cannot_go_online(): void
    {
        $rider = $this->makeRider();
        $rider->forceFill(['availability' => 'offline', 'last_location_update' => now()->subHours(3), 'profile_image' => 'riders/p.jpg'])->save();
        Sanctum::actingAs($rider->user);

        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7291, 'longitude' => 100.5210, 'accuracy' => 2500])->assertOk();

        try {
            app(\App\Services\RiderAccountService::class)->setAvailability($rider->fresh(), 'online');
            $this->fail('ต้องเปิดรับงานไม่ได้เมื่อมีแต่พิกัดหยาบ');
        } catch (\App\Exceptions\RiderJobException $e) {
            $this->assertSame('LOCATION_NOT_PRECISE', $e->errorCode);
            $this->assertStringContainsString('ตำแหน่งที่แม่นยำ', $e->getMessage());
        }

        // เปิดตำแหน่งแม่นยำแล้ว → เปิดรับงานได้
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7291, 'longitude' => 100.5210, 'accuracy' => 15])->assertOk();
        app(\App\Services\RiderAccountService::class)->setAvailability($rider->fresh(), 'online');
        $this->assertSame('online', $rider->fresh()->availability);
    }

    public function test_too_far_scan_explains_imprecise_location_at_shop_and_door(): void
    {
        // รับของที่ร้าน: ไกลร้าน → 422 บอกระยะ (ห้าม 500) · ตำแหน่งปกติไม่มีคำแนะนำเกิน
        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'picking_up', 'accepted_at' => now()]);
        $far = ['code' => '123456', 'latitude' => 13.7491, 'longitude' => 100.5210];
        Sanctum::actingAs($rider->user);
        $message = $this->postJson("/api/v1/rider/jobs/{$job->id}/pickup/scan", $far)
            ->assertStatus(422)->assertJsonPath('code', 'TOO_FAR_FROM_PICKUP')->json('message');
        $this->assertStringNotContainsString('ตำแหน่งที่แม่นยำ', $message);

        // เครื่องส่งแต่พิกัดหยาบ → บอกวิธีแก้
        Rider::whereKey($rider->id)->update(['last_location_update' => now()->subMinutes(10)]);
        $this->postJson('/api/v1/rider/location', ['latitude' => 13.7491, 'longitude' => 100.5210, 'accuracy' => 1800])->assertOk();
        $message = $this->postJson("/api/v1/rider/jobs/{$job->id}/pickup/scan", $far)->assertStatus(422)->json('message');
        $this->assertStringContainsString('ตำแหน่งที่แม่นยำ', $message);

        // ส่งมอบให้ผู้ซื้อ: เหมือนกัน
        [$order2, $buyer2] = $this->makeDeferredShopOrder();
        $rider2 = $this->makeRider();
        $job2 = $this->makeHandoverJob($order2, $rider2);
        Rider::whereKey($rider2->id)->update(['last_location_update' => now()->subMinutes(10)]);
        $token = $this->buyerGet($buyer2, $order2)->json('data.handover.qr_token');
        Sanctum::actingAs($rider2->user);
        $this->postJson('/api/v1/rider/location', self::FAR + ['accuracy' => 1800])->assertOk();
        $message = $this->riderScan($rider2, $job2, ['token' => $token] + self::FAR)
            ->assertStatus(422)->assertJsonPath('code', 'TOO_FAR_FROM_DROPOFF')->json('message');
        $this->assertStringContainsString('ตำแหน่งที่แม่นยำ', $message);
    }

    // =====================================================
    // นำทาง + หน้าเว็บ
    // =====================================================

    public function test_directions_use_the_riders_vehicle(): void
    {
        $this->assertStringContainsString('travelmode=two-wheeler', RiderWebUi::directionsUrl(13.7, 100.5, null, 'motorcycle'));
        $this->assertStringContainsString('travelmode=driving', RiderWebUi::directionsUrl(13.7, 100.5, null, 'car'));
        $this->assertStringContainsString('travelmode=driving', RiderWebUi::directionsUrl(13.7, 100.5));

        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeHandoverJob($order, $rider);
        $this->actingAs($rider->user)->get(route('user.rider.jobs.show', $job))->assertOk()->assertSee('travelmode=two-wheeler', false);
        $this->actingAs($rider->user)->get(route('user.rider.jobs', ['tab' => 'current']))->assertOk();
    }

    public function test_tracking_and_order_pages_render_with_eta(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->riderAway();
        $job = $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $html = (string) $this->get(route('taladsod.track.show', $job->tracking_token))->assertOk()->getContent();
        $this->assertStringContainsString('get leg()', $html);
        $this->assertStringContainsString("this.leg === 'pickup' ? 'ร้าน' : 'จุดส่ง'", $html);
        $this->assertStringNotContainsString('ไรเดอร์อยู่ห่างคุณ', $html, 'ร้านก็เปิดหน้านี้ ห้ามพูดกับผู้ซื้ออย่างเดียว');
        $this->assertMatchesRegularExpression('/etaMinutes(\\\\u0022|"|\\\\"):7/', $html, 'เปิดหน้ามาเห็นเวลาถึงร้านทันที');

        $html = (string) $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()->getContent();
        $this->assertStringContainsString('eta_minutes', $html);
        $this->assertStringContainsString('retryLater', $html, 'เน็ตหลุดครั้งเดียวต้องลองใหม่ ไม่ใช่หยุดถาวร');
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    private function riderAway(): Rider
    {
        $rider = $this->onlineRider();
        $rider->forceFill(self::AWAY + ['last_location_update' => now()])->save();

        return $rider->fresh();
    }

    private function riderLocation(User $buyer, $order)
    {
        Sanctum::actingAs($buyer);

        return $this->getJson("/api/v1/orders/shop/{$order->id}/rider-location")->assertOk();
    }

    private function trackLocation(RiderJob $job)
    {
        return $this->getJson(route('taladsod.track.location', $job->tracking_token))->assertOk();
    }

    private function voiceCount(User|int $user, string $voice): int
    {
        return Notification::where('user_id', $user instanceof User ? $user->id : $user)->where('data->voice', $voice)->count();
    }
}
