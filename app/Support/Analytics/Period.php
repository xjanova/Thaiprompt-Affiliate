<?php

namespace App\Support\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * ช่วงเวลาของหน้าวิเคราะห์ข้อมูล + ช่วงก่อนหน้าที่ยาวเท่ากันไว้เทียบ (ใช้ร่วมกันทุกหน้า)
 *
 * กติกา:
 *  - ช่วงที่ยังไม่จบ (รวมวันนี้) เทียบกับช่วงก่อนถึง "เวลาเดียวกัน" ไม่เอาครึ่งวันไปเทียบเต็มวัน
 *  - ช่วง N วันนับวันปฏิทินรวมวันนี้ (7 วัน = 7 วัน ไม่ใช่ 8)
 *  - เวลาเป็นเวลาไทยตามค่า app.timezone · ค่าที่พิมพ์มาผิดกลับไปใช้ช่วงเริ่มต้น ไม่ทำให้หน้าพัง
 */
final class Period
{
    public const DEFAULT = '30d';

    /** ตัวเลือกบนหน้าจอ (คีย์ => ข้อความ) */
    public const PRESETS = [
        'today' => 'วันนี้',
        'yesterday' => 'เมื่อวาน',
        '7d' => '7 วัน',
        '30d' => '30 วัน',
        'this_month' => 'เดือนนี้',
        'last_month' => 'เดือนก่อน',
        '90d' => '90 วัน',
        '365d' => '1 ปี',
    ];

    /** ค่าเดิมของหน้ารายงานรวม (ลิงก์ที่คนบันทึกไว้ยังใช้ได้) */
    private const LEGACY = ['week' => '7d', 'month' => '30d', 'quarter' => '90d', 'year' => '365d'];

    /** เลือกช่วงเองได้ยาวสุดกี่วัน */
    public const MAX_DAYS = 731;

