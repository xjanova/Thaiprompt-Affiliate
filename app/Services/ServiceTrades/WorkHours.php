<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * 🕗 เวลาทำงานของผู้รับงาน (service_providers.work_schedule) — ใช้ตัดสินว่าจะส่งงานให้ใคร
 *
 * รูปแบบที่เก็บ: ['days' => ['1' => ['08:00', '18:00'], ...], 'urgent_anytime' => bool]
 * - คีย์วัน 1 = จันทร์ ถึง 7 = อาทิตย์ · ไม่มีคีย์ = วันหยุด
 * - เวลาเลิกน้อยกว่าเวลาเริ่ม = ข้ามคืนไปเลิกวันถัดไป · เท่ากัน = ทั้งวัน (24 ชั่วโมง)
 * - null = ยังไม่เคยตั้ง หรือรับได้ทุกเวลา
 *
 * งาน "ตอนนี้เลย" ดูเวลาปัจจุบัน · งานนัดดูเวลานัด · คิดเป็นเวลาไทยเสมอ
 *
 * คอลัมน์เดิม working_hours_start/end (แอปรุ่นก่อน เวลาเดียวทุกวัน): เคยพิมพ์เวลาเอง = ใช้จริงทุกวัน
 * แต่ 08:00-18:00 เป็นค่าที่ฟอร์มสมัครในแอปเติมให้ คนส่วนใหญ่ไม่ได้เลือกเอง → ไม่ตัดงาน แค่ให้คนอื่นได้ก่อนเมื่ออยู่นอกช่วงนั้น
 */
class WorkHours
{
    public const TIMEZONE = 'Asia/Bangkok';

