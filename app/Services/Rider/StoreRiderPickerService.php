<?php

namespace App\Services\Rider;

use App\Contracts\RiderDeliverable;
use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\StoreFavoriteRider;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Support\RiderEta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ร้านเลือกไรเดอร์ตอนกดเรียก + ไรเดอร์คนโปรด/ที่แบนของร้าน (2026-12-19)
 *
 * เจ้าของ: "การเรียกไรเดอร์ร้านต้องเลือกไรเดอร์ได้ เห็นคะแนนไรเดอร์ หรือจะเลือกยิงไปหาไรเดอร์ที่ใกล้ฉันทั้งหมดก็ได้
 *           ที่รับงานได้คือยังว่าง … มีระบบแบนไรเดอร์ของร้านได้"
 *
 * - candidatesFor(): ไรเดอร์ที่ "ว่างจริงตอนนี้" ใกล้จุดรับของ (online, พิกัดสด, ไม่มีงานค้าง, ไม่ถูกแบน)
 *   + ไรเดอร์คนโปรดของร้านทุกคน (บอกสถานะ ว่าง/ติดงาน/ออฟไลน์/ไกลเกิน) — คนโปรดขึ้นก่อน
 *   แต่ละคนมีคะแนนดาว จำนวนงานที่ส่งสำเร็จ หัวใจ และคะแนนความน่าเชื่อถือ (จำนวนครั้งที่ถูกรายงาน แยกเรื่อง)
 * - ⏱️ (2026-12-23) บอกเวลาถึงร้านโดยประมาณ อายุของตำแหน่ง และเวลาที่คนโปรดที่ติดงานน่าจะว่าง
 *   + ป้าย "ใกล้ที่สุด" (is_nearest) เพราะคนโปรดขึ้นก่อนเสมอ คนแรกในรายการจึงอาจไม่ใช่คนที่ใกล้ที่สุด
 * - ไม่เปิดเผยพิกัด/เบอร์/ทะเบียนเต็ม (ใช้ RiderSocialService::personCard) · ระยะปัด 0.1 กม.
 * - การเลือกจริงตรวจซ้ำตอนสร้างงาน (RiderDispatchService::applyStorePick) — รายการนี้เป็นแค่ภาพ ณ ตอนเปิดหน้าต่าง
 */
class StoreRiderPickerService
{
    private const REPUTATION_SERVICE = 'App\\Services\\Moderation\\PartyReputationService';

    private const BLOCK_SERVICE = 'App\\Services\\Moderation\\PartyBlockService';

