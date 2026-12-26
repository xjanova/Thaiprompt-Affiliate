<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * แจ้ง TPIX TRADE ว่าผล KYC ของสมาชิกคนหนึ่งเปลี่ยน (อนุมัติ / ปฏิเสธ / ให้ทำใหม่).
 *
 * ส่งแค่ "sub" — ไม่มีชื่อ เลขบัตร หรือผลอนุมัติในข้อความเลย
 * TPIX ถามผลจริงกลับมาที่ /api/oauth/kyc ด้วย token ของสมาชิกคนนั้น (สิทธิ์ที่สมาชิกกดอนุญาตเอง)
 * ใครดักข้อความนี้ได้ก็ไม่ได้ข้อมูลส่วนบุคคลอะไร · ปลอมลายเซ็นไม่ได้ถ้าไม่มี secret
 *
 * ลายเซ็น: X-Thaiprompt-Signature = "sha256=" . HMAC_SHA256(secret, "{timestamp}.{body}")
 *
 * แจ้งเฉพาะสมาชิกที่มี token ของ client TPIX ที่ยังไม่ถูกเพิกถอน — คนที่ไม่เคยเชื่อมกับ TPIX ไม่ต้องรู้
 * ส่งไม่สำเร็จ = ลองใหม่ 3 รอบ แล้วปล่อย (TPIX ถามเองทุก 10 นาทีอยู่แล้ว)
 */
class NotifyTpixKycChanged implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue('default');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public static function enabled(): bool
    {
        return filled(config('services.tpix_kyc_webhook.secret')) && filled(config('services.tpix_kyc_webhook.url'));
    }

    /** สมาชิกคนนี้เคยอนุญาตให้ TPIX อ่านผล KYC และยังไม่ถูกเพิกถอน */
    public static function linkedToTpix(int $userId): bool
    {
        return DB::table('oauth_access_tokens')
            ->where('user_id', $userId)
            ->where('client_id', (string) config('services.tpix_kyc_webhook.client_id'))
            ->where('revoked', false)
            ->exists()
            || DB::table('oauth_refresh_tokens')
                ->join('oauth_access_tokens', 'oauth_access_tokens.id', '=', 'oauth_refresh_tokens.access_token_id')
                ->where('oauth_access_tokens.user_id', $userId)
                ->where('oauth_access_tokens.client_id', (string) config('services.tpix_kyc_webhook.client_id'))
                ->where('oauth_refresh_tokens.revoked', false)
                ->where('oauth_refresh_tokens.expires_at', '>', now())
                ->exists();
    }

    public function handle(): void
    {
        if (! self::enabled() || ! self::linkedToTpix($this->userId)) {
            return;
        }

        $body = json_encode(['event' => 'kyc.status_changed', 'sub' => (string) $this->userId], JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, (string) config('services.tpix_kyc_webhook.secret'));

        $response = Http::connectTimeout(5)
            ->timeout(20)
            ->acceptJson()
            ->withHeaders([
                'X-Thaiprompt-Timestamp' => $timestamp,
                'X-Thaiprompt-Signature' => $signature,
            ])
            ->withBody($body, 'application/json')
            ->post((string) config('services.tpix_kyc_webhook.url'));

        if ($response->successful()) {
            return;
        }

        // 401 = secret สองฝั่งไม่ตรง — ลองซ้ำก็ไม่ผ่าน
        if ($response->status() === 401) {
            Log::warning('TPIX KYC webhook rejected (secret mismatch?)', ['user_id' => $this->userId]);

            return;
        }

        throw new RuntimeException('TPIX KYC webhook failed with HTTP '.$response->status());
    }
}
