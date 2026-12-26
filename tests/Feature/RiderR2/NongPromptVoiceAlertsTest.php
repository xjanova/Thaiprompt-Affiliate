<?php

namespace Tests\Feature\RiderR2;

use App\Models\Notification;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\RiderGpsTrackingService;
use App\Services\VoiceAlerts\OrderVoiceAlertService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;

/**
 * 🔊 เสียงน้องพร้อมตามสถานการณ์จริง (OrderVoiceAlertService)
 *
 * - ไรเดอร์ใกล้ร้าน → ร้าน "เตรียมของ" + ไรเดอร์ "ใกล้ถึงร้าน" ครั้งเดียว
 * - ไรเดอร์ถึงจุดส่ง (งานส่งมอบด้วยรหัส) → ผู้ซื้อ "สแกน QR / บอกรหัส 6 หลัก" ข้ามขั้นใกล้ถึง
 * - อยู่ไกล / พิกัดคลาดเคลื่อนมาก → ไม่แจ้ง
 * - ร้านไม่กดรับ → เตือนทุกนาที → ด่วน + บอกผู้ซื้อ → ครบเวลาแจ้งผู้ซื้อ · ร้านรับแล้วหยุดตาม
 *   (ร้านปิด/เปิดใหม่ + ช่องเสียงปลุก ดู tests/Feature/ShopApp/OrderAlarmPushTest)
 */
