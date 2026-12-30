<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Services\ServiceTrades\ProviderAvailability;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\Shop\ExpressDeliveryService;
use Illuminate\Support\Facades\DB;

/**
 * 📦 ไรเดอร์ที่อนุมัติแล้วเปิดรับงาน "ส่งของด่วน" ของร้าน e-commerce (2026-12-30)
 *
 * ส่งของด่วนเป็นงานช่าง (หมวด parcel-delivery) ไม่ใช่งานไรเดอร์ → คนรับงานต้องมีบัญชีผู้รับงานช่าง
 * ไรเดอร์ผ่านการตรวจบัตร ใบขับขี่ และรถมาแล้ว จึงกดครั้งเดียวได้บัญชีนี้เลย ไม่ต้องสมัครและส่งบัตรซ้ำ
 *
 * - บัญชีที่สร้างที่นี่รับได้หมวดเดียวคือส่งของด่วน จะรับงานช่างอย่างอื่นต้องสมัครตามปกติ
 * - มีบัญชีช่างที่อนุมัติแล้ว → เพิ่มหมวดนี้ให้ · รอตรวจ/ไม่ผ่าน/ถูกปิด → ไม่ข้ามผลของทีมงาน
 * - ไรเดอร์ถูกระงับ = ไม่ถูกเสนองานส่งของด่วน (ServiceBookingService::withoutSuspendedRiders)
 */
class ParcelCourierService
{
    /** รถไรเดอร์ → รถที่ตอบได้ในใบเรียกคนส่งของ (รถยนต์ขนของที่มอเตอร์ไซค์ขนได้อยู่แล้ว) */
    private const VEHICLES = [
        'motorcycle' => ['motorcycle'],
        'car' => ['car', 'motorcycle'],
    ];

    private const DEFAULT_RADIUS_KM = 20;

    public function __construct(
        private readonly ExpressDeliveryService $express,
        private readonly ProviderSkills $skills,
        private readonly ProviderAvailability $availability,
    ) {}

    /**
     * สถานะสำหรับหน้าไรเดอร์ (เว็บและแอป) · null = ปิดหมวดนี้อยู่ ไม่ต้องแสดง
     *
     * @return array{joined: bool, open: bool, can_join: bool, reason: ?string, reason_code: ?string, call_fee: float, title: string, text: string}|null
     */
    public function state(Rider $rider): ?array
    {
        $category = $this->express->category();
        if (! $category) {
            return null;
        }

        $provider = $this->providerOf($rider);
        $joined = $provider && $this->working($provider) && $this->takesParcels($provider, $category);
        $block = $joined ? null : $this->joinBlock($rider, $provider);
        $open = $joined && $provider->status !== 'offline';

        return [
            'joined' => $joined,
            'open' => $open,
            'can_join' => ! $joined && $block === null,
            'reason' => $block['message'] ?? null,
            'reason_code' => $block['code'] ?? null,
            'call_fee' => $this->express->callFee(),
            'title' => 'งาน'.ExpressDeliveryService::NAME,
            'text' => match (true) {
                $open => 'เปิดรับงานอยู่ มีงานใหม่ระบบจะแจ้งเตือน ตกลงค่าวิ่งกับผู้ซื้อก่อนไปรับของที่ร้าน',
                $joined => 'คุณรับงานนี้ไว้แล้ว ไปที่หน้างานช่างแล้วเปิดรับงานเมื่อพร้อม',
                default => 'ส่งของจากร้านค้าออนไลน์ให้ผู้ซื้อ คุณตกลงค่าวิ่งกับผู้ซื้อเอง และได้ค่าวิ่งเต็มจำนวน',
            },
        ];
    }

    /**
     * เปิดรับงานส่งของด่วน (กดซ้ำได้ ผลเหมือนเดิม)
     *
     * @throws RiderJobException
     */
    public function join(Rider $rider, ?float $latitude = null, ?float $longitude = null): ServiceProvider
    {
        $category = $this->express->category()
            ?? throw RiderJobException::notEligible('ส่งของด่วนปิดให้บริการชั่วคราว', 'EXPRESS_CLOSED');

        return DB::transaction(function () use ($rider, $category, $latitude, $longitude) {
            // ล็อกแถวไรเดอร์: กดสองครั้งพร้อมกันต้องได้บัญชีเดียว
            $rider = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            $provider = $this->providerOf($rider);

            if ($provider && $this->working($provider) && $this->takesParcels($provider, $category)) {
                return $provider;
            }
            if ($block = $this->joinBlock($rider, $provider)) {
                throw RiderJobException::fromBlockReason($block, $rider);
            }

            $latitude ??= $rider->last_latitude !== null ? (float) $rider->last_latitude : null;
            $longitude ??= $rider->last_longitude !== null ? (float) $rider->last_longitude : null;

            if (! $provider) {
                // ไม่รู้ว่าอยู่แถวไหน = ระบบจะนับว่ารับงานได้ทั้งประเทศ ร้านไกล ๆ จะเห็นว่ามีคนส่งทั้งที่ไม่มี
                if ($latitude === null || $longitude === null) {
                    throw RiderJobException::notEligible('เปิดแอปและอนุญาตตำแหน่งก่อนหนึ่งครั้ง ระบบจะได้ส่งงานที่อยู่ใกล้คุณ', 'LOCATION_REQUIRED');
                }
                $provider = $this->createFor($rider);
            }
            if ($latitude !== null && $longitude !== null) {
                $provider->updateLocation($latitude, $longitude);
            }

            $provider->categories()->syncWithoutDetaching($this->skills->syncPayload([$category->id], [
                $category->id => ['match' => ['vehicle' => self::VEHICLES[$rider->vehicle_type]]],
            ]));

            $rider->forceFill([
                'rider_type' => 'both',
                'service_provider_id' => $provider->id,
                'service_categories' => array_values(array_unique([...array_map('intval', $rider->getServiceCategories()), (int) $category->id])),
            ])->save();

            return $provider->fresh();
        });
    }

