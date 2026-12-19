<?php

namespace App\Console\Commands;

use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use Illuminate\Console\Command;

/**
 * ซิงก์ราคาออนไลน์ = ราคาร้าน + GP ปัจจุบัน ของสินค้าและสินค้าตลาดสดทั้งหมด
 *
 * ตั้งเวลารายวัน (routes/console.php) เพื่อจับโปร GP ฟรีที่หมดอายุ — ราคาออนไลน์จะบวก GP ให้เองหลังวันสิ้นสุด
 */
class SyncOnlinePrices extends Command
{
    protected $signature = 'pricing:sync-online-prices {--seller= : ซิงก์เฉพาะร้านของ user_id นี้}';

    protected $description = 'ซิงก์ราคาออนไลน์ (ราคาร้าน + GP) ของสินค้าและสินค้าตลาดสด';

    public function handle(): int
    {
        $seller = $this->option('seller');
        $sync = new OnlinePriceSync(app(PricingEngine::class));
        $changed = $sync->syncAll(is_numeric($seller) ? (int) $seller : null);

        $this->info('✅ ซิงก์ราคาออนไลน์แล้ว: สินค้า '.$changed['products'].' ชิ้น · ตลาดสด '.$changed['fresh_listings'].' รายการ');

        return self::SUCCESS;
    }
}
