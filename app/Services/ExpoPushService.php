<?php

namespace App\Services;

use App\Models\MobileDevice;
use App\Models\MobilePushNotification;
use App\Services\Fcm\FcmHttpV1Client;
use App\Support\NongPromptVoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ExpoPushService - ส่ง Push Notification ไปแอป Thai Prompt APP
 *
 * token 2 แบบใน mobile_devices.push_token:
 *   1. Expo Push Token (ExponentPushToken[xxxxx]) → Expo Push API https://exp.host/--/api/v2/push/send
 *   2. 🔔 (2026-10-13) FCM device token ของ Android (แอป 3.390+ ส่ง token ตรงจาก Firebase)
 *      → ส่งตรงผ่าน FCM HTTP v1 ด้วย service account ของเราเอง (Firebase project plptdb)
 *      ไม่ต้องฝากคีย์ FCM ไว้กับ Expo · ข้อความเป็น data-only รูปแบบเดียวกับที่ Expo ส่ง
 *      (title / message / body=JSON ของ data / channelId) → expo-notifications ในแอปแสดงและพาไปหน้าเดิมได้ทุกอย่าง
 *
 * @see https://docs.expo.dev/push-notifications/sending-notifications/
 */
class ExpoPushService
{
    /**
     * Expo Push API endpoint
     */
    private const EXPO_PUSH_URL = 'https://exp.host/--/api/v2/push/send';

    /**
     * ส่ง Push Notification ไปยังเครื่องเดียว
     *
     * @param  string  $pushToken  Expo Push Token
     * @param  string  $title  หัวข้อ
     * @param  string  $body  เนื้อหา
     * @param  array  $data  ข้อมูลเพิ่มเติม
     */
    public function sendToDevice(string $pushToken, string $title, string $body, array $data = []): array
    {
        return $this->send([$pushToken], $title, $body, $data);
    }

    /**
     * ส่ง Push Notification ไปยังหลายเครื่อง
     *
     * @param  array  $pushTokens  รายการ Expo Push Token
     * @param  string  $title  หัวข้อ
     * @param  string  $body  เนื้อหา
     * @param  array  $data  ข้อมูลเพิ่มเติม
     * @param  array{ttl?: ?int, tag?: ?string, time_sensitive?: bool}  $delivery  วิธีส่ง (ดู OrderPushPolicy)
     */
    public function send(array $pushTokens, string $title, string $body, array $data = [], ?array $voiceClip = null, array $delivery = []): array
    {
        $results = [
            'success' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        if (empty($pushTokens)) {
            return $results;
        }

        // 🔊 เสียงน้องพร้อม: ช่อง np_* + ไฟล์เสียงในแอป — ผู้เรียกต้องคัดเฉพาะเครื่องที่รองรับมาแล้ว (sendToUser)
        $channelId = $voiceClip['channel'] ?? self::androidChannelFor($data);
        $sound = $voiceClip['sound'] ?? 'default';
        $ttl = isset($delivery['ttl']) ? max(10, (int) $delivery['ttl']) : null;
        $category = self::actionCategoryFor($data);

        // สร้าง messages สำหรับแต่ละ token
        $messages = [];
        $fcmTokens = [];
        foreach (array_unique($pushTokens) as $token) {
            if (self::isFcmDeviceToken($token)) {
                $fcmTokens[] = $token;

                continue;
            }

            if (! $this->isValidExpoPushToken($token)) {
                $results['failed']++;
                $results['errors'][] = 'Invalid token: '.substr($token, 0, 12).'…';

                continue;
            }

            $messages[] = [
                'to' => $token,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'sound' => $sound,
                'priority' => 'high',
                'channelId' => $channelId,
            ]
                + ($ttl !== null ? ['ttl' => $ttl] : [])
                + ($category !== null ? ['categoryId' => $category] : [])
                // iOS: เรื่องของร้าน/ไรเดอร์ที่รอไม่ได้ ทะลุโหมดโฟกัส (ไม่ทะลุสวิตช์ปิดเสียงข้างเครื่อง)
                + (! empty($delivery['time_sensitive']) ? ['interruptionLevel' => 'time-sensitive'] : []);
        }

        if ($fcmTokens !== []) {
            $this->sendViaFcm($fcmTokens, $title, $body, $data, $channelId, $results, $sound, $ttl, $delivery['tag'] ?? null, $category);
        }

        if (empty($messages)) {
            return $results;
        }

        try {
            // ส่งเป็น batch (max 100 ต่อ request)
            $chunks = array_chunk($messages, 100);

            foreach ($chunks as $chunk) {
                $response = Http::timeout(30)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ])
                    ->post(self::EXPO_PUSH_URL, $chunk);

                if ($response->successful()) {
                    $this->processResponse((array) $response->json(), $results, array_column($chunk, 'to'));
                } else {
                    Log::error('Expo Push API error', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    $results['failed'] += count($chunk);
                    $results['errors'][] = 'HTTP Error: '.$response->status();
                }
            }
        } catch (\Exception $e) {
            Log::error('Expo Push Service error', [
                'message' => $e->getMessage(),
            ]);
            $results['failed'] += count($messages);
            $results['errors'][] = $e->getMessage();
        }

        return $results;
    }

