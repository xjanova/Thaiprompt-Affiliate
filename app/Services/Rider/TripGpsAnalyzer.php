<?php

namespace App\Services\Rider;

use App\Models\RiderTripCost;
use App\Services\DeliveryFeeCalculator;

/**
 * 📡 อ่านรอย GPS ของเที่ยววิ่ง → ระยะจริง · อยู่ในเส้นทางหรือไม่ · นาทีที่รถติด (คำนวณล้วน ไม่แตะฐานข้อมูล)
 *
 * กันตัวเลขเพี้ยน:
 *   - ทิ้งจุดที่แม่นยำแย่กว่า 50 ม. และจุดที่กระโดดเร็วเกินจริง
 *   - จอดนิ่งแล้วพิกัดแกว่ง ไม่นับเป็นระยะ (ต้องขยับเกิน 15 ม. หรือเกินค่าความคลาดเคลื่อน)
 *   - สัญญาณขาดนาน/ไม่ครบช่วงรับ-ส่ง → คุณภาพ partial ผู้เรียกจะไม่คิดส่วนเพิ่ม
 */
final class TripGpsAnalyzer
{
    private const MAX_ACCURACY_M = 50.0;

    private const MIN_MOVE_M = 15.0;

    /** 130 กม./ชม. */
    private const MAX_SPEED_MPS = 36.2;

    /** จุดกระโดดติดกันกี่จุดจึงถือว่าจุดเดิมต่างหากที่ผิด */
    private const MAX_JUMPS = 3;

    private const GAP_SECONDS = 120;

    private const GAP_METERS = 300.0;

    /** ความเร็วในเมืองตอนรถไม่ติด (25 กม./ชม.) — เวลาที่เกินจากนี้คือเวลาติด */
    private const FREE_FLOW_MPS = 6.94;

    /** ช้ากว่านี้ (8 กม./ชม.) จึงนับว่ารถติด */
    private const SLOW_MPS = 2.22;

    /** หยุดนิ่งครั้งเดียวนับเป็นรถติดได้ไม่เกินกี่วินาที (กันจอดพัก) */
    private const MAX_STOP_SECONDS = 300;

    /** ใกล้จุดรับ/ส่งไม่นับรถติด (จอดรอของ/ส่งของ) */
    private const STOP_ZONE_M = 100.0;

    /** จุดแรก/จุดสุดท้ายต้องอยู่ใกล้จุดรับ/ส่งไม่เกินนี้ จึงถือว่าเห็นครบทั้งเที่ยว */
    private const ENDPOINT_M = 300.0;

    /**
     * @param  array<int, array{lat: float, lng: float, accuracy: ?float, time: int}>  $points
     * @param  array{0: float, 1: float}  $from  จุดรับ
     * @param  array{0: float, 1: float}  $to  จุดส่ง
     * @param  array<int, array<int, array{0: float, 1: float}>>  $routes  เส้นทางที่ระบบคำนวณได้ (เส้นหลัก + ทางเลือก)
     * @return array{quality: string, points: int, distance_km: float, off_route_m: int, on_route: ?bool, traffic_seconds: int}
     */
    public static function analyze(array $points, array $from, array $to, array $routes, float $toleranceM, float $offRouteMaxM): array
    {
        $clean = self::clean($points);
        $count = count($clean);

        $total = 0.0;
        $gap = 0.0;
        $off = 0.0;
        $traffic = 0.0;
        $anchor = $clean[0] ?? null;

        for ($i = 1; $i < $count; $i++) {
            $point = $clean[$i];
            $moved = self::meters($anchor['lat'], $anchor['lng'], $point['lat'], $point['lng']);
            $last = $i === $count - 1;

            if ($moved < max(self::MIN_MOVE_M, min(30.0, (float) ($point['accuracy'] ?? 0)))) {
                // ยังนิ่งอยู่ — จุดสุดท้ายปิดช่วงนิ่งที่ค้าง (ไม่บวกระยะ)
                if ($last) {
                    $traffic += self::delay($anchor, 0.0, $point['time'] - $anchor['time'], $from, $to);
                }

                continue;
            }

            $seconds = $point['time'] - $anchor['time'];
            $total += $moved;

            if ($seconds > self::GAP_SECONDS && $moved > self::GAP_METERS) {
                $gap += $moved;
            } else {
                $traffic += self::delay($anchor, $moved, $seconds, $from, $to);
            }

            if ($routes !== []) {
                $allowed = $toleranceM + min(30.0, (float) ($point['accuracy'] ?? 0));
                if (self::distanceToRoutes($point['lat'], $point['lng'], $routes) > $allowed) {
                    $off += $moved;
                }
            }

            $anchor = $point;
        }

        $quality = RiderTripCost::QUALITY_NONE;
        if ($count >= 3) {
            $first = $clean[0];
            $end = $clean[$count - 1];
            $complete = self::meters($first['lat'], $first['lng'], $from[0], $from[1]) <= self::ENDPOINT_M
                && self::meters($end['lat'], $end['lng'], $to[0], $to[1]) <= self::ENDPOINT_M
                && $gap <= $total * 0.2;
            $quality = $complete ? RiderTripCost::QUALITY_GOOD : RiderTripCost::QUALITY_PARTIAL;
        }

        return [
            'quality' => $quality,
            'points' => $count,
            'distance_km' => round($total / 1000, 2),
            'off_route_m' => (int) round($off),
            'on_route' => $routes === [] || $quality === RiderTripCost::QUALITY_NONE ? null : $off <= $offRouteMaxM,
            'traffic_seconds' => (int) round($traffic),
        ];
    }

