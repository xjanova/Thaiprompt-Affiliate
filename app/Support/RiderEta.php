<?php

namespace App\Support;

use App\Models\Rider;
use App\Models\RiderJob;
use App\Services\DeliveryFeeCalculator;

/**
 * ⏱️ เวลาถึงโดยประมาณของไรเดอร์ — สูตรเดียวใช้ทั้งระบบ (2026-12-23)
 *
 * สูตร: ระยะเส้นตรง (haversine) × rider.road_factor ÷ rider.avg_speed_kmh
 * ใช้ที่: รายชื่อไรเดอร์ให้ร้านเลือก · แผนที่ติดตามของผู้ซื้อ/ร้าน (แอป + เว็บ) · เวลาที่ไรเดอร์ติดงานน่าจะว่าง
 *
 * ไม่เรียกบริการเส้นทางแบบเสียเงินต่อไรเดอร์ — เป็นค่าประมาณเสมอ หน้าจอต้องเขียนว่า "ประมาณ"
 * ห้ามแปลงเป็นเวลานาฬิกาแบบรับปาก ("ถึง 12:15")
 */
final class RiderEta
{
    /** ตำแหน่งเก่ากว่านี้ (นาที) = ไม่บอกเวลาถึง และหน้าเลือกไรเดอร์ต้องเตือนว่าตำแหน่งเก่า */
    public const STALE_MINUTES = 5;

    /** สถานะที่ไรเดอร์กำลังไปร้าน / กำลังไปหาผู้ซื้อ */
    private const TO_PICKUP = ['accepted', 'picking_up'];

    private const TO_DROPOFF = ['picked_up', 'delivering'];

    /**
     * เวลาเดินทาง (นาที ทศนิยม ยังไม่ปัด) จากระยะเส้นตรง — ใช้บวกต่อกันหลายช่วง
     */
    public static function travelMinutes(float $straightKm, ?DeliveryFeeCalculator $config = null): float
    {
        $config ??= app(DeliveryFeeCalculator::class);
        $factor = max(1.0, $config->floatSetting('rider.road_factor'));
        $speed = max(5.0, $config->floatSetting('rider.avg_speed_kmh'));

        return max(0.0, $straightKm) * $factor / $speed * 60;
    }

    /**
     * เวลาถึง (นาทีเต็ม อย่างน้อย 1) จากระยะเส้นตรง — ไม่รู้ระยะ = null
     */
    public static function minutes(?float $straightKm, ?DeliveryFeeCalculator $config = null): ?int
    {
        if ($straightKm === null) {
            return null;
        }

        // ปัดทศนิยมก่อน ceil กันเศษ float (6.0000000001 → 7)
        return max(1, (int) ceil(round(self::travelMinutes($straightKm, $config), 4)));
    }

    /**
     * เวลาถึงระหว่างสองพิกัด (พิกัดใช้ไม่ได้ = null)
     */
    public static function between(mixed $fromLat, mixed $fromLng, mixed $toLat, mixed $toLng, ?DeliveryFeeCalculator $config = null): ?int
    {
        if (! DeliveryFeeCalculator::isValidCoordinate($fromLat, $fromLng) || ! DeliveryFeeCalculator::isValidCoordinate($toLat, $toLng)) {
            return null;
        }

        return self::minutes(
            DeliveryFeeCalculator::haversineKm((float) $fromLat, (float) $fromLng, (float) $toLat, (float) $toLng),
            $config
        );
    }

    /**
     * ตำแหน่งล่าสุดของไรเดอร์เก่ากี่นาทีแล้ว (ไม่เคยส่งตำแหน่ง = null)
     */
    public static function locationAgeMinutes(?Rider $rider): ?int
    {
        if (! $rider || $rider->last_location_update === null || $rider->last_latitude === null || $rider->last_longitude === null) {
            return null;
        }

        return max(0, (int) floor($rider->last_location_update->diffInSeconds(now(), false) / 60));
    }

    /**
     * ตำแหน่งล่าสุดยังใหม่พอที่จะบอกเวลาถึงได้ไหม
     */
    public static function hasUsablePosition(?Rider $rider): bool
    {
        return $rider !== null
            && $rider->last_location_update !== null
            && $rider->last_location_update->gte(now()->subMinutes(self::STALE_MINUTES))
            && DeliveryFeeCalculator::isValidCoordinate($rider->last_latitude, $rider->last_longitude);
    }

    /**
     * เวลาถึงของงานที่กำลังวิ่ง — ก่อนรับของวัดถึงร้าน หลังรับของวัดถึงจุดส่ง
     *
     * งานยังไม่มีคนรับ/จบแล้ว · ไรเดอร์ไม่ยินยอมแชร์ตำแหน่ง · ตำแหน่งเก่าเกิน STALE_MINUTES · ไม่มีพิกัด → null ทั้งคู่
     * (เวลาถึงบอกระยะห่างของไรเดอร์ได้ จึงต้องยินยอมแชร์ตำแหน่งเหมือนการดูหมุดบนแผนที่)
     *
     * @return array{eta_minutes: ?int, eta_target: ?string}
     */
    public static function forJob(?RiderJob $job, ?DeliveryFeeCalculator $config = null): array
    {
        $none = ['eta_minutes' => null, 'eta_target' => null];

        $target = match (true) {
            $job === null => null,
            in_array($job->status, self::TO_PICKUP, true) => 'pickup',
            in_array($job->status, self::TO_DROPOFF, true) => 'dropoff',
            default => null,
        };

        if ($target === null || ! $job->rider?->hasLocationConsent() || ! self::hasUsablePosition($job->rider)) {
            return $none;
        }

        $minutes = self::between(
            $job->rider->last_latitude,
            $job->rider->last_longitude,
            $target === 'pickup' ? $job->pickup_latitude : $job->delivery_latitude,
            $target === 'pickup' ? $job->pickup_longitude : $job->delivery_longitude,
            $config
        );

        return $minutes === null ? $none : ['eta_minutes' => $minutes, 'eta_target' => $target];
    }

    /**
     * เรียงผลค้นตามระยะประมาณจากจุด ($lat, $lng) ใน SQL (ระยะระนาบยกกำลังสอง ปรับลองจิจูดด้วย cos ของละติจูด)
     *
     * ใช้แค่จัดลำดับก่อน limit ให้ได้แถวที่ใกล้ที่สุด — ระยะจริง (haversine) ยังคำนวณใน PHP เหมือนเดิม
     * ใช้แค่ + − × จึงไม่ผูกกับฟังก์ชันเฉพาะของ MySQL · ชื่อคอลัมน์ต้องมาจากโค้ดเท่านั้น (ห้ามส่งค่าจากผู้ใช้)
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function orderByApproxDistance($query, string $latColumn, string $lngColumn, float $lat, float $lng): void
    {
        $lngScale = round(cos(deg2rad($lat)) ** 2, 8);

        $query->orderByRaw(
            "(({$latColumn} - ?) * ({$latColumn} - ?)) + (({$lngColumn} - ?) * ({$lngColumn} - ?) * ?)",
            [$lat, $lat, $lng, $lng, $lngScale]
        );
    }
}
