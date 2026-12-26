<?php

namespace App\Console\Commands;

use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use Illuminate\Console\Command;

/**
 * ซิงก์ราคาออนไลน์ = ราคาร้าน + GP ปัจจุบัน ของสินค้าและสินค้าตลาดไทยพร้อมทั้งหมด
 *
 * ตั้งเวลารายวัน (routes/console.php) หลังเที่ยงคืน 1 นาที — เดือนฟรีของร้านใหม่และแคมเปญหมดตอนสิ้นวัน
 * ราคาออนไลน์จึงบวก GP ให้เองในรอบนี้
 */
class SyncOnlinePrices extends Command
{
    protected $signature = 'pricing:sync-online-prices {--seller= : ซิงก์เฉพาะร้านของ user_id นี้}';

    protected $description = 'ซิงก์ราคาออนไลน์ (ราคาร้าน + GP) ของสินค้าและสินค้าตลาดไทยพร้อม';

    public function handle(): int
    {
        $seller = $this->option('seller');
        $sync = new OnlinePriceSync(app(PricingEngine::class));
        $changed = $sync->syncAll(is_numeric($seller) ? (int) $seller : null);

        $this->info('✅ ซิงก์ราคาออนไลน์แล้ว: สินค้า '.$changed['products'].' ชิ้น · ตลาดไทยพร้อม '.$changed['fresh_listings'].' รายการ');

        return self::SUCCESS;
    }
}
