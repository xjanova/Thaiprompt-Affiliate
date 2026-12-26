<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Services\FreshMarketHomeFeed;
use App\Services\FreshMarketService;
use App\Services\FreshMarketShopPresenceService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 📍 ร้าน/สินค้าใกล้บ้านบนหน้าแรก: รัศมีจริง + ร้านโฆษณา/แอดมินเลือก/ดาวเยอะขึ้นก่อน (เจ้าของ 2026-12-26)
 *
 * จุดยืนของผู้ซื้อในเทสต์ = หมุดร้านตั้งต้น (13.7291, 100.5210) · 0.01 องศาละติจูด ≈ 1.11 กม.
 */
#[Group('rider-r2')]
class FreshMarketNearMeTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    private const LAT = 13.7291;

    private const LNG = 100.5210;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->freshMarketWorld();
    }

    public function test_only_shops_inside_the_real_radius_are_shown(): void
    {
        $this->shopAt('ร้านใกล้', 1.0);
        $this->shopAt('ร้านกลาง', 4.0);
        $this->shopAt('ร้านไกล', 12.0);

        $data = $this->feed(['radius' => 5])->assertOk()->json('data');
        $this->assertSame(2, $data['shops']);
        $this->assertSame(2, $data['listings']);
        $this->assertStringContainsString('ร้านใกล้', $data['shops_html']);
        $this->assertStringContainsString('ร้านกลาง', $data['listings_html']);
        $this->assertStringNotContainsString('ร้านไกล', $data['shops_html'].$data['listings_html']);

        $this->assertSame(3, $this->feed(['radius' => 20])->json('data.shops'));
    }

    public function test_products_follow_the_shop_when_it_moves(): void
    {
        [$seller, $listing] = $this->shopAt('ร้านย้ายที่', 1.0);
        // สินค้าจำพิกัดตอนลงขายไว้ (เหมือน createListing) แล้วร้านย้ายไปไกล 30 กม.
        $listing->update(['latitude' => $seller->latitude, 'longitude' => $seller->longitude]);
        $seller->update(['latitude' => self::LAT + 30 / 111.2]);

        $this->assertSame(0, $this->feed(['radius' => 10])->json('data.listings'), 'สินค้าต้องไม่ค้างอยู่ที่หมุดเดิมของร้าน');
        $this->assertEqualsWithDelta(30, $this->feed(['radius' => 10])->json('data.nearest_km'), 0.5);
        $this->assertEqualsWithDelta((float) $seller->fresh()->latitude, $listing->fresh('seller')->displayCoordinates()['latitude'], 0.00001);

        // ร้านไม่ได้ปักหมุด = ใช้พิกัดสินค้าแทน
        $seller->forceFill(['latitude' => null, 'longitude' => null])->save();
        $this->assertSame(1, $this->feed(['radius' => 5])->json('data.listings'));
    }

    public function test_price_sort_works_together_with_near_me(): void
    {
        $this->shopAt('ร้านใกล้แพง', 0.5, ['price' => 300]);
        $this->shopAt('ร้านไกลถูก', 3.0, ['price' => 20]);
        $this->shopAt('ร้านปิดถูกสุด', 1.0, ['price' => 5], ['is_open' => false]);

        $names = fn (string $sort) => app(FreshMarketService::class)
            ->searchListings(self::LAT, self::LNG, 10, ['sort' => $sort])
            ->map(fn (FreshMarketListing $l) => $l->seller->shop_name)->all();

        $this->assertSame(['ร้านไกลถูก', 'ร้านใกล้แพง', 'ร้านปิดถูกสุด'], $names('price_asc'));
        $this->assertSame(['ร้านใกล้แพง', 'ร้านไกลถูก', 'ร้านปิดถูกสุด'], $names('price_desc'));
        $this->assertSame(['ร้านใกล้แพง', 'ร้านไกลถูก', 'ร้านปิดถูกสุด'], $names('distance'));

        $near = ['lat' => self::LAT, 'lng' => self::LNG, 'radius' => 10, 'sort' => 'price_asc'];
        $this->assertSame(20.0, (float) $this->getJson(route('taladsod.api.listings', $near))->assertOk()->json('data.0.price'));
    }

    public function test_ads_then_admin_picks_then_top_rated_come_first(): void
    {
        $this->shopAt('ร้านธรรมดา', 0.3);
        $this->shopAt('ร้านดาวเยอะ', 2.0, [], ['rating_average' => 4.8, 'rating_count' => 9]);
        $this->shopAt('ร้านดาวเดียวรีวิว', 0.6, [], ['rating_average' => 5, 'rating_count' => 1]);
        $this->shopAt('ร้านแอดมินเลือก', 3.0, [], ['promo_type' => 'pick']);
        $this->shopAt('ร้านโฆษณา', 4.0, [], ['promo_type' => 'ad', 'promo_ends_at' => now()->addDay()]);
        $this->shopAt('ร้านโฆษณาหมดอายุ', 1.0, [], ['promo_type' => 'ad', 'promo_ends_at' => now()->subMinute()]);
        $this->shopAt('ร้านโฆษณายังไม่เริ่ม', 1.5, [], ['promo_type' => 'ad', 'promo_starts_at' => now()->addDay(), 'promo_ends_at' => now()->addDays(3)]);
        // ลงของทีหลังแต่ลำดับโฆษณาอยู่หลัง — ลำดับเท่ากันระบบให้ของใหม่กว่าขึ้นก่อน เทสต์จึงต้องกำหนดลำดับให้ชัด
        $this->travel(2)->seconds();
        $this->shopAt('ร้านโฆษณานอกรัศมี', 9.0, [], ['promo_type' => 'ad', 'promo_rank' => 200, 'promo_ends_at' => now()->addDay()]);

        $expected = ['ร้านโฆษณา', 'ร้านแอดมินเลือก', 'ร้านดาวเยอะ', 'ร้านธรรมดา', 'ร้านดาวเดียวรีวิว', 'ร้านโฆษณาหมดอายุ', 'ร้านโฆษณายังไม่เริ่ม'];

        $listings = app(FreshMarketService::class)->searchListings(self::LAT, self::LNG, 5, ['sort' => 'recommended']);
        $this->assertSame($expected, $listings->map(fn ($l) => $l->seller->shop_name)->all());

        // SQL กับ PHP ต้องตัดสินตรงกัน ไม่งั้นป้ายกับลำดับจะขัดกัน
        foreach ($listings as $l) {
            $this->assertSame((int) $l->promo_tier, $l->seller->promoTier(), $l->seller->shop_name);
        }

        $presence = app(FreshMarketShopPresenceService::class);
        $shops = $presence->nearbyShops(self::LAT, self::LNG, 5, null, 30, true);
        $this->assertSame($expected, array_column($shops, 'shop_name'));
        $this->assertSame(['type' => 'ad', 'label' => 'โฆษณา'], $shops[0]['recommend']);
        $this->assertNull($shops[3]['recommend']);

        // แอปรุ่นเก่าไม่มีป้ายโฆษณา จึงยังเรียงตามระยะเหมือนเดิม
        $this->assertSame('ร้านธรรมดา', $presence->nearbyShops(self::LAT, self::LNG, 5)[0]['shop_name']);

        $this->assertStringContainsString('โฆษณา', $this->feed(['radius' => 5])->json('data.shops_html'));
        $this->assertSame('ร้านโฆษณา', app(FreshMarketHomeFeed::class)->everywhere()->first()->seller->shop_name);
    }

    public function test_one_shop_does_not_fill_the_whole_row(): void
    {
        [$big] = $this->shopAt('ร้านของเยอะ', 0.2);
        foreach (range(1, 14) as $i) {
            $this->listingOf($big, ['title' => 'ของเยอะ '.$i]);
        }
        $this->shopAt('ร้านเล็ก', 2.0);

        foreach ([app(FreshMarketHomeFeed::class)->everywhere(), app(FreshMarketHomeFeed::class)->near(self::LAT, self::LNG, 5)['listings']] as $row) {
            $this->assertCount(12, $row);
            $this->assertContains('ร้านเล็ก', $row->take(4)->map(fn ($l) => $l->seller->shop_name)->all());
        }
    }

    public function test_choosing_a_district_and_bad_input(): void
    {
        // เขตบางรักอยู่ห่างหมุดตั้งต้นไม่ถึง 1 กม.
        $this->shopAt('ร้านบางรัก', 0.1);
        $this->getJson(route('taladsod.api.near-me', ['amp' => '1004', 'radius' => 3]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.shops', 1)
            ->assertJsonPath('data.place', 'เขตบางรัก กรุงเทพมหานคร');

        foreach ([[], ['lat' => 'x', 'lng' => 1], ['lat' => 95, 'lng' => 100], ['amp' => '9999'], ['amp' => ['1004']], ['amp' => '1004', 'radius' => 900]] as $bad) {
            $this->getJson(route('taladsod.api.near-me', $bad))->assertStatus(422)->assertJsonPath('success', false);
        }

        $places = $this->getJson(route('taladsod.api.places'))->assertOk()->json('data');
        $this->assertCount(77, $places);
        $this->assertSame('กรุงเทพมหานคร', array_key_first($places));
        $this->assertContains(['1004', 'บางรัก'], $places['กรุงเทพมหานคร']);
    }

    public function test_shop_names_are_escaped_and_owner_only_fields_stay_private(): void
    {
        $this->shopAt('<img src=x onerror=alert(1)>', 0.5, [], ['promo_type' => 'pick', 'promo_rank' => 7]);
        $data = $this->feed(['radius' => 5])->json('data');
        $this->assertStringNotContainsString('<img src=x', $data['shops_html'].$data['listings_html']);

        $json = FreshMarketSeller::first()->toJson();
        foreach (['promo_type', 'promo_rank', 'promo_ends_at'] as $field) {
            $this->assertStringNotContainsString($field, $json);
        }
    }

    public function test_only_admin_can_put_a_shop_first(): void
    {
        [$seller] = $this->shopAt('ร้านขอโฆษณา', 0.5);
        $url = route('admin.fresh-market.sellers.promo', $seller);

        $this->post($url, ['promo_type' => 'ad', 'promo_ends_on' => now()->addWeek()->format('Y-m-d')])->assertRedirect();
        $this->actingAs($seller->user)->post($url, ['promo_type' => 'pick']);
        $this->assertNull($seller->fresh()->promo_type, 'ร้านตั้งเองไม่ได้');
        $seller->fresh()->update(['promo_type' => 'ad']);
        $this->assertNull($seller->fresh()->promo_type, 'ช่องนี้ต้องไม่อยู่ใน fillable');

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true, 'role' => 'admin'])->save();
        $this->actingAs($admin);

        // โฆษณาต้องมีวันสิ้นสุด และห้ามย้อนหลัง
        $this->post($url, ['promo_type' => 'ad'])->assertSessionHasErrors('promo_ends_on');
        $this->post($url, ['promo_type' => 'ad', 'promo_ends_on' => now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('promo_ends_on');
        $this->post($url, ['promo_type' => 'vip'])->assertSessionHasErrors('promo_type');

        $end = now()->addWeek()->format('Y-m-d');
        $this->post($url, ['promo_type' => 'ad', 'promo_rank' => 5, 'promo_ends_on' => $end])->assertSessionHasNoErrors()->assertRedirect();
        $fresh = $seller->fresh();
        $this->assertSame(['ad', 5, $end.' 23:59:59'], [$fresh->promo_type, $fresh->promo_rank, $fresh->promo_ends_at->toDateTimeString()]);
        $this->assertSame('โฆษณา', $fresh->recommendation()['label']);

        $this->get(route('admin.fresh-market.sellers.show', $seller))->assertOk()->assertSee('ให้ร้านขึ้นก่อน');
        $this->get(route('admin.fresh-market.sellers', ['status' => 'promo']))->assertOk()->assertSee('ร้านขอโฆษณา');

        $this->post($url, ['promo_type' => ''])->assertSessionHasNoErrors();
        $this->assertNull($seller->fresh()->promo_type);
        $this->assertNull($seller->fresh()->promo_ends_at);
    }

    /** @param array<string, mixed> $query */
    private function feed(array $query): \Illuminate\Testing\TestResponse
    {
        return $this->getJson(route('taladsod.api.near-me', $query + ['lat' => self::LAT, 'lng' => self::LNG]));
    }

    /**
     * ร้านเปิดอยู่ห่างผู้ซื้อ $km กม. (ทิศเหนือ) + สินค้า 1 ชิ้น
     *
     * @return array{0: FreshMarketSeller, 1: FreshMarketListing}
     */
    private function shopAt(string $name, float $km, array $listing = [], array $seller = []): array
    {
        $shop = FreshMarketSeller::create([
            'user_id' => $this->makeUser($name)->id, 'shop_name' => $name, 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => self::LAT + $km / 111.2, 'longitude' => self::LNG, 'is_active' => true, 'is_suspended' => false,
            'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $shop->forceFill($seller + ['is_open' => true])->save();

        return [$shop->fresh(), $this->listingOf($shop, $listing)];
    }

    private function listingOf(FreshMarketSeller $shop, array $extra = []): FreshMarketListing
    {
        return FreshMarketListing::create($extra + [
            'seller_id' => $shop->id, 'title' => 'ของจาก'.$shop->id, 'price' => 100, 'unit' => 'กำ', 'quantity_available' => 10,
            'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
    }
}