    public const DAYS = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 7 => 'อาทิตย์'];

    private const SHORT_DAYS = [1 => 'จ.', 2 => 'อ.', 3 => 'พ.', 4 => 'พฤ.', 5 => 'ศ.', 6 => 'ส.', 7 => 'อา.'];

    /** ค่าที่ฟอร์มสมัครของแอปรุ่นก่อนเติมให้เอง และค่าเริ่มต้นเมื่อเปิดตั้งเวลา */
    public const FORM_DEFAULT = ['08:00', '18:00'];

    /** คนที่อยู่นอกเวลาแต่ยังรับได้ → ต่อท้ายคนที่อยู่ในเวลา */
    private const PENALTY_OFF_HOURS = 40.0;

    /**
     * เวลาทำงานที่ผู้รับงานตั้งไว้จริง (null = รับได้ทุกเวลา)
     *
     * @return array{days: array<int, array{0: string, 1: string}>, urgent_anytime: bool}|null
     */
    public function of(ServiceProvider $provider): ?array
    {
        $saved = $provider->work_schedule;
        if (is_array($saved) && ! empty($saved['days'])) {
            $days = [];
            foreach ($saved['days'] as $day => $hours) {
                $days[(int) $day] = [(string) $hours[0], (string) $hours[1]];
            }
            ksort($days);

            return ['days' => $days, 'urgent_anytime' => (bool) ($saved['urgent_anytime'] ?? false)];
        }

        $legacy = $this->legacy($provider);

        return $legacy !== null && $legacy !== self::FORM_DEFAULT ? $this->everyDay($legacy) : null;
    }

    /** มีแต่ค่าที่ฟอร์มเติมให้ (08:00-18:00) ยังไม่ได้ยืนยันเอง */
    public function isUnconfirmed(ServiceProvider $provider): bool
    {
        return $this->of($provider) === null && $this->legacy($provider) === self::FORM_DEFAULT;
    }

    /**
     * ส่งงานนี้ให้คนนี้ได้ไหมตามเวลาทำงาน → คะแนนที่บวกเข้าลำดับ (null = นอกเวลา ไม่ส่ง)
     */
    public function fit(ServiceProvider $provider, ServiceBooking $booking): ?float
    {
        $at = $this->momentOf($booking);
        $schedule = $this->of($provider);

        if ($schedule === null) {
            return $this->isUnconfirmed($provider) && ! $this->covers($this->everyDay(self::FORM_DEFAULT), $at)
                ? -self::PENALTY_OFF_HOURS
                : 0.0;
        }
        if ($this->covers($schedule, $at)) {
            return 0.0;
        }

        return $booking->isUrgentNow() && $schedule['urgent_anytime'] ? -self::PENALTY_OFF_HOURS : null;
    }

    /** เวลาที่งานนี้ต้องมีคนไป */
    public function momentOf(ServiceBooking $booking): CarbonInterface
    {
        return $booking->isUrgentNow() || ! $booking->scheduled_at ? now() : $booking->scheduled_at;
    }

    /** ตอนนี้ (หรือเวลา $at) อยู่ในเวลาทำงานไหม · ไม่ได้ตั้งเวลา = อยู่เสมอ */
    public function onShift(ServiceProvider $provider, ?CarbonInterface $at = null): bool
    {
        $schedule = $this->of($provider);

        return $schedule === null || $this->covers($schedule, $at ?? now());
    }

    public function covers(array $schedule, CarbonInterface $at): bool
    {
        $at = $this->local($at);
        $time = $at->format('H:i');
        $today = $schedule['days'][$at->dayOfWeekIso] ?? null;

        if ($today !== null) {
            [$start, $end] = $today;
            // ข้ามคืน/ทั้งวัน: วันนี้นับถึงเที่ยงคืน ที่เหลือเป็นของกะเมื่อวานในเช้าวันถัดไป
            if ($end > $start ? ($time >= $start && $time < $end) : $time >= $start) {
                return true;
            }
        }

        $yesterday = $schedule['days'][$at->subDay()->dayOfWeekIso] ?? null;

        return $yesterday !== null && $yesterday[1] <= $yesterday[0] && $time < $yesterday[1];
    }

    /** เวลาที่ทำงานครั้งถัดไป นับจาก $from (อยู่ในเวลาแล้ว = $from) */
    public function nextStart(array $schedule, ?CarbonInterface $from = null): ?CarbonImmutable
    {
        $from = $this->local($from ?? now());
        if ($this->covers($schedule, $from)) {
            return $from;
        }
        for ($i = 0; $i <= 7; $i++) {
            $day = $from->addDays($i);
            $hours = $schedule['days'][$day->dayOfWeekIso] ?? null;
            if ($hours !== null && ($start = $day->setTimeFromTimeString($hours[0]))->gt($from)) {
                return $start;
            }
        }

        return null;
    }

    /** "วันนี้ 18:00 น." / "พรุ่งนี้ 08:00 น." / "วันจันทร์ 08:00 น." */
    public function whenText(CarbonInterface $at): string
    {
        $at = $this->local($at);
        $days = (int) round($this->local(now())->startOfDay()->diffInDays($at->startOfDay()));
        $day = match (true) {
            $days === 0 => 'วันนี้',
            $days === 1 => 'พรุ่งนี้',
            $days > 1 && $days < 7 => 'วัน'.self::DAYS[$at->dayOfWeekIso],
            default => 'วัน'.self::DAYS[$at->dayOfWeekIso].'ที่ '.$at->format('d/m'),
        };

        return $day.' '.$at->format('H:i').' น.';
    }

    /** สรุปสั้น ๆ เช่น "จ.-ศ. 08:00-18:00 · ส. 09:00-12:00" (วันติดกันที่เวลาเท่ากันรวมเป็นช่วง) */
    public function summary(?array $schedule): string
    {
        if ($schedule === null) {
            return 'รับงานทุกเวลา';
        }

        $groups = [];
        foreach ($schedule['days'] as $day => $hours) {
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['hours'] === $hours && $groups[$last]['to'] === $day - 1) {
                $groups[$last]['to'] = $day;
            } else {
                $groups[] = ['from' => $day, 'to' => $day, 'hours' => $hours];
            }
        }

        return implode(' · ', array_map(function (array $g) {
            $days = match (true) {
                $g['from'] === 1 && $g['to'] === 7 => 'ทุกวัน',
                $g['from'] === $g['to'] => self::SHORT_DAYS[$g['from']],
                default => self::SHORT_DAYS[$g['from']].'-'.self::SHORT_DAYS[$g['to']],
            };
            [$start, $end] = $g['hours'];

            return $days.' '.match (true) {
                $start === $end && $start === '00:00' => 'ทั้งวัน',
                $start === $end => "ทั้งวัน เริ่ม {$start}",
                default => "{$start}-{$end}",
            };
        }, $groups));
    }

    /**
     * ข้อมูลสำหรับหน้าตั้งเวลา (เว็บและแอปใช้ชุดเดียวกัน)
     *
     * @return array<string, mixed>
     */
    public function present(?ServiceProvider $provider): array
    {
        $schedule = $provider ? $this->of($provider) : null;
        $days = [];
        foreach (array_keys(self::DAYS) as $day) {
            $hours = $schedule['days'][$day] ?? null;
            $days[] = [
                'day' => $day,
                'on' => $schedule === null ? $day <= 6 : $hours !== null,
                'start' => $hours[0] ?? self::FORM_DEFAULT[0],
                'end' => $hours[1] ?? self::FORM_DEFAULT[1],
            ];
        }
        $onShift = $schedule === null || $this->covers($schedule, now());
        $next = $onShift ? null : $this->nextStart($schedule);

        return [
            'mode' => $schedule === null ? 'any' : 'set',
            'days' => $days,
            'urgent_anytime' => (bool) ($schedule['urgent_anytime'] ?? false),
            'confirmed' => ! $provider || ! $this->isUnconfirmed($provider),
            'summary' => $this->summary($schedule),
            'on_shift' => $onShift,
            'next_shift_at' => $next?->toIso8601String(),
            'next_shift_text' => $next ? $this->whenText($next) : null,
        ];
    }

    /**
     * อ่านค่าจากฟอร์ม → คอลัมน์ที่ต้องบันทึก
     *
     * @param  mixed  $input  ['mode' => 'any'|'set', 'days' => [['day' => 1, 'on' => true, 'start' => '08:00', 'end' => '18:00'], ...], 'urgent_anytime' => bool]
     *                        (เว็บส่ง days[1][on]... · แอปแบบแนบรูปส่งทั้งก้อนเป็น JSON)
     * @return array{work_schedule: ?array, working_hours_start: ?string, working_hours_end: ?string}
     *
     * @throws ValidationException
     */
    public function fields(mixed $input): array
    {
        $input = is_string($input) ? json_decode($input, true) : $input;
        $mode = is_array($input) ? ($input['mode'] ?? null) : null;
        if (! in_array($mode, ['any', 'set'], true)) {
            throw ValidationException::withMessages(['work_schedule' => 'กรุณาเลือกเวลาทำงาน']);
        }
        if ($mode === 'any') {
            // ล้างค่าเดิมด้วย ไม่งั้นเวลาที่เคยพิมพ์ในแอปรุ่นเก่าจะกลับมาตัดงาน
            return ['work_schedule' => null, 'working_hours_start' => null, 'working_hours_end' => null];
        }

        $days = [];
        foreach (is_array($input['days'] ?? null) ? $input['days'] : [] as $key => $row) {
            $day = is_array($row) ? (int) ($row['day'] ?? $key) : 0;
            if (! isset(self::DAYS[$day]) || ! filter_var($row['on'] ?? false, FILTER_VALIDATE_BOOL)) {
                continue;
            }
            $start = $this->time($row['start'] ?? null);
            $end = $this->time($row['end'] ?? null);
            if ($start === null || $end === null) {
                throw ValidationException::withMessages(['work_schedule' => 'กรุณาใส่เวลาเริ่มและเวลาเลิกของวัน'.self::DAYS[$day]]);
            }
            $days[$day] = [$start, $end];
        }
        if ($days === []) {
            throw ValidationException::withMessages(['work_schedule' => 'กรุณาเลือกวันทำงานอย่างน้อยหนึ่งวัน']);
        }
        ksort($days);

        return $this->columns($days, filter_var($input['urgent_anytime'] ?? false, FILTER_VALIDATE_BOOL));
    }

    /**
     * แอปรุ่นเก่าส่งเวลาเดียวทุกวัน และส่งค่าเดิมกลับมาทุกครั้งที่บันทึกโปรไฟล์
     * → เปลี่ยนเวลาจริงเท่านั้นจึงแก้ของวันที่ทำงานอยู่ (วันหยุดคงเดิม)
     *
     * @return array<string, mixed>
     */
    public function legacyFields(ServiceProvider $provider, ?string $start, ?string $end): array
    {
        [$start, $end] = [$this->time($start), $this->time($end)];
        $columns = ['working_hours_start' => $start, 'working_hours_end' => $end];
        $saved = is_array($provider->work_schedule) ? $this->of($provider) : null;
        if ($saved === null || $start === null || $end === null || [$start, $end] === $this->legacy($provider)) {
            return $saved === null ? $columns : [];
        }

        return $this->columns(array_map(fn () => [$start, $end], $saved['days']), $saved['urgent_anytime']);
    }

    /** @return array{work_schedule: array, working_hours_start: string, working_hours_end: string} */
    private function columns(array $days, bool $urgentAnytime): array
    {
        $first = $days[array_key_first($days)];

        return [
            'work_schedule' => ['days' => $days, 'urgent_anytime' => $urgentAnytime],
            'working_hours_start' => $first[0],
            'working_hours_end' => $first[1],
        ];
    }

    /** @return array{0: string, 1: string}|null */
    private function legacy(ServiceProvider $provider): ?array
    {
        $start = $this->time($provider->working_hours_start);
        $end = $this->time($provider->working_hours_end);

        return $start !== null && $end !== null ? [$start, $end] : null;
    }

    private function everyDay(array $hours): array
    {
        return ['days' => array_fill_keys(array_keys(self::DAYS), $hours), 'urgent_anytime' => false];
    }

    /** "8:00" / "08:00:00" → "08:00" · ผิดรูปแบบ = null */
    private function time(mixed $raw): ?string
    {
        return is_string($raw) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d{2})?$/', trim($raw), $m)
            ? str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2]
            : null;
    }

    private function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE);
    }
}
