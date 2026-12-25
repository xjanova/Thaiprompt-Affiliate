<?php

namespace App\Services;

/**
 * จัดรายงานเขตลงกระดาษ A4 (เจ้าของสั่ง 2026-12-25: "ปริ๊นออกมาดูได้สวยงามแต่ละจังหวัด … แบบไม่เปลืองกระดาษ")
 *
 * แบ่งหน้าเองตั้งแต่เซิร์ฟเวอร์ ไม่ปล่อยให้เบราว์เซอร์ตัดหน้า → รู้จำนวนแผ่นก่อนพิมพ์ และพิมพ์ออกมาเหมือนกันทุกเครื่อง
 *
 *   save     หลายจังหวัดต่อแผ่น แบ่งหลายคอลัมน์ เขตว่างมีแค่ชื่อจึงวางบรรทัดละ 2 เขต (ประหยัดสุด)
 *   province จังหวัดละแผ่น ตารางเต็มความกว้าง รายละเอียดครบ
 *   summary  สรุปทุกจังหวัดในแผ่นเดียว
 */
class ZoneReportPaper
{
    public const LAYOUTS = [
        'save' => ['หลายจังหวัดต่อแผ่น', 'ประหยัดกระดาษที่สุด'],
        'province' => ['จังหวัดละแผ่น', 'รายละเอียดครบ แจกแยกจังหวัดได้'],
        'summary' => ['สรุปทุกจังหวัด', 'จำนวนจองและว่างของแต่ละจังหวัด'],
    ];

    /** จำนวนบรรทัดต่อคอลัมน์ของแบบประหยัด (บรรทัดละ 4.4 มม. ในพื้นที่ 255 มม.) */
    public const LINES = 57;

    /** ความสูงพื้นที่ตาราง (มม.) ของแบบจังหวัดละแผ่น และความสูงบรรทัดต่ำสุด/สูงสุด */
    private const AREA_MM = 246.0;

    private const ROW_MIN_MM = 4.7;

    private const ROW_MAX_MM = 7.0;

    /** หัวจังหวัดใช้ 2 บรรทัด (เว้นช่อง + ชื่อ) และต้องมีแถวตามหลังอย่างน้อยเท่านี้ ไม่ทิ้งหัวไว้ท้ายคอลัมน์ */
    private const HEAD_LINES = 2;

    private const KEEP_ROWS = 3;

    /**
     * แบบประหยัด: เรียงจังหวัดต่อกันลงทีละคอลัมน์ · หนึ่งบรรทัด = เขตที่จองแล้ว 1 เขต หรือเขตว่าง 1–2 เขต
     *
     * @param  array<int, array<string, mixed>>  $provinces  จาก ZoneReportService::provinces
     * @return array<int, array<int, array<int, array{province: array<string, mixed>, lines: array<int, array<int, array<string, mixed>>>, continued: bool}>>> หน้า → คอลัมน์ → กลุ่มจังหวัด
     */
    public function save(array $provinces, int $columns): array
    {
        $cols = [];
        $col = [];
        $left = self::LINES;
        $next = function () use (&$cols, &$col, &$left) {
            if ($col !== []) {
                $cols[] = $col;
            }
            $col = [];
            $left = self::LINES;
        };

        foreach ($provinces as $province) {
            $lines = $this->lines($province['rows'], $columns);
            $continued = false;
            while ($lines !== []) {
                // หัวจังหวัดบนสุดของคอลัมน์ไม่ต้องเว้นช่องก่อนหน้า
                $head = $col === [] ? 1 : self::HEAD_LINES;
                if ($left < $head + min(self::KEEP_ROWS, count($lines))) {
                    $next();

                    continue;
                }
                $take = min($left - $head, count($lines));
                // เหลือไปคอลัมน์หน้าแค่แถวสองแถว → แบ่งไปให้ครบ ไม่ให้มีเศษ
                $rest = count($lines) - $take;
                if ($rest > 0 && $rest < self::KEEP_ROWS && $take - (self::KEEP_ROWS - $rest) >= self::KEEP_ROWS) {
                    $take -= self::KEEP_ROWS - $rest;
                }
                $col[] = ['province' => $province, 'lines' => array_splice($lines, 0, $take), 'continued' => $continued];
                $left -= $head + $take;
                $continued = true;
                if ($lines !== []) {
                    $next();
                }
            }
        }
        $next();

        return array_chunk($cols, max(1, $columns));
    }

    /**
     * แบ่งเขตของจังหวัดเป็นบรรทัด: เขตที่จองแล้วขึ้นก่อน แล้วตามด้วยเขตว่าง
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function lines(array $rows, int $columns): array
    {
        $free = array_values(array_filter($rows, fn (array $r) => $r['status'] === ZoneReportService::FREE));
        $taken = array_values(array_filter($rows, fn (array $r) => $r['status'] !== ZoneReportService::FREE));

        return array_merge(array_map(fn (array $r) => [$r], $taken), array_chunk($free, $columns === 2 ? 2 : 1));
    }

    /**
     * แบบจังหวัดละแผ่น: ขยายบรรทัดให้พอดีหน้า จังหวัดใหญ่มากจึงขึ้นแผ่นที่สอง
     *
     * @param  array<int, array<string, mixed>>  $provinces
     * @return array<int, array{province: array<string, mixed>, rows: array<int, array<string, mixed>>, start: int, row_mm: float, part: int, parts: int}>
     */
    public function province(array $provinces): array
    {
        $max = (int) floor(self::AREA_MM / self::ROW_MIN_MM) - 1;
        $sheets = [];
        foreach ($provinces as $province) {
            $parts = (int) max(1, ceil(count($province['rows']) / $max));
            $each = (int) ceil(count($province['rows']) / $parts);
            foreach (array_chunk($province['rows'], max(1, $each)) as $i => $rows) {
                $sheets[] = [
                    'province' => $province,
                    'rows' => $rows,
                    'start' => $i * $each + 1,
                    'row_mm' => round(min(self::ROW_MAX_MM, max(self::ROW_MIN_MM, self::AREA_MM / ($each + 1))), 2),
                    'part' => $i + 1,
                    'parts' => $parts,
                ];
            }
        }

        return $sheets;
    }

    /**
     * จำนวนแผ่นของแต่ละแบบ
     *
     * @param  array<int, array<string, mixed>>  $provinces
     * @return array{save: int, province: int, summary: int}
     */
    public function counts(array $provinces, int $columns): array
    {
        return [
            'save' => count($this->save($provinces, $columns)),
            'province' => count($this->province($provinces)),
            'summary' => $provinces === [] ? 0 : 1,
        ];
    }

    /**
     * ดูเฉพาะเขตว่าง = มีแค่ชื่ออำเภอ จึงใส่ได้ 4 คอลัมน์ · นอกนั้น 2 คอลัมน์
     */
    public static function columns(?string $status): int
    {
        return $status === ZoneReportService::FREE ? 4 : 2;
    }
}
