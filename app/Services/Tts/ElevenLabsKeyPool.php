<?php

namespace App\Services\Tts;

use App\Models\AiApiKey;
use App\Models\FortuneTellingSetting;
use App\Services\AiApiKeyPoolService;
use App\Services\ApiKeyCreditService;
use App\Support\SafeLog;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 🔁 (2026-12-26) บัญชี ElevenLabs หลายบัญชี หมุนใช้ผ่าน AI Key Pool (ตาราง ai_api_keys, provider = elevenlabs)
 *
 * พูลเป็นที่เก็บคีย์ที่เดียว — หน้าเสียงตัวละครกับหน้าคีย์ AI เห็นและแก้ชุดเดียวกัน
 * คีย์เดิมในตาราง settings ใช้เฉพาะตอนพูลยังไม่มีคีย์ ElevenLabs เลย (ก่อนย้าย/ถอย migration)
 *
 * กติกาสลับบัญชีในคำขอเดียว:
 *  - สลับเฉพาะเมื่อ ElevenLabs "ปฏิเสธชัดเจน" (คีย์ผิด เครดิตไม่พอ ไม่มีสิทธิ์ ไม่มีเสียงนี้ คิวเต็ม) = ยังไม่คิดเงิน
 *  - หมดเวลา/หลุดกลางทาง/5xx ห้ามสลับ — งานอาจถูกสร้างและคิดเงินไปแล้ว สั่งซ้ำ = จ่ายสองรอบ
 *  - คีย์ผิดเท่านั้นที่ถูกถอดออก · เครดิตหมด/คิวเต็ม/ไม่มีเสียง แค่ย้ายไปท้ายคิว เติมเงินแล้วใช้ต่อได้ทันที
 */
class ElevenLabsKeyPool
{
    public const PROVIDER = 'elevenlabs';

    /** ลองสูงสุดกี่บัญชีต่อหนึ่งคำขอ */
    public const MAX_ATTEMPTS = 5;

    public const VOICES_CACHE = 'fortune:elevenlabs_voices';

    public const MODELS_CACHE = 'fortune:elevenlabs_models';

    public const PLAN_CACHE = 'fortune:elevenlabs_plan';

    public const EFFECTS_CACHE = 'fortune:elevenlabs_audio_effects';

    protected AiApiKeyPoolService $pool;

    public function __construct(?AiApiKeyPoolService $pool = null)
    {
        $this->pool = $pool ?? app(AiApiKeyPoolService::class);
    }

    /** ล้างรายชื่อเสียง/โมเดล/แพ็กที่แคชไว้ — เรียกอัตโนมัติเมื่อคีย์ในพูลเปลี่ยน (AiApiKey::booted) */
    public static function flushVendorCaches(): void
    {
        foreach ([self::VOICES_CACHE, self::MODELS_CACHE, self::PLAN_CACHE, self::EFFECTS_CACHE] as $key) {
            Cache::forget($key);
        }
    }

