<?php

namespace App\Services;

use App\Models\AiApiKey;
use App\Models\FortuneTellingSetting;
use App\Services\Tts\ElevenLabsKeyPool;
use App\Services\Tts\ElevenLabsTtsProvider;
use App\Support\SafeLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 💳 (2026-12-26) เครดิตคงเหลือของแต่ละ API key — เจ้าของสั่ง "แสดงเครดิตที่เหลือได้ก็แสดง แต่ละ api"
 *
 * แสดงเฉพาะค่ายที่ถามยอดด้วยคีย์ธรรมดาได้จริง ค่ายอื่นบอกตรงๆ ว่าเช็คไม่ได้ ไม่เดาตัวเลข
 *   elevenlabs  GET /v1/user/subscription   เครดิตในแพ็กของรอบบิล
 *   openrouter  GET /key                    วงเงินที่เหลือของคีย์ (ไม่ได้ตั้งวงเงิน = ไม่มีตัวเลข)
 *   deepseek    GET /user/balance           ยอดเงินในบัญชี
 *
 * เก็บผลล่าสุดใน metadata.credits ของคีย์ — ทุกหน้าอ่านจากตรงนี้ ไม่ยิงค่ายระหว่างเปิดหน้า
 */
class ApiKeyCreditService
{
    public const SUPPORTED = ['elevenlabs', 'openrouter', 'deepseek'];

    /** ผลเช็คที่ดีใช้ได้กี่วินาที · เช็คไม่ได้ลองใหม่เร็วกว่า */
    protected const FRESH_SECONDS = 300;

    protected const RETRY_SECONDS = 60;

    /** สร้างงานสำเร็จทั้งที่ยอดในแพ็กหมด = บัญชีมียอดเติมเงินที่ API ไม่บอก เชื่อผลนี้ได้กี่วัน (ถูกปฏิเสธเมื่อไรเลิกเชื่อทันที) */
    protected const PROVED_DAYS = 7;

    public static function supports(string $provider): bool
    {
        return in_array($provider, self::SUPPORTED, true);
    }

    /** @return array<string, mixed> ผลเช็คล่าสุด ([] = ยังไม่เคยเช็ค) */
    public static function stored(AiApiKey $key): array
    {
        $credits = is_array($key->metadata) ? ($key->metadata['credits'] ?? null) : null;

        return is_array($credits) ? $credits : [];
    }

    /** ถามยอดจากค่ายแล้วเก็บ — คืนผลล่าสุดของคีย์ */
    public function refresh(AiApiKey $key): array
    {
        if (! self::supports($key->provider)) {
            return [];
        }

        try {
            $result = match ($key->provider) {
                'elevenlabs' => $this->elevenLabs($key),
                'openrouter' => $this->openRouter($key),
                'deepseek' => $this->deepSeek($key),
            };
        } catch (\Throwable $e) {
            $result = ['error' => $this->clean($e, $key)];
        }

        // เช็คไม่ได้ = คงยอดล่าสุดไว้ให้ดู พร้อมบอกว่าเช็คไม่ได้
        self::change($key, fn (array $old) => array_merge($old, ['error' => null], $result, ['checked_at' => now()->toIso8601String()]));

        return self::stored($key);
    }

    /** เช็คใหม่เมื่อผลเก่าเกินอายุ — true = บัญชีตอบได้ (คีย์ใช้ได้) */
    public function refreshIfStale(AiApiKey $key): bool
    {
        // กันหลายคำขอพร้อมกันยิงค่ายซ้ำ — คนอื่นกำลังเช็คอยู่ใช้ผลเก่าไปก่อน
        if (self::isStale($key) && Cache::add('ai-key-credit-check:'.$key->id, 1, 15)) {
            $this->refresh($key);
        }

        return $key->is_active && empty(self::stored($key)['error']);
    }

    public static function isStale(AiApiKey $key): bool
    {
        $credits = self::stored($key);
        $checked = $credits['checked_at'] ?? null;

        return ! $checked || Carbon::parse($checked)->diffInSeconds(now(), true) >= (empty($credits['error']) ? self::FRESH_SECONDS : self::RETRY_SECONDS);
    }

    /** พอจ่ายไหม — ไม่รู้ยอด = ถือว่าพอ (ให้ค่ายเป็นคนตัดสิน) */
    public static function canAfford(AiApiKey $key, int $amount): bool
    {
        $credits = self::stored($key);

        return ($credits['balance'] ?? null) === null || $credits['balance'] >= $amount || self::hasHiddenFunds($credits);
    }

