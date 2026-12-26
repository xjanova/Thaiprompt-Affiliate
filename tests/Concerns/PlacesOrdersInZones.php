<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\VendorStore;
use App\Models\ZoneClaim;
use Illuminate\Support\Carbon;

/**
 * ตัวช่วยเทสต์กองคีย์แมนตามเขต — เขตทดสอบหลัก: อ.สารภี จ.เชียงใหม่ (5019)
 */
trait PlacesOrdersInZones
{
    protected string $zoneAmp = '5019';

    /** ร้านในหน่วยความจำ (ไม่บันทึก) ที่อยู่ในเขตทดสอบ — ใช้กับ $order->setRelation('store', …) */
    protected function storeInZone(string $district = 'สารภี', string $province = 'เชียงใหม่'): VendorStore
    {
        return (new VendorStore)->forceFill(['id' => 990001, 'store_name' => 'ร้านในเขต', 'store_city' => $district, 'store_state' => $province]);
    }

    /** ให้ผู้ใช้จองอำเภอ (ตรงลงตาราง ไม่ผ่านหน้าแผนที่) ตั้งแต่เวลาที่กำหนด */
    protected function claimZone(User $user, ?string $amp = null, ?Carbon $since = null): ZoneClaim
    {
        $amp ??= $this->zoneAmp;
        $claim = new ZoneClaim(['user_id' => $user->id, 'amp_code' => $amp, 'pro_code' => substr($amp, 0, 2)]);
        $claim->forceFill(['created_at' => $since ?? now()->subYear()])->save();

        return $claim;
    }
}
