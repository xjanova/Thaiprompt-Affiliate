<?php

namespace App\Http\Controllers;

use App\Models\FreshMarketSetting;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketLineService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * FreshMarketWebhookController - LINE Webhook สำหรับตลาดไทยพร้อม
 *
 * รับ Events จาก LINE OA ตลาดไทยพร้อม (แยก OA จากดูดวง)
 * ตาม pattern ของ LineFortuneWebhookController
 */
class FreshMarketWebhookController extends Controller
{
    protected FreshMarketSetting $settings;

    protected FreshMarketLineService $lineService;

    protected ?FreshMarketChannelManager $channelManager = null;

    public function __construct()
    {
        $this->settings = FreshMarketSetting::getSettings();
        $this->lineService = new FreshMarketLineService($this->settings);
        // ChannelManager จะสร้างเมื่อใช้งานจริง (lazy-load) เพื่อให้ webhook ตอบ 200 เร็ว
    }

    /**
     * สร้าง ChannelManager แบบ lazy-load เพื่อไม่ให้ constructor ช้า
     */
    protected function getChannelManager(): FreshMarketChannelManager
    {
        if ($this->channelManager === null) {
            $this->channelManager = new FreshMarketChannelManager($this->settings);
        }

        return $this->channelManager;
    }

    /**
     * รับ Webhook Events จาก LINE Platform
     */
    public function handle(Request $request): Response
    {
        // ตรวจสอบว่า LINE ตั้งค่าแล้ว
        if (! $this->settings->isLineConfigured()) {
            Log::debug('FreshMarketWebhook: LINE ยังไม่ได้ตั้งค่า');

            return response('LINE not configured', 200);
        }

        // ตรวจสอบลายเซ็น
        $signature = $request->header('X-Line-Signature');
        $body = $request->getContent();

        if (! $this->lineService->verifySignature($body, $signature ?? '')) {
            Log::warning('FreshMarketWebhook: ลายเซ็นไม่ถูกต้อง', [
                'ip' => $request->ip(),
            ]);

            return response('Invalid signature', 400);
        }

        // Parse events
        $data = json_decode($body, true);
        $events = $data['events'] ?? [];

        $failedCount = 0;
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            // LINE ส่ง event เดิมซ้ำ (redelivery) เมื่อเราตอบช้า — prod เห็นซ้ำทุก ~60 วินาที
            // ประมวลผลซ้ำ = เรียก AI ซ้ำเปลืองโควตา + ใช้ replyToken ที่ใช้ไปแล้ว (Invalid reply token)
            $eventId = $event['webhookEventId'] ?? null;
            if (is_string($eventId) && $eventId !== '' && $this->alreadyHandled($eventId)) {
                Log::info('FreshMarketWebhook: ข้าม event ที่เคยประมวลผลแล้ว', ['webhook_event_id' => $eventId]);

                continue;
            }

            try {
                $this->handleEvent($event);
            } catch (\Throwable $e) {
                // \Throwable: TypeError/Error ก็ต้องไม่ทำให้ webhook ตอบ 500 และอีเวนต์ที่เหลือในชุดเดียวกันหายไปด้วย
                $failedCount++;
                Log::error('FreshMarketWebhook: Error processing event', [
                    'error' => $e->getMessage(),
                    'event_type' => $event['type'] ?? 'unknown',
                    'trace' => $e->getTraceAsString(),
                ]);
                $this->apologize($event);
            }
        }

        // LINE จะ retry ถ้า status ≠ 200 — คืน 200 เสมอเพื่อป้องกัน retry ซ้ำ
        // แต่ log ไว้เพื่อ monitoring
        if ($failedCount > 0) {
            Log::warning("FreshMarketWebhook: {$failedCount}/".count($events).' events failed');
        }

