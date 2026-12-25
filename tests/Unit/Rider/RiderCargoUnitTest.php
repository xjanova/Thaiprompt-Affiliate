<?php

namespace Tests\Unit\Rider;

use App\Services\Rider\RiderCargoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * เดาน้ำหนักของตลาดไทยพร้อมจากหน่วยขาย (2026-12-20) — เดาไม่ได้ = null ให้ร้านกรอกเอง
 */
class RiderCargoUnitTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: ?float}>
     */
    public static function units(): array
    {
        return [
            'กก.' => ['กก.', 1.0],
            'กิโลกรัม' => ['กิโลกรัม', 1.0],
            'ขีด' => ['ขีด', 0.1],
            '500 กรัม' => ['500 กรัม', 0.5],
            'ถุงละ 2 กิโล' => ['ถุงละ 2 กิโล', 2.0],
            '250g' => ['250g', 0.25],
            'kg' => ['KG', 1.0],
            'ถุง' => ['ถุง', null],
            'bag ไม่ใช่กรัม' => ['bag', null],
            'จาน' => ['จาน', null],
            'ว่าง' => [null, null],
        ];
    }

    #[DataProvider('units')]
    public function test_unit_to_kg(?string $unit, ?float $expected): void
    {
        $this->assertSame($expected, RiderCargoService::unitToKg($unit));
    }
}
