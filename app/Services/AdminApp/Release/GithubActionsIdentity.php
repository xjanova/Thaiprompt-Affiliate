<?php

namespace App\Services\AdminApp\Release;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 🪪 ตรวจว่าผู้ส่งไฟล์แอปคือ GitHub Actions ของ repo แอปแอดมินจริง — ไม่มีรหัสลับฝากไว้ที่ไหนเลย
 *
 * GitHub ออก "ใบรับรองตัวตน" (OIDC JWT อายุไม่กี่นาที) ให้ job ที่กำลังรัน เซ็นด้วยกุญแจของ GitHub
 * เราตรวจลายเซ็นกับกุญแจสาธารณะของ GitHub แล้วดูว่าออกให้ repo / workflow / สาขาที่อนุญาตเท่านั้น
 *
 * ยึด repository_id (ตัวเลข ไม่เปลี่ยนและไม่ถูกใช้ซ้ำ) คู่กับชื่อ — กันคนตั้ง repo ชื่อเดิมหลังเปลี่ยนชื่อ
 *
 * @example
 * $claims = app(GithubActionsIdentity::class)->verify($request->bearerToken()); // โยน RuntimeException ถ้าไม่ผ่าน
 */
class GithubActionsIdentity
{
    public const ISSUER = 'https://token.actions.githubusercontent.com';

    private const JWKS_CACHE = 'github_actions_jwks';

    /**
     * @return array<string, mixed> claims ที่ผ่านการตรวจแล้ว
     *
     * @throws RuntimeException ใบรับรองปลอม หมดอายุ หรือไม่ได้ออกให้ repo/workflow ที่อนุญาต
     */
    public function verify(?string $jwt): array
    {
        if ($jwt === null || $jwt === '' || strlen($jwt) > 8192) {
            throw new RuntimeException('ไม่มีใบรับรองตัวตน');
        }

        $claims = (array) JWT::decode($jwt, $this->keysFor($jwt));
        $rules = (array) config('services.admin_app_release');

        $this->mustEqual($claims, 'iss', self::ISSUER);
        $this->mustEqual($claims, 'aud', (string) $rules['audience']);
        $this->mustEqual($claims, 'repository', (string) $rules['repository']);
        $this->mustEqual($claims, 'repository_id', (string) $rules['repository_id']);
        if (! isset($claims['exp'])) {
            throw new RuntimeException('ใบรับรองไม่มีวันหมดอายุ');
        }

        // job_workflow_ref = "<owner>/<repo>/.github/workflows/release.yml@refs/tags/v0.5.1+9"
        [$workflow, $ref] = array_pad(explode('@', (string) ($claims['job_workflow_ref'] ?? ''), 2), 2, '');
        $allowed = array_map(fn ($f) => $rules['repository'].'/.github/workflows/'.$f, (array) $rules['workflows']);
        if (! in_array($workflow, $allowed, true)) {
            throw new RuntimeException('workflow นี้ไม่มีสิทธิ์ส่งแอป');
        }
        foreach ([$ref, (string) ($claims['ref'] ?? '')] as $r) {
            if ($r !== 'refs/heads/main' && ! preg_match('#^refs/tags/v\d+\.\d+\.\d+\+\d+$#', $r)) {
                throw new RuntimeException('ส่งแอปได้จาก main หรือ tag รุ่นเท่านั้น');
            }
        }

        return $claims;
    }

    private function mustEqual(array $claims, string $key, string $want): void
    {
        $got = $claims[$key] ?? null;
        if ($want === '' || ! is_scalar($got) || ! hash_equals($want, (string) $got)) {
            throw new RuntimeException('ใบรับรองไม่ตรง: '.$key);
        }
    }

    /**
     * กุญแจสาธารณะของ GitHub (เก็บ 6 ชม.) — เจอ kid ใหม่ = GitHub เปลี่ยนกุญแจ ดึงใหม่ได้นาทีละครั้ง
     *
     * @return array<string, \Firebase\JWT\Key>
     */
    private function keysFor(string $jwt): array
    {
        $header = json_decode((string) JWT::urlsafeB64Decode(explode('.', $jwt)[0]), true);
        $kid = is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : '';

        $jwks = Cache::remember(self::JWKS_CACHE, now()->addHours(6), fn () => $this->fetchKeys());
        if (! $this->hasKey($jwks, $kid) && Cache::add(self::JWKS_CACHE.':refetch', 1, 60)) {
            $jwks = $this->fetchKeys();
            Cache::put(self::JWKS_CACHE, $jwks, now()->addHours(6));
        }

        return JWK::parseKeySet($jwks, 'RS256');
    }

    private function hasKey(array $jwks, string $kid): bool
    {
        return $kid !== '' && in_array($kid, array_column($jwks['keys'], 'kid'), true);
    }

    /** @return array{keys: array<int, array<string, mixed>>} */
    private function fetchKeys(): array
    {
        $keys = Http::timeout(10)->retry(2, 300)->get(self::ISSUER.'/.well-known/jwks')->throw()->json('keys');
        $keys = array_values(array_filter((array) $keys, fn ($k) => is_array($k) && ($k['kty'] ?? '') === 'RSA' && ($k['alg'] ?? 'RS256') === 'RS256'));
        if ($keys === []) {
            throw new RuntimeException('อ่านกุญแจของ GitHub ไม่ได้');
        }

        return ['keys' => $keys];
    }
}
