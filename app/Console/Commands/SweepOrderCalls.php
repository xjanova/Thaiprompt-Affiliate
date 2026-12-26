<?php

namespace App\Console\Commands;

use App\Models\OrderCall;
use App\Services\OrderChat\OrderCallService;
use Illuminate\Console\Command;

/**
 * 📞 กวาดสายโทรออเดอร์ที่ค้าง (เรียกไม่มีคนรับจนหมดเวลา / ฝั่งใดหายไประหว่างคุย / ครบเวลาสูงสุด)
 *
 * ปกติสายจบเองตอนมีคนแตะสาย (ตรวจแบบขี้เกียจ) — คำสั่งนี้กันกรณีทั้งสองฝั่งปิดแอปไปเลย
 * ให้แจ้งเตือน "โทรไม่ได้รับ" + บันทึกการโทรในแชทยังเกิด · รันทุกนาที (ไม่มีสายค้าง = query เดียวจบ)
 */
class SweepOrderCalls extends Command
{
    protected $signature = 'order-chat:sweep-calls {--limit=100}';

    protected $description = 'จบสายโทรออเดอร์ที่ค้าง (ไม่มีคนรับ/หลุด/ครบเวลา) และบันทึกลงแชท';

    public function handle(OrderCallService $calls): int
    {
        try {
            if (! OrderCall::query()->whereIn('status', OrderCall::ACTIVE_STATUSES)->exists()) {
                return self::SUCCESS;
            }
        } catch (\Throwable) {
            return self::SUCCESS; // ยังไม่ได้รัน migration
        }

        $ended = $calls->sweep(max(1, (int) $this->option('limit')));
        if ($ended > 0) {
            $this->info("จบสายค้าง {$ended} สาย");
        }

        return self::SUCCESS;
    }
}
