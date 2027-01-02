<?php

namespace App\Console\Commands;

use App\Models\BankPayoutSetting;
use App\Models\WithdrawalPayout;
use App\Services\Payout\WithdrawalPayoutService;
use Illuminate\Console\Command;

/**
 * 🏦 ถามสถานะการโอนเงินถอนผ่าน SCB ที่ยังไม่จบ (2026-12-21)
 *
 * รันทุก 5 นาที (routes/console.php) — SCB แนะนำถามทุก ~6 นาที สถานะสุดท้ายภายใน 45 นาที
 * ไม่มีรายการค้าง = ไม่เรียกธนาคารเลย
 */
class ReconcileWithdrawalPayouts extends Command
{
    protected $signature = 'payouts:reconcile {--limit=50 : จำนวนรายการสูงสุดต่อรอบ}';

    protected $description = 'ถามสถานะการโอนเงินถอนผ่าน SCB ที่ยังไม่ได้ผล แล้วปิดคำขอถอนตามผลจริง';

    public function handle(WithdrawalPayoutService $service): int
    {
        // คำขอที่อนุมัติไว้แล้วและถึงวันโอนของรอบ → สั่งโอน (เปิดโอนอัตโนมัติไว้เท่านั้น)
        if ($queued = $service->queueDue(max(1, (int) $this->option('limit')))) {
            $this->info("สั่งโอนคำขอที่ถึงรอบ {$queued} รายการ");
        }

        $open = WithdrawalPayout::query()
            ->whereIn('status', WithdrawalPayout::OPEN_STATUSES)
            ->whereNull('batch_id') // ไฟล์โอนรอแอดมินบันทึกผล ไม่มีอะไรให้ถามธนาคาร
            // เว้นรายการที่เพิ่งเริ่ม — job ที่สั่งโอนอาจยังคุยกับธนาคารอยู่
            ->where('updated_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        if ($open->isEmpty()) {
            return self::SUCCESS;
        }

        $settings = BankPayoutSetting::current();
        $done = 0;
        foreach ($open as $payout) {
            $after = $service->reconcile($payout, $settings);
            if (! $after->isOpen()) {
                $done++;
            }
        }

        $this->info("ตรวจ {$open->count()} รายการ ปิดผลแล้ว {$done} รายการ");

        return self::SUCCESS;
    }
}
