<?php

namespace App\Services\OrderChat;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ICE servers สำหรับสายโทรในระบบ
 *
 * - STUN ทุกครั้ง (ฟรี — พอสำหรับเน็ตบ้าน/Wi-Fi ส่วนใหญ่)
 * - TURN ของ Cloudflare Realtime เมื่อตั้ง CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN
 *   สร้าง credential อายุสั้นฝั่งเซิร์ฟเวอร์ (โทเคนจริงไม่เคยออกไปถึงเครื่องผู้ใช้):
 *     POST https://rtc.live.cloudflare.com/v1/turn/keys/{key_id}/credentials/generate-ice-servers
 *     Authorization: Bearer {api_token} · body {"ttl": วินาที, "customIdentifier": "..."} → 201 {"iceServers": [...]}
 *   (ตรวจกับเอกสาร developers.cloudflare.com/realtime/turn/generate-credentials เมื่อ 2026-12-20)
 * - เรียก Cloudflare ไม่สำเร็จ/ไม่ได้ตั้งค่า = STUN อย่างเดียว (โทรบนเน็ตมือถือบางค่ายอาจต่อไม่ติด)
 *
 * จำ credential ต่อผู้ใช้ไว้ครึ่งหนึ่งของอายุ (ไม่ยิง Cloudflare ทุกสาย)
 */
class TurnCredentialService
{
    public function __construct(private readonly OrderChatSettings $settings) {}

    public function turnConfigured(): bool
    {
        return ! empty(config('order_chat.calls.cloudflare_turn.key_id'))
            && ! empty(config('order_chat.calls.cloudflare_turn.api_token'));
    }

    /**
     * @return array{ice_servers: array<int, array<string, mixed>>, turn: bool}
     */
    public function iceServersFor(int $userId): array
    {
        $stun = array_values(array_filter((array) config('order_chat.calls.stun_urls', []), 'is_string'));
        $stunServers = $stun === [] ? [] : [['urls' => $stun]];

        if (! $this->turnConfigured()) {
            return ['ice_servers' => $stunServers, 'turn' => false];
        }

        $ttl = max(600, $this->settings->maxCallMinutes() * 60 + 900);

        try {
            $servers = Cache::remember(
                'order_chat:turn:'.$userId,
                (int) floor($ttl / 2),
                fn () => $this->fetchFromCloudflare($ttl)
            );
        } catch (\Throwable $e) {
            Log::warning('OrderCall: TURN credential fetch failed — STUN only', ['error' => $e->getMessage()]);

            return ['ice_servers' => $stunServers, 'turn' => false];
        }

        return ['ice_servers' => array_merge($servers, $stunServers), 'turn' => true];
    }

    /**
     * ขอ credential จาก Cloudflare (throw เมื่อไม่สำเร็จ — ไม่ให้ cache ค่าว่าง)
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchFromCloudflare(int $ttl): array
    {
        $keyId = (string) config('order_chat.calls.cloudflare_turn.key_id');
        $url = str_replace('{key_id}', rawurlencode($keyId), (string) config('order_chat.calls.cloudflare_turn.endpoint'));

        $response = Http::withToken((string) config('order_chat.calls.cloudflare_turn.api_token'))
            ->acceptJson()
            ->timeout(8)
            ->post($url, ['ttl' => $ttl, 'customIdentifier' => 'order-call']);

        if (! $response->successful()) {
            throw new \RuntimeException('Cloudflare TURN HTTP '.$response->status());
        }

        $ice = $response->json('iceServers');
        // ปลายทางรุ่นเก่า (credentials/generate) คืน object เดียว — รองรับทั้งสองแบบ
        if (is_array($ice) && isset($ice['urls'])) {
            $ice = [$ice];
        }

        $out = [];
        foreach ((array) $ice as $server) {
            if (! is_array($server) || empty($server['urls'])) {
                continue;
            }
            $urls = array_values(array_filter(
                (array) $server['urls'],
                // เบราว์เซอร์บล็อกพอร์ต 53 — ตัดทิ้งกันเตือนรก
                fn ($u) => is_string($u) && ! preg_match('/:53(\?|$)/', $u)
            ));
            if ($urls === []) {
                continue;
            }
            $entry = ['urls' => $urls];
            if (isset($server['username'], $server['credential'])) {
                $entry['username'] = (string) $server['username'];
                $entry['credential'] = (string) $server['credential'];
            }
            $out[] = $entry;
        }

        if ($out === []) {
            throw new \RuntimeException('Cloudflare TURN returned no ice servers');
        }

        return $out;
    }
}
