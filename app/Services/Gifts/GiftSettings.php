<?php

namespace App\Services\Gifts;

use App\Models\Setting;

/**
 * ค่าตั้งของระบบทิป/สติ๊กเกอร์ (ตาราง settings กลุ่ม gifts) — แอดมินแก้ได้ที่ /admin/gifts
 *
 * อ่านฐานข้อมูลทุกครั้ง (ไม่จำในอ็อบเจ็กต์) ให้สวิตช์ปิดระบบมีผลทันทีแม้ใน worker ที่อยู่ยาว
 */
class GiftSettings
{
    public const GROUP = 'gifts';

    /** เพดานค่าธรรมเนียม — กันแอดมินตั้งจนผู้รับได้ 0 บาท */
    public const MAX_FEE_PERCENT = 50.0;

    /** ขั้นต่ำของเงินทุกค่าในระบบ (กฎเจ้าของ: ค่าเงินเริ่มที่ ฿10) */
    public const MIN_AMOUNT = 10.0;

    /**
     * คีย์ => [ค่าเริ่มต้น, ชนิด, ป้ายภาษาไทย]
     *
     * @var array<string, array{0: mixed, 1: string, 2: string}>
     */
    public const DEFAULTS = [
        'gifts.enabled' => [true, 'boolean', 'เปิดระบบทิป/สติ๊กเกอร์'],
        'gifts.platform_fee_percent' => [20.0, 'float', 'ค่าธรรมเนียมแพลตฟอร์ม สติ๊กเกอร์/ไลฟ์ (%)'],
        'gifts.tip_fee_percent' => [0.0, 'float', 'ค่าธรรมเนียมทิปเงินเปล่า (%)'],
        'gifts.tip_min' => [10.0, 'float', 'ทิปขั้นต่ำต่อครั้ง (บาท)'],
        'gifts.max_per_send' => [10000.0, 'float', 'เพดานต่อการส่ง 1 ครั้ง (บาท)'],
        'gifts.max_per_day' => [20000.0, 'float', 'เพดานต่อผู้ส่งต่อวัน (บาท)'],
        'gifts.max_quantity' => [99, 'integer', 'จำนวนสติ๊กเกอร์สูงสุดต่อครั้ง'],
        'gifts.tip_window_days' => [7, 'integer', 'ทิปออเดอร์ที่ส่งแล้วได้ภายใน (วัน)'],
        'gifts.rate_per_minute' => [20, 'integer', 'ส่งได้สูงสุดต่อนาทีต่อคน'],
        // 🏅 ของแต่งเกียรติยศ (2026-12-20) — ค่าเริ่มต้น 0% = แพลตฟอร์มเก็บทั้งหมด (ผู้รับได้ "เกียรติ" ไม่ใช่เงิน)
        'gifts.cosmetic_recipient_percent' => [0.0, 'float', 'ส่วนแบ่งให้ผู้รับจากราคาของแต่ง (%)'],
        'gifts.max_badges' => [2, 'integer', 'สวมป้ายข้างชื่อได้พร้อมกันสูงสุด (อัน)'],
        // 🔐 PIN กระเป๋าเงินก่อนส่ง (2026-12-20) — ค่าเริ่มต้น: ทุกการส่งที่มีเงิน (ยอด > 0) ต้องใส่ PIN
        'gifts.pin_required' => [true, 'boolean', 'ต้องใส่ PIN กระเป๋าเงินก่อนส่งของขวัญ'],
        'gifts.pin_min_amount' => [0.0, 'float', 'ต้องใส่ PIN เมื่อยอดเกิน (บาท · 0 = ทุกครั้ง)'],
    ];

    public function get(string $key): mixed
    {
        [$default] = self::DEFAULTS[$key] ?? [null];

        return Setting::get($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        [, $type] = self::DEFAULTS[$key] ?? [null, 'string'];

        $stored = match ($type) {
            'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };

        Setting::set($key, $stored, $type, self::GROUP);
    }

    /**
     * ค่าทั้งหมด (หน้าแอดมิน / ตอบแอป)
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function enabled(): bool
    {
        return (bool) $this->get('gifts.enabled');
    }

    /** % ค่าธรรมเนียมของสติ๊กเกอร์ (รวมของขวัญไลฟ์) จำกัด 0–50 */
    public function stickerFeePercent(): float
    {
        return $this->clampPercent($this->get('gifts.platform_fee_percent'));
    }

    /** % ค่าธรรมเนียมทิปเงินเปล่า (ค่าเริ่มต้น 0 = ไรเดอร์ได้เต็ม) จำกัด 0–50 */
    public function tipFeePercent(): float
    {
        return $this->clampPercent($this->get('gifts.tip_fee_percent'));
    }

    public function tipMin(): float
    {
        return max(self::MIN_AMOUNT, round((float) $this->get('gifts.tip_min'), 2));
    }

    public function maxPerSend(): float
    {
        return max(self::MIN_AMOUNT, round((float) $this->get('gifts.max_per_send'), 2));
    }

    public function maxPerDay(): float
    {
        return max($this->maxPerSend(), round((float) $this->get('gifts.max_per_day'), 2));
    }

    public function maxQuantity(): int
    {
        return max(1, min(999, (int) $this->get('gifts.max_quantity')));
    }

    public function tipWindowDays(): int
    {
        return max(1, min(90, (int) $this->get('gifts.tip_window_days')));
    }

    public function ratePerMinute(): int
    {
        return max(1, min(120, (int) $this->get('gifts.rate_per_minute')));
    }

    /** % ที่ผู้รับได้จากราคาของแต่ง (ที่เหลือเข้าแพลตฟอร์ม) จำกัด 0–100 */
    public function cosmeticRecipientPercent(): float
    {
        return round(max(0.0, min(100.0, (float) $this->get('gifts.cosmetic_recipient_percent'))), 2);
    }

    public function maxBadges(): int
    {
        return max(1, min(5, (int) $this->get('gifts.max_badges')));
    }

    public function pinRequired(): bool
    {
        return (bool) $this->get('gifts.pin_required');
    }

    /** ต้องใส่ PIN เมื่อยอดส่ง "เกิน" ค่านี้ (0 = ทุกการส่ง) */
    public function pinMinAmount(): float
    {
        return max(0.0, round((float) $this->get('gifts.pin_min_amount'), 2));
    }

    /**
     * ยอดนี้ต้องใส่ PIN ไหม
     */
    public function pinNeededFor(float $amount): bool
    {
        return $this->pinRequired() && GiftService::cents($amount) > GiftService::cents($this->pinMinAmount());
    }

    private function clampPercent(mixed $value): float
    {
        return round(max(0.0, min(self::MAX_FEE_PERCENT, (float) $value)), 2);
    }
}