#[Group('rider-r2')]
class NongPromptVoiceAlertsTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_rider_near_shop_alerts_seller_and_rider_once(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $rider = $this->onlineRider();
        $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'accepted', 'accepted_at' => now()]);

        // ~500 ม. เหนือร้าน (13.7291, 100.5210)
        $ping = ['latitude' => 13.7336, 'longitude' => 100.5210, 'accuracy' => 12];
        app(RiderGpsTrackingService::class)->recordRiderLocation($rider, $ping);
        app(RiderGpsTrackingService::class)->recordRiderLocation($rider->fresh(), $ping);

        $this->assertSame(1, $this->voiceCount($seller, 'seller_rider_near'));
        $this->assertSame(1, $this->voiceCount((int) $rider->user_id, 'rider_near_shop'));
        $this->assertSame(0, $this->voiceCount($seller, 'seller_rider_arrived'));

        // ถึงร้าน → ร้านได้ "ไรเดอร์มาถึงแล้ว" อีกหนึ่งครั้ง
        app(RiderGpsTrackingService::class)->recordRiderLocation($rider->fresh(), ['latitude' => 13.72915, 'longitude' => 100.52105]);
        $this->assertSame(1, $this->voiceCount($seller, 'seller_rider_arrived'));
    }

    public function test_arriving_at_drop_on_handover_job_asks_buyer_to_scan_or_tell_code(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->onlineRider();
        $this->makeOpenShopJob($order, [
            'rider_id' => $rider->id,
            'status' => 'delivering',
            'accepted_at' => now(),
            'picked_up_at' => now(),
            'handover_required' => true,
        ]);

        app(RiderGpsTrackingService::class)->recordRiderLocation($rider, self::NEAR);

        $this->assertSame(1, $this->voiceCount($buyer, 'buyer_handover_ready'));
        $this->assertSame(0, $this->voiceCount($buyer, 'buyer_rider_near'), 'ถึงแล้ว = ไม่แจ้งใกล้ถึงซ้อน');

        $note = Notification::where('user_id', $buyer->id)->where('data->voice', 'buyer_handover_ready')->first();
        $this->assertSame('handover_nearby', $note->type);
        $this->assertSame('order-handover', $note->data['screen']);
        $this->assertSame('shop', $note->data['source']);
        $this->assertSame((int) $order->id, (int) $note->data['order_id']);
    }

    public function test_far_or_inaccurate_location_sends_nothing(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $rider = $this->onlineRider();
        $this->makeOpenShopJob($order, ['rider_id' => $rider->id, 'status' => 'delivering', 'picked_up_at' => now()]);

        app(RiderGpsTrackingService::class)->recordRiderLocation($rider, ['latitude' => 13.7500, 'longitude' => 100.5300]);
        app(RiderGpsTrackingService::class)->recordRiderLocation($rider->fresh(), self::NEAR + ['accuracy' => 400]);

        $this->assertSame(0, Notification::where('user_id', $buyer->id)->whereNotNull('data->voice')->count());
    }

    /**
     * กติกาใหม่ (2026-12-23): ร้านเปิดอยู่ = เตือนทุกนาที (เดิมเตือนแค่นาทีที่ 2 / 5 / 9) · ใช้แถวแจ้งเตือนเดิมซ้ำ
     */
    public function test_unaccepted_shop_order_reminds_seller_then_tells_buyer(): void
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder();
        $order->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        OrderItem::where('order_id', $order->id)->update(['status' => 'pending']);

        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame(0, $this->voiceCount($seller, 'seller_order_reminder'), 'นาทีแรกเพิ่งได้แจ้งเตือนออเดอร์ใหม่');

        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame(1, $this->voiceCount($seller, 'seller_order_reminder'));

        $this->travel(11)->minutes(); // นาทีที่ 12 = ใกล้หมดเวลา (15 − 3)
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame(1, $this->voiceCount($seller, 'seller_order_urgent'));
        $this->assertSame(1, $this->voiceCount($buyer, 'buyer_shop_slow'));
        $this->assertSame(0, $this->voiceCount($seller, 'seller_order_reminder'), 'เตือนซ้ำใช้แถวเดิม ไม่เพิ่มแถวใหม่');

        $this->travel(3)->minutes(); // นาทีที่ 15 = ครบเวลา
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame(1, $this->voiceCount($buyer, 'buyer_shop_timeout'));
        $this->assertSame(1, $this->voiceCount($buyer, 'buyer_shop_slow'));
        $this->assertSame('paid', $order->fresh()->status, 'ไม่ยกเลิกเอง — ผู้ซื้อเลือกรอต่อหรือยกเลิกได้');
    }

    public function test_accepted_order_is_no_longer_chased(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $order->forceFill(['status' => 'processing', 'paid_at' => now()])->save();
        OrderItem::where('order_id', $order->id)->update(['status' => 'processing']);

        $this->travel(6)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();

        $this->assertSame(0, Notification::where('user_id', $seller->id)->whereNotNull('data->voice')->count());
    }

    /**
     * ตารางเตือนใหม่ (2026-12-23) แทนนาทีที่ 2 / 5 / 9: ทุกนาทีถึงนาทีที่ 15 แล้วทุก 3 นาที จนครบ 2 ชั่วโมง
     */
    public function test_accept_stage_schedule(): void
    {
        $slot = fn (int $minute, bool $reopened = false) => OrderVoiceAlertService::reminderSlot($minute, $reopened);
        $this->assertNull($slot(0), 'เพิ่งได้แจ้งเตือนออเดอร์ใหม่');
        $this->assertSame(0, $slot(0, true), 'ร้านเพิ่งกลับมาเปิด เตือนทันที');
        $this->assertSame(range(1, 15), array_map($slot, range(1, 15)));
        $this->assertSame([15, 15, 18, 18, 18, 21], array_map($slot, range(16, 21)));
        $this->assertSame(120, $slot(120));
        // เกิน 2 ชั่วโมง: ทุก 60 นาที จนถึงอายุสูงสุดที่ยังตาม
        $this->assertSame([120, 120, 180, 180, 240], array_map($slot, [121, 179, 180, 239, 240]));
        $this->assertSame(4320, $slot(4320));
        $this->assertNull($slot(4321));
        $this->assertNull(OrderVoiceAlertService::reminderSlot(300, false, null), 'ช่วงที่งดเตือน');

        $this->assertSame('reminder', OrderVoiceAlertService::sellerStage(11, 15));
        $this->assertSame('urgent', OrderVoiceAlertService::sellerStage(12, 15));
        $this->assertSame('timeout', OrderVoiceAlertService::sellerStage(15, 15));
        $this->assertSame('late', OrderVoiceAlertService::sellerStage(18, 15));

        $this->assertNull(OrderVoiceAlertService::buyerStage(11, 15, true));
        $this->assertSame(['stage' => 'urgent', 'minute' => 12], OrderVoiceAlertService::buyerStage(14, 15, true));
        $this->assertSame(['stage' => 'timeout', 'minute' => 15], OrderVoiceAlertService::buyerStage(40, 15, true));
        $this->assertNull(OrderVoiceAlertService::buyerStage(46, 15, true), 'เลยช่วงติดตามแล้ว');
        // ตลาดไทยพร้อม 30 นาที: ไม่มีขั้นครบเวลา (ระบบยกเลิกเอง)
        $this->assertSame(['stage' => 'urgent', 'minute' => 27], OrderVoiceAlertService::buyerStage(29, 30, false));
        $this->assertNull(OrderVoiceAlertService::buyerStage(30, 30, false));
    }

    private function voiceCount(User|int $user, string $voice): int
    {
        return Notification::where('user_id', $user instanceof User ? $user->id : $user)->where('data->voice', $voice)->count();
    }
}
