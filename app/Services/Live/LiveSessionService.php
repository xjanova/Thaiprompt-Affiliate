<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use App\Jobs\NotifyLiveFollowers;
use App\Models\LiveSession;
use App\Models\LiveSessionProduct;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * วงจรชีวิตของไลฟ์: สร้าง/แก้ → เตรียมช่องส่งภาพ → เริ่ม → จบ + จัดการสินค้าในไลฟ์
 *
 * สิทธิ์: ผู้เรียก (controller) ต้องยืนยันก่อนว่า $store เป็นร้านของผู้ใช้ — service นี้ตรวจซ้ำว่าไลฟ์เป็นของร้านนั้น
 */
class LiveSessionService
{
    public const MAX_PRODUCTS = 50;

    public const MAX_OPEN_SESSIONS = 20;

    public function __construct(
        private readonly LiveSettings $settings,
        private readonly CloudflareStreamService $cloudflare,
        private readonly LiveRestreamService $restream,
        private readonly LiveRealtime $realtime,
    ) {}

    /**
     * ร้านนี้ใช้ระบบไลฟ์ได้หรือไม่
     *
     * @throws LiveException LIVE_DISABLED|LIVE_NOT_ALLOWED
     */
    public function assertCanHost(VendorStore $store): void
    {
        if (! $this->settings->enabled()) {
            throw LiveException::make(LiveException::LIVE_DISABLED, 'ระบบไลฟ์สดยังไม่เปิดให้ใช้งาน', 403);
        }

        if (! $this->settings->storeAllowed($store)) {
            throw LiveException::make(LiveException::LIVE_NOT_ALLOWED, 'ร้านของคุณยังไม่ได้รับสิทธิ์ไลฟ์สด กรุณาติดต่อเจ้าหน้าที่', 403);
        }
    }

    /**
     * ไลฟ์ของร้านนี้ (ไม่ใช่ของร้าน = ไม่พบ)
     *
     * @throws LiveException LIVE_NOT_FOUND
     */
    public function findForStore(VendorStore $store, int $sessionId): LiveSession
    {
        $session = LiveSession::where('store_id', $store->id)->whereKey($sessionId)->first();
        if (! $session) {
            throw LiveException::make(LiveException::LIVE_NOT_FOUND, 'ไม่พบไลฟ์นี้', 404);
        }

        return $session;
    }

