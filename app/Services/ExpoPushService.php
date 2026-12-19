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
     */
    public function send(array $pushTokens, string $title, string $body, array $data = [], ?array $voiceClip = null): array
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
            ];
        }

        if ($fcmTokens !== []) {
            $this->sendViaFcm($fcmTokens, $title, $body, $data, $channelId, $results, $sound);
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
                    $responseData = $response->json();
                    $this->processResponse($responseData, $results);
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
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = []): array
    {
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
            ? $this->send($tokens, $title, $body, $data)
            : $this->sendWithVoice($devices, $title, $body, $data, $voiceClip);

        // 🔔 (2026-09-25) จดไว้ว่าเพิ่งส่งหัวข้อ+ข้อความนี้ให้ผู้ใช้นี้แล้ว — ให้สะพาน
        //    NotificationService → push (App\Jobs\SendNotificationPush) ไม่ยิงซ้ำ
        //    เมื่อโค้ดต้นทางทั้งสร้างแจ้งเตือนในระบบและยิง push เองในเหตุการณ์เดียวกัน
        //    (จดอย่างเดียว ไม่เปลี่ยนพฤติกรรมการส่งของผู้เรียกเดิม)
        if ($results['success'] > 0) {
            self::rememberPushed($userId, $title, $body);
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
     * 🔊 ส่งแบบมีเสียงน้องพร้อม — แยกเครื่องที่รองรับ (แอปรุ่นใหม่ + ไม่ได้ปิดเสียง) ออกจากเครื่องอื่น
     * เครื่องรองรับ → ช่อง np_* + ไฟล์เสียง · เครื่องอื่น → ช่องเดิม (ช่องที่ไม่มีในเครื่อง = แจ้งเตือนไม่แสดงเลย)
     *
     * @param  \Illuminate\Support\Collection<int, MobileDevice>  $devices
     * @param  array{key: string, channel: string, sound: string}  $voiceClip
     */
    private function sendWithVoice($devices, string $title, string $body, array $data, array $voiceClip): array
    {
        $voiceTokens = [];
        $plainTokens = [];
        foreach ($devices as $device) {
            $token = (string) $device->push_token;
            if ($token === '') {
                continue;
            }

            if (NongPromptVoice::deviceSupports($device->app_version, $device->getAttribute('voice_alerts'))) {
                $voiceTokens[] = $token;
            } else {
                $plainTokens[] = $token;
            }
        }

        // token เดียวกันอยู่สองแถว (ย้ายเครื่อง/ลงทะเบียนซ้ำ) → ส่งแบบเสียงครั้งเดียวพอ
        $voiceTokens = array_values(array_unique($voiceTokens));
        $plainTokens = array_values(array_diff(array_unique($plainTokens), $voiceTokens));

        $voiced = $this->send($voiceTokens, $title, $body, $data, $voiceClip);
        $plain = $this->send($plainTokens, $title, $body, $data);

        return [
            'success' => $voiced['success'] + $plain['success'],
            'failed' => $voiced['failed'] + $plain['failed'],
            'errors' => array_merge($voiced['errors'], $plain['errors']),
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
     */
    public static function wasRecentlyPushed(int $userId, string $title, string $body): bool
    {
        try {
            return \Illuminate\Support\Facades\Cache::has(self::recentPushKey($userId, $title, $body));
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function rememberPushed(int $userId, string $title, string $body): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put(self::recentPushKey($userId, $title, $body), true, self::RECENT_PUSH_TTL);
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
     */
    private function sendViaFcm(array $tokens, string $title, string $body, array $data, string $channelId, array &$results, string $sound = 'default'): void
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
        ];

        foreach ($tokens as $token) {
            $result = $client->send($token, $payload);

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
     */
    private function processResponse(array $responseData, array &$results): void
    {
        if (! isset($responseData['data'])) {
            return;
        }

        foreach ($responseData['data'] as $item) {
            if (isset($item['status']) && $item['status'] === 'ok') {
                $results['success']++;
            } else {
                $results['failed']++;
                if (isset($item['message'])) {
                    $results['errors'][] = $item['message'];
                }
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
