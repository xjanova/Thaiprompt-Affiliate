<?php

namespace Tests\Feature\Push;

use App\Models\MobileDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\ExpoPushService;
use App\Services\Fcm\FcmHttpV1Client;
use App\Services\Fcm\FcmSendResult;
use App\Support\NongPromptVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * 🔊 เสียงน้องพร้อม: push ที่มี data.voice
 *
 * - เครื่องแอปรุ่น ≥ NongPromptVoice::MIN_APP_VERSION ที่ไม่ปิดเสียง → ช่อง np_{key} + ไฟล์ np_{key}.wav
 * - เครื่องแอปรุ่นเก่า / ปิดเสียงในแอป → ช่องเดิม + เสียง default (ช่องที่เครื่องไม่มี = Android ไม่แสดงแจ้งเตือนเลย)
 * - แอปส่งสวิตช์ voice_alerts มากับการลงทะเบียน token · แอปรุ่นเก่าไม่ส่ง = ไม่แตะค่าเดิม
 * - แคตตาล็อกฝั่งเซิร์ฟเวอร์ตรงกับแอป (constants/voiceAlerts.ts · ไฟล์เสียง · app.json)
 */
class NongPromptVoicePushTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_FCM = 'bmV3LWZjbS10b2tlbg:APA91bH_0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_abcdefghij';

    private const OLD_FCM = 'b2xkLWZjbS10b2tlbg:APA91bH_9876543210abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_zyxwvutsrq';

    private const NEW_IOS = 'ExponentPushToken[newiosnewiosnewios01]';

    private const MUTED_IOS = 'ExponentPushToken[mutediosmutedios0002]';

    public function test_voice_push_uses_voice_channel_only_on_devices_that_have_it(): void
    {
        $sends = $this->fakeFcm();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]], 200)]);

        $user = User::factory()->create();
        $this->device($user, self::NEW_FCM, 'android_new', NongPromptVoice::MIN_APP_VERSION);
        $this->device($user, self::OLD_FCM, 'android_old', '3.390.0');
        $this->device($user, self::NEW_IOS, 'ios_new', '3.402.1');
        $this->device($user, self::MUTED_IOS, 'ios_muted', '3.402.1', false);

        $result = app(ExpoPushService::class)->sendToUser($user->id, 'มีคำสั่งซื้อใหม่', 'ยอด 120 บาท', [
            'type' => 'shop_order',
            'role' => 'seller',
            'order_id' => 9,
            'voice' => 'seller_new_order',
        ]);

        $this->assertSame(4, $result['success']);

        $byToken = [];
        foreach ($sends as $send) {
            $byToken[$send['token']] = $send['data'];
        }
        $this->assertSame('np_seller_new_order', $byToken[self::NEW_FCM]['channelId']);
        $this->assertSame('np_seller_new_order.wav', $byToken[self::NEW_FCM]['sound']);
        $this->assertNotSame('np_seller_new_order', $byToken[self::OLD_FCM]['channelId'], 'แอปรุ่นเก่าไม่มีช่องนี้');
        $this->assertSame('default', $byToken[self::OLD_FCM]['sound']);

        $expo = [];
        Http::assertSent(function (HttpRequest $request) use (&$expo) {
            foreach ($request->data() as $message) {
                $expo[$message['to']] = $message;
            }

            return str_contains($request->url(), 'exp.host');
        });
        $this->assertSame('np_seller_new_order.wav', $expo[self::NEW_IOS]['sound']);
        $this->assertSame('np_seller_new_order', $expo[self::NEW_IOS]['channelId']);
        $this->assertSame('default', $expo[self::MUTED_IOS]['sound'], 'ผู้ใช้ปิดเสียงน้องพร้อมในแอป');
    }

    public function test_unknown_voice_or_global_switch_off_sends_plain_push(): void
    {
        $sends = $this->fakeFcm();
        $user = User::factory()->create();
        $this->device($user, self::NEW_FCM, 'android_new', '3.410.0');

        app(ExpoPushService::class)->sendToUser($user->id, 'ก', 'ข', ['type' => 'shop_order', 'voice' => 'no_such_clip']);
        Setting::set('voice_alerts.enabled', '0', 'boolean', 'notifications');
        app(ExpoPushService::class)->sendToUser($user->id, 'ค', 'ง', ['type' => 'shop_order', 'voice' => 'seller_new_order']);

        $this->assertCount(2, $sends);
        foreach ($sends as $send) {
            $this->assertStringStartsNotWith('np_', $send['data']['channelId']);
            $this->assertSame('default', $send['data']['sound']);
        }
    }

    public function test_push_token_registration_stores_voice_switch_only_when_sent(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/v1/mobile/push-token', [
            'token' => self::NEW_FCM, 'platform' => 'android', 'device_id' => 'android_x', 'app_version' => '3.401.0', 'voice_alerts' => false,
        ])->assertOk();
        $this->assertFalse((bool) MobileDevice::where('device_id', 'android_x')->value('voice_alerts'));

        // แอปรุ่นเก่า (ไม่ส่งสวิตช์) ลงทะเบียนซ้ำ → ค่าเดิมยังอยู่
        $this->postJson('/api/v1/mobile/push-token', [
            'token' => self::NEW_FCM, 'platform' => 'android', 'device_id' => 'android_x', 'app_version' => '3.401.0',
        ])->assertOk();
        $this->assertFalse((bool) MobileDevice::where('device_id', 'android_x')->value('voice_alerts'));

        $this->postJson('/api/v1/mobile/push-token', [
            'token' => self::NEW_FCM, 'platform' => 'android', 'device_id' => 'android_x', 'app_version' => '3.401.0', 'voice_alerts' => true,
        ])->assertOk();
        $this->assertTrue((bool) MobileDevice::where('device_id', 'android_x')->value('voice_alerts'));
    }

    public function test_device_support_rules(): void
    {
        $this->assertTrue(NongPromptVoice::deviceSupports(NongPromptVoice::MIN_APP_VERSION));
        $this->assertTrue(NongPromptVoice::deviceSupports('3.410.2', null));
        $this->assertFalse(NongPromptVoice::deviceSupports('3.400.9'));
        $this->assertFalse(NongPromptVoice::deviceSupports(null));
        $this->assertFalse(NongPromptVoice::deviceSupports('dev-build'));
        $this->assertFalse(NongPromptVoice::deviceSupports('3.410.0', false));
        $this->assertFalse(NongPromptVoice::deviceSupports('3.410.0', 0));
    }

    public function test_server_catalog_matches_the_app(): void
    {
        $app = base_path('thaiprompt');
        $ts = file_get_contents($app.'/constants/voiceAlerts.ts');
        preg_match_all("/key:\s*'([a-z_]+)'/", (string) $ts, $m);
        $this->assertSame(array_keys(NongPromptVoice::CLIPS), $m[1], 'thaiprompt/constants/voiceAlerts.ts ต้องตรงกับ NongPromptVoice::CLIPS (ลำดับเดียวกัน)');

        $appJson = json_decode((string) file_get_contents($app.'/app.json'), true);
        $sounds = [];
        foreach ($appJson['expo']['plugins'] as $plugin) {
            if (is_array($plugin) && $plugin[0] === 'expo-notifications') {
                $sounds = $plugin[1]['sounds'] ?? [];
            }
        }

        foreach (array_keys(NongPromptVoice::CLIPS) as $key) {
            $file = NongPromptVoice::sound($key);
            $this->assertFileExists($app.'/assets/sounds/'.$file);
            $this->assertContains('./assets/sounds/'.$file, $sounds, "app.json ต้องฝัง {$file}");
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', NongPromptVoice::channel($key), 'ชื่อ res/raw ของ Android');
        }
    }

    /** รุ่นแอปที่จะปล่อยต้องมีช่องเสียงปลุกจริง ไม่งั้นเซิร์ฟเวอร์ส่งไปช่องที่ไม่มี = Android ไม่แสดงเลย */
    public function test_app_build_is_ready_for_the_alarm_channels(): void
    {
        $expo = json_decode((string) file_get_contents(base_path('thaiprompt/app.json')), true)['expo'];

        $this->assertTrue(NongPromptVoice::deviceSupportsAlarm($expo['version']), 'app.json ต้องเป็นรุ่น ≥ ALARM_MIN_APP_VERSION');
        $this->assertGreaterThanOrEqual(60, $expo['android']['versionCode']);
        // ปุ่ม "อนุญาตให้ดังตอนห้ามรบกวน" ใช้สิทธิ์นี้
        $this->assertContains('android.permission.ACCESS_NOTIFICATION_POLICY', $expo['android']['permissions']);
    }

    private function fakeFcm(): \ArrayObject
    {
        $sends = new \ArrayObject;
        $fcm = Mockery::mock(FcmHttpV1Client::class);
        $fcm->shouldReceive('isConfigured')->andReturn(true);
        $fcm->shouldReceive('send')->andReturnUsing(function ($token, $data, $notification = null) use ($sends) {
            $sends[] = compact('token', 'data', 'notification');

            return new FcmSendResult(true, false, null, 200);
        });
        $this->app->instance(FcmHttpV1Client::class, $fcm);

        return $sends;
    }

    private function device(User $user, string $token, string $deviceId, string $version, ?bool $voice = null): MobileDevice
    {
        return MobileDevice::create([
            'device_id' => $deviceId,
            'user_id' => $user->id,
            'platform' => str_starts_with($deviceId, 'ios') ? 'ios' : 'android',
            'push_token' => $token,
            'app_version' => $version,
            'voice_alerts' => $voice,
            'is_active' => true,
            'last_active_at' => now(),
        ]);
    }
}
