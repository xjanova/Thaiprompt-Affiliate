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
 * @property string|null $max_auto_amount เพดานโอนอัตโนมัติต่อรายการ (ว่าง = ไม่โอนอัตโนมัติ)
 * @property string|null $max_auto_daily_amount เพดานโอนอัตโนมัติรวมต่อวัน (ว่าง = ไม่โอนอัตโนมัติ)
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
        'max_auto_daily_amount',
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
        'max_auto_daily_amount' => 'decimal:2',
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
     * เปิดโอนอัตโนมัติด้วยเงินจริงไว้หรือไม่ (ยังไม่ดูเพดาน)
     */
    public function wantsAutoPayout(): bool
    {
        return $this->isReady() && $this->auto_payout_on_approve && ! $this->isSandbox();
    }

    /**
     * ยอดนี้โอนอัตโนมัติหลังอนุมัติได้หรือไม่
     */
    public function allowsAutoPayout(float $amount): bool
    {
        return $this->autoPayoutBlockReason($amount) === null;
    }

    /**
     * เหตุผลที่โอนยอดนี้อัตโนมัติไม่ได้ (null = โอนได้)
     *
     * 🐛 แก้ 2026-12-22: เดิมเพดานว่าง = ไม่จำกัด และไม่มียอดรวมต่อวัน — ช่องโหว่จุดเดียวอาจดูดเงินบริษัทหมดบัญชี
     *    ตอนนี้ต้องตั้งเพดานครบสองชั้น (ต่อรายการ + รวมต่อวัน) และผ่านปุ่มทดสอบเชื่อมต่อก่อน ไม่งั้นรอแอดมินกดเอง
     */
    public function autoPayoutBlockReason(float $amount): ?string
    {
        if (! $this->isReady() || ! $this->auto_payout_on_approve) {
            return 'ยังไม่ได้เปิดโอนอัตโนมัติ';
        }
        if ($this->isSandbox()) {
            return 'โหมดทดสอบ (Sandbox) ไม่โอนอัตโนมัติ';
        }
        if (! $this->last_test_ok) {
            return 'ยังไม่ผ่านการทดสอบเชื่อมต่อ SCB';
        }

        $perItem = (float) $this->max_auto_amount;
        $perDay = (float) $this->max_auto_daily_amount;
        if ($perItem <= 0 || $perDay <= 0) {
            return 'ยังไม่ได้ตั้งเพดานโอนอัตโนมัติ';
        }
        if (round($amount, 2) > $perItem) {
            return 'ยอดเกินเพดานต่อรายการ ('.number_format($perItem, 2).' บาท)';
        }

        $usedToday = self::autoPaidToday();
        if (round($usedToday + $amount, 2) > $perDay) {
            return 'เกินเพดานรวมต่อวัน ('.number_format($perDay, 2).' บาท · วันนี้โอนอัตโนมัติไปแล้ว '.number_format($usedToday, 2).' บาท)';
        }

        return null;
    }

    /**
     * ยอดที่โอนอัตโนมัติไปแล้ววันนี้ (รวมรายการที่ยังรอผล ไม่รวมที่ล้มแล้ว)
     */
    public static function autoPaidToday(): float
    {
        return round((float) WithdrawalPayout::query()
            ->realMoney()
            ->where('trigger', 'auto')
            ->where('status', '!=', WithdrawalPayout::STATUS_FAILED)
            ->where('created_at', '>=', today())
            ->sum('amount'), 2);
    }
}
