<?php

namespace Tests\Feature\ShopApp;

use App\Jobs\SendNotificationPush;
use App\Models\FreshMarketOrder;
use App\Models\MobileDevice;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\ExpoPushService;
use App\Services\Fcm\FcmHttpV1Client;
use App\Services\Fcm\FcmSendResult;
use App\Services\NotificationService;
use App\Services\VoiceAlerts\OrderVoiceAlertService;
use App\Support\NongPromptVoice;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 🚨 แจ้งเตือนออเดอร์/ไรเดอร์ที่ต้องดังแม้เครื่องปิดเสียง (sound-2, 3, 4, 5, 9, 10, 13)
 *
 * - แอป ≥ 3.403.0 ได้ช่อง al_* เสมอแม้ปิดเสียงน้องพร้อมในแอป · รุ่นเก่าเหมือนเดิม
 * - ร้านปิด/พัก/นอกเวลา = ไม่ใช้ช่องเสียงปลุก และไม่เตือนซ้ำ · เปิดใหม่ = เตือนต่อ
 * - เตือนทุกนาที 15 นาทีแรก แล้วทุก 3 นาที ถึง 2 ชั่วโมง จากนั้นทุก 60 นาที ไม่ซ้ำในนาทีเดียวกัน
 * - ตรวจสถานะก่อนส่ง · อายุข้อความสั้น · ป้ายรายออเดอร์ · คิว tpix-default ทันที · ลองใหม่เมื่อยังไม่ถึงเครื่องไหน
 */
