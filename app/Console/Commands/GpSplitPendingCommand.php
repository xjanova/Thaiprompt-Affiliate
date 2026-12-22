<?php

namespace App\Console\Commands;

use App\Services\GpSplitService;
use Illuminate\Console\Command;

/**
 * ตามเก็บออเดอร์ที่ส่งสำเร็จแล้วแต่ยังไม่ได้แบ่ง GP (observer ล้ม / GP เข้ากระเป๋าหลังส่งของ)
 * และ (2026-12-19) ออเดอร์ที่เพิ่งพ้นระยะคืนสินค้า — ทางหลักของการแบ่ง GP ตอนนี้
 */
class GpSplitPendingCommand extends Command
{
    protected $signature = 'gp:split-pending {--limit=100 : จำนวนออเดอร์สูงสุดต่อรอบ} {--days=60 : ย้อนหลังกี่วัน (นับจากวันชำระเงิน / ส่งพัสดุ / ส่งถึง — อันที่ล่าสุด)}';

    protected $description = 'แบ่ง GP ของออเดอร์ที่ส่งสำเร็จแล้วแต่ยังไม่ได้แบ่ง';

    public function handle(GpSplitService $service): int
    {
        $done = $service->processPending(max(1, (int) $this->option('limit')), max(1, (int) $this->option('days')));
        $this->info("แบ่ง GP แล้ว {$done} ออเดอร์");

        return self::SUCCESS;
    }
}
