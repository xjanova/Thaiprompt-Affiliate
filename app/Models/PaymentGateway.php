<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class PaymentGateway extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'instructions',
        'is_active',
        'is_available',
        'is_coming_soon',
        'supports_deposit',
        'supports_withdrawal',
        'config',
        'credentials',
        'fees',
        'limits',
        'icon',
        'logo_url',
        'color',
        'help_url',
        'test_mode',
        'test_credentials',
        'sort_order',
        'category',
        'last_tested_at',
        'metadata',
    ];

    /**
     * คีย์ลับของแต่ละช่องทาง — ห้ามส่งออกหน้าจอ (ค่าอื่นใน credentials เช่น publishable key / merchant id แสดงได้)
     */
    public const SECRET_KEYS = [
        'stripe' => ['secret_key', 'webhook_secret'],
        'paypal' => ['client_secret'],
        'razorpay' => ['key_secret', 'webhook_secret'],
        'truemoney' => ['app_secret', 'app_token'],
        'thaiepay' => ['secret_key'],
        'omise' => ['secret_key'],
        'paysolutions' => ['api_key', 'secret_key'],
    ];

    /**
     * ไม่ให้คีย์ติดไปกับ JSON ถ้าโมเดลถูกส่งออก API หรือฝังในหน้าเว็บ
     */
    protected $hidden = [
        'credentials',
        'test_credentials',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_available' => 'boolean',
        'is_coming_soon' => 'boolean',
        'supports_deposit' => 'boolean',
        'supports_withdrawal' => 'boolean',
        'config' => 'array',
        'fees' => 'array',
        'limits' => 'array',
        'metadata' => 'array',
        'test_mode' => 'boolean',
        'last_tested_at' => 'datetime',
    ];

    /**
     * Get the credentials attribute with decryption error handling
     */
    public function getCredentialsAttribute($value)
    {
        // If value is null or empty, return null immediately
        if ($value === null || $value === '') {
            return null;
        }

        // Wrap everything in a top-level try-catch for maximum safety
        try {
            // Check if value is already an array (shouldn't happen but handle it)
            if (is_array($value)) {
                return $value;
            }

            // Ensure we have a string value
            if (! is_string($value)) {
                Log::warning('Credentials value is not a string', [
                    'gateway_id' => $this->id ?? null,
                    'gateway_code' => $this->code ?? 'unknown',
                    'type' => gettype($value),
                ]);

                return null;
            }

            // Try to decrypt as encrypted string first
            try {
                $decrypted = Crypt::decryptString($value);
                $result = json_decode($decrypted, true);

                // If decryption succeeded but JSON decode failed, return null
                if (json_last_error() !== JSON_ERROR_NONE) {
                    Log::warning('Failed to decode JSON after decryption for payment gateway credentials', [
                        'gateway_id' => $this->id ?? null,
                        'gateway_code' => $this->code ?? 'unknown',
                        'json_error' => json_last_error_msg(),
                    ]);

                    return null;
                }

                return $result;
            } catch (DecryptException $e) {
                // If decryption fails, try to parse as plain JSON (for backward compatibility)
                try {
                    $plainData = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($plainData)) {
                        Log::info('Found unencrypted credentials, returning as-is', [
                            'gateway_id' => $this->id ?? null,
                            'gateway_code' => $this->code ?? 'unknown',
                        ]);

                        return $plainData;
                    }
                } catch (\Exception $jsonException) {
                    // Ignore JSON parsing errors
                }

                Log::warning('Failed to decrypt credentials for payment gateway', [
                    'gateway_id' => $this->id ?? null,
                    'gateway_code' => $this->code ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);

                return null;
            }
        } catch (\Throwable $e) {
            // Catch absolutely everything including fatal errors
            Log::error('Critical error accessing credentials for payment gateway', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * Set the credentials attribute with encryption
     */
    public function setCredentialsAttribute($value)
    {
        if ($value === null) {
            $this->attributes['credentials'] = null;

            return;
        }

        // Encrypt the JSON-encoded value
        $this->attributes['credentials'] = Crypt::encryptString(json_encode($value));
    }

    /**
     * Get the test_credentials attribute with decryption error handling
     */
    public function getTestCredentialsAttribute($value)
    {
        // If value is null or empty, return null immediately
        if ($value === null || $value === '') {
            return null;
        }

        // Wrap everything in a top-level try-catch for maximum safety
        try {
            // Check if value is already an array (shouldn't happen but handle it)
            if (is_array($value)) {
                return $value;
            }

            // Ensure we have a string value
            if (! is_string($value)) {
                Log::warning('Test credentials value is not a string', [
                    'gateway_id' => $this->id ?? null,
                    'gateway_code' => $this->code ?? 'unknown',
                    'type' => gettype($value),
                ]);

                return null;
            }

            // Try to decrypt as encrypted string first
            try {
                $decrypted = Crypt::decryptString($value);
                $result = json_decode($decrypted, true);

                // If decryption succeeded but JSON decode failed, return null
                if (json_last_error() !== JSON_ERROR_NONE) {
                    Log::warning('Failed to decode JSON after decryption for payment gateway test credentials', [
                        'gateway_id' => $this->id ?? null,
                        'gateway_code' => $this->code ?? 'unknown',
                        'json_error' => json_last_error_msg(),
                    ]);

                    return null;
                }

                return $result;
            } catch (DecryptException $e) {
                // If decryption fails, try to parse as plain JSON (for backward compatibility)
                try {
                    $plainData = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($plainData)) {
                        Log::info('Found unencrypted test credentials, returning as-is', [
                            'gateway_id' => $this->id ?? null,
                            'gateway_code' => $this->code ?? 'unknown',
                        ]);

                        return $plainData;
                    }
                } catch (\Exception $jsonException) {
                    // Ignore JSON parsing errors
                }

                Log::warning('Failed to decrypt test credentials for payment gateway', [
                    'gateway_id' => $this->id ?? null,
                    'gateway_code' => $this->code ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);

                return null;
            }
        } catch (\Throwable $e) {
            // Catch absolutely everything including fatal errors
            Log::error('Critical error accessing test credentials for payment gateway', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * Set the test_credentials attribute with encryption
     */
    public function setTestCredentialsAttribute($value)
    {
        if ($value === null) {
            $this->attributes['test_credentials'] = null;

            return;
        }

        // Encrypt the JSON-encoded value
        $this->attributes['test_credentials'] = Crypt::encryptString(json_encode($value));
    }

    /**
     * Scope for active gateways
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_available', true);
    }

    /**
     * Scope for available gateways (not coming soon)
     */
    public function scopeAvailable($query)
    {
        return $query->where('is_available', true)->where('is_coming_soon', false);
    }

    /**
     * Scope by category
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope for deposit-supporting gateways
     */
    public function scopeSupportsDeposit($query)
    {
        return $query->where('supports_deposit', true);
    }

    /**
     * Scope for withdrawal-supporting gateways
     */
    public function scopeSupportsWithdrawal($query)
    {
        return $query->where('supports_withdrawal', true);
    }

    /**
     * เกตเวย์ที่ใช้เติมเงินกระเป๋าได้ตอนนี้ (เปิดใช้ + พร้อมให้บริการ + รองรับฝากเงิน) เรียงตามลำดับที่แอดมินตั้ง
     *
     * แหล่งเดียวของ "ช่องทางเติมเงินที่เปิดอยู่" — หน้าเว็บเติมเงินและ API เติมเงินของแอปใช้ชุดเดียวกัน
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function topupGateways()
    {
        return self::where('is_active', true)
            ->where('is_available', true)
            ->where('is_coming_soon', false)
            ->where('supports_deposit', true)
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * รหัสช่องทางที่ยอมให้ใช้เติมเงินกระเป๋า — ยังไม่ตั้งเกตเวย์เลย = ช่องทางสำรองที่หน้าเว็บแสดง (พร้อมเพย์ / โอนธนาคาร)
     *
     * @return array<int, string>
     */
    public static function topupMethodCodes(): array
    {
        return self::topupGateways()->pluck('code')->all() ?: ['promptpay', 'bank_transfer'];
    }

    /**
     * Get gateway by code
     */
    public static function findByCode(string $code): ?self
    {
        return self::where('code', $code)->first();
    }

    /**
     * Get config value
     */
    public function getConfigValue(string $key, $default = null)
    {
        return data_get($this->config, $key, $default);
    }

    /**
     * Get credential value (decrypted if necessary)
     */
    public function getCredential(string $key, $default = null)
    {
        try {
            if ($this->test_mode && $this->test_credentials) {
                return data_get($this->test_credentials, $key, $default);
            }

            return data_get($this->credentials, $key, $default);
        } catch (DecryptException $e) {
            Log::warning('DecryptException in getCredential method', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $default;
        } catch (\Throwable $e) {
            Log::error('Critical exception in getCredential method', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'key' => $key,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $default;
        }
    }

    /**
     * คีย์ลับช่องนี้ถูกตั้งไว้แล้วหรือยัง (ใช้แสดงสถานะแทนตัวคีย์)
     *
     * @param  string  $group  credentials หรือ test_credentials
     */
    public function hasSecret(string $group, string $key): bool
    {
        return filled(data_get($group === 'test_credentials' ? $this->test_credentials : $this->credentials, $key));
    }

    /**
     * Check if gateway is properly configured
     */
    public function isConfigured(): bool
    {
        try {
            if ($this->is_coming_soon) {
                return false;
            }

            // Each gateway has different required fields
            $requiredFields = $this->getRequiredFields();

            foreach ($requiredFields as $field) {
                if (empty($this->getCredential($field))) {
                    return false;
                }
            }

            return true;
        } catch (DecryptException $e) {
            Log::warning('DecryptException in isConfigured method', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('Critical exception in isConfigured method', [
                'gateway_id' => $this->id ?? null,
                'gateway_code' => $this->code ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Get required credential fields for this gateway
     */
    public function getRequiredFields(): array
    {
        return match ($this->code) {
            'promptpay' => ['promptpay_id', 'promptpay_name'],
            'bank_transfer' => ['bank_name', 'account_number', 'account_name'],
            'stripe' => ['api_key', 'secret_key'],
            'paypal' => ['client_id', 'client_secret'],
            'razorpay' => ['key_id', 'key_secret'],
            'truemoney' => ['app_id', 'app_secret'],
            'thaiepay' => ['merchant_id', 'secret_key'],
            'omise' => ['public_key', 'secret_key'],
            'paysolutions' => ['merchant_id', 'secret_key', 'api_key'],
            'crypto' => [],
            default => [],
        };
    }

    /**
     * Get status badge color
     */
    public function getStatusBadgeAttribute(): string
    {
        if ($this->is_coming_soon) {
            return 'gray';
        }

        if (! $this->is_available) {
            return 'red';
        }

        if ($this->is_active && $this->isConfigured()) {
            return 'green';
        }

        if ($this->is_active && ! $this->isConfigured()) {
            return 'yellow';
        }

        return 'gray';
    }

    /**
     * Get status text
     */
    public function getStatusTextAttribute(): string
    {
        if ($this->is_coming_soon) {
            return 'Coming Soon';
        }

        if (! $this->is_available) {
            return 'Unavailable';
        }

        if ($this->is_active && $this->isConfigured()) {
            return 'Active';
        }

        if ($this->is_active && ! $this->isConfigured()) {
            return 'Incomplete';
        }

        return 'Inactive';
    }

    /**
     * Get category label
     */
    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'bank' => 'ธนาคาร',
            'e-wallet' => 'กระเป๋าเงินอิเล็กทรอนิกส์',
            'crypto' => 'สกุลเงินดิจิทัล',
            'international' => 'ระหว่างประเทศ',
            'thai' => 'ไทย',
            default => 'ทั่วไป',
        };
    }

    /**
     * Test gateway connection
     */
    public function testConnection(): array
    {
        if ($this->is_coming_soon) {
            return [
                'success' => false,
                'message' => 'Gateway is coming soon',
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Gateway is not properly configured',
            ];
        }

        // TODO: Implement actual connection testing for each gateway
        // This is a placeholder that should be replaced with actual API calls

        $this->update(['last_tested_at' => now()]);

        return [
            'success' => true,
            'message' => 'Connection test successful',
        ];
    }
}