    /**
     * สร้างไลฟ์ใหม่ (สถานะ scheduled — ยังไม่ออกอากาศ)
     *
     * @param  array{title: string, description?: ?string, cover_image?: ?string, scheduled_at?: mixed, ingest_mode?: ?string, comments_enabled?: mixed}  $data
     *
     * @throws LiveException
     */
    public function create(VendorStore $store, User $host, array $data): LiveSession
    {
        $this->assertCanHost($store);

        $open = LiveSession::where('store_id', $store->id)
            ->whereIn('status', [LiveSession::STATUS_SCHEDULED, LiveSession::STATUS_LIVE])
            ->count();
        if ($open >= self::MAX_OPEN_SESSIONS) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'มีไลฟ์ที่ตั้งเวลาไว้มากเกินไป กรุณายกเลิกรายการที่ไม่ใช้ก่อน', 422);
        }

        return LiveSession::create([
            'store_id' => $store->id,
            'user_id' => $host->id,
            'status' => LiveSession::STATUS_SCHEDULED,
        ] + $this->cleanAttributes($data, true));
    }

    /**
     * แก้รายละเอียดไลฟ์ (จบแล้วแก้ไม่ได้ · กำลังไลฟ์เปลี่ยนโหมดส่งภาพ/เวลาไม่ได้)
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LiveException LIVE_INVALID_STATE
     */
    public function update(LiveSession $session, array $data): LiveSession
    {
        if ($session->isFinished()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้จบแล้ว แก้ไขไม่ได้', 409);
        }

        $attributes = $this->cleanAttributes($data, false);
        if ($session->isLive() || $session->cf_input_uid) {
            // ช่องส่งภาพถูกสร้างตามโหมดแล้ว เปลี่ยนโหมดทีหลังไม่ได้
            unset($attributes['ingest_mode']);
        }
        if ($session->isLive()) {
            unset($attributes['scheduled_at']);
        }

        $session->fill($attributes)->save();
        $this->realtime->push((int) $session->id, 'session.updated');

        return $session;
    }

    /**
     * เพิ่มหรือแก้สินค้าในไลฟ์ (ราคาไลฟ์ต้องถูกกว่าราคาปกติ)
     *
     * @param  array{live_price?: mixed, quota?: mixed, per_buyer_limit?: mixed, sort_order?: mixed}  $data
     *
     * @throws LiveException LIVE_INVALID_STATE|PRODUCT_NOT_ALLOWED|VALIDATION_ERROR
     */
    public function saveProduct(LiveSession $session, int $productId, array $data): LiveSessionProduct
    {
        if ($session->isFinished()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้จบแล้ว แก้ไขสินค้าไม่ได้', 409);
        }

        $product = Product::where('store_id', $session->store_id)->whereKey($productId)->first();
        if (! $product) {
            throw LiveException::make(LiveException::PRODUCT_NOT_ALLOWED, 'เลือกได้เฉพาะสินค้าของร้านคุณ', 422);
        }
        if ($reason = $product->purchaseBlockReason()) {
            throw LiveException::make(LiveException::PRODUCT_NOT_ALLOWED, "สินค้า \"{$product->name}\" ยังขายไม่ได้: {$reason}", 422);
        }

        $normal = round((float) $product->price, 2);
        $livePrice = $this->nullableNumber($data['live_price'] ?? null);
        if ($livePrice !== null) {
            $livePrice = round($livePrice, 2);
            if ($livePrice <= 0 || $livePrice >= $normal) {
                throw LiveException::make(
                    LiveException::VALIDATION_ERROR,
                    "ราคาไลฟ์ของ \"{$product->name}\" ต้องมากกว่า 0 และถูกกว่าราคาปกติ (฿".number_format($normal, 2).')',
                    422
                );
            }
        }

        $quota = $this->nullableInt($data['quota'] ?? null, 1, 1000000);
        $limit = $this->nullableInt($data['per_buyer_limit'] ?? null, 1, 999);

        $listing = DB::transaction(function () use ($session, $product, $livePrice, $quota, $limit, $data) {
            LiveSession::whereKey($session->id)->lockForUpdate()->first();

            $listing = LiveSessionProduct::where('live_session_id', $session->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (! $listing) {
                if (LiveSessionProduct::where('live_session_id', $session->id)->count() >= self::MAX_PRODUCTS) {
                    throw LiveException::make(LiveException::VALIDATION_ERROR, 'ใส่สินค้าในไลฟ์ได้สูงสุด '.self::MAX_PRODUCTS.' รายการ', 422);
                }

                $listing = new LiveSessionProduct([
                    'live_session_id' => $session->id,
                    'product_id' => $product->id,
                    'sort_order' => (int) LiveSessionProduct::where('live_session_id', $session->id)->max('sort_order') + 1,
                ]);
            }

            // โควตาใหม่ต้องไม่น้อยกว่าที่ขายไปแล้ว (ไม่งั้นตัวเลข "เหลือ" ติดลบ)
            if ($quota !== null && $quota < (int) $listing->sold_qty) {
                $quota = (int) $listing->sold_qty;
            }

            $listing->fill(['live_price' => $livePrice, 'quota' => $quota, 'per_buyer_limit' => $limit]);
            if (isset($data['sort_order']) && is_numeric($data['sort_order'])) {
                $listing->sort_order = max(0, min(9999, (int) $data['sort_order']));
            }
            $listing->save();

            return $listing;
        });

        $this->realtime->push((int) $session->id, 'products.updated');

        return $listing;
    }

    public function removeProduct(LiveSession $session, int $productId): void
    {
        if ($session->isFinished()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้จบแล้ว แก้ไขสินค้าไม่ได้', 409);
        }

        LiveSessionProduct::where('live_session_id', $session->id)->where('product_id', $productId)->delete();

        if ((int) $session->pinned_product_id === $productId) {
            $session->forceFill(['pinned_product_id' => null])->save();
        }

        $this->realtime->push((int) $session->id, 'products.updated');
    }

    /**
     * ปักหมุดสินค้า (null = เลิกปัก) — ต้องเป็นสินค้าที่อยู่ในไลฟ์นี้
     *
     * @throws LiveException PRODUCT_NOT_ALLOWED
     */
    public function pin(LiveSession $session, ?int $productId): LiveSession
    {
        if ($productId !== null
            && ! LiveSessionProduct::where('live_session_id', $session->id)->where('product_id', $productId)->exists()) {
            throw LiveException::make(LiveException::PRODUCT_NOT_ALLOWED, 'สินค้านี้ไม่ได้อยู่ในไลฟ์', 422);
        }

        $session->forceFill(['pinned_product_id' => $productId])->save();
        $this->realtime->push((int) $session->id, 'product.pinned', ['product_id' => $productId]);

        return $session;
    }

    /**
     * เตรียมช่องส่งภาพกับ Cloudflare (เรียกซ้ำได้ — มีแล้วไม่สร้างใหม่)
     *
     * @throws LiveException
     */
    public function prepare(LiveSession $session): LiveSession
    {
        $store = $session->store ?? VendorStore::findOrFail($session->store_id);
        $this->assertCanHost($store);

        if ($session->isFinished()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้จบแล้ว กรุณาสร้างไลฟ์ใหม่', 409);
        }

        return DB::transaction(function () use ($session) {
            /** @var LiveSession $locked */
            $locked = LiveSession::whereKey($session->id)->lockForUpdate()->first();
            if ($locked->cf_input_uid) {
                return $locked;
            }

            $input = $this->cloudflare->createLiveInput(
                'live-'.$locked->id.'-store-'.$locked->store_id,
                $locked->ingest_mode === LiveSession::INGEST_RTMPS
            );

            $locked->forceFill([
                'cf_input_uid' => $input['uid'],
                'cf_playback_host' => $input['playback_host'],
                'cf_rtmps_url' => $input['rtmps_url'],
                'cf_stream_key' => $input['stream_key'],
                'cf_whip_url' => $input['whip_url'],
                'cf_whep_url' => $input['whep_url'],
            ])->save();

            return $locked;
        });
    }

    /**
     * เริ่มออกอากาศ: เปิดให้คนดูเห็น + เริ่มส่งต่อ + แจ้งผู้ติดตาม
     *
     * @param  array<int, int|string>  $destinationIds  ปลายทางส่งต่อที่เลือก (ว่าง = ไม่ส่งต่อ)
     *
     * @throws LiveException
     */
    public function start(LiveSession $session, array $destinationIds = []): LiveSession
    {
        $session = $this->prepare($session);

        if ($destinationIds !== []) {
            // ตรวจเงื่อนไขส่งต่อก่อนเปิดไลฟ์ — ไม่ผ่านให้ร้านแก้ก่อน ดีกว่าไลฟ์ไปแล้วพบว่าไม่ได้ส่งต่อ
            $this->restream->assertCanStart($session, count(array_unique(array_map('intval', $destinationIds))));
        }

        $session = DB::transaction(function () use ($session) {
            // ล็อกร้าน: ร้านหนึ่งไลฟ์ได้ทีละ 1 รายการ (กดเริ่ม 2 เครื่องพร้อมกันต้องได้แค่เครื่องเดียว)
            VendorStore::whereKey($session->store_id)->lockForUpdate()->first();

            /** @var LiveSession $locked */
            $locked = LiveSession::whereKey($session->id)->lockForUpdate()->first();
            if ($locked->isLive()) {
                return $locked;
            }
            if (! $locked->isScheduled()) {
                throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้จบแล้ว กรุณาสร้างไลฟ์ใหม่', 409);
            }

            $running = LiveSession::where('store_id', $locked->store_id)->live()->where('id', '!=', $locked->id)->value('id');
            if ($running) {
                throw LiveException::make(LiveException::LIVE_ALREADY_RUNNING, 'ร้านของคุณมีไลฟ์ที่กำลังออกอากาศอยู่ กรุณาจบไลฟ์นั้นก่อน', 409, [
                    'live_session_id' => (int) $running,
                ]);
            }

            $locked->forceFill([
                'status' => LiveSession::STATUS_LIVE,
                'started_at' => now(),
                'ended_at' => null,
            ])->save();

            return $locked;
        });

        if ($destinationIds !== []) {
            try {
                $this->restream->startOutputs($session, $destinationIds);
            } catch (LiveException $e) {
                // เงื่อนไขเปลี่ยนระหว่างทาง (เช่นเงินถูกใช้ไป) — ไลฟ์หลักเริ่มแล้ว ไม่ย้อนกลับ ร้านกดเริ่มส่งต่อใหม่ได้
                Log::warning('Live restream could not start', ['session_id' => $session->id, 'code' => $e->errorCode]);
            }
        }

        $this->realtime->push((int) $session->id, 'session.started');
        $this->notifyFollowers($session);

        return $session;
    }

    /**
     * จบไลฟ์ (เรียกซ้ำได้) — ไลฟ์ที่ยังไม่เริ่ม = ยกเลิก
     */
    public function end(LiveSession $session, string $reason = 'host'): LiveSession
    {
        $session = DB::transaction(function () use ($session, $reason) {
            /** @var LiveSession $locked */
            $locked = LiveSession::whereKey($session->id)->lockForUpdate()->first();
            if ($locked->isFinished()) {
                return $locked;
            }

            $locked->forceFill([
                'status' => $locked->isLive() ? LiveSession::STATUS_ENDED : LiveSession::STATUS_CANCELLED,
                'ended_at' => now(),
                'ended_reason' => mb_substr($reason, 0, 40),
                'viewer_count' => 0,
                'pinned_product_id' => null,
            ])->save();

            return $locked;
        });

        $this->restream->stopAll($session, 'session_ended');

        // ไลฟ์ที่ไม่มีไฟล์อัด (ยกเลิกก่อนเริ่ม หรือโหมด WebRTC) → ลบช่องรับภาพทันที ไม่ต้องรอรอบล้างไฟล์
        if ($session->cf_input_uid && ! $session->recording_purged_at
            && ($session->status === LiveSession::STATUS_CANCELLED || ! $session->supportsRestream())) {
            try {
                if ($this->cloudflare->deleteLiveInput((string) $session->cf_input_uid)) {
                    $session->forceFill(['recording_purged_at' => now()])->save();
                }
            } catch (\Throwable $e) {
                Log::warning('Live: delete input failed', ['session_id' => $session->id, 'error' => $e->getMessage()]);
            }
        }

        $this->realtime->push((int) $session->id, 'session.ended', ['reason' => $reason]);

        return $session;
    }

    /**
     * ข้อมูลส่งภาพของผู้ไลฟ์ — ⚠️ เป็นความลับ ส่งให้เจ้าของไลฟ์เท่านั้น ห้าม log
     *
     * @return array{mode: string, rtmps_url: ?string, stream_key: ?string, whip_url: ?string}
     */
    public function ingestFor(LiveSession $session): array
    {
        return [
            'mode' => (string) $session->ingest_mode,
            'rtmps_url' => $session->cf_rtmps_url,
            'stream_key' => $session->cf_stream_key,
            'whip_url' => $session->cf_whip_url,
        ];
    }

    /**
     * แจ้งผู้ติดตาม — คิว sync ให้ทำหลังตอบคำขอ (ผู้ติดตามเยอะต้องไม่ทำให้ปุ่มเริ่มไลฟ์ค้าง)
     */
    private function notifyFollowers(LiveSession $session): void
    {
        try {
            if (config('queue.default') === 'sync' && ! app()->runningInConsole()) {
                NotifyLiveFollowers::dispatchAfterResponse((int) $session->id);
            } else {
                NotifyLiveFollowers::dispatch((int) $session->id);
            }
        } catch (\Throwable $e) {
            Log::warning('Live: follower notify dispatch failed', ['session_id' => $session->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * กรองค่าที่รับจากฟอร์ม/แอป (ตัดแท็ก HTML · จำกัดความยาว)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws LiveException VALIDATION_ERROR
     */
    private function cleanAttributes(array $data, bool $creating): array
    {
        $out = [];

        if ($creating || array_key_exists('title', $data)) {
            $title = trim(strip_tags((string) ($data['title'] ?? '')));
            if ($title === '') {
                throw LiveException::make(LiveException::VALIDATION_ERROR, 'กรุณาตั้งชื่อไลฟ์', 422);
            }
            $out['title'] = mb_substr($title, 0, 150);
        }

        if (array_key_exists('description', $data)) {
            $description = trim(strip_tags((string) $data['description']));
            $out['description'] = $description === '' ? null : mb_substr($description, 0, 1000);
        }

        if (array_key_exists('cover_image', $data)) {
            $cover = trim((string) $data['cover_image']);
            // รับเฉพาะ path ในระบบ หรือ https — กัน javascript: / data: ถูกนำไปใส่ src
            $out['cover_image'] = $cover !== '' && preg_match('#^(https://|/storage/|storage/)[^\s"\'<>]{1,480}$#i', $cover) ? $cover : null;
        }

        if (array_key_exists('scheduled_at', $data)) {
            $out['scheduled_at'] = null;
            if (! empty($data['scheduled_at'])) {
                try {
                    $when = \Illuminate\Support\Carbon::parse((string) $data['scheduled_at']);
                } catch (\Throwable) {
                    throw LiveException::make(LiveException::VALIDATION_ERROR, 'วันเวลาไลฟ์ไม่ถูกต้อง', 422);
                }
                if ($when->lt(now()->subMinutes(5)) || $when->gt(now()->addDays(60))) {
                    throw LiveException::make(LiveException::VALIDATION_ERROR, 'ตั้งเวลาไลฟ์ได้ตั้งแต่ตอนนี้ถึง 60 วันข้างหน้า', 422);
                }
                $out['scheduled_at'] = $when;
            }
        }

        if ($creating || array_key_exists('ingest_mode', $data)) {
            $out['ingest_mode'] = ($data['ingest_mode'] ?? null) === LiveSession::INGEST_WHIP
                ? LiveSession::INGEST_WHIP
                : LiveSession::INGEST_RTMPS;
        }

        if (array_key_exists('comments_enabled', $data)) {
            $out['comments_enabled'] = filter_var($data['comments_enabled'], FILTER_VALIDATE_BOOLEAN);
        }

        return $out;
    }

    private function nullableNumber(mixed $value): ?float
    {
        return $value === null || $value === '' || ! is_numeric($value) ? null : (float) $value;
    }

    private function nullableInt(mixed $value, int $min, int $max): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return max($min, min($max, (int) $value));
    }
}
