<?php

namespace App\Services\Payout;

use App\Models\BankPayoutSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 🏦 ตัวเชื่อม SCB API Credit Transfer (developer.scb)
 *
 * ขั้นตอนตามเอกสาร SCB:
 *   1. POST /v1/oauth/token                          — applicationKey + applicationSecret → accessToken (30 นาที)
 *   2. POST /v1/payment/transfer/fcd/credit/initiate — ตรวจรายการ ได้ tokenizerId (ยังไม่ตัดเงิน)
 *   3. POST /v1/payment/transfer/fcd/credit/confirm  — ยืนยัน = ตัดเงินจริง (ต้องภายใน 10 นาทีหลัง initiate)
 *   4. POST /v1/payment/transfer/fcd/inquiry         — ถามสถานะ (แนะนำทุก 6 นาที · สถานะสุดท้ายภายใน 45 นาที · ช่วงวันที่ไม่เกิน 3 วัน)
 *
 * production บังคับ Two-Way SSL (ใบรับรองที่ SCB ออกให้หลัง onboarding) · sandbox ไม่ต้อง
 *
 * ทุกเมธอดคืน array ไม่ throw — ผู้เรียกตัดสินเองว่าผล "ล้มแน่นอน" หรือ "ไม่รู้ผล"
 */
class ScbPayoutClient
{
    public const SANDBOX_BASE_URL = 'https://api-sandbox.partners.scb/partners/sandbox';

    public const PRODUCTION_BASE_URL = 'https://api.partners.scb/partners';

    private const TOKEN_CACHE_PREFIX = 'scb-payout-token:';

    public function __construct(protected BankPayoutSetting $settings) {}

    public static function make(?BankPayoutSetting $settings = null): self
    {
        return new self($settings ?? BankPayoutSetting::current());
    }

    public function baseUrl(): string
    {
        $custom = rtrim(trim((string) $this->settings->base_url), '/');
        if ($custom !== '' && self::isAllowedBaseUrl($custom)) {
            return $custom;
        }

        return $this->settings->isSandbox() ? self::SANDBOX_BASE_URL : self::PRODUCTION_BASE_URL;
    }

