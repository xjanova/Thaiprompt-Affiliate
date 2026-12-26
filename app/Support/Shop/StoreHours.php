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

    /**
     * ช่วงเปิดปัจจุบันเริ่มเมื่อไร (null = ไม่ได้ตั้งเวลา หรือตอนนี้อยู่นอกเวลาเปิด)
     *
     * ใช้นับเวลาเตือนร้านใหม่หลังร้านเปิดตามตารางอีกครั้ง — ช่วงที่ต่อเนื่องข้ามเที่ยงคืน (23:59 → 00:00) นับเป็นช่วงเดียวกัน
     */
    public static function openSince(?array $hours, ?CarbonInterface $at = null): ?Carbon
    {
        $hours = self::normalize($hours);
        if ($hours === null) {
            return null;
        }

        $now = Carbon::instance($at ?? now())->setTimezone(self::TZ);
        if (! self::isOpenAt($hours, $now)) {
            return null;
        }

        $minute = (int) $now->format('H') * 60 + (int) $now->format('i');
        $day = $now->copy()->startOfDay();
        $today = $hours[self::DAYS[$day->dayOfWeekIso - 1]];

        // เปิดอยู่จากช่วงของวันนี้ หรือช่วงข้ามเที่ยงคืนของเมื่อวาน
        $fromToday = $today['open'] && $minute >= self::minutes($today['from'])
            && (self::minutes($today['to']) < self::minutes($today['from'])
                || $minute < self::minutes($today['to'])
                || self::minutes($today['to']) === 1439);

        if (! $fromToday) {
            $day->subDay();
        }

        $start = $day->copy()->addMinutes(self::minutes($hours[self::DAYS[$day->dayOfWeekIso - 1]]['from']));

        // เปิดต่อเนื่องจากวันก่อน (วันก่อนปิด 23:59 หรือข้ามเที่ยงคืนพอดี) → ไล่ย้อนหาจุดเริ่มจริง ไม่เกิน 7 วัน
        for ($i = 0; $i < 7 && $start->format('H:i') === '00:00'; $i++) {
            $previous = $hours[self::DAYS[$start->copy()->subDay()->dayOfWeekIso - 1]];
            if (! $previous['open'] || ! in_array($previous['to'], ['23:59', '00:00'], true)) {
                break;
            }
            $start = $start->copy()->subDay()->addMinutes(self::minutes($previous['from']));
        }

        return $start;
    }

    /**
     * ในช่วง $from ถึง $to ร้านเปิดตามตารางรวมกี่นาที (กติกาเดียวกับ isOpenAt · null = เปิดตลอด) หักช่วงที่ร้านพักออก
     *
     * @param  array<int, int>  $pauses  ช่วงที่ร้านพัก: เวลาเริ่ม => เวลากลับมาเปิด (unix)
     */
    public static function openMinutesBetween(?array $hours, CarbonInterface $from, CarbonInterface $to, array $pauses = []): int
    {
        [$start, $end] = [$from->getTimestamp(), $to->getTimestamp()];
        if ($end <= $start) {
            return 0;
        }

        $hours = self::normalize($hours);
        $windows = $hours === null ? [[$start, $end]] : [];

        // เริ่มจากเมื่อวาน: ช่วงข้ามเที่ยงคืนของวันก่อนหน้ายังเปิดอยู่ได้
        for ($day = Carbon::instance($from)->setTimezone(self::TZ)->startOfDay()->subDay(); $hours !== null && $day->getTimestamp() < $end; $day->addDay()) {
            $today = $hours[self::DAYS[$day->dayOfWeekIso - 1]];
            if (! $today['open']) {
                continue;
            }

            [$opens, $closes] = [self::minutes($today['from']), self::minutes($today['to'])];
            // 23:59 = เปิดถึงเที่ยงคืน · ปิดก่อนเวลาเปิด = ข้ามไปวันถัดไป
            $closes = $closes === 1439 ? 1440 : ($closes < $opens ? $closes + 1440 : $closes);
            $windows[] = [$day->getTimestamp() + $opens * 60, $day->getTimestamp() + $closes * 60];
        }

        ksort($pauses);
        $seconds = 0;
        $counted = $start;
        foreach ($windows as [$opensAt, $closesAt]) {
            // ช่วงของสองวันอาจทับกัน (ข้ามเที่ยงคืนชนเวลาเปิดของวันใหม่) → นับต่อจากที่นับไปแล้ว
            $cursor = max($opensAt, $counted);
            $closesAt = min($closesAt, $end);
            foreach ($pauses as $pausedAt => $resumedAt) {
                if ($resumedAt <= $cursor || $pausedAt >= $closesAt) {
                    continue;
                }
                $seconds += max(0, $pausedAt - $cursor);
                $cursor = $resumedAt;
            }
            $seconds += max(0, $closesAt - $cursor);
            $counted = max($counted, $closesAt);
        }

        return intdiv($seconds, 60);
    }

    /**
     * เงื่อนไข SQL ของ "อยู่ในเวลาเปิด" (กติกาเดียวกับ isOpenAt) สำหรับกรอง/เรียงในฐานข้อมูล
     *
     * ไม่มีค่าจากผู้ใช้ในข้อความ SQL: ชื่อคอลัมน์มาจากโค้ด วัน/เวลามาจากนาฬิกาเซิร์ฟเวอร์ (เวลาไทย)
     * ข้อมูลในคอลัมน์ต้องผ่าน normalize() ก่อนบันทึก (null = เปิดตลอด)
     */
    public static function openNowSql(string $column, ?CarbonInterface $at = null): string
    {
        $now = Carbon::instance($at ?? now())->setTimezone(self::TZ);
        $time = $now->format('H:i');
        $today = self::DAYS[$now->dayOfWeekIso - 1];
        $yesterday = self::DAYS[($now->dayOfWeekIso + 5) % 7];

        $value = fn (string $day, string $key): string => "JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.{$day}.{$key}'))";

        $todayRange = "({$value($today, 'open')} = 'true' AND {$value($today, 'from')} <= '{$time}'"
            ." AND ({$value($today, 'to')} < {$value($today, 'from')} OR {$value($today, 'to')} > '{$time}' OR {$value($today, 'to')} = '23:59'))";
        $overnight = "({$value($yesterday, 'open')} = 'true' AND {$value($yesterday, 'to')} < {$value($yesterday, 'from')}"
            ." AND {$value($yesterday, 'to')} > '{$time}')";

        return "({$column} IS NULL OR {$todayRange} OR {$overnight})";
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
