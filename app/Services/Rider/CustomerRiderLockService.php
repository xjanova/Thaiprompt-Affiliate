<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Exceptions\RiderSocialException;
use App\Models\CustomerFavoriteRider;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderHeart;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Classroom\TrainingBadge;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderNotificationService;
use App\Support\RiderEta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 💛 ลูกค้าล็อกไรเดอร์คนโปรดให้ออเดอร์ของตัวเอง (2026-12-20)
 *
 * เจ้าของ (กติกาที่ตัดสินแล้ว):
 *   - ลูกค้ามีรายชื่อไรเดอร์คนโปรด (เพิ่มได้เฉพาะไรเดอร์ที่เคยส่งของให้ตัวเองสำเร็จ — ปุ่ม 💛 หน้าออเดอร์ที่ส่งถึงแล้ว)
 *   - ตอนสั่ง (ร้านค้า + ตลาดไทยพร้อม) เลือกไรเดอร์คนโปรด 1 คนล็อกไว้ได้ — เฉพาะคนที่ "ว่างตอนนี้":
 *     ออนไลน์ + ไม่มีงานค้าง + ไม่ถูกร้านแบน/ไม่บล็อกกัน (RiderPartyGuard) + อยู่ในระยะส่งของร้าน
 *   - ไรเดอร์ติดงาน → บอกเวลาที่น่าจะว่าง "ว่างประมาณ HH:MM (อีก ~N นาที)" (คิดจากงานที่กำลังส่ง) · ติดงาน/ออฟไลน์ล็อกไม่ได้
 *   - สิทธิ์ลูกค้าเหนือกว่าร้าน: ล็อกอยู่และไรเดอร์คนนั้นว่าง → ร้านเลือกไรเดอร์คนอื่นไม่ได้ (assertShopPickAllowed)
 *   - ร้านเรียกไรเดอร์ → ข้อเสนอไปที่ไรเดอร์ที่ลูกค้าล็อกคนเดียว rider.lock_offer_seconds วินาที (RiderDispatchService::applyBuyerLock)
 *     ปฏิเสธ / หมดเวลา / ออฟไลน์ / ไม่ว่างตอนร้านเรียก → กลับไปใช้วิธีของร้านตามปกติ + แจ้งลูกค้าในแอป (ไม่ใช้ LINE push)
 *   - ออเดอร์เก็บว่าใครล็อก เมื่อไร และสถานะล่าสุด (preferred_rider_locked_by / _locked_at / _lock_status / _lock_status_at)
 *
 * ล็อกแบบเดิม (หัวใจครบ rider.lock_min_hearts) ยังใช้ได้ — ไรเดอร์คนโปรด "หรือ" หัวใจครบ อย่างใดอย่างหนึ่ง
 * ความเป็นส่วนตัว: ไม่ส่งพิกัด/เบอร์/ทะเบียนเต็มของไรเดอร์ออกไป (ใช้ RiderSocialService::personCard)
 */
class CustomerRiderLockService
{
    /** รหัสข้อผิดพลาด: เพิ่มไรเดอร์คนโปรดไม่ได้ (409) */
    public const FAVORITE_NOT_ALLOWED = 'FAVORITE_NOT_ALLOWED';

    /** รหัสข้อผิดพลาด: ลูกค้าล็อกไรเดอร์ไว้แล้ว ร้านเลือกคนอื่นไม่ได้ (409) */
    public const CUSTOMER_RIDER_LOCKED = 'CUSTOMER_RIDER_LOCKED';

    /** สถานะล็อกที่ยังมีผล (ยังไม่ตกไปใช้วิธีของร้าน) */
    public const PENDING_STATUSES = ['locked', 'offered'];

    /** สถานะที่ตกไปใช้วิธีของร้านแล้ว (แจ้งลูกค้า) */
    public const FALLBACK_STATUSES = ['declined', 'expired', 'offline', 'unavailable', 'released'];

    /** เวลารอรับของที่ร้านโดยประมาณ (นาที) */
    private const PICKUP_WAIT_MINUTES = 3;

    /** เวลาส่งมอบของที่ปลายทางโดยประมาณ (นาที) */
    private const HANDOVER_MINUTES = 2;

