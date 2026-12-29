<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * แก้ลิงก์ติดตามพัสดุที่เปิดไม่ได้หรือไม่ใส่เลขให้ (เว็บขนส่งเปลี่ยนที่อยู่)
 *
 * แก้เฉพาะแถวที่ยังเป็นลิงก์เดิม ถ้าแอดมินเคยแก้เองไว้แล้วไม่ทับ
 */
return new class extends Migration
{
    private const LINKS = [
        'KERRY' => ['https://th.kerryexpress.com/th/track/?track={tracking_number}', 'https://th.kex-express.com/th/track/?track={tracking_number}'],
        'FLASH' => ['https://www.flashexpress.co.th/tracking/?se={tracking_number}', 'https://www.flashexpress.co.th/fle/tracking?se={tracking_number}'],
        'JNT' => ['https://www.jtexpress.co.th/service/track?bills={tracking_number}', 'https://www.jtexpress.co.th/service/track?waybillNo={tracking_number}'],
        'SHOPEE' => ['https://spx.co.th/th/search?trackingNo={tracking_number}', 'https://spx.co.th/track?{tracking_number}'],
        'LAZADA' => ['https://www.lazada.co.th/track/?packageId={tracking_number}', 'https://logistics.lazada.co.th/tracking?trackingNumber={tracking_number}'],
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    private function swap(int $from, int $to): void
    {
        if (! Schema::hasTable('shipping_providers')) {
            return;
        }
        foreach (self::LINKS as $code => $links) {
            DB::table('shipping_providers')->where('code', $code)->where('tracking_url', $links[$from])->update(['tracking_url' => $links[$to]]);
        }
    }
};
