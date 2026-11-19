<?php

namespace Tests\Unit;

use App\Support\Shop\StoreHours;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * เวลาเปิด-ปิดร้าน (เวลาไทย)
 */
class StoreHoursTest extends TestCase
{
    private function week(array $day): array
    {
        return array_fill_keys(StoreHours::DAYS, $day);
    }

    public function test_null_means_always_open(): void
    {
        $this->assertTrue(StoreHours::isOpenAt(null));
        $this->assertNull(StoreHours::nextOpenText(null));
    }

    public function test_open_inside_and_closed_outside_hours_in_bangkok_time(): void
    {
        $hours = $this->week(['open' => true, 'from' => '08:00', 'to' => '20:00']);

        // 2026-11-19 (พฤหัส) 10:00 ไทย = 03:00 UTC
        $this->assertTrue(StoreHours::isOpenAt($hours, Carbon::parse('2026-11-19 03:00:00', 'UTC')));
        // 21:00 ไทย
        $this->assertFalse(StoreHours::isOpenAt($hours, Carbon::parse('2026-11-19 14:00:00', 'UTC')));
        $this->assertSame('เปิดอีกครั้ง พรุ่งนี้ 08:00 น.', StoreHours::nextOpenText($hours, Carbon::parse('2026-11-19 14:00:00', 'UTC')));
    }

    public function test_overnight_range_counts_after_midnight(): void
    {
        $hours = $this->week(['open' => false]);
        $hours['thu'] = ['open' => true, 'from' => '18:00', 'to' => '02:00'];

        // ศุกร์ 01:00 ไทย → ยังอยู่ในช่วงของพฤหัส
        $this->assertTrue(StoreHours::isOpenAt($hours, Carbon::parse('2026-11-20 01:00:00', 'Asia/Bangkok')));
        // ศุกร์ 03:00 ไทย → ปิด
        $this->assertFalse(StoreHours::isOpenAt($hours, Carbon::parse('2026-11-20 03:00:00', 'Asia/Bangkok')));
    }

    public function test_closed_day_and_bad_input(): void
    {
        $hours = $this->week(['open' => true, 'from' => '09:00', 'to' => '17:00']);
        $hours['sun'] = ['open' => false];

        // อาทิตย์ 2026-11-22 12:00
        $this->assertFalse(StoreHours::isOpenAt($hours, Carbon::parse('2026-11-22 12:00:00', 'Asia/Bangkok')));
        $this->assertSame('เปิดอีกครั้ง พรุ่งนี้ 09:00 น.', StoreHours::nextOpenText($hours, Carbon::parse('2026-11-22 12:00:00', 'Asia/Bangkok')));

        $normalized = StoreHours::normalize(['mon' => ['open' => true, 'from' => '25:00', 'to' => 'x'], 'evil' => 1]);
        $this->assertSame(['open' => true, 'from' => '00:00', 'to' => '23:59'], $normalized['mon']);
        $this->assertArrayNotHasKey('evil', $normalized);
        $this->assertFalse($normalized['tue']['open']);
    }
}
