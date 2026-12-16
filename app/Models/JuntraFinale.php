<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * JuntraFinale — บทสรุปสุดท้าย (Grand Finale) ไพ่ Celtic ที่เว็บจันทราขอ (2026-11-30)
 *
 * หนึ่งแถว = หนึ่งห้องดูดวงบนเว็บ (client + user_ref + reading_ref ไม่ซ้ำ)
 *   เว็บยิงซ้ำได้ผลเดิม ไม่เรียก AI ซ้ำ · สร้างในคิว GenerateJuntraFinaleJob
 *   prompt ชุดเดียวกับบอท FB (CelticCrossService::generateGrandFinaleForWeb)
 *
 * ⚠️ ไม่ใช่ FortuneReading — งานเว็บห้ามโผล่ในสถิติ/หน้าแอดมิน/cron ส่งซ้ำของบอท
 *
 * @property int $id
 * @property string $public_id finale_id ที่เว็บเห็น (สุ่ม เดาไม่ได้)
 * @property string $client_id Passport client ที่สร้าง
 * @property string $user_ref
 * @property string $reading_ref
 * @property string $spread_key
 * @property string $reason customer_said_done | time_expired
 * @property string $status pending | ready | failed
 * @property array|null $payload ไพ่/ถามตอบ/วันเกิดที่เว็บส่งมา
 * @property string|null $summary
 * @property string|null $message
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property int|null $tokens_used
 * @property string|null $error_code
 * @property int $attempts
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $finished_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class JuntraFinale extends Model
{
    use MassPrunable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    /** เก็บผลกี่วัน (สัญญากับเว็บ: อย่างน้อย 7 วัน) */
    public const PRUNE_AFTER_DAYS = 30;

    /** สร้างได้สูงสุดกี่รอบต่อห้อง (รอบแรก + ยิงซ้ำหลังล้มได้อีก 2) — กันเผาเงินค่า AI ไม่จบ */
    public const MAX_ATTEMPTS = 3;

    /** ค้าง pending นานเกินนี้ (นาที) = คิวตาย/worker ล้ม → ถือว่าล้ม ให้เว็บยิงใหม่ได้ */
    public const STALE_AFTER_MINUTES = 15;

    protected $table = 'juntra_finales';

    protected $fillable = [
        'public_id',
        'client_id',
        'user_ref',
        'reading_ref',
        'spread_key',
        'reason',
        'status',
        'payload',
        'summary',
        'message',
        'ai_provider',
        'ai_model',
        'tokens_used',
        'error_code',
        'attempts',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'tokens_used' => 'integer',
        'attempts' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * สร้าง finale_id ใหม่ — 128 บิตสุ่ม (hex 32 ตัว) เดาไม่ได้
     */
    public static function newPublicId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * ค้าง pending นานจนถือว่าคิวตายแล้วไหม
     */
    public function isStale(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    /**
     * แถวที่ต้อง prune — เก่ากว่า PRUNE_AFTER_DAYS วัน
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::PRUNE_AFTER_DAYS));
    }

    /**
     * รูปข้อมูลที่ส่งให้เว็บ (สัญญาข้อ 2)
     *
     * @return array<string,mixed>
     */
    public function toApiData(): array
    {
        $ready = $this->status === self::STATUS_READY;

        return [
            'finale_id' => $this->public_id,
            'status' => $this->status,
            'summary' => $ready ? $this->summary : null,
            'message' => $ready ? $this->message : null,
            'ai_provider' => $this->ai_provider,
            'ai_model' => $this->ai_model,
            'tokens_used' => $this->tokens_used,
        ];
    }
}
