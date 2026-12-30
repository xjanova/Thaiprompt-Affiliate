<?php

namespace App\Exports;

use App\Services\Analytics\PlatformIncome;
use App\Support\Analytics\Period;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * ส่งออกหน้าภาพรวมแพลตฟอร์ม — รับข้อมูลชุดเดียวกับที่หน้าเว็บแสดง ไม่คิดเลขใหม่ ยอดจึงตรงกันเสมอ
 *
 * ตัวเลขเขียนเป็นตัวเลขจริง เอาไปรวมหรือทำกราฟต่อใน Excel ได้ทันที
 */
class PlatformOverviewExport implements WithMultipleSheets
{
    /** @param  array<string, mixed>  $overview  ผลจาก PlatformOverview::get */
    public function __construct(private readonly array $overview, private readonly Period $period) {}

    public function sheets(): array
    {
        return [
            $this->sheet('สรุป', $this->rows()),
            $this->sheet('ตามเวลา', $this->timeline()),
        ];
    }

    /** ทุกตัวเลขบนหน้า แถวละตัว (ใช้กับ CSV ด้วย) @return array<int, array<int, string|int|float|null>> */
    public function rows(): array
    {
        $rows = [
            ['หมวด', 'รายการ', 'ช่วงนี้', 'ช่วงก่อน', 'หน่วย'],
            ['ช่วงเวลา', 'ช่วงนี้', $this->period->rangeText(), $this->period->previousRangeText(), ''],
        ];
        foreach ($this->overview['metrics'] as $metric) {
            $rows[] = ['สรุป', $metric['label'], $metric['value'], $metric['previous'], $metric['format'] === 'baht' ? 'บาท' : ''];
        }
        foreach ($this->overview['sources'] as $source) {
            $rows[] = ['ยอดขายตามแหล่ง', $source['label'].($source['failed'] ? ' (อ่านไม่สำเร็จ)' : ''), $source['net'], $source['previous'], 'บาท'];
        }
        $rows[] = ['ยอดขายตามแหล่ง', 'เงินที่คืนลูกค้า (หักออกแล้ว)', $this->overview['refunded'], null, 'บาท'];
        foreach (['by_revenue' => ['รายได้ไทยพร้อม', PlatformIncome::REVENUE_LABELS], 'by_cost' => ['จ่ายออก', PlatformIncome::COST_LABELS]] as $key => [$group, $labels]) {
            foreach ($this->overview['income'][$key] as $item => $amount) {
                if ($amount != 0) {
                    $rows[] = [$group, $labels[$item], $amount, null, 'บาท'];
                }
            }
        }
        foreach ($this->overview['held'] as $held) {
            $rows[] = ['เงินที่ถือแทนคนอื่น ณ ตอนนี้', $held['label'], $held['amount'], null, 'บาท'];
        }

        return $rows;
    }

    /** @return array<int, array<int, string|float>> */
    private function timeline(): array
    {
        $chart = $this->overview['chart'];
        $rows = [['เวลา', 'ยอดขาย (บาท)', 'รายได้ไทยพร้อม (บาท)', 'ออเดอร์ที่จ่ายแล้ว']];
        foreach ($chart['labels'] as $i => $label) {
            $rows[] = [$label, $chart['sales']['now'][$i] ?? 0, $chart['income']['now'][$i] ?? 0, $chart['orders']['now'][$i] ?? 0];
        }

        return $rows;
    }

    private function sheet(string $title, array $rows): object
    {
        return new class($title, $rows) implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
        {
            public function __construct(private readonly string $name, private readonly array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function title(): string
            {
                return $this->name;
            }

            public function styles(Worksheet $sheet): array
            {
                $sheet->freezePane('A2');

                return [1 => ['font' => ['bold' => true]]];
            }
        };
    }
}
