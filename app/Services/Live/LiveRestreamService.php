<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use App\Models\LiveRestreamDestination;
use App\Models\LiveRestreamPass;
use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ส่งต่อไลฟ์ (restream) ไป Facebook / YouTube / TikTok + เก็บค่าบริการจากกระเป๋าเงินของร้าน
 *
 * ร้านวาง URL + คีย์ของแพลตฟอร์มปลายทางเอง (คีย์เข้ารหัส) → Cloudflare Stream ส่งภาพต่อให้
 * โหมดคิดเงิน (แอดมินเลือก): free = ไม่คิด / per_minute = บาทต่อนาทีต่อปลายทาง / pass = แพ็กรายเดือน
 * per_minute คิดย้อนหลังเป็นก้อน (ทุก BLOCK_MINUTES นาที) และตอนหยุด — เงินไม่พอ = หยุดส่งต่อ ไลฟ์หลักไม่หยุด
 */
class LiveRestreamService
{
    /** คิดเงินครั้งละกี่นาที (กันรายการกระเป๋าเงินถี่เกิน) */
    public const BLOCK_MINUTES = 10;

    public const WALLET_REFERENCE_OUTPUT = 'live_session_output';

    public const WALLET_REFERENCE_PASS = 'live_restream_pass';

    /** ค่าเริ่มต้นของ URL เซิร์ฟเวอร์แต่ละแพลตฟอร์ม (TikTok เปลี่ยนทุกไลฟ์ ร้านต้องวางเอง) */
    public const PLATFORM_DEFAULT_URLS = [
        'facebook' => 'rtmps://live-api-s.facebook.com:443/rtmp/',
        'youtube' => 'rtmp://a.rtmp.youtube.com/live2',
        'tiktok' => '',
        'custom' => '',
    ];

    public function __construct(
        private readonly LiveSettings $settings,
        private readonly CloudflareStreamService $cloudflare,
        private readonly WalletService $wallets,
    ) {}

    // =====================================================
    // ปลายทางที่ร้านบันทึกไว้
    // =====================================================

    /**
     * @return Collection<int, LiveRestreamDestination>
     */
    public function destinations(VendorStore $store): Collection
    {
        return LiveRestreamDestination::where('store_id', $store->id)->orderBy('id')->get();
    }

