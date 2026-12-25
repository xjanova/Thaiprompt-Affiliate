<?php

namespace Tests\Unit\Services;

use App\Services\ThaiAmphoeLocator;
use App\Services\ThaiPlaceFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * อ่านชื่ออำเภอ/จังหวัดจากประโยคที่คนพิมพ์จริง — ชื่อสั้นหรือซ้ำกับคำทั่วไปต้องไม่ถูกเดามั่ว
 */
class ThaiPlaceFinderTest extends TestCase
{
    /** @return array<string,array{0:string,1:array<int,string>,2:array<int,string>}> ข้อความ, อำเภอ, จังหวัด */
    public static function sentences(): array
    {
        $rows = [
            ['อยากดูแลแม่ริม', ['5007'], []],
            ['อ.แม่ริม จ.เชียงใหม่', ['5007'], ['50']],
            ['จองเขตบางรัก', ['1004'], []],
            ['จองบางรักกับสาทร', ['1004', '1028'], []],
            ['เมืองโคราช', ['3001'], []],
            ['ลองเลือกเขตในเชียงใหม่ให้หน่อย', [], ['50']],
            ['อยากได้เขตในกทม', [], ['10']],
            ['จังหวัดเลย', [], ['42']],
            ['จองเขตจอมทอง เชียงใหม่', ['5002'], ['50']],
            ['จองสองเขต', [], []],
            ['สวัสดีค่ะ วันนี้ทำอะไรได้บ้าง', [], []],
        ];

        return array_combine(array_column($rows, 0), $rows);
    }

    #[DataProvider('sentences')]
    public function test_it_reads_the_place(string $text, array $amphoes, array $provinces): void
    {
        $found = app(ThaiPlaceFinder::class)->find($text);

        $this->assertSame($amphoes, $found['amphoes'], $text);
        if ($amphoes === []) {
            $this->assertSame($provinces, $found['provinces'], $text);
        }
    }

    public function test_a_name_used_in_many_provinces_is_never_guessed(): void
    {
        $found = app(ThaiPlaceFinder::class)->find('จองเขตจอมทอง');

        $this->assertSame([], $found['amphoes']);
        $this->assertSame('จอมทอง', $found['ambiguous']['name']);
        $this->assertEqualsCanonicalizing(['1035', '5002'], $found['ambiguous']['codes']);
    }

    public function test_every_full_amphoe_label_is_found(): void
    {
        $finder = app(ThaiPlaceFinder::class);
        $locator = app(ThaiAmphoeLocator::class);
        $wrong = [];
        foreach (array_keys(json_decode((string) file_get_contents(resource_path('data/zone-map/amphoe-index.json')), true)) as $code) {
            $label = $locator->label((string) $code);
            if ($finder->find('จองเขต '.$label)['amphoes'] !== [(string) $code]) {
                $wrong[] = $label;
            }
        }

        $this->assertSame([], $wrong);
    }
}
