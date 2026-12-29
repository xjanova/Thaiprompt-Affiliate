<?php

namespace Tests\Unit\Support;

use App\Support\Carriers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ชื่อขนส่งที่เขียนต่างกันต้องไปถูกเว็บ และชื่อที่ไม่รู้จักต้องไม่มีลิงก์
 */
class CarriersTest extends TestCase
{
    #[DataProvider('names')]
    public function test_a_carrier_name_is_recognised_however_it_is_written(string $name, ?string $code): void
    {
        $this->assertSame($code, Carriers::code($name));
    }

    /** @return array<string, array{string, string|null}> */
    public static function names(): array
    {
        $rows = [
            'Flash TH TAP' => 'flash', 'flash_express' => 'flash', 'แฟลช' => 'flash', 'Kerry Express' => 'kerry', 'KEX Express TH' => 'kerry',
            'J&T Express TH' => 'jt', 'j&t' => 'jt', 'JNT' => 'jt', 'jtexpress' => 'jt', 'J_T' => 'jt', 'ไปรษณีย์ไทย' => 'thaipost', 'thailand_post' => 'thaipost',
            'THAIPOST' => 'thaipost', 'EMS' => 'thaipost', 'NinjaVan' => 'ninja', 'SCG Yamato' => 'scg', 'scgexpress' => 'scg', 'Best Express' => 'best', 'DHL eCommerce' => 'dhl',
            'SPX Express' => 'shopee', 'Shopee Xpress' => 'shopee', 'Lazada Logistics' => 'lazada', 'LEX TH' => 'lazada', 'Lazada Flash' => 'flash',
            'บริษัทอื่น' => null, 'OTHER' => null, 'Alexander' => null, '' => null,
        ];

        return collect($rows)->map(fn ($code, $name) => [(string) $name, $code])->all();
    }

    public function test_the_link_carries_the_number_safely_and_is_missing_when_the_carrier_is_unknown(): void
    {
        $this->assertSame('https://www.flashexpress.co.th/fle/tracking?se=TH01', Carriers::link('Flash TH TAP', ' TH01 '));
        $this->assertSame('https://spx.co.th/track?A%26b%3D1', Carriers::link('SPX', 'A&b=1'));
        $this->assertNull(Carriers::link('ไม่รู้จัก', 'TH01'));
        $this->assertNull(Carriers::link('Flash', ''));
    }
}