    /**
     * ส่ง Notification จาก MobilePushNotification model (push โปร/ประกาศของแอดมิน)
     *
     * 🔔 (2026-10-16) แก้ให้ตรง schema จริงของตาราง mobile_push_notifications:
     *   - กรองเครื่องตาม target_platform (all/ios/android) — เดิมอ่าน target_type ที่ไม่มีอยู่ = ส่งทุกเครื่องเสมอ
     *   - นับผลลง success_count/failure_count · status ใช้ได้แค่ pending/scheduled/sent/failed (เดิมเขียน 'partial' = SQL error)
     *   - ลิงก์อยู่ใน data.action_url
     * ⚠️ ไม่กันส่งซ้ำเอง — ทางที่ส่งตามคิว/ตามเวลาต้องเรียกผ่าน sendCampaign() ที่จองแถวก่อน
     */
    public function sendNotification(MobilePushNotification $notification): array
    {
        $tokens = $this->getTokensForNotification($notification);

        $data = is_array($notification->data) ? $notification->data : [];
        $results = $this->send(
            $tokens,
            (string) $notification->title,
            (string) $notification->body,
            [
                'type' => $data['type'] ?? 'general',
                'notification_id' => $notification->id,
                'url' => $data['action_url'] ?? null,
                'channel' => $data['channel'] ?? 'default',
            ]
        );

        $notification->update([
            'status' => $results['success'] > 0 ? 'sent' : 'failed',
            'sent_at' => $notification->sent_at ?? now(),
            'success_count' => $results['success'],
            'failure_count' => $results['failed'],
        ]);

        if (empty($tokens)) {
            $results['errors'][] = 'No valid push tokens found';
        }

        return $results;
    }

    /**
     * 🔔 (2026-10-16) ส่ง push campaign แบบกันส่งซ้ำ — จองแถว (pending/scheduled → sent) แบบอะตอมมิกก่อนยิง
     *
     * รันซ้ำ/พร้อมกันกี่รอบก็ส่งครั้งเดียว · จองไม่ได้ (ส่งไปแล้ว/ถูกยกเลิก) = คืน null
     * ส่งล้มกลางทาง แถวยังเป็น sent → ไม่ยิงซ้ำ (เด้งซ้ำแย่กว่าตกหล่นสำหรับโปรโมชั่น)
     */
    public function sendCampaign(MobilePushNotification $notification): ?array
    {
        $claimed = MobilePushNotification::whereKey($notification->id)
            ->whereIn('status', ['pending', 'scheduled'])
            ->update(['status' => 'sent', 'sent_at' => now()]);

        if ($claimed === 0) {
            return null;
        }

        return $this->sendNotification($notification->fresh() ?? $notification);
    }