        return response('OK', 200);
    }

    /**
     * ประมวลผลพังกลางทาง → ลูกค้าต้องได้คำตอบ ไม่ใช่ความเงียบ (reply ฟรี ไม่ใช้ push)
     *
     * ถ้าตอบไปแล้วก่อนพัง LINE จะไม่รับ replyToken เดิมซ้ำ ลูกค้าจึงไม่ได้ข้อความซ้อน
     */
    protected function apologize(array $event): void
    {
        $replyToken = $event['replyToken'] ?? null;
        if (! is_string($replyToken) || $replyToken === '' || ! in_array($event['type'] ?? null, ['message', 'postback'], true)) {
            return;
        }

        try {
            $this->lineService->replyMessage($replyToken, [[
                'type' => 'text',
                'text' => "ขอโทษครับ ระบบขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้งนะครับ 🙏\n\nถ้ากำลังสั่งซื้ออยู่ พิมพ์ \"สถานะ\" เช็คออเดอร์ก่อนกดซ้ำครับ",
            ]]);
        } catch (\Throwable $e) {
            Log::error('FreshMarketWebhook: ส่งข้อความขอโทษไม่สำเร็จ', ['error' => $e->getMessage()]);
        }
    }

    /**
     * event นี้เคยประมวลผลไปแล้วหรือยัง (จำไว้ 10 นาที)
     *
     * cache มีปัญหา = ถือว่ายังไม่เคย — ยอมตอบซ้ำดีกว่าไม่ตอบลูกค้าเลย
     */
    protected function alreadyHandled(string $eventId): bool
    {
        try {
            return ! cache()->add('fm_line_event:'.$eventId, 1, now()->addMinutes(10));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * แยกประเภท Event แล้วส่งไปจัดการ
     */
    protected function handleEvent(array $event): void
    {
        $eventType = $event['type'] ?? null;

        match ($eventType) {
            'message' => $this->handleMessageEvent($event),
            'follow' => $this->handleFollowEvent($event),
            'unfollow' => $this->handleUnfollowEvent($event),
            'postback' => $this->handlePostbackEvent($event),
            default => Log::debug('FreshMarketWebhook: Event type ไม่รองรับ', ['type' => $eventType]),
        };
    }

    /**
     * จัดการ Message Event
     */
    protected function handleMessageEvent(array $event): void
    {
        $userId = $event['source']['userId'] ?? null;
        $messageType = $event['message']['type'] ?? null;
        $replyToken = $event['replyToken'] ?? null;

        if (! $userId) {
            return;
        }

        // Flood protection
        // ใช้ cache add + increment เพื่อป้องกัน race condition
        // add() จะสร้าง key เฉพาะเมื่อยังไม่มี (atomic) แล้ว increment ตาม
        // รูปนับแยกและให้มากกว่า: เลือกหลายรูปแล้วส่งครั้งเดียว LINE แยกเป็นข้อความละรูป (ลงขายได้ 5 รูป เดิมรูปที่ 5 โดนตัดทิ้งเสมอ)
        $isPhoto = $messageType === 'image';
        $floodKey = $isPhoto ? "fm_flood_photo:{$userId}" : "fm_flood:{$userId}";
        $floodLimit = $isPhoto ? 11 : 5;
        cache()->add($floodKey, 0, now()->addSeconds(10));
        $floodCount = (int) cache()->increment($floodKey);

        if ($floodCount >= $floodLimit) {
            Log::warning('FreshMarketWebhook: Flood detected', ['user_id' => $userId]);

            if ($replyToken && $floodCount === $floodLimit) {
                $this->lineService->replyMessage($replyToken, [
                    ['type' => 'text', 'text' => '⚠️ ส่งข้อความเร็วเกินไปครับ กรุณารอสักครู่นะครับ'],
                ]);
            }

            return;
        }

        // ดึงโปรไฟล์ (cache อยู่แล้วใน LineService ไม่ต้อง call ทุกครั้ง)
        $extra = [
            'reply_token' => $replyToken,
            'user_profile' => $this->lineService->getUserProfile($userId),
        ];

        switch ($messageType) {
            case 'text':
                $messageText = $event['message']['text'] ?? '';
                $this->getChannelManager()->processMessage($userId, $messageText, $extra);
                break;

            case 'image':
                $messageId = $event['message']['id'] ?? '';
                $this->getChannelManager()->processImage($userId, $messageId, $extra);
                break;

            case 'location':
                $lat = $event['message']['latitude'] ?? 0;
                $lng = $event['message']['longitude'] ?? 0;
                // ที่อยู่ข้อความที่ LINE แนบมากับพิกัด (ใช้เป็นที่อยู่จัดส่งไรเดอร์)
                $extra['address'] = $event['message']['address'] ?? null;
                $this->getChannelManager()->processLocation($userId, $lat, $lng, $extra);
                break;

            case 'sticker':
                // ไม่ต้องทำอะไร - ตอบเป็นมิตร
                if ($replyToken) {
                    $this->lineService->replyMessage($replyToken, [
                        ['type' => 'text', 'text' => '😊 น่ารักจังครับ! มีอะไรให้พี่ตลาดช่วยไหมครับ? พิมพ์ชื่อของที่อยากได้ หรือถามเรื่องไทยพร้อมได้เลย'],
                    ]);
                }
                break;

            default:
                if ($replyToken) {
                    $this->lineService->replyMessage($replyToken, [
                        ['type' => 'text', 'text' => 'ขอโทษครับ พี่ตลาดรับได้เฉพาะข้อความ รูปภาพ และตำแหน่งครับ 😊'],
                    ]);
                }
        }
    }

    /**
     * จัดการ Follow Event (เพิ่มเพื่อน)
     */
    protected function handleFollowEvent(array $event): void
    {
        $userId = $event['source']['userId'] ?? null;
        $replyToken = $event['replyToken'] ?? null;

        if (! $userId) {
            return;
        }

        Log::info('FreshMarketWebhook: ผู้ใช้เพิ่มเพื่อน', ['user_id' => $userId]);

        $this->getChannelManager()->handleFollow($userId, [
            'reply_token' => $replyToken,
        ]);
    }

    /**
     * จัดการ Unfollow Event (ลบเพื่อน)
     */
    protected function handleUnfollowEvent(array $event): void
    {
        $userId = $event['source']['userId'] ?? null;

        if (! $userId) {
            return;
        }

        Log::info('FreshMarketWebhook: ผู้ใช้ลบเพื่อน', ['user_id' => $userId]);

        $this->getChannelManager()->handleUnfollow($userId);
    }

    /**
     * จัดการ Postback Event (กดปุ่ม)
     */
    protected function handlePostbackEvent(array $event): void
    {
        $userId = $event['source']['userId'] ?? null;
        $data = $event['postback']['data'] ?? '';
        $replyToken = $event['replyToken'] ?? null;

        if (! $userId || ! $data) {
            return;
        }

        Log::debug('FreshMarketWebhook: Postback', [
            'user_id' => $userId,
            'data' => $data,
        ]);

        $this->getChannelManager()->handlePostback($userId, $data, [
            'reply_token' => $replyToken,
        ]);
    }
}
