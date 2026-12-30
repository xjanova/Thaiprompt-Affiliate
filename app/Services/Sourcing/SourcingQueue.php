<?php

namespace App\Services\Sourcing;

use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Services\Marketplace\LazadaDealFinds;
use App\Services\RiderNotificationService;
use App\Support\SourcingSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * คิวงานระหว่างเว็บกับส่วนขยายใน Chrome
 *
 * งานถูกยืมทีละชิ้นพร้อมรหัสยืม (lease) — เครื่องดับกลางทาง พอหมดเวลายืมงานกลับเข้าคิวเอง ผลที่ส่งมาช้ากว่านั้นถูกทิ้ง
 */
class SourcingQueue
{
    public const LEASE_SECONDS = 120;

    /** สั่งซื้อผ่านหลายหน้า: สมุดที่อยู่ สินค้า สรุปยอด */
    public const ORDER_LEASE_SECONDS = 300;

    private const MAX_ATTEMPTS = 3;

    /** ลองเองไม่ผ่านถึงครั้งนี้ (ราว 6 ชั่วโมง) จึงขอให้คนช่วย */
    private const ALERT_TRIES = 3;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extra
     */
    public function push(string $platform, string $type, string $origin, array $payload, int $priority, array $extra = []): SourcingJob
    {
        return SourcingJob::create($extra + [
            'public_id' => (string) Str::uuid(),
            'platform' => $platform,
            'type' => $type,
            'origin' => $origin,
            'status' => 'queued',
            'priority' => $priority,
            'payload' => $payload,
        ]);
    }

    public static function leaseSeconds(SourcingJob $job): int
    {
        return $job->type === SourcingJob::ORDER ? self::ORDER_LEASE_SECONDS : self::LEASE_SECONDS;
    }

    /**
     * @param  bool  $trial  ลองหลังพักเพราะถูกขอยืนยันตัวตน: ห้ามใช้หน้าสั่งซื้อหรือหน้าคำสั่งซื้อเป็นตัวลอง
     */
    public function claim(SourcingWorker $worker, bool $trial = false): ?SourcingJob
    {
        // งานเบื้องหลังเดินช้า ๆ ไม่เปิดหน้าต้นทางถี่ — งานที่ลูกค้าหรือแอดมินรออยู่ไม่ต้องรอจังหวะนี้
        $key = 'sourcing:background:'.$worker->id;
        $resting = Cache::has($key);

        $job = DB::transaction(function () use ($worker, $resting, $trial) {
            $job = SourcingJob::where('status', 'queued')
                ->when($resting, fn ($q) => $q->where('priority', '<', SourcingJob::PRIORITY_SOON))
                // งานที่ผูกกับเครื่องหนึ่ง เครื่องอื่นรับแทนไม่ได้
                ->where(fn ($q) => $q->whereNull('for_worker_id')->orWhere('for_worker_id', $worker->id))
                ->when($trial || ! $worker->canBuy(), fn ($q) => $q->whereNotIn('type', [SourcingJob::ORDER, SourcingJob::TRACK]))
                ->orderBy('priority')->orderBy('id')->lockForUpdate()->first();
            if (! $job) {
                return null;
            }
            $job->forceFill([
                'status' => 'leased',
                'worker_id' => $worker->id,
                'lease' => Str::random(40),
                'leased_until' => now()->addSeconds(self::leaseSeconds($job)),
                'attempts' => $job->attempts + 1,
            ])->save();

            return $job;
        });

        if ($job && $job->priority >= SourcingJob::PRIORITY_SOON && ($gap = SourcingSettings::get('page_gap_seconds')) > 0) {
            // เพิ่งถูกขอยืนยันตัวตนใน 24 ชั่วโมง เดินช้าลงเท่าตัว
            $gap *= $worker->slow_until?->isFuture() ? 2 : 1;
            // บวกเวลาสุ่มเล็กน้อย ไม่ให้เปิดหน้าตรงจังหวะเดิมทุกครั้ง
            Cache::put($key, true, $gap + random_int(0, intdiv($gap, 4)));
        }

        return $job;
    }

