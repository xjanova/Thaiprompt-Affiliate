<?php

namespace App\Console\Commands;

use App\Services\Sourcing\SourcingWatch;
use Illuminate\Console\Command;

/**
 * เฝ้าราคาต้นทางผ่าน API ทางการ (ทุกชั่วโมง)
 */
class SourcingWatchPrices extends Command
{
    protected $signature = 'sourcing:watch';

    protected $description = 'ถามราคาและสต็อกของสินค้าที่ขายอยู่จาก API ทางการของ Lazada ชิ้นที่ขยับจะถูกส่งไปตรวจราคาจริงก่อน';

    public function handle(SourcingWatch $watch): int
    {
        $done = $watch->run();
        if ($done['error'] !== null) {
            $this->warn("เฝ้าราคาได้ไม่ครบ: {$done['error']}");
        }
        $this->info("ถาม {$done['asked']} · ได้คำตอบ {$done['seen']} · ราคาหรือสต็อกขยับ {$done['changed']}");

        return self::SUCCESS;
    }
}
