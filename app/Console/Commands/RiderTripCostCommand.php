<?php

namespace App\Console\Commands;

use App\Services\Rider\TripCostService;
use Illuminate\Console\Command;

/**
 * คำนวณต้นทุนเที่ยววิ่งจาก GPS ของงานที่เพิ่งส่งถึง (ทุกนาที) — แสดงผลอย่างเดียว ไม่จ่ายเงิน
 *
 * Usage: php artisan rider:trip-cost [--limit=50]
 */
class RiderTripCostCommand extends Command
{
    protected $signature = 'rider:trip-cost {--limit=50 : จำนวนงานสูงสุดต่อรอบ}';

    protected $description = 'คำนวณระยะ GPS เชื้อเพลิง และเวลารถติดของเที่ยววิ่งที่ส่งเสร็จ (แสดงผลอย่างเดียว)';

    public function handle(TripCostService $costs): int
    {
        $this->info('calculated='.$costs->calculateDue(max(1, (int) $this->option('limit'))));

        return self::SUCCESS;
    }
}