    private function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly CarbonImmutable $previousFrom,
        public readonly CarbonImmutable $previousTo,
        public readonly string $unit,
        public readonly string $compareLabel,
    ) {}

    public static function fromRequest(Request $request, string $default = self::DEFAULT): self
    {
        // ลิงก์เดิมบางหน้ามีแค่วันที่เริ่มกับวันที่จบ
        $key = $request->query('period', $request->query('start_date') ? 'custom' : $default);
        $key = is_string($key) ? (self::LEGACY[$key] ?? $key) : $default;

        if ($key === 'custom') {
            $dates = Validator::make($request->query(), [
                'start_date' => 'required|date_format:Y-m-d|after:2019-12-31',
                'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            ]);
            if ($dates->passes()) {
                return self::custom((string) $request->query('start_date'), (string) $request->query('end_date'));
            }
        }

        return self::preset(isset(self::PRESETS[$key]) ? $key : $default);
    }

    public static function preset(string $key): self
    {
        $key = self::LEGACY[$key] ?? $key;
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();

        if (preg_match('/^(\d+)d$/', $key, $m)) {
            $days = (int) $m[1];

            return self::shifted($key, $today->subDays($days - 1), $now, $days, "เทียบ {$days} วันก่อนหน้า");
        }

        return match ($key) {
            'today' => self::shifted($key, $today, $now, 1, 'เทียบเมื่อวานเวลาเดียวกัน'),
            'yesterday' => self::shifted($key, $today->subDay(), $today->subDay()->endOfDay(), 1, 'เทียบวันก่อนหน้า'),
            'this_month' => self::thisMonth($now),
            'last_month' => self::lastMonth($now),
            default => self::preset(self::DEFAULT),
        };
    }

    public static function custom(string $start, string $end): self
    {
        $now = CarbonImmutable::now();
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $start);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $end);
        // วันเริ่มในอนาคตไม่มีข้อมูลให้ดู → ใช้วันนี้
        $from = $from->gt($now) ? $now->startOfDay() : $from;
        $end = $end->gt($now) ? $now->startOfDay() : $end;
        if ($from->diffInDays($end) >= self::MAX_DAYS) {
            $from = $end->subDays(self::MAX_DAYS - 1);
        }
        $days = (int) $from->diffInDays($end) + 1;

        return self::shifted('custom', $from, $end->isToday() ? $now : $end->endOfDay(), $days, "เทียบ {$days} วันก่อนหน้า");
    }

    /** ช่วงก่อนหน้า = เลื่อนทั้งช่วงถอยหลังเท่าความยาว (เวลาสิ้นสุดตรงกัน) */
    private static function shifted(string $key, CarbonImmutable $from, CarbonImmutable $to, int $days, string $label): self
    {
        return new self($key, $from, $to, $from->subDays($days), $to->subDays($days), self::unitFor($days), $label);
    }

    private static function thisMonth(CarbonImmutable $now): self
    {
        $from = $now->startOfMonth();
        $previousFrom = $from->subMonth();
        // วันที่ 31 เทียบเดือนที่มี 30 วัน → หยุดที่สิ้นเดือนก่อน ไม่ล้นกลับมาเดือนนี้
        $previousTo = $previousFrom->addDays($now->day - 1)->setTimeFrom($now)->min($previousFrom->endOfMonth());

        return new self('this_month', $from, $now, $previousFrom, $previousTo, 'day', 'เทียบเดือนก่อนถึงวันเดียวกัน');
    }

    private static function lastMonth(CarbonImmutable $now): self
    {
        $from = $now->startOfMonth()->subMonth();

        return new self('last_month', $from, $from->endOfMonth(), $from->subMonth(), $from->subMonth()->endOfMonth(), 'day', 'เทียบเดือนก่อนหน้านั้น');
    }

    private static function unitFor(int $days): string
    {
        return $days === 1 ? 'hour' : ($days <= 93 ? 'day' : 'month');
    }

    /** ข้อความช่วงวันที่ เช่น "1 ธ.ค. – 30 ธ.ค. 2569" */
    public function rangeText(): string
    {
        return self::text($this->from, $this->to);
    }

    public function previousRangeText(): string
    {
        return self::text($this->previousFrom, $this->previousTo);
    }

    private static function text(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $day = fn (CarbonImmutable $d) => $d->locale('th')->isoFormat('D MMM');
        $year = fn (CarbonImmutable $d) => $d->year + 543;

        return match (true) {
            $from->isSameDay($to) => $day($to).' '.$year($to),
            $from->year === $to->year => $day($from).' – '.$day($to).' '.$year($to),
            default => $day($from).' '.$year($from).' – '.$day($to).' '.$year($to),
        };
    }

    /** นิพจน์ SQL ที่แปลงเวลาเป็นคีย์ของจุดบนกราฟ (คีย์ตรงกับ buckets) */
    public function bucketSql(string $column): string
    {
        return match ($this->unit) {
            'hour' => "DATE_FORMAT({$column}, '%Y-%m-%d %H')",
            'month' => "DATE_FORMAT({$column}, '%Y-%m')",
            default => "DATE_FORMAT({$column}, '%Y-%m-%d')",
        };
    }

    /**
     * จุดบนแกนเวลาครบทุกจุด (วันที่ไม่มียอดต้องเห็นเป็นศูนย์ ไม่ใช่หายไป)
     *
     * @return array<string, string> คีย์ => ข้อความบนแกน
     */
    public function buckets(bool $previous = false): array
    {
        $at = $previous ? $this->previousFrom : $this->from;
        $to = $previous ? $this->previousTo : $this->to;
        $at = $this->unit === 'month' ? $at->startOfMonth() : $at;

        $out = [];
        while ($at->lte($to)) {
            [$key, $label] = match ($this->unit) {
                'hour' => [$at->format('Y-m-d H'), $at->format('H').':00'],
                'month' => [$at->format('Y-m'), $at->locale('th')->isoFormat('MMM').' '.substr((string) ($at->year + 543), -2)],
                default => [$at->format('Y-m-d'), $at->locale('th')->isoFormat('D MMM')],
            };
            $out[$key] = $label;
            $at = match ($this->unit) {
                'hour' => $at->addHour(),
                'month' => $at->addMonth(),
                default => $at->addDay(),
            };
        }

        return $out;
    }

    /** ช่วงนี้ยังไม่จบ (จุดสุดท้ายบนกราฟยังเพิ่มได้) */
    public function isOpen(): bool
    {
        return $this->to->isToday();
    }

    /** พารามิเตอร์ของลิงก์ที่ต้องพาช่วงเวลานี้ไปด้วย (แท็บ ปุ่มส่งออก) @return array<string, string> */
    public function query(): array
    {
        return $this->key === 'custom'
            ? ['period' => 'custom', 'start_date' => $this->from->toDateString(), 'end_date' => $this->to->toDateString()]
            : ['period' => $this->key];
    }

    /** ใช้เป็นส่วนหนึ่งของคีย์แคช — เปลี่ยนเองเมื่อข้ามวัน */
    public function cacheKey(): string
    {
        return $this->key.':'.$this->from->toDateString().':'.$this->to->toDateString();
    }

    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    /** เปอร์เซ็นต์ที่เปลี่ยน · null = ช่วงก่อนไม่มียอดให้เทียบ (ห้ามแสดงเป็น 0% หรือ 100%) */
    public static function change(float $now, float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }
}
