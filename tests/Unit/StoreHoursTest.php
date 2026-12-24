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

    public function test_open_minutes_between_counts_scheduled_time_minus_pauses(): void
    {
        $at = fn (string $time) => Carbon::parse('2026-11-'.$time, 'Asia/Bangkok');
        $day = $this->week(['open' => true, 'from' => '09:00', 'to' => '20:00']);

        // จ่าย 19:30 → ปิด 20:00 → เปิด 09:00: สะสมข้ามคืน 30 + 45 นาที
        $this->assertSame(75, StoreHours::openMinutesBetween($day, $at('19 19:30'), $at('20 09:45')));
        $this->assertSame(0, StoreHours::openMinutesBetween($day, $at('19 21:00'), $at('20 08:59')));
        $this->assertSame(0, StoreHours::openMinutesBetween($day, $at('20 10:00'), $at('19 10:00')), 'เวลากลับด้าน');
        $this->assertSame(90, StoreHours::openMinutesBetween(null, $at('19 23:00'), $at('20 00:30')), 'ไม่ตั้งเวลา = เปิดตลอด');

        // พัก 10:00-10:20 และช่วงที่เห็นว่าปิดคร่อมเวลาปิดร้าน 19:50-09:05 ต้องไม่ถูกหักซ้ำ
        $pauses = [
            $at('19 19:50')->getTimestamp() => $at('20 09:05')->getTimestamp(),
            $at('19 10:00')->getTimestamp() => $at('19 10:20')->getTimestamp(),
        ];
        $this->assertSame(40, StoreHours::openMinutesBetween($day, $at('19 09:30'), $at('19 10:30'), $pauses));
        $this->assertSame(20 + 25, StoreHours::openMinutesBetween($day, $at('19 19:30'), $at('20 09:30'), $pauses));
        // ข้อมูลรุ่นเก่าไม่รู้เวลาเริ่มพัก (จดเป็น 1) → ก่อนกลับมาเปิดไม่นับเลย
        $this->assertSame(10, StoreHours::openMinutesBetween($day, $at('19 09:30'), $at('19 10:30'), [1 => $at('19 10:20')->getTimestamp()]));
    }

    public function test_open_minutes_between_agrees_with_is_open_at(): void
    {
        $overnight = $this->week(['open' => true, 'from' => '18:00', 'to' => '02:00']);
        $mixed = $this->week(['open' => true, 'from' => '00:00', 'to' => '23:59']);
        $mixed['fri'] = ['open' => false];
        $mixed['sat'] = ['open' => true, 'from' => '22:00', 'to' => '06:00'];
        $mixed['sun'] = ['open' => true, 'from' => '04:00', 'to' => '10:30']; // ทับกับช่วงข้ามคืนของวันเสาร์

        foreach ([$overnight, $mixed] as $hours) {
            $start = Carbon::parse('2026-11-19 00:30', 'Asia/Bangkok');
            $open = 0;
            for ($minute = 0; $minute < 5 * 1440; $minute++) {
                $open += StoreHours::isOpenAt($hours, $start->copy()->addMinutes($minute)) ? 1 : 0;
            }
            $this->assertSame($open, StoreHours::openMinutesBetween($hours, $start, $start->copy()->addMinutes($minute)));
        }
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
