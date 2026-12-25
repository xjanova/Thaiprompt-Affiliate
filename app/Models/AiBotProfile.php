<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiBotProfile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_id',
        'provider_id',
        'model_id',
        'name',
        'display_name',
        'description',
        'system_prompt',
        'temperature',
        'max_tokens',
        'top_p',
        'frequency_penalty',
        'presence_penalty',
        'response_scope',
        'enable_knowledge_base',
        'enable_web_search',
        'is_public',
        'is_rentable',
        'is_active',
        'rental_price_per_month',
        'rental_price_per_message',
        'commission_rate',
    ];

    protected $casts = [
        'temperature' => 'decimal:2',
        'top_p' => 'decimal:2',
        'frequency_penalty' => 'decimal:2',
        'presence_penalty' => 'decimal:2',
        'response_scope' => 'array',
        'enable_knowledge_base' => 'boolean',
        'enable_web_search' => 'boolean',
        'is_public' => 'boolean',
        'is_rentable' => 'boolean',
        'is_active' => 'boolean',
        'rental_price_per_month' => 'decimal:2',
        'rental_price_per_message' => 'decimal:4',
        'commission_rate' => 'decimal:2',
    ];

    /**
     * บอท AI ที่ใช้ตอบแชทใน LINE OA หลักของไทยพร้อม (webhook /api/webhook/line)
     *
     * 🩹 (2026-12-16) เดิมใช้ where('is_active', true)->first() ซึ่งได้บอทของใครก็ได้
     *   รวมถึงบอทที่สมาชิกสร้างเองผ่าน /api/v1/chatbot (สร้างแล้ว is_active = true ทันที)
     *   → system prompt ของสมาชิกอาจไปตอบลูกค้าใน OA หลักได้
     *
     * ลำดับการเลือก:
     *   1. id ที่ตั้งไว้ใน config services.line.main_ai_bot_id (LINE_MAIN_AI_BOT_ID ใน .env) ถ้าบอทนั้นเปิดอยู่
     *   2. บอทที่เปิดอยู่และเจ้าของเป็นแอดมิน (is_super_admin หรือ role = admin) — id น้อยสุดก่อน
     *   ไม่มีเลย → null (webhook จะแจ้งลูกค้าว่า AI ยังไม่พร้อม) — ไม่ตกไปใช้บอทของสมาชิก
     */
    public static function mainLineOaBot(): ?self
    {
        $configuredId = config('services.line.main_ai_bot_id');
        if (! empty($configuredId)) {
            $bot = self::where('is_active', true)->find((int) $configuredId);
            if ($bot) {
                return $bot;
            }
        }

        return self::where('is_active', true)
            ->whereHas('owner', function ($query) {
                $query->where('is_super_admin', true)
                    ->orWhere('role', 'admin');
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * Get the owner of this bot
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the AI provider
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

    /**
     * Get the AI model
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id');
    }

    /**
     * Get all knowledge bases for this bot
     */
    public function knowledgeBases(): HasMany
    {
        return $this->hasMany(KnowledgeBase::class, 'bot_profile_id');
    }

    /**
     * Get all rentals for this bot
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(AiBotRental::class, 'bot_profile_id');
    }

    /**
     * Get active rentals
     *
     * ดึงรายการเช่าที่ active อยู่
     */
    public function activeRentals(): HasMany
    {
        return $this->rentals()->where('status', 'active');
    }

    /**
     * Get all conversations using this bot
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'bot_profile_id');
    }

    /**
     * ข้อความทั้งหมดในบทสนทนาของบอทนี้
     */
    public function messages(): HasManyThrough
    {
        return $this->hasManyThrough(AiMessage::class, AiConversation::class, 'bot_profile_id', 'conversation_id');
    }

    /**
     * Get usage logs
     */
    public function usageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class, 'bot_profile_id');
    }

    /**
     * Get keyword responses for this bot
     *
     * คำตอบอัตโนมัติตาม keyword ของบอท
     */
    public function keywordResponses(): HasMany
    {
        return $this->hasMany(ChatbotKeywordResponse::class, 'bot_profile_id');
    }

    /**
     * Get platform integrations for this bot
     *
     * การเชื่อมต่อกับ platform ต่างๆ (LINE, Facebook, etc.)
     */
    public function platformIntegrations(): HasMany
    {
        return $this->hasMany(ChatbotPlatformIntegration::class, 'bot_profile_id');
    }

    /**
     * ค่าเชื่อม LINE OA ของบอท — เก็บใน chatbot_platform_integrations ที่เดียว (ค่าลับเข้ารหัส)
     * ห้ามเพิ่มคอลัมน์ LINE ใน ai_bot_profiles อีก
     */
    public function lineIntegration(): HasOne
    {
        return $this->hasOne(ChatbotPlatformIntegration::class, 'bot_profile_id')->where('platform_type', 'line');
    }

    /**
     * ชื่อที่แสดงให้ผู้ใช้เห็น — บอทเดิมและบอทที่สร้างผ่าน API ไม่มีชื่อแสดง ให้ใช้ name แทน
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (?string $value, array $attributes) => filled($value) ? $value : ($attributes['name'] ?? ''));
    }

    /**
     * Scope: Only active bots
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Only public bots
     */
    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope: Only rentable bots
     */
    public function scopeRentable($query)
    {
        return $query->where('is_rentable', true)
            ->where('is_active', true);
    }

    /**
     * Check if bot is rentable
     */
    public function isRentable(): bool
    {
        return $this->is_rentable && $this->is_active && $this->is_public;
    }

    /**
     * Check if bot has LINE OA configured
     */
    public function hasLineOaConfigured(): bool
    {
        return (bool) $this->lineIntegration?->verifyCredentials();
    }

    /**
     * Get full display name with provider
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->display_name} ({$this->provider->display_name} - {$this->model->display_name})";
    }

    /**
     * Calculate total usage cost for a period
     */
    public function calculateUsageCost($startDate = null, $endDate = null): float
    {
        $query = $this->usageLogs();

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        return $query->sum('cost');
    }

    /**
     * Get total rental income
     *
     * คำนวณรายได้รวมจากการให้เช่าบอท
     * ใช้ OwnerEarning model แทน field owner_earning ที่ไม่มีอยู่แล้ว
     */
    public function getTotalRentalIncome(): float
    {
        return OwnerEarning::where('bot_profile_id', $this->id)
            ->sum('net_amount');
    }

    /**
     * Get active rental count
     */
    public function getActiveRentalCount(): int
    {
        return $this->activeRentals()->count();
    }
}
