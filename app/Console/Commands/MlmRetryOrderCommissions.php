<?php

namespace App\Console\Commands;

use App\Models\MlmCommissionFailure;
use App\Models\Order;
use App\Services\MlmCommissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ลองคำนวณคอม MLM (unilevel/binary) ใหม่ ให้ออเดอร์ที่ล้มตอนแบ่งเงิน
 *
 * - ใช้ pv_data ชุดเดียวกับตอนแบ่งเงิน (ไม่คิด PV ใหม่ และไม่ลงแถว PV ของผู้ซื้อซ้ำ)
 * - engine มีตัวกันคำนวณซ้ำ (แถวคอมของออเดอร์มีแล้ว = ข้าม) → รันซ้ำได้ปลอดภัย
 * - ออเดอร์ที่ยกเลิก/คืนเงินแล้ว ปิดรายการโดยไม่คำนวณ
 * - ลองครบ MlmCommissionFailure::MAX_ATTEMPTS ครั้ง → หยุดลองเอง ให้แอดมินดู error ในตาราง
 */
class MlmRetryOrderCommissions extends Command
{
    protected $signature = 'mlm:retry-order-commissions {--limit=50 : จำนวนออเดอร์สูงสุดต่อรอบ}';

    protected $description = 'ลองคำนวณคอมสายงานใหม่ให้ออเดอร์ที่คำนวณไม่สำเร็จตอนแบ่งเงิน';

    public function handle(MlmCommissionService $commissions): int
    {
        $ids = MlmCommissionFailure::whereNull('resolved_at')
            ->where('attempts', '<', MlmCommissionFailure::MAX_ATTEMPTS)
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('id');

        $fixed = 0;
        $stillFailing = 0;

        foreach ($ids as $id) {
            try {
                $ok = DB::transaction(function () use ($id, $commissions) {
                    /** @var MlmCommissionFailure|null $failure */
                    $failure = MlmCommissionFailure::whereKey($id)->lockForUpdate()->first();
                    if (! $failure || $failure->resolved_at !== null) {
                        return true;
                    }

                    $order = Order::whereKey($failure->order_id)->lockForUpdate()->first();
                    if (! $order || in_array($order->status, ['cancelled', 'refunded'], true)) {
                        $failure->update(['resolved_at' => now(), 'resolution' => 'order_cancelled']);

                        return true;
                    }

                    $result = $commissions->processOrderCommissions($order, (array) $failure->pv_data);

                    if (! empty($result['failed'])) {
                        $failure->update([
                            'attempts' => $failure->attempts + 1,
                            'last_attempt_at' => now(),
                            'error' => mb_substr((string) ($result['error'] ?? 'unknown'), 0, 2000),
                        ]);

                        return false;
                    }

                    $failure->update([
                        'attempts' => $failure->attempts + 1,
                        'last_attempt_at' => now(),
                        'resolved_at' => now(),
                        'resolution' => 'retried',
                    ]);

                    return true;
                });
            } catch (\Throwable $e) {
                $ok = false;
                MlmCommissionFailure::whereKey($id)->increment('attempts', 1, [
                    'last_attempt_at' => now(),
                    'error' => mb_substr($e->getMessage(), 0, 2000),
                ]);
                Log::error('MLM commission retry failed', ['failure_id' => $id, 'error' => $e->getMessage()]);
            }

            $ok ? $fixed++ : $stillFailing++;
        }

        $this->info("ลองใหม่สำเร็จ {$fixed} · ยังล้ม {$stillFailing}");

        return Command::SUCCESS;
    }
}