    /**
     * เลิกรับงานส่งของด่วน (งานช่างหมวดอื่นอยู่เหมือนเดิม)
     *
     * @throws RiderJobException มีงานส่งของด่วนที่ยังไม่จบ
     */
    public function leave(Rider $rider): void
    {
        $category = $this->express->category();
        $provider = $this->providerOf($rider);
        if (! $category || ! $provider || $provider->trashed()) {
            return;
        }

        DB::transaction(function () use ($rider, $provider, $category) {
            $rider = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            $busy = ServiceBooking::where('provider_id', $provider->id)->where('category_id', $category->id)->live()->exists();
            if ($busy) {
                throw RiderJobException::notEligible('มีงานส่งของด่วนที่ยังไม่จบ จบงานนี้ก่อนแล้วจึงเลิกรับได้', 'HAS_ACTIVE_JOB');
            }

            $provider->categories()->detach($category->id);
            $rider->forceFill([
                'service_categories' => array_values(array_diff(array_map('intval', $rider->getServiceCategories()), [(int) $category->id])),
            ])->save();

            if (! $provider->categories()->exists() && ! $this->availability->hasActiveJob($provider)) {
                $provider->setOffline();
            }
        });
    }

    /** @return array{code: string, message: string}|null */
    private function joinBlock(Rider $rider, ?ServiceProvider $provider): ?array
    {
        // เงื่อนไขเดียวกับเปิดรับงานไรเดอร์: อนุมัติแล้ว ไม่ถูกระงับ เอกสารไม่ค้างตรวจ ยืนยันตัวตนและสอบผ่านแล้ว
        if ($block = $rider->onlineBlockReason()) {
            return $block;
        }
        if (! isset(self::VEHICLES[$rider->vehicle_type])) {
            return ['code' => 'VEHICLE_NOT_FIT', 'message' => 'ส่งของด่วนต้องใช้มอเตอร์ไซค์หรือรถยนต์'];
        }

        return match (true) {
            ! $provider || $this->working($provider) => null,
            $provider->trashed() || $provider->verification_status === 'approved' => ['code' => 'PROVIDER_CLOSED', 'message' => 'บัญชีรับงานช่างของคุณถูกปิดไว้ กรุณาติดต่อทีมงาน'],
            $provider->verification_status === 'rejected' => ['code' => 'PROVIDER_REJECTED', 'message' => 'ใบสมัครช่างของคุณยังไม่ผ่าน แก้ไขใบสมัครแล้วส่งใหม่ก่อน'],
            default => ['code' => 'PROVIDER_PENDING', 'message' => 'ใบสมัครช่างของคุณรอทีมงานตรวจอยู่ ผ่านแล้วกลับมากดได้เลย'],
        };
    }

    private function providerOf(Rider $rider): ?ServiceProvider
    {
        return ServiceProvider::withTrashed()->where('user_id', $rider->user_id)->latest('id')->first();
    }

    private function working(ServiceProvider $provider): bool
    {
        return ! $provider->trashed() && $provider->verification_status === 'approved' && $provider->is_active;
    }

    private function takesParcels(ServiceProvider $provider, ServiceCategory $category): bool
    {
        return $provider->categories()->where('service_categories.id', $category->id)->exists();
    }

    private function createFor(Rider $rider): ServiceProvider
    {
        return ServiceProvider::create([
            'user_id' => $rider->user_id,
            'owner_id' => $rider->user_id,
            'rider_id' => $rider->id,
            'name' => $rider->full_name,
            'display_name' => $rider->full_name,
            'description' => 'ไรเดอร์ที่ผ่านการตรวจแล้ว รับ'.ExpressDeliveryService::NAME.'จากร้านค้า',
            'phone' => $rider->phone,
            'email' => $rider->user?->email,
            'id_card_number' => preg_replace('/\D/', '', (string) $rider->id_card_number) ?: null,
            'auto_accept_bookings' => false,
            'service_all_areas' => true, // วัดจากตำแหน่งล่าสุดของคนส่ง
            'max_distance_km' => (float) ($rider->preferred_radius_km ?: self::DEFAULT_RADIUS_KM),
            'status' => 'offline',
            'verification_status' => 'approved',
            'verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);
    }
}
