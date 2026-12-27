<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * การเรียงลำดับของตารางหลังบ้าน — ใช้คู่กับ <x-royal.sort-th> (หัวตาราง) และ <x-royal.sort-select> (มือถือไม่มีหัวตาราง)
 *
 * query เดียว: ?sort=balance = น้อย → มาก · ?sort=-balance = มาก → น้อย
 * คอลัมน์มาจากรายการที่ประกาศไว้เท่านั้น ค่าอื่นจาก URL ถูกทิ้ง (ไม่มีทางหลุดเข้า ORDER BY)
 */
final class TableSort
{
    /** คำบอกทิศตามชนิดข้อมูล [น้อยไปมาก, มากไปน้อย] */
    private const DIRECTION_LABELS = [
        'number' => ['น้อย → มาก', 'มาก → น้อย'],
        'date' => ['เก่า → ใหม่', 'ใหม่ → เก่า'],
        'text' => ['ก → ฮ', 'ฮ → ก'],
    ];

    /**
     * @param  array<string, array{0: string, 1: string, 2: string}>  $columns  คีย์ => [ชื่อที่แสดง, คอลัมน์จริง, number|date|text]
     */
    private function __construct(
        private readonly array $columns,
        public readonly string $key,
        public readonly bool $desc,
    ) {}

    /**
     * @param  array<string, array{0: string, 1: string, 2: string}>  $columns
     * @param  string  $default  รูปเดียวกับ query เช่น '-created'
     */
    public static function from(Request $request, array $columns, string $default): self
    {
        $raw = $request->query('sort');
        if (! is_string($raw) || ! isset($columns[ltrim($raw, '-')])) {
            $raw = $default;
        }

        return new self($columns, ltrim($raw, '-'), str_starts_with($raw, '-'));
    }

    /**
     * ใส่ ORDER BY · $tie = คอลัมน์ไม่ซ้ำ กันแถวสลับหน้าเมื่อค่าเท่ากัน
     */
    public function apply($query, string $tie)
    {
        $direction = $this->desc ? 'desc' : 'asc';

        return $query->orderBy($this->columns[$this->key][1], $direction)->orderBy($tie, $direction);
    }

    public function value(): string
    {
        return ($this->desc ? '-' : '').$this->key;
    }

    /** ค่า sort เมื่อกดหัวคอลัมน์: กดซ้ำ = กลับทิศ · กดครั้งแรก = ตัวเลข/วันที่มากก่อน ข้อความ ก ก่อน */
    public function next(string $key): string
    {
        $desc = $key === $this->key ? ! $this->desc : $this->columns[$key][2] !== 'text';

        return ($desc ? '-' : '').$key;
    }

    /**
     * ตัวเลือกทั้งหมดของช่อง "เรียงตาม"
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [];
        foreach ($this->columns as $key => [$label, , $kind]) {
            [$asc, $desc] = self::DIRECTION_LABELS[$kind];
            $pair = ['-'.$key => "{$label} {$desc}", $key => "{$label} {$asc}"];
            $options += $kind === 'text' ? array_reverse($pair, true) : $pair;
        }

        return $options;
    }
}
