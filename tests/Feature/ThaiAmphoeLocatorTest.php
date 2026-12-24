<?php

namespace Tests\Feature;

use App\Services\ThaiAmphoeLocator;
use App\Services\ZoneMapService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 📍 หาอำเภอจากชื่อ/พิกัด (ใช้ตัดสินว่าใครได้ส่วนแบ่งกองคีย์แมน) — ไม่ใช้ฐานข้อมูล
 */
class ThaiAmphoeLocatorTest extends TestCase
{
    /** ตัวเลือกที่อยู่ของเว็บใช้รหัส 4029 แต่ไฟล์แผนที่ใช้ 4026 (เวียงเก่า ขอนแก่น อำเภอเดียวกัน) */
    private const PICKER_CODE_MAP = ['4029' => '4026'];

    private function locator(): ThaiAmphoeLocator
    {
        return app(ThaiAmphoeLocator::class);
    }

    /** @return array<int, array<string, mixed>> */
    private function picker(string $file): array
    {
        return json_decode((string) file_get_contents(base_path('storage/app/data/'.$file)), true);
    }

    public function test_every_district_of_the_sites_picker_resolves_to_itself(): void
    {
        $locator = $this->locator();
        $provinces = array_column($this->picker('thai_provinces.json'), null, 'provinceCode');
        $districts = $this->picker('thai_districts.json');
        $this->assertCount(928, $districts);

        $wrong = $english = $wrongEnglish = [];
        foreach ($districts as $d) {
            $code = self::PICKER_CODE_MAP[(string) $d['districtCode']] ?? (string) $d['districtCode'];
            $province = $provinces[$d['provinceCode']];

            if ($locator->fromNames($d['districtNameTh'], $province['provinceNameTh']) !== $code) {
                $wrong[] = $code.' '.$d['districtNameTh'];
            }
            // ชื่ออังกฤษที่ซ้ำกันในจังหวัดเดียวไม่เดา (null) · ที่เหลือต้องตรง
            $got = $locator->fromNames($d['districtNameEn'], $province['provinceNameEn']);
            if ($got === $code) {
                $english[] = $code;
            } elseif ($got !== null) {
                $wrongEnglish[] = $code.' '.$d['districtNameEn'].' → '.$got;
            }
        }

        $this->assertSame([], $wrong);
        $this->assertGreaterThanOrEqual(914, count($english), 'ชื่ออังกฤษใช้ได้ทุกแห่ง ยกเว้นคู่ที่ชื่อซ้ำกัน');
        // ไฟล์ตัวเลือกใส่ชื่ออังกฤษของ อ.ร้องกวาง ผิดเป็น Mueang Phrae → ชื่อนี้ต้องเป็น อ.เมืองแพร่
        $this->assertSame(['5402 Mueang Phrae → 5401'], $wrongEnglish);
    }

    public function test_the_map_file_and_the_index_agree_and_no_name_is_cut_short(): void
    {
        $index = app(ZoneMapService::class)->amphoeIndex();
        $topo = json_decode((string) file_get_contents(public_path('data/thailand-zones.topo.json')), true);

        $names = [];
        foreach ($topo['objects']['amphoe']['geometries'] as $g) {
            $names[(string) $g['properties']['amp_code']] = $g['properties']['amp_th'];
        }
        ksort($names);
        $expected = array_map(fn ($row) => $row[0], $index);
        ksort($expected);
        $this->assertSame($expected, $names, 'ป้ายชื่อบนแผนที่ต้องตรงกับดัชนี');

        $this->assertSame('เมืองนครศรีธรรมราช', $index['8001'][0]);
        $this->assertSame('เมืองสุราษฎร์ธานี', $index['8401'][0]);
        $this->assertSame('เมืองประจวบคีรีขันธ์', $index['7701'][0]);
    }

