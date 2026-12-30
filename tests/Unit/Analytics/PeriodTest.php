<?php

namespace Tests\Unit\Analytics;

use App\Support\Analytics\Period;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ช่วงเวลาของหน้าวิเคราะห์: ครึ่งวันเทียบครึ่งวัน ข้ามเดือน 31 วันไม่เพี้ยน และค่าที่พิมพ์ผิดไม่ทำให้หน้าพัง
 */
class PeriodTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(array $query): Period
    {
        return Period::fromRequest(Request::create('/', 'GET', $query));
    }

    public function test_seven_days_is_seven_calendar_days_and_compares_to_the_same_time(): void
    {
        Carbon::setTestNow('2026-12-30 14:20:00');
        $p = Period::preset('7d');

        $this->assertSame('2026-12-24 00:00:00', $p->from->toDateTimeString());
        $this->assertSame('2026-12-30 14:20:00', $p->to->toDateTimeString());
        $this->assertSame('2026-12-17 00:00:00', $p->previousFrom->toDateTimeString());
        $this->assertSame('2026-12-23 14:20:00', $p->previousTo->toDateTimeString());
        $this->assertCount(7, $p->buckets());
        $this->assertCount(7, $p->buckets(true));
    }

    public function test_today_is_split_by_hour_and_yesterday_is_a_full_day(): void
    {
        Carbon::setTestNow('2026-12-30 14:20:00');

        $today = Period::preset('today');
        $this->assertSame('hour', $today->unit);
        $this->assertCount(15, $today->buckets());
        $this->assertSame('2026-12-29 14:20:00', $today->previousTo->toDateTimeString());

        $yesterday = Period::preset('yesterday');
        $this->assertSame('2026-12-29 23:59:59', $yesterday->to->toDateTimeString());
        $this->assertCount(24, $yesterday->buckets());
    }

    public function test_the_31st_never_spills_into_another_month(): void
    {
        Carbon::setTestNow('2027-03-31 10:00:00');

        $month = Period::preset('this_month');
        $this->assertSame('2027-02-01 00:00:00', $month->previousFrom->toDateTimeString());
        $this->assertSame('2027-02-28 23:59:59', $month->previousTo->toDateTimeString());

        $last = Period::preset('last_month');
        $this->assertSame('2027-02-01', $last->from->toDateString());
        $this->assertSame('2027-02-28', $last->to->toDateString());

        $year = Period::preset('365d');
        $this->assertSame('month', $year->unit);
        $this->assertSame(array_unique(array_keys($year->buckets())), array_keys($year->buckets()));
        $this->assertSame('2027-03', array_key_last($year->buckets()));
    }

    public function test_custom_range_and_bad_input(): void
    {
        Carbon::setTestNow('2026-12-30 14:20:00');

        $p = $this->request(['period' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-10']);
        $this->assertSame(['2026-11-01', '2026-11-10', 10], [$p->from->toDateString(), $p->to->toDateString(), $p->days()]);
        $this->assertSame(['2026-10-22', '2026-10-31'], [$p->previousFrom->toDateString(), $p->previousTo->toDateString()]);
        $this->assertSame(['period' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-10'], $p->query());

        foreach ([
            ['period' => 'custom', 'start_date' => 'abc', 'end_date' => '2026-11-10'],
            ['period' => 'custom', 'start_date' => '2026-11-10', 'end_date' => '2026-11-01'],
            ['period' => 'custom'],
            ['period' => ['x']],
            ['period' => '9999d'],
            ['period' => 'nope'],
        ] as $bad) {
            $this->assertSame(Period::DEFAULT, $this->request($bad)->key);
        }

        $future = $this->request(['period' => 'custom', 'start_date' => '2027-05-01', 'end_date' => '2027-05-09']);
        $this->assertSame('2026-12-30', $future->from->toDateString());

        // ลิงก์เก่าที่คนบันทึกไว้
        $this->assertSame('30d', $this->request(['period' => 'month'])->key);
        $this->assertSame('7d', $this->request(['period' => 'week'])->key);
    }

    public function test_change_has_no_percentage_when_there_is_nothing_to_compare(): void
    {
        $this->assertNull(Period::change(500, 0));
        $this->assertSame(-50.0, Period::change(50, 100));
        $this->assertSame(0.0, Period::change(100, 100));
    }
}
