<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ตัวเชื่อม Cloudflare Stream Live (live input / simulcast output / ไฟล์อัด)
 *
 * เอกสาร: https://developers.cloudflare.com/stream/stream-live/
 * ข้อจำกัดที่ต้องรู้: ส่งภาพแบบ WHIP (WebRTC) อัดเก็บไม่ได้ เล่น HLS ไม่ได้ และส่งต่อ (simulcast) ไม่ได้
 * ห้าม log คีย์ส่งภาพหรือ API token — log ได้แค่รหัส uid และสถานะ
 */
class CloudflareStreamService
{
    private const API_BASE = 'https://api.cloudflare.com/client/v4';

    public function __construct(private readonly LiveSettings $settings) {}

    public function isConfigured(): bool
    {
        return $this->settings->cloudflareConfigured();
    }

    /**
     * สร้างช่องรับภาพ (live input) 1 ช่องต่อไลฟ์ 1 ครั้ง
     *
     * @return array{uid: string, rtmps_url: ?string, stream_key: ?string, whip_url: ?string, whep_url: ?string, playback_host: ?string}
     *
     * @throws LiveException LIVE_NOT_CONFIGURED|LIVE_PROVIDER_ERROR
     */
    public function createLiveInput(string $name, bool $record): array
    {
        $response = $this->send('POST', '/stream/live_inputs', [
            'meta' => ['name' => mb_substr($name, 0, 120)],
            'recording' => [
                'mode' => $record ? 'automatic' : 'off',
                'timeoutSeconds' => 0,
            ],
        ]);

        $result = $this->result($response, 'create_live_input');
        $uid = (string) ($result['uid'] ?? '');
        if ($uid === '') {
            throw $this->providerError('create_live_input', $response);
        }

        $whep = $result['webRTCPlayback']['url'] ?? null;

        return [
            'uid' => $uid,
            'rtmps_url' => $result['rtmps']['url'] ?? null,
            'stream_key' => $result['rtmps']['streamKey'] ?? null,
            'whip_url' => $result['webRTC']['url'] ?? null,
            'whep_url' => $whep,
            'playback_host' => $this->playbackHost($whep),
        ];
    }

    /**
     * ลบช่องรับภาพ (ไฟล์อัดไม่ถูกลบตาม ต้องลบแยก)
     */
    public function deleteLiveInput(string $inputUid): bool
    {
        $response = $this->send('DELETE', '/stream/live_inputs/'.$inputUid);

        return $this->succeeded($response, 'delete_live_input', $inputUid);
    }

    /**
     * เพิ่มปลายทางส่งต่อให้ช่องรับภาพ (เพิ่มระหว่างไลฟ์ได้)
     *
     * @return string รหัส output
     *
     * @throws LiveException LIVE_PROVIDER_ERROR
     */
    public function createOutput(string $inputUid, string $rtmpUrl, string $streamKey): string
    {
        $response = $this->send('POST', '/stream/live_inputs/'.$inputUid.'/outputs', [
            'url' => $rtmpUrl,
            'streamKey' => $streamKey,
            'enabled' => true,
        ]);

        $uid = (string) ($this->result($response, 'create_output')['uid'] ?? '');
        if ($uid === '') {
            throw $this->providerError('create_output', $response);
        }

        return $uid;
    }

    /**
     * ลบปลายทางส่งต่อ (หยุดส่งทันที)
     */
    public function deleteOutput(string $inputUid, string $outputUid): bool
    {
        $response = $this->send('DELETE', '/stream/live_inputs/'.$inputUid.'/outputs/'.$outputUid);

        return $this->succeeded($response, 'delete_output', $outputUid);
    }

    /**
     * รหัสไฟล์อัดทั้งหมดของช่องรับภาพ
     *
     * @return array<int, string>
     */
    /** เรียก API สำเร็จ แต่ช่องรับภาพยังไม่มีสถานะ (ยังไม่เคยมีตัวส่งภาพต่อเข้ามา) */
    public const STATE_NONE = 'none';

    /** สถานะที่ถือว่ามีภาพเข้าอยู่ */
    public const STATES_CONNECTED = ['connected', 'reconnected'];

    /**
     * สถานะการเชื่อมต่อของช่องรับภาพ (GET /stream/live_inputs/{uid} → result.status)
     *
     * เอกสาร Cloudflare ระบุ status เป็นสตริงหรือ null:
     *   connected | reconnected | reconnecting | client_disconnect | ttl_exceeded |
     *   failed_to_connect | failed_to_reconnect | new_configuration_accepted
     * (รองรับรูป object {current: {state}} ไว้ด้วย เผื่อ API ส่งละเอียดกว่าเอกสาร)
     *
     * @return string|null สตริงสถานะ · STATE_NONE = เรียกสำเร็จแต่ยังไม่มีสถานะ · null = เรียกไม่ได้/ยังไม่ได้ตั้งค่า (ห้ามใช้ตัดสินว่าหลุด)
     */
    public function liveInputState(string $inputUid): ?string
    {
        if ($inputUid === '' || ! $this->isConfigured()) {
            return null;
        }

        try {
            $response = $this->send('GET', '/stream/live_inputs/'.$inputUid);
        } catch (\Throwable $e) {
            return null; // send() บันทึก log แล้ว
        }

        if (! $response->successful() || ! $response->json('success')) {
            Log::warning('CloudflareStream: live_input_state failed', ['input' => $inputUid, 'status' => $response->status()]);

            return null;
        }

        $status = $response->json('result.status');
        if (is_array($status)) {
            $status = $status['current']['state'] ?? $status['state'] ?? null;
        }

        return is_string($status) && $status !== '' ? strtolower($status) : self::STATE_NONE;
    }