    /** @return array<int, array{0: ?string, 1: ?string, 2: ?string}> */
    public static function typedNames(): array
    {
        return [
            // อำเภอเมือง เขียนได้หลายแบบ
            ['เมือง', 'นครศรีธรรมราช', '8001'],
            ['เมืองนครศรีธรรมราช', 'จ.นครศรีธรรมราช', '8001'],
            ['เมือง', 'สุราษฎร์ธานี', '8401'],
            ['อ.เมือง', 'ประจวบคีรีขันธ์', '7701'],
            ['เมืองฯ', 'เชียงใหม่', '5001'],
            ['อ. เมืองฯ', 'จังหวัด เชียงใหม่', '5001'],
            ['อำเภอเมือง เชียงใหม่', 'เชียงใหม่', '5001'],
            ['เมือง', 'พระนครศรีอยุธยา', '1401'],
            ['เมืองอยุธยา', 'อยุธยา', '1401'],
            ['พระนครศรีอยุธยา', 'พระนครศรีอยุธยา', '1401'],
            ['เมืองโคราช', 'โคราช', '3001'],
            // "เมือง…" ที่ไม่ใช่อำเภอเมืองของจังหวัด
            ['เมืองปาน', 'ลำปาง', '5213'],
            ['เมืองยาง', 'นครราชสีมา', '3027'],
            // กรุงเทพฯ และคำสะกดที่ต่างจากไฟล์แผนที่
            ['สาธร', 'กรุงเทพ', '1028'],
            ['เขตสาทร', 'กทม.', '1028'],
            ['บางรัก', 'กทม', '1004'],
            ['หว้านใหญ่', 'มุกดาหาร', '4906'],
            ['ว่านใหญ่', 'มุกดาหาร', '4906'],
            ['ป่าพะยอม', 'พัทลุง', '9310'],
            ['กรงปินัง', 'ยะลา', '9508'],
            // ชื่อขึ้นต้นด้วย อ ต้องไม่ถูกตัดเป็นคำว่า "อำเภอ"
            ['อุทัย', 'พระนครศรีอยุธยา', '1414'],
            // อังกฤษ
            ['Bang Rak', 'Bangkok', '1004'],
            ['Khet Sathorn', 'Krung Thep Maha Nakhon', '1028'],
            ['Mueang', 'Chiang Mai', '5001'],
            ['Amphoe Muang Chiang Mai', 'Chiang Mai Province', '5001'],
            ['Saraphi District', 'เชียงใหม่', '5019'],
            ['mueang lopburi', 'Lopburi', '1601'],
            // ไม่รู้จัก/ไม่ครบ/ชื่อซ้ำในจังหวัดเดียว = ไม่เดา
            ['เมือง', 'กรุงเทพมหานคร', null],
            ['สารภี', 'ลำพูน', null],
            ['เชียงใหม่', 'เชียงใหม่', null],
            ['Bang Sai', 'Phra Nakhon Si Ayutthaya', null],
            ['Atlantis', 'Bangkok', null],
            ['สารภี', '', null],
            [null, null, null],
        ];
    }

    #[DataProvider('typedNames')]
    public function test_names_typed_by_shops_are_understood(?string $district, ?string $province, ?string $expected): void
    {
        $this->assertSame($expected, $this->locator()->fromNames($district, $province));
    }

    public function test_a_city_pin_only_accepts_its_own_district_or_a_neighbour_at_the_border(): void
    {
        $locator = $this->locator();
        $accepted = function (float $lat, float $lng) use ($locator): array {
            $codes = [];
            foreach (app(ZoneMapService::class)->amphoeIndex() as $code => [$district, , $province]) {
                if ($locator->locate($lat, $lng, $district, $province) === (string) $code) {
                    $codes[] = (string) $code;
                }
            }

            return $codes;
        };

        $this->assertSame(['1004'], $accepted(13.7270, 100.5270), 'หมุดสีลมเลือกได้แค่บางรัก (เดิมเลือกได้ 11 เขต)');
        $this->assertSame(['1007'], $accepted(13.7466, 100.5347), 'หมุดสยามเลือกได้แค่ปทุมวัน');
        $this->assertSame(['5001'], $accepted(18.7883, 98.9933), 'ประตูท่าแพ');
        // อนุสาวรีย์ชัยฯ อยู่ห่างเส้นแบ่งพญาไท/ราชเทวีราว 140 เมตร
        $this->assertSame(['1014', '1037'], $accepted(13.7649, 100.5383));

        $this->assertGreaterThanOrEqual(0.2, $locator->trustKm('1008'));
        $this->assertLessThan(0.5, $locator->trustKm('1004'));
        $this->assertSame(3.0, $locator->trustKm('6306'), 'อำเภอใหญ่ (แม่สอด) ยังเผื่อได้ 3 กม.');
    }

    public function test_islands_coasts_and_rural_borders_still_resolve_with_their_own_address(): void
    {
        $locator = $this->locator();

        foreach ([
            ['คลองใหญ่', 11.7780, 102.8860, 'คลองใหญ่', 'ตราด', '2302'],
            ['หาดเล็ก', 11.6450, 102.9100, 'คลองใหญ่', 'ตราด', '2302'],
            ['เกาะมุก', 7.3700, 99.3000, 'กันตัง', 'ตรัง', '9202'],
            ['เกาะลิบง', 7.2600, 99.4000, 'กันตัง', 'ตรัง', '9202'],
            ['เกาะสุกร', 7.1000, 99.5900, 'ปะเหลียน', 'ตรัง', '9204'],
            ['เกาะจำ', 7.8000, 98.9700, 'เหนือคลอง', 'กระบี่', '8108'],
            ['ศาลาด่าน', 7.6500, 99.0400, 'เกาะลันตา', 'กระบี่', '8103'],
            ['เกาะลันตาน้อย', 7.6300, 99.1000, 'เกาะลันตา', 'กระบี่', '8103'],
            ['เกาะยาวน้อย', 8.1200, 98.6100, 'เกาะยาว', 'พังงา', '8202'],
            ['เกาะสีชัง', 13.1500, 100.8100, 'เกาะสีชัง', 'ชลบุรี', '2008'],
            ['เกาะเสม็ด', 12.5700, 101.4600, 'เมืองระยอง', 'ระยอง', '2101'],
            ['เกาะหมาก', 11.8200, 102.4800, 'เกาะกูด', 'ตราด', '2306'],
            ['เกาะพยาม', 9.7300, 98.4000, 'เมืองระนอง', 'ระนอง', '8501'],
            ['เกาะปันหยี', 8.3350, 98.5000, 'เมืองพังงา', 'พังงา', '8201'],
            ['เกาะล้าน', 12.9200, 100.7800, 'บางละมุง', 'ชลบุรี', '2004'],
            ['เกาะพระทอง', 9.0800, 98.2900, 'คุระบุรี', 'พังงา', '8206'],
        ] as [$place, $lat, $lng, $district, $province, $code]) {
            $this->assertSame($code, $locator->locate($lat, $lng, $district, $province), $place);
        }

        // จุดกลางของทั้ง 928 อำเภอในไฟล์แผนที่ (7 แห่งอยู่นอกเส้นขอบที่ย่อแล้วของตัวเอง)
        $topo = json_decode((string) file_get_contents(public_path('data/thailand-zones.topo.json')), true);
        $wrong = [];
        foreach ($topo['objects']['amphoe']['geometries'] as $g) {
            $p = $g['properties'];
            if ($locator->locate((float) $p['lat'], (float) $p['lon'], $p['amp_th'], $p['pro_th']) !== (string) $p['amp_code']) {
                $wrong[] = $p['amp_code'].' '.$p['amp_th'];
            }
        }
        $this->assertSame([], $wrong);
    }

