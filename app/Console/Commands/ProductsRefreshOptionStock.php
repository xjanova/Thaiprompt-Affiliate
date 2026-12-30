<?php

namespace App\Console\Commands;

use App\Services\Shop\OutsideStockWatch;
use App\Support\OutsideStockSettings;
use Illuminate\Console\Command;

/**
 * อัปเดตสต็อกแยกตามสี/ขนาดของสินค้าลิงก์ Lazada ที่รวมเป็นชิ้นเดียว (ทุกชั่วโมง)
 */
class ProductsRefreshOptionStock extends Command
{
    protected $signature = 'products:refresh-option-stock';

    protected $description = 'ถามสต็อกของแต่ละสี/ขนาดจาก API ทางการของ Lazada สำหรับสินค้าลิงก์ที่รวมเป็นชิ้นเดียว';

    public function handle(OutsideStockWatch $watch): int
    {
        $done = $watch->run();
        if ($done['error'] !== null) {
            $this->warn("ถามสต็อกได้ไม่ครบ: {$done['error']}");
        }
        $this->info("ถามสต็อก {$done['asked']} แบบ · ได้คำตอบ {$done['seen']} · หมด {$done['sold_out']} · ".(OutsideStockSettings::followPrices() ? 'ปรับราคา' : 'ราคาไม่ตรง')." {$done['repriced']}");

        return self::SUCCESS;
    }
}
