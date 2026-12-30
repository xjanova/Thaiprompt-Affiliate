<?php

namespace App\Services;

use App\Models\BrandErrand;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\ServiceBooking;
use App\Models\VendorStore;
use App\Support\TransactionGuard;
use Illuminate\Database\Eloquent\Model;

/**
 * ออเดอร์นี้เกิดในเขตไหน และใครเป็นผู้ดูแลเขตที่ได้ส่วนแบ่งกองคีย์แมน (เจ้าของสั่ง 2026-12-23)
 *
 * "ออเดอร์ที่เกิดขึ้นในพื้นที่ที่ตัวเองรับผิดชอบเท่านั้นจึงจะได้รับปันผลจากกองคีย์แมน"
 *  - เขตของออเดอร์ = อำเภอของร้านตอนสั่งซื้อ (GP มาจากร้าน และผู้จัดการเขตมีหน้าที่ดูแลร้านในเขต)
 *    จำไว้ใน zone_amp_code ตั้งแต่สร้างออเดอร์ — ร้านแก้ที่อยู่หรือปิดร้านก่อนถึงวันแบ่งเงิน ไม่ทำให้คนรับเงินเปลี่ยน
 *    ร้านเคลื่อนที่ = จุดที่ไรเดอร์ไปรับของจริง · ผู้ซื้อมารับเอง = ตำแหน่งร้านตอนสั่ง
 *    ตอนสั่งหาเขตไม่ได้ = จำว่า "ไม่รู้เขต" (UNKNOWN) → กระเป๋ากลาง ร้านมากรอกที่อยู่ทีหลังเพื่อเลือกคนรับเงินไม่ได้
 *  - ผู้ดูแล = คนที่จองอำเภอนั้นอยู่ ณ เวลาสั่งซื้อ (ZoneMapService::responsibleAt)
 *  - ต้องอยู่ในรายชื่อที่แอดมินอนุมัติ (ZoneMapService::isApproved) — เปิดให้ทุกคนจองเขตได้ การจองอย่างเดียวจึงไม่พอ
 *    และเวลาดูแลเขตเริ่มนับจากวันที่ได้รับอนุมัติ (ZoneMapService::approvalChanged) ออเดอร์ก่อนวันอนุมัติไม่นับ
 */
class OrderZoneService
{
    /** ค่าใน orders/fresh_market_orders.zone_amp_code: ตอนสั่งหาเขตของร้านไม่ได้ (null = ยังไม่ได้หา/ออเดอร์เก่า) */
    public const UNKNOWN = '0000';

    private const NO_SHOP_ZONE = 'ไม่รู้เขตของร้านตอนสั่งซื้อ (ร้านยังไม่ได้ตั้งอำเภอ/จุดรับของ ชื่ออำเภอใช้ไม่ได้ หรือหมุดอยู่นอกแผนที่)';

    private const NO_PICKUP = 'ไม่รู้เขตของจุดที่ไรเดอร์ไปรับของ';

    private const NO_JOB_SPOT = 'งานนี้ไม่มีหมุดสถานที่ทำงาน (เช่น งานออนไลน์) หรือหมุดอยู่นอกแผนที่';

    /** ช่องที่บอกตำแหน่งร้านค้า */
    private const STORE_LOCATION = ['pickup_latitude', 'pickup_longitude', 'store_city', 'store_state'];

    /** ช่องที่บอกที่ตั้งร้านอาหาร/ตลาดไทยพร้อมตามที่ลงทะเบียน */
    private const SELLER_LOCATION = ['latitude', 'longitude', 'district', 'province'];

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * เขตและผู้ดูแลของออเดอร์ร้านค้า
     *
     * @param  array<int, int>  $keymenIds  รายชื่อคีย์แมน GP (gp_split.keymen_user_ids)
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forOrder(Order $order, array $keymenIds): array
    {
        // null = ออเดอร์เก่าก่อนมีคอลัมน์นี้ หรือตอนสั่งไฟล์แผนที่อ่านไม่ได้ → ดูจากร้านตอนนี้
        $code = $order->zone_amp_code ?? $this->orderShopAmphoe($order);

        return $this->resolve($code, $order->created_at, $keymenIds);
    }

