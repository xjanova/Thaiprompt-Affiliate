<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FreshMarketSetting - ตั้งค่าระบบตลาดสดไทยพร๊อม
 *
 * @property int $id
 * @property string|null $line_channel_id
 * @property string|null $line_channel_secret
 * @property string|null $line_channel_access_token
 * @property string $ai_provider
 * @property string $ai_model
 * @property bool $use_global_ai_settings
 * @property string|null $ai_system_prompt
 * @property float $platform_fee_percentage
 * @property float $monthly_subscription_fee
 * @property string $fee_mode
 * @property int $free_trial_days
 * @property int $max_listings_free
 * @property int $max_listings_subscribed
 * @property float $default_search_radius_km
 * @property float $max_search_radius_km
 * @property bool $escrow_enabled
 * @property bool $cod_enabled
 * @property bool $rider_enabled
 * @property bool $mlm_commission_enabled
 * @property bool $cashback_enabled
 * @property string $line_flex_primary_color
 * @property string $brand_name
 * @property string|null $welcome_message
 * @property string $bot_name ชื่อบอท
 * @property string|null $bot_personality บุคลิกภาพ/อารมณ์
 * @property string $bot_response_style สไตล์การตอบ (friendly/formal/casual/funny)
 * @property float $bot_temperature อุณหภูมิ AI (0.0-1.0)
 * @property string|null $greeting_message_template ข้อความต้อนรับ
 * @property bool $greeting_flex_enabled ใช้ Flex Message สำหรับ greeting
 * @property array|null $menu_button_labels ป้ายปุ่มเมนู
 * @property bool $ai_enabled_in_idle AI ตอบ free text ใน idle
 * @property string|null $ai_scope_description ขอบเขตการตอบ
 * @property array|null $ai_allowed_topics หัวข้อที่ตอบได้
 * @property array|null $ai_blocked_topics หัวข้อที่ห้ามตอบ
 * @property string|null $ai_off_topic_message ข้อความเมื่อนอกขอบเขต
 * @property bool $ai_can_suggest_buttons AI สร้างปุ่มในคำตอบได้
 * @property int $ai_max_buttons จำนวนปุ่มสูงสุด
 * @property bool $ai_can_access_listings เข้าถึงรายการสินค้า
 * @property bool $ai_can_access_orders เข้าถึงคำสั่งซื้อ
 * @property bool $ai_can_access_user_profile เข้าถึงโปรไฟล์ผู้ใช้
 * @property bool $ai_can_access_sellers เข้าถึงข้อมูลผู้ขาย
 * @property bool $ai_can_access_pricing เข้าถึงราคา
 * @property int $ai_max_context_messages จำนวน context messages สูงสุด
 */
class FreshMarketSetting extends Model
{
    protected $table = 'fresh_market_settings';

    /**
     * Cached instance สำหรับ singleton pattern
     */
    protected static ?self $cachedInstance = null;

    /**
     * ฟิลด์ credentials ต้อง set ผ่าน method โดยตรง ไม่ให้ mass-assign
     */
    protected $guarded = [
        'line_channel_secret',
        'line_channel_access_token',
    ];

    protected $fillable = [
        'line_channel_id',
        'ai_provider',
        'ai_model',
        'use_global_ai_settings',
        'ai_system_prompt',
        'platform_fee_percentage',
        'monthly_subscription_fee',
        'fee_mode',
        'free_trial_days',
        'max_listings_free',
        'max_listings_subscribed',
        'default_search_radius_km',
        'max_search_radius_km',
        'escrow_enabled',
        'cod_enabled',
        'rider_enabled',
        'mlm_commission_enabled',
        'cashback_enabled',
        'line_flex_primary_color',
        'brand_name',
        'welcome_message',
        // Bot Personality
        'bot_name',
        'bot_personality',
        'bot_response_style',
        'bot_temperature',
        // Greeting & Menu
        'greeting_message_template',
        'greeting_flex_enabled',
        'menu_button_labels',
        'ai_enabled_in_idle',
        // AI Scope
        'ai_scope_description',
        'ai_allowed_topics',
        'ai_blocked_topics',
        'ai_off_topic_message',
        // AI Dynamic Buttons
        'ai_can_suggest_buttons',
        'ai_max_buttons',
        // Data Access Controls
        'ai_can_access_listings',
        'ai_can_access_orders',
        'ai_can_access_user_profile',
        'ai_can_access_sellers',
        'ai_can_access_pricing',
        'ai_max_context_messages',
        // GPS Tracking Settings
        'gps_update_interval_seconds',
        'gps_lost_timeout_seconds',
        'tracking_link_expiry_hours',
        'gps_warning_max',
        // Rider Dispatch & Broadcast Settings
        'rider_offer_timeout_seconds',
        'broadcast_max_radius_km',
        'max_dispatch_attempts',
    ];

    /**
     * ซ่อน credentials จาก serialization
     */
    protected $hidden = [
        'line_channel_secret',
        'line_channel_access_token',
    ];