    /** จำนวนไรเดอร์ว่างใกล้ร้านที่แสดงสูงสุด */
    private const MAX_NEARBY = 30;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderSocialService $social,
        private readonly RiderPartyGuard $guard,
    ) {}

    /**
     * รายชื่อไรเดอร์ให้ร้านเลือกสำหรับออเดอร์นี้
     *
     * ใช้ได้ทั้งออเดอร์ร้านค้า (Order) และออเดอร์ตลาดไทยพร้อม (FreshMarketOrder — 2026-12-20)
     * customer_lock = ลูกค้าล็อกไรเดอร์คนโปรดไว้ (null = ไม่ได้ล็อก) · pick_disabled = ร้านเลือกคนอื่นไม่ได้
     *
     * แต่ละแถว (2026-12-23):
     * - eta_to_pickup_minutes  เวลาถึงร้านโดยประมาณ (เฉพาะคนที่ว่าง · ไม่ว่าง/ออฟไลน์ = null)
     * - location_age_minutes   ตำแหน่งล่าสุดเก่ากี่นาที (ออฟไลน์/ไม่มีตำแหน่ง = null) — เกิน 5 นาทีหน้าจอต้องเตือน
     * - free_in_minutes        คนโปรดที่ติดงาน น่าจะว่างในอีกกี่นาที (ตำแหน่งเก่าเกิน 5 นาที = null)
     * - is_nearest             คนว่างที่ใกล้ร้านที่สุด (มีได้คนเดียว)
     *
     * @return array{radius_km: float, lock_seconds: int, available_count: int, riders: array<int, array<string, mixed>>, customer_lock: array<string, mixed>|null}
     *
     * @throws RiderJobException INVALID_LOCATION เมื่อร้านยังไม่ได้ปักหมุดจุดรับของ
     */
    public function candidatesFor(RiderDeliverable&Model $order, User $store): array
    {
        $pickup = $order->riderPickupPoint();
        $lat = $pickup['latitude'] ?? null;
        $lng = $pickup['longitude'] ?? null;

        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            throw RiderJobException::invalidLocation('จุดรับของ');
        }

        $lat = (float) $lat;
        $lng = (float) $lng;
        $radius = $this->radiusKm();

        // คู่กรณีของออเดอร์ (ผู้ซื้อ + ร้าน) — ไรเดอร์ที่เป็นคู่กรณีเอง/แบนกัน/ถูกแบนจากแพลตฟอร์ม ไม่แสดง
        $buyerId = (int) (method_exists($order, 'riderCustomerUserId') ? $order->riderCustomerUserId() : $order->getAttribute('user_id'));
        $parties = [['user_id' => $buyerId, 'role' => 'buyer']];
        foreach ($order->riderPartyUserIds() as $userId) {
            if ((int) $userId !== $buyerId) {
                $parties[] = ['user_id' => (int) $userId, 'role' => 'store'];
            }
        }
        $hidden = array_values(array_unique(array_merge(
            array_column($parties, 'user_id'),
            $this->guard->excludedForParties($parties)
        )));

        $favoriteIds = $this->favoriteRiderIds((int) $store->id);

        // ไรเดอร์ว่างใกล้ร้าน
        $latDelta = $radius / 111.0;
        $lngDelta = $radius / (111.0 * max(0.1, cos(deg2rad($lat))));

        $free = $this->availableQuery()
            ->whereBetween('last_latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('last_longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('user_id', $hidden))
            ->with('user')
            // เรียงใกล้ก่อนใน SQL ก่อนตัด 300 คน — ไม่งั้นพื้นที่ที่ไรเดอร์เยอะ คนที่ใกล้ที่สุดอาจหลุดรายการ
            ->tap(fn ($q) => RiderEta::orderByApproxDistance($q, 'last_latitude', 'last_longitude', $lat, $lng))
            ->orderBy('riders.id')
            ->limit(300)
            ->get()
            ->map(fn (Rider $r) => $this->withDistance($r, $lat, $lng))
            ->filter(fn (Rider $r) => $r->getAttribute('distance_to_pickup_km') <= $radius)
            ->sortBy(fn (Rider $r) => $r->getAttribute('distance_to_pickup_km'))
            ->values();

        // แสดงคนใกล้สุดตามจำนวนที่กำหนด + คนโปรดที่ว่างแต่อยู่ไกลกว่านั้น (ไม่งั้นจะไปโผล่เป็น "ออฟไลน์" ทั้งที่ว่าง)
        $nearby = $free->take(self::MAX_NEARBY)
            ->concat($free->slice(self::MAX_NEARBY)->filter(fn (Rider $r) => in_array((int) $r->id, $favoriteIds, true)))
            ->values();
        $nearestId = $this->nearestRiderId($free);

        $availableIds = $nearby->pluck('id')->map(fn ($id) => (int) $id)->all();

        // ไรเดอร์คนโปรดที่ไม่อยู่ในรายการว่าง → แสดงพร้อมสถานะ (เลือกไม่ได้จนกว่าจะว่าง)
        $otherFavorites = $favoriteIds === [] ? collect() : Rider::query()
            ->with('user')
            ->whereIn('id', array_diff($favoriteIds, $availableIds))
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('user_id', $hidden))
            ->get()
            ->map(fn (Rider $r) => $this->withDistance($r, $lat, $lng));

        $all = $nearby->concat($otherFavorites);
        $reputations = $this->reputationsFor($all->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $busyIds = $this->busyRiderIds($otherFavorites->pluck('id')->all());

        $rows = $all->map(function (Rider $rider) use ($store, $favoriteIds, $availableIds, $reputations, $busyIds, $radius, $nearestId) {
            $available = in_array((int) $rider->id, $availableIds, true);
            $distance = $rider->getAttribute('distance_to_pickup_km');

            $status = match (true) {
                $available => 'available',
                in_array((int) $rider->id, $busyIds, true) => 'busy',
                $rider->availability === 'online' && $distance !== null && $distance > $radius => 'far',
                default => 'offline',
            };

            return array_merge($this->social->personCard($rider, $store), [
                'rating' => $rider->rating_count > 0 ? round((float) $rider->rating, 1) : null,
                'rating_count' => (int) $rider->rating_count,
                'completed_jobs' => (int) $rider->completed_jobs,
                'distance_km' => $distance !== null ? round((float) $distance, 1) : null,
                'eta_to_pickup_minutes' => $available ? RiderEta::minutes($distance, $this->config) : null,
                'location_age_minutes' => $status === 'offline' ? null : RiderEta::locationAgeMinutes($rider),
                'free_in_minutes' => $status === 'busy' ? $this->freeInMinutes($rider) : null,
                'is_nearest' => $nearestId !== null && (int) $rider->id === $nearestId,
                'is_favorite' => in_array((int) $rider->id, $favoriteIds, true),
                'status' => $status,
                'status_label' => self::statusLabel($status),
                'selectable' => $available,
                'reputation' => $reputations[(int) $rider->user_id] ?? null,
            ]);
        })
            // คนโปรดที่ว่าง → ว่างคนอื่น (ใกล้ก่อน) → คนโปรดที่ไม่ว่าง
            ->sortBy(fn (array $row) => [$row['selectable'] ? 0 : 1, $row['is_favorite'] ? 0 : 1, $row['distance_km'] ?? 9999])
            ->values()
            ->all();

        return [
            'radius_km' => round($radius, 1),
            'lock_seconds' => max(15, $this->config->intSetting('rider.lock_offer_seconds')),
            'available_count' => count($availableIds),
            'riders' => $rows,
            // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์ไว้ (สิทธิ์ลูกค้าเหนือกว่าร้าน)
            'customer_lock' => app(CustomerRiderLockService::class)->presentFor($order, 'store'),
        ];
    }

    /**
     * ไรเดอร์คนโปรดทั้งหมดของร้าน (หน้าจัดการ "ไรเดอร์ของร้าน")
     *
     * @return array<int, array<string, mixed>>
     */
    public function favoritesOf(User $store): array
    {
        $riders = Rider::query()
            ->with('user')
            ->whereIn('id', $this->favoriteRiderIds((int) $store->id))
            ->get();

        $reputations = $this->reputationsFor($riders->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        return $riders->map(fn (Rider $rider) => array_merge($this->social->personCard($rider, $store), [
            'rating' => $rider->rating_count > 0 ? round((float) $rider->rating, 1) : null,
            'rating_count' => (int) $rider->rating_count,
            'completed_jobs' => (int) $rider->completed_jobs,
            'is_favorite' => true,
            'reputation' => $reputations[(int) $rider->user_id] ?? null,
        ]))->values()->all();
    }

    /**
     * ไรเดอร์ที่ร้านแบนไว้ (หน้าจัดการ "ไรเดอร์ของร้าน")
     *
     * @return array<int, array<string, mixed>>
     */
    public function bannedOf(User $store): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('party_blocks')) {
            return [];
        }

        $blocks = DB::table('party_blocks')
            ->where('blocker_user_id', $store->id)
            ->where('blocker_role', 'store')
            ->where('blocked_role', 'rider')
            ->get(['blocked_user_id', 'reason', 'created_at']);

        $riders = Rider::query()->with('user')->whereIn('user_id', $blocks->pluck('blocked_user_id'))->get()->keyBy('user_id');

        return $blocks->map(function ($block) use ($riders, $store) {
            $rider = $riders->get($block->blocked_user_id);
            if (! $rider) {
                return null;
            }

            return array_merge($this->social->personCard($rider, $store), [
                'rider_user_id' => (int) $rider->user_id,
                'reason' => $block->reason,
                'banned_at' => $block->created_at,
            ]);
        })->filter()->values()->all();
    }

    /**
     * เพิ่ม/เอาออกจากไรเดอร์คนโปรด
     *
     * @throws RiderJobException RIDER_NOT_FOUND
     */
    public function setFavorite(User $store, int $riderId, bool $favorite): bool
    {
        $rider = Rider::query()->whereKey($riderId)->where('status', 'approved')->first();
        if (! $rider) {
            throw RiderJobException::notEligible('ไม่พบไรเดอร์คนนี้', 'RIDER_NOT_FOUND');
        }
        if ((int) $rider->user_id === (int) $store->id) {
            throw RiderJobException::notEligible('เพิ่มตัวเองเป็นไรเดอร์คนโปรดไม่ได้', 'SELF');
        }

        if ($favorite) {
            StoreFavoriteRider::firstOrCreate(['store_user_id' => $store->id, 'rider_id' => $rider->id]);
        } else {
            StoreFavoriteRider::where('store_user_id', $store->id)->where('rider_id', $rider->id)->delete();
        }

        return $favorite;
    }

    /**
     * ร้านแบน/เลิกแบนไรเดอร์ (ผ่านระบบแบนกลาง — แอดมินเห็นทั้งหมด) · แบนแล้วเอาออกจากคนโปรดด้วย
     *
     * @throws RiderJobException เมื่อระบบแบนยังไม่พร้อม / ไม่พบไรเดอร์
     */
    public function setBanned(User $store, int $riderId, bool $banned, ?string $reason = null): bool
    {
        if (! class_exists(self::BLOCK_SERVICE)) {
            throw RiderJobException::notEligible('ระบบแบนยังไม่พร้อมใช้งาน', 'BLOCK_UNAVAILABLE');
        }

        // แบนในนาม "ร้าน" ได้เฉพาะผู้ที่มีร้านจริง (ร้าน e-commerce หรือร้านตลาดไทยพร้อม)
        $hasStore = \App\Models\VendorStore::where('user_id', $store->id)->exists()
            || \App\Models\FreshMarketSeller::where('user_id', $store->id)->exists();
        if (! $hasStore) {
            throw RiderJobException::notEligible('ต้องมีร้านค้าก่อนจึงจะแบนไรเดอร์ได้', 'NO_STORE');
        }

        $rider = Rider::find($riderId);
        if (! $rider || ! $rider->user_id) {
            throw RiderJobException::notEligible('ไม่พบไรเดอร์คนนี้', 'RIDER_NOT_FOUND');
        }

        $blocks = app(self::BLOCK_SERVICE);

        if ($banned) {
            $blocks->block($store, 'store', (int) $rider->user_id, 'rider', $reason !== null ? mb_substr(trim($reason), 0, 255) : null);
            StoreFavoriteRider::where('store_user_id', $store->id)->where('rider_id', $rider->id)->delete();
        } else {
            $blocks->unblock($store, 'store', (int) $rider->user_id, 'rider');
        }

        return $banned;
    }

    /**
     * @return array<int, int>
     */
    public function favoriteRiderIds(int $storeUserId): array
    {
        return StoreFavoriteRider::where('store_user_id', $storeUserId)
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'available' => 'ว่าง พร้อมรับงาน',
            'busy' => 'กำลังส่งงานอื่น',
            'far' => 'อยู่ไกลเกินรัศมี',
            default => 'ออฟไลน์',
        };
    }

    /**
     * รัศมีที่ร้านเลือกไรเดอร์ได้ = รัศมีกระจายงานสูงสุดของระบบ
     */
    private function radiusKm(): float
    {
        return max(
            $this->config->floatSetting('rider.offer_radius_km'),
            $this->config->floatSetting('rider.max_offer_radius_km')
        );
    }

    /**
     * ไรเดอร์ที่พร้อมรับงานจริงตอนนี้ (เงื่อนไขเดียวกับการกระจายงาน: approved, online, พิกัดสด, ไม่มีงานค้าง, บัญชีไม่ถูกบล็อก)
     */
    private function availableQuery()
    {
        $kycRequired = filter_var(config('ekyc.enforce', true), FILTER_VALIDATE_BOOL);

        return Rider::query()
            ->availableForDelivery($this->config)
            ->whereHas('user', function ($q) use ($kycRequired) {
                $q->whereNull('blocked_at');
                if ($kycRequired) {
                    $q->where('kyc_status', 'approved');
                }
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('rider_jobs as active_jobs')
                    ->whereColumn('active_jobs.rider_id', 'riders.id')
                    ->whereIn('active_jobs.status', RiderJob::ACTIVE_STATUSES)
                    ->whereNull('active_jobs.deleted_at');
            });
    }

    /**
     * คนว่างที่ใกล้ร้านที่สุด — นับคนที่ตำแหน่งยังใหม่ก่อน
     *
     * ตำแหน่งที่เก่าเกิน 5 นาทีบอกไม่ได้ว่าตอนนี้อยู่ใกล้จริง จึงใช้เฉพาะเมื่อไม่มีใครตำแหน่งใหม่เลย
     *
     * @param  \Illuminate\Support\Collection<int, Rider>  $free  คนว่างเรียงใกล้ก่อน
     */
    private function nearestRiderId($free): ?int
    {
        $nearest = $free->first(fn (Rider $r) => RiderEta::hasUsablePosition($r)) ?? $free->first();

        return $nearest ? (int) $nearest->id : null;
    }

    /**
     * ไรเดอร์ที่ติดงานน่าจะว่างในอีกกี่นาที (ตำแหน่งเก่าเกินไป/คิดไม่ได้ = null)
     */
    private function freeInMinutes(Rider $rider): ?int
    {
        if (! RiderEta::hasUsablePosition($rider)) {
            return null;
        }

        try {
            $eta = app(CustomerRiderLockService::class)->busyEta($rider);
        } catch (\Throwable $e) {
            Log::warning('StoreRiderPicker: busy eta failed', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);

            return null;
        }

        return $eta !== null ? (int) $eta['minutes'] : null;
    }

    private function withDistance(Rider $rider, float $lat, float $lng): Rider
    {
        $rider->setAttribute('distance_to_pickup_km', $rider->last_latitude !== null && $rider->last_longitude !== null
            ? round(DeliveryFeeCalculator::haversineKm((float) $rider->last_latitude, (float) $rider->last_longitude, $lat, $lng), 2)
            : null);

        return $rider;
    }

    /**
     * @param  array<int, int>  $riderIds
     * @return array<int, int>
     */
    private function busyRiderIds(array $riderIds): array
    {
        if ($riderIds === []) {
            return [];
        }

        return RiderJob::query()
            ->whereIn('rider_id', $riderIds)
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * คะแนนความน่าเชื่อถือ (จากระบบรายงานกลาง) — ยังไม่พร้อม = ไม่แสดง
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array<string, mixed>>
     */
    private function reputationsFor(array $userIds): array
    {
        if ($userIds === [] || ! class_exists(self::REPUTATION_SERVICE)) {
            return [];
        }

        try {
            return (array) app(self::REPUTATION_SERVICE)->summariesFor($userIds, 'rider');
        } catch (\Throwable $e) {
            Log::warning('StoreRiderPicker: reputation lookup failed', ['error' => $e->getMessage()]);

            return [];
        }
    }
}