    /**
     * รับผลงาน — คืน false = รหัสยืมไม่ตรงหรือหมดเวลาแล้ว (ส่งซ้ำ/ส่งช้า) ไม่ทำอะไร
     *
     * @param  array<string, mixed>|null  $data
     */
    public function finish(SourcingWorker $worker, string $publicId, string $lease, bool $ok, ?array $data, ?string $code, ?string $message): bool
    {
        // เปลี่ยนสถานะแบบมีเงื่อนไขในคำสั่งเดียว ผลที่ส่งมาซ้ำจึงประมวลผลครั้งเดียว
        $taken = SourcingJob::where('public_id', $publicId)->where('worker_id', $worker->id)
            ->where('status', 'leased')->where('lease', $lease)
            ->update(['status' => 'processing', 'leased_until' => now()->addSeconds(self::LEASE_SECONDS)]);
        if ($taken !== 1) {
            return false;
        }
        $job = SourcingJob::where('public_id', $publicId)->firstOrFail();

        if (! $ok) {
            $this->fail($job, $code ?: 'unknown', $message);

            return true;
        }

        $this->process($job, $data ?? []);

        return true;
    }

    /**
     * ใช้ข้อมูลที่อ่านมาแล้ว ผลอยู่ใน $job->status (done หรือ failed/queued)
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $retry  เว็บสะดุดเองให้กลับเข้าคิวลองใหม่ไหม
     */
    public function process(SourcingJob $job, array $data, bool $retry = true): void
    {
        try {
            $summary = app(SourcingResults::class)->handle($job, $data);
            $job->update(['status' => 'done', 'result' => $summary, 'finished_at' => now(), 'error_code' => null, 'error_message' => null]);
        } catch (SourcingException $e) {
            $this->fail($job, 'rejected', $e->getMessage(), false);
        } catch (\Throwable $e) {
            Log::error('Sourcing: ประมวลผลงานไม่สำเร็จ', ['job' => $job->id, 'type' => $job->type, 'error' => $e->getMessage()]);
            $this->fail($job, 'server', 'เว็บประมวลผลไม่สำเร็จ รายละเอียดอยู่ใน log', $retry);
        }

        if ($job->status === 'done' && $job->origin === SourcingJob::ORIGIN_DEAL) {
            app(LazadaDealFinds::class)->settled();
        }
    }

    /** งานที่เครื่องรับไปแล้วเงียบ → กลับเข้าคิว · ครบจำนวนครั้ง → ล้มเหลว */
    public function releaseExpired(): int
    {
        $jobs = SourcingJob::whereIn('status', ['leased', 'processing'])->where('leased_until', '<', now())->limit(100)->get();
        foreach ($jobs as $job) {
            $this->fail($job, 'timeout', 'เครื่องรับงานไปแล้วไม่ตอบกลับ');
        }

        return $jobs->count();
    }