    /**
     * เขตและผู้ดูแลของออเดอร์อาหาร/ตลาดไทยพร้อม
     *
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forFreshMarketOrder(FreshMarketOrder $order, array $keymenIds): array
    {
        // ร้านที่ลบไปแล้วก่อนถึงวันแบ่งเงินยังต้องรู้เขต
        $seller = $order->seller ?? ($order->seller_id ? FreshMarketSeller::withTrashed()->find($order->seller_id) : null);

        // ร้านเคลื่อนที่: มีจุดที่ไรเดอร์รับของจริงแล้วใช้จุดนั้นอย่างเดียว ที่อยู่ที่ลงทะเบียน (มักเป็นบ้านเจ้าของร้าน) ไม่เกี่ยว
        $code = $seller?->is_mobile ? $this->riderPickupAmphoe($order, $seller) : null;
        $code ??= $order->zone_amp_code ?? ($seller ? $this->sellerAmphoe($seller) : null);

        return $this->resolve($code, $order->created_at, $keymenIds);
    }

    /**
     * เขตและผู้ดูแลของค่าเที่ยวไรเดอร์ 1 งาน (เจ้าของสั่ง 2026-12-25) — เขตเดียวกับ GP ของออเดอร์นั้น
     *
     * งานที่ไม่มีออเดอร์ต้นทาง (หรือออเดอร์ถูกลบ) → อำเภอของจุดที่ไรเดอร์ไปรับของ
     *
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forRiderJob(RiderJob $job, array $keymenIds): array
    {
        $source = $job->deliverableSource();

        return match (true) {
            $source instanceof Order => $this->forOrder($source, $keymenIds),
            $source instanceof FreshMarketOrder => $this->forFreshMarketOrder($source, $keymenIds),
            $source instanceof BrandErrand => $this->forErrand($source, $keymenIds),
            default => $this->resolve(
                $this->locator->locate(self::coordinate($job->pickup_latitude), self::coordinate($job->pickup_longitude)),
                $job->created_at,
                $keymenIds,
                self::NO_PICKUP
            ),
        };
    }

    /**
     * เขตและผู้ดูแลของรายการฝากซื้อ = อำเภอของสาขาแบรนด์ที่ไรเดอร์ไปซื้อ (จุดรับของที่จำไว้กับงานตอนสั่ง)
     *
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forErrand(BrandErrand $errand, array $keymenIds): array
    {
        $job = $errand->rider_job_id ? RiderJob::withTrashed()->find($errand->rider_job_id, ['id', 'pickup_latitude', 'pickup_longitude']) : null;
        $branch = $errand->branch;

        return $this->resolve(
            $this->locator->locate(
                self::coordinate($job?->pickup_latitude ?? $branch?->latitude),
                self::coordinate($job?->pickup_longitude ?? $branch?->longitude),
                $branch?->district,
                $branch?->province
            ),
            $errand->created_at,
            $keymenIds,
            self::NO_PICKUP
        );
    }

    /**
     * เขตและผู้ดูแลของค่างานบริการที่จ่ายผ่านระบบ = อำเภอของจุดที่ไปทำงาน
     *
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forServiceBooking(?ServiceBooking $booking, array $keymenIds): array
    {
        $spot = $booking?->customerSpot();

        return $this->resolve(
            $this->locator->locate(self::coordinate($spot?->latitude), self::coordinate($spot?->longitude)),
            $booking?->created_at,
            $keymenIds,
            self::NO_JOB_SPOT
        );
    }

    private static function coordinate(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * จำเขตของร้านไว้กับออเดอร์ (เรียกจาก Order ตอนสร้าง และตอนออเดอร์ที่ยังไม่รู้เขตจ่ายเงิน/เปลี่ยนสถานะ)
     *
     * ตอนสร้างรู้แค่ store_id — ออเดอร์ที่รู้ร้านจากรายการสินค้าเท่านั้นได้เขตตอนจ่ายเงิน (รายการถูกบันทึกครบแล้ว)
     */
    public function stampOrder(Order $order): void
    {
        $attributes = $order->getAttributes();
        // โหลดมาไม่ครบคอลัมน์ → ไม่รู้ว่ามีเขตแล้วหรือยัง ไม่แตะ
        $known = $order->wasRecentlyCreated || (array_key_exists('zone_amp_code', $attributes) && array_key_exists('store_id', $attributes));
        if ($order->exists && (! $known || ($attributes['zone_amp_code'] ?? null) !== null)) {
            return;
        }

        $this->stamp($order, function () use ($order) {
            // ยังไม่รู้ว่าร้านไหนขาย (ไม่ผูกร้าน และรายการสินค้ายังไม่ถูกบันทึก) → รอรอบหน้า ยังสรุปว่าไม่รู้เขตไม่ได้
            if (! $order->store_id && (! $order->exists || ! $order->items()->exists())) {
                return null;
            }

            return $this->orderShopAmphoe($order, true) ?? self::UNKNOWN;
        });
    }

