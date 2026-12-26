<?php

namespace App\Services\AdminApp\LiveOps;

use App\Services\DeliveryFeeCalculator;
use Carbon\CarbonInterface;

/**
 * ตัวช่วยเรื่องพิกัด/เวลา/การย่อจุด ที่ภาพรวมและหน้ารายละเอียดของศูนย์ปฏิบัติการสดใช้ร่วมกัน (ฟังก์ชันล้วน ไม่แตะฐานข้อมูล)
 */
final class LiveOpsGeo
{
    /**
     * พิกัดที่ใช้ได้ → ['lat' => float, 'lng' => float] · ไม่มี/0,0/นอกช่วง → lat/lng เป็น null ทั้งคู่
     *
     * @return array{lat: ?float, lng: ?float}
     */
    public static function point(mixed $lat, mixed $lng): array
    {
        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            return ['lat' => null, 'lng' => null];
        }

        return ['lat' => round((float) $lat, 7), 'lng' => round((float) $lng, 7)];
    }

    /**
     * พิกัดใช้ได้หรือไม่ (ห่อของ DeliveryFeeCalculator ให้อ่านง่าย)
     */
    public static function valid(mixed $lat, mixed $lng): bool
    {
        return DeliveryFeeCalculator::isValidCoordinate($lat, $lng);
    }

    /**
     * ระยะเส้นตรง (กม.) ระหว่างสองจุด — จุดใดจุดหนึ่งใช้ไม่ได้ → null
     */
    public static function km(mixed $lat1, mixed $lng1, mixed $lat2, mixed $lng2): ?float
    {
        if (! self::valid($lat1, $lng1) || ! self::valid($lat2, $lng2)) {
            return null;
        }

        return DeliveryFeeCalculator::haversineKm((float) $lat1, (float) $lng1, (float) $lat2, (float) $lng2);
    }

    /**
     * ความยาวรวมของเส้น (กม.) จากรายการจุด [[lat, lng], ...]
     *
     * @param  array<int, array{0: float, 1: float}>  $points
     */
    public static function pathKm(array $points): float
    {
        $total = 0.0;
        $count = count($points);

        for ($i = 1; $i < $count; $i++) {
            $total += DeliveryFeeCalculator::haversineKm($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1]);
        }

        return $total;
    }

    /**
     * ย่อจำนวนจุดให้เหลือไม่เกิน $max โดยเก็บจุดแรกและจุดสุดท้ายไว้เสมอ (เลือกจุดห่างเท่าๆ กันตามลำดับ)
     *
     * @template T
     *
     * @param  array<int, T>  $items
     * @return array<int, T>
     */
    public static function downsample(array $items, int $max): array
    {
        $count = count($items);
        if ($max < 2 || $count <= $max) {
            return array_values($items);
        }

        $out = [];
        $step = ($count - 1) / ($max - 1);
        for ($i = 0; $i < $max; $i++) {
            $out[] = $items[(int) round($i * $step)];
        }

        return $out;
    }

    /**
     * เวลา ISO-8601 (พร้อม offset) หรือ null
     */
    public static function iso(?CarbonInterface $at): ?string
    {
        return $at?->toIso8601String();
    }

    /**
     * จำนวนวินาทีระหว่างสองเวลา (ไม่ติดลบ) — ไม่ครบคู่ → null
     */
    public static function seconds(?CarbonInterface $from, ?CarbonInterface $to): ?int
    {
        if (! $from || ! $to) {
            return null;
        }

        return max(0, (int) $from->diffInSeconds($to, false));
    }
}