    /**
     * ส่งไปยัง User เฉพาะ
     *
     * @param  array{alarm?: bool, ttl?: ?int, tag?: ?string}|null  $delivery  วิธีส่งจากสะพาน SendNotificationPush
     *                                                                         (null = โค้ดอื่นยิงเอง · คลิปเสียงปลุกใช้ช่องเสียงปลุกเสมอ)
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = [], ?array $delivery = null): array
    {
        // สะพานเพิ่งส่งเรื่องเดียวกันของออเดอร์/งานเดียวกันไปแล้ว (สะพานไม่หน่วงเวลาแล้ว อาจถึงก่อน) → ไม่เด้งซ้ำ
        if ($delivery === null && self::pushedByBridge($userId, $title, $body, $data)) {
            return ['success' => 1, 'failed' => 0, 'errors' => [], 'duplicate' => true];
        }

        $voiceClip = NongPromptVoice::clip(is_string($data['voice'] ?? null) ? $data['voice'] : null);

        $devices = MobileDevice::where('user_id', $userId)
            ->whereNotNull('push_token')
            ->where('is_active', true)
            ->get(self::deviceColumns($voiceClip !== null));
        $tokens = $devices->pluck('push_token')->filter()->unique()->values()->toArray();

        // Log สำหรับ debug
        Log::info('ExpoPushService: Sending push to user', [
            'user_id' => $userId,
            'title' => $title,
            'tokens_count' => count($tokens),
            'data_type' => $data['type'] ?? null,
        ]);

        if (empty($tokens)) {
            Log::warning('ExpoPushService: No push tokens found for user', [
                'user_id' => $userId,
            ]);
        }

        $results = $voiceClip === null
            ? $this->send($tokens, $title, $body, $data, null, $delivery ?? [])
            : $this->sendWithVoice($devices, $title, $body, $data, $voiceClip, $delivery ?? []);

        // 🔔 (2026-09-25) จดไว้ว่าเพิ่งส่งหัวข้อ+ข้อความนี้ให้ผู้ใช้นี้แล้ว — ให้สะพาน
        //    NotificationService → push (App\Jobs\SendNotificationPush) ไม่ยิงซ้ำ
        //    เมื่อโค้ดต้นทางทั้งสร้างแจ้งเตือนในระบบและยิง push เองในเหตุการณ์เดียวกัน
        //    (จดอย่างเดียว ไม่เปลี่ยนพฤติกรรมการส่งของผู้เรียกเดิม)
        if ($results['success'] > 0) {
            self::rememberPushed($userId, $title, $body, $data, $delivery !== null);
        }

        // Log ผลลัพธ์
        if ($results['success'] > 0) {
            Log::info('ExpoPushService: Push sent successfully', [
                'user_id' => $userId,
                'success' => $results['success'],
                'failed' => $results['failed'],
            ]);
        } elseif ($results['failed'] > 0) {
            Log::warning('ExpoPushService: Push failed', [
                'user_id' => $userId,
                'errors' => $results['errors'],
            ]);
        }

        return $results;
    }

    /**
     * 🔊 ส่งแบบมีเสียงน้องพร้อม — แยกเครื่องตามที่รองรับ (ช่องที่ไม่มีในเครื่อง = แจ้งเตือนไม่แสดงเลย)
     *
     * 1. คลิปเสียงปลุก + ปลุกได้ (ร้านเปิดอยู่) + แอปรุ่นที่มีช่อง al_* → ช่อง al_* ดังแม้เครื่องปิดเสียง
     *    ⚠️ ไม่ดูสวิตช์เสียงน้องพร้อมในแอป — เจ้าของระบบสั่งให้ออเดอร์/ไรเดอร์ถึงร้านดังเสมอ
     * 2. แอปรุ่นที่มีเสียงน้องพร้อม + ไม่ได้ปิดเสียง → ช่อง np_*
     * 3. เครื่องอื่น → ช่องเดิม + เสียง default
     *
     * @param  \Illuminate\Support\Collection<int, MobileDevice>  $devices
     * @param  array{key: string, channel: string, sound: string}  $voiceClip
     * @param  array{alarm?: bool, ttl?: ?int, tag?: ?string}  $delivery
     */
    private function sendWithVoice($devices, string $title, string $body, array $data, array $voiceClip, array $delivery = []): array
    {
        $alarm = NongPromptVoice::isAlarm($voiceClip['key']) && ($delivery['alarm'] ?? true);
        $delivery['time_sensitive'] = $alarm;

        $alarmTokens = [];
        $voiceTokens = [];
        $plainTokens = [];
        foreach ($devices as $device) {
            $token = (string) $device->push_token;
            if ($token === '') {
                continue;
            }

            if ($alarm && NongPromptVoice::deviceSupportsAlarm($device->app_version)) {
                $alarmTokens[] = $token;
            } elseif (NongPromptVoice::deviceSupports($device->app_version, $device->getAttribute('voice_alerts'))) {
                $voiceTokens[] = $token;
            } else {
                $plainTokens[] = $token;
            }
        }

        // token เดียวกันอยู่สองแถว (ย้ายเครื่อง/ลงทะเบียนซ้ำ) → ส่งแบบเสียงครั้งเดียวพอ
        $alarmTokens = array_values(array_unique($alarmTokens));
        $voiceTokens = array_values(array_diff(array_unique($voiceTokens), $alarmTokens));
        $plainTokens = array_values(array_diff(array_unique($plainTokens), $alarmTokens, $voiceTokens));

        $alarmClip = ['channel' => NongPromptVoice::alarmChannel($voiceClip['key'])] + $voiceClip;

        $parts = [
            $this->send($alarmTokens, $title, $body, $data, $alarmClip, $delivery),
            $this->send($voiceTokens, $title, $body, $data, $voiceClip, $delivery),
            $this->send($plainTokens, $title, $body, $data, null, $delivery),
        ];

        return [
            'success' => array_sum(array_column($parts, 'success')),
            'failed' => array_sum(array_column($parts, 'failed')),
            'errors' => array_merge(...array_column($parts, 'errors')),
        ];
    }