    public function listRecordingUids(string $inputUid): array
    {
        $response = $this->send('GET', '/stream/live_inputs/'.$inputUid.'/videos');
        if (! $response->successful() || ! $response->json('success')) {
            Log::warning('CloudflareStream: list_recordings failed', ['input' => $inputUid, 'status' => $response->status()]);

            return [];
        }

        $uids = [];
        foreach ((array) $response->json('result', []) as $video) {
            if (is_array($video) && ! empty($video['uid'])) {
                $uids[] = (string) $video['uid'];
            }
        }

        return $uids;
    }

    /**
     * ลบไฟล์อัด 1 ไฟล์ (คืนพื้นที่เก็บ)
     */
    public function deleteVideo(string $videoUid): bool
    {
        $response = $this->send('DELETE', '/stream/'.$videoUid);

        return $this->succeeded($response, 'delete_video', $videoUid);
    }

    /**
     * โฮสต์เครื่องเล่นของบัญชี (customer-xxxx.cloudflarestream.com)
     * ใช้รหัสที่แอดมินตั้งก่อน ไม่มีจึงอ่านจาก URL เล่น WebRTC ที่ Cloudflare ส่งกลับ
     */
    private function playbackHost(?string $whepUrl): ?string
    {
        $code = $this->settings->cloudflareCustomerCode();
        if ($code !== '') {
            $code = preg_replace('/^customer-/i', '', $code);
            $code = preg_replace('/\.cloudflarestream\.com$/i', '', (string) $code);

            return preg_match('/^[a-z0-9]+$/i', (string) $code) ? 'customer-'.strtolower((string) $code).'.cloudflarestream.com' : null;
        }

        $host = $whepUrl ? parse_url($whepUrl, PHP_URL_HOST) : null;

        return is_string($host) && str_ends_with($host, '.cloudflarestream.com') ? $host : null;
    }

    /**
     * @throws LiveException LIVE_NOT_CONFIGURED
     */
    private function request(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw LiveException::make(LiveException::LIVE_NOT_CONFIGURED, 'ระบบไลฟ์ยังไม่ได้ตั้งค่าผู้ให้บริการวิดีโอ กรุณาติดต่อผู้ดูแลระบบ', 503);
        }

        return Http::withToken($this->settings->cloudflareApiToken())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20);
    }

    /**
     * ยิงคำขอ 1 ครั้ง — เชื่อมต่อไม่ได้/หมดเวลา = LIVE_PROVIDER_ERROR (ไม่ปล่อย exception ดิบออกไป)
     *
     * @param  array<string, mixed>  $body
     *
     * @throws LiveException LIVE_NOT_CONFIGURED|LIVE_PROVIDER_ERROR
     */
    private function send(string $method, string $path, array $body = []): Response
    {
        try {
            return $this->request()->send($method, $this->url($path), $body === [] ? [] : ['json' => $body]);
        } catch (ConnectionException $e) {
            Log::warning('CloudflareStream: connection failed', ['method' => $method, 'path' => preg_replace('/[a-f0-9]{32}/i', '***', $path)]);

            throw LiveException::make(LiveException::LIVE_PROVIDER_ERROR, 'เชื่อมต่อระบบวิดีโอไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 502);
        }
    }

    private function url(string $path): string
    {
        return self::API_BASE.'/accounts/'.rawurlencode($this->settings->cloudflareAccountId()).$path;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws LiveException LIVE_PROVIDER_ERROR
     */
    private function result(Response $response, string $action): array
    {
        if (! $response->successful() || ! $response->json('success')) {
            throw $this->providerError($action, $response);
        }

        return (array) $response->json('result', []);
    }

    private function succeeded(Response $response, string $action, string $uid): bool
    {
        // 404 = ถูกลบไปแล้ว ถือว่าสำเร็จ (เรียกซ้ำได้)
        if ($response->status() === 404 || ($response->successful() && $response->json('success') !== false)) {
            return true;
        }

        Log::warning('CloudflareStream: '.$action.' failed', ['uid' => $uid, 'status' => $response->status()]);

        return false;
    }

    private function providerError(string $action, Response $response): LiveException
    {
        // เก็บเฉพาะรหัสและข้อความ error ของ Cloudflare (ไม่มีคีย์อยู่ในนั้น) — ไม่ log body ทั้งก้อน
        Log::error('CloudflareStream: '.$action.' failed', [
            'status' => $response->status(),
            'errors' => array_slice((array) $response->json('errors', []), 0, 3),
        ]);

        return LiveException::make(LiveException::LIVE_PROVIDER_ERROR, 'เชื่อมต่อระบบวิดีโอไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 502);
    }
}
