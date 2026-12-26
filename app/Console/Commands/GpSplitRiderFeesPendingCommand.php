<?php

namespace App\Console\Commands;

use App\Services\GpSplitService;
use Illuminate\Console\Command;

/**
 * ตามเก็บค่าเที่ยว/ค่าหิ้วที่เข้ากระเป๋าแพลตฟอร์มแล้วแต่ยังไม่ได้แบ่ง (การแบ่งตอนปิดงานล้ม) — เจ้าของสั่ง 2026-12-25
 */
class GpSplitRiderFeesPendingCommand extends Command
{
    protected $signature = 'gp:split-rider-fees {--limit=100 : จำนวนงานสูงสุดต่อรอบ}';

    protected $description = 'แบ่งส่วนที่หักจากค่าเที่ยวไรเดอร์และค่าหิ้วที่ยังไม่ได้แบ่ง';

    public function handle(GpSplitService $service): int
    {
        $done = $service->processPendingRiderFees(max(1, (int) $this->option('limit')));
        $this->info("แบ่งค่าเที่ยว/ค่าหิ้วแล้ว {$done} งาน");

        return self::SUCCESS;
    }
}
