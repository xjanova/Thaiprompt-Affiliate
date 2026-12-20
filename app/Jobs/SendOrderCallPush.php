<?php

namespace App\Jobs;

use App\Models\OrderCall;
use App\Services\ExpoPushService;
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
     */
    public function __construct(
        public int $callId,
        public int $userId,
        public string $title,
        public string $body,
        public array $data,
    ) {}

    public function handle(ExpoPushService $expo): void
    {
        // สายจบไปแล้วระหว่างรอ = ไม่ต้องเด้ง
        $status = OrderCall::query()->whereKey($this->callId)->value('status');
        if ($status !== OrderCall::STATUS_RINGING) {
            return;
        }

        try {
            $expo->sendToUser($this->userId, $this->title, $this->body, $this->data);
        } catch (\Throwable $e) {
            Log::warning('SendOrderCallPush: failed', ['call_id' => $this->callId, 'error' => $e->getMessage()]);
        }
    }
}