    public function test_an_unmapped_pin_far_from_the_typed_district_is_not_trusted(): void
    {
        $locator = $this->locator();

        // หมุดเกาะเต่า/เสม็ด/พีพี ที่ไม่มีในไฟล์แผนที่ แต่กรอกที่อยู่คนละภาค → ไม่รู้เขต ไม่ใช่เขตที่กรอก
        foreach ([[10.0956, 99.8404, 'สารภี', 'เชียงใหม่'], [12.5700, 101.4600, 'บางรัก', 'กรุงเทพมหานคร'], [7.7400, 98.7700, 'สารภี', 'เชียงใหม่'], [1.0, 1.0, 'สารภี', 'เชียงใหม่']] as [$lat, $lng, $district, $province]) {
            $this->assertNull($locator->locate($lat, $lng, $district, $province), $lat.','.$lng);
        }

        // เกาะที่ไกลฝั่งที่สุด (สิมิลัน) กับที่อยู่ของตัวเองยังใช้ได้
        $this->assertSame('8206', $locator->locate(8.4700, 97.6500, 'คุระบุรี', 'พังงา'));

        // จุดหลุดแผนที่: ยอมรับเฉพาะอำเภอที่ใกล้ที่สุด อำเภออื่นในจังหวัดเดียวกันก็ไม่ได้
        $this->assertNull($locator->fromPoint(11.7780, 102.8860));
        $this->assertSame('2302', $locator->confirmNearest(11.7780, 102.8860, '2302'));
        $this->assertNull($locator->confirmNearest(11.7780, 102.8860, '2301'));
        $this->assertNull($locator->confirmNearest(11.7780, 102.8860, null));
    }

    public function test_well_known_towns_resolve_from_the_pin_alone(): void
    {
        $locator = $this->locator();

        foreach ([
            'หัวหิน' => [12.5684, 99.9577, '7707'], 'อยุธยา' => [14.3532, 100.5689, '1401'], 'ปากช่อง' => [14.7070, 101.4160, '3021'],
            'แม่สาย' => [20.4333, 99.8763, '5709'], 'แม่สอด' => [16.7130, 98.5747, '6306'], 'เบตง' => [5.7731, 101.0725, '9502'],
            'สุไหงโก-ลก' => [6.0290, 101.9650, '9610'], 'ศรีราชา' => [13.1737, 100.9311, '2007'], 'ประจวบ' => [11.8126, 99.7957, '7701'],
            'ปากเกร็ด' => [13.9130, 100.4980, '1206'], 'บางพลี' => [13.6060, 100.7060, '1103'], 'สยาม' => [13.7466, 100.5347, '1007'],
            'อโศก' => [13.7373, 100.5607, '1039'], 'เยาวราช' => [13.7400, 100.5100, '1013'], 'จตุจักร' => [13.7999, 100.5500, '1030'],
            'วงเวียนใหญ่' => [13.7262, 100.4935, '1015'], 'บางนา' => [13.6680, 100.6050, '1047'],
        ] as $place => [$lat, $lng, $code]) {
            $this->assertSame($code, $locator->fromPoint($lat, $lng), $place);
        }
    }

    public function test_an_unreadable_district_index_throws_instead_of_answering_unknown(): void
    {
        $broken = new class extends ZoneMapService
        {
            protected function indexFile(): string
            {
                return base_path('ไม่มีไฟล์นี้.json');
            }
        };

        $this->assertSame([], $broken->amphoeIndex(), 'หน้าแผนที่ยังเปิดได้');

        $this->expectException(\RuntimeException::class);
        (new ThaiAmphoeLocator($broken))->fromNames('สารภี', 'เชียงใหม่');
    }
}
