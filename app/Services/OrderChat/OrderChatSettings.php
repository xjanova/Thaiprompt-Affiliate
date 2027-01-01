<?php

namespace App\Services\OrderChat;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * สวิตช์แอดมินของแชท/โทรออเดอร์ (ตาราง settings คีย์ order_chat.*) — ค่าเริ่มต้นอยู่ที่ config/order_chat.php
 *
 * จำค่าไว้ 60 วินาที (หน้าแชทดึงทุก 3 วินาที — ไม่อ่าน settings ทุกครั้ง) · บันทึกผ่าน save() ล้างค่าที่จำไว้ทันที
 *
 * ค่าที่จำในหน่วยความจำเป็น static + อายุสั้น (MEMO_SECONDS) — controller ถูกเก็บไว้บน Route ข้ามคำขอได้
 * (เทสต์ / queue worker / Octane) อินสแตนซ์เก่าจึงต้องไม่ถือค่าเก่าไว้ตลอด และ save()/forget() ของอินสแตนซ์ใดก็ล้างให้ทุกตัว
 */
class OrderChatSettings
{
    private const CACHE_KEY = 'order_chat:settings:v3';

    /** คีย์ → [ชนิด, ค่าต่ำสุด, ค่าสูงสุด] */
    public const KEYS = [
        'enabled' => ['boolean', null, null],
        'calls_enabled' => ['boolean', null, null],
        'shop_calls_enabled' => ['boolean', null, null],
        'media_retention_days' => ['integer', 1, 365],
        'max_call_minutes' => ['integer', 1, 120],
        'read_only_after_hours' => ['integer', 1, 168],
        'call_recording_enabled' => ['boolean', null, null],
        'call_recording_days' => ['integer', 1, 7],
    ];

    private const MEMO_SECONDS = 5;

    /** @var array<string, mixed>|null */
    private static ?array $memo = null;

    private static float $memoAt = 0.0;

    /**
     * ค่าทั้งหมด (ค่าเริ่มต้น + ที่แอดมินตั้ง)
     *
     * @return array{enabled: bool, calls_enabled: bool, shop_calls_enabled: bool, media_retention_days: int, max_call_minutes: int, read_only_after_hours: int, call_recording_enabled: bool, call_recording_days: int}
     */
    public function all(): array
    {
        if (self::$memo !== null && (microtime(true) - self::$memoAt) < self::MEMO_SECONDS) {
            return self::$memo;
        }

        $load = function (): array {
            $out = [];
            foreach (self::KEYS as $key => [$type, $min, $max]) {
                $default = config("order_chat.defaults.{$key}");
                try {
                    $value = Setting::get("order_chat.{$key}", $default);
                } catch (\Throwable) {
                    $value = $default; // ตาราง settings ใช้ไม่ได้ = ใช้ค่าเริ่มต้น
                }
                $out[$key] = $this->cast($value, $type, $min, $max, $default);
            }

            return $out;
        };

        try {
            self::$memo = Cache::remember(self::CACHE_KEY, 60, $load);
        } catch (\Throwable) {
            self::$memo = $load();
        }
        self::$memoAt = microtime(true);

        return self::$memo;
    }

    public function enabled(): bool
    {
        return (bool) $this->all()['enabled'];
    }

    public function callsEnabled(): bool
    {
        return $this->enabled() && (bool) $this->all()['calls_enabled'];
    }

    /** ลูกค้าโทรสอบถามร้านได้โดยยังไม่มีออเดอร์ (ต้องเปิดระบบโทรด้วย) */
    public function shopCallsEnabled(): bool
    {
        return $this->callsEnabled() && (bool) $this->all()['shop_calls_enabled'];
    }

    public function mediaRetentionDays(): int
    {
        return (int) $this->all()['media_retention_days'];
    }

    public function maxCallMinutes(): int
    {
        return (int) $this->all()['max_call_minutes'];
    }

    public function readOnlyAfterHours(): int
    {
        return (int) $this->all()['read_only_after_hours'];
    }

    /** แอดมินเปิดบันทึกเสียงสายไว้ (จะอัดจริงไหมดู CallRecordingService::enabled — ต้องมี R2 ด้วย) */
    public function callRecordingEnabled(): bool
    {
        return (bool) $this->all()['call_recording_enabled'];
    }

    public function callRecordingDays(): int
    {
        return (int) $this->all()['call_recording_days'];
    }

    /**
     * บันทึกค่าจากหน้าแอดมิน (ค่าที่ไม่รู้จักถูกตัดทิ้ง · ตัวเลขถูกบีบเข้าช่วง)
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach (self::KEYS as $key => [$type, $min, $max]) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $value = $this->cast($values[$key], $type, $min, $max, config("order_chat.defaults.{$key}"));
            Setting::set("order_chat.{$key}", $type === 'boolean' ? ($value ? '1' : '0') : (string) $value, $type, 'order_chat');
        }

        $this->forget();
    }

    public function forget(): void
    {
        self::$memo = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // cache ล่ม — ค่าใหม่จะมีผลภายใน 60 วินาที
        }
    }

    private function cast(mixed $value, string $type, ?int $min, ?int $max, mixed $default): bool|int
    {
        if ($type === 'boolean') {
            $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $bool ?? (bool) $default;
        }

        $int = is_numeric($value) ? (int) $value : (int) $default;

        return max((int) $min, min((int) $max, $int));
    }
}
