<?php

namespace App\Console\Commands;

use App\Services\GpSplitService;
use Illuminate\Console\Command;

/**
 * ตามเก็บออเดอร์ตลาดไทยพร้อมที่ปิดแล้วแต่ยังไม่ได้แบ่ง GP (การแบ่งตอนปิดออเดอร์ล้ม) — เจ้าของตัดสิน 2026-12-19 ข้อ 3
 */
class GpSplitFreshMarketPendingCommand extends Command
{
    protected $signature = 'gp:split-fresh-market {--limit=100 : จำนวนออเดอร์สูงสุดต่อรอบ}';

    protected $description = 'แบ่ง GP ของออเดอร์ตลาดไทยพร้อมที่ปิดแล้วแต่ยังไม่ได้แบ่ง';

    public function handle(GpSplitService $service): int
    {
        $done = $service->processPendingFreshMarket(max(1, (int) $this->option('limit')));
        $this->info("แบ่ง GP ตลาดไทยพร้อมแล้ว {$done} ออเดอร์");

        return self::SUCCESS;
    }
}
