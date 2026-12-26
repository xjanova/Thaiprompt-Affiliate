<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Payout\WithdrawalPayoutService;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * 🏦 โอนเงินถอนผ่าน SCB API หลังอนุมัติ (2026-12-21)
 *
 * ส่งด้วย dispatchAfterResponse() — ตอบหน้าแอดมินก่อน แล้วค่อยคุยกับธนาคารใน process เดิม (ไม่ต้องมี queue worker)
 * ล้ม/process ตายกลางทาง = แถว withdrawal_payouts ค้างสถานะเปิด → คำสั่ง payouts:reconcile ปิดผลให้ทุก 5 นาที
 */
class ProcessWithdrawalPayoutJob
{
    use Dispatchable;

    public function __construct(
        public int $withdrawalId,
        public string $trigger = 'auto',
        public ?int $triggeredBy = null,
    ) {}

    public function handle(WithdrawalPayoutService $service): void
    {
        $withdrawal = WithdrawalRequest::find($this->withdrawalId);
        if (! $withdrawal) {
            return;
        }

        try {
            $service->start($withdrawal, $this->trigger, $this->triggeredBy ? User::find($this->triggeredBy) : null);
        } catch (\Throwable $e) {
            // เงื่อนไขไม่ผ่าน (ปิดระบบ/สถานะเปลี่ยน/มีรายการอยู่แล้ว) — คำขอยังรอโอนตามเดิม
            Log::warning('ProcessWithdrawalPayoutJob: ไม่ได้สั่งโอน', [
                'withdrawal_id' => $this->withdrawalId,
                'trigger' => $this->trigger,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