    /**
     * จำเขตไว้กับออเดอร์อาหาร/ตลาดไทยพร้อมตอนสั่ง — ร้านเคลื่อนที่ใช้ตำแหน่งตอนนั้น ไม่มีตำแหน่งจึงใช้ที่อยู่ที่ลงทะเบียน
     */
    public function stampFreshMarketOrder(FreshMarketOrder $order): void
    {
        $this->stamp($order, function () use ($order) {
            $seller = $order->seller_id ? FreshMarketSeller::withTrashed()->find($order->seller_id) : null;
            if (! $seller) {
                return null;
            }

            return ($seller->isMobileShop() && $seller->hasCurrentLocation()
                ? $this->mobileShopAmphoe($seller, (float) $seller->current_latitude, (float) $seller->current_longitude)
                : $seller->zone_amp_code ?? $this->sellerAmphoe($seller)) ?? self::UNKNOWN;
        });
    }

    /**
     * จำเขตไว้กับร้าน — คิดใหม่เฉพาะร้านใหม่หรือตอนที่อยู่/หมุดเปลี่ยน (หาอำเภอจากพิกัดครั้งแรกของ process ใช้ราว 44 ms)
     */
    public function stampShop(VendorStore|FreshMarketSeller $shop): void
    {
        $fields = $shop instanceof VendorStore ? self::STORE_LOCATION : self::SELLER_LOCATION;
        if ($shop->exists && ! $shop->isDirty($fields)) {
            return;
        }

        $this->stamp($shop, function () use ($shop, $fields) {
            // โหลดร้านมาไม่ครบช่อง → เติมช่องที่ขาดจากฐานข้อมูลก่อน ไม่งั้นได้เขตจากข้อมูลครึ่งเดียว
            $missing = $shop->exists ? array_diff($fields, array_keys($shop->getAttributes())) : [];
            if ($missing !== []) {
                $row = $shop->newQueryWithoutScopes()->whereKey($shop->getKey())->toBase()->first(array_values($missing));
                $shop = (clone $shop)->forceFill((array) $row);
            }

            return $this->shopAmphoe($shop);
        });
    }

    /**
     * ใส่เขตลงแถวที่กำลังจะบันทึก — หาเขตไม่ได้ต้องไม่ทำให้การสั่งซื้อ/บันทึกร้านล้ม (ปล่อยว่างไว้ให้หาใหม่ตอนแบ่งเงิน)
     *
     * @param  callable(): ?string  $find  ออเดอร์: UNKNOWN = หาแล้วไม่รู้เขต (ไม่หาใหม่อีก) · null = ยังหาไม่ได้ในรอบนี้
     */
    private function stamp(Model $row, callable $find): void
    {
        try {
            $code = $find();
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);
            report($e);
            $code = null;
        }

