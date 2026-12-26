<?php

namespace App\Services\Rider;

use App\Exceptions\HandoverException;
use App\Exceptions\PickupScanException;
use App\Exceptions\RiderJobException;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderGpsTrackingService;
use App\Services\RiderJobService;
use App\Services\RiderNotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 📦 สแกนรับของที่ร้าน (2026-12-17)
 *
 * กติกาเจ้าของระบบ: ลูกค้าสั่ง → ร้านรับออเดอร์ → ร้านเตรียมของ → ร้านเรียกไรเดอร์ → ไรเดอร์รับงาน
 * → ไรเดอร์ "สแกนที่ร้าน" เพื่อรับของ (งานเป็น picked_up = ไรเดอร์นำของออกไปส่งแล้ว) → สแกน QR ผู้รับตอนส่ง (HandoverService)
 *
 * ร้านเปิด QR ในแอปร้าน (หน้าออเดอร์) → ไรเดอร์สแกนด้วยแอปไรเดอร์ หรือกรอกรหัส 6 หลักที่ร้านอ่านให้ฟัง
 *
 * ความปลอดภัย (แบบเดียวกับการส่งมอบ HandoverService):
 *   - QR = TPP1.{job_id}.s.{ช่วงเวลา}.{ลายเซ็น} เซ็นด้วยกุญแจลับต่องาน (HMAC-SHA256, rider_jobs.pickup_secret)
 *     เปลี่ยนทุก rider.handover_qr_ttl_seconds · รับช่วงปัจจุบันและช่วงก่อนหน้า · เทียบลายเซ็นแบบ constant-time
 *   - รหัส 6 หลักได้จากกุญแจลับ (แสดงให้ร้านซ้ำได้) · ผิดครบ 5 ครั้ง ล็อก 10 นาที
 *     (นับครั้งผิดใน transaction แยก — commit ก่อน throw ไม่ถูก rollback)
 *   - ไรเดอร์ต้องเป็นเจ้าของงาน + อยู่ในรัศมี rider.handover_geofence_m ของจุดรับของ
 *     + ตำแหน่งล่าสุดบนเซิร์ฟเวอร์ (ถ้าสดไม่เกิน 2 นาที) ไม่ไกลเกินรัศมี + 200 ม. (กันปลอมพิกัดในคำขอ)
 *   - เปลี่ยนสถานะผ่าน RiderJobService::markPickedUpVerified (ล็อกแถวงานก่อนเสมอ) · สแกนซ้ำ = ได้ผลเดิม
 *   - ร้านเห็น QR/รหัสได้เฉพาะออเดอร์ของร้านตัวเอง และเฉพาะตอนงานรอรับของ (accepted / picking_up)
 *
 * ทางหนีไฟ: แอดมินบังคับรับของแทนได้ (มือถือร้านเสีย) — adminForcePickup (บันทึก log + แจ้งไรเดอร์)
 */
class PickupScanService
{
    public const TOKEN_PREFIX = 'TPP1';

    public const SIDE_SHOP = 's';

    public const MAX_CODE_ATTEMPTS = 5;

    public const CODE_LOCK_MINUTES = 10;

    public const SOURCE_SHOP = 'shop';

    public const SOURCE_FRESH_MARKET = 'fresh-market';

    /** สถานะงานที่ร้านแสดง QR / ไรเดอร์สแกนรับของได้ */
    public const PICKUP_STATUSES = ['accepted', 'picking_up'];

    /** สถานะงานที่ถือว่ารับของไปแล้ว (สแกนซ้ำ = ได้ผลเดิม) */
    public const PICKED_STATUSES = ['picked_up', 'delivering', RiderJob::STATUS_AWAITING_RELEASE, 'delivered', 'completed'];

    /** ตำแหน่งล่าสุดของไรเดอร์บนเซิร์ฟเวอร์ "สด" ไม่เกินกี่วินาที */
    public const SERVER_LOCATION_FRESH_SECONDS = 120;