    protected static function hasHiddenFunds(array $credits): bool
    {
        return ! empty($credits['proved_at']) && Carbon::parse($credits['proved_at'])->gt(now()->subDays(self::PROVED_DAYS));
    }

    /** หักเครดิตที่เพิ่งใช้ — ยอดไม่พอแต่งานสำเร็จ = บัญชีมียอดเติมเงินที่ API ไม่บอก */
    public static function spend(AiApiKey $key, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        self::change($key, function (array $credits) use ($amount) {
            if (($credits['balance'] ?? null) === null) {
                return $credits;
            }
            if ($credits['balance'] < $amount) {
                $credits['proved_at'] = now()->toIso8601String();
            }
            $credits['balance'] = max(0, $credits['balance'] - $amount);

            return $credits;
        });
    }

    /** ค่ายปฏิเสธเพราะเครดิตไม่พอ — เชื่อยอดที่ค่ายบอกทันที */
    public static function markRefused(AiApiKey $key, int $remaining): void
    {
        self::change($key, fn (array $credits) => array_merge($credits, ['balance' => $remaining, 'unit' => 'credits', 'proved_at' => null]));
    }

    /**
     * ยอดรวมของหลายคีย์ — คีย์ของบัญชีเดียวกันใช้เครดิตก้อนเดียวกัน นับครั้งเดียว
     *
     * @param  iterable<AiApiKey>  $keys
     * @return array{balance: ?float, limit: ?float, accounts: int, unknown: int}
     */
    public static function totals(iterable $keys): array
    {
        $seen = [];
        $balance = $limit = null;
        $unknown = 0;
        foreach ($keys as $key) {
            $credits = self::stored($key);
            $account = $credits['account'] ?? 'key-'.$key->id;
            if (isset($seen[$account])) {
                continue;
            }
            $seen[$account] = true;
            if (($credits['balance'] ?? null) === null) {
                $unknown++;

                continue;
            }
            $balance += $credits['balance'];
            $limit += $credits['limit'] ?? 0;
        }

        return ['balance' => $balance, 'limit' => $limit, 'accounts' => count($seen), 'unknown' => $unknown];
    }

    /**
     * ข้อมูลพร้อมแสดงในหน้าแอดมิน
     *
     * @return array{supported: bool, stale: bool, text: ?string, percent: ?int, tone: string, note: ?string, tier: ?string, reset: ?string, checked: ?string, error: ?string}
     */
    public static function present(AiApiKey $key): array
    {
        $c = self::stored($key);
        $supported = self::supports($key->provider);
        $balance = $c['balance'] ?? null;
        $limit = $c['limit'] ?? null;
        $hidden = $balance !== null && self::hasHiddenFunds($c);
        $money = fn ($n) => match ($c['unit'] ?? 'credits') {
            'credits' => number_format((float) $n),
            'USD' => '$'.number_format((float) $n, 2),
            'CNY' => '¥'.number_format((float) $n, 2),
            default => number_format((float) $n, 2).' '.$c['unit'],
        };

        return [
            'supported' => $supported,
            'stale' => $supported && self::isStale($key),
            'text' => $balance === null ? null
                : $money($balance).($limit ? ' / '.$money($limit) : '').(($c['unit'] ?? 'credits') === 'credits' ? ' เครดิต' : ''),
            'percent' => $balance !== null && $limit ? (int) round(min(100, max(0, $balance / $limit * 100))) : null,
            'tone' => match (true) {
                $balance === null => 'muted',
                $balance <= 0 => $hidden ? 'warning' : 'danger',
                $limit && $balance / $limit < 0.15 => 'warning',
                default => 'success',
            },
            'note' => match (true) {
                ! $supported => 'ระบบเช็คยอดของค่ายนี้ไม่ได้ — ดูที่หน้าบิลของค่าย',
                $hidden && $balance <= 0 => 'เครดิตในแพ็กหมด แต่ยังสร้างงานได้จากยอดเติมเงิน (ค่ายไม่บอกยอดนี้ผ่าน API)',
                default => $c['note'] ?? null,
            },
            'tier' => $c['tier'] ?? null,
            'reset' => ! empty($c['reset_at']) && $limit ? Carbon::createFromTimestamp($c['reset_at'], config('app.timezone'))->format('d/m/Y') : null,
            'checked' => ! empty($c['checked_at']) ? Carbon::parse($c['checked_at'])->diffForHumans() : null,
            'error' => $c['error'] ?? null,
        ];
    }

