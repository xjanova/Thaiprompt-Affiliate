<?php

namespace Tests\Feature\Mlm;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\FreshMarketService;
use App\Services\GpSplitService;
use App\Services\OrderZoneService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\Concerns\SplitsGpByZone;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 📍 (2026-12-23) เขตของออเดอร์ถูกจำไว้ตั้งแต่ตอนสั่งซื้อ
 *
 * ร้านแก้ที่อยู่/ปิดร้านก่อนถึงวันแบ่งเงินต้องไม่เปลี่ยนคนรับส่วนแบ่งกองคีย์แมน
 * และการหาเขตไม่ได้ต้องไม่ทำให้การสั่งซื้อล้ม
 */
class KeymanZoneSnapshotTest extends TestCase
{
    use BuildsShopFixtures, PlacesOrdersInZones, RefreshDatabase, SplitsGpByZone;

    private const SARAPHI = '5019';

    private const HANGDONG = '5015';

    private const BANGRAK = '1004';

    private const PATHUMWAN = '1007';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpZoneSplit();
    }

    // ===== ตัวช่วย =====

    /** ออเดอร์ที่สร้างผ่าน hook จริง (ยังไม่จ่าย) */
    private function placeOrder(?VendorStore $store, array $overrides = []): Order
    {
        return Order::create($overrides + [
            'user_id' => User::factory()->create()->id,
            'store_id' => $store?->id,
            'status' => 'pending',
            'payment_method' => 'wallet',
            'payment_status' => 'pending',
            'subtotal' => 1000,
            'shipping_fee' => 0,
            'total_amount' => 1000,
        ]);
    }

    /** เขตที่บันทึกในฐานข้อมูลจริง */
    private function savedCode(VendorStore|FreshMarketSeller|Order|FreshMarketOrder $row): ?string
    {
        return DB::table($row->getTable())->where('id', $row->id)->value('zone_amp_code');
    }

    private function managerOf(string $amp): User
    {
        $user = User::factory()->create();
        $this->claimZone($user, $amp);

        return $user;
    }

    private function seller(array $overrides = []): FreshMarketSeller
    {
        return FreshMarketSeller::create($overrides + [
            'user_id' => User::factory()->create()->id, 'shop_name' => 'ส้มตำทดสอบ', 'phone' => '0812345678', 'address' => 'บ้านเจ้าของร้าน',
            'latitude' => 13.7270, 'longitude' => 100.5270, 'district' => 'บางรัก', 'province' => 'กรุงเทพมหานคร',
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
    }

    private function foodOrder(FreshMarketSeller $seller, string $deliveryType = 'pickup'): FreshMarketOrder
    {
        return FreshMarketOrder::create([
            'buyer_id' => User::factory()->create()->id, 'seller_id' => $seller->id, 'quantity' => 1,
            'unit_price' => 100, 'total_amount' => 100, 'delivery_type' => $deliveryType,
        ]);
    }

    /** งานไรเดอร์ที่รับของจากจุดนี้ */
    private function riderJob(FreshMarketOrder $order, float $lat, float $lng): void
    {
        RiderJob::withoutEvents(fn () => (new RiderJob)->forceFill([
            'job_number' => 'KZ'.Str::random(6), 'job_type' => 'fresh_market', 'customer_id' => $order->buyer_id, 'status' => 'completed',
            'source_type' => $order->getMorphClass(), 'source_id' => $order->id,
            'rider_id' => $this->rider()->id, 'title' => 'ส่งอาหาร', 'pickup_address' => 'จุดขาย', 'pickup_latitude' => $lat, 'pickup_longitude' => $lng,
            'delivery_address' => 'บ้านลูกค้า', 'delivery_latitude' => $lat + 0.01, 'delivery_longitude' => $lng + 0.01,
        ])->save());
    }

    private function breakTheIndex(): void
    {
        $this->app->bind(ZoneMapService::class, fn () => new class extends ZoneMapService
        {
            protected function indexFile(): string
            {
                return base_path('ไม่มีไฟล์นี้.json');
            }
        });
    }

    // ===== ออเดอร์ร้านค้า =====

    public function test_editing_the_shop_address_after_the_order_does_not_move_the_money(): void
    {
        $saraphi = $this->managerOf(self::SARAPHI);
        $hangdong = $this->managerOf(self::HANGDONG);
        $this->approveManagers([$saraphi->id, $hangdong->id]);

        $store = $this->store();
        $this->assertSame(self::SARAPHI, $this->savedCode($store));
        $order = $this->placeOrder($store);
        $this->assertSame(self::SARAPHI, $this->savedCode($order));

        // ร้านย้ายที่อยู่หลังมีออเดอร์ → เขตของร้านเปลี่ยน เขตของออเดอร์เดิมไม่เปลี่ยน
        $store->update(['store_city' => 'หางดง']);
        $this->assertSame(self::HANGDONG, $this->savedCode($store));
        $order->update(['payment_status' => 'paid', 'status' => 'processing']);
        $this->assertSame(self::SARAPHI, $this->savedCode($order));

        $zones = app(OrderZoneService::class);
        $this->assertSame($saraphi->id, $zones->forOrder($order->fresh(), [])['user_id']);
        $this->assertSame($hangdong->id, $zones->forOrder($this->placeOrder($store->fresh())->fresh(), [])['user_id'], 'ออเดอร์ใหม่ใช้ที่อยู่ใหม่');

        // ทั้งเส้นทาง: แบ่ง GP จริงหลังร้านย้าย
        $paid = $this->paidOrder($store->fresh());
        DB::table('orders')->where('id', $paid->id)->update(['zone_amp_code' => self::SARAPHI]);
        $this->assertSame([$saraphi->id => 20.0], $this->split($paid->fresh())['keyman']);
    }

    public function test_the_mobile_checkout_api_stores_the_shops_district_on_the_order(): void
    {
        Http::fake();
        Queue::fake();
        Notification::fake();
        $this->setGpRate(10);
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $res = $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet', 'zone_amp_code' => self::SARAPHI], ['Idempotency-Key' => 'kz-'.Str::random(8)])
            ->assertCreated()
            ->assertDontSee('zone_amp_code');

        $this->assertSame(self::BANGRAK, $this->savedCode($store));
        $this->assertSame(self::BANGRAK, DB::table('orders')->where('id', $res->json('data.orderId'))->value('zone_amp_code'));
    }

    public function test_an_order_without_a_store_id_gets_its_district_from_the_items_when_paid(): void
    {
        [$seller, $store] = $this->makeSellerWithStore(['pickup_latitude' => null, 'pickup_longitude' => null, 'store_city' => 'สารภี', 'store_state' => 'เชียงใหม่']);
        $product = $this->makeProduct($seller, null);
        $order = $this->makeOrder(User::factory()->create(), [['product' => $product, 'qty' => 1]]);
        $this->assertNull($order->store_id);
        $this->assertNull($this->savedCode($order), 'ตอนสร้างยังไม่รู้ร้าน');

        $order->update(['payment_status' => 'paid']);
        $this->assertSame(self::SARAPHI, $this->savedCode($order));

        // จำแล้วไม่เปลี่ยนอีก
        $store->update(['store_city' => 'หางดง']);
        $order->fresh()->update(['status' => 'completed']);
        $this->assertSame(self::SARAPHI, $this->savedCode($order));
    }

    public function test_a_shop_cannot_choose_the_payee_by_filling_its_address_after_the_order(): void
    {
        $manager = $this->managerOf(self::SARAPHI);
        $this->approveManagers([$manager->id]);
        $store = $this->store(['store_city' => null, 'store_state' => null]);

        // รู้ร้านตั้งแต่สั่ง แต่ร้านยังไม่มีที่อยู่ → จำว่าไม่รู้เขต
        $order = $this->placeOrder($store);
        $this->assertSame(OrderZoneService::UNKNOWN, $this->savedCode($order));

        // รู้ร้านจากรายการสินค้าตอนจ่ายเงิน → สรุปตอนนั้น
        $product = $this->makeProduct(User::findOrFail($store->user_id), null);
        $unlinked = $this->makeOrder(User::factory()->create(), [['product' => $product, 'qty' => 1]]);
        $unlinked->update(['payment_status' => 'paid']);
        $this->assertSame(OrderZoneService::UNKNOWN, $this->savedCode($unlinked));

        $store->update(['store_city' => 'สารภี', 'store_state' => 'เชียงใหม่']);
        $order->fresh()->update(['payment_status' => 'paid', 'status' => 'processing']);

        $zones = app(OrderZoneService::class);
        foreach ([$order, $unlinked] as $late) {
            $this->assertSame(OrderZoneService::UNKNOWN, $this->savedCode($late));
            $zone = $zones->forOrder($late->fresh(), []);
            $this->assertNull($zone['user_id']);
            $this->assertNull($zone['amp_code']);
            $this->assertStringContainsString('ไม่รู้เขตของร้านตอนสั่งซื้อ', $zone['problem']);
        }
        $this->assertSame($manager->id, $zones->forOrder($this->placeOrder($store->fresh())->fresh(), [])['user_id'], 'ออเดอร์หลังแก้ที่อยู่ได้ตามปกติ');

        // แบ่งเงินจริง → กระเป๋ากลาง
        $paid = $this->paidOrder($store->fresh());
        DB::table('orders')->where('id', $paid->id)->update(['zone_amp_code' => OrderZoneService::UNKNOWN]);
        $this->assertSame([], $this->split($paid->fresh())['keyman']);
    }

    public function test_an_old_order_of_a_seller_with_shops_in_two_districts_is_not_guessed(): void
    {
        [$seller, $first] = $this->makeSellerWithStore(['pickup_latitude' => null, 'pickup_longitude' => null, 'store_city' => 'หางดง', 'store_state' => 'เชียงใหม่']);
        $second = $this->store(['user_id' => $seller->id]);
        $unlinked = $this->makeOrder(User::factory()->create(), [['product' => $this->makeProduct($seller, null), 'qty' => 1]], ['payment_status' => 'paid']);
        $linked = $this->makeOrder(User::factory()->create(), [['product' => $this->makeProduct($seller, $second), 'qty' => 1]], ['payment_status' => 'paid']);

        $zones = app(OrderZoneService::class);
        $this->assertNull($zones->forOrder($unlinked, [])['amp_code']);
        $this->assertSame(self::SARAPHI, $zones->forOrder($linked, [])['amp_code'], 'สินค้าผูกกับร้านไหนใช้ร้านนั้น');

        // เหลือร้านเดียวตั้งแต่ก่อนสั่ง → รู้แน่ว่าร้านไหน
        $first->delete();
        DB::table('vendor_stores')->where('id', $first->id)->update(['deleted_at' => now()->subDay()]);
        $this->assertSame(self::SARAPHI, $zones->forOrder($unlinked->fresh(), [])['amp_code']);
    }

    public function test_a_shop_deleted_before_the_split_still_pays_its_own_district(): void
    {
        $hangdong = $this->managerOf(self::HANGDONG);
        $saraphi = $this->managerOf(self::SARAPHI);
        $this->approveManagers([$hangdong->id, $saraphi->id]);
        $owner = User::factory()->create();
        $other = $this->store(['user_id' => $owner->id, 'store_city' => 'หางดง']);
        $sold = $this->store(['user_id' => $owner->id]);

        $order = $this->paidOrder($sold);          // ออเดอร์เก่า ไม่มีเขตจำไว้
        $snapshot = $this->placeOrder($sold);      // ออเดอร์ใหม่ จำเขตไว้แล้ว
        $gone = $this->paidOrder($sold);
        $sold->delete();
        $this->assertLessThan($sold->id, $other->id, 'ร้านอื่นของเจ้าของคนเดียวกันมาก่อน');

        $this->assertSame(self::SARAPHI, app(OrderZoneService::class)->forOrder($snapshot->fresh(), [])['amp_code']);
        $this->assertSame([$saraphi->id => 20.0], $this->split($order)['keyman'], 'ห้ามถอยไปใช้ร้านหางดงของเจ้าของคนเดียวกัน');

        // ลบถาวรไปแล้วและไม่มีเขตจำไว้ → กระเป๋ากลาง ไม่ใช่ร้านอื่น
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('vendor_stores')->where('id', $sold->id)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->assertSame([], $this->split($gone->fresh())['keyman']);
    }

    public function test_shop_district_is_recomputed_only_when_its_location_changes(): void
    {
        $store = $this->store();
        DB::table('vendor_stores')->where('id', $store->id)->update(['zone_amp_code' => '9999']);

        $store = $store->fresh();
        $store->update(['store_name' => 'เปลี่ยนแค่ชื่อ']);
        $this->assertSame('9999', $this->savedCode($store), 'ไม่แตะที่อยู่ = ไม่คิดใหม่');

        // โหลดร้านมาไม่ครบคอลัมน์ → เติมจังหวัดจากฐานข้อมูลก่อนคิด
        VendorStore::select('id', 'store_city')->findOrFail($store->id)->update(['store_city' => 'หางดง']);
        $this->assertSame(self::HANGDONG, $this->savedCode($store));

        // ล้างที่อยู่ → ไม่รู้เขต (ไม่ค้างเขตเก่า)
        $store->fresh()->update(['store_city' => null, 'store_state' => null]);
        $this->assertNull($this->savedCode($store));
    }

    public function test_nobody_can_set_or_see_the_district_through_the_models(): void
    {
        $store = $this->store(['zone_amp_code' => self::BANGRAK]);
        $store->update(['zone_amp_code' => self::BANGRAK]);
        $seller = $this->seller(['zone_amp_code' => self::SARAPHI]);
        $seller->update(['zone_amp_code' => self::SARAPHI]);
        $order = $this->placeOrder($store, ['zone_amp_code' => self::BANGRAK]);
        $order->update(['zone_amp_code' => self::BANGRAK]);
        $food = $this->foodOrder($seller);
        $food->update(['zone_amp_code' => self::SARAPHI]);

        $this->assertSame(self::SARAPHI, $this->savedCode($store));
        $this->assertSame(self::SARAPHI, $this->savedCode($order));
        $this->assertSame(self::BANGRAK, $this->savedCode($seller));
        $this->assertSame(self::BANGRAK, $this->savedCode($food));

        foreach ([$store, $seller, $order, $food] as $row) {
            $this->assertNotContains('zone_amp_code', $row->getFillable(), $row::class);
            $this->assertArrayNotHasKey('zone_amp_code', $row->fresh()->toArray(), $row::class);
        }

        // คัดลอกออเดอร์ (replicate) → เขตมาจากร้านตอนนี้ ไม่ใช่เขตของออเดอร์ต้นฉบับ
        $store->update(['store_city' => 'หางดง']);
        $copy = $order->fresh()->replicate(['order_number']);
        $copy->save();
        $this->assertSame(self::HANGDONG, $this->savedCode($copy));
    }

    public function test_placing_an_order_reads_the_shop_once_and_takes_no_lock(): void
    {
        $store = $this->store();

        DB::enableQueryLog();
        $this->placeOrder($store, ['user_id' => $store->user_id]);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $shop = array_filter($queries, fn ($q) => str_contains($q, '`vendor_stores`'));
        $this->assertCount(1, $shop);
        $this->assertSame([], array_filter($queries, fn ($q) => str_contains(strtolower($q), 'for update')));
        $this->assertSame([], array_filter($queries, fn ($q) => str_contains($q, '`order_items`')), 'ตอนสร้างไม่ถามรายการสินค้า');
    }

    // ===== ไฟล์แผนที่อ่านไม่ได้ =====

    public function test_a_zone_failure_never_blocks_a_checkout_but_holds_the_payout_for_a_retry(): void
    {
        $manager = $this->managerOf(self::SARAPHI);
        $this->approveManagers([$manager->id]);
        $store = $this->store();
        DB::table('vendor_stores')->where('id', $store->id)->update(['zone_amp_code' => null]);
        $waiting = $this->paidOrder($store->fresh());

        Exceptions::fake();
        $this->breakTheIndex();

        $order = $this->placeOrder($store->fresh());
        $this->assertTrue($order->exists);
        $this->assertNull($this->savedCode($order));
        $store->fresh()->update(['store_city' => 'หางดง']);
        $this->assertSame('หางดง', $store->fresh()->store_city, 'บันทึกร้านได้ตามปกติ');
        Exceptions::assertReported(\RuntimeException::class);

        // แบ่งเงิน: ไม่ปล่อยเข้ากระเป๋ากลาง — บันทึกว่าล้มแล้วรอลองใหม่
        $gp = app(GpSplitService::class);
        $gp->processPending();
        $this->assertDatabaseMissing('gp_split_payouts', ['order_id' => $waiting->id]);
        $this->assertDatabaseHas('gp_split_attempts', ['order_id' => $waiting->id, 'attempts' => 1]);

        // ไฟล์กลับมา → แบ่งได้ถูกคน
        $this->app->offsetUnset(ZoneMapService::class);
        $store->fresh()->update(['store_city' => 'สารภี']);
        app(GpSplitService::class)->processPending();
        $this->assertDatabaseHas('gp_split_payouts', ['order_id' => $waiting->id, 'role' => 'keyman', 'user_id' => $manager->id]);
    }

    public function test_the_gp_page_still_opens_when_the_map_file_is_unreadable(): void
    {
        $this->store(['store_city' => null, 'store_state' => null, 'pickup_latitude' => 13.7466, 'pickup_longitude' => 100.5347]);
        DB::table('vendor_stores')->update(['zone_amp_code' => null]);
        $admin = $this->admin();
        Exceptions::fake();
        $this->breakTheIndex();

        $this->actingAs($admin)->get(route('admin.pricing.gp-split'))->assertOk()->assertSee('อ่านไฟล์แผนที่อำเภอไม่ได้');
        Exceptions::assertReported(\RuntimeException::class);
    }

    // ===== ร้านอาหาร/ตลาดไทยพร้อม =====

    public function test_a_mobile_shop_uses_where_it_was_when_the_order_was_placed(): void
    {
        $seller = $this->seller(['is_mobile' => true]);
        $this->assertSame(self::BANGRAK, $this->savedCode($seller), 'เขตของที่อยู่ที่ลงทะเบียน');

        // ยังไม่มีตำแหน่งปัจจุบัน → ที่อยู่ที่ลงทะเบียน
        $this->assertSame(self::BANGRAK, $this->savedCode($this->foodOrder($seller)));

        // เปิดร้านที่สยาม → ออเดอร์รับเองได้เขตปทุมวัน แม้ลงทะเบียนไว้บางรัก
        FreshMarketSeller::whereKey($seller->id)->update(['current_latitude' => 13.7466, 'current_longitude' => 100.5347]);
        $order = $this->foodOrder($seller);
        $this->assertSame(self::PATHUMWAN, $this->savedCode($order));

        // ร้านย้ายไปที่อื่นหลังจากนั้น → ออเดอร์เดิมไม่เปลี่ยน
        FreshMarketSeller::whereKey($seller->id)->update(['current_latitude' => 7.0086, 'current_longitude' => 100.4747]);
        $this->assertSame(self::PATHUMWAN, app(OrderZoneService::class)->forFreshMarketOrder($order->fresh(), [])['amp_code']);
    }

    public function test_a_mobile_shop_outside_the_map_does_not_pay_its_home_district(): void
    {
        $zones = app(OrderZoneService::class);
        $codeAt = function (FreshMarketSeller $seller, float $lat, float $lng) use ($zones): array {
            FreshMarketSeller::whereKey($seller->id)->update(['current_latitude' => $lat, 'current_longitude' => $lng]);
            $pickup = $this->foodOrder($seller);
            // งานไรเดอร์: ตอนสั่งยังจำบ้าน (ไม่มีตำแหน่ง) แล้วไรเดอร์ไปรับที่จุดจริง
            FreshMarketSeller::whereKey($seller->id)->update(['current_latitude' => null, 'current_longitude' => null]);
            $ride = $this->foodOrder($seller, 'rider');
            $this->riderJob($ride, $lat, $lng);

            return [$this->savedCode($pickup), $zones->forFreshMarketOrder($pickup->fresh(), [])['amp_code'], $zones->forFreshMarketOrder($ride->fresh(), [])['amp_code']];
        };

        // เมืองคลองใหญ่ไม่มีในไฟล์แผนที่ — บ้านอยู่เมืองตราด (คนละอำเภอ) → ไม่รู้เขต
        $trat = ['is_mobile' => true, 'latitude' => 12.2428, 'longitude' => 102.5175, 'province' => 'ตราด'];
        $this->assertSame([OrderZoneService::UNKNOWN, null, null], $codeAt($this->seller($trat + ['district' => 'เมืองตราด']), 11.7780, 102.8860));

        // บ้านอยู่คลองใหญ่เอง → ใช้ได้
        $local = $this->seller(['latitude' => 11.7780, 'longitude' => 102.8860, 'district' => 'คลองใหญ่'] + $trat);
        $this->assertSame(['2302', '2302', '2302'], $codeAt($local, 11.7790, 102.8850));
    }

    public function test_the_riders_real_pickup_pin_beats_the_registered_home_district(): void
    {
        $seller = $this->seller(['is_mobile' => true]);
        $order = $this->foodOrder($seller, 'rider');
        $this->assertSame(self::BANGRAK, $this->savedCode($order));

        // สยามอยู่ห่างบางรักไม่ถึง 3 กม. — เดิมเชื่อที่อยู่บ้าน จึงจ่ายผิดเขต
        $this->riderJob($order, 13.7466, 100.5347);

        $zones = app(OrderZoneService::class);
        $this->assertSame(self::PATHUMWAN, $zones->forFreshMarketOrder($order->fresh(), [])['amp_code']);

        // ร้านประจำที่: ยึดเขตของร้านตอนสั่ง ไม่ดูหมุดของงานไรเดอร์
        $seller->update(['is_mobile' => false]);
        $this->assertSame(self::BANGRAK, $zones->forFreshMarketOrder($order->fresh(), [])['amp_code']);

        // ร้านถูกลบก่อนแบ่งเงิน → ยังได้เขตที่จำไว้
        $seller->delete();
        $this->assertSame(self::BANGRAK, $zones->forFreshMarketOrder($order->fresh(), [])['amp_code']);
    }

    public function test_the_food_checkout_stores_the_shops_district_on_the_order(): void
    {
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'llama-3.3-70b-versatile', 'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage', 'escrow_enabled' => true, 'cod_enabled' => false, 'rider_enabled' => false, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        $seller = $this->seller();
        $listing = FreshMarketListing::create([
            'seller_id' => $seller->id, 'title' => 'ผักบุ้งจีน', 'price' => 50, 'unit' => 'กำ', 'quantity_available' => 20,
            'latitude' => 13.7270, 'longitude' => 100.5270, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);

        $order = app(FreshMarketService::class)->createOrder($this->makeBuyer(500), $listing, ['quantity' => 1, 'delivery_type' => 'pickup', 'payment_method' => 'wallet']);

        $this->assertSame(self::BANGRAK, $this->savedCode($order));
    }

    // ===== เติมข้อมูลเดิม + รายการร้านที่ไม่รู้เขต =====

    public function test_migration_fills_the_district_of_existing_shops(): void
    {
        $store = $this->store();
        $seller = $this->seller(['district' => null, 'province' => null]);
        $unknown = $this->store(['store_city' => 'ไม่มีจริง']);
        DB::table('vendor_stores')->update(['zone_amp_code' => null]);
        DB::table('fresh_market_sellers')->update(['zone_amp_code' => null]);

        (require database_path('migrations/2026_12_23_180000_add_zone_amp_code_to_orders_and_shops.php'))->up();

        $this->assertSame(self::SARAPHI, $this->savedCode($store));
        $this->assertSame(self::BANGRAK, $this->savedCode($seller));
        $this->assertNull($this->savedCode($unknown));
    }

    public function test_migration_keeps_the_district_of_orders_waiting_for_their_split(): void
    {
        $store = $this->store();
        $fixed = $this->seller();
        $mobile = $this->seller(['is_mobile' => true]);
        $recent = $this->placeOrder($store);
        $old = $this->placeOrder($store);
        $blank = $this->placeOrder($this->store(['store_city' => null, 'store_state' => null]));
        $food = $this->foodOrder($fixed);
        $moving = $this->foodOrder($mobile);
        DB::table('orders')->update(['zone_amp_code' => null, 'updated_at' => '2026-01-01 00:00:00']);
        DB::table('fresh_market_orders')->update(['zone_amp_code' => null]);
        DB::table('orders')->where('id', $old->id)->update(['created_at' => now()->subDays(120)]);

        (require database_path('migrations/2026_12_23_180000_add_zone_amp_code_to_orders_and_shops.php'))->up();

        $this->assertSame(self::SARAPHI, $this->savedCode($recent));
        $this->assertSame('2026-01-01 00:00:00', (string) DB::table('orders')->where('id', $recent->id)->value('updated_at'), 'เวลาแก้ไขล่าสุดของออเดอร์ไม่เปลี่ยน');
        $this->assertSame(self::BANGRAK, $this->savedCode($food));
        foreach ([$old, $blank, $moving] as $untouched) {
            $this->assertNull($this->savedCode($untouched));
        }
    }

    public function test_shops_without_a_district_are_listed_with_the_real_reason(): void
    {
        $far = $this->store(['pickup_latitude' => 10.0956, 'pickup_longitude' => 99.8404]);
        $blank = $this->store(['store_city' => null, 'store_state' => null]);
        $typo = $this->store(['store_city' => 'สารพี']);
        $sea = $this->store(['store_city' => null, 'store_state' => null, 'pickup_latitude' => 12.9200, 'pickup_longitude' => 100.7800]);
        $known = $this->store();
        $closed = $this->store(['store_city' => null, 'store_state' => null, 'is_active' => false]);
        $lazada = $this->store(['store_city' => null, 'store_state' => null, 'store_type' => VendorStore::STORE_TYPE_LAZADA]);
        $food = $this->seller(['latitude' => null, 'longitude' => null, 'district' => null, 'province' => 'กรุงเทพมหานคร']);
        // ร้านที่ช่องเขตยังว่างแต่หาเขตได้แล้ว → เติมให้ ไม่แสดงว่าไม่รู้เขต
        $healed = $this->store();
        DB::table('vendor_stores')->where('id', $healed->id)->update(['zone_amp_code' => null]);

        $rows = app(OrderZoneService::class)->shopsWithoutZone(500);
        $reasons = [];
        foreach ($rows as $row) {
            $reasons[$row['type'].$row['id']] = $row['reason'];
        }

        $this->assertStringContainsString('ยังไม่ได้เลือกอำเภอ/จังหวัด', $reasons['shop'.$blank->id]);
        $this->assertStringContainsString('ไม่รู้จักชื่อ "สารพี / เชียงใหม่"', $reasons['shop'.$typo->id]);
        $this->assertStringNotContainsString('ยังไม่ได้เลือก', $reasons['shop'.$typo->id], 'ไม่บอกให้เลือกอำเภอที่เลือกไปแล้ว');
        $this->assertStringContainsString('หมุดร้านอยู่นอกแผนที่อำเภอ', $reasons['shop'.$sea->id], 'เกาะล้าน: มีหมุดแต่ไม่รู้เขต ต้องอยู่ในรายการ');
        $this->assertStringContainsString('ยังไม่ได้เลือกอำเภอ', $reasons['food'.$food->id]);
        $this->assertStringContainsString('หมุดร้านอยู่ไกลจากที่อยู่ที่กรอก', $reasons['shop'.$far->id], 'หมุดเกาะเต่า แต่กรอกสารภี');
        foreach ([$known, $closed, $lazada, $healed] as $shop) {
            $this->assertArrayNotHasKey('shop'.$shop->id, $reasons);
        }
        $this->assertSame(self::SARAPHI, $this->savedCode($healed));
    }
}
