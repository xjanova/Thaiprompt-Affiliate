<?php

namespace App\Support\Tax;

/**
 * จำนวนเงินเป็นตัวอักษรไทย
 *
 * @example ThaiBahtText::of(121.50) // หนึ่งร้อยยี่สิบเอ็ดบาทห้าสิบสตางค์
 */
class ThaiBahtText
{
    private const DIGITS = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];

    private const PLACES = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];

    public static function of(float|string $amount): string
    {
        $satang = (int) round((float) $amount * 100);
        $baht = intdiv($satang, 100);
        $rest = $satang % 100;

        if ($satang === 0) {
            return 'ศูนย์บาทถ้วน';
        }

        return ($baht > 0 ? self::number($baht).'บาท' : '')
            .($rest > 0 ? self::number($rest).'สตางค์' : 'ถ้วน');
    }

    private static function number(int $value): string
    {
        // เกินล้าน = อ่านส่วนล้านก่อน แล้วต่อด้วยส่วนที่เหลือ
        if ($value >= 1000000) {
            $rest = $value % 1000000;

            return self::number(intdiv($value, 1000000)).'ล้าน'.($rest === 1 ? 'เอ็ด' : ($rest > 0 ? self::number($rest) : ''));
        }

        $digits = array_reverse(array_map('intval', str_split((string) $value)));
        $text = '';
        foreach ($digits as $place => $digit) {
            if ($digit === 0) {
                continue;
            }
            $word = match (true) {
                $place === 0 && $digit === 1 && count($digits) > 1 => 'เอ็ด',
                $place === 1 && $digit === 1 => '',
                $place === 1 && $digit === 2 => 'ยี่',
                default => self::DIGITS[$digit],
            };
            $text = $word.self::PLACES[$place].$text;
        }

        return $text;
    }
}