    /** คอลัมน์ mobile_devices ที่ต้องใช้ (voice_alerts มีหลัง migration 2026_12_19_160000 เท่านั้น) */
    private static function deviceColumns(bool $withVoice): array
    {
        if (! $withVoice) {
            return ['id', 'push_token'];
        }

        static $hasVoiceColumn = null;
        if ($hasVoiceColumn === null) {
            try {
                $hasVoiceColumn = \Illuminate\Support\Facades\Schema::hasColumn('mobile_devices', 'voice_alerts');
            } catch (\Throwable) {
                $hasVoiceColumn = false;
            }
        }

        return $hasVoiceColumn
            ? ['id', 'push_token', 'app_version', 'voice_alerts']
            : ['id', 'push_token', 'app_version'];
    }

    /** อายุของบันทึก "เพิ่งส่งไป" (วินาที) */
    private const RECENT_PUSH_TTL = 120;

    /**
     * ผู้ใช้นี้เพิ่งได้รับ push หัวข้อ+ข้อความนี้ (ผ่าน sendToUser) ภายใน 2 นาทีหรือไม่
     *
     * ส่ง $data มาด้วย = คนละออเดอร์/คนละงานไม่นับว่าซ้ำ แม้ข้อความเหมือนกันทุกตัว
     * (เช่น งานไรเดอร์สองงานที่รายได้และระยะทางเท่ากัน — เดิมงานที่สองไม่ดังเลย)
     */
    public static function wasRecentlyPushed(int $userId, string $title, string $body, array $data = []): bool
    {
        $recent = self::recentPush($userId, $title, $body);
        if ($recent === null) {
            return false;
        }

        $ref = self::pushReference($data);

        return $ref === '' || $recent['ref'] === '' || $recent['ref'] === $ref;
    }

