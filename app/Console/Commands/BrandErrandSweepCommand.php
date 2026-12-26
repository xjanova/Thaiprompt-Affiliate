<?php

namespace App\Console\Commands;

use App\Services\BrandErrandService;
use Illuminate\Console\Command;

/**
 * เก็บกวาดงานฝากซื้อจากสาขาแบรนด์ทุกนาที (รันซ้ำได้ ไม่จ่าย/คืนเงินซ้ำ)
 *
 * Usage: php artisan brand-errand:sweep
 */
class BrandErrandSweepCommand extends Command
{
    protected $signature = 'brand-errand:sweep';

    protected $description = 'ยกเลิกงานฝากซื้อที่ลูกค้าไม่ตอบราคา จ่ายเงินที่ค้าง และแจ้งงานค้างนาน';

    public function handle(BrandErrandService $errands): int
    {
        $this->info(json_encode($errands->sweep()));

        return self::SUCCESS;
    }
}
