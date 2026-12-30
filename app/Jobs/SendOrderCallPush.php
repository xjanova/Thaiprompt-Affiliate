<?php

namespace App\Jobs;

use App\Models\OrderCall;
use App\Services\ExpoPushService;
use App\Services\OrderChat\ShopCallReach;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * 📞 push "มีสายเข้า" ถึงผู้รับสาย — data push ความสำคัญสูง (FCM ตรงสำหรับ Android / Expo สำหรับ iOS)
 *
 * ส่งตรงผ่าน ExpoPushService (ไม่ผ่านสะพาน SendNotificationPush ที่หน่วง 5 วินาที — สายเรียกเข้าต้องถึงทันที)
 * ไม่สร้างแจ้งเตือนในกล่อง (สายที่ไม่ได้รับจะมีแจ้งเตือน "โทรไม่ได้รับ" แยกต่างหาก)
 * ❌ ห้าม LINE push
 */
class SendOrderCallPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** ห้าม retry — เด้งเรียกสายซ้ำหลังสายจบแล้วแย่กว่าไม่เด้ง */
    public int $tries = 1;

    public int $timeout = 30;

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $inquiry  สายสอบถามร้าน: ส่งเฉพาะเครื่องที่มีจอรับสาย + ใช้เสียงกริ่ง
     * @param  bool  $settled  สายสอบถามไม่ต้องรับแล้ว: แทนที่แจ้งเตือนที่กำลังดังด้วยแบบเงียบ
     */
    public function __construct(
        public int $callId,
        public int $userId,
        public string $title,
        public string $body,
        public array $data,
        public bool $inquiry = false,
        public bool $settled = false,
    ) {}

    public function handle(ExpoPushService $expo): void
    {
        try {
            if ($this->settled) {
                $this->replaceRinging($expo);

                return;
            }

            // สายจบไปแล้วระหว่างรอ = ไม่ต้องเด้ง
            $status = OrderCall::query()->whereKey($this->callId)->value('status');
            if ($status !== OrderCall::STATUS_RINGING) {
                return;
            }

            if ($this->inquiry) {
                $tokens = ShopCallReach::callDevices($this->userId)->pluck('push_token')->all();
                $expo->send($tokens, $this->title, $this->body, $this->data, ShopCallReach::RINGTONE, [
                    // เลยเวลาเรียกแล้วไม่ต้องเด้งไล่หลัง
                    'ttl' => (int) config('order_chat.calls.ring_seconds', 45),
                    'time_sensitive' => true,
                    'tag' => ShopCallReach::pushTag($this->callId),
                ]);

                return;
            }

            $expo->sendToUser($this->userId, $this->title, $this->body, $this->data);
        } catch (\Throwable $e) {
            Log::warning('SendOrderCallPush: failed', ['call_id' => $this->callId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ร้านมีหลายเครื่อง: รับ/ปฏิเสธที่เครื่องหนึ่งแล้ว เครื่องอื่นที่ปิดจออยู่ต้องเลิกดัง
     * (เฉพาะ FCM ของ Android — แทนที่ด้วยป้ายเดียวกันได้ · ทางอื่นจะกลายเป็นแจ้งเตือนใหม่เพิ่มขึ้นมา)
     */
    private function replaceRinging(ExpoPushService $expo): void
    {
        $tokens = ShopCallReach::callDevices($this->userId)->pluck('push_token')
            ->filter(fn (string $token) => ExpoPushService::isFcmDeviceToken($token))->values()->all();

        if ($tokens !== []) {
            $expo->send($tokens, $this->title, $this->body, $this->data, ShopCallReach::SILENT, [
                'ttl' => (int) config('order_chat.calls.ring_seconds', 45),
                'tag' => ShopCallReach::pushTag($this->callId),
            ]);
        }
    }
}
