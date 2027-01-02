<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 🐝 (2027-01-02) บัญชีถูกลบ → ให้ชุมชน "รังไทยพร้อม" ลบโปรไฟล์ เรื่อง ความคิดเห็น และรูปของคนนั้นด้วย
 *
 * ส่งแค่ "sub" (users.id) ให้ทุกบัญชีที่ลบ ชุมชนไม่รู้จักรหัสนี้ก็ตอบสำเร็จเฉยๆ
 * (ไม่เช็กจาก token เพราะ token เก่าถูกล้างเป็นระยะ จะทำให้คนที่เคยใช้ตกหล่น)
 *
 * ลายเซ็น: X-TP-Signature = HMAC_SHA256(secret, "{X-TP-Time}.{body}")
 * ส่งไม่สำเร็จ = ลองใหม่ยาวถึง 2 วัน แล้วค้างใน failed_jobs ให้ทีมงานสั่งซ้ำ เพราะเป็นคำขอลบข้อมูลตามกฎหมาย
 */
class NotifyHiveAccountDeleted implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 7;

    public int $timeout = 30;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue('default');
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 300, 3600, 21600, 43200, 86400];
    }

    public static function enabled(): bool
    {
        return filled(config('services.hive.webhook_secret')) && filled(config('services.hive.url'));
    }

    public function handle(): void
    {
        if (! self::enabled()) {
            return;
        }

        $body = json_encode(['sub' => (string) $this->userId]);
        $time = (string) time();

        $response = Http::connectTimeout(5)
            ->timeout(20)
            ->acceptJson()
            ->withHeaders([
                'X-TP-Time' => $time,
                'X-TP-Signature' => hash_hmac('sha256', $time.'.'.$body, (string) config('services.hive.webhook_secret')),
            ])
            ->withBody($body, 'application/json')
            ->post(rtrim((string) config('services.hive.url'), '/').'/internal/tp/account-deleted');

        if (! $response->successful()) {
            throw new RuntimeException('Hive account-deleted webhook failed with HTTP '.$response->status());
        }
    }
}
