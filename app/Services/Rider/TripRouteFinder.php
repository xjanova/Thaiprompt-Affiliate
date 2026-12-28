<?php

namespace App\Services\Rider;

use App\Services\Routing\Polyline;
use Illuminate\Support\Facades\Http;

/**
 * 🗺️ เส้นทางทั้งหมดที่ถือว่า "อยู่ในเส้นทาง" ของรถแต่ละประเภท (Valhalla — เส้นหลัก + ทางเลือก)
 *
 * มอเตอร์ไซค์ใช้ motor_scooter ซึ่งเข้าตรอกซอยแคบได้ · รถยนต์ใช้ auto
 * ตอบ null = ต่อบริการไม่ได้ (ลองใหม่รอบหน้า) · [] = บริการตอบแล้วแต่ไม่มีเส้นทาง
 */
class TripRouteFinder
{
    private const COSTING = [
        'motorcycle' => 'motor_scooter',
        'car' => 'auto',
        'bicycle' => 'bicycle',
        'walk' => 'pedestrian',
    ];

    /**
     * @return array<int, array{km: float, points: array<int, array{0: float, 1: float}>}>|null
     */
    public function find(?string $vehicleType, float $fromLat, float $fromLng, float $toLat, float $toLng): ?array
    {
        if (! config('services.valhalla.enabled', true) || trim((string) config('services.valhalla.url')) === '') {
            return null;
        }

        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(2)->timeout(10)
                ->post(rtrim((string) config('services.valhalla.url'), '/').'/route', [
                    'locations' => [
                        ['lat' => round($fromLat, 6), 'lon' => round($fromLng, 6)],
                        ['lat' => round($toLat, 6), 'lon' => round($toLng, 6)],
                    ],
                    'costing' => self::COSTING[$vehicleType ?? ''] ?? 'motor_scooter',
                    'alternates' => 2,
                    'units' => 'kilometers',
                    'directions_type' => 'none',
                ]);
        } catch (\Throwable) {
            return null;
        }

        if ($response->status() === 400) {
            return [];
        }
        if (! $response->successful()) {
            return null;
        }

        $trips = array_merge([$response->json('trip')], array_column((array) $response->json('alternates', []), 'trip'));

        $routes = [];
        foreach ($trips as $trip) {
            $points = [];
            foreach ((array) data_get($trip, 'legs', []) as $leg) {
                $points = array_merge($points, self::decode($leg['shape'] ?? null));
            }
            if (count($points) >= 2) {
                $routes[] = ['km' => (float) data_get($trip, 'summary.length', 0), 'points' => $points];
            }
        }

        return $routes;
    }

    /**
     * @return array<int, array{0: float, 1: float}>
     */
    public static function decode(mixed $polyline): array
    {
        if (! is_string($polyline) || $polyline === '') {
            return [];
        }

        try {
            return Polyline::decode($polyline, 6);
        } catch (\InvalidArgumentException) {
            return [];
        }
    }
}
