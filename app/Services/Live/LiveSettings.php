<?php

namespace App\Services\Live;

use App\Models\LiveSession;
use App\Models\Setting;
use App\Models\VendorStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * ค่าตั้งของระบบไลฟ์สด (ตาราง settings กลุ่ม live) — แอดมินแก้ได้ที่ /admin/live
 *
 * สวิตช์หลัก: live.enabled (ทั้งระบบ) และ live.restream.enabled (ส่งต่อไปแพลตฟอร์มอื่น)
 * ค่าเริ่มต้นปิดทั้งคู่ จนกว่าแอดมินจะใส่คีย์ Cloudflare Stream แล้วเปิดเอง
 */
class LiveSettings
{
    public const GROUP = 'live';

    public const BILLING_FREE = 'free';

    public const BILLING_PER_MINUTE = 'per_minute';

    public const BILLING_PASS = 'pass';

    public const BILLING_MODES = [self::BILLING_FREE, self::BILLING_PER_MINUTE, self::BILLING_PASS];

    /**
     * ค่าเริ่มต้นของทุกคีย์ (คีย์ => [ค่า, ชนิด])
     *
     * @var array<string, array{0: mixed, 1: string}>
     */
    public const DEFAULTS = [
        'live.enabled' => [false, 'boolean'],
        'live.access_mode' => ['all', 'string'],
        'live.allowed_store_ids' => ['[]', 'json'],
        'live.cf_account_id' => ['', 'string'],
        'live.cf_customer_code' => ['', 'string'],
        'live.max_duration_minutes' => [180, 'integer'],
        'live.recording_keep_days' => [14, 'integer'],
        'live.comment_rate_per_minute' => [20, 'integer'],
        'live.banned_words' => ['', 'string'],
        'live.restream.enabled' => [false, 'boolean'],
        'live.restream.billing_mode' => [self::BILLING_FREE, 'string'],
        'live.restream.rate_per_minute' => [0.5, 'float'],
        'live.restream.pass_price' => [299, 'float'],
        'live.restream.pass_days' => [30, 'integer'],
        'live.restream.max_targets' => [3, 'integer'],
    ];

    /** คีย์ลับ (เข้ารหัสก่อนเก็บ ไม่อยู่ใน DEFAULTS เพราะไม่แสดงค่ากลับ) */
    public const KEY_CF_API_TOKEN = 'live.cf_api_token';

    /**
     * อ่านค่าตั้ง 1 คีย์ (ไม่มีในฐานข้อมูล = ค่าเริ่มต้น)
     */
    public function get(string $key): mixed
    {
        // ⚠️ ไม่จำค่าไว้ในอ็อบเจ็กต์: สวิตช์ปิดระบบต้องมีผลทันทีแม้ในโปรเซสที่อยู่ยาว (worker / controller ที่ถูกใช้ซ้ำ)
        [$default, $type] = self::DEFAULTS[$key] ?? [null, 'string'];

        return Setting::get($key, $type === 'json' ? json_decode((string) $default, true) : $default);
    }

    /**
     * บันทึกค่าตั้ง 1 คีย์
     */
    public function set(string $key, mixed $value): void
    {
        [, $type] = self::DEFAULTS[$key] ?? [null, 'string'];

        $stored = match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => (string) $value,
        };

