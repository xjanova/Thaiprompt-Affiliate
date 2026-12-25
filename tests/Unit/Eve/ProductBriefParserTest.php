<?php

namespace Tests\Unit\Eve;

use App\Services\Eve\Product\ProductBriefParser;
use App\Services\Eve\Product\ProductOptionPlanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * น้อง Eve อ่านข้อมูลสินค้าจากภาษาพูด — ตัวเลขเงินต้องตรงกับที่ร้านพิมพ์ ไม่เดา ไม่อ่านขาด
 */
class ProductBriefParserTest extends TestCase
{
    /** @return array<string, array{0: string, 1: ?string, 2: array<string, mixed>}> */
    public static function messages(): array
    {
        $baht = fn (float $profit) => ['profit' => $profit, 'profit_unit' => 'baht'];
        $stock = fn (int $quantity, ?string $unit = null) => ['quantity' => $quantity, 'made_to_order' => false] + ($unit ? ['unit' => $unit] : []);
        $addon = fn (string $name, float $price, string $kind = 'topping') => compact('name', 'price', 'kind');

        $cases = [
            ['กะเพราหมูสับ ต้นทุน 35 กำไร 20 PV 2 ใส่ไข่ +10 เพิ่มท็อปปิ้งชีส +15 พิเศษ +20 มี 30 กล่อง', null, ['name_guess' => 'กะเพราหมูสับ', 'cost' => 35.0, 'pv' => 2.0] + $baht(20) + $stock(30, 'กล่อง') + ['addons' => [$addon('ไข่', 10), $addon('ชีส', 15), $addon('พิเศษ', 20, 'size')]]],
            ['น้ำพริกหมูกรอบ กระปุกละ ต้นทุน 60 กำไร 40 PV 5 มี 25 กระปุก เผ็ดมาก +5 กระปุกใหญ่ +30', null, ['name_guess' => 'น้ำพริกหมูกรอบ', 'cost' => 60.0, 'pv' => 5.0] + $baht(40) + $stock(25, 'กระปุก') + ['addons' => [$addon('เผ็ดมาก', 5), $addon('กระปุกใหญ่', 30, 'size')]]],
            ['ใส่ไข่ +10 เพิ่มท็อปปิ้งชีส +15 พิเศษ +20', null, ['addons' => [$addon('ไข่', 10), $addon('ชีส', 15), $addon('พิเศษ', 20, 'size')]]],
            ['น้องอีฟช่วยลงสินค้าให้หน่อย คะน้าหมูกรอบ จานละ 60 บาท ต้นทุนจานละ 38', null, ['name_guess' => 'คะน้าหมูกรอบ', 'price' => 60.0, 'cost' => 38.0, 'unit' => 'จาน']],
            ['ก๋วยเตี๋ยวเรือ ธรรมดา 50 พิเศษ 60 ใส่ลูกชิ้น 10 บาท ต้นทุน 28', null, ['name_guess' => 'ก๋วยเตี๋ยวเรือ', 'price' => 50.0, 'cost' => 28.0, 'addons' => [$addon('พิเศษ', 10, 'size'), $addon('ลูกชิ้น', 10)]]],
            ['คะน้า กำละ 15 ทุน 8 มี 40 กำ', null, ['name_guess' => 'คะน้า', 'price' => 15.0, 'cost' => 8.0] + $stock(40, 'กำ')],
            ['ต้นทุน 35 กำไร', null, ['cost' => 35.0]],
            ['ต้นทุน ๓๕ บาท กำไร ๒๐ บาท', null, ['cost' => 35.0] + $baht(20)],
            ['ต้นทุนสามสิบห้า กำไรยี่สิบบาท', null, ['cost' => 35.0] + $baht(20)],
            ['ต้นทุน 35.50 กำไร 14.50', null, ['cost' => 35.5] + $baht(14.5)],
            ['ราคา 1,290 บาท', null, ['price' => 1290.0]],
            ['หมูสามชั้นทอดน้ำปลา ทุน 40 เอากำไรเท่าตัว ทำตามสั่ง', null, ['name_guess' => 'หมูสามชั้นทอดน้ำปลา', 'cost' => 40.0, 'profit' => 100.0, 'profit_unit' => 'percent', 'made_to_order' => true]],
            ['ข้าวผัดกุ้ง 60 บาท ต้นทุนไม่แน่ใจ', null, ['name_guess' => 'ข้าวผัดกุ้ง', 'price' => 60.0]],
            ['เปลี่ยนชื่อเป็น ข้าวผัดปู', null, ['name' => 'ข้าวผัดปู']],
            ['เปลี่ยนกำไรเป็น 25', null, $baht(25)],
            // ตอบสั้น ๆ ตามคำถามล่าสุด
            ['35', 'cost', ['cost' => 35.0]],
            ['35 บาทค่ะ', 'price', ['price' => 35.0]],
            ['30%', 'profit', ['profit' => 30.0, 'profit_unit' => 'percent']],
            ['ไม่ให้ค่ะ', 'pv', ['pv' => 0.0]],
            ['20 กล่อง', 'quantity', $stock(20, 'กล่อง')],
            ['ทำตามสั่ง', 'quantity', ['made_to_order' => true]],
            // ไม่ใช่ข้อมูลสินค้า
            ['ขอบคุณค่ะ', null, []],
            ['ค่าส่งคิดยังไง', null, []],
            ['ช่วยลงสินค้าให้หน่อย', null, []],
            ['ต้นทุนไม่รู้ค่ะ', 'cost', []],
        ];

        return array_combine(array_map(fn ($c) => $c[0].' ['.($c[1] ?? '-').']', $cases), $cases);
    }