    /** สะพานเพิ่งส่งข้อความนี้ของออเดอร์/งานเดียวกันให้ผู้ใช้นี้ไปแล้ว */
    private static function pushedByBridge(int $userId, string $title, string $body, array $data): bool
    {
        $ref = self::pushReference($data);
        $recent = $ref !== '' ? self::recentPush($userId, $title, $body) : null;

        return $recent !== null && $recent['bridge'] && $recent['ref'] === $ref;
    }

    /** ออเดอร์/งานที่ข้อความนี้พูดถึง ('' = ไม่ผูกกับออเดอร์หรืองาน) */
    private static function pushReference(array $data): string
    {
        foreach (['job_id', 'order_id'] as $key) {
            if (! empty($data[$key]) && is_scalar($data[$key])) {
                return $key.':'.$data[$key];
            }
        }

        return '';
    }

    /** @return array{ref: string, bridge: bool}|null */
    private static function recentPush(int $userId, string $title, string $body): ?array
    {
        try {
            $value = \Illuminate\Support\Facades\Cache::get(self::recentPushKey($userId, $title, $body));
        } catch (\Throwable $e) {
            return null;
        }

        return match (true) {
            is_array($value) => ['ref' => (string) ($value['ref'] ?? ''), 'bridge' => (bool) ($value['bridge'] ?? false)],
            $value === null, $value === false => null,
            default => ['ref' => '', 'bridge' => false], // ค่าที่จดก่อนอัปเดตระบบ
        };
    }