    /** ตำแหน่งบนเซิร์ฟเวอร์ห่างจุดรับของเกินรัศมี + ค่านี้ (เมตร) = ปฏิเสธ */
    public const SERVER_LOCATION_SLACK_M = 200;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderJobService $jobs,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // ฝั่งร้าน
    // =====================================================

    /**
     * GET /seller/rider-pickup/{source}/{orderId} — QR/รหัสรับของของงานไรเดอร์ล่าสุดของออเดอร์
     *
     * @return array<string, mixed>
     *
     * @throws HandoverException ORDER_NOT_FOUND | HANDOVER_NOT_READY (ยังไม่มีไรเดอร์)
     */
    public function sellerView(User $seller, string $source, int $orderId): array
    {
        [$order, $job] = $this->resolveSellerJob($seller, $source, $orderId);

        return $this->sellerPayload($source, $order, $job);
    }

    // =====================================================
    // ฝั่งไรเดอร์
    // =====================================================

    /**
     * POST /rider/jobs/{id}/pickup/scan {token?|code?, latitude, longitude}
     *
     * @return array<string, mixed> {job: {...}, pickup: {...}}
     *
     * @throws PickupScanException|RiderJobException
     */
    public function riderScan(Rider $rider, RiderJob $job, ?string $token, ?string $code, mixed $lat, mixed $lng): array
    {
        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            throw PickupScanException::pickupLocationRequired();
        }
        [$lat, $lng] = [round((float) $lat, 7), round((float) $lng, 7)];

        $job->refresh();
        $this->assertRiderJob($rider, $job);

        // สแกนซ้ำหลังรับของแล้ว (เน็ตหลุดแล้วส่งใหม่) → ได้ผลเดิม
        if (in_array($job->status, self::PICKED_STATUSES, true)) {
            return $this->riderPayload($job, false);
        }

        $this->assertScannable($job);

        $distance = $this->assertWithinPickupGeofence($job, $lat, $lng, $rider);

        $this->ensureSecret($job);

        $method = 'qr';
        if ($token !== null && trim($token) !== '') {
            $this->verifyToken($job, $token);
        } else {
            $this->verifyCode($job, (string) $code);
            $method = 'code';
        }

        [$fresh, $changed] = $this->jobs->markPickedUpVerified(
            $job,
            $rider,
            $method,
            $distance,
            function (RiderJob $locked) {
                // ตรวจซ้ำหลังล็อกแถวงาน — งานอาจถูกยกเลิก/ย้ายไรเดอร์ระหว่างสแกน
                if (! in_array($locked->status, self::PICKUP_STATUSES, true)) {
                    throw PickupScanException::pickupNotReady('งานนี้ไม่อยู่ในขั้นรับของแล้ว');
                }
            },
        );

        if ($changed) {
            Log::info('PickupScan: rider picked up by scan', [
                'job_id' => $fresh->id,
                'rider_id' => $rider->id,
                'method' => $method,
                'distance_m' => $distance,
            ]);
        }

