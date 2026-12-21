<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * 🏦 ค่าตั้งโอนเงินถอนผ่าน API ธนาคาร (แถวเดียว)
 *
 * คีย์/ความลับเข้ารหัสด้วย cast encrypted (APP_KEY) — ห้ามส่งออกไปหน้าเว็บ (hidden)
 *
 * @property bool $is_enabled
 * @property bool $auto_payout_on_approve
 * @property string|null $max_auto_amount
 * @property string $environment sandbox | production
 * @property string|null $api_key
 * @property string|null $api_secret
 * @property string|null $corporate_id
 * @property string|null $payer_account_no
 * @property string $payer_bank_code
 */
class BankPayoutSetting extends Model
{
    protected $table = 'bank_payout_settings';

    public const ENV_SANDBOX = 'sandbox';

    public const ENV_PRODUCTION = 'production';

    protected $fillable = [
        'provider',
        'is_enabled',
        'auto_payout_on_approve',
        'max_auto_amount',
        'environment',
        'base_url',
        'api_key',
        'api_secret',
        'corporate_id',
        'payer_account_no',
        'payer_bank_code',
        'payer_tax_id',
        'cert_path',
        'key_path',
        'cert_password',
        'last_test_at',
        'last_test_ok',
        'last_test_message',
        'updated_by',
    ];

    protected $hidden = [
        'api_key',
        'api_secret',
        'cert_password',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'auto_payout_on_approve' => 'boolean',
        'max_auto_amount' => 'decimal:2',
        'api_key' => 'encrypted',
        'api_secret' => 'encrypted',
        'cert_password' => 'encrypted',
        'last_test_at' => 'datetime',
        'last_test_ok' => 'boolean',
    ];

    /**
     * แถวค่าตั้งปัจจุบัน (ยังไม่มี = สร้างแถวว่างแบบปิดไว้)
     */
    public static function current(): self
    {
        if (! Schema::hasTable('bank_payout_settings')) {
            return new self(['is_enabled' => false, 'environment' => self::ENV_SANDBOX, 'payer_bank_code' => '014']);
        }

        return self::query()->orderBy('id')->first()
            ?? self::create(['provider' => 'scb', 'is_enabled' => false, 'environment' => self::ENV_SANDBOX, 'payer_bank_code' => '014']);
    }

    public function isSandbox(): bool
    {
        return $this->environment !== self::ENV_PRODUCTION;
    }

    /**
     * กรอกข้อมูลจำเป็นครบหรือยัง (ไม่สนสวิตช์เปิด/ปิด)
     *
     * @return list<string> รายการที่ยังขาด (ภาษาไทย) — ว่าง = ครบ
     */
    public function missingFields(): array
    {
        $missing = [];
        if (trim((string) $this->api_key) === '') {
            $missing[] = 'API Key';
        }
        if (trim((string) $this->api_secret) === '') {
            $missing[] = 'API Secret';
        }
        if (trim((string) $this->corporate_id) === '') {
            $missing[] = 'Corporate ID';
        }
        if (! preg_match('/^\d{10}$/', (string) $this->payer_account_no)) {
            $missing[] = 'เลขบัญชีบริษัทที่ใช้จ่ายเงิน (10 หลัก)';
        }
        if (! $this->isSandbox() && (trim((string) $this->cert_path) === '' || trim((string) $this->key_path) === '')) {
            $missing[] = 'ใบรับรอง SSL + กุญแจ (production บังคับ)';
        }

        return $missing;
    }

    /**
     * เปิดใช้ + ข้อมูลครบ = พร้อมสั่งโอน
     */
    public function isReady(): bool
    {
        return (bool) $this->is_enabled && $this->missingFields() === [];
    }

    /**
     * ยอดนี้โอนอัตโนมัติหลังอนุมัติได้หรือไม่
     */
    public function allowsAutoPayout(float $amount): bool
    {
        if (! $this->isReady() || ! $this->auto_payout_on_approve) {
            return false;
        }

        return $this->max_auto_amount === null || $amount <= (float) $this->max_auto_amount;
    }
}
