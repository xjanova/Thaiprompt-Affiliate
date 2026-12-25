<?php

namespace App\Services\VoiceAlerts;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\VendorStore;
use App\Support\Shop\StoreHours;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * 🏪 ร้านเปิดรับออเดอร์อยู่ไหม + เปิดรอบนี้ตั้งแต่เมื่อไร — ตัวตัดสินเดียวของการเตือนร้าน (2026-12-23)
 *
 * กติกาเจ้าของระบบ: การเตือนร้านต้องดังเสมอแม้เครื่องปิดเสียง "ยกเว้นตอนร้านปิด"
 * ใช้ทั้งตอนเตือนซ้ำ (OrderVoiceAlertService) และตอนเลือกช่องเสียงก่อนส่ง push (OrderPushPolicy)
 *
 * - ร้านค้า: VendorStore::orderBlockReason() (พักร้าน / นอกเวลาเปิด) — เงื่อนไขเดียวกับตอนชำระเงิน
 * - ตลาดไทยพร้อม: FreshMarketSeller::isOpenNow() (กดปิด / เลยเวลา / นอกเวลาเปิด)
 * - ร้านถูกระงับหรือปิดใช้งาน = นับว่าปิด (กดรับออเดอร์ไม่ได้อยู่แล้ว)
 */
class ShopOpenState
{
    private const CACHE_HOURS = 96;

    /**
     * has_hours = ร้านตั้งเวลาเปิด-ปิดไว้ (false = ไม่เคยตั้ง ถือว่าเปิดตลอด → ช่วงเตือนช้าต้องเว้นกลางคืนเอง)
     *
     * @return array{open: bool, since: ?CarbonInterface, has_hours: bool}
     */
    public function market(?VendorStore $store): array
    {
        // ผู้ขายเก่าที่ไม่มีแถวร้าน = ไม่มีเวลาเปิด-ปิดให้ดู → ถือว่าเปิด (ออเดอร์จ่ายเงินแล้วต้องมีคนรู้)
        if (! $store) {
            return ['open' => true, 'since' => null, 'has_hours' => false];
        }

        $hasHours = StoreHours::normalize($store->opening_hours) !== null;

        if ($store->isBlockedFromSelling() || $store->orderBlockReason() !== null) {
            return ['open' => false, 'since' => null, 'has_hours' => $hasHours];
        }

        return ['open' => true, 'since' => StoreHours::openSince($store->opening_hours), 'has_hours' => $hasHours];
    }

    /**
     * @return array{open: bool, since: ?CarbonInterface, has_hours: bool}
     */
    public function food(?FreshMarketSeller $seller): array
    {
        if (! $seller) {
            return ['open' => true, 'since' => null, 'has_hours' => false];
        }

        $hasHours = StoreHours::normalize($seller->opening_hours) !== null;

        if (! $seller->is_active || $seller->is_suspended || ! $seller->isOpenNow()) {
            return ['open' => false, 'since' => null, 'has_hours' => $hasHours];
        }

        return ['open' => true, 'since' => $this->latest($seller->opened_at, StoreHours::openSince($seller->opening_hours)), 'has_hours' => $hasHours];
    }

    /**
     * ร้านของออเดอร์นี้ (ฝั่งผู้ขายคนนี้) เปิดอยู่ไหม
     */
    public function isOpenForOrder(Order|FreshMarketOrder $order, int $sellerUserId): bool
    {
        return $order instanceof FreshMarketOrder
            ? $this->food($order->seller)['open']
            : $this->market($this->storeOf($order, $sellerUserId))['open'];
    }

    /**
     * ร้านค้าของผู้ขายคนนี้ในออเดอร์ (ออเดอร์เก่าหลายผู้ขาย: store_id อาจเป็นของอีกคน → ใช้ร้านปัจจุบันของผู้ขาย)
     */
    public function storeOf(Order $order, int $sellerUserId): ?VendorStore
    {
        $store = $order->store_id ? VendorStore::find($order->store_id) : null;

        return $store && (int) $store->user_id === $sellerUserId ? $store : VendorStore::currentFor($sellerUserId);
    }

    /**
     * จดว่ารอบนี้ร้านปิดหรือเปิด แล้วคืนเวลาที่ร้านกลับมาเปิด (null = ไม่เคยเห็นปิดระหว่างมีออเดอร์รอ)
     *
     * ครอบคลุมการพักร้านแล้วเปิดใหม่ (accepting_orders ไม่มีเวลาบันทึกไว้) — แคชหายได้ อย่างมากไม่เตือนต่อหลังพักร้านเกิน 2 ชม.
     */
    public function noteAndResumedAt(string $shopKey, bool $open): ?CarbonInterface
    {
        $closedKey = 'voice_alert:shop-closed:'.$shopKey;
        $resumedKey = 'voice_alert:shop-resumed:'.$shopKey;

        try {
            if (! $open) {
                // เก็บเวลาที่เห็นว่าปิดครั้งแรกไว้ (ต่ออายุอย่างเดียว ไม่เลื่อนเวลา)
                Cache::put($closedKey, (int) Cache::get($closedKey) ?: now()->getTimestamp(), now()->addHours(self::CACHE_HOURS));

                return null;
            }

            if ($closedAt = (int) Cache::pull($closedKey)) {
                $now = now()->getTimestamp();
                Cache::put($resumedKey, $now, now()->addHours(self::CACHE_HOURS));
                Cache::put('voice_alert:shop-pauses:'.$shopKey, [$closedAt => $now] + $this->pauses($shopKey), now()->addHours(self::CACHE_HOURS));
            }

            $timestamp = Cache::get($resumedKey);

            return $timestamp ? Carbon::createFromTimestamp((int) $timestamp) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ช่วงที่เห็นร้านปิด/พักระหว่างมีออเดอร์รอ (เวลาเริ่ม => เวลากลับมาเปิด, unix) — จดโดย noteAndResumedAt
     *
     * แคชถูกล้าง = ลืมการพักก่อนหน้านั้น (อย่างมากร้านถูกขอให้ชี้แจงเร็วไป ร้านตอบได้ว่าพักอยู่)
     *
     * @return array<int, int>
     */
    public function pauses(string $shopKey): array
    {
        try {
            $oldest = now()->subHours(self::CACHE_HOURS)->getTimestamp();

            return array_filter((array) Cache::get('voice_alert:shop-pauses:'.$shopKey, []), fn ($resumedAt) => (int) $resumedAt >= $oldest);
        } catch (\Throwable) {
            return [];
        }
    }

    public function latest(?CarbonInterface ...$times): ?CarbonInterface
    {
        $latest = null;
        foreach ($times as $time) {
            if ($time !== null && ($latest === null || $time->greaterThan($latest))) {
                $latest = $time;
            }
        }

        return $latest;
    }
}