        Setting::set($key, $stored, $type, self::GROUP);
    }

    /**
     * คงไว้ให้โค้ดเดิมเรียกได้ — ตอนนี้ไม่มีค่าที่จำไว้แล้ว (อ่านฐานข้อมูลทุกครั้ง)
     */
    public function flush(): void
    {
        // ไม่มีอะไรต้องล้าง
    }

    public function enabled(): bool
    {
        return (bool) $this->get('live.enabled');
    }

    /**
     * ไลฟ์ที่เริ่มก่อนเวลานี้ถือว่าเกินเวลาสูงสุดแล้ว (ราคาไลฟ์หยุดเอง แม้งานตามเวลายังไม่ได้จบไลฟ์ให้)
     */
    public function sellingCutoff(): Carbon
    {
        return now()->subMinutes($this->maxDurationMinutes());
    }

    /**
     * ไลฟ์นี้ยัง "ขายราคาไลฟ์ได้" หรือไม่ — เงื่อนไขเดียวที่ตะกร้า ตอนสั่งซื้อ และหน้าแสดงราคาใช้ร่วมกัน:
     * ระบบเปิดอยู่ + กำลังออกอากาศ + ยังไม่เกินเวลาไลฟ์สูงสุด
     */
    public function sessionSelling(LiveSession $session): bool
    {
        return $this->enabled()
            && $session->isLive()
            && $session->started_at !== null
            && $session->started_at->gt($this->sellingCutoff());
    }

    public function restreamEnabled(): bool
    {
        return $this->enabled() && (bool) $this->get('live.restream.enabled');
    }

    /**
     * ร้านนี้ไลฟ์ได้หรือไม่ (โหมด allowlist = เฉพาะร้านที่แอดมินระบุ)
     */
    public function storeAllowed(VendorStore $store): bool
    {
        if ($this->get('live.access_mode') !== 'allowlist') {
            return true;
        }

        $ids = array_map('intval', (array) $this->get('live.allowed_store_ids'));

        return in_array((int) $store->id, $ids, true);
    }

    public function maxDurationMinutes(): int
    {
        return max(10, min(720, (int) $this->get('live.max_duration_minutes')));
    }

    public function recordingKeepDays(): int
    {
        return max(1, min(365, (int) $this->get('live.recording_keep_days')));
    }

    public function commentRatePerMinute(): int
    {
        return max(1, min(120, (int) $this->get('live.comment_rate_per_minute')));
    }

    /**
     * คำต้องห้ามในคอมเมนต์ (แอดมินใส่บรรทัดละคำ หรือคั่นด้วยจุลภาค)
     *
     * @return array<int, string>
     */
    public function bannedWords(): array
    {
        $raw = (string) $this->get('live.banned_words');
        $words = preg_split('/[\r\n,]+/u', $raw) ?: [];

        return array_values(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), $words), fn ($w) => $w !== ''));
    }

    public function restreamBillingMode(): string
    {
        $mode = (string) $this->get('live.restream.billing_mode');

        return in_array($mode, self::BILLING_MODES, true) ? $mode : self::BILLING_FREE;
    }

    public function restreamRatePerMinute(): float
    {
        return round(max(0.0, (float) $this->get('live.restream.rate_per_minute')), 2);
    }

    public function restreamPassPrice(): float
    {
        return round(max(0.0, (float) $this->get('live.restream.pass_price')), 2);
    }

    public function restreamPassDays(): int
    {
        return max(1, min(366, (int) $this->get('live.restream.pass_days')));
    }

    public function restreamMaxTargets(): int
    {
        return max(1, min(10, (int) $this->get('live.restream.max_targets')));
    }

    public function cloudflareAccountId(): string
    {
        return trim((string) $this->get('live.cf_account_id'));
    }

    public function cloudflareCustomerCode(): string
    {
        return trim((string) $this->get('live.cf_customer_code'));
    }

    /**
     * API token ของ Cloudflare Stream (ถอดรหัสจากฐานข้อมูล) — ห้าม log / ห้ามส่งออกหน้าจอ
     */
    public function cloudflareApiToken(): string
    {
        $stored = (string) Setting::get(self::KEY_CF_API_TOKEN, '');
        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * บันทึก API token (เข้ารหัส) — ค่าว่าง = ไม่แก้ของเดิม
     */
    public function setCloudflareApiToken(string $token): void
    {
        $token = trim($token);
        if ($token === '') {
            return;
        }

        Setting::set(self::KEY_CF_API_TOKEN, Crypt::encryptString($token), 'string', self::GROUP);
    }

    public function cloudflareConfigured(): bool
    {
        return $this->cloudflareAccountId() !== '' && $this->cloudflareApiToken() !== '';
    }
}
