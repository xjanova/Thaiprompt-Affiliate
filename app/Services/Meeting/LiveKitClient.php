<?php

namespace App\Services\Meeting;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * คุยกับรีเลย์ LiveKit: ออกบัตรเข้าห้อง และสั่งห้อง (ปิดไมค์ เชิญออก เปลี่ยนสิทธิ์)
 *
 * บัตรเป็น JWT (HS256) ลงชื่อด้วยความลับที่อยู่ใน .env เท่านั้น ไม่ส่งความลับออกหน้าเว็บ
 */
class LiveKitClient
{
    public function configured(): bool
    {
        return filled(config('meeting.livekit.url'))
            && filled(config('meeting.livekit.key'))
            && filled(config('meeting.livekit.secret'));
    }

    /** ที่อยู่ให้เบราว์เซอร์ต่อเข้า */
    public function url(): string
    {
        return (string) config('meeting.livekit.url');
    }

    /**
     * ออกบัตรเข้าห้อง
     *
     * @param  array<string, mixed>  $video  สิทธิ์ในห้อง (video grant ของ LiveKit)
     * @param  array<string, mixed>  $extra  name · metadata · attributes
     */
    public function token(string $identity, array $video, array $extra = [], ?int $ttlSeconds = null): string
    {
        $now = time();

        return $this->sign(array_merge($extra, [
            'iss' => (string) config('meeting.livekit.key'),
            'sub' => $identity,
            'nbf' => $now - 30,
            'exp' => $now + ($ttlSeconds ?? (int) config('meeting.token_minutes') * 60),
            'video' => $video,
        ]));
    }

    /**
     * เรียกคำสั่งห้องหนึ่งครั้ง
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws RuntimeException เมื่อรีเลย์ไม่ตอบหรือปฏิเสธ
     */
    public function call(string $method, string $room, array $body): array
    {
        $response = $this->request($room)->withoutRedirecting()->post($this->endpoint($method), $body);
        // เฉพาะ Twirp not_found ของรีเลย์จึงยืนยันได้ว่าห้องหายไปแล้ว
        if ($response->status() === 404 && $response->json('code') === 'not_found'
            && in_array($method, ['DeleteRoom', 'ListParticipants'], true)) {
            return [];
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('LiveKit '.$method.' HTTP '.$response->status().' '.mb_substr((string) $response->json('msg'), 0, 120), $response->status());
        }

        return (array) $response->json();
    }

    /** @return array<string, array{devices: int, publishers: int}> สถิติแยกตามชื่อห้องบนรีเลย์ */
    public function roomStats(array $names = []): array
    {
        $rooms = [];
        foreach ($this->call('ListRooms', '', ['names' => $names])['rooms'] ?? [] as $row) {
            $rooms[$row['name']] = [
                'devices' => (int) ($row['num_participants'] ?? $row['numParticipants'] ?? 0),
                'publishers' => (int) ($row['num_publishers'] ?? $row['numPublishers'] ?? 0),
            ];
        }

        return $rooms;
    }

    /**
     * เรียกคำสั่งเดียวกันหลายรายการพร้อมกัน (เช่น ปิดไมค์ทุกคน)
     *
     * @param  array<int, array<string, mixed>>  $bodies
     * @return int จำนวนที่สำเร็จ
     */
    public function callMany(string $method, string $room, array $bodies): int
    {
        $done = 0;
        $token = $this->adminToken($room);
        foreach (array_chunk($bodies, 20) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (array $body) => $pool->withToken($token)->acceptJson()->asJson()->timeout(8)->post($this->endpoint($method), $body),
                $chunk
            ));
            foreach ($responses as $response) {
                $done += $response instanceof \Illuminate\Http\Client\Response && $response->successful() ? 1 : 0;
            }
        }

        return $done;
    }

    private function request(string $room): PendingRequest
    {
        return Http::withToken($this->adminToken($room))->acceptJson()->asJson()->connectTimeout(4)->timeout(8);
    }

    private function adminToken(string $room): string
    {
        return $this->token('server', ['roomCreate' => true, 'roomList' => true, 'roomAdmin' => true, 'room' => $room], [], 120);
    }

    private function endpoint(string $method): string
    {
        $base = (string) (config('meeting.livekit.api_url') ?: preg_replace('#^ws#i', 'http', $this->url()));

        return rtrim($base, '/').'/twirp/livekit.RoomService/'.$method;
    }

    /** @param array<string, mixed> $claims */
    private function sign(array $claims): string
    {
        $encode = fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $head = $encode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $encode((string) json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $head.'.'.$body.'.'.$encode(hash_hmac('sha256', $head.'.'.$body, (string) config('meeting.livekit.secret'), true));
    }
}
