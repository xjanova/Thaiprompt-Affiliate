<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Tests\TestCase;

/**
 * เลขปี พ.ศ. ต้องไม่ไปทับวันที่หรือเวลาที่บังเอิญตรงกับเลขปีสองหลัก
 */
class ThaiDateMacroTest extends TestCase
{
    public function test_year_never_overwrites_day_or_time(): void
    {
        $at = Carbon::parse('2026-12-26 13:26:26');

        $this->assertSame('26 ธ.ค. 2569 13:26', $at->thaidate('j M Y H:i'));
        $this->assertSame('26 ธันวาคม 2569 13:26 น.', $at->thaidate('j F Y H:i น.'));
        $this->assertSame('26 ธ.ค. 69', $at->thaidate('j M y'));
        // พฤษภาคม: ชื่อย่อกับชื่อเต็มภาษาอังกฤษเป็นคำเดียวกัน (May)
        $this->assertSame('1 พ.ค. 2569', Carbon::parse('2026-05-01')->thaidate());
        $this->assertSame('วันที่ 1', Carbon::parse('2026-05-01')->thaidate('วันที่ j'));
    }
}
