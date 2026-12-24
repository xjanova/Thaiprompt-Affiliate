<?php

namespace Tests\Unit\Support;

use App\Support\ErrandItemRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ของต้องห้ามในรายการฝากซื้อ
 */
class ErrandItemRulesTest extends TestCase
{
    #[DataProvider('blocked')]
    public function test_blocks_prohibited_items(string $text, string $kind): void
    {
        $this->assertSame($kind, ErrandItemRules::prohibitedKind($text));
    }

    public static function blocked(): array
    {
        return [
            ['เบียร์ช้าง 2 กระป๋อง', 'เครื่องดื่มแอลกอฮอล์'],
            ['เ บ ี ย ร์', 'เครื่องดื่มแอลกอฮอล์'],
            ["เบ\u{200B}ียร์", 'เครื่องดื่มแอลกอฮอล์'],
            ['Heineken 330ml', 'เครื่องดื่มแอลกอฮอล์'],
            ['Red Wine', 'เครื่องดื่มแอลกอฮอล์'],
            ['รูทเบียร์ กับ เบียร์สิงห์', 'เครื่องดื่มแอลกอฮอล์'],
            ['บุหรี่ไฟฟ้า', 'บุหรี่หรือยาสูบ'],
            ['Marlboro แดง', 'บุหรี่หรือยาสูบ'],
            ['ยาแก้ปวด 1 แผง', 'ยา'],
            ['Tylenol 500', 'ยา'],
            ['น้ำกระท่อม', 'สารเสพติดหรือของควบคุม'],
            ["น\u{0E4D}\u{0E49}ากระท่อม ใบกระท่อม", 'สารเสพติดหรือของควบคุม'],
        ];
    }

    #[DataProvider('allowed')]
    public function test_allows_normal_items_and_addresses(?string $text): void
    {
        $this->assertNull(ErrandItemRules::prohibitedKind($text));
    }

    public static function allowed(): array
    {
        return array_map(fn ($t) => [$t], [
            null, '', 'ไก่ทอด 1 ชิ้น', 'ไอศกรีมช็อกโกแลต', 'อเมริกาโน่เย็น', 'รูทเบียร์', 'Root Beer float', 'ไส้กรอกค็อกเทล',
            'ยาสีฟัน', 'ยาสระผม', 'ยาคูลท์ 1 แพ็ค', 'ยาทาเล็บ', 'กระยาสารท', 'น้ำยาล้างจาน', 'น้ำยาฆ่าเชื้อ', 'ขนมจีนน้ำยา', 'เจลแอลกอฮอล์',
            'ฮอตพอตหมู', 'พอดีคำ', 'น้ำสิงห์', 'บ้านอยู่ข้างร้านเหล้า โทรก่อนถึง', 'ซอยหลังร้านขายยา', 'ส่งที่ Hyatt Regency', 'กระท่อมหลังสวน',
        ]);
    }
}