        if ($code !== ($row->getAttributes()['zone_amp_code'] ?? null)) {
            $row->setAttribute('zone_amp_code', $code);
        }
    }

    /**
     * อำเภอของร้านที่ขายออเดอร์นี้
     *
     * มี store_id → ร้านนั้นร้านเดียว แม้ถูกลบไปแล้ว (ไม่ถอยไปใช้ร้านอื่นของเจ้าของคนเดียวกัน เงินจะไปผิดเขต)
     *
     * @param  bool  $cached  ใช้เขตที่จำไว้กับร้านได้ (ตอนสั่งซื้อ) · false = คิดจากที่อยู่ร้านตอนนี้
     */
    private function orderShopAmphoe(Order $order, bool $cached = false): ?string
    {
        $codeOf = fn (VendorStore $store) => ($cached ? $store->zone_amp_code : null) ?? $this->storeAmphoe($store);

        if ($order->store_id) {
            // อ่านทั้งแถวจากฐานข้อมูลก่อน — relation ที่โหลดไว้มักเลือกมาแค่ชื่อร้าน
            $store = VendorStore::withTrashed()->find($order->store_id)
                ?? ($order->relationLoaded('store') ? $order->getRelation('store') : null);

            return $store ? $codeOf($store) : null;
        }

        // ออเดอร์เก่าที่ไม่ได้ผูกร้าน: ดูจากสินค้า → ร้านของผู้ขาย · ถ้าได้หลายเขต = ไม่รู้เขต ไม่เดา
        $items = $order->items()->get(['id', 'order_id', 'seller_id', 'product_id']);
        $sellerIds = $items->pluck('seller_id')->map(fn ($id) => (int) $id)->filter()->unique();
        if ($sellerIds->count() !== 1) {
            return null;
        }

        $storeIds = Product::withTrashed()->whereKey($items->pluck('product_id')->filter()->unique()->all())
            ->whereNotNull('store_id')->distinct()->pluck('store_id');
        $stores = $storeIds->isNotEmpty()
            ? VendorStore::withTrashed()->whereKey($storeIds->all())->get()
            // นับร้านที่ลบหลังออเดอร์นี้ด้วย (อาจเป็นร้านที่ขาย) แต่ไม่นับร้านที่ปิดไปก่อนแล้ว
            : VendorStore::withTrashed()->where('user_id', $sellerIds->first())
                ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('deleted_at', '>', $order->created_at ?? now()))
                ->limit(20)->get();
        $codes = $stores->map($codeOf)->unique();

        return $codes->count() === 1 ? $codes->first() : null;
    }

    /**
     * อำเภอของจุดที่ไรเดอร์รับของ (null = ออเดอร์นี้ไม่มีจุดรับของ · UNKNOWN = มีจุดแต่ไม่รู้ว่าเขตไหน)
     */
    private function riderPickupAmphoe(FreshMarketOrder $order, FreshMarketSeller $seller): ?string
    {
        $job = RiderJob::forSource($order)->whereNotNull('pickup_latitude')->whereNotNull('pickup_longitude')
            ->latest('id')->first(['id', 'pickup_latitude', 'pickup_longitude']);

        return $job
            ? $this->mobileShopAmphoe($seller, (float) $job->pickup_latitude, (float) $job->pickup_longitude) ?? self::UNKNOWN
            : null;
    }

    /**
     * อำเภอของร้านเคลื่อนที่จากจุดที่อยู่จริง — จุดหลุดแผนที่ (เกาะ/ชายแดน) ใช้อำเภอที่ลงทะเบียนได้
     * เฉพาะเมื่อเป็นอำเภอที่ใกล้จุดนั้นที่สุดด้วย ไม่งั้นผู้ดูแลเขตบ้านเจ้าของร้านจะได้เงินของเขตอื่น
     */
    private function mobileShopAmphoe(FreshMarketSeller $seller, float $lat, float $lng): ?string
    {
        return $this->locator->fromPoint($lat, $lng)
            ?? $this->locator->confirmNearest($lat, $lng, $seller->zone_amp_code ?? $this->sellerAmphoe($seller));
    }

    /**
     * อำเภอของร้านค้า (จุดรับของที่ปักหมุด + อำเภอ/จังหวัดในที่อยู่ร้าน)
     */
    public function storeAmphoe(VendorStore $store): ?string
    {
        return $this->locator->locate(
            $store->hasPickupLocation() ? (float) $store->pickup_latitude : null,
            $store->hasPickupLocation() ? (float) $store->pickup_longitude : null,
            $store->store_city,
            $store->store_state,
        );
    }

    /**
     * อำเภอของร้านอาหาร/ตลาดไทยพร้อมตามที่ลงทะเบียน
     */
    public function sellerAmphoe(FreshMarketSeller $seller): ?string
    {
        return $this->locator->locate(
            $seller->latitude !== null ? (float) $seller->latitude : null,
            $seller->longitude !== null ? (float) $seller->longitude : null,
            $seller->district,
            $seller->province,
        );
    }

    /**
     * อำเภอจากที่อยู่/หมุดของร้านตอนนี้
     */
    private function shopAmphoe(VendorStore|FreshMarketSeller $shop): ?string
    {
        return $shop instanceof VendorStore ? $this->storeAmphoe($shop) : $this->sellerAmphoe($shop);
    }

    /**
     * ร้านที่เปิดขายอยู่แต่ระบบยังไม่รู้ว่าอยู่อำเภอไหน พร้อมเหตุผล (ออเดอร์ของร้านพวกนี้ไม่มีผู้ดูแลเขตคนไหนได้ส่วนแบ่ง)
     *
     * ดูจากเขตที่จำไว้กับร้าน (zone_amp_code) · ร้านที่ยังว่างแต่หาเขตได้แล้ว (เช่น ไฟล์แผนที่เพิ่งแก้) → เติมให้เลย
     *
     * @return array<int, array{type: string, id: int, name: string, reason: string}>
     */
    public function shopsWithoutZone(int $limit = 20): array
    {
        $stores = VendorStore::query()->where('is_active', true)->whereNull('zone_amp_code')
            ->where('store_slug', '!=', VendorStore::PLATFORM_STORE_SLUG)
            ->whereNotIn('store_type', [VendorStore::STORE_TYPE_LAZADA, VendorStore::STORE_TYPE_ALIEXPRESS])
            ->orderBy('id')->limit(500)->get();
        $sellers = FreshMarketSeller::query()->where('is_active', true)->whereNull('zone_amp_code')
            ->orderBy('id')->limit(500)->get();

        $rows = [];
        foreach ($stores->concat($sellers) as $shop) {
            if (count($rows) >= $limit) {
                break;
            }

            $code = $this->shopAmphoe($shop);
            if ($code !== null) {
                // ไม่ผ่าน Eloquent: ไม่ให้ updated_at/hook ของร้านทำงานเพราะแอดมินเปิดหน้านี้
                $shop->newQueryWithoutScopes()->toBase()->where('id', $shop->id)->whereNull('zone_amp_code')->update(['zone_amp_code' => $code]);

                continue;
            }

            $isStore = $shop instanceof VendorStore;
            $rows[] = [
                'type' => $isStore ? 'shop' : 'food',
                'id' => (int) $shop->id,
                'name' => (string) ($isStore ? $shop->store_name : $shop->shop_name),
                'reason' => $isStore
                    ? $this->unknownReason($shop->hasPickupLocation(), $shop->store_city, $shop->store_state)
                    : $this->unknownReason($shop->hasPickupLocation(), $shop->district, $shop->province),
            ];
        }

        return $rows;
    }

    /**
     * ทำไมร้านนี้ยังไม่รู้เขต และต้องแก้อะไร
     */
    private function unknownReason(bool $hasPin, ?string $district, ?string $province): string
    {
        $district = trim((string) $district);
        $province = trim((string) $province);
        $pin = $hasPin ? 'หมุดร้านอยู่นอกแผนที่อำเภอ' : 'ยังไม่ได้ปักหมุดร้าน';

        return match (true) {
            $district === '' && $province === '' => $pin.' และยังไม่ได้เลือกอำเภอ/จังหวัด',
            $district === '' => $pin.' และเลือกจังหวัดแล้วแต่ยังไม่ได้เลือกอำเภอ',
            $province === '' => $pin.' และกรอกอำเภอแล้วแต่ยังไม่ได้เลือกจังหวัด',
            $this->locator->fromNames($district, $province) !== null => 'หมุดร้านอยู่ไกลจากที่อยู่ที่กรอก ("'.$district.' / '.$province.'") — ต้องปักหมุดใหม่ หรือแก้อำเภอ/จังหวัดให้ตรงกับหมุด',
            default => $pin.' และระบบไม่รู้จักชื่อ "'.$district.' / '.$province.'" — ต้องแก้ชื่ออำเภอ/จังหวัดให้ตรงกับรายการ หรือปักหมุดร้านใหม่',
        };
    }

    /**
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    private function resolve(?string $code, ?\DateTimeInterface $orderedAt, array $keymenIds, string $unknown = self::NO_SHOP_ZONE): array
    {
        if ($code === null || $code === self::UNKNOWN) {
            return ['amp_code' => null, 'label' => null, 'user_id' => null, 'problem' => $unknown];
        }

        $label = $this->locator->label($code);
        $holder = $this->zones->responsibleAt($code, $orderedAt ?? now());
        $problem = null;

        if ($holder === null) {
            $problem = $label.' ไม่มีผู้ดูแลเขตตอนสั่งซื้อ';
        } elseif (! $this->zones->isApproved($holder, $keymenIds)) {
            $problem = $label.' มีคนจองเขตไว้ (ไอดี '.$holder.') แต่ยังไม่ได้รับอนุมัติเป็นคีย์แมนหรือผู้จัดการเขต';
            $holder = null;
        }

        return ['amp_code' => $code, 'label' => $label, 'user_id' => $holder, 'problem' => $problem];
    }
}
