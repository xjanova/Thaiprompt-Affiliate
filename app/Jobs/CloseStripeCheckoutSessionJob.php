<?php

namespace App\Jobs;

use App\Services\Payment\OrderStripeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 💳 (2026-12-22) ปิดหน้าจ่ายบัตรของ Stripe ที่ยังเปิดค้างของออเดอร์ที่ยกเลิก/จ่ายด้วยวิธีอื่นแล้ว
 *
 * แยกเป็นงานคิวเพราะเป็นการเรียก API ภายนอก ห้ามทำระหว่างล็อกออเดอร์
 * ต่อ Stripe ไม่ได้ชั่วคราว → ลองใหม่ · ปิดไม่ทัน (ลูกค้ารูดบัตรไปก่อน) = เงินถูกคืนเข้ากระเป๋าโดย PaymentService::completePayment
 */
class CloseStripeCheckoutSessionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $timeout = 40;

    /** @var array<int, int> วินาทีที่รอก่อนลองใหม่ (หน้าจ่ายมีอายุ 31 นาที จึงไม่รอนาน) */
    public array $backoff = [10, 60, 180];

    public function __construct(public string $sessionId) {}

    public function handle(OrderStripeService $stripe): void
    {
        // คิวแบบ sync ทำงานในคำขอของผู้ใช้เลย ลองใหม่ไม่ได้ → ห้ามโยน error ใส่หน้าเว็บ
        $stripe->expireSession($this->sessionId, $this->job?->getConnectionName() !== 'sync');
    }
}
