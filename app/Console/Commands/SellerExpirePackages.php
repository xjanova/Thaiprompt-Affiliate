<?php

namespace App\Console\Commands;

use App\Services\VendorSubscriptionService;
use Illuminate\Console\Command;

/**
 * ปรับร้านที่แพ็กเกจเสียเงินหมดอายุ หรือทดลองใช้ครบกำหนดแล้ว กลับเป็นแพ็กเกจฟรี (ทุกชั่วโมง)
 *
 * เดิมไม่มีงานตัดตอนหมดอายุ: ร้านยังได้อัตรา GP ของแพ็กเกจเสียเงินต่อไป ทั้งที่ไม่ได้ต่ออายุ
 * และแผงผู้ขายถูกล็อกจนกว่าจะเลือกแพ็กเกจใหม่ · รันซ้ำ/ชนกันได้ปลอดภัย (ล็อกแถวร้านแล้วเช็คซ้ำ)
 *
 * @example php artisan seller:expire-packages --limit=200
 */
class SellerExpirePackages extends Command
{
    protected $signature = 'seller:expire-packages
                            {--limit=200 : จำนวนร้านสูงสุดต่อรอบ}';

    protected $description = 'ร้านค้า: ปรับร้านที่แพ็กเกจเสียเงินหมดอายุกลับเป็นแพ็กเกจฟรี';

    public function handle(VendorSubscriptionService $subscriptions): int
    {
        $changed = $subscriptions->expireDueStores(max(1, (int) $this->option('limit')));

        $this->info("ปรับร้านที่แพ็กเกจหมดอายุ: {$changed} ร้าน");

        return self::SUCCESS;
    }
}
