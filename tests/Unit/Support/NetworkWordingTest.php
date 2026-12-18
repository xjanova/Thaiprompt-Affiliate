<?php

namespace Tests\Unit\Support;

use App\Support\NetworkWording;
use PHPUnit\Framework\TestCase;

/**
 * เอาคำว่า MLM ออกจากข้อความที่เก็บในฐาน (2026-12-18) — คำแทน: ไทย "สายงาน" / อังกฤษ "Network"
 * ต้องไม่แตะรหัสสมาชิก (MLMAB12CD34, MLM-DEMO-0001) และคีย์ภายใน (mlm_commission)
 */
class NetworkWordingTest extends TestCase
{
    public function test_known_stored_phrases_are_replaced(): void
    {
        $this->assertSame('คอมมิชชันสายงาน: unilevel', NetworkWording::clean('คอมมิชชัน MLM: unilevel'));
        $this->assertSame('หักหนี้ค้างชำระจากรายได้ (คอมสายงาน #55)', NetworkWording::clean('หักหนี้ค้างชำระจากรายได้ (คอม MLM #55)'));
        $this->assertSame('Clawback คอมมิชชันสายงาน จาก Order #9', NetworkWording::clean('Clawback MLM Commission จาก Order #9'));
        $this->assertSame('กองทุนสายงาน', NetworkWording::clean('กองทุน MLM'));
        $this->assertSame('ดูผังสายงาน', NetworkWording::clean('ดูสายงาน MLM'));
        $this->assertSame('Network System', NetworkWording::clean('MLM System'));
    }

    public function test_general_rules_follow_the_surrounding_language(): void
    {
        $this->assertSame('เปิดระบบสายงาน', NetworkWording::clean('เปิดระบบ MLM'));
        $this->assertSame('สายงานที่ดีที่สุด', NetworkWording::clean('MLM ที่ดีที่สุด'));
        $this->assertSame('Join our Network team', NetworkWording::clean('Join our MLM team'));
        $this->assertSame('ระบบ Network Marketing ครบ', NetworkWording::clean('ระบบ Multi-Level Marketing (MLM) ครบ'));
    }

    public function test_member_codes_and_internal_keys_are_untouched(): void
    {
        $this->assertSame('แนะนำโดย MLMAB12CD34', NetworkWording::clean('แนะนำโดย MLMAB12CD34'));
        $this->assertSame('MLM-DEMO-0001 mlm_commission', NetworkWording::clean('MLM-DEMO-0001 mlm_commission'));
        $this->assertNull(NetworkWording::clean(null));
        $this->assertFalse(NetworkWording::contains('mlm_pool'));
    }

    public function test_json_values_are_cleaned_and_keys_kept(): void
    {
        $json = json_encode(['mlm' => 'เริ่มต้นธุรกิจ MLM', 'tags' => ['MLM', 'mlm_plan']]);

        $this->assertSame(
            ['mlm' => 'เริ่มต้นธุรกิจเครือข่าย', 'tags' => ['ธุรกิจเครือข่าย', 'mlm_plan']],
            json_decode(NetworkWording::cleanJson($json), true)
        );
        $untouched = json_encode(['a' => 'ไม่มีคำนี้']);
        $this->assertSame($untouched, NetworkWording::cleanJson($untouched));
    }
}