    protected function elevenLabs(AiApiKey $key): array
    {
        $provider = (new ElevenLabsTtsProvider(FortuneTellingSetting::getGlobalSettings()))->forKey($key);
        $result = $provider->credits();

        if (! $result['success']) {
            if (($result['rejected'] ?? false) && $key->exists && $key->is_active) {
                app(ElevenLabsKeyPool::class)->markInvalid($key, (string) $result['error']);
            }

            return ['error' => $result['error']];
        }

        return [
            'balance' => $result['balance'],
            'limit' => $result['limit'],
            'unit' => 'credits',
            'tier' => $result['tier'] ?? null,
            'price_usd' => $result['price_usd'] ?? null,
            'reset_at' => $result['reset_at'] ?? null,
            // จำว่าเป็นบัญชีไหน (แฮช) — เตือนเมื่อใส่สองคีย์ของบัญชีเดียวกัน และไม่นับเครดิตซ้ำ
            'account' => self::stored($key)['account'] ?? ($result['balance'] !== null ? $provider->accountHash() : null),
            'note' => $result['balance'] === null
                ? 'คีย์นี้ไม่ได้เปิดสิทธิ์ดูยอด (User → Read) แต่ยังสร้างเสียงได้'
                : (($result['tier'] ?? null) === 'payg' ? 'บัญชีแบบเติมเงิน — ค่ายบอกเฉพาะเครดิตในแพ็ก ไม่บอกยอดเติมเงิน' : null),
        ];
    }

    protected function openRouter(AiApiKey $key): array
    {
        $data = $this->getJson($key, rtrim((string) $key->resolveBaseUrl(), '/').'/key')['data'] ?? [];
        $left = $data['limit_remaining'] ?? null;

        return [
            'balance' => is_numeric($left) ? (float) $left : null,
            'limit' => is_numeric($data['limit'] ?? null) ? (float) $data['limit'] : null,
            'unit' => 'USD',
            'note' => is_numeric($left) ? 'วงเงินของคีย์นี้ ไม่ใช่ยอดทั้งบัญชี' : 'คีย์นี้ไม่ได้ตั้งวงเงิน — ยอดบัญชีดูได้ที่หน้า OpenRouter',
        ];
    }

    protected function deepSeek(AiApiKey $key): array
    {
        $base = preg_replace('#/v1$#', '', rtrim((string) $key->resolveBaseUrl(), '/'));
        $data = $this->getJson($key, $base.'/user/balance');
        $info = $data['balance_infos'][0] ?? [];
        $total = $info['total_balance'] ?? null;

        return is_numeric($total)
            ? ['balance' => (float) $total, 'limit' => null, 'unit' => (string) ($info['currency'] ?? 'USD'), 'note' => null]
            : ['error' => 'ค่ายตอบกลับมาแต่ไม่มียอดเงิน'];
    }

    protected function getJson(AiApiKey $key, string $url): array
    {
        return (array) Http::withToken($key->api_key)->acceptJson()->connectTimeout(8)->timeout(12)->get($url)->throw()->json();
    }

    protected function clean(\Throwable $e, AiApiKey $key): string
    {
        $status = $e instanceof \Illuminate\Http\Client\RequestException ? $e->response->status() : null;

        return match (true) {
            $status === 401, $status === 403 => 'ค่ายไม่ให้คีย์นี้ดูยอด (HTTP '.$status.')',
            $status !== null => 'ค่ายตอบ HTTP '.$status,
            default => mb_substr('ติดต่อค่ายไม่ได้: '.str_replace($key->api_key, '[key]', SafeLog::exceptionMessage($e)), 0, 200),
        };
    }

    /**
     * แก้ metadata.credits จากค่าล่าสุดในฐานข้อมูล (ล็อกแถว) — งานเสียงพร้อมกันหลายงานหักยอดไม่ทับกัน
     *
     * @param  callable(array): array  $change
     */
    protected static function change(AiApiKey $key, callable $change): void
    {
        if (! $key->exists) {
            $key->metadata = array_merge((array) $key->metadata, ['credits' => $change(self::stored($key))]);

            return;
        }

        DB::transaction(function () use ($key, $change) {
            $row = AiApiKey::whereKey($key->id)->lockForUpdate()->first(['id', 'metadata']);
            if (! $row) {
                return;
            }
            $metadata = (array) $row->metadata;
            $metadata['credits'] = $change(self::stored($row));
            AiApiKey::whereKey($key->id)->toBase()->update(['metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE)]);
            $key->metadata = $metadata;
            $key->syncOriginalAttribute('metadata');
        });
    }
}
