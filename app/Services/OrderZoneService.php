<?php

namespace App\Services;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\VendorStore;

/**
 * ออเดอร์นี้เกิดในเขตไหน และใครเป็นผู้ดูแลเขตที่ได้ส่วนแบ่งกองคีย์แมน (เจ้าของสั่ง 2026-12-23)
 *
 * "ออเดอร์ที่เกิดขึ้นในพื้นที่ที่ตัวเองรับผิดชอบเท่านั้นจึงจะได้รับปันผลจากกองคีย์แมน"
 *  - เขตของออเดอร์ = อำเภอของร้าน (GP มาจากร้าน และผู้จัดการเขตมีหน้าที่ดูแลร้านในเขต)
 *    ร้านเคลื่อนที่ = จุดที่ไรเดอร์ไปรับของจริง
 *  - ผู้ดูแล = คนที่จองอำเภอนั้นอยู่ ณ เวลาสั่งซื้อ (ZoneMapService::responsibleAt)
 *  - ต้องอยู่ในรายชื่อที่แอดมินอนุมัติ (คีย์แมน GP หรือผู้จัดการเขต) — เปิดให้ทุกคนจองเขตได้ การจองอย่างเดียวจึงไม่พอ
 */
class OrderZoneService
{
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
        $store = $order->resolveStore();

        return $this->resolve($store ? $this->storeAmphoe($store) : null, $order->created_at, $keymenIds);
    }

    /**
     * เขตและผู้ดูแลของออเดอร์อาหาร/ตลาดสด
     *
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    public function forFreshMarketOrder(FreshMarketOrder $order, array $keymenIds): array
    {
        $seller = $order->seller;
        $code = null;

        if ($seller) {
            $job = $seller->is_mobile
                ? RiderJob::forSource($order)->whereNotNull('pickup_latitude')->whereNotNull('pickup_longitude')->latest('id')->first(['id', 'pickup_latitude', 'pickup_longitude'])
                : null;
            $code = $job
                ? $this->locator->locate((float) $job->pickup_latitude, (float) $job->pickup_longitude, $seller->district, $seller->province)
                : $this->sellerAmphoe($seller);
        }

        return $this->resolve($code, $order->created_at, $keymenIds);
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
     * อำเภอของร้านอาหาร/ตลาดสด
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
     * ร้านที่เปิดขายอยู่แต่ระบบยังไม่รู้ว่าอยู่อำเภอไหน (ออเดอร์ของร้านพวกนี้ไม่มีผู้ดูแลเขตคนไหนได้ส่วนแบ่ง)
     *
     * @return array<int, array{type: string, id: int, name: string}>
     */
    public function shopsWithoutZone(int $limit = 20): array
    {
        $rows = [];

        VendorStore::query()->where('is_active', true)->orderBy('id')
            ->where(fn ($q) => $q->whereNull('pickup_latitude')->orWhere('pickup_latitude', 0))
            ->limit(500)->get()
            ->each(function (VendorStore $s) use (&$rows, $limit) {
                if (count($rows) < $limit && ! $s->isPlatformStore() && ! $s->isAffiliateStore() && $this->storeAmphoe($s) === null) {
                    $rows[] = ['type' => 'shop', 'id' => (int) $s->id, 'name' => (string) $s->store_name];
                }
            });

        FreshMarketSeller::query()->where('is_active', true)->orderBy('id')
            ->where(fn ($q) => $q->whereNull('latitude')->orWhere('latitude', 0))
            ->limit(500)->get()
            ->each(function (FreshMarketSeller $s) use (&$rows, $limit) {
                if (count($rows) < $limit && $this->sellerAmphoe($s) === null) {
                    $rows[] = ['type' => 'food', 'id' => (int) $s->id, 'name' => (string) $s->shop_name];
                }
            });

        return $rows;
    }

    /**
     * @param  array<int, int>  $keymenIds
     * @return array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}
     */
    private function resolve(?string $code, ?\DateTimeInterface $orderedAt, array $keymenIds): array
    {
        if ($code === null) {
            return ['amp_code' => null, 'label' => null, 'user_id' => null, 'problem' => 'ยังไม่รู้เขตของร้าน (ร้านยังไม่ได้ตั้งอำเภอหรือจุดรับของ)'];
        }

        $label = $this->locator->label($code);
        $holder = $this->zones->responsibleAt($code, $orderedAt ?? now());
        $problem = null;

        if ($holder === null) {
            $problem = $label.' ไม่มีผู้ดูแลเขตตอนสั่งซื้อ';
        } elseif (! in_array($holder, $keymenIds, true) && ! $this->zones->isKeyman($holder)) {
            $problem = $label.' มีคนจองเขตไว้ (ไอดี '.$holder.') แต่ยังไม่ได้รับอนุมัติเป็นคีย์แมนหรือผู้จัดการเขต';
            $holder = null;
        }

        return ['amp_code' => $code, 'label' => $label, 'user_id' => $holder, 'problem' => $problem];
    }
}