    /**
     * เพิ่มหรือแก้ปลายทาง (ไม่ส่ง stream_key ตอนแก้ = ใช้คีย์เดิม)
     *
     * @param  array{platform?: string, label?: string, rtmp_url?: string, stream_key?: string|null, is_active?: bool}  $data
     *
     * @throws LiveException RESTREAM_DISABLED|VALIDATION_ERROR|RESTREAM_LIMIT
     */
    public function saveDestination(VendorStore $store, array $data, ?LiveRestreamDestination $destination = null): LiveRestreamDestination
    {
        $this->assertEnabled();

        if ($destination && (int) $destination->store_id !== (int) $store->id) {
            throw LiveException::make(LiveException::LIVE_NOT_FOUND, 'ไม่พบปลายทางนี้', 404);
        }

        $platform = (string) ($data['platform'] ?? $destination?->platform ?? '');
        if (! in_array($platform, LiveRestreamDestination::PLATFORMS, true)) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'กรุณาเลือกแพลตฟอร์มปลายทาง', 422);
        }

        $url = trim((string) ($data['rtmp_url'] ?? $destination?->rtmp_url ?? ''));
        if ($url === '') {
            $url = self::PLATFORM_DEFAULT_URLS[$platform];
        }
        $this->assertRtmpUrl($url);

        $key = trim((string) ($data['stream_key'] ?? ''));
        if ($key === '' && ! $destination) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'กรุณาวางคีย์สตรีม (stream key) ของปลายทาง', 422);
        }
        if ($key !== '' && (mb_strlen($key) > 500 || preg_match('/\s/u', $key))) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'คีย์สตรีมไม่ถูกต้อง (ห้ามมีช่องว่าง)', 422);
        }

        if (! $destination && LiveRestreamDestination::where('store_id', $store->id)->count() >= 10) {
            throw LiveException::make(LiveException::RESTREAM_LIMIT, 'บันทึกปลายทางได้สูงสุด 10 รายการ กรุณาลบรายการที่ไม่ใช้ก่อน', 422);
        }

        $label = trim(strip_tags((string) ($data['label'] ?? $destination?->label ?? '')));
        if ($label === '') {
            $label = ['facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'custom' => 'ปลายทางอื่น'][$platform];
        }

        $destination ??= new LiveRestreamDestination(['store_id' => $store->id]);
        $destination->fill([
            'platform' => $platform,
            'label' => mb_substr($label, 0, 100),
            'rtmp_url' => $url,
            'is_active' => (bool) ($data['is_active'] ?? $destination->is_active ?? true),
        ]);
        if ($key !== '') {
            $destination->stream_key = $key;
        }
        $destination->save();

        return $destination;
    }

    public function deleteDestination(VendorStore $store, int $destinationId): void
    {
        LiveRestreamDestination::where('store_id', $store->id)->whereKey($destinationId)->delete();
    }

    // =====================================================
    // ค่าบริการ
    // =====================================================

    /**
     * ข้อมูลค่าบริการส่งต่อของร้าน (แสดงก่อนเริ่มไลฟ์)
     *
     * @return array<string, mixed>
     */
    public function billingInfo(VendorStore $store, ?User $owner = null): array
    {
        $mode = $this->settings->restreamBillingMode();
        $pass = $this->activePass($store);
        $owner ??= User::find($store->user_id);

        return [
            'enabled' => $this->settings->restreamEnabled(),
            'mode' => $mode,
            'rate_per_minute' => $mode === LiveSettings::BILLING_PER_MINUTE ? $this->settings->restreamRatePerMinute() : 0.0,
            'block_minutes' => self::BLOCK_MINUTES,
            'pass_price' => $mode === LiveSettings::BILLING_PASS ? $this->settings->restreamPassPrice() : 0.0,
            'pass_days' => $this->settings->restreamPassDays(),
            'pass_expires_at' => $pass?->expires_at?->toIso8601String(),
            'has_pass' => $pass !== null,
            'max_targets' => $this->settings->restreamMaxTargets(),
            'wallet_balance' => $owner ? round((float) $this->wallets->getOrCreateWallet($owner)->balance, 2) : 0.0,
        ];
    }

    public function activePass(VendorStore $store): ?LiveRestreamPass
    {
        return LiveRestreamPass::where('store_id', $store->id)
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->first();
    }

    /**
     * ซื้อแพ็กส่งต่อด้วยกระเป๋าเงิน (ต่ออายุ = นับต่อจากวันหมดอายุเดิม)
     *
     * @throws LiveException RESTREAM_DISABLED|LIVE_INVALID_STATE|INSUFFICIENT_BALANCE
     */
    public function buyPass(VendorStore $store, User $buyer): LiveRestreamPass
    {
        $this->assertEnabled();

        if ($this->settings->restreamBillingMode() !== LiveSettings::BILLING_PASS) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ตอนนี้ยังไม่เปิดขายแพ็กส่งต่อไลฟ์', 422);
        }

        $price = $this->settings->restreamPassPrice();
        $days = $this->settings->restreamPassDays();

        return DB::transaction(function () use ($store, $buyer, $price, $days) {
            // ล็อกร้าน: กดซื้อ 2 ครั้งพร้อมกันต้องต่อคิว ไม่ได้ช่วงเวลาซ้อนกัน
            VendorStore::whereKey($store->id)->lockForUpdate()->first();

            $current = $this->activePass($store);
            $startsAt = $current ? $current->expires_at->copy() : now();

            $pass = LiveRestreamPass::create([
                'store_id' => $store->id,
                'user_id' => $buyer->id,
                'price' => $price,
                'days' => $days,
                'starts_at' => $startsAt,
                'expires_at' => $startsAt->copy()->addDays($days),
            ]);

            if ($price > 0) {
                $wallet = $this->lockedWallet($buyer);
                if (round((float) $wallet->balance, 2) < $price) {
                    throw LiveException::make(LiveException::INSUFFICIENT_BALANCE, 'ยอดเงินในกระเป๋าไม่พอสำหรับแพ็กส่งต่อไลฟ์', 422, [
                        'required' => $price,
                        'available' => round((float) $wallet->balance, 2),
                    ]);
                }

                try {
                    $tx = $this->wallets->deductForService(
                        $wallet,
                        $price,
                        "ค่าแพ็กส่งต่อไลฟ์ {$days} วัน",
                        self::WALLET_REFERENCE_PASS,
                        (int) $pass->id,
                        ['store_id' => (int) $store->id]
                    );
                } catch (LiveException $e) {
                    throw $e;
                } catch (\Exception $e) {
                    // WalletService โยน Exception ดิบ (กระเป๋าถูกระงับ ฯลฯ) — ไม่ส่งข้อความดิบให้ผู้ใช้
                    Log::warning('Live restream pass: wallet charge failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

                    throw LiveException::make(LiveException::INSUFFICIENT_BALANCE, 'ตัดเงินจากกระเป๋าไม่สำเร็จ กรุณาตรวจสอบกระเป๋าเงินของคุณ', 422);
                }
                $pass->forceFill(['wallet_transaction_id' => $tx->id])->save();
            }

            return $pass;
        });
    }

    // =====================================================
    // ส่งต่อของไลฟ์แต่ละครั้ง
    // =====================================================

    /**
     * ตรวจว่าร้านเริ่มส่งต่อ $count ปลายทางได้ (ก่อนเริ่มไลฟ์ — ไม่ผ่าน = ไม่เริ่มไลฟ์ ให้ร้านแก้ก่อน)
     *
     * @throws LiveException RESTREAM_DISABLED|RESTREAM_NOT_SUPPORTED|RESTREAM_LIMIT|RESTREAM_PASS_REQUIRED|INSUFFICIENT_BALANCE
     */
    public function assertCanStart(LiveSession $session, int $count): void
    {
        $this->assertEnabled();

        if (! $session->supportsRestream()) {
            throw LiveException::make(LiveException::RESTREAM_NOT_SUPPORTED, 'ไลฟ์แบบหน่วงต่ำ (WebRTC) ส่งต่อไปแพลตฟอร์มอื่นไม่ได้ กรุณาเลือกโหมดมาตรฐาน', 422);
        }

        $active = LiveSessionOutput::where('live_session_id', $session->id)
            ->whereIn('status', [LiveSessionOutput::STATUS_PENDING, LiveSessionOutput::STATUS_ACTIVE])
            ->count();
        $max = $this->settings->restreamMaxTargets();
        if ($active + $count > $max) {
            throw LiveException::make(LiveException::RESTREAM_LIMIT, "ส่งต่อได้สูงสุด {$max} ปลายทางต่อไลฟ์", 422, ['max_targets' => $max]);
        }

        $mode = $this->settings->restreamBillingMode();
        $store = $session->store;

        if ($mode === LiveSettings::BILLING_PASS && (! $store || ! $this->activePass($store))) {
            throw LiveException::make(LiveException::RESTREAM_PASS_REQUIRED, 'ต้องมีแพ็กส่งต่อไลฟ์ที่ยังไม่หมดอายุก่อน', 402);
        }

        if ($mode === LiveSettings::BILLING_PER_MINUTE) {
            $rate = $this->settings->restreamRatePerMinute();
            $need = round($rate * self::BLOCK_MINUTES * $count, 2);
            $owner = User::find($session->user_id);
            $balance = $owner ? round((float) $this->wallets->getOrCreateWallet($owner)->balance, 2) : 0.0;

            if ($need > 0 && $balance < $need) {
                throw LiveException::make(
                    LiveException::INSUFFICIENT_BALANCE,
                    'ยอดเงินในกระเป๋าไม่พอสำหรับส่งต่อไลฟ์ ต้องมีอย่างน้อย ฿'.number_format($need, 2),
                    422,
                    ['required' => $need, 'available' => $balance]
                );
            }
        }
    }

    /**
     * เริ่มส่งต่อไปยังปลายทางที่เลือก (ไลฟ์ต้องมีช่องรับภาพแล้ว)
     * ปลายทางไหนเริ่มไม่ได้ = บันทึกเป็น failed แล้วทำตัวถัดไป ไม่ทำให้ไลฟ์หลักล้ม
     *
     * @param  array<int, int|string>  $destinationIds
     * @return Collection<int, LiveSessionOutput>
     *
     * @throws LiveException ตาม assertCanStart
     */
    public function startOutputs(LiveSession $session, array $destinationIds): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $destinationIds))));
        if ($ids === []) {
            return collect();
        }

        $already = LiveSessionOutput::where('live_session_id', $session->id)
            ->whereIn('status', [LiveSessionOutput::STATUS_PENDING, LiveSessionOutput::STATUS_ACTIVE])
            ->pluck('destination_id')
            ->all();
        $ids = array_values(array_diff($ids, array_map('intval', $already)));

        $destinations = LiveRestreamDestination::where('store_id', $session->store_id)
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
        if ($destinations->isEmpty()) {
            return collect();
        }

        $this->assertCanStart($session, $destinations->count());

        $mode = $this->settings->restreamBillingMode();
        $rate = $mode === LiveSettings::BILLING_PER_MINUTE ? $this->settings->restreamRatePerMinute() : 0.0;
        $outputs = collect();

        foreach ($destinations as $destination) {
            $output = new LiveSessionOutput([
                'live_session_id' => $session->id,
                'destination_id' => $destination->id,
                'platform' => $destination->platform,
                'label' => $destination->label,
            ]);
            $output->forceFill(['billing_mode' => $mode, 'rate_per_minute' => $rate, 'status' => LiveSessionOutput::STATUS_PENDING])->save();

            try {
                $uid = $this->cloudflare->createOutput((string) $session->cf_input_uid, (string) $destination->rtmp_url, (string) $destination->stream_key);
                $output->forceFill([
                    'cf_output_uid' => $uid,
                    'status' => LiveSessionOutput::STATUS_ACTIVE,
                    'started_at' => now(),
                ])->save();
            } catch (LiveException $e) {
                $output->forceFill([
                    'status' => LiveSessionOutput::STATUS_FAILED,
                    'error' => mb_substr($e->getMessage(), 0, 255),
                    'stopped_at' => now(),
                ])->save();
            }

            $outputs->push($output);
        }

        return $outputs;
    }

    /**
     * หยุดส่งต่อ 1 ปลายทาง + คิดเงินส่วนที่เหลือ (เรียกซ้ำได้)
     */
    public function stopOutput(LiveSessionOutput $output, string $reason = 'manual', ?\Illuminate\Support\Carbon $at = null): LiveSessionOutput
    {
        // $at = เวลาที่ถือว่าหยุดจริง (เช่น สัญญาณภาพครั้งสุดท้าย) — คิดค่าบริการถึงเวลานั้น ไม่ใช่ถึงเวลาที่ระบบมาตรวจเจอ
        $stoppedAt = $at !== null && $at->lt(now()) ? $at : now();
        if ($output->started_at && $stoppedAt->lt($output->started_at)) {
            $stoppedAt = $output->started_at->copy();
        }

        $claimed = LiveSessionOutput::whereKey($output->id)
            ->whereIn('status', [LiveSessionOutput::STATUS_PENDING, LiveSessionOutput::STATUS_ACTIVE])
            ->update(['status' => LiveSessionOutput::STATUS_STOPPED, 'stopped_at' => $stoppedAt, 'stop_reason' => $reason]);

        $output->refresh();
        if ($claimed !== 1) {
            return $output;
        }

        if ($output->cf_output_uid) {
            $inputUid = (string) LiveSession::whereKey($output->live_session_id)->value('cf_input_uid');
            try {
                if ($inputUid !== '') {
                    $this->cloudflare->deleteOutput($inputUid, (string) $output->cf_output_uid);
                }
            } catch (\Throwable $e) {
                Log::warning('Live restream: delete output failed', ['output_id' => $output->id, 'error' => $e->getMessage()]);
            }
        }

        $this->settle($output, true);

        return $output->refresh();
    }

    public function stopAll(LiveSession $session, string $reason, ?\Illuminate\Support\Carbon $at = null): void
    {
        LiveSessionOutput::where('live_session_id', $session->id)
            ->whereIn('status', [LiveSessionOutput::STATUS_PENDING, LiveSessionOutput::STATUS_ACTIVE])
            ->get()
            ->each(fn (LiveSessionOutput $output) => $this->stopOutput($output, $reason, $at));
    }

    /**
     * คิดเงินนาทีที่ยังไม่ได้คิด (โหมด per_minute)
     *
     * ระหว่างไลฟ์: คิดเมื่อค้างครบ BLOCK_MINUTES · เงินไม่พอ = คิดเท่าที่พอแล้วหยุดส่งต่อ
     * ตอนหยุด ($final): ปัดเศษนาทีขึ้น คิดเท่าที่กระเป๋ามี
     *
     * @return float ยอดที่ตัดรอบนี้
     */
    public function settle(LiveSessionOutput $output, bool $final = false): float
    {
        if ($output->billing_mode !== LiveSettings::BILLING_PER_MINUTE || (float) $output->rate_per_minute <= 0 || ! $output->started_at) {
            return 0.0;
        }

        $stopForBalance = false;

        $charged = DB::transaction(function () use ($output, $final, &$stopForBalance) {
            /** @var LiveSessionOutput|null $row */
            $row = LiveSessionOutput::whereKey($output->id)->lockForUpdate()->first();
            if (! $row || ! $row->started_at) {
                return 0.0;
            }
            if (! $final && $row->status !== LiveSessionOutput::STATUS_ACTIVE) {
                return 0.0;
            }

            $end = $row->stopped_at ?? now();
            $seconds = max(0, $end->getTimestamp() - $row->started_at->getTimestamp());
            $elapsed = $final ? (int) ceil($seconds / 60) : (int) floor($seconds / 60);
            $due = $elapsed - (int) $row->billed_minutes;

            if ($due <= 0 || (! $final && $due < self::BLOCK_MINUTES)) {
                return 0.0;
            }

            $rate = round((float) $row->rate_per_minute, 2);
            $owner = User::find((int) LiveSession::whereKey($row->live_session_id)->value('user_id'));
            if (! $owner) {
                return 0.0;
            }

            $wallet = $this->lockedWallet($owner);
            $affordable = (int) floor(round((float) $wallet->balance, 2) / $rate);
            $minutes = min($due, max(0, $affordable));
            $stopForBalance = ! $final && $minutes < $due;

            if ($minutes <= 0) {
                return 0.0;
            }

            $amount = round($minutes * $rate, 2);
            $this->wallets->deductForService(
                $wallet,
                $amount,
                "ค่าส่งต่อไลฟ์ไป {$row->label} {$minutes} นาที",
                self::WALLET_REFERENCE_OUTPUT,
                (int) $row->id,
                ['live_session_id' => (int) $row->live_session_id, 'minutes' => $minutes, 'rate' => $rate]
            );

            $row->forceFill([
                'billed_minutes' => (int) $row->billed_minutes + $minutes,
                'fee_amount' => round((float) $row->fee_amount + $amount, 2),
            ])->save();

            return $amount;
        });

        if ($stopForBalance) {
            // เงินไม่พอจ่ายก้อนถัดไป → หยุดส่งต่อปลายทางนี้ (ไลฟ์หลักยังออกอากาศต่อ)
            $this->stopOutput($output->refresh(), 'insufficient_balance');
        }

        return (float) $charged;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * @throws LiveException RESTREAM_DISABLED
     */
    private function assertEnabled(): void
    {
        if (! $this->settings->restreamEnabled()) {
            throw LiveException::make(LiveException::RESTREAM_DISABLED, 'ยังไม่เปิดให้ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น', 403);
        }
    }

    /**
     * @throws LiveException VALIDATION_ERROR
     */
    private function assertRtmpUrl(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (mb_strlen($url) > 500 || ! in_array($scheme, ['rtmp', 'rtmps'], true) || $host === '' || preg_match('/\s/u', $url)) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'URL เซิร์ฟเวอร์ต้องขึ้นต้นด้วย rtmp:// หรือ rtmps://', 422);
        }
    }

    private function lockedWallet(User $user): Wallet
    {
        $wallet = $this->wallets->getOrCreateWallet($user);

        return Wallet::whereKey($wallet->id)->lockForUpdate()->first() ?? $wallet;
    }
}
