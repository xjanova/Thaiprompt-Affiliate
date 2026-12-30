<?php

namespace App\Console\Commands;

use App\Services\Shop\OutsideStockWatch;
use App\Support\OutsideStockSettings;
use Illuminate\Console\Command;

/**
 * สินค้าลิงก์ Lazada ทั้งหมดยังซื้อได้ไหม ราคาเท่าไร — ทยอยถามทั้งวัน (ทุกชั่วโมง)
 */
class ProductsCheckOutsideStock extends Command
{
    protected $signature = 'products:check-outside-stock
        {--batches=6 : ถาม Lazada กี่ครั้งในรอบนี้ (ครั้งละ 100 ชิ้น)}
        {--report : แสดงจำนวนตามที่บันทึกไว้ ไม่ถาม Lazada และไม่แก้ข้อมูล}';

    protected $description = 'ถาม Lazada ว่าสินค้าลิงก์ยังมีของไหม ราคาเท่าไร แล้วซ่อน/คืนสินค้าและปรับราคาตามค่าตั้ง';

    public function handle(OutsideStockWatch $watch): int
    {
        $follow = OutsideStockSettings::followPrices();
        if (! $this->option('report')) {
            $done = $watch->sweep(min(60, (int) $this->option('batches')));
            if ($done['error'] !== null) {
                $this->warn("ถามได้ไม่ครบ: {$done['error']}");
            }
            if ($done['odd']) {
                $this->warn('Lazada ตอบน้อยผิดปกติ รอบนี้ไม่นับว่าสินค้าหาย');
            }
            $this->info("ถาม {$done['asked']} ชิ้น · ได้คำตอบ {$done['seen']} · หมด {$done['sold_out']} · ไม่ตอบ {$done['missing']} · ซ่อนเพิ่ม {$done['hidden']} · คืน {$done['returned']} · ".($follow ? 'ปรับราคา' : 'ราคาไม่ตรง')." {$done['repriced']}");
        }

        foreach (['หน้าร้าน' => true, 'ทั้งแคตตาล็อก' => false] as $label => $shopOnly) {
            $s = $watch->summary($shopOnly);
            $this->line("{$label} {$s['total']} ชิ้น: มีของ {$s['in_stock']} · หมด {$s['sold_out']} · ไม่ทราบ {$s['unknown']} · ยังไม่ได้ถาม {$s['unasked']} · ครบกำหนดซ่อน {$s['due']} · ซ่อนอยู่ {$s['hidden']}");
        }
        $this->line('ซ่อนอัตโนมัติ: '.(OutsideStockSettings::hiding() ? 'เปิด' : 'ปิด').' · ไม่ตอบติดกัน '.OutsideStockSettings::days().' วันจึงซ่อน · ปรับราคาตาม Lazada: '.($follow ? 'เปิด' : 'ปิด'));

        return self::SUCCESS;
    }
}
