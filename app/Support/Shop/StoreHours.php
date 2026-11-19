<?php

namespace App\Support\Shop;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * เวลาเปิด-ปิดร้าน (vendor_stores.opening_hours)
 *
 * รูปแบบ: {"mon":{"open":true,"from":"08:00","to":"20:00"}, ..., "sun":{"open":false}}
 * - null / ว่าง = เปิดตลอด 24 ชม.
 * - to < from = ข้ามเที่ยงคืน (เช่น 18:00-02:00) → ช่วงหลังเที่ยงคืนนับเป็นของวันก่อนหน้า
 * - เวลาไทย (Asia/Bangkok) เสมอ ไม่ขึ้นกับ timezone ของเซิร์ฟเวอร์
 */
class StoreHours
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const DAY_LABELS = [
        'mon' => 'จันทร์', 'tue' => 'อังคาร', 'wed' => 'พุธ', 'thu' => 'พฤหัสบดี',
        'fri' => 'ศุกร์', 'sat' => 'เสาร์', 'sun' => 'อาทิตย์',
    ];

    private const TZ = 'Asia/Bangkok';

    /**
     * ทำให้ข้อมูลที่รับมาเป็นรูปแบบมาตรฐาน (ทิ้งคีย์แปลก, เวลาผิดรูปแบบ = ปิดวันนั้น)
     *
     * @return array<string, array{open: bool, from: string|null, to: string|null}>|null
     */
    public static function normalize(mixed $hours): ?array
    {
        if (! is_array($hours) || $hours === []) {
            return null;
        }

        $out = [];
        foreach (self::DAYS as $day) {
            $d = $hours[$day] ?? null;
            $open = is_array($d) && filter_var($d['open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $from = is_array($d) ? self::time($d['from'] ?? null) : null;
            $to = is_array($d) ? self::time($d['to'] ?? null) : null;

            if ($open && ($from === null || $to === null || $from === $to)) {
                // เปิดแต่เวลาไม่ครบ/เท่ากัน = เปิดทั้งวัน
                $from = '00:00';
                $to = '23:59';
            }

            $out[$day] = ['open' => $open, 'from' => $open ? $from : null, 'to' => $open ? $to : null];
        }

        return $out;
    }

    /**
     * ร้านเปิดอยู่ตอนนี้ไหม
     */
    public static function isOpenAt(?array $hours, ?CarbonInterface $at = null): bool
    {
        $hours = self::normalize($hours);
        if ($hours === null) {
            return true;
        }

        $now = Carbon::instance($at ?? now())->setTimezone(self::TZ);
        $minute = (int) $now->format('H') * 60 + (int) $now->format('i');
        $today = self::DAYS[$now->dayOfWeekIso - 1];
        $yesterday = self::DAYS[($now->dayOfWeekIso + 5) % 7];

        // ช่วงของวันนี้
        $t = $hours[$today];
        if ($t['open']) {
            [$from, $to] = [self::minutes($t['from']), self::minutes($t['to'])];
            // นาทีที่ปิดร้าน = ปิดแล้ว (ยกเว้น 23:59 = เปิดถึงเที่ยงคืน)
            if ($to > $from && $minute >= $from && ($minute < $to || $to === 1439)) {
                return true;
            }
            if ($to < $from && $minute >= $from) {
                return true;
            }
        }

        // ช่วงข้ามเที่ยงคืนของเมื่อวาน
        $y = $hours[$yesterday];
        if ($y['open']) {
            [$from, $to] = [self::minutes($y['from']), self::minutes($y['to'])];
            if ($to < $from && $minute < $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * ข้อความบอกเวลาเปิดครั้งถัดไป เช่น "เปิดอีกครั้ง พรุ่งนี้ 08:00" (null = ไม่มีวันเปิดเลย)
     */
    public static function nextOpenText(?array $hours, ?CarbonInterface $at = null): ?string
    {
        $hours = self::normalize($hours);
        if ($hours === null) {
            return null;
        }

        $now = Carbon::instance($at ?? now())->setTimezone(self::TZ);
        $minute = (int) $now->format('H') * 60 + (int) $now->format('i');

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $now->copy()->addDays($offset);
            $day = self::DAYS[$date->dayOfWeekIso - 1];
            $h = $hours[$day];
            if (! $h['open']) {
                continue;
            }
            if ($offset === 0 && self::minutes($h['from']) <= $minute) {
                continue;
            }

            $when = match ($offset) {
                0 => 'วันนี้',
                1 => 'พรุ่งนี้',
                default => 'วัน'.self::DAY_LABELS[$day],
            };

            return "เปิดอีกครั้ง {$when} {$h['from']} น.";
        }

        return null;
    }

    private static function time(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value)) {
            return null;
        }

        return $value;
    }

    private static function minutes(?string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', (string) $hhmm) + [0, 0]);

        return $h * 60 + $m;
    }
}