    /**
     * @param  array<int, array{lat: float, lng: float, accuracy: ?float, time: int}>  $points
     * @return array<int, array{lat: float, lng: float, accuracy: ?float, time: int}>
     */
    private static function clean(array $points): array
    {
        $points = array_values(array_filter($points, fn (array $p) => DeliveryFeeCalculator::isValidCoordinate($p['lat'], $p['lng'])
            && ($p['accuracy'] === null || $p['accuracy'] <= self::MAX_ACCURACY_M)));
        usort($points, fn (array $a, array $b) => $a['time'] <=> $b['time']);

        $clean = [];
        $jumps = 0;
        foreach ($points as $point) {
            $prev = $clean === [] ? null : $clean[count($clean) - 1];
            if ($prev === null) {
                $clean[] = $point;

                continue;
            }

            $seconds = $point['time'] - $prev['time'];
            if ($seconds <= 0) {
                continue;
            }

            $moved = self::meters($prev['lat'], $prev['lng'], $point['lat'], $point['lng']);
            if ($moved / $seconds > self::MAX_SPEED_MPS && ++$jumps < self::MAX_JUMPS) {
                continue;
            }

            if ($jumps >= self::MAX_JUMPS) {
                // หลายจุดหลังตรงกันหมด = จุดก่อนหน้าต่างหากที่เพี้ยน
                array_pop($clean);
            }
            $jumps = 0;
            $clean[] = $point;
        }

        return $clean;
    }

    /**
     * วินาทีที่เสียไปเพราะรถติดของช่วงนี้ (วิ่งได้ปกติ = 0)
     *
     * @param  array{lat: float, lng: float}  $at
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     */
    private static function delay(array $at, float $meters, int $seconds, array $from, array $to): float
    {
        if ($seconds <= 0 || $meters / $seconds >= self::SLOW_MPS) {
            return 0.0;
        }

        foreach ([$from, $to] as $stop) {
            if (self::meters($at['lat'], $at['lng'], $stop[0], $stop[1]) <= self::STOP_ZONE_M) {
                return 0.0;
            }
        }

        return min((float) self::MAX_STOP_SECONDS, max(0.0, $seconds - $meters / self::FREE_FLOW_MPS));
    }

    /**
     * ระยะจากจุดถึงเส้นทางที่ใกล้ที่สุด (เมตร)
     *
     * @param  array<int, array<int, array{0: float, 1: float}>>  $routes
     */
    private static function distanceToRoutes(float $lat, float $lng, array $routes): float
    {
        $kx = 111320.0 * cos(deg2rad($lat));
        $ky = 110540.0;
        $best = INF;

        foreach ($routes as $route) {
            $ax = $ay = null;
            foreach ($route as [$pLat, $pLng]) {
                $bx = ($pLng - $lng) * $kx;
                $by = ($pLat - $lat) * $ky;

                if ($ax === null) {
                    $best = min($best, hypot($bx, $by));
                } else {
                    $dx = $bx - $ax;
                    $dy = $by - $ay;
                    $len = $dx * $dx + $dy * $dy;
                    $t = $len > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len)) : 0.0;
                    $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
                }

                $ax = $bx;
                $ay = $by;
            }
        }

        return $best;
    }

    private static function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return DeliveryFeeCalculator::haversineKm($lat1, $lng1, $lat2, $lng2) * 1000;
    }
}