    /**
     * อนุญาตเฉพาะ https://*.partners.scb — กันไม่ให้ใครเปลี่ยน URL แล้วดักคีย์/ความลับไปเซิร์ฟเวอร์อื่น
     */
    public static function isAllowedBaseUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return $host === 'partners.scb' || str_ends_with($host, '.partners.scb');
    }

    /**
     * เวลาในรูปแบบที่ SCB ต้องการ: 2017-03-13T09:00:00.000+07:00
     */
    public static function channelDateTime(): string
    {
        return now('Asia/Bangkok')->format('Y-m-d\TH:i:s.vP');
    }

    protected function http(int $timeout = 30): PendingRequest
    {
        $client = Http::timeout($timeout)->connectTimeout(10)->acceptJson()->asJson();

        $cert = trim((string) $this->settings->cert_path);
        $key = trim((string) $this->settings->key_path);
        $pass = (string) $this->settings->cert_password;

        $options = [];
        if ($cert !== '' && is_file($cert)) {
            $options['cert'] = $pass !== '' ? [$cert, $pass] : $cert;
        }
        if ($key !== '' && is_file($key)) {
            $options['ssl_key'] = $pass !== '' ? [$key, $pass] : $key;
        }

        return $options !== [] ? $client->withOptions($options) : $client;
    }

    /**
     * @return array<string, string>
     */
    protected function baseHeaders(): array
    {
        return [
            'resourceOwnerId' => trim((string) $this->settings->api_key),
            // SCB: random alphanumeric ยาว 32
            'requestUId' => Str::lower(Str::random(32)),
            'accept-language' => 'EN',
        ];
    }

    /**
     * ขอ access token (cache ตามอายุ − 60 วิ)
     *
     * @return array{ok: bool, token?: string, http?: int, code?: int|string|null, message?: string}
     */
    public function accessToken(bool $forceRefresh = false): array
    {
        $key = trim((string) $this->settings->api_key);
        $secret = (string) $this->settings->api_secret;
        if ($key === '' || $secret === '') {
            return ['ok' => false, 'message' => 'ยังไม่ได้กรอก API Key / API Secret'];
        }

        $cacheKey = self::TOKEN_CACHE_PREFIX.sha1($this->baseUrl().'|'.$key.'|'.$secret);
        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return ['ok' => true, 'token' => $cached, 'http' => 200];
            }
        }

        try {
            $resp = $this->http(20)
                ->withHeaders($this->baseHeaders())
                ->post($this->baseUrl().'/v1/oauth/token', [
                    'applicationKey' => $key,
                    'applicationSecret' => $secret,
                ]);
        } catch (\Throwable $e) {
            Log::warning('ScbPayoutClient: ขอ token ไม่สำเร็จ', ['error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'เชื่อมต่อ SCB ไม่ได้: '.$e->getMessage()];
        }

        $token = (string) $resp->json('data.accessToken', '');
        if ($resp->successful() && (int) $resp->json('status.code') === 1000 && $token !== '') {
            $ttl = max(60, (int) $resp->json('data.expiresIn', 1800) - 60);
            Cache::put($cacheKey, $token, $ttl);

            return ['ok' => true, 'token' => $token, 'http' => $resp->status()];
        }

        return [
            'ok' => false,
            'http' => $resp->status(),
            'code' => $resp->json('status.code'),
            'message' => 'ขอ token ไม่สำเร็จ: '.$this->describe($resp),
        ];
    }

    /**
     * ทดสอบการเชื่อมต่อ (ปุ่มในหน้าแอดมิน) — แค่ขอ token ไม่สร้างรายการโอน
     *
     * @return array{success: bool, message: string}
     */
    public function checkConnection(): array
    {
        $res = $this->accessToken(true);
        $env = $this->settings->isSandbox() ? 'sandbox' : 'production';

        return ! empty($res['ok'])
            ? ['success' => true, 'message' => "เชื่อมต่อ SCB ({$env}) และขอ token สำเร็จ"]
            : ['success' => false, 'message' => ($res['message'] ?? 'เชื่อมต่อไม่สำเร็จ')." ({$env})"];
    }

    /**
     * ขั้น 2: initiate — ธนาคารตรวจรายการ ยังไม่ตัดเงิน
     *
     * @param  array{bank_code?: string|null, account_no?: string|null, proxy_type?: string|null, proxy_id?: string|null}  $payee
     * @return array{ok: bool, tokenizer_id?: string, http?: int, code?: mixed, message?: string, transport_error?: bool}
     */
    public function initiate(string $partnerTransactionId, float $amount, array $payee): array
    {
        $payeeBody = [];
        if (! empty($payee['proxy_id'])) {
            $payeeBody['proxy'] = ['proxyType' => (string) $payee['proxy_type'], 'proxyId' => (string) $payee['proxy_id']];
        } else {
            $payeeBody['accountInfo'] = ['accountNo' => (string) $payee['account_no'], 'bankCode' => (string) $payee['bank_code']];
        }

        $payer = [
            'accountInfo' => [
                'accountNo' => (string) $this->settings->payer_account_no,
                'bankCode' => (string) ($this->settings->payer_bank_code ?: '014'),
            ],
        ];
        if (trim((string) $this->settings->payer_tax_id) !== '') {
            $payer['taxId'] = trim((string) $this->settings->payer_tax_id);
        }

        $body = [
            'channelDateTime' => self::channelDateTime(),
            'partnerTransactionID' => $partnerTransactionId,
            'corporateId' => (string) $this->settings->corporate_id,
            'payer' => $payer,
            'payee' => $payeeBody,
            'tranAmount' => ['amount' => round($amount, 2), 'currency' => 'THB'],
        ];

        $res = $this->call('/v1/payment/transfer/fcd/credit/initiate', $body);
        if ($res['ok']) {
            $tokenizer = (string) ($res['json']['data']['tokenizerId'] ?? '');
            if ($tokenizer === '') {
                return ['ok' => false, 'http' => $res['http'], 'code' => $res['code'], 'message' => 'SCB ตอบสำเร็จแต่ไม่มี tokenizerId'];
            }

            return ['ok' => true, 'tokenizer_id' => $tokenizer, 'http' => $res['http']];
        }

        return $res;
    }

    /**
     * ขั้น 3: confirm — ตัดเงินจริง
     *
     * @return array{ok: bool, http?: int, code?: mixed, message?: string, transport_error?: bool}
     */
    public function confirm(string $tokenizerId): array
    {
        $res = $this->call('/v1/payment/transfer/fcd/credit/confirm', [
            'channelDateTime' => self::channelDateTime(),
            'tokenizerId' => $tokenizerId,
        ]);
        unset($res['json']);

        return $res;
    }

    /**
     * ขั้น 4: inquiry — ถามสถานะรายการ
     *
     * @return array{ok: bool, status?: string, error_code?: string|null, error_message?: string|null, http?: int, code?: mixed, message?: string}
     */
    public function inquiry(string $tokenizerId, \DateTimeInterface $from): array
    {
        $fromDate = \Illuminate\Support\Carbon::instance($from)->setTimezone('Asia/Bangkok')->startOfDay();
        $today = now('Asia/Bangkok')->startOfDay();
        // SCB: ช่วงค้นหาไม่เกิน 3 วัน
        $to = $fromDate->copy()->addDays(2)->min($today)->max($fromDate);

        $res = $this->call('/v1/payment/transfer/fcd/inquiry', [
            'channelDateTime' => self::channelDateTime(),
            'tokenizerId' => $tokenizerId,
            'dateFrom' => $fromDate->toDateString(),
            'dateTo' => $to->toDateString(),
        ]);

        if (! $res['ok']) {
            unset($res['json']);

            return $res;
        }

        $data = $res['json']['data'] ?? [];

        return [
            'ok' => true,
            'http' => $res['http'],
            'status' => (string) ($data['status'] ?? ''),
            'error_code' => isset($data['code']) ? (string) $data['code'] : null,
            'error_message' => isset($data['description']) ? (string) $data['description'] : null,
        ];
    }

    /**
     * ยิง endpoint ที่ต้องใช้ token (token หมดอายุ → ขอใหม่ 1 ครั้ง)
     *
     * @param  array<string, mixed>  $body
     * @return array{ok: bool, json?: array<string, mixed>, http?: int, code?: mixed, message?: string, transport_error?: bool}
     */
    protected function call(string $path, array $body, bool $retried = false): array
    {
        $token = $this->accessToken($retried);
        if (empty($token['ok'])) {
            // ขอ token ไม่ได้ = ยังไม่ได้ส่งคำสั่งไปธนาคาร
            return ['ok' => false, 'http' => $token['http'] ?? 0, 'code' => $token['code'] ?? null, 'message' => $token['message'] ?? 'ขอ token ไม่สำเร็จ', 'pre_send' => true];
        }

        try {
            $resp = $this->http()
                ->withToken((string) $token['token'])
                ->withHeaders($this->baseHeaders())
                ->post($this->baseUrl().$path, $body);
        } catch (\Throwable $e) {
            Log::warning('ScbPayoutClient: เรียก SCB ไม่สำเร็จ', ['path' => $path, 'error' => $e->getMessage()]);

            // ส่งไปแล้วหรือยังไม่รู้ (timeout ระหว่างรอคำตอบ) — ผู้เรียกต้องถือว่า "ไม่รู้ผล"
            return ['ok' => false, 'http' => 0, 'code' => null, 'message' => 'เชื่อมต่อ SCB ไม่ได้: '.$e->getMessage(), 'transport_error' => true];
        }

        // token ถูกยกเลิกก่อนหมดอายุ → ขอใหม่แล้วลองอีกครั้ง (ธนาคารปฏิเสธที่ชั้น auth = ยังไม่ได้ประมวลผลรายการ)
        if ($resp->status() === 401 && ! $retried && in_array((int) $resp->json('status.code'), [9100, 9500], true)) {
            return $this->call($path, $body, true);
        }

        $code = $resp->json('status.code');
        if ($resp->successful() && (int) $code === 1000) {
            return ['ok' => true, 'json' => $resp->json() ?? [], 'http' => $resp->status(), 'code' => $code];
        }

        return [
            'ok' => false,
            'http' => $resp->status(),
            'code' => $code,
            'message' => $this->describe($resp),
            'json' => $resp->json() ?? [],
        ];
    }

    protected function describe(Response $resp): string
    {
        $desc = (string) $resp->json('status.description', '');
        $code = $resp->json('status.code');

        return trim(($desc !== '' ? $desc : 'HTTP '.$resp->status()).($code !== null ? " (code {$code})" : ''));
    }
}