        return $this->riderPayload($fresh, $changed);
    }

    // =====================================================
    // แอดมิน (ทางหนีไฟ: มือถือร้านเสีย / สแกนไม่ได้)
    // =====================================================

    /**
     * แอดมินยืนยันรับของแทน — เปลี่ยนสถานะแบบเดียวกับการสแกน (method = admin) + log + แจ้งไรเดอร์
     *
     * @throws PickupScanException PICKUP_NOT_READY
     */
    public function adminForcePickup(RiderJob $job, User $admin, string $reason): RiderJob
    {
        $job->refresh();

        if (in_array($job->status, self::PICKED_STATUSES, true)) {
            return $job;
        }

        if (! in_array($job->status, self::PICKUP_STATUSES, true) || $job->rider_id === null) {
            throw PickupScanException::pickupNotReady('ยืนยันรับของแทนได้เฉพาะงานที่มีไรเดอร์รับแล้วและยังไม่ได้รับของ');
        }

        [$fresh, $changed] = $this->jobs->markPickedUpVerified(
            $job,
            null,
            'admin',
            null,
            function (RiderJob $locked) {
                if (! in_array($locked->status, self::PICKUP_STATUSES, true) || $locked->rider_id === null) {
                    throw PickupScanException::pickupNotReady('ยืนยันรับของแทนได้เฉพาะงานที่มีไรเดอร์รับแล้วและยังไม่ได้รับของ');
                }
            },
        );

        if ($changed) {
            Log::info('Admin: rider job pickup forced', [
                'job_id' => $fresh->id,
                'rider_id' => $fresh->rider_id,
                'admin_id' => $admin->id,
                'reason' => mb_substr(trim($reason), 0, 500),
            ]);

            $this->notifier->notifyRider(
                $fresh->rider,
                $fresh,
                'ทีมงานยืนยันรับของแทนแล้ว',
                "ทีมงานยืนยันว่าคุณรับของของงาน #{$fresh->job_number} จากร้านแล้ว นำส่งผู้รับได้เลย",
                'pickup_admin'
            );
        }

        return $fresh;
    }

    // =====================================================
    // QR / รหัส
    // =====================================================

    /**
     * อายุ QR แต่ละช่วง (วินาที) — ใช้ค่าเดียวกับ QR ส่งมอบ
     */
    public function ttlSeconds(): int
    {
        return max(15, $this->config->intSetting('rider.handover_qr_ttl_seconds'));
    }

    public function currentWindow(): int
    {
        return intdiv(now()->getTimestamp(), $this->ttlSeconds());
    }

    public function windowEndsAt(int $window): Carbon
    {
        return Carbon::createFromTimestamp(($window + 1) * $this->ttlSeconds())->setTimezone(config('app.timezone') ?: 'UTC');
    }

    /**
     * QR ของร้าน: TPP1.{job_id}.s.{window}.{ลายเซ็น 22 ตัว}
     */
    public function tokenFor(RiderJob $job, ?int $window = null): string
    {
        $window ??= $this->currentWindow();

        return implode('.', [self::TOKEN_PREFIX, (int) $job->id, self::SIDE_SHOP, $window, $this->sign($job, self::SIDE_SHOP, $window)]);
    }

    /**
     * รหัส 6 หลักของร้าน — ได้จากกุญแจลับสุ่มต่องาน (สุ่มเท่ากับกุญแจ) จึงแสดงให้ร้านซ้ำได้
     */
    public static function deriveCode(string $secret): string
    {
        $number = hexdec(substr(hash_hmac('sha256', 'pickup-code-shop', $secret), 0, 8)) % 1000000;

        return str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    public function codeFor(RiderJob $job): string
    {
        return self::deriveCode((string) $job->pickup_secret);
    }

    /**
     * สร้างกุญแจลับให้งาน (ครั้งเดียว — หลายคำขอพร้อมกันได้ค่าเดียวกัน: UPDATE ... WHERE pickup_secret IS NULL)
     */
    public function ensureSecret(RiderJob $job): string
    {
        if ($job->pickup_secret) {
            return (string) $job->pickup_secret;
        }

        RiderJob::whereKey($job->id)
            ->whereNull('pickup_secret')
            ->update(['pickup_secret' => base64_encode(random_bytes(32))]);

        $secret = (string) RiderJob::whereKey($job->id)->value('pickup_secret');
        $job->pickup_secret = $secret;
        $job->syncOriginalAttribute('pickup_secret');

        return $secret;
    }

    /**
     * ตรวจ QR (ลายเซ็น constant-time → ฝั่ง → id งาน → ช่วงเวลา)
     *
     * @throws PickupScanException PICKUP_TOKEN_INVALID | PICKUP_TOKEN_EXPIRED
     */
    private function verifyToken(RiderJob $job, string $token): void
    {
        $token = trim($token);

        if (! preg_match('/^'.self::TOKEN_PREFIX.'\.(\d{1,12})\.([a-z])\.(\d{1,12})\.([A-Za-z0-9_-]{22})$/', $token, $m)) {
            throw PickupScanException::pickupTokenInvalid();
        }

        [$id, $side, $window, $signature] = [(int) $m[1], $m[2], (int) $m[3], $m[4]];

        // ลายเซ็นคิดจากกุญแจของงานนี้ → QR ของงานอื่น/แก้ตัวเลข ไม่มีทางตรง
        $expected = $this->sign($job, $side, $window);
        if (! hash_equals($expected, $signature) || $id !== (int) $job->id || $side !== self::SIDE_SHOP) {
            throw PickupScanException::pickupTokenInvalid();
        }

        $current = $this->currentWindow();
        if ($window > $current) {
            throw PickupScanException::pickupTokenInvalid();
        }

        if ($window < $current - 1) {
            throw PickupScanException::pickupTokenExpired();
        }
    }

    private function sign(RiderJob $job, string $side, int $window): string
    {
        $raw = hash_hmac('sha256', self::TOKEN_PREFIX.'|'.(int) $job->id.'|'.$side.'|'.$window, (string) $job->pickup_secret, true);

        return rtrim(strtr(base64_encode(substr($raw, 0, 16)), '+/', '-_'), '=');
    }

    /**
     * ตรวจรหัส 6 หลักของร้าน — นับครั้งผิดใน transaction ของตัวเอง (commit ก่อน throw → นับจริงแม้คำขอล้ม)
     *
     * อัปเดตด้วย query ตรง (ไม่ผ่าน model event ของงาน — แค่ตัวนับ)
     *
     * @throws PickupScanException PICKUP_CODE_INVALID | PICKUP_CODE_LOCKED
     */
    private function verifyCode(RiderJob $job, string $code): void
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        $result = DB::transaction(function () use ($job, $code) {
            /** @var RiderJob $row */
            $row = RiderJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $attempts = (int) $row->pickup_code_attempts;

            /** @var Carbon|null $lockedUntil */
            $lockedUntil = $row->pickup_code_locked_until;
            if ($lockedUntil !== null) {
                if ($lockedUntil->isFuture()) {
                    return ['locked', $lockedUntil];
                }

                // พ้นเวลาล็อกแล้ว → เริ่มนับใหม่
                $attempts = 0;
            }

            if (strlen($code) === 6 && $row->pickup_secret && hash_equals(self::deriveCode((string) $row->pickup_secret), $code)) {
                if ((int) $row->pickup_code_attempts > 0 || $lockedUntil !== null) {
                    RiderJob::whereKey($row->id)->update(['pickup_code_attempts' => 0, 'pickup_code_locked_until' => null]);
                }

                return ['ok', null];
            }

            $attempts++;

            if ($attempts >= self::MAX_CODE_ATTEMPTS) {
                $until = now()->addMinutes(self::CODE_LOCK_MINUTES);
                RiderJob::whereKey($row->id)->update(['pickup_code_attempts' => $attempts, 'pickup_code_locked_until' => $until]);

                return ['locked', $until];
            }

            RiderJob::whereKey($row->id)->update(['pickup_code_attempts' => $attempts, 'pickup_code_locked_until' => null]);

            return ['invalid', self::MAX_CODE_ATTEMPTS - $attempts];
        });

        match ($result[0]) {
            'ok' => null,
            'locked' => throw PickupScanException::pickupCodeLocked(Carbon::parse($result[1])),
            default => throw PickupScanException::pickupCodeInvalid((int) $result[1]),
        };
    }

    // =====================================================
    // ภายใน: ตรวจเงื่อนไข
    // =====================================================

    private function assertRiderJob(Rider $rider, RiderJob $job): void
    {
        if ($job->rider_id === null || (int) $job->rider_id !== (int) $rider->id) {
            throw RiderJobException::notYourJob();
        }
    }

    /**
     * สแกนรับของได้: งานรอรับของ + มีออเดอร์ต้นทาง (ร้านแสดง QR ได้)
     */
    private function assertScannable(RiderJob $job): void
    {
        if (! in_array($job->status, self::PICKUP_STATUSES, true)) {
            throw PickupScanException::pickupNotReady('งานนี้ไม่อยู่ในขั้นรับของแล้ว');
        }

        if (! $job->deliverableSource() instanceof Model) {
            throw PickupScanException::pickupNotReady('งานนี้ไม่มีร้านให้สแกน กรุณากดปุ่ม "รับของแล้ว"');
        }
    }

    /**
     * ไรเดอร์ต้องอยู่ในรัศมีจุดรับของ (rider.handover_geofence_m) — คืนระยะห่าง (เมตร)
     *
     * ตรวจ 2 ชั้นแบบเดียวกับจุดส่ง: พิกัดในคำขอ + ตำแหน่งล่าสุดบนเซิร์ฟเวอร์ (ถ้าสดไม่เกิน 2 นาที)
     */
    private function assertWithinPickupGeofence(RiderJob $job, float $lat, float $lng, Rider $rider): ?int
    {
        $distance = $this->distanceToPickup($job, $lat, $lng);

        if ($distance === null) {
            // งานไม่มีพิกัดจุดรับของ (ร้านยังไม่ปักหมุด) → ตรวจระยะไม่ได้ ห้ามปล่อยผ่าน
            // (ไม่งั้นร้านส่งภาพ QR/รหัสให้ไรเดอร์ทางไกลได้) — ให้แอดมินกด "ยืนยันรับของแทน" แทน
            Log::warning('PickupScan: job has no pickup coordinate, scan refused', ['job_id' => $job->id]);

            throw PickupScanException::pickupNotReady('ร้านนี้ยังไม่ได้ปักหมุดตำแหน่ง ระบบตรวจระยะไม่ได้ กรุณาติดต่อแอดมินให้ยืนยันรับของแทน');
        }

        $geofence = max(10, $this->config->intSetting('rider.handover_geofence_m'));

        if ($distance > $geofence) {
            throw PickupScanException::tooFarFromPickup($distance, $geofence, RiderGpsTrackingService::preciseLocationHint($rider));
        }

        if ($rider->last_location_update !== null
            && DeliveryFeeCalculator::isValidCoordinate($rider->last_latitude, $rider->last_longitude)
            && Carbon::parse($rider->last_location_update)->gte(now()->subSeconds(self::SERVER_LOCATION_FRESH_SECONDS))) {
            $serverDistance = $this->distanceToPickup($job, (float) $rider->last_latitude, (float) $rider->last_longitude);

            if ($serverDistance !== null && $serverDistance > $geofence + self::SERVER_LOCATION_SLACK_M) {
                Log::warning('PickupScan: request location inside geofence but last server location is far', [
                    'job_id' => $job->id,
                    'rider_id' => $rider->id,
                    'request_distance_m' => $distance,
                    'server_distance_m' => $serverDistance,
                ]);

                throw PickupScanException::tooFarFromPickup($serverDistance, $geofence);
            }
        }

        return $distance;
    }

    private function distanceToPickup(RiderJob $job, float $lat, float $lng): ?int
    {
        if (! DeliveryFeeCalculator::isValidCoordinate($job->pickup_latitude, $job->pickup_longitude)) {
            return null;
        }

        return HandoverService::distanceMeters($lat, $lng, (float) $job->pickup_latitude, (float) $job->pickup_longitude);
    }

    /**
     * ออเดอร์ของร้านนี้ + งานไรเดอร์ล่าสุดของออเดอร์
     *
     * ร้านค้า: มีสินค้าของผู้ขายคนนี้ในออเดอร์ หรือเป็นเจ้าของร้านของออเดอร์ · ตลาดไทยพร้อม: เจ้าของร้านตลาดไทยพร้อมของออเดอร์
     * (ออเดอร์ร้านอื่น = 404 เหมือนไม่มีอยู่ — กัน IDOR)
     *
     * @return array{0: Model, 1: RiderJob}
     */
    private function resolveSellerJob(User $seller, string $source, int $orderId): array
    {
        $order = match ($source) {
            self::SOURCE_SHOP => $this->findShopOrder($seller, $orderId),
            self::SOURCE_FRESH_MARKET => FreshMarketOrder::whereKey($orderId)
                ->whereHas('seller', fn ($q) => $q->where('user_id', $seller->id))
                ->first(),
            default => null,
        };

        if (! $order) {
            throw HandoverException::orderNotFound();
        }

        $job = RiderJob::forSource($order)->nonTerminal()->latest('id')->first()
            ?? RiderJob::forSource($order)->latest('id')->first();

        if (! $job) {
            throw PickupScanException::pickupNotReady('ออเดอร์นี้ยังไม่มีไรเดอร์');
        }

        return [$order, $job];
    }

    private function findShopOrder(User $seller, int $orderId): ?Order
    {
        $order = Order::forSeller((int) $seller->id)->find($orderId);
        if ($order) {
            return $order;
        }

        // เจ้าของร้านของออเดอร์ (store_id) ที่ไม่ได้เป็นผู้ขายรายการสินค้าเอง
        $order = Order::find($orderId);
        $store = $order?->resolveStore();

        return $store && (int) $store->user_id === (int) $seller->id ? $order : null;
    }

    // =====================================================
    // ภายใน: ข้อมูลตอบกลับ
    // =====================================================

    /**
     * { order: {source, id}, job: {...}, rider: {...}|null, pickup: {show_qr, required, token, code, ...} }
     *
     * @return array<string, mixed>
     */
    private function sellerPayload(string $source, Model $order, RiderJob $job): array
    {
        $required = $job->pickupScanRequired();
        $waiting = in_array($job->status, self::PICKUP_STATUSES, true) && $job->rider_id !== null;
        $showQr = $waiting && $required;

        $token = null;
        $code = null;
        $expiresAt = null;
        if ($showQr) {
            $this->ensureSecret($job);
            $window = $this->currentWindow();
            $token = $this->tokenFor($job, $window);
            $code = $this->codeFor($job);
            $expiresAt = $this->windowEndsAt($window)->toIso8601String();
        }

        $rider = $job->rider_id ? $job->rider : null;

        return [
            'order' => ['source' => $source, 'id' => (int) $order->getKey()],
            'job' => [
                'id' => (int) $job->id,
                'job_number' => $job->job_number,
                'status' => (string) $job->status,
                'status_text' => $job->status_text,
                'picked_up_at' => $job->picked_up_at?->toIso8601String(),
                'pickup_method' => $job->pickup_method,
            ],
            'rider' => $rider && $waiting ? [
                'name' => HandoverService::shortName((string) ($rider->full_name ?: ($rider->user?->name ?? 'ไรเดอร์'))),
                'vehicle_type' => $rider->vehicle_type,
                'vehicle_plate' => $rider->vehicle_plate,
            ] : null,
            'pickup' => [
                // แสดง QR เฉพาะตอนไรเดอร์รับงานแล้วแต่ยังไม่ได้รับของ (และเปิดบังคับสแกน)
                'show_qr' => $showQr,
                'required' => $required,
                'picked_up' => in_array($job->status, self::PICKED_STATUSES, true),
                'token' => $token,
                'code' => $code,
                'expires_at' => $expiresAt,
                'ttl_seconds' => $this->ttlSeconds(),
                'server_now' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * { job: {id, status, status_text, picked_up_at, pickup_method, allowed_actions}, pickup: {picked_up, just_picked_up} }
     *
     * @return array<string, mixed>
     */
    private function riderPayload(RiderJob $job, bool $changed): array
    {
        $rider = $job->rider_id ? $job->rider : null;

        return [
            'job' => [
                'id' => (int) $job->id,
                'job_number' => $job->job_number,
                'status' => (string) $job->status,
                'status_text' => $job->status_text,
                'picked_up_at' => $job->picked_up_at?->toIso8601String(),
                'pickup_method' => $job->pickup_method,
                'allowed_actions' => $job->allowedActionsFor($rider),
            ],
            'pickup' => [
                'picked_up' => in_array($job->status, self::PICKED_STATUSES, true),
                'just_picked_up' => $changed,
            ],
        ];
    }
}