    private static function rememberPushed(int $userId, string $title, string $body, array $data, bool $bridge): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put(
                self::recentPushKey($userId, $title, $body),
                ['ref' => self::pushReference($data), 'bridge' => $bridge],
                self::RECENT_PUSH_TTL
            );
        } catch (\Throwable $e) {
            // cache ใช้ไม่ได้ → อย่างมากเด้งซ้ำ 1 ครั้ง ห้ามทำให้การส่ง push ล้ม
        }
    }

    private static function recentPushKey(int $userId, string $title, string $body): string
    {
        return 'expo_push_recent:'.$userId.':'.sha1(trim($title)."\n".trim($body));
    }

    /**
     * ส่งไปยังทุกเครื่อง (Broadcast)
     */
    public function broadcast(string $title, string $body, array $data = []): array
    {
        $tokens = MobileDevice::whereNotNull('push_token')
            ->where('is_active', true)
            ->pluck('push_token')
            ->toArray();

        return $this->send($tokens, $title, $body, $data);
    }

    /**
     * ส่งไปยัง Platform เฉพาะ
     *
     * @param  string  $platform  'ios' หรือ 'android'
     */
    public function sendToPlatform(string $platform, string $title, string $body, array $data = []): array
    {
        $tokens = MobileDevice::where('platform', $platform)
            ->whereNotNull('push_token')
            ->where('is_active', true)
            ->pluck('push_token')
            ->toArray();

        return $this->send($tokens, $title, $body, $data);
    }

    /** ช่องแจ้งเตือน Android ที่แอปสร้างไว้ (services/notifications.ts → setupAndroidChannels) */
    private const ANDROID_CHANNELS = ['default', 'important', 'orders', 'messages', 'promotions'];

    /**
     * ช่องแจ้งเตือน Android ของข้อความนี้
     *
     * ระบุ data.channel มาเอง (ต้องเป็นช่องที่แอปมี) → ใช้ตามนั้น
     * งานไรเดอร์ (push_channel = rider) → orders (สำคัญสูง มีเสียง เด้งบนจอ) — ไรเดอร์ต้องรู้ทันทีว่ามีงานเข้า
     * อื่นๆ → default
     */
    public static function androidChannelFor(array $data): string
    {
        $channel = $data['channel'] ?? null;
        if (is_string($channel) && in_array($channel, self::ANDROID_CHANNELS, true)) {
            return $channel;
        }

        return ($data['push_channel'] ?? null) === 'rider' ? 'orders' : 'default';
    }

    /**
     * 🔘 (2026-12-25) ชุดปุ่มบนแจ้งเตือน: ไรเดอร์ "รับงาน" / ร้าน "รับ 15 นาที"
     *
     * ปุ่มถูกลงทะเบียนไว้ในแอป (thaiprompt/components/alerts/notificationActions.ts — รหัสต้องตรงกัน)
     * แอปรุ่นเก่าไม่รู้จักรหัส = แจ้งเตือนไม่มีปุ่ม แตะเปิดได้เหมือนเดิม
     *
     * @param  array<string, mixed>  $data
     */
    public static function actionCategoryFor(array $data): ?string
    {
        $type = $data['type'] ?? null;
        if ($type === 'rider_job_offer' && (int) ($data['job_id'] ?? 0) > 0) {
            return 'rider_job_offer';
        }

        // ออเดอร์ที่ยังรอร้านกดรับเท่านั้น (ใหม่ / เตือนซ้ำ / ใกล้หมดเวลา)
        $waiting = ['seller_new_order', 'seller_order_reminder', 'seller_order_urgent'];
        if (($data['role'] ?? null) !== 'seller' || (int) ($data['order_id'] ?? 0) <= 0
            || ! in_array($data['voice'] ?? null, $waiting, true)) {
            return null;
        }

        return ['fresh_market_order' => 'fm_new_order', 'shop_order' => 'shop_new_order'][$type] ?? null;
    }

    /**
     * 🔔 (2026-10-13) เป็น FCM device token (Android) ไหม — ยาว ไม่มีวงเล็บแบบ Expo มีแค่ตัวอักษร/ตัวเลข/:-_
     */
    public static function isFcmDeviceToken(string $token): bool
    {
        return strlen($token) >= 100
            && strlen($token) <= 500
            && preg_match('/^[A-Za-z0-9_:\-]+$/', $token) === 1;
    }

    /**
     * 🔔 (2026-10-13) ส่งตรงผ่าน FCM HTTP v1 (Firebase project plptdb · service account ฝั่งเซิร์ฟเวอร์)
     *
     * เป็นข้อความ data-only รูปแบบเดียวกับ Expo Push (title / message / body / channelId / sound)
     * → expo-notifications ในแอปสร้างแจ้งเตือนเอง แม้แอปปิดอยู่ (priority high) และกดแล้วได้ data เดิมครบ
     * token ที่ FCM บอกว่าใช้ไม่ได้แล้ว (ถอนแอป/ล้างข้อมูล) → ล้างออกจาก mobile_devices ไม่ยิงซ้ำ
     *
     * @param  list<string>  $tokens
     * @param  array{success: int, failed: int, errors: array<int, string>}  $results
     * @param  int|null  $ttl  อายุข้อความ (วินาที) null = 24 ชม.
     * @param  string|null  $tag  ป้าย: expo-notifications ใช้ data.tag เป็นเลขแจ้งเตือน → อันใหม่แทนที่อันเก่าที่ป้ายเดียวกัน
     * @param  string|null  $category  ชุดปุ่มบนแจ้งเตือน (actionCategoryFor)
     */
    private function sendViaFcm(array $tokens, string $title, string $body, array $data, string $channelId, array &$results, string $sound = 'default', ?int $ttl = null, ?string $tag = null, ?string $category = null): void
    {
        $client = app(FcmHttpV1Client::class);

        if (! $client->isConfigured()) {
            $results['failed'] += count($tokens);
            $results['errors'][] = 'FCM not configured';
            Log::error('ExpoPushService: FCM ยังไม่ได้ตั้งค่า (ไฟล์ service account) — ส่งแจ้งเตือนเครื่อง Android ไม่ได้', [
                'tokens' => count($tokens),
            ]);

            return;
        }

        $payload = [
            'title' => $title,
            'message' => $body,
            'body' => json_encode($data === [] ? new \stdClass : $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'channelId' => $channelId,
            'sound' => $sound,
        ] + ($tag !== null && $tag !== '' ? ['tag' => $tag] : [])
            + ($category !== null ? ['categoryId' => $category] : []);

        $extra = $ttl !== null ? ['android' => ['ttl' => $ttl.'s']] : [];

        foreach ($tokens as $token) {
            $result = $client->send($token, $payload, null, null, $extra);

            if ($result->ok) {
                $results['success']++;

                continue;
            }

            $results['failed']++;
            $results['errors'][] = 'FCM: '.($result->error ?? 'HTTP '.$result->status);

            if ($result->invalidToken) {
                MobileDevice::where('push_token', $token)->update(['push_token' => null]);
                Log::info('ExpoPushService: ล้าง FCM token ที่ใช้ไม่ได้แล้ว', ['error' => $result->error]);
            }
        }
    }

    /**
     * ตรวจสอบว่าเป็น Expo Push Token ที่ถูกต้องหรือไม่
     *
     * รองรับรูปแบบ:
     * - ExponentPushToken[xxxx]
     * - ExpoPushToken[xxxx]
     */
    private function isValidExpoPushToken(string $token): bool
    {
        // รองรับทั้ง ExponentPushToken และ ExpoPushToken
        return preg_match('/^Expo(nent)?PushToken\[.+\]$/', $token) === 1;
    }

    /**
     * ประมวลผล response จาก Expo API
     *
     * ใบตอบเรียงลำดับเดียวกับข้อความที่ส่ง → token ที่ Expo บอกว่า DeviceNotRegistered (ถอนแอป/ลงใหม่)
     * ถูกล้างออกจาก mobile_devices ไม่ยิงซ้ำ (แบบเดียวกับทาง FCM)
     *
     * @param  list<string>  $tokens  token ตามลำดับข้อความในก้อนนี้
     */
    private function processResponse(array $responseData, array &$results, array $tokens = []): void
    {
        if (! isset($responseData['data']) || ! is_array($responseData['data'])) {
            // ตอบ 200 แต่ไม่มีใบตอบ = ไม่รู้ว่าส่งถึงใคร → นับว่าไม่สำเร็จ (งานออเดอร์จะได้ลองใหม่)
            $results['failed'] += count($tokens);
            $results['errors'][] = 'Expo: no tickets in response';

            return;
        }

        foreach (array_values($responseData['data']) as $index => $item) {
            if (isset($item['status']) && $item['status'] === 'ok') {
                $results['success']++;

                continue;
            }

            $results['failed']++;
            if (isset($item['message'])) {
                $results['errors'][] = $item['message'];
            }

            if (($item['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($tokens[$index])) {
                MobileDevice::where('push_token', $tokens[$index])->update(['push_token' => null]);
                Log::info('ExpoPushService: ล้าง Expo token ที่ใช้ไม่ได้แล้ว');
            }
        }
    }

    /**
     * ดึง push tokens สำหรับ notification
     */
    private function getTokensForNotification(MobilePushNotification $notification): array
    {
        $query = MobileDevice::whereNotNull('push_token')
            ->where('is_active', true);

        // กรองตาม target_platform (all = ทุกเครื่อง)
        if (in_array($notification->target_platform, ['ios', 'android'], true)) {
            $query->where('platform', $notification->target_platform);
        }

        return $query->pluck('push_token')->toArray();
    }
}
