<?php

namespace App\Console\Commands;

use App\Services\Rider\FuelPriceService;
use Illuminate\Console\Command;

/**
 * ดึงราคาน้ำมันขายปลีกจาก ปตท. (OR) และบางจาก มาใช้คำนวณต้นทุนเที่ยววิ่ง
 *
 * Usage: php artisan rider:sync-fuel-prices [--force]
 */
class SyncFuelPricesCommand extends Command
{
    protected $signature = 'rider:sync-fuel-prices {--force : ดึงแม้ปิดการดึงอัตโนมัติไว้}';

    protected $description = 'ดึงราคาน้ำมันล่าสุดจาก ปตท. (OR) และบางจาก';

    public function handle(FuelPriceService $fuel): int
    {
        if (! $fuel->enabled() && ! $this->option('force')) {
            $this->info('ปิดการดึงราคาอัตโนมัติไว้ ข้าม');

            return self::SUCCESS;
        }

        $result = $fuel->sync();
        foreach ($result['prices'] as $name => $price) {
            $this->line("{$name}={$price}");
        }
        if ($result['held'] !== []) {
            $this->warn('คงราคาเดิม: '.implode(', ', $result['held']));
        }
        if (! $result['ok']) {
            $this->error('ดึงราคาไม่สำเร็จ ใช้ราคาเดิมต่อ');

            return self::FAILURE;
        }
        $this->info('อัปเดตจาก '.implode(' + ', $result['sources']));

        return self::SUCCESS;
    }
}
