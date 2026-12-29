<?php

namespace App\Models\Sourcing;

use App\Services\Sourcing\SourcingBuyer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * เครื่องที่เปิด Chrome + ส่วนขยาย Thaiprompt Sourcing ไว้
 *
 * เก็บเฉพาะแฮชของโทเคน ตัวจริงแสดงให้แอดมินเห็นครั้งเดียวตอนสร้าง
 */
class SourcingWorker extends Model
{
    /** ไม่ติดต่อมานานเท่านี้ = ถือว่าออฟไลน์ (ส่วนขยายติดต่อทุก ~15 วิ ตอนติด captcha ทุก 60 วิ) */
    public const ONLINE_SECONDS = 100;

    protected $fillable = [
        'name', 'token_hash', 'token_prefix', 'is_active', 'version', 'captcha', 'captcha_url',
        'captcha_tries', 'captcha_since', 'captcha_retry_at', 'slow_until', 'last_seen_at', 'alerted_at', 'last_ip',
        'payment', 'addresses_left',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'is_active' => 'boolean',
        'captcha' => 'boolean',
        'captcha_tries' => 'integer',
        'captcha_since' => 'datetime',
        'captcha_retry_at' => 'datetime',
        'slow_until' => 'datetime',
        'last_seen_at' => 'datetime',
        'alerted_at' => 'datetime',
        'addresses_left' => 'integer',
    ];

    /**
     * @return array{0: self, 1: string} เครื่อง + โทเคนตัวจริง (เห็นได้ครั้งเดียว)
     */
    public static function issue(string $name): array
    {
        $token = 'tps_'.Str::random(48);
        $worker = self::create([
            'name' => $name,
            'token_hash' => hash('sha256', $token),
            'token_prefix' => substr($token, 0, 10),
        ]);

        return [$worker, $token];
    }

    public static function findByToken(?string $token): ?self
    {
        if (! is_string($token) || strlen($token) < 20 || strlen($token) > 200) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $token))->where('is_active', true)->first();
    }

    public function isOnline(): bool
    {
        return $this->is_active && $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subSeconds(self::ONLINE_SECONDS));
    }

    /** Chrome ที่ใช้เลือกสินค้าเองอย่างเดียว: เคยทักทายแล้ว แต่ไม่เคยรับงาน */
    public function picksOnly(): bool
    {
        return $this->last_seen_at === null && $this->version !== null;
    }

    /** วิธีจ่ายที่ตั้งไว้ในส่วนขยายของเครื่องนี้ */
    public function paymentMethod(): string
    {
        return array_key_exists((string) $this->payment, SourcingBuyer::PAYMENTS) ? $this->payment : SourcingBuyer::WALLET;
    }

    /** ส่วนขยายรุ่นที่สั่งซื้อและเช็กพัสดุเป็น */
    public function canBuy(): bool
    {
        return version_compare((string) $this->version, SourcingBuyer::MIN_VERSION, '>=');
    }

    /** พร้อมรับงานตอนนี้ (ออนไลน์และไม่ติดหน้ายืนยันตัวตน) */
    public function scopeReady(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('captcha', false)
            ->where('last_seen_at', '>', now()->subSeconds(self::ONLINE_SECONDS));
    }

    /** ยังเป็นเครื่องรับงานอยู่ แม้ตอนนี้จะออฟไลน์ · ไม่นับเครื่องที่ยกเลิกแล้วหรือเปลี่ยนไปเลือกสินค้าอย่างเดียว */
    public function scopeServing(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNotNull('last_seen_at');
    }

    public static function anyReady(): bool
    {
        return self::ready()->exists();
    }
}