#[Group('rider-r2')]
class OrderAlarmPushTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    private const FCM = 'YWxhcm0tZmNtLXRva2Vu:APA91bH_0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_abcdefghij';

    private const IOS = 'ExponentPushToken[alarmiosalarmios0001]';

    private \ArrayObject $sends;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->sends = $this->fakeFcm();
    }

    public function test_alarm_channel_ignores_the_in_app_voice_switch_on_new_versions_only(): void
    {
        $cases = [
            ['3.403.0', true, 'al_seller_new_order', 'np_seller_new_order.wav'],
            ['3.403.0', false, 'al_seller_new_order', 'np_seller_new_order.wav'],
            ['3.402.0', true, 'np_seller_new_order', 'np_seller_new_order.wav'],
            ['3.402.0', false, 'orders', 'default'],
        ];

        foreach ($cases as $i => [$version, $voice, $channel, $sound]) {
            $user = User::factory()->create();
            $this->device($user, self::FCM.$i, $version, $voice);
            app(ExpoPushService::class)->sendToUser($user->id, 'ออเดอร์ใหม่', "รอบ {$i}", [
                'type' => 'shop_order', 'role' => 'seller', 'voice' => 'seller_new_order', 'channel' => 'orders',
            ]);

            $data = $this->sends[$i]['data'];
            $this->assertSame([$channel, $sound], [$data['channelId'], $data['sound']], "แอป {$version} สวิตช์เสียง ".($voice ? 'เปิด' : 'ปิด'));
        }

        // เสียงที่ไม่ใช่เรื่องด่วน: สวิตช์ในแอปยังปิดได้ และไม่ใช้ช่องเสียงปลุก
        $user = User::factory()->create();
        $this->device($user, self::FCM.'z', '3.403.0', true);
        app(ExpoPushService::class)->sendToUser($user->id, 'ร้านรับแล้ว', 'ข', ['type' => 'shop_order', 'voice' => 'buyer_shop_accepted']);
        $this->assertSame('np_buyer_shop_accepted', $this->sends[4]['data']['channelId']);
    }

    public function test_action_buttons_are_sent_only_with_jobs_and_orders_waiting_for_accept(): void
    {
        $cases = [
            ['rider_job_offer', ['type' => 'rider_job_offer', 'job_id' => 7, 'voice' => 'rider_new_job']],
            ['fm_new_order', ['type' => 'fresh_market_order', 'role' => 'seller', 'order_id' => 5, 'voice' => 'seller_new_order']],
            ['shop_new_order', ['type' => 'shop_order', 'role' => 'seller', 'order_id' => 6, 'voice' => 'seller_order_reminder']],
            // ผู้ซื้อ / ร้านกดรับไปแล้ว / ไม่มีเลขงาน = ไม่มีปุ่ม
            [null, ['type' => 'fresh_market_order', 'role' => 'buyer', 'order_id' => 5, 'voice' => 'buyer_shop_accepted']],
            [null, ['type' => 'fresh_market_order', 'role' => 'seller', 'order_id' => 5]],
            [null, ['type' => 'rider_job_offer', 'voice' => 'rider_new_job']],
            [null, []],
        ];
        foreach ($cases as [$expected, $data]) {
            $this->assertSame($expected, ExpoPushService::actionCategoryFor($data));
        }

        $user = User::factory()->create();
        $this->device($user, self::FCM, '3.404.0');
        app(ExpoPushService::class)->sendToUser($user->id, 'งานใหม่', 'ก', $cases[0][1]);
        $this->assertSame('rider_job_offer', $this->last()['categoryId']);
        app(ExpoPushService::class)->sendToUser($user->id, 'ร้านรับแล้ว', 'ข', $cases[3][1]);
        $this->assertArrayNotHasKey('categoryId', $this->last());

        // iOS ผ่าน Expo
        Http::fake(['*' => Http::response(['data' => [['status' => 'ok']]])]);
        app(ExpoPushService::class)->send([self::IOS], 'ออเดอร์ใหม่', 'ค', $cases[1][1]);
        Http::assertSent(fn (HttpRequest $request) => $request->data()[0]['categoryId'] === 'fm_new_order');
    }

    public function test_action_button_ids_match_the_app(): void
    {
        $ts = (string) file_get_contents(base_path('thaiprompt/components/alerts/notificationActions.ts'));
        foreach (['rider_job_offer', 'fm_new_order', 'shop_new_order'] as $id) {
            $this->assertStringContainsString("'{$id}'", $ts);
            // expo-notifications ไม่รับรหัสที่มี : หรือ -
            $this->assertSame(1, preg_match('/^[a-z_]+$/', $id));
        }
    }

    public function test_server_alarm_list_matches_the_app(): void
    {
        $ts = (string) file_get_contents(base_path('thaiprompt/constants/voiceAlerts.ts'));
        $this->assertSame(1, preg_match('/ALARM_KEYS[^=]*=\s*\[(.*?)\]/s', $ts, $m));
        preg_match_all("/'([a-z_]+)'/", $m[1], $keys);
        $this->assertSame(NongPromptVoice::ALARM_KEYS, $keys[1]);
        $this->assertSame(1, preg_match("/ALARM_MIN_APP_VERSION\s*=\s*'([0-9.]+)'/", $ts, $v));
        $this->assertSame(NongPromptVoice::ALARM_MIN_APP_VERSION, $v[1]);
        $this->assertSame([], array_diff(NongPromptVoice::ALARM_KEYS, array_keys(NongPromptVoice::CLIPS)));
    }

    public function test_new_order_uses_alarm_only_while_the_shop_is_open(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $store = $this->storeOf($order, $seller);
        $this->device($seller, self::FCM, '3.403.0', false);

        $this->push($this->newOrderNote($order, $seller, 'รอบเปิด'));
        $this->assertSame('al_seller_new_order', $this->last()['channelId']);
        $this->assertSame('order-shop-'.$order->id.'-seller', $this->last()['tag']);
        // เครื่องร้านดับข้ามคืนต้องยังได้รับ (ออเดอร์ร้านค้าไม่ถูกยกเลิกเองเมื่อร้านไม่กดรับ)
        $this->assertEqualsWithDelta(86400, (int) $this->lastTtl(), 15);

        // ร้านพัก / นอกเวลา → ยังได้แจ้งเตือน แต่ไม่ใช่ช่องเสียงปลุก
        $store->forceFill(['accepting_orders' => false])->save();
        $this->push($this->newOrderNote($order, $seller, 'รอบพัก'));
        $this->assertSame('orders', $this->last()['channelId']);

        $store->forceFill(['accepting_orders' => true, 'opening_hours' => $this->closedAllWeek()])->save();
        $this->push($this->newOrderNote($order, $seller, 'รอบนอกเวลา'));
        $this->assertSame('orders', $this->last()['channelId']);
        $this->assertCount(3, $this->sends);
    }

    public function test_state_is_checked_again_just_before_sending(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $this->device($seller, self::FCM, '3.403.0');

        $reminder = $this->note($seller, $order, 'seller_order_reminder', 'เตือน 1');
        OrderItem::where('order_id', $order->id)->update(['status' => 'processing']);
        $this->push($reminder);
        $this->assertCount(0, $this->sends, 'ร้านรับออเดอร์ระหว่างรอคิว = ไม่ดังไล่หลัง');
        $this->assertFalse((bool) $reminder->fresh()->push_sent);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $seller->id)->count(), 'ยังอยู่ในกล่องแจ้งเตือน');

        OrderItem::where('order_id', $order->id)->update(['status' => 'pending']);
        $order->forceFill(['status' => 'cancelled'])->save();
        $this->push($this->newOrderNote($order, $seller, 'ยกเลิกแล้ว'));
        $this->assertCount(0, $this->sends);
    }

    public function test_rider_offer_expires_with_the_offer_window(): void
    {
        [$order] = $this->waitingOrder();
        $rider = $this->onlineRider();
        $other = $this->onlineRider($this->makeUser('ไรเดอร์อีกคน'));
        $this->device($rider->user, self::FCM, '3.403.0', false);

        $job = $this->makeOpenShopJob($order, ['preferred_rider_id' => $rider->id, 'preferred_until' => now()->addSeconds(40)]);
        $this->push($this->offerNote($rider->user, $job->id, 'ก', true));
        $this->assertSame('al_rider_new_job', $this->last()['channelId']);
        $this->assertSame('rider-job-'.$job->id, $this->last()['tag']);
        $this->assertLessThanOrEqual(40, (int) $this->lastTtl());
        $this->assertGreaterThan(30, (int) $this->lastTtl());

        // หมดเวลาข้อเสนอ → ไม่ดังแล้ว
        $this->travel(45)->seconds();
        $this->push($this->offerNote($rider->user, $job->id, 'ข', true));
        $this->assertCount(1, $this->sends);

        // แจ้งทุกคน: ยังเปิดอยู่ = ส่ง · มีคนรับไปแล้ว = ไม่ส่ง
        $job->forceFill(['preferred_rider_id' => null, 'preferred_until' => null])->save();
        $this->push($this->offerNote($rider->user, $job->id, 'ค'));
        $this->assertCount(2, $this->sends);
        $this->assertEqualsWithDelta(3600, (int) $this->lastTtl(), 60);

        $job->forceFill(['rider_id' => $other->id, 'status' => 'accepted'])->save();
        $this->push($this->offerNote($rider->user, $job->id, 'ง'));
        $this->assertCount(2, $this->sends);
    }

    public function test_broadcast_offer_lives_as_long_as_the_search_can_stay_open(): void
    {
        [$order] = $this->waitingOrder();
        $rider = $this->onlineRider();
        $this->device($rider->user, self::FCM, '3.403.0', false);
        Setting::set('rider.no_rider_auto_cancel_minutes', 60);
        $job = $this->makeOpenShopJob($order);
        $ttlAfter = function (int $minutes) use ($job, $rider): int {
            $job->forceFill(['search_started_at' => now()->subMinutes($minutes)])->save();
            $this->push($this->offerNote($rider->user, $job->id, "หามาแล้ว {$minutes}"));

            return (int) $this->lastTtl();
        };

        // ไรเดอร์แต่ละคนได้แจ้งเตือนงานนี้ครั้งเดียว → ต้องรอถึงเวลาที่งานยังรับได้
        $this->assertEqualsWithDelta(3600, $ttlAfter(0), 5);
        $this->assertEqualsWithDelta(1200, $ttlAfter(40), 5);
        $this->assertSame(60, $ttlAfter(70), 'เลยเวลาแล้วแต่ยังเปิดอยู่ = ไม่ต่ำกว่า 60 วินาที');

        // ตั้งเวลายกเลิกไว้นาน = ไม่เกิน 1 ชั่วโมง
        Setting::set('rider.no_rider_auto_cancel_minutes', 600);
        $this->assertSame(3600, $ttlAfter(5));

        // งานที่ระบบไม่ยกเลิกเอง (ไม่มีออเดอร์ต้นทาง) เปิดรับต่อได้เรื่อยๆ
        Setting::set('rider.no_rider_auto_cancel_minutes', 60);
        $job->forceFill(['source_type' => null, 'source_id' => null])->save();
        $this->assertSame(3600, $ttlAfter(90));
    }

    public function test_rider_at_shop_alert_rings_only_while_the_job_still_waits_for_pickup(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $store = $this->storeOf($order, $seller);
        $this->device($seller, self::FCM, '3.403.0', false);
        $job = $this->makeOpenShopJob($order, ['rider_id' => $this->onlineRider()->id, 'status' => 'picking_up', 'accepted_at' => now()]);
        $note = fn (string $voice, string $body) => app(NotificationService::class)->create($seller, 'delivery_update', 'ไรเดอร์ถึงร้าน', $body, [
            'type' => 'delivery_update', 'role' => 'seller', 'order_id' => $order->id, 'job_id' => $job->id, 'voice' => $voice, 'channel' => 'orders',
        ], null, null, 'high');

        $this->push($note('seller_rider_near', 'ก'));
        $this->push($note('seller_rider_arrived', 'ข'));
        $this->assertSame(['al_seller_rider_near', 'al_seller_rider_arrived'], [$this->sends[0]['data']['channelId'], $this->sends[1]['data']['channelId']]);

        $store->forceFill(['accepting_orders' => false])->save();
        $this->push($note('seller_rider_arrived', 'ค'));
        $this->assertStringStartsNotWith('al_', $this->last()['channelId'], 'ร้านปิดอยู่ = แจ้งเตือนธรรมดา');

        $job->forceFill(['status' => 'picked_up'])->save();
        $this->push($note('seller_rider_near', 'ง'));
        $this->assertCount(3, $this->sends, 'รับของไปแล้วไม่ต้องบอกว่าใกล้ถึงร้าน');
    }

    public function test_two_offers_with_the_same_text_both_ring(): void
    {
        [$order] = $this->waitingOrder();
        $rider = $this->onlineRider();
        $this->device($rider->user, self::FCM, '3.403.0');

        foreach ([1, 2] as $ignored) {
            $job = $this->makeOpenShopJob($order);
            $note = $this->offerNote($rider->user, $job->id, 'รายได้ 32 บาท ระยะ 1.2 กม.');
            $this->push($note);
            $this->push($note);
        }

        $this->assertCount(2, $this->sends, 'คนละงานข้อความเหมือนกันต้องดังทั้งคู่ แต่งานเดิมไม่ดังซ้ำ');
    }

    public function test_order_pushes_skip_the_delay_and_use_a_queue_the_worker_serves(): void
    {
        config(['queue.default' => 'database']);
        [$order, $buyer, $seller] = $this->waitingOrder();

        Queue::fake();
        $this->newOrderNote($order, $seller, 'ก');
        Queue::assertPushed(SendNotificationPush::class, fn ($job) => $job->queue === 'tpix-default' && $job->delay === null);

        Queue::fake();
        app(NotificationService::class)->create($buyer, 'announcement', 'ข่าว', 'ทั่วไป', [], null, null, 'normal');
        Queue::assertPushed(SendNotificationPush::class, fn ($job) => $job->queue === 'default' && $job->delay !== null);

        // worker ตัวเดียวบน production ต้องหยิบคิวนี้
        $this->assertSame('tpix-default', SendNotificationPush::ORDER_QUEUE);
    }

    public function test_retry_only_when_no_device_got_the_push(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $this->device($seller, self::FCM, '3.403.0');
        $this->sends = $this->fakeFcm(false);

        $note = $this->newOrderNote($order, $seller, 'ก');
        $job = (new SendNotificationPush($note->id))->withFakeQueueInteractions();
        $job->handle(app(ExpoPushService::class));
        $job->assertReleased(5);
        $this->assertFalse((bool) $note->fresh()->push_sent);

        // ครั้งสุดท้ายแล้ว ไม่วนต่อ
        $last = (new SendNotificationPush($note->id))->withFakeQueueInteractions();
        $last->job->attempts = 3;
        $last->handle(app(ExpoPushService::class));
        $last->assertNotReleased();

        // ถึงแม้แต่เครื่องเดียว = ไม่ลองใหม่ และรอบถัดไปไม่ส่งซ้ำ
        $this->sends = $this->fakeFcm(fn (string $token) => $token === self::FCM);
        $this->device($seller, self::FCM.'b', '3.403.0');
        $ok = (new SendNotificationPush($note->id))->withFakeQueueInteractions();
        $ok->handle(app(ExpoPushService::class));
        $ok->assertNotReleased();
        $this->assertTrue((bool) $note->fresh()->push_sent);
        $count = count($this->sends);
        $this->push($note);
        $this->assertCount($count, $this->sends);
    }

    public function test_expo_messages_carry_ttl_time_sensitive_and_dead_tokens_are_cleared(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $dead = 'ExponentPushToken[deadiosdeadiosdead01]';
        $this->device($seller, self::IOS, '3.403.0');
        $this->device($seller, $dead, '3.403.0');

        // Http::fake() ของฐานเทสต์จับทุก URL ไว้ก่อนแล้ว → เริ่มตัวปลอมใหม่
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['exp.host/*' => fn (HttpRequest $request) => Http::response(['data' => array_map(
            fn (array $m) => $m['to'] === $dead
                ? ['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']]
                : ['status' => 'ok', 'id' => 'x'],
            $request->data()
        )], 200)]);

        $this->push($this->newOrderNote($order, $seller, 'ก'));

        Http::assertSent(function (HttpRequest $request) {
            $message = $request->data()[0];

            return $message['channelId'] === 'al_seller_new_order'
                && $message['sound'] === 'np_seller_new_order.wav'
                && $message['ttl'] > 86380 && $message['ttl'] <= 86400
                && $message['interruptionLevel'] === 'time-sensitive';
        });
        $this->assertSame(0, MobileDevice::where('push_token', $dead)->count(), 'token ที่ Expo บอกว่าตายแล้วต้องถูกล้าง');
        $this->assertSame(1, MobileDevice::where('push_token', self::IOS)->count());
    }

    public function test_reminders_ring_every_minute_then_every_three_until_two_hours(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $this->device($seller, self::FCM, '3.403.0', false);

        $rang = [];
        for ($minute = 0; $minute <= 126; $minute++) {
            if ($minute > 0) {
                $this->travel(1)->minutes();
            }
            $before = $this->reminderText($seller);
            $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
            // คำสั่งซ้อนในนาทีเดียวกันต้องไม่ดังซ้ำ
            $after = $this->reminderText($seller);
            $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
            $this->assertSame($after, $this->reminderText($seller), "นาทีที่ {$minute} ดังซ้ำ");
            if ($after !== $before) {
                $rang[] = $minute;
            }
        }

        $this->assertSame(array_merge(range(1, 15), range(18, 120, 3)), $rang);
        $this->assertSame(1, Notification::where('user_id', $seller->id)->where('data->order_id', $order->id)->whereIn('data->event', ['accept_reminder', 'accept_urgent', 'accept_timeout', 'accept_late'])->count(), 'ใช้แถวเดิม กล่องแจ้งเตือนไม่เต็ม');
    }

    public function test_after_two_hours_an_open_shop_is_reminded_every_hour_until_it_accepts(): void
    {
        $this->travelTo(Carbon::parse('2027-01-06 09:00:00', 'Asia/Bangkok'));
        [$order, , $seller] = $this->waitingOrder();
        $this->storeOf($order, $seller)->forceFill(['opening_hours' => $this->everyDay('08:00', '14:30')])->save();
        $this->device($seller, self::FCM, '3.403.0', false);

        // เครื่องร้านดับ 09:00-12:30 (การเตือนมีอายุ 2 นาที) → พอกลับมาต้องได้ยินรอบถัดไป ไม่เงียบไปตลอด
        $this->assertSame(['11:00', '12:00', '13:00', '14:00'], $this->ringTimes($seller, '2027-01-06 11:00', '2027-01-06 16:00'));

        // การเตือนช่วงช้ายังมีอายุสั้น → เครื่องที่กลับมาไม่ดังย้อนหลังเป็นชุด
        $this->travelTo(Carbon::parse('2027-01-06 14:05:00', 'Asia/Bangkok'));
        $this->push(Notification::where('user_id', $seller->id)->where('data->event', 'accept_late')->firstOrFail());
        $this->assertSame('120s', $this->lastTtl());
        $this->assertSame('al_seller_order_reminder', $this->last()['channelId']);

        // วันถัดไปร้านเปิด 08:00 = นับใหม่ · กดรับแล้วหยุด
        $this->assertSame('08:00', $this->ringTimes($seller, '2027-01-07 07:50', '2027-01-07 08:05')[0]);
        OrderItem::where('order_id', $order->id)->update(['status' => 'processing']);
        $this->assertSame([], $this->ringTimes($seller, '2027-01-07 08:06', '2027-01-07 12:00', 5));
    }

    public function test_a_shop_without_opening_hours_is_not_reminded_at_night_after_two_hours(): void
    {
        $this->travelTo(Carbon::parse('2027-01-06 21:30:00', 'Asia/Bangkok'));
        [, , $seller] = $this->waitingOrder();

        $this->assertSame(
            ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00'],
            $this->ringTimes($seller, '2027-01-06 23:31', '2027-01-07 23:55', 1)
        );
        $this->assertSame(['08:00', '09:00'], $this->ringTimes($seller, '2027-01-08 05:00', '2027-01-08 09:30', 5));
        $this->assertSame([], $this->ringTimes($seller, '2027-01-09 21:31', '2027-01-10 09:30', 5), 'เกิน 72 ชั่วโมง');
    }

    public function test_the_hourly_reminder_does_not_stack_with_the_first_two_hours_in_the_morning(): void
    {
        $this->travelTo(Carbon::parse('2027-01-06 05:50:00', 'Asia/Bangkok'));
        [, , $seller] = $this->waitingOrder();

        $this->assertSame(['07:50', '08:50', '09:50'], $this->ringTimes($seller, '2027-01-06 07:50', '2027-01-06 10:00'));
    }

    public function test_old_waiting_orders_share_one_hourly_reminder(): void
    {
        $this->travelTo(Carbon::parse('2027-01-06 09:00:00', 'Asia/Bangkok'));
        [, , $seller] = $this->waitingOrder();
        $this->travel(25)->minutes();
        $second = $this->makePaidOrder($this->makeUser('ผู้ซื้อคนที่สอง'), [[$this->makeProduct($seller, 50), 1]], 0, ['status' => 'paid', 'payment_method' => 'wallet']);
        $second->forceFill(['paid_at' => now()])->save();
        OrderItem::where('order_id', $second->id)->update(['status' => 'pending']);

        $rang = $this->ringTimes($seller, '2027-01-06 11:25', '2027-01-06 15:30');
        $this->assertSame(['11:25', '12:00', '13:00', '14:00', '15:00'], $rang, 'ค้าง 2 ใบ = ยังดังชั่วโมงละครั้ง');
    }

    public function test_reminder_rings_again_on_the_same_row_and_stops_when_accepted(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $this->device($seller, self::FCM, '3.403.0', false);

        foreach ([1, 2, 3] as $n) {
            $this->travel(1)->minutes();
            $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
            $this->push(Notification::where('user_id', $seller->id)->where('data->event', 'accept_reminder')->firstOrFail());
            $this->assertCount($n, $this->sends);
            $this->assertSame('al_seller_order_reminder', $this->last()['channelId']);
            $this->assertSame('120s', $this->lastTtl());
        }
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $seller->id)->count());

        OrderItem::where('order_id', $order->id)->update(['status' => 'processing']);
        $before = $this->reminderText($seller);
        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame($before, $this->reminderText($seller), 'รับแล้วหยุดทันที');
    }

    public function test_closed_shop_is_not_reminded_and_reminders_resume_when_it_opens(): void
    {
        [$order, , $seller] = $this->waitingOrder();
        $store = $this->storeOf($order, $seller);
        $store->forceFill(['accepting_orders' => false])->save();

        foreach (range(1, 5) as $ignored) {
            $this->travel(1)->minutes();
            $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        }
        $this->assertNull($this->reminderText($seller), 'ร้านพักอยู่ = เงียบ');

        // พักไป 5 ชั่วโมง (เกินช่วงเตือน 2 ชม. ของออเดอร์นี้) แล้วกลับมาเปิด
        $this->travel(5)->hours();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $store->forceFill(['accepting_orders' => true])->save();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $first = $this->reminderText($seller);
        $this->assertNotNull($first, 'เปิดร้านแล้วออเดอร์ยังรอ = เตือนทันที');

        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertNotSame($first, $this->reminderText($seller));
    }

    public function test_several_waiting_orders_ring_once_per_minute(): void
    {
        [$first, , $seller] = $this->waitingOrder();
        $buyer = $this->makeUser('ผู้ซื้อคนที่สอง');
        $second = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 50), 1]], 0, ['status' => 'paid', 'payment_method' => 'wallet']);
        $second->forceFill(['paid_at' => now()])->save();
        OrderItem::where('order_id', $second->id)->update(['status' => 'pending']);

        $this->travel(2)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();

        $notes = Notification::where('user_id', $seller->id)->where('data->event', 'accept_reminder')->get();
        $this->assertCount(1, $notes);
        $this->assertStringContainsString('ทั้งหมด 2 รายการ', $notes[0]->message);
        $this->assertContains((int) $notes[0]->data['order_id'], [$first->id, $second->id]);
    }

    public function test_food_orders_follow_the_same_rules_and_the_shop_hours(): void
    {
        $this->freshMarketWorld();
        [$shop, $sellerUser, $listing] = $this->makeFreshShop();
        $this->device($sellerUser, self::FCM, '3.403.0', false);
        $order = $this->placeFreshRiderOrder($this->makeUser('ผู้ซื้อตลาดไทยพร้อม', 1000), $listing);

        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $first = $this->reminderText($sellerUser);
        $this->assertNotNull($first);

        // นอกเวลาเปิด = เงียบ + ข้อความที่ค้างคิวอยู่ก็ไม่ดัง
        $shop->fresh()->update(['opening_hours' => $this->closedAllWeek()]);
        $this->push(Notification::where('user_id', $sellerUser->id)->where('data->event', 'accept_reminder')->firstOrFail());
        $this->assertCount(0, $this->sends);
        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame($first, $this->reminderText($sellerUser));

        // กลับมาเปิด = เตือนต่อ · ออเดอร์ถูกยกเลิก = หยุด
        $shop->fresh()->update(['opening_hours' => null]);
        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $resumed = $this->reminderText($sellerUser);
        $this->assertNotSame($first, $resumed);

        $order->forceFill(['order_status' => FreshMarketOrder::STATUS_CANCELLED])->save();
        $this->travel(1)->minutes();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $this->assertSame($resumed, $this->reminderText($sellerUser));
    }

    public function test_reminder_run_is_cheap_when_nothing_waits(): void
    {
        DB::enableQueryLog();
        $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
        $queries = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'orders'));
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, count($queries), 'ไม่มีออเดอร์รอ = ค้นครั้งเดียวต่อประเภท');
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /** @return array{0: Order, 1: User, 2: User} */
    private function waitingOrder(): array
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder();
        $order->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        OrderItem::where('order_id', $order->id)->update(['status' => 'pending']);

        return [$order->fresh(), $buyer, $seller];
    }

    private function storeOf(Order $order, User $seller): VendorStore
    {
        return VendorStore::currentFor($seller->id) ?? VendorStore::create([
            'user_id' => $seller->id, 'store_name' => 'ร้านทดสอบเสียง', 'slug' => 'alarm-'.$seller->id, 'status' => 'approved', 'is_active' => true,
        ]);
    }

    /** @return array<string, array{open: bool}> */
    private function closedAllWeek(): array
    {
        return array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['open' => false]);
    }

    /** @return array<string, array{open: bool, from: string, to: string}> */
    private function everyDay(string $from, string $to): array
    {
        return array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['open' => true, 'from' => $from, 'to' => $to]);
    }

    /**
     * เดินเวลาทีละ $step นาที แล้วบอกว่าร้านถูกเตือนตอนกี่โมง (เวลาไทย)
     *
     * @return array<int, string>
     */
    private function ringTimes(User $seller, string $from, string $to, int $step = 1): array
    {
        $rang = [];
        $end = Carbon::parse($to, 'Asia/Bangkok');
        for ($at = Carbon::parse($from, 'Asia/Bangkok'); $at->lessThanOrEqualTo($end); $at = $at->copy()->addMinutes($step)) {
            $this->travelTo($at);
            if (array_sum(app(OrderVoiceAlertService::class)->remindUnacceptedOrders(2000)) > 0) {
                $rang[] = $at->format('H:i');
            }
        }

        return $rang;
    }

    private function newOrderNote(Order $order, User $seller, string $body): Notification
    {
        return $this->note($seller, $order, 'seller_new_order', $body);
    }

    private function note(User $seller, Order $order, string $voice, string $body): Notification
    {
        return app(NotificationService::class)->create($seller, 'shop_order', 'ออเดอร์ '.$order->order_number, $body, [
            'type' => 'shop_order', 'role' => 'seller', 'order_id' => $order->id, 'voice' => $voice, 'channel' => 'orders',
        ], null, null, 'high');
    }

    private function offerNote(User $rider, int $jobId, string $body, bool $locked = false): Notification
    {
        return app(NotificationService::class)->create($rider, 'rider_job_offer', 'มีงานใหม่ใกล้คุณ', $body, [
            'type' => 'rider_job_offer', 'job_id' => $jobId, 'voice' => 'rider_new_job',
        ] + ($locked ? ['locked' => true] : []), null, null, 'high');
    }

    private function push(Notification $note): void
    {
        (new SendNotificationPush($note->id))->handle(app(ExpoPushService::class));
    }

    private function reminderText(User $seller): ?string
    {
        return Notification::where('user_id', $seller->id)->where('data->event', 'like', 'accept\_%')->orderByDesc('id')->value('message');
    }

    /** @return array<string, string> */
    private function last(): array
    {
        return $this->sends[count($this->sends) - 1]['data'];
    }

    private function lastTtl(): ?string
    {
        return $this->sends[count($this->sends) - 1]['extra']['android']['ttl'] ?? null;
    }

    private function fakeFcm(bool|\Closure $ok = true): \ArrayObject
    {
        $sends = new \ArrayObject;
        $fcm = Mockery::mock(FcmHttpV1Client::class);
        $fcm->shouldReceive('isConfigured')->andReturn(true);
        $fcm->shouldReceive('send')->andReturnUsing(function ($token, $data, $notification = null, $android = null, $extra = []) use ($sends, $ok) {
            $sends[] = compact('token', 'data', 'extra');
            $success = $ok instanceof \Closure ? $ok($token) : $ok;

            return new FcmSendResult($success, false, $success ? null : 'UNAVAILABLE', $success ? 200 : 503);
        });
        $this->app->instance(FcmHttpV1Client::class, $fcm);

        return $sends;
    }

    private function device(User $user, string $token, string $version, ?bool $voice = null): MobileDevice
    {
        return MobileDevice::create([
            'device_id' => 'dev_'.md5($token), 'user_id' => $user->id,
            'platform' => str_starts_with($token, 'Expo') ? 'ios' : 'android',
            'push_token' => $token, 'app_version' => $version, 'voice_alerts' => $voice,
            'is_active' => true, 'last_active_at' => now(),
        ]);
    }
}