    #[DataProvider('messages')]
    public function test_reads_exactly_what_the_shop_typed(string $message, ?string $asking, array $expected): void
    {
        $actual = (new ProductBriefParser)->parse($message, $asking);
        ksort($expected);
        ksort($actual);

        $this->assertEquals($expected, $actual);
    }

    public function test_fresh_market_gets_a_real_size_group_and_a_multi_topping_group(): void
    {
        $addons = (new ProductBriefParser)->parse('ใส่ไข่ +10 เพิ่มท็อปปิ้งชีส +15 พิเศษ +20')['addons'];
        [$size, $topping] = (new ProductOptionPlanner)->freshGroups($addons);

        $this->assertSame(['ขนาด', 'single', true], [$size['name'], $size['selection_type'], $size['is_required']]);
        $this->assertEquals([['name' => 'ธรรมดา', 'price_delta' => 0], ['name' => 'พิเศษ', 'price_delta' => 20]], $size['options']);
        $this->assertSame(['เพิ่มท็อปปิ้ง', 'multi', false], [$topping['name'], $topping['selection_type'], $topping['is_required']]);
        $this->assertEquals([['name' => 'ไข่', 'price_delta' => 10], ['name' => 'ชีส', 'price_delta' => 15]], $topping['options']);
    }

    public function test_online_shop_gets_every_combination_and_the_stock_adds_up(): void
    {
        $addons = [['name' => 'ไข่', 'price' => 10, 'kind' => 'topping'], ['name' => 'ชีส', 'price' => 15, 'kind' => 'topping'], ['name' => 'พิเศษ', 'price' => 20, 'kind' => 'size']];
        $plan = (new ProductOptionPlanner)->shopVariants($addons, 60, 30);

        $this->assertSame([8, false], [$plan['count'], $plan['partial']]);
        $rows = array_column($plan['payload']['rows'], null, null);
        $this->assertSame(30, array_sum(array_column($rows, 'stock')));
        $this->assertSame(60.0, (float) $rows[0]['price']);
        $all = array_values(array_filter($rows, fn ($r) => $r['values'] === ['พิเศษ', 'ไข่ + ชีส']));
        $this->assertSame(105.0, (float) $all[0]['price']);

        $four = array_map(fn ($n) => ['name' => 'ท็อป'.$n, 'price' => $n, 'kind' => 'topping'], [1, 2, 3, 4]);
        $this->assertTrue((new ProductOptionPlanner)->shopVariants($four, 60, 30)['partial'], 'ท็อปปิ้งเยอะ = เลือกได้ทีละอย่าง ต้องบอกร้าน');
        $this->assertNull((new ProductOptionPlanner)->shopVariants([], 60, 30));
    }
}
