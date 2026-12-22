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
 * ปิดไม่ทัน (ลูกค้ารูดบัตรไปก่อน) = เงินถูกคืนเข้ากระเป๋าโดย PaymentService::completePayment
 */
class CloseStripeCheckoutSessionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 40;

    public function __construct(public string $sessionId) {}

    public function handle(OrderStripeService $stripe): void
    {
        $stripe->expireSession($this->sessionId);
    }
}