    /**
     * สถานะหน้ายืนยันตัวตนของเครื่อง — เครื่องพักแล้วลองใหม่เอง เราไม่แก้หรือหลบหน้านี้
     *
     * แจ้งแอดมินเฉพาะเมื่อจำเป็น: มีลูกค้าจ่ายเงินรออยู่ หรือลองเองแล้วยังไม่ผ่านหลายรอบ
     *
     * @param  int|null  $tries  ถูกถามครั้งที่เท่าไร (null = ส่วนขยายรุ่นเก่าที่ลองเองไม่เป็น ต้องให้คนช่วยเสมอ)
     * @param  int|null  $retryIn  อีกกี่วินาทีจะลองเอง
     */
    public function markCaptcha(SourcingWorker $worker, bool $captcha, ?string $url, ?int $tries = null, ?int $retryIn = null): void
    {
        if (! $captcha) {
            $worker->fill(['captcha' => false, 'captcha_url' => null, 'captcha_tries' => 0, 'captcha_since' => null, 'captcha_retry_at' => null]);

            return;
        }

        $entered = ! $worker->captcha;
        $again = $tries !== null && $tries > $worker->captcha_tries;
        $retryAt = $retryIn === null ? null : now()->addSeconds($retryIn);
        $waiting = $entered || $again ? SourcingPurchase::open()->count() : 0;
        if (($entered && ($tries === null || $waiting > 0)) || ($again && $tries >= self::ALERT_TRIES)) {
            app(RiderNotificationService::class)->notifyAdmins(
                'Lazada ขอให้ยืนยันตัวตน',
                "เครื่อง {$worker->name} พักงานอยู่".($waiting > 0 ? " และมีของที่ลูกค้าจ่ายแล้วรอสั่ง {$waiting} รายการ" : '')
                .($retryAt ? ' จะลองใหม่เองเวลา '.$retryAt->copy()->timezone('Asia/Bangkok')->format('H:i').' น.' : '')
                .' ถ้าอยากให้ทำต่อทันที เปิด Chrome บนเครื่องนั้น ยืนยันให้ผ่าน แล้วกด "แก้แล้ว ทำงานต่อ" ที่ไอคอนส่วนขยาย',
                [], route('admin.lazada-hub.sourcing.index'), 'sourcing_alert'
            );
        }

        $worker->fill([
            'captcha' => true,
            'captcha_url' => mb_substr((string) $url, 0, 500),
            'captcha_tries' => $tries ?? 0,
            'captcha_since' => $worker->captcha_since ?? now(),
            'captcha_retry_at' => $retryAt,
            'slow_until' => $entered || $again ? now()->addDay() : $worker->slow_until,
        ]);
    }

    /**
     * @return array{paused: bool, min_gap_ms: int, page_timeout_ms: int}
     */
    public static function config(): array
    {
        return [
            // พักเฉพาะการนำเข้าอัตโนมัติทำที่ตัววางแผน — งานตรวจราคาของที่ขายอยู่ต้องเดินต่อเสมอ
            'paused' => false,
            'min_gap_ms' => (int) config('sourcing.min_gap_ms'),
            'page_timeout_ms' => (int) config('sourcing.page_timeout_ms'),
        ];
    }

    public function fail(SourcingJob $job, string $code, ?string $message, bool $retry = true): void
    {
        $final = ! $retry || in_array($code, ['app_only', 'not_found', 'unsupported', 'login'], true)
            || ($code !== 'captcha' && $job->attempts >= self::MAX_ATTEMPTS)
            // หน้าที่ขอยืนยันตัวตนทุกครั้งต้องไม่วนไม่รู้จบ
            || ($code === 'captcha' && $job->created_at->lt(now()->subDay()))
            // งานสั่งซื้อห้ามวนเอง SourcingBuyer ตัดสินว่าลองใหม่ได้ไหม
            || $job->type === SourcingJob::ORDER
            // งานที่ลูกค้ารออยู่ ค้างนานแล้วไม่ต้องทำต่อ
            || ($job->origin === SourcingJob::ORIGIN_EVE && $job->created_at->lt(now()->subMinutes(5)));

        $job->update([
            'status' => $final ? 'failed' : 'queued',
            'priority' => $code === 'captcha' ? min(90, $job->priority + 10) : $job->priority,
            'attempts' => $code === 'captcha' ? max(0, $job->attempts - 1) : $job->attempts,
            'lease' => null,
            'leased_until' => null,
            'error_code' => mb_substr($code, 0, 40),
            'error_message' => mb_substr((string) $message, 0, 300),
            'finished_at' => $final ? now() : null,
        ]);

        if ($final && $job->type === SourcingJob::PRODUCT) {
            app(SourcingResults::class)->productFailed($job, $code);
        }
        if ($final && $job->type === SourcingJob::TRACK) {
            app(SourcingTracking::class)->failed($job, $message);
        }
        if ($job->type === SourcingJob::ORDER) {
            app(SourcingBuyer::class)->failed($job, $code, $message);
        }
        if ($final && $job->origin === SourcingJob::ORIGIN_DEAL) {
            app(LazadaDealFinds::class)->settled();
        }
    }
}
