<?php

namespace App\Services;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * ตลาดไทยพร้อมบนหน้าแรกของเว็บ: ร้านใกล้ตัว + สินค้าใกล้ตัว (2026-12-26)
 *
 * - near()       รู้ตำแหน่งแล้ว: ทุกชิ้นผ่านการวัดระยะจริงถึงหมุดร้าน เกินรัศมีไม่แสดง
 * - everywhere() ยังไม่รู้ตำแหน่ง: ทั้งตลาด (หน้าเว็บต้องบอกตรง ๆ ว่ายังไม่ได้เรียงตามระยะ)
 *
 * ลำดับเดียวกันทั้งสองแบบ: ร้านที่เปิดอยู่ → โฆษณา → แอดมินเลือก → ดาวเยอะ → ใกล้สุด/มาใหม่
 *
 * 🔒 ตำแหน่งของผู้ใช้ใช้คำนวณครั้งนี้เท่านั้น ไม่บันทึกลงฐานข้อมูล แคช หรือ log
 */
class FreshMarketHomeFeed
{
    /** รัศมีให้เลือกบนหน้าแรก (กม.) — แสดงเฉพาะที่ไม่เกินเพดานในตั้งค่าตลาด */
    public const RADIUS_CHOICES = [3, 5, 10, 20];

    /** จำนวนสินค้าต่อแถว */
    private const RAIL = 12;

    /** สินค้าต่อร้านในรอบแรก — ร้านเดียวลงของเยอะต้องไม่กินทั้งแถว */
    private const PER_SHOP = 3;

    public function __construct(
        private readonly FreshMarketService $market,
        private readonly FreshMarketShopPresenceService $presence,
    ) {}

    /**
     * รัศมีที่เลือกได้ + ค่าเริ่มต้นจากตั้งค่าตลาด
     *
     * @return array{choices: array<int, int>, default: int}
     */
    public function radius(): array
    {
        $settings = FreshMarketSetting::getSettings();
        $max = max(1.0, (float) $settings->max_search_radius_km);
        $choices = array_values(array_filter(self::RADIUS_CHOICES, fn (int $km) => $km <= $max)) ?: [(int) $max];
        $wanted = (float) $settings->default_search_radius_km;

        // ค่าเริ่มต้น = ตัวเลือกที่ใกล้ค่าที่แอดมินตั้งที่สุด
        usort($choices, fn (int $a, int $b) => abs($a - $wanted) <=> abs($b - $wanted));
        $default = $choices[0];
        sort($choices);

        return ['choices' => $choices, 'default' => $default];
    }

    /**
     * สินค้าทั้งตลาด (ยังไม่รู้ตำแหน่งผู้ซื้อ)
     *
     * @return Collection<int, FreshMarketListing>
     */
    public function everywhere(): Collection
    {
        $base = fn () => FreshMarketListing::visibleToBuyers()
            ->inStock()
            ->with('seller:'.FreshMarketSeller::SUMMARY_COLUMNS)
            ->withCount('optionGroups')
            ->latest();

        // ของใหม่ + ของจากร้านที่ขึ้นก่อน (ไม่งั้นร้านโฆษณาที่ลงของไว้นานแล้วจะหลุดจากของใหม่ 60 ชิ้น)
        $promoted = $base()->whereHas('seller', fn ($q) => $q->whereNotNull('promo_type')
            ->orWhere(fn ($r) => $r->where('rating_average', '>=', FreshMarketSeller::TOP_RATED_AVERAGE)
                ->where('rating_count', '>=', FreshMarketSeller::TOP_RATED_MIN_REVIEWS)))
            ->limit(60)->get();

        $sorted = $base()->limit(60)->get()->merge($promoted)
            ->sortBy(fn (FreshMarketListing $l) => [
                $l->seller?->isOpenNow() ? 0 : 1,
                $l->seller?->promoTier() ?? 9,
                $l->seller?->promoRank() ?? 0,
                -($l->created_at?->getTimestamp() ?? 0),
            ])
            ->values();

        return $this->spread($sorted);
    }

    /**
     * ร้านและสินค้าในรัศมีจริงจากตำแหน่งที่ให้มา
     *
     * @return array{shops: array<int, array<string, mixed>>, listings: Collection<int, FreshMarketListing>, open_listings: int, nearest_km: ?float}
     */
    public function near(#[\SensitiveParameter] float $lat, #[\SensitiveParameter] float $lng, float $radiusKm, ?User $viewer = null): array
    {
        $listings = $this->market->searchListings($lat, $lng, $radiusKm, ['sort' => 'recommended']);

        // ในรัศมีไม่มีเลย → บอกว่าร้านใกล้สุดอยู่ห่างแค่ไหน ผู้ใช้จะได้ตัดสินใจขยายเอง ไม่ใช่เจอหน้าว่าง
        $nearest = $listings->isEmpty()
            ? $this->market->searchListings($lat, $lng, (float) FreshMarketSetting::getSettings()->max_search_radius_km)->min('distance_km')
            : null;

        return [
            'shops' => $this->presence->nearbyShops($lat, $lng, $radiusKm, $viewer, 12, true),
            'listings' => $this->spread($listings),
            'open_listings' => $listings->where('shop_is_open', 1)->count(),
            'nearest_km' => $nearest !== null ? round((float) $nearest, 1) : null,
        ];
    }

    /**
     * ระยะไกลสุดที่ไรเดอร์ส่งได้ (กม. จากร้าน · 0 = ไม่จำกัด)
     */
    public function riderMaxKm(): float
    {
        return (float) Setting::get('rider.max_distance_km', DeliveryFeeCalculator::DEFAULTS['rider.max_distance_km']);
    }

    /**
     * จัดแถวไม่ให้ร้านเดียวกินทั้งแถว: รอบแรกไม่เกินร้านละ PER_SHOP ชิ้น ที่ว่างเหลือค่อยเติมจากที่ข้ามไป (ลำดับเดิม)
     *
     * @param  Collection<int, FreshMarketListing>  $listings
     * @return Collection<int, FreshMarketListing>
     */
    private function spread(Collection $listings): Collection
    {
        $seen = [];
        [$first, $rest] = $listings->partition(function (FreshMarketListing $l) use (&$seen) {
            $seen[$l->seller_id] = ($seen[$l->seller_id] ?? 0) + 1;

            return $seen[$l->seller_id] <= self::PER_SHOP;
        });

        return $first->concat($rest)->take(self::RAIL)->values();
    }
}
