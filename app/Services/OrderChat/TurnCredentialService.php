<?php

namespace App\Services\OrderChat;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ICE servers สำหรับสายโทรในระบบ — เรียงตามลำดับที่อยากให้ใช้
 *
 * 1. รีเลย์ของเราเอง (coturn) เมื่อตั้ง ORDER_CALL_TURN_URLS + ORDER_CALL_TURN_SECRET
 *    บัตรผ่านอายุสั้นเซ็นในเครื่องนี้ ไม่ต้องเรียกใคร: username = "เวลาหมดอายุ:ผู้ใช้"
 *    credential = base64(HMAC-SHA1(username, ความลับร่วม)) ตามแบบ use-auth-secret ของ coturn
 * 2. TURN ของ Cloudflare Realtime (สำรองเมื่อรีเลย์เราหยุด) เมื่อตั้ง CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN
 *    สร้าง credential อายุสั้นฝั่งเซิร์ฟเวอร์ (โทเคนจริงไม่เคยออกไปถึงเครื่องผู้ใช้):
 *     POST https://rtc.live.cloudflare.com/v1/turn/keys/{key_id}/credentials/generate-ice-servers
 *     Authorization: Bearer {api_token} · body {"ttl": วินาที, "customIdentifier": "..."} → 201 {"iceServers": [...]}
 *   (ตรวจกับเอกสาร developers.cloudflare.com/realtime/turn/generate-credentials เมื่อ 2026-12-20)
 *    จำ credential ต่อผู้ใช้ไว้ครึ่งหนึ่งของอายุ (ไม่ยิง Cloudflare ทุกสาย)
 * 3. STUN ทุกครั้ง (ฟรี — พอสำหรับเน็ตบ้าน/Wi-Fi ส่วนใหญ่)
 *
 * เบราว์เซอร์ลองทุกตัวพร้อมกัน ตัวไหนล่มก็ข้ามไปเอง ส่วนตัวไหนมาก่อนดูที่ชนิดของทาง (UDP > TCP > TLS) แล้ว IPv6 > IPv4
 * แล้วจึงดูลำดับในรายการ — Cloudflare มี IPv6 รีเลย์เราไม่มี ลำดับอย่างเดียวจึงไม่พอ เมื่อมีรีเลย์เราแล้วจะเสนอ Cloudflare
 * เฉพาะทาง TLS (ดู asBackup)
 * ไม่มี TURN เลย = โทรบนเน็ตมือถือบางค่ายอาจต่อไม่ติด
 */
class TurnCredentialService
{
    public function __construct(private readonly OrderChatSettings $settings) {}

    public function ownRelayConfigured(): bool
    {
        return $this->ownRelayUrls() !== [] && ! empty(config('order_chat.calls.own_turn.secret'));
    }

    public function cloudflareConfigured(): bool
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

        $ttl = max(600, $this->settings->maxCallMinutes() * 60 + 900);

        $relays = array_merge(
            $this->ownRelayConfigured() ? [$this->ownRelayServer($userId, $ttl)] : [],
            $this->ownRelayConfigured()
                ? $this->asBackup($this->cloudflareServers($userId, $ttl))
                : $this->cloudflareServers($userId, $ttl)
        );

        return ['ice_servers' => array_merge($relays, $stunServers), 'turn' => $relays !== []];
    }

    /**
     * รีเลย์ของเรา + บัตรผ่านอายุสั้นของผู้ใช้คนนี้
     *
     * @return array{urls: array<int, string>, username: string, credential: string}
     */
    protected function ownRelayServer(int $userId, int $ttl): array
    {
        $username = (now()->getTimestamp() + $ttl).':u'.$userId;

        return [
            'urls' => $this->ownRelayUrls(),
            'username' => $username,
            'credential' => base64_encode(hash_hmac('sha1', $username, (string) config('order_chat.calls.own_turn.secret'), true)),
        ];
    }

    /**
     * ที่อยู่รีเลย์ของเราที่รูปแบบถูกต้อง (ที่อยู่ผิดตัวเดียวทำให้เบราว์เซอร์ไม่ยอมสร้างสายเลย จึงตัดทิ้งตรงนี้)
     *
     * @return array<int, string>
     */
    protected function ownRelayUrls(): array
    {
        return array_values(array_filter(
            (array) config('order_chat.calls.own_turn.urls', []),
            fn ($u) => is_string($u) && preg_match('/^turns?:[a-z0-9.\-]+(:\d{1,5})?(\?transport=(udp|tcp))?$/i', $u) === 1
        ));
    }

    /**
     * ทำให้ TURN ในรายการเป็นแค่ทางสำรอง: เหลือเฉพาะทาง TLS ซึ่งเบราว์เซอร์จัดไว้ท้ายสุด
     *
     * ถ้าแจกทาง UDP ด้วย ผู้ใช้ที่มี IPv6 จะไปใช้ Cloudflare ทั้งที่รีเลย์เราพร้อม (วัดจริง 2026-12-30)
     * TLS พอร์ต 443 ยังผ่านเครือข่ายที่ปิดพอร์ตอื่นได้ด้วย · ไม่มีทาง TLS เลย = คงเดิม ดีกว่าไม่มีทางสำรอง
     *
     * @param  array<int, array<string, mixed>>  $servers
     * @return array<int, array<string, mixed>>
     */
    protected function asBackup(array $servers): array
    {
        return array_map(function (array $server) {
            $tls = array_values(array_filter($server['urls'], fn ($u) => str_starts_with($u, 'turns:')));

            return $tls === [] ? $server : array_merge($server, ['urls' => $tls]);
        }, $servers);
    }

    /**
     * TURN ของ Cloudflare — ไม่ได้ตั้งค่า/เรียกไม่สำเร็จ = [] (สายยังใช้รีเลย์เราหรือ STUN ต่อได้)
     *
     * @return array<int, array<string, mixed>>
     */
    protected function cloudflareServers(int $userId, int $ttl): array
    {
        if (! $this->cloudflareConfigured()) {
            return [];
        }

        try {
            return Cache::remember(
                'order_chat:turn:'.$userId,
                (int) floor($ttl / 2),
                fn () => $this->fetchFromCloudflare($ttl)
            );
        } catch (\Throwable $e) {
            Log::warning('OrderCall: Cloudflare TURN credential fetch failed', [
                'error' => $e->getMessage(),
                'own_relay' => $this->ownRelayConfigured(),
            ]);

            return [];
        }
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
            // มีรีเลย์เราอยู่แล้ว ไม่ให้ผู้ใช้รอทางสำรองนาน
            ->timeout($this->ownRelayConfigured() ? 3 : 8)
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
