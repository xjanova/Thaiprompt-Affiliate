<?php

namespace Tests\Feature\RiderR2\Concerns;

use App\Models\Setting;

/**
 * ตรึงสูตรค่าส่งไรเดอร์ชุดเดิม (฿30 รวม 2 กม.แรก + ฿10/กม. · ขั้นต่ำ ฿30)
 *
 * ค่าเริ่มต้นของระบบเปลี่ยนเป็น ฿10 รวม 1 กม.แรก ตั้งแต่ 2026-12-20 (DeliveryFeeCalculator::DEFAULTS)
 * เทสที่ตรวจตรรกะเงิน (เพดานต้นทุน ส่งฟรี เรียกคืนเงิน ตะกร้า) คำนวณตัวเลขจากสูตรเดิมไว้ — ตรึงค่าตั้งไว้
 * เพื่อให้ยังตรวจตรรกะเดิมได้ตรง ๆ · สูตรค่าเริ่มต้นใหม่ตรวจที่ DeliveryFeeCalculatorTest / RiderHeavyCargoTest
 */
trait PinsLegacyRiderFees
{
    protected function pinLegacyRiderFees(): void
    {
        Setting::set('rider.base_fee', '30', 'float', 'rider');
        Setting::set('rider.per_km_fee', '10', 'float', 'rider');
        Setting::set('rider.free_km', '2', 'float', 'rider');
        Setting::set('rider.min_fee', '30', 'float', 'rider');
    }
}