    /** จำนวนไรเดอร์ "เคยส่งให้คุณ" สูงสุดในหน้าจัดการ */
    private const RECENT_LIMIT = 30;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderSocialService $social,
        private readonly RiderPartyGuard $guard,
    ) {}

    // =====================================================
    // ไรเดอร์คนโปรดของลูกค้า
    // =====================================================

    /**
     * @return array<int, int>
     */
    public function favoriteRiderIds(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        return CustomerFavoriteRider::where('user_id', $userId)
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function isFavorite(int $userId, int $riderId): bool
    {
        return $userId > 0 && $riderId > 0
            && CustomerFavoriteRider::where('user_id', $userId)->where('rider_id', $riderId)->exists();
    }

    /**
     * ไรเดอร์คนนี้เคยส่งของให้ลูกค้าคนนี้สำเร็จหรือไม่
     */
    public function hasDeliveredTo(int $riderId, int $userId): bool
    {
        return RiderJob::query()
            ->where('rider_id', $riderId)
            ->where('customer_id', $userId)
            ->whereIn('status', ['delivered', 'completed'])
            ->exists();
    }

    /**
     * ลูกค้าเพิ่ม/เอาออกจากไรเดอร์คนโปรด (กดซ้ำได้ผลเดิม)
     *
     * @throws RiderSocialException FAVORITE_NOT_ALLOWED (409) เมื่อไรเดอร์ไม่เคยส่งของให้ลูกค้าคนนี้
     */
    public function setFavorite(User $user, int $riderId, bool $favorite): bool
    {
        if (! $favorite) {
            CustomerFavoriteRider::where('user_id', $user->id)->where('rider_id', $riderId)->delete();

            return false;
        }

        $rider = Rider::find($riderId);

        // ไรเดอร์ไม่มีอยู่จริง / ไม่เคยส่งให้ → ข้อความเดียวกัน (ไม่บอกว่ามี id นี้หรือไม่)
        if (! $rider || (int) $rider->user_id === (int) $user->id || ! $this->hasDeliveredTo((int) $rider->id, (int) $user->id)) {
            throw RiderSocialException::make(
                self::FAVORITE_NOT_ALLOWED,
                'เพิ่มเป็นไรเดอร์คนโปรดได้เฉพาะไรเดอร์ที่เคยส่งของถึงมือคุณสำเร็จแล้ว',
                409
            );
        }

        CustomerFavoriteRider::firstOrCreate(['user_id' => $user->id, 'rider_id' => $rider->id]);

        return true;
    }

    /**
     * หน้าจัดการไรเดอร์คนโปรด: คนโปรด + ไรเดอร์ที่เคยส่งให้ (ยังไม่ได้เป็นคนโปรด)
     *
     * @return array{favorites: array<int, array<string, mixed>>, recent: array<int, array<string, mixed>>, lock_seconds: int}
     */
    public function manageList(User $user): array
    {
        $favoriteIds = $this->favoriteRiderIds((int) $user->id);

        $trips = RiderJob::query()
            ->where('customer_id', $user->id)
            ->whereIn('status', ['delivered', 'completed'])
            ->whereNotNull('rider_id')
            ->groupBy('rider_id')
            ->selectRaw('rider_id, COUNT(*) as trips, MAX(COALESCE(completed_at, delivered_at, updated_at)) as last_at')
            ->orderByDesc('last_at')
            ->limit(self::RECENT_LIMIT + count($favoriteIds))
            ->get()
            ->keyBy(fn ($row) => (int) $row->rider_id);

        $ids = array_values(array_unique(array_merge($favoriteIds, $trips->keys()->all())));
        if ($ids === []) {
            return ['favorites' => [], 'recent' => [], 'lock_seconds' => $this->lockSeconds()];
        }

        $riders = Rider::with('user')->whereIn('id', $ids)->get()->keyBy('id');
        TrainingBadge::prime($riders->pluck('user_id'));

        $row = function (Rider $rider, bool $favorite) use ($user, $trips): array {
            $trip = $trips->get((int) $rider->id);

            return array_merge($this->card($rider, $user), [
                'is_favorite' => $favorite,
                'trips' => $trip ? (int) $trip->trips : 0,
                'last_delivered_at' => $trip && $trip->last_at ? Carbon::parse($trip->last_at)->toIso8601String() : null,
                'availability' => $this->availability($rider, ['buyer_id' => (int) $user->id]),
            ]);
        };

        $favorites = [];
        foreach ($favoriteIds as $id) {
            if ($rider = $riders->get($id)) {
                $favorites[] = $row($rider, true);
            }
        }

        $recent = [];
        foreach ($trips as $id => $trip) {
            if (count($recent) >= self::RECENT_LIMIT) {
                break;
            }
            if (! in_array((int) $id, $favoriteIds, true) && ($rider = $riders->get((int) $id))) {
                $recent[] = $row($rider, false);
            }
        }

        return ['favorites' => $favorites, 'recent' => $recent, 'lock_seconds' => $this->lockSeconds()];
    }

    /**
     * ข้อมูลปุ่ม 💛 ของออเดอร์ที่ส่งถึงแล้ว (null = ออเดอร์นี้ยังไม่มีไรเดอร์ส่งสำเร็จ / ไม่ใช่ผู้ซื้อ)
     *
     * @return array{rider: array<string, mixed>, is_favorite: bool}|null
     */
    public function deliveredRiderFor(Model $order, User $viewer): ?array
    {
        try {
            $buyerId = $this->buyerIdOf($order);
            if ($buyerId === null || $buyerId !== (int) $viewer->id) {
                return null;
            }

            $job = RiderJob::forSource($order)
                ->whereIn('status', ['delivered', 'completed'])
                ->whereNotNull('rider_id')
                ->latest('id')
                ->first();

            if (! $job && $order instanceof FreshMarketOrder && $order->rider_job_id) {
                $job = RiderJob::whereKey($order->rider_job_id)->whereIn('status', ['delivered', 'completed'])->whereNotNull('rider_id')->first();
            }

            $rider = $job ? Rider::with('user')->find($job->rider_id) : null;
            if (! $rider || (int) $rider->user_id === (int) $viewer->id) {
                return null;
            }

            return [
                'rider' => $this->card($rider, $viewer),
                'is_favorite' => $this->isFavorite((int) $viewer->id, (int) $rider->id),
            ];
        } catch (\Throwable $e) {
            Log::warning('CustomerRiderLock: delivered rider lookup failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    // =====================================================
    // ตอนสั่งซื้อ
    // =====================================================

    /**
     * ไรเดอร์ที่ลูกค้าล็อกให้ร้านนี้ได้ + สถานะว่างตอนนี้ (หน้าชำระเงิน)
     *
     * @param  string  $source  shop | fresh-market
     * @return array{lock_seconds: int, store: array{id: int, name: string}, riders: array<int, array<string, mixed>>}
     *
     * @throws RiderSocialException STORE_NOT_FOUND (404)
     */
    public function lockOptions(User $buyer, string $source, int $storeId): array
    {
        $store = $this->resolveStore($source, $storeId);
        if (! $store) {
            throw RiderSocialException::make('STORE_NOT_FOUND', 'ไม่พบร้านค้า', 404);
        }

        $ctx = $this->contextForStore($store, (int) $buyer->id);
        $ids = $this->lockCandidateIds((int) $buyer->id);

        $riders = $ids === [] ? collect() : Rider::with('user')->whereIn('id', $ids)->get();
        TrainingBadge::prime($riders->pluck('user_id'));
        // รายชื่อล็อกได้ = คนโปรด + คนที่ให้หัวใจครบ → ติดป้ายคนโปรดเฉพาะคนที่กดเป็นคนโปรดจริง
        $favoriteIds = array_flip($this->favoriteRiderIds((int) $buyer->id));

        $rows = $riders
            ->reject(fn (Rider $r) => (int) $r->user_id === (int) $buyer->id)
            ->map(fn (Rider $rider) => array_merge($this->card($rider, $buyer), [
                'is_favorite' => isset($favoriteIds[(int) $rider->id]),
                'availability' => $this->availability($rider, $ctx),
            ]))
            // ว่างก่อน → ติดงาน (ว่างเร็วก่อน) → ที่เหลือ
            ->sortBy(fn (array $row) => [
                $row['availability']['lockable'] ? 0 : ($row['availability']['status'] === 'busy' ? 1 : 2),
                $row['availability']['eta']['minutes'] ?? 0,
                $row['availability']['distance_km'] ?? 9999,
            ])
            ->values()
            ->all();

        return [
            'lock_seconds' => $this->lockSeconds(),
            'store' => ['id' => (int) $store->getKey(), 'name' => $this->storeName($store)],
            'riders' => $rows,
        ];
    }

    /**
     * ตรวจว่าล็อกไรเดอร์คนนี้กับร้านนี้ได้ตอนนี้ (หลังผ่านด่านคนโปรด/หัวใจของ RiderSocialService แล้ว)
     *
     * @throws RiderSocialException RIDER_LOCK_NOT_ALLOWED (422) พร้อม data.availability
     */
    public function assertLockableNow(User $buyer, int $riderId, Model $store): void
    {
        $rider = Rider::with('user')->find($riderId);
        if (! $rider) {
            throw RiderSocialException::make(RiderSocialService::LOCK_NOT_ALLOWED, 'ไม่พบไรเดอร์ที่เลือก', 422);
        }

        $availability = $this->availability($rider, $this->contextForStore($store, (int) $buyer->id));
        if ($availability['lockable']) {
            return;
        }

        $name = RiderSocialService::displayName($rider->full_name);
        $message = match ($availability['status']) {
            'busy' => "{$name} กำลังส่งงานอื่นอยู่".(isset($availability['eta']['label']) ? ' — '.$availability['eta']['label'] : '').' เลือกไรเดอร์คนอื่น หรือสั่งโดยไม่ล็อกไรเดอร์',
            'offline' => "{$name} ออฟไลน์อยู่ ล็อกได้เฉพาะไรเดอร์ที่ว่างตอนนี้",
            'far' => "{$name} อยู่ไกลร้านเกินระยะส่ง ล็อกไรเดอร์คนนี้กับร้านนี้ไม่ได้",
            'blocked' => "{$name} รับงานของร้านนี้ไม่ได้ กรุณาเลือกไรเดอร์คนอื่น",
            default => "{$name} ยังรับงานไม่ได้ในขณะนี้ กรุณาสั่งโดยไม่ล็อกไรเดอร์",
        };

        throw RiderSocialException::make(RiderSocialService::LOCK_NOT_ALLOWED, $message, 422, ['availability' => $availability]);
    }

    /**
     * บันทึกว่าใครล็อก + เมื่อไร ลงออเดอร์ (เรียกตอนสร้างออเดอร์ — ยังไม่ save ก็ได้)
     */
    public function stampCheckoutLock(Model $order, int $buyerId): void
    {
        if ((int) $order->getAttribute('preferred_rider_id') <= 0) {
            return;
        }

        $order->forceFill([
            'preferred_rider_locked_by' => $buyerId,
            'preferred_rider_locked_at' => now(),
            'preferred_rider_lock_status' => 'locked',
            'preferred_rider_lock_status_at' => now(),
        ]);
    }

    // =====================================================
    // ฝั่งร้าน
    // =====================================================

    /**
     * ร้านขอเลือกไรเดอร์ $options — ลูกค้าล็อกไรเดอร์ที่ว่างอยู่ไว้แล้วและร้านเลือกคนอื่น → ปฏิเสธ
     *
     * ไรเดอร์ของลูกค้าไม่ว่างตอนนี้ → ร้านเลือกได้ตามปกติ (ล็อกตกไปตอนสร้างงาน + แจ้งลูกค้า)
     *
     * @param  array{pick?: string, rider_id?: int|null}  $options
     *
     * @throws RiderJobException CUSTOMER_RIDER_LOCKED (409)
     */
    public function assertShopPickAllowed(Model $order, array $options): void
    {
        if (($options['pick'] ?? null) !== 'rider') {
            return;
        }

        $preferred = (int) $order->getAttribute('preferred_rider_id');
        if ($preferred <= 0 || (int) ($options['rider_id'] ?? 0) === $preferred) {
            return;
        }

        $info = $this->presentFor($order, 'store');
        if (! $info || ! $info['pick_disabled']) {
            return;
        }

        throw new RiderJobException(
            self::CUSTOMER_RIDER_LOCKED,
            'ลูกค้าเลือกไรเดอร์ไว้แล้ว ('.$info['rider']['display_name'].') ร้านเลือกไรเดอร์คนอื่นไม่ได้ — กดเรียกไรเดอร์ได้เลย ระบบจะส่งงานให้ไรเดอร์ที่ลูกค้าเลือกก่อน',
            409,
            ['rider_id' => $preferred]
        );
    }

    // =====================================================
    // วงจรล็อกตอนเรียกไรเดอร์ (RiderDispatchService เรียก)
    // =====================================================

    /**
     * บันทึกสถานะล็อกของลูกค้าลงออเดอร์ต้นทาง (+ แจ้งลูกค้าในแอปเมื่อตกไปใช้วิธีของร้าน)
     *
     * ไม่ throw — การบันทึก/แจ้งพังต้องไม่ทำให้การเรียกไรเดอร์ล้ม
     *
     * @param  string  $status  offered | declined | expired | offline | unavailable | released
     */
    public function markJobLock(RiderJob $job, string $status): void
    {
        // ลำดับล็อกทั้งระบบ = ออเดอร์ → งาน (RiderLockOrderTest) · ผู้เรียกอาจถือล็อกแถวงานอยู่ใน transaction
        //   → เขียนแถวออเดอร์ + แจ้งลูกค้าหลัง commit (ไม่มี transaction = ทำทันที) กัน deadlock กับการยกเลิกออเดอร์
        DB::afterCommit(fn () => $this->writeJobLock($job, $status));
    }

    private function writeJobLock(RiderJob $job, string $status): void
    {
        try {
            $source = $job->deliverableSource();
            if (! ($source instanceof Order || $source instanceof FreshMarketOrder) || (int) $source->preferred_rider_id <= 0) {
                return;
            }

            $source->newQuery()->whereKey($source->getKey())->update([
                'preferred_rider_lock_status' => $status,
                'preferred_rider_lock_status_at' => now(),
            ]);

            // คืนงานหลังรับแล้ว = ระบบแจ้ง "กำลังหาไรเดอร์ใหม่" อยู่แล้ว (notifyParties released) → ไม่แจ้งซ้ำ
            if (in_array($status, self::FALLBACK_STATUSES, true) && $status !== 'released') {
                $this->notifyBuyerFallback($source, $job, $status);
            }
        } catch (\Throwable $e) {
            Log::warning('CustomerRiderLock: mark lock failed', ['job_id' => $job->id, 'status' => $status, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งลูกค้า (in-app + push แอปผ่าน RiderNotificationService — ไม่ใช่ LINE) ว่าเปลี่ยนไปใช้ไรเดอร์คนอื่นแล้ว
     */
    private function notifyBuyerFallback(Model $source, RiderJob $job, string $status): void
    {
        $buyerId = $this->buyerIdOf($source);
        if ($buyerId === null) {
            return;
        }

        $rider = Rider::find((int) $source->getAttribute('preferred_rider_id'));
        $name = $rider ? RiderSocialService::displayName($rider->full_name) : 'ไรเดอร์ที่คุณเลือก';
        $orderNo = (string) ($source->getAttribute('order_number') ?: '#'.$source->getKey());

        $why = match ($status) {
            'declined' => "{$name} ไม่สะดวกรับงานนี้",
            'expired' => "{$name} ไม่ได้ตอบรับภายในเวลา",
            'offline' => "{$name} ออฟไลน์ไปแล้ว",
            default => "{$name} ไม่ว่างตอนร้านเรียกไรเดอร์",
        };

        $isFresh = $source instanceof FreshMarketOrder;
        $url = null;
        try {
            $url = $isFresh ? route('taladsod.orders.show', $source->getKey()) : route('orders.show', $source->getKey());
        } catch (\Throwable) {
            $url = null;
        }

        app(RiderNotificationService::class)->notifyUser(
            $buyerId,
            'delivery_update',
            'เปลี่ยนไรเดอร์ที่คุณเลือก',
            "{$why} ระบบกำลังหาไรเดอร์คนอื่นให้แทน ออเดอร์ {$orderNo}",
            [
                'type' => 'delivery_update',
                'event' => 'customer_lock_fallback',
                'lock_status' => $status,
                'job_id' => (int) $job->id,
                'source' => $isFresh ? 'fresh-market' : 'shop',
                'order_id' => (int) $source->getKey(),
                'role' => 'buyer',
                'screen' => 'order',
            ],
            $url,
        );
    }

    // =====================================================
    // แสดงผล (ผู้ซื้อ / ร้าน / แอดมิน)
    // =====================================================

    /**
     * ข้อมูลล็อกของลูกค้าบนออเดอร์ (null = ไม่ได้ล็อก)
     *
     * @param  string  $audience  buyer | store | admin
     * @return array<string, mixed>|null
     */
    public function presentFor(Model $order, string $audience = 'buyer'): ?array
    {
        $riderId = (int) $order->getAttribute('preferred_rider_id');
        if ($riderId <= 0) {
            return null;
        }

        try {
            $rider = Rider::with('user')->find($riderId);
            if (! $rider) {
                return null;
            }

            $stored = (string) ($order->getAttribute('preferred_rider_lock_status') ?: 'locked');
            $job = RiderJob::forSource($order)->latest('id')->first();

            $accepted = $job !== null
                && (int) $job->rider_id === $riderId
                && ! in_array($job->status, ['cancelled', 'failed'], true);

            // ข้อเสนอยังเป็นของไรเดอร์ที่ลูกค้าล็อกจริง (งานล่าสุดยังล็อกให้คนนี้ + ยังรอคนรับ)
            $offerLive = $job !== null && $job->isOpen()
                && $job->dispatch_type === 'locked'
                && $job->preferred_by_role === 'buyer'
                && (int) $job->preferred_rider_id === $riderId;

            // 'offered' ค้างแต่ข้อเสนอไม่อยู่แล้ว (งานถูกยกเลิกแล้วสร้างใหม่โดยไม่ล็อกซ้ำ) → ไม่ใช่ "รอตอบรับ" แล้ว
            if (! $accepted && $stored === 'offered' && ! $offerLive) {
                $stored = 'released';
            }
            $status = $accepted ? 'accepted' : $stored;

            // ล็อกยังมีผล = ยังรอร้านเรียกไรเดอร์ (locked) หรือส่งข้อเสนอให้ไรเดอร์แล้วและงานยังรอคนรับ (offered)
            // (ออเดอร์เก่าก่อนมีคอลัมน์สถานะ = null → 'locked' แต่มีงานวิ่งอยู่แล้ว = ล็อกหมดผลไปแล้ว)
            $pending = ! $accepted && (
                ($stored === 'locked' && ($job === null || $job->isTerminal()))
                || ($stored === 'offered' && $offerLive)
            );

            $availability = null;
            if ($pending && $audience !== 'admin') {
                $availability = $this->availability($rider, $this->contextForOrder($order));
            }

            $lockedAt = $order->getAttribute('preferred_rider_locked_at');
            $statusAt = $order->getAttribute('preferred_rider_lock_status_at');
            $lockedBy = (int) $order->getAttribute('preferred_rider_locked_by');

            $data = [
                'rider' => $this->card($rider, null),
                'status' => $status,
                'status_label' => self::statusLabel($status),
                'pending' => $pending,
                'available_now' => $availability ? (bool) $availability['lockable'] : null,
                'availability' => $availability,
                // ร้านเลือกไรเดอร์คนอื่นไม่ได้ เมื่อล็อกยังมีผลและไรเดอร์ของลูกค้าว่างอยู่
                'pick_disabled' => $pending && ($availability['lockable'] ?? false),
                'locked_at' => $lockedAt ? Carbon::parse($lockedAt)->toIso8601String() : null,
                'status_at' => $statusAt ? Carbon::parse($statusAt)->toIso8601String() : null,
                'locked_by_role' => 'buyer',
                'lock_seconds' => $this->lockSeconds(),
            ];

            if ($audience === 'admin') {
                $data['locked_by'] = $lockedBy > 0 ? ['id' => $lockedBy, 'name' => User::whereKey($lockedBy)->value('name')] : null;
                $data['rider']['rider_id'] = (int) $rider->id;
                $data['rider']['user_id'] = (int) $rider->user_id;
            }

            return $data;
        } catch (\Throwable $e) {
            Log::warning('CustomerRiderLock: present failed', ['order' => $order->getMorphClass().'#'.$order->getKey(), 'error' => $e->getMessage()]);

            return null;
        }
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'locked' => 'ลูกค้าล็อกไว้ รอร้านเรียกไรเดอร์',
            'offered' => 'ส่งงานให้ไรเดอร์ที่ลูกค้าเลือกแล้ว รอตอบรับ',
            'accepted' => 'ไรเดอร์ที่ลูกค้าเลือกรับงานแล้ว',
            'declined' => 'ไรเดอร์ปฏิเสธงาน — เปลี่ยนเป็นไรเดอร์คนอื่น',
            'expired' => 'ไรเดอร์ไม่ตอบรับทันเวลา — เปลี่ยนเป็นไรเดอร์คนอื่น',
            'offline' => 'ไรเดอร์ออฟไลน์ — เปลี่ยนเป็นไรเดอร์คนอื่น',
            'unavailable' => 'ไรเดอร์ไม่ว่างตอนร้านเรียก — เปลี่ยนเป็นไรเดอร์คนอื่น',
            'released' => 'ไรเดอร์คืนงาน — เปลี่ยนเป็นไรเดอร์คนอื่น',
            default => 'ลูกค้าเลือกไรเดอร์ไว้',
        };
    }

    // =====================================================
    // สถานะว่าง + เวลาที่น่าจะว่าง
    // =====================================================

    /**
     * ไรเดอร์คนนี้ว่างให้ล็อกกับร้าน/ออเดอร์นี้ตอนนี้หรือไม่
     *
     * status: available | busy (พร้อม eta) | offline | far | blocked | unavailable
     *
     * @param  array{lat?: float|null, lng?: float|null, store_user_id?: int|null, buyer_id?: int|null, max_km?: float|null}  $ctx
     * @return array{status: string, status_label: string, lockable: bool, distance_km: float|null, eta: array<string, mixed>|null}
     */
    public function availability(Rider $rider, array $ctx = []): array
    {
        $out = fn (string $status, ?float $distance = null, ?array $eta = null) => [
            'status' => $status,
            'status_label' => $eta['label'] ?? self::availabilityLabel($status),
            'lockable' => $status === 'available',
            'distance_km' => $distance !== null ? round($distance, 1) : null,
            'eta' => $eta,
        ];

        if (! $this->social->riderLockable($rider)) {
            return $out('unavailable');
        }

        $storeUserId = (int) ($ctx['store_user_id'] ?? 0);
        $buyerId = (int) ($ctx['buyer_id'] ?? 0);

        if (in_array((int) $rider->user_id, array_filter([$storeUserId, $buyerId]), true)) {
            return $out('unavailable');
        }

        // ร้านแบน / บล็อกกันกับร้านหรือลูกค้า / แบนจากแพลตฟอร์ม
        $parties = [];
        if ($buyerId > 0) {
            $parties[] = ['user_id' => $buyerId, 'role' => 'buyer'];
        }
        if ($storeUserId > 0) {
            $parties[] = ['user_id' => $storeUserId, 'role' => 'store'];
        }
        if ($parties !== [] && in_array((int) $rider->user_id, $this->guard->excludedForParties($parties), true)) {
            return $out('blocked');
        }

        $distance = null;
        $lat = $ctx['lat'] ?? null;
        $lng = $ctx['lng'] ?? null;
        if (DeliveryFeeCalculator::isValidCoordinate($lat, $lng) && $rider->last_latitude !== null && $rider->last_longitude !== null) {
            $distance = DeliveryFeeCalculator::haversineKm((float) $rider->last_latitude, (float) $rider->last_longitude, (float) $lat, (float) $lng);
        }

        $hasActiveJob = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->exists();
        if ($hasActiveJob) {
            return $out('busy', $distance, $this->busyEta($rider));
        }

        $kycRequired = filter_var(config('ekyc.enforce', true), FILTER_VALIDATE_BOOL);
        $ready = Rider::query()
            ->availableForDelivery($this->config)
            ->whereKey($rider->id)
            ->whereHas('user', function ($q) use ($kycRequired) {
                $q->whereNull('blocked_at');
                if ($kycRequired) {
                    $q->where('kyc_status', 'approved');
                }
            })
            ->exists();
        if (! $ready) {
            return $out('offline', $distance);
        }

        $maxKm = isset($ctx['max_km']) && is_numeric($ctx['max_km']) ? (float) $ctx['max_km'] : $this->dispatchRadiusKm();
        if ($distance !== null && $distance > $maxKm) {
            return $out('far', $distance);
        }

        return $out('available', $distance);
    }

    /**
     * เวลาที่ไรเดอร์ติดงานน่าจะว่าง (null = ไม่มีงานค้าง)
     *
     * คิดจากงานที่กำลังทำอยู่: ตำแหน่งล่าสุดของไรเดอร์ → (ยังไม่รับของ: ร้าน + รอรับของ) → ปลายทาง + ส่งมอบ
     * ระยะ = เส้นตรง × rider.road_factor · ความเร็ว rider.avg_speed_kmh
     * ไม่มีพิกัด → ใช้เวลาประมาณของงาน (estimated_duration_minutes) ลบเวลาที่ผ่านไปตั้งแต่รับงาน
     *
     * @return array{minutes: int, free_at: string, free_at_time: string, label: string}|null
     */
    public function busyEta(Rider $rider): ?array
    {
        $jobs = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->orderBy('accepted_at')
            ->orderBy('id')
            ->get();

        if ($jobs->isEmpty()) {
            return null;
        }

        $speed = max(5.0, $this->config->floatSetting('rider.avg_speed_kmh'));
        $factor = max(1.0, $this->config->floatSetting('rider.road_factor'));
        $travel = fn (float $aLat, float $aLng, float $bLat, float $bLng): float => RiderEta::travelMinutes(DeliveryFeeCalculator::haversineKm($aLat, $aLng, $bLat, $bLng), $this->config);

        $lat = $rider->last_latitude !== null ? (float) $rider->last_latitude : null;
        $lng = $rider->last_longitude !== null ? (float) $rider->last_longitude : null;
        $minutes = 0.0;

        foreach ($jobs as $job) {
            $toPickup = in_array($job->status, ['accepted', 'picking_up'], true);
            $hasPickup = DeliveryFeeCalculator::isValidCoordinate($job->pickup_latitude, $job->pickup_longitude);
            $hasDrop = DeliveryFeeCalculator::isValidCoordinate($job->delivery_latitude, $job->delivery_longitude);

            if ($lat !== null && $lng !== null && $hasDrop && (! $toPickup || $hasPickup)) {
                if ($toPickup) {
                    $minutes += $travel($lat, $lng, (float) $job->pickup_latitude, (float) $job->pickup_longitude) + self::PICKUP_WAIT_MINUTES;
                    [$lat, $lng] = [(float) $job->pickup_latitude, (float) $job->pickup_longitude];
                }
                $minutes += $travel($lat, $lng, (float) $job->delivery_latitude, (float) $job->delivery_longitude) + self::HANDOVER_MINUTES;
                [$lat, $lng] = [(float) $job->delivery_latitude, (float) $job->delivery_longitude];

                continue;
            }

            // ไม่มีพิกัด → เวลาประมาณของงานลบเวลาที่ผ่านไป (อย่างน้อย 5 นาที)
            $estimate = (int) $job->estimated_duration_minutes > 0
                ? (int) $job->estimated_duration_minutes + self::PICKUP_WAIT_MINUTES + self::HANDOVER_MINUTES
                : (int) round(((float) $job->distance_km * $factor / $speed * 60) + 10);
            $elapsed = $job->accepted_at ? (int) $job->accepted_at->diffInMinutes(now()) : 0;
            $minutes += max(5, $estimate - $elapsed);

            if ($hasDrop) {
                [$lat, $lng] = [(float) $job->delivery_latitude, (float) $job->delivery_longitude];
            }
        }

        $minutes = max(1, (int) ceil($minutes));
        $freeAt = now()->addMinutes($minutes);
        $time = $freeAt->copy()->timezone((string) config('app.timezone', 'Asia/Bangkok'))->format('H:i');

        return [
            'minutes' => $minutes,
            'free_at' => $freeAt->toIso8601String(),
            'free_at_time' => $time,
            'label' => "ว่างประมาณ {$time} (อีก ~{$minutes} นาที)",
        ];
    }

    public static function availabilityLabel(string $status): string
    {
        return match ($status) {
            'available' => 'ว่าง พร้อมรับงาน',
            'busy' => 'กำลังส่งงานอื่น',
            'offline' => 'ออฟไลน์',
            'far' => 'อยู่ไกลร้านเกินระยะส่ง',
            'blocked' => 'รับงานของร้านนี้ไม่ได้',
            default => 'รับงานไม่ได้ในขณะนี้',
        };
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ไรเดอร์ที่ลูกค้าคนนี้ล็อกได้ = คนโปรด + คนที่ให้หัวใจครบ rider.lock_min_hearts (กติกาเดิม)
     *
     * @return array<int, int>
     */
    private function lockCandidateIds(int $buyerId): array
    {
        $hearted = RiderHeart::query()
            ->where('user_id', $buyerId)
            ->groupBy('rider_id')
            ->havingRaw('COUNT(*) >= ?', [$this->social->lockMinHearts()])
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($this->favoriteRiderIds($buyerId), $hearted)));
    }

    /**
     * บริบทของร้าน: จุดรับของ + เจ้าของร้าน + ระยะส่งไกลสุดของร้าน (ไม่เกินรัศมีกระจายงานสูงสุด)
     *
     * @return array{lat: float|null, lng: float|null, store_user_id: int|null, buyer_id: int|null, max_km: float}
     */
    public function contextForStore(Model $store, ?int $buyerId): array
    {
        $lat = null;
        $lng = null;

        if ($store instanceof VendorStore) {
            $point = $store->riderPickupPoint();
            $lat = $point['latitude'] ?? null;
            $lng = $point['longitude'] ?? null;
        } elseif ($store instanceof FreshMarketSeller) {
            $point = $store->pickupPoint();
            $lat = $point['latitude'] ?? $store->latitude;
            $lng = $point['longitude'] ?? $store->longitude;
        }

        return [
            'lat' => is_numeric($lat) ? (float) $lat : null,
            'lng' => is_numeric($lng) ? (float) $lng : null,
            'store_user_id' => $store->getAttribute('user_id') ? (int) $store->getAttribute('user_id') : null,
            'buyer_id' => $buyerId,
            'max_km' => min($this->config->maxDistanceKmFor($store), $this->dispatchRadiusKm()),
        ];
    }

    /**
     * บริบทของออเดอร์ (ร้านของออเดอร์ + ผู้ซื้อ)
     *
     * @return array{lat: float|null, lng: float|null, store_user_id: int|null, buyer_id: int|null, max_km: float}
     */
    public function contextForOrder(Model $order): array
    {
        $store = $order instanceof Order ? $order->store : ($order instanceof FreshMarketOrder ? $order->seller : null);
        $buyerId = $this->buyerIdOf($order);

        if ($store) {
            $ctx = $this->contextForStore($store, $buyerId);
        } else {
            $ctx = ['lat' => null, 'lng' => null, 'store_user_id' => null, 'buyer_id' => $buyerId, 'max_km' => $this->dispatchRadiusKm()];
        }

        // จุดรับของจริงของออเดอร์ (ร้านเคลื่อนที่ = ตำแหน่งปัจจุบัน)
        if (method_exists($order, 'riderPickupPoint')) {
            try {
                $point = $order->riderPickupPoint();
                if (DeliveryFeeCalculator::isValidCoordinate($point['latitude'] ?? null, $point['longitude'] ?? null)) {
                    $ctx['lat'] = (float) $point['latitude'];
                    $ctx['lng'] = (float) $point['longitude'];
                }
            } catch (\Throwable) {
                // ใช้พิกัดร้าน
            }
        }

        return $ctx;
    }

    private function resolveStore(string $source, int $storeId): ?Model
    {
        return match ($source) {
            'shop' => VendorStore::find($storeId),
            'fresh-market' => FreshMarketSeller::find($storeId),
            default => null,
        };
    }

    private function storeName(Model $store): string
    {
        return (string) ($store instanceof VendorStore ? $store->store_name : $store->getAttribute('shop_name'));
    }

    private function buyerIdOf(Model $order): ?int
    {
        $id = method_exists($order, 'riderCustomerUserId') ? $order->riderCustomerUserId() : $order->getAttribute('user_id');

        return $id ? (int) $id : null;
    }

    /**
     * การ์ดไรเดอร์ (ไม่มีพิกัด/เบอร์) + คะแนนดาว/จำนวนงาน
     *
     * @return array<string, mixed>
     */
    private function card(Rider $rider, ?User $viewer): array
    {
        return array_merge($this->social->personCard($rider, $viewer), [
            'rating' => $rider->rating_count > 0 ? round((float) $rider->rating, 1) : null,
            'rating_count' => (int) $rider->rating_count,
            'completed_jobs' => (int) $rider->completed_jobs,
        ]);
    }

    /**
     * สิทธิ์รับก่อนของไรเดอร์ที่ลูกค้าล็อก (วินาที) — ใช้ค่าเดียวกับ RiderDispatchService (แอดมินตั้งได้ที่หน้าตั้งค่าไรเดอร์)
     */
    public function lockSeconds(): int
    {
        return max(15, $this->config->intSetting('rider.lock_offer_seconds'));
    }

    /**
     * รัศมีกระจายงานสูงสุด (เหมือน RiderDispatchService::maxDispatchRadius)
     */
    private function dispatchRadiusKm(): float
    {
        return max(
            $this->config->floatSetting('rider.offer_radius_km'),
            $this->config->floatSetting('rider.max_offer_radius_km')
        );
    }
}
