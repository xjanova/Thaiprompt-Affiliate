<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Cache;

/**
 * ตัวนับคำขอของเว็บเป็นช่วงละ 5 นาที ให้ตัวเก็บสถิติระบบอ่าน (analytics:collect ทุก 5 นาที)
 *
 * เก็บเฉพาะตัวนับขนาดคงที่: จำนวนตามกลุ่มรหัสตอบกลับ เวลารวม และช่องเวลา (ใช้ประมาณ P50 P95 P99)
 * ไม่เก็บเวลาของทุกคำขอเป็นรายการยาว ซึ่งต้องอ่านและเขียนทั้งก้อนทุกครั้งที่มีคนเปิดหน้า
 */
final class RequestWindow
{
    public const SECONDS = 300;

    /** เพดานของแต่ละช่องเวลา (มิลลิวินาที) ช่องสุดท้ายคือเกินทั้งหมดนี้ */
    private const BOUNDS = [50, 100, 200, 300, 500, 800, 1000, 1500, 2000, 3000, 5000, 10000];

    public static function record(int $status, float $milliseconds): void
    {
        $window = self::key(intdiv(now()->getTimestamp(), self::SECONDS));
        self::add($window.':'.intdiv(max(200, min(599, $status)), 100).'xx', 1);
        self::add($window.':ms', (int) round($milliseconds));
        self::add($window.':t'.self::slot($milliseconds), 1);
    }

    /**
     * ช่วง 5 นาทีล่าสุดที่จบแล้ว · ไม่มีคำขอเลย = ค่าเวลาเป็น null ไม่ใช่ศูนย์
     *
     * @return array{requests: int, rate: float, avg: float|null, p50: float|null, p95: float|null, p99: float|null, errors: int, error_rate: float, codes: array<string, int>}
     */
    public static function last(): array
    {
        $window = self::key(intdiv(now()->getTimestamp(), self::SECONDS) - 1);
        $codes = [];
        foreach (['2xx', '3xx', '4xx', '5xx'] as $group) {
            $codes[$group] = (int) Cache::get($window.':'.$group, 0);
        }
        $requests = array_sum($codes);
        $slots = array_map(fn ($i) => (int) Cache::get($window.':t'.$i, 0), array_keys([...self::BOUNDS, null]));

        return [
            'requests' => $requests,
            'rate' => round($requests / self::SECONDS, 2),
            'avg' => $requests > 0 ? round((int) Cache::get($window.':ms', 0) / $requests, 2) : null,
            'p50' => self::percentile($slots, 0.50), 'p95' => self::percentile($slots, 0.95), 'p99' => self::percentile($slots, 0.99),
            // ผิดพลาดของระบบ = 5xx เท่านั้น (4xx คือลิงก์ผิดหรือไม่ได้เข้าสู่ระบบ)
            'errors' => $codes['5xx'],
            'error_rate' => $requests > 0 ? round($codes['5xx'] / $requests * 100, 2) : 0.0,
            'codes' => $codes,
        ];
    }

    private static function slot(float $milliseconds): int
    {
        foreach (self::BOUNDS as $i => $bound) {
            if ($milliseconds <= $bound) {
                return $i;
            }
        }

        return count(self::BOUNDS);
    }

    /** ค่าประมาณ = เพดานของช่องที่คำขอลำดับนั้นตกอยู่ @param array<int, int> $slots */
    private static function percentile(array $slots, float $share): ?float
    {
        $total = array_sum($slots);
        if ($total === 0) {
            return null;
        }
        $need = (int) ceil($total * $share);
        $seen = 0;
        foreach ($slots as $i => $count) {
            $seen += $count;
            if ($seen >= $need) {
                return (float) (self::BOUNDS[$i] ?? self::BOUNDS[count(self::BOUNDS) - 1]);
            }
        }

        return null;
    }

    private static function add(string $key, int $by): void
    {
        // แคชบางชนิดไม่สร้างคีย์ใหม่ให้ตอนบวก และคีย์ที่สร้างเองไม่มีวันหมดอายุ
        Cache::add($key, 0, self::SECONDS * 4);
        Cache::increment($key, $by);
    }

    private static function key(int $window): string
    {
        return 'metrics:w'.$window;
    }
}
