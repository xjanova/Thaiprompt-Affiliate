<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class WalletSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'group',
        'value',
        'type',
        'label',
        'description',
        'is_active',
        'is_public',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_public' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        // Clear cache when settings are updated
        static::saved(function () {
            Cache::forget('wallet_settings');
        });

        static::deleted(function () {
            Cache::forget('wallet_settings');
        });
    }

    /**
     * Get value with proper type casting
     */
    public function getTypedValue()
    {
        return match ($this->type) {
            'number' => (float) $this->value,
            'percentage' => (float) $this->value,
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($this->value, true),
            default => $this->value,
        };
    }

    /**
     * Get setting value by key
     */
    public static function get(string $key, $default = null)
    {
        $settings = Cache::remember('wallet_settings', 3600, function () {
            return static::where('is_active', true)->get()->keyBy('key');
        });

        $setting = $settings->get($key);

        if (! $setting) {
            return $default;
        }

        return $setting->getTypedValue();
    }

    /**
     * Set setting value by key
     */
    public static function set(string $key, $value): bool
    {
        $setting = static::where('key', $key)->first();

        if (! $setting) {
            return false;
        }

        // Convert value to string for storage
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        } else {
            $value = (string) $value;
        }

        return $setting->update(['value' => $value]);
    }

    /**
     * Get all settings by group
     */
    public static function getByGroup(string $group): array
    {
        return static::where('group', $group)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(function ($setting) {
                return [$setting->key => $setting->getTypedValue()];
            })
            ->toArray();
    }

    /**
     * Get all public settings
     */
    public static function getPublicSettings(): array
    {
        return static::where('is_public', true)
            ->where('is_active', true)
            ->orderBy('group')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('group')
            ->map(function ($settings) {
                return $settings->mapWithKeys(function ($setting) {
                    return [$setting->key => [
                        'value' => $setting->getTypedValue(),
                        'label' => $setting->label,
                        'description' => $setting->description,
                    ]];
                });
            })
            ->toArray();
    }

    /**
     * ค่าธรรมเนียมถอนเงิน (เจ้าของสั่ง 2026-12-25)
     *
     * คิดเฉพาะกระเป๋าส่วนตัว · ยอดต่ำกว่า withdrawal_fee_free_below = ฟรี · กระเป๋าร้านค้า/ไรเดอร์ไม่มีค่าธรรมเนียม
     * ถอนหลายครั้งในรอบเดียวกันนับยอดรวม — ใช้ App\Services\WithdrawalService::roundFee ตอนคิดจริง
     *
     * ภาษีตอนถอนไม่ได้คิดที่นี่ — ขึ้นกับที่มาของเงินในกระเป๋า ใช้ App\Services\Wallet\WithdrawalTaxService
     */
    public static function calculateWithdrawalFee(float $amount, string $walletType = Wallet::TYPE_PERSONAL): float
    {
        if ($walletType !== Wallet::TYPE_PERSONAL || $amount < (float) static::get('withdrawal_fee_free_below', 0)) {
            return 0.0;
        }

        return static::cashFee($amount);
    }

    /**
     * ค่าย้ายเงินเข้ากระเป๋าส่วนตัว = อัตราค่าถอนเงินสด คิดทุกครั้งไม่ว่ายอดเท่าใด ไม่มียอดฟรี (เจ้าของสั่ง 2027-01-02)
     */
    public static function calculateOwnMoveFee(float $amount): float
    {
        return static::cashFee($amount);
    }

    private static function cashFee(float $amount): float
    {
        $feeType = static::get('withdrawal_fee_type', 'percentage');
        $feeAmount = static::get('withdrawal_fee_amount', 0);
        $feeMin = static::get('withdrawal_fee_min', 0);
        $feeMax = static::get('withdrawal_fee_max', 999999);

        if ($feeType === 'percentage') {
            $fee = ($amount * $feeAmount) / 100;
        } else {
            $fee = $feeAmount;
        }

        // Apply min/max limits
        $fee = max($feeMin, min($feeMax, $fee));

        return round($fee, 2);
    }

    /**
     * Calculate transfer fee
     */
    public static function calculateTransferFee(float $amount): float
    {
        // 🐛 (2026-10-29) เดิมคืน transfer_fee_amount ตรง ๆ ไม่ดู fee_type/min/max
        //    แต่หน้า QR คำนวณแบบเต็ม → ตั้งเป็น % เมื่อไหร่ หน้าจอโชว์ค่าหนึ่ง หักจริงอีกค่า
        //    ตอนนี้ทุกจุด (โอนปกติ/QR/หน้าแอดมิน) ใช้สูตรเดียวกันที่นี่
        $feeAmount = (float) static::get('transfer_fee_amount', 0);
        $fee = static::get('transfer_fee_type', 'fixed') === 'percentage'
            ? $amount * $feeAmount / 100
            : $feeAmount;
        $fee = max((float) static::get('transfer_fee_min', 0), min((float) static::get('transfer_fee_max', 999999), $fee));

        return round($fee, 2);
    }

    /**
     * Check if withdrawal requires approval
     */
    public static function withdrawalRequiresApproval(float $amount): bool
    {
        $requiresApproval = static::get('withdrawal_requires_approval', true);

        if (! $requiresApproval) {
            return false;
        }

        $autoApproveThreshold = static::get('auto_approve_threshold', 0);

        if ($autoApproveThreshold > 0 && $amount < $autoApproveThreshold) {
            return false;
        }

        return true;
    }

    /**
     * Validate withdrawal amount
     */
    public static function validateWithdrawalAmount(float $amount): array
    {
        $minAmount = static::get('withdrawal_min_amount', 0);
        $maxAmount = static::get('withdrawal_max_amount', 999999999);

        $errors = [];

        if ($amount < $minAmount) {
            $errors[] = 'ยอดถอนขั้นต่ำคือ '.number_format($minAmount, 2).' บาท';
        }

        if ($amount > $maxAmount) {
            $errors[] = 'ยอดถอนสูงสุดคือ '.number_format($maxAmount, 2).' บาท';
        }

        return $errors;
    }

    /**
     * Validate transfer amount
     */
    public static function validateTransferAmount(float $amount): array
    {
        $minAmount = static::get('transfer_min_amount', 0);

        $errors = [];

        if ($amount < $minAmount) {
            $errors[] = 'ยอดโอนขั้นต่ำคือ '.number_format($minAmount, 2).' บาท';
        }

        return $errors;
    }

    /**
     * เพดานโอนระหว่างกระเป๋ารวมต่อคนต่อวัน (0 = ไม่จำกัด)
     */
    public static function transferDailyLimit(): float
    {
        return max(0.0, round((float) static::get('transfer_daily_limit', 50000), 2));
    }

    /**
     * Validate deposit amount
     */
    public static function validateDepositAmount(float $amount): array
    {
        $minAmount = static::get('deposit_min_amount', 0);

        $errors = [];

        if ($amount < $minAmount) {
            $errors[] = 'ยอดฝากขั้นต่ำคือ '.number_format($minAmount, 2).' บาท';
        }

        return $errors;
    }

    /**
     * Check if payment method is enabled
     */
    public static function isPaymentMethodEnabled(string $method): bool
    {
        $key = $method.'_enabled';

        return static::get($key, false);
    }

    /**
     * Scope for active settings
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for public settings
     */
    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope by group
     */
    public function scopeByGroup($query, string $group)
    {
        return $query->where('group', $group);
    }
}
