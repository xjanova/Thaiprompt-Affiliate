<?php

namespace App\Support\Analytics;

/** ตัวเลขหนึ่งตัวพร้อมค่าของช่วงก่อน ในรูปที่ <x-analytics.kpi> ใช้ */
final class Metric
{
    /**
     * @param  string  $format  baht | count | percent
     * @return array{label: string, value: float|int|null, previous: float|int|null, format: string, up_is_good: bool, note: string|null, change: float|null}
     */
    public static function make(string $label, float|int|null $value, float|int|null $previous, string $format, bool $upIsGood = true, ?string $note = null): array
    {
        return [
            'label' => $label, 'value' => $value, 'previous' => $previous, 'format' => $format, 'up_is_good' => $upIsGood, 'note' => $note,
            'change' => $value === null || $previous === null ? null : Period::change((float) $value, (float) $previous),
        ];
    }
}
