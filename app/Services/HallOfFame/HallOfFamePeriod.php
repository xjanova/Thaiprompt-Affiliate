<?php

namespace App\Services\HallOfFame;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * ช่วงเวลาของทำเนียบ: ตลอดกาล / ปี / เดือน / วัน (เวลาไทย) และเลื่อนไปช่วงก่อนหน้า-ถัดไปได้
 *
 * ลิงก์: ?period=year&at=2026 · ?period=month&at=2026-12 · ?period=day&at=2026-12-27 (ไม่ใส่ at = ช่วงปัจจุบัน)
 */
final class HallOfFamePeriod
{
    public const ALL = 'all';

    /** ชื่อปุ่ม เรียงตามที่แสดง */
    public const TYPES = [self::ALL => 'ตลอดกาล', 'year' => 'รายปี', 'month' => 'รายเดือน', 'day' => 'รายวัน'];

    private const FORMATS = ['year' => 'Y', 'month' => 'Y-m', 'day' => 'Y-m-d'];

    /** ก่อนวันนี้ยังไม่มีระบบ จึงย้อนไปไกลกว่านี้ไม่ได้ */
    private const FIRST_DAY = '2025-01-01';

    private function __construct(
        public readonly string $type,
        public readonly ?CarbonImmutable $start = null,
        public readonly ?CarbonImmutable $end = null,
    ) {}

    public static function all(): self
    {
        return new self(self::ALL);
    }

    /**
     * สร้างจากค่าในลิงก์ — ค่าที่อ่านไม่ออกหรืออยู่ในอนาคต = ช่วงปัจจุบัน
     */
    public static function make(mixed $type, mixed $at = null): self
    {
        if (! is_string($type) || ! isset(self::FORMATS[$type])) {
            return self::all();
        }

        $now = CarbonImmutable::now();
        $day = $now;
        $format = self::FORMATS[$type];
        if (is_string($at) && CarbonImmutable::hasFormat($at, $format)) {
            // "!" = ส่วนที่ไม่ได้ระบุเริ่มจาก 1 (ไม่งั้นวันที่ 31 + เดือนที่มี 30 วัน จะล้นไปเดือนถัดไป)
            $asked = CarbonImmutable::createFromFormat('!'.$format, $at);
            $day = $asked->format($format) === $at && $asked->lte($now) ? $asked->max(self::FIRST_DAY) : $now;
        }

        return new self($type, $day->startOf($type), $day->startOf($type)->add($type, 1));
    }

    public function isAll(): bool
    {
        return $this->type === self::ALL;
    }

    public function isCurrent(): bool
    {
        return $this->isAll() || $this->end->isFuture();
    }

    /**
     * ค่า at ของช่วงนี้ (ใช้ในลิงก์และคีย์แคช)
     */
    public function at(): string
    {
        return $this->isAll() ? '' : $this->start->format(self::FORMATS[$this->type]);
    }

    public function label(): string
    {
        if ($this->isAll()) {
            return self::TYPES[self::ALL];
        }
        $year = $this->start->year + 543;

        return match ($this->type) {
            'year' => 'ปี '.$year,
            'month' => $this->start->locale('th')->translatedFormat('F').' '.$year,
            'day' => $this->start->locale('th')->translatedFormat('j F').' '.$year,
        };
    }

    public function previous(): ?self
    {
        return $this->isAll() || $this->start->lte(self::FIRST_DAY)
            ? null
            : self::make($this->type, $this->start->sub($this->type, 1)->format(self::FORMATS[$this->type]));
    }

    public function next(): ?self
    {
        return $this->isCurrent() ? null : self::make($this->type, $this->end->format(self::FORMATS[$this->type]));
    }

    /**
     * @return array<string, string> พารามิเตอร์ของลิงก์ (ช่วงปัจจุบันไม่ใส่ at ลิงก์ที่บันทึกไว้จะได้ตามวันเสมอ)
     */
    public function query(): array
    {
        return $this->isAll() ? [] : array_filter(['period' => $this->type, 'at' => $this->isCurrent() ? null : $this->at()]);
    }

    /**
     * กรองแถวให้เหลือเฉพาะที่เกิดในช่วงนี้
     */
    public function apply(Builder $query, string $column): Builder
    {
        return $this->isAll() ? $query : $query->where($column, '>=', $this->start)->where($column, '<', $this->end);
    }
}