    /** พูลมีคีย์ ElevenLabs แล้วหรือยัง (นับที่ปิด/ล็อกอยู่ด้วย — ปิดทุกคีย์ = ปิดจริง ไม่ย้อนไปใช้คีย์เก่า) */
    public function inCharge(): bool
    {
        try {
            return AiApiKey::forProvider(self::PROVIDER)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** คีย์ที่เปิดใช้และไม่ถูกล็อก (รวมตัวที่พักชั่วคราว) @return Collection<int, AiApiKey> */
    public function activeKeys(): Collection
    {
        return AiApiKey::forProvider(self::PROVIDER)
            ->where('is_active', true)
            ->where('is_critical', false)
            ->whereNotNull('last_test_passed_at')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();
    }

    /**
     * บัญชีที่จะลองตามลำดับ — พูลไม่มีคีย์ = คีย์เดิมจากค่ากลางตัวเดียว
     *
     * @param  string  $capability  'tts' | 'stt'
     * @param  int  $credits  เครดิตที่งานนี้น่าจะใช้
     * @return array<int, array{key: ?AiApiKey, secret: string, base: string}>
     */
    public function attempts(FortuneTellingSetting $settings, string $baseUrl, string $capability, int $credits = 0, ?string $voice = null): array
    {
        if (! $this->inCharge()) {
            $secret = $settings->getElevenlabsApiKey();

            return $secret === null ? [] : [['key' => null, 'secret' => $secret, 'base' => $baseUrl]];
        }

        return $this->queue($capability, $credits, $voice)
            ->take(self::MAX_ATTEMPTS)
            ->map(fn (AiApiKey $k) => ['key' => $k, 'secret' => $k->api_key, 'base' => self::baseUrlOf($k, $baseUrl)])
            ->all();
    }

    /**
     * คิวตามโหมดวน แล้วเลื่อนบัญชีที่รู้อยู่แล้วว่าน่าจะโดนปฏิเสธไปท้ายแถว (ไม่ตัดออก — ข้อมูลเราอาจเก่า)
     *
     * @return Collection<int, AiApiKey>
     */
    public function queue(string $capability = 'tts', int $credits = 0, ?string $voice = null): Collection
    {
        return $this->pool->orderedKeys(self::PROVIDER, 'tts')
            ->sortBy(fn (AiApiKey $k) => match (true) {
                Cache::has($this->mark($k, 'cap', $capability)),
                $voice !== null && Cache::has($this->mark($k, 'voice', $voice)) => 3,
                ! ApiKeyCreditService::canAfford($k, max(1, $credits)) => 2,
                Cache::has($this->mark($k, 'busy')) => 1,
                default => 0,
            })
            ->values();
    }

    public function begin(?AiApiKey $key): void
    {
        if ($key) {
            $this->pool->beginUse($key, 'tts');
        }
    }

    public function end(?AiApiKey $key): void
    {
        if ($key) {
            $this->pool->releaseKey(self::PROVIDER, $key->id);
        }
    }

    public static function baseUrlOf(AiApiKey $key, string $default): string
    {
        // แอดมินที่ชินกับค่ายอื่นมักใส่ /v1 ต่อท้าย — เส้นทางของเราเติมเองแล้ว
        return $key->base_url ? (string) preg_replace('#/v1$#', '', rtrim($key->base_url, '/')) : $default;
    }

    /**
     * คำตอบนี้คือการปฏิเสธแบบ "ยังไม่คิดเงิน ลองบัญชีอื่นได้" ชนิดไหน — null = ห้ามสลับ
     *
     * ⚠️ ElevenLabs ตอบเครดิตหมดด้วย HTTP 401 เหมือนคีย์ผิด (ยืนยันจากบัญชีจริง 2026-12-26) ต้องดู status ข้างในก่อนเสมอ
     */
    public static function rejection(Response $response): ?string
    {
        $detail = $response->json('detail');
        $codes = is_array($detail) ? array_filter([$detail['status'] ?? null, $detail['code'] ?? null], 'is_string') : [];
        $is = fn (string ...$known) => array_intersect($known, $codes) !== [];

        return match (true) {
            $is('quota_exceeded', 'insufficient_credits'), $response->status() === 402 => 'quota',
            $is('missing_permissions') => 'capability',
            $is('voice_not_found') => 'voice',
            $response->status() === 429 => 'busy',
            $response->status() === 403 => 'capability',
            $response->status() === 401 => 'invalid',
            default => null,
        };
    }

    /** จดผลการถูกปฏิเสธ — การจดล้มต้องไม่ทำให้งานเสียงล้มตาม */
    public function rejected(?AiApiKey $key, string $kind, Response $response, string $error, string $capability, ?string $voice = null, ?string $model = null): void
    {
        if (! $key) {
            return;
        }

        try {
            $error = SafeLog::redactSecrets($error);
            match ($kind) {
                'invalid' => $this->markInvalid($key, $error),
                'quota' => ApiKeyCreditService::markRefused($key, self::remainingFrom($response)),
                'capability' => Cache::put($this->mark($key, 'cap', $capability), 1, 3600),
                'voice' => Cache::put($this->mark($key, 'voice', (string) $voice), 1, 3600),
                default => Cache::put($this->mark($key, 'busy'), 1, 15),
            };

            $key->update(['last_error' => $error, 'last_error_at' => now()]);
            $key->usageLogs()->create([
                'model' => $model,
                'is_success' => false,
                'request_type' => $capability,
                'error_message' => '['.strtoupper($kind).'] '.$error,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ElevenLabs pool: จดผลการปฏิเสธไม่สำเร็จ', ['key_id' => $key->id, 'error' => SafeLog::exceptionMessage($e)]);
        }
    }

    /** งานสำเร็จ — นับการใช้และหักเครดิตที่จำไว้ (เสียงได้มาแล้ว การจดล้มห้ามทำให้งานล้ม) */
    public function succeeded(?AiApiKey $key, int $credits, string $capability, ?string $model, int $ms): void
    {
        if (! $key) {
            return;
        }

        try {
            $key->recordUsage($credits, 0, $model, $ms, $capability);
            ApiKeyCreditService::spend($key, $credits);
            Cache::forget($this->mark($key, 'cap', $capability));
        } catch (\Throwable $e) {
            Log::warning('ElevenLabs pool: จดการใช้งานไม่สำเร็จ', ['key_id' => $key->id, 'error' => SafeLog::exceptionMessage($e)]);
        }
    }

    /** คีย์ผิด/ถูกลบ — ถอดออกจากคิว ให้ ai:recheck-critical ลองใหม่เอง หรือแอดมินแก้คีย์ */
    public function markInvalid(AiApiKey $key, string $error): void
    {
        $key->update([
            'is_critical' => true,
            'is_active' => false,
            'last_error' => SafeLog::redactSecrets($error),
            'last_error_at' => now(),
            'next_recheck_at' => now()->addHour(),
        ]);
        Log::warning('ElevenLabs pool: ถอดบัญชีที่คีย์ใช้ไม่ได้ออกจากคิว', ['key_id' => $key->id, 'key_name' => $key->name]);
    }

    /**
     * พร้อมขายเสียงไหม เมื่อดูทุกบัญชีรวมกัน (ความหมาย reason เดียวกับ FortuneCharacterVoiceService::readiness)
     *
     * @return array{ready: bool, reason: ?string, account_chars_left: ?int}
     */
    public function readiness(): array
    {
        $active = $this->activeKeys();
        if ($active->isEmpty()) {
            return ['ready' => false, 'reason' => 'no_key', 'account_chars_left' => null];
        }

        $credits = app(ApiKeyCreditService::class);
        $funded = collect();
        $broke = 0;
        foreach ($active as $key) {
            if (! $credits->refreshIfStale($key)) {
                continue;   // เช็คบัญชีไม่ได้ (คีย์ผิด/ElevenLabs ล่ม)
            }
            if (! ApiKeyCreditService::canAfford($key, 1)) {
                $broke++;
            } elseif ($key->isAvailable()) {
                $funded->push($key);
            }
        }

        if ($funded->isEmpty()) {
            return $broke > 0
                ? ['ready' => false, 'reason' => 'no_credits', 'account_chars_left' => 0]
                : ['ready' => false, 'reason' => 'account', 'account_chars_left' => null];
        }

        // มีบัญชีที่ใช้ได้แต่ไม่รู้ยอด (คีย์จำกัดสิทธิ์ / ใช้ยอดเติมเงิน) = บอกยอดรวมไม่ได้ ห้ามรายงานต่ำกว่าจริง
        $known = $funded->every(fn (AiApiKey $k) => (ApiKeyCreditService::stored($k)['balance'] ?? 0) > 0);

        return ['ready' => true, 'reason' => null, 'account_chars_left' => $known ? (int) ApiKeyCreditService::totals($funded)['balance'] : null];
    }

    protected function mark(AiApiKey $key, string $type, string $detail = ''): string
    {
        return "elevenlabs:mark:{$type}:{$key->id}:{$detail}";
    }

    /** "You have 12 credits remaining" → 12 (อ่านไม่ได้ = 0) */
    protected static function remainingFrom(Response $response): int
    {
        $message = $response->json('detail.message');

        return is_string($message) && preg_match('/have\s+([\d,]+)\s+credits?\s+remaining/i', $message, $m)
            ? (int) str_replace(',', '', $m[1])
            : 0;
    }
}