    protected $casts = [
        'use_global_ai_settings' => 'boolean',
        'platform_fee_percentage' => 'decimal:2',
        'monthly_subscription_fee' => 'decimal:2',
        'default_search_radius_km' => 'decimal:2',
        'max_search_radius_km' => 'decimal:2',
        'escrow_enabled' => 'boolean',
        'cod_enabled' => 'boolean',
        'rider_enabled' => 'boolean',
        'mlm_commission_enabled' => 'boolean',
        'cashback_enabled' => 'boolean',
        'free_trial_days' => 'integer',
        'max_listings_free' => 'integer',
        'max_listings_subscribed' => 'integer',
        // Bot Personality
        'bot_temperature' => 'decimal:2',
        // Greeting & Menu
        'greeting_flex_enabled' => 'boolean',
        'menu_button_labels' => 'json',
        'ai_enabled_in_idle' => 'boolean',
        // AI Scope
        'ai_allowed_topics' => 'json',
        'ai_blocked_topics' => 'json',
        // AI Dynamic Buttons
        'ai_can_suggest_buttons' => 'boolean',
        'ai_max_buttons' => 'integer',
        // Data Access Controls
        'ai_can_access_listings' => 'boolean',
        'ai_can_access_orders' => 'boolean',
        'ai_can_access_user_profile' => 'boolean',
        'ai_can_access_sellers' => 'boolean',
        'ai_can_access_pricing' => 'boolean',
        'ai_max_context_messages' => 'integer',
        // GPS Tracking Settings
        'gps_update_interval_seconds' => 'integer',
        'gps_lost_timeout_seconds' => 'integer',
        'tracking_link_expiry_hours' => 'integer',
        'gps_warning_max' => 'integer',
        // Rider Dispatch & Broadcast Settings
        'rider_offer_timeout_seconds' => 'integer',
        'broadcast_max_radius_km' => 'decimal:2',
        'max_dispatch_attempts' => 'integer',
    ];

    /**
     * ล้าง cache อัตโนมัติเมื่อมีการ save/update
     */
    protected static function booted(): void
    {
        static::saved(fn () => static::clearCache());
        static::updated(fn () => static::clearCache());
    }

    /**
     * ดึง settings แบบ singleton (cache ภายใน request)
     */
    public static function getSettings(): self
    {
        if (static::$cachedInstance !== null) {
            return static::$cachedInstance;
        }

        $settings = self::first();

        if (! $settings) {
            $settings = self::create([
                // ตลาดสด 10% คงที่ ไม่มีค่าสมาชิก (ค่าเริ่มต้นของตารางเป็นโปรแกรมสมาชิกเดิม 3% / both)
                'platform_fee_percentage' => \App\Services\Pricing\PricingEngine::FRESH_MARKET_GP_RATE,
                'fee_mode' => 'percentage',
                'monthly_subscription_fee' => 0,
                'brand_name' => 'ตลาดสดไทยพร๊อม',
                'ai_provider' => 'groq',
                'ai_model' => 'llama-3.3-70b-versatile',
                'welcome_message' => 'สวัสดีครับ! ยินดีต้อนรับสู่ ตลาดสดไทยพร๊อม 🌿 พี่ตลาดพร้อมช่วยคุณซื้อ-ขายสินค้าสดๆ ใกล้บ้านครับ',
                // พี่ตลาดตอบข้อความที่ลูกค้าพิมพ์เองได้เลย ไม่ต้องกดปุ่ม "คุยกับ AI" ก่อน (แอดมินปิดได้)
                'ai_enabled_in_idle' => true,
            ]);
        }

        static::$cachedInstance = $settings;

        return $settings;
    }

    /**
     * ล้าง cache (เมื่อมีการอัพเดทค่า)
     */
    public static function clearCache(): void
    {
        static::$cachedInstance = null;
    }

    /**
     * ตรวจสอบว่า LINE messaging พร้อมใช้งานหรือไม่
     */
    public function isLineConfigured(): bool
    {
        return ! empty($this->line_channel_id)
            && ! empty($this->line_channel_secret)
            && ! empty($this->line_channel_access_token);
    }

    /**
     * บันทึก LINE Channel Secret / Access Token (ฟิลด์ guarded — ต้องผ่าน method นี้เท่านั้น)
     *
     * ค่าว่าง/null = คงค่าเดิมไว้ (ฟอร์มแอดมินไม่แสดงค่าจริง ช่องจึงว่างเป็นปกติ)
     *
     * @return bool true = มีการเปลี่ยนค่าอย่างน้อยหนึ่งช่อง
     */
    public function setLineCredentials(?string $secret, ?string $accessToken): bool
    {
        $changes = [];

        $secret = $secret !== null ? trim($secret) : null;
        $accessToken = $accessToken !== null ? trim($accessToken) : null;

        if ($secret !== null && $secret !== '' && $secret !== $this->line_channel_secret) {
            $changes['line_channel_secret'] = $secret;
        }

        if ($accessToken !== null && $accessToken !== '' && $accessToken !== $this->line_channel_access_token) {
            $changes['line_channel_access_token'] = $accessToken;
        }

        if (empty($changes)) {
            return false;
        }

        $this->forceFill($changes)->save();
        static::clearCache();

        return true;
    }

    /**
     * ข้อความแทนค่าลับสำหรับแสดงในหน้าแอดมิน (ห้ามแสดงค่าจริงใน HTML)
     *
     * @example FreshMarketSetting::maskSecret('abcd1234efgh') // "•••• efgh (ตั้งค่าแล้ว)"
     */
    public static function maskSecret(?string $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return 'ยังไม่ได้ตั้งค่า';
        }

        return '•••• '.mb_substr($value, -4).' (ตั้งค่าแล้ว)';
    }
}
