<?php

namespace App\Console\Commands;

use App\Services\Gifts\CosmeticService;
use Illuminate\Console\Command;

/**
 * 🏅 ถอดของแต่งเกียรติยศที่หมดอายุแล้ว (สถานะสวมค้าง) + ล้างแคชของเจ้าของ
 *
 * การแสดงผลกรองของหมดอายุเองอยู่แล้ว — คำสั่งนี้เก็บกวาดสถานะให้ตรง (ตั้งเวลาไว้ใน routes/console.php)
 * รันซ้ำได้ไม่มีผลข้างเคียง
 */
class ExpireGiftCosmetics extends Command
{
    protected $signature = 'gifts:expire-cosmetics {--limit=500 : จำนวนสูงสุดต่อรอบ}';

    protected $description = 'ถอดของแต่งเกียรติยศที่หมดอายุแล้วออกจากผู้ใช้';

    public function handle(CosmeticService $cosmetics): int
    {
        $count = $cosmetics->expireDue(max(1, (int) $this->option('limit')));
        $this->info("ถอดของแต่งที่หมดอายุ {$count} ชิ้น");

        return self::SUCCESS;
    }
}
