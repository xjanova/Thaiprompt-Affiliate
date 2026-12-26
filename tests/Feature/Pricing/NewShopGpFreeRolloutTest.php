<?php

namespace Tests\Feature\Pricing;

use App\Models\EarningsLedger;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorPackage;
use App\Services\FreshMarketService;
use App\Services\OrderDistributionService;
use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RunsDataMigrations;
use Tests\Concerns\UsesShopWallet;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * วันอัปเดตจาก "ฟรีทุกร้านช่วงเปิดตัว" เป็น "ร้านใหม่ฟรีเดือนแรก" + สิ่งที่เกิดก่อน/หลังหมดเดือน (เจ้าของสั่ง 2026-12-23)
 *
 * - data migration: ร้านเดิมทุกร้านได้เดือนฟรีต่อ → ราคาที่ลูกค้าเห็นไม่ขยับในวันอัปเดต · รันซ้ำได้
 * - เตือนร้าน 7 วัน/1 วันก่อนหมด ครั้งเดียวต่อรอบ
 * - ออเดอร์ที่สั่งในเดือนฟรี แบ่งเงินทีหลังก็ยัง GP 0
 *
 * ใช้ MySQL (RefreshDatabase)
 */
class NewShopGpFreeRolloutTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;
    use RunsDataMigrations;
    use UsesShopWallet;

    private const MIGRATION = '2026_12_23_191200_start_new_shop_gp_free_rule.php';

    private const END = '2027-01-24 23:59:59';

    private VendorPackage $premium;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-24 02:00:00'));

        $this->setGpRate(0);
        VendorPackage::where('package_slug', 'premium')->delete();
        $this->premium = VendorPackage::create([
            'package_name' => 'Premium', 'package_slug' => 'premium', 'display_name' => 'พรีเมียม', 'price' => 500, 'yearly_price' => 5000,
            'setup_fee' => 0, 'currency' => 'THB', 'commission_rate' => 7, 'trial_days' => 0, 'sort_order' => 1, 'is_active' => true, 'features' => ['x'],
        ]);

        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 0, 'fee_mode' => 'both',
            'escrow_enabled' => true, 'cod_enabled' => true, 'rider_enabled' => true, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
    }

    private function freshShop(array $extra = []): FreshMarketSeller
    {
        return FreshMarketSeller::create(array_merge([
            'user_id' => $this->makeBuyer()->id, 'shop_name' => 'แผงผัก', 'phone' => '0812345678', 'address' => 'ตลาด',
            'latitude' => 13.75, 'longitude' => 100.5, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'is_open' => true,
            'subscription_type' => 'free',
        ], $extra));
    }

    private function freshListing(FreshMarketSeller $shop): FreshMarketListing
    {
        return FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => 'ผักบุ้ง', 'price' => 100, 'store_price' => 100, 'unit' => 'กำ', 'quantity_available' => 10,
            'latitude' => 13.75, 'longitude' => 100.5, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
    }

    // =====================================================================
    // วันอัปเดต
    // =====================================================================

    public function test_rollout_keeps_every_price_and_is_safe_to_run_twice(): void
    {
        // สภาพ prod ก่อนอัปเดต: สวิตช์ฟรีทั้งระบบเปิด ตลาดไทยพร้อมตั้ง 0
        Setting::set('pricing.gp_free', '1', 'boolean', 'pricing');
        Setting::set('pricing.gp_free_until', '2027-12-31', 'string', 'pricing');
        Setting::set('pricing.fresh_market_gp_rate', '0', 'float', 'pricing');

        // ร้านที่ขายมาก่อนกฎยืนยันตัวตน (ยังไม่มี KYC แต่มีสินค้า) + ร้านยืนยันแล้วที่ยังไม่มีสินค้า + ร้านเปล่าที่ยังไม่ยืนยัน + ร้านรออนุมัติ
        [$oldOwner, $oldStore] = $this->makeSellerWithStore(['package_id' => $this->premium->id]);
        $product = $this->makeProduct($oldOwner, $oldStore, ['price' => 100, 'store_price' => 100]);
        $noStoreId = $this->makeProduct($oldOwner, null, ['price' => 100, 'store_price' => 100]);
        // เจ้าของเดียวกันมีแถวร้านใหม่กว่าที่ยังรออนุมัติ — สินค้าที่ไม่ได้ผูกร้านต้องยังนับเป็นของร้านที่เปิดขายอยู่
        $secondRow = $oldStore->replicate(['store_slug']);
        $secondRow->forceFill(['store_slug' => 'second-'.uniqid(), 'status' => 'pending', 'is_active' => false, 'package_id' => null, 'commission_rate' => 15])->save();
        [$kycOwner, $kycStore] = $this->makeSellerWithStore();
        DB::table('users')->where('id', $kycOwner->id)->update(['kyc_status' => 'approved']);
        [, $emptyStore] = $this->makeSellerWithStore();
        [, $pendingStore] = $this->makeSellerWithStore(['status' => 'pending', 'is_active' => false]);

        $shop = $this->freshShop(['subscription_type' => 'monthly', 'subscription_expires_at' => now()->addDays(20)]);
        $paidShop = $this->freshShop(['subscription_type' => 'monthly', 'subscription_expires_at' => now()->addDays(20)]);
        $unverified = $this->freshShop(['is_verified' => false]);
        $listing = $this->freshListing($shop);
        DB::table('wallet_transactions')->insert([
            'wallet_id' => $paidShop->user->wallet->id, 'user_id' => $paidShop->user_id, 'type' => 'fee', 'amount' => 99,
            'balance_before' => 99, 'balance_after' => 0, 'status' => 'completed', 'description' => 'ค่าสมาชิก',
            'reference_type' => FreshMarketService::REF_SUBSCRIPTION, 'reference_id' => $paidShop->id, 'transaction_id' => 'T-'.uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runDataMigration(self::MIGRATION);

        $this->assertSame(self::END, $oldStore->fresh()->gp_free_until?->toDateTimeString());
        $this->assertSame(self::END, $kycStore->fresh()->gp_free_until?->toDateTimeString());
        $this->assertSame(self::END, $shop->fresh()->gp_free_until?->toDateTimeString());
        $this->assertNull($emptyStore->fresh()->gp_free_until, 'ยังขายไม่ได้ เริ่มนับตอนยืนยันตัวตน');
        $this->assertNull($pendingStore->fresh()->gp_free_until);
        $this->assertNull($secondRow->fresh()->gp_free_until);
        $this->assertNull($unverified->fresh()->gp_free_until);

        $this->assertFalse((bool) Setting::get('pricing.gp_free'));
        $this->assertSame('', (string) Setting::get('pricing.gp_free_until'));
        $this->assertSame(10.0, (float) Setting::get('pricing.fresh_market_gp_rate'));
        $settings = FreshMarketSetting::getSettings();
        $this->assertSame('percentage', $settings->fee_mode);
        $this->assertSame(10.0, (float) $settings->platform_fee_percentage);

        $this->assertSame('free', $shop->fresh()->subscription_type);
        $this->assertNull($shop->fresh()->subscription_expires_at);
        $this->assertSame('monthly', $paidShop->fresh()->subscription_type, 'คนที่เคยจ่ายจริงคงประวัติไว้');

        // ราคาที่ลูกค้าเห็นไม่ขยับในวันอัปเดต แม้สั่งซิงก์ทั้งระบบทันที
        $this->assertSame(['products' => 0, 'fresh_listings' => 0], (new OnlinePriceSync(new PricingEngine))->syncAll());
        foreach ([$product, $noStoreId, $listing] as $item) {
            $this->assertEquals(100, (float) $item->fresh()->price);
        }

        // รันซ้ำอีกวัน: วันเดิมไม่เลื่อน และไม่ทับวันที่แอดมินแก้
        $shop->forceFill(['gp_free_until' => '2027-03-31 23:59:59'])->saveQuietly();
        $this->travel(5)->days();
        $this->runDataMigration(self::MIGRATION);
        $this->assertSame(self::END, $oldStore->fresh()->gp_free_until?->toDateTimeString());
        $this->assertSame('2027-03-31 23:59:59', $shop->fresh()->gp_free_until?->toDateTimeString());

        // หมดเดือน → ร้านเดิมใช้อัตราแพ็กเกจของตัวเอง
        $this->travelTo(Carbon::parse('2027-01-25 00:01:00'));
        (new OnlinePriceSync(new PricingEngine))->syncAll();
        $this->assertEquals(107, (float) $product->fresh()->price);
        $this->assertEquals(107, (float) $noStoreId->fresh()->price, 'ไม่ได้ผูกร้าน → อัตราของร้านที่เปิดขายอยู่');
        $this->assertEquals(100, (float) $listing->fresh()->price, 'ร้านที่แอดมินต่อวันไว้ยังฟรี');
    }

    public function test_fresh_shop_opened_by_the_ekyc_change_gets_the_month_in_the_same_update(): void
    {
        $openWaiting = '2026_12_23_191000_open_fresh_market_shops_waiting_for_ekyc.php';
        $this->assertLessThan(self::MIGRATION, $openWaiting, 'ต้องเปิดขายร้านที่ค้างรอ eKYC ก่อน แล้วค่อยให้เดือนฟรี');

        $waiting = $this->freshShop(['is_verified' => false]);
        $this->runDataMigration($openWaiting);
        $this->runDataMigration(self::MIGRATION);

        $this->assertTrue((bool) $waiting->fresh()->is_verified);
        $this->assertSame(self::END, $waiting->fresh()->gp_free_until?->toDateTimeString());
    }

    public function test_seeded_defaults_match_the_migrated_state(): void
    {
        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        $settings = FreshMarketSetting::getSettings();

        $this->assertSame('percentage', $settings->fee_mode);
        $this->assertSame(10.0, (float) $settings->platform_fee_percentage);
    }

    // =====================================================================
    // เตือนก่อนหมดเดือน
    // =====================================================================

    public function test_shops_are_told_seven_days_and_one_day_before_the_end_only_once(): void
    {
        [$owner, $store] = $this->makeSellerWithStore(['package_id' => $this->premium->id, 'store_name' => 'ร้านเสื้อ']);
        $store->forceFill(['gp_free_until' => self::END])->save();
        $shop = $this->freshShop();
        $shop->forceFill(['gp_free_until' => self::END])->save();
        // หลังหมดเดือนก็ยัง 0% → ไม่มีอะไรเปลี่ยน ไม่ต้องเตือน
        [$zeroOwner, $zeroStore] = $this->makeSellerWithStore(['commission_rate' => 0]);
        $zeroStore->forceFill(['gp_free_until' => self::END])->save();
        $sent = fn (User $user) => Notification::where('user_id', $user->id)->where('type', 'seller_gp_free_ending')->orderBy('id')->get();

        $this->travelTo(Carbon::parse('2027-01-16 10:20:00'));
        $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        $this->assertCount(0, $sent($owner), 'เหลือ 8 วัน ยังไม่ถึงรอบ');

        foreach (['2027-01-17 10:20:00', '2027-01-17 10:21:00', '2027-01-18 10:20:00'] as $time) {
            $this->travelTo(Carbon::parse($time));
            $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        }
        $first = $sent($owner)->sole();
        $this->assertSame('อีก 7 วันหมดช่วงฟรีค่า GP', $first->title);
        $this->assertStringContainsString('ร้าน "ร้านเสื้อ" ฟรีค่า GP ถึงวันที่ 24/01/2027 จากนั้น 7% (แพ็กเกจ พรีเมียม)', $first->message);
        $this->assertStringContainsString('ราคาร้านของคุณเท่าเดิม', $first->message);
        $this->assertSame(route('seller.packages'), $first->action_url);
        $fresh = $sent($shop->user)->sole();
        $this->assertStringContainsString('จากนั้น 10%', $fresh->message);
        $this->assertStringNotContainsString('แพ็กเกจ', $fresh->message, 'ตลาดไทยพร้อมไม่มีแพ็กเกจ');

        foreach (['2027-01-23 10:20:00', '2027-01-24 10:20:00', '2027-01-25 10:20:00'] as $time) {
            $this->travelTo(Carbon::parse($time));
            $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        }
        $this->assertSame(['อีก 7 วันหมดช่วงฟรีค่า GP', 'พรุ่งนี้วันสุดท้ายที่ร้านฟรีค่า GP'], $sent($owner)->pluck('title')->all());
        $this->assertCount(2, $sent($shop->user));
        $this->assertCount(0, $sent($zeroOwner));

        // แอดมินเลื่อนวันออกไป → เตือนรอบใหม่ของวันใหม่ได้
        $shop->forceFill(['gp_free_until' => '2027-01-31 23:59:59'])->save();
        $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        $this->assertCount(3, $sent($shop->user));
    }

    public function test_notice_and_price_commands_are_scheduled(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $expression = fn (string $command) => $events->first(fn ($e) => str_contains((string) $e->command, $command))?->expression;

        $this->assertSame('1 0 * * *', $expression('pricing:sync-online-prices'));
        $this->assertSame('20 10 * * *', $expression('pricing:notify-gp-free-ending'));
    }

    // =====================================================================
    // ออเดอร์ที่สั่งในเดือนฟรี
    // =====================================================================

    public function test_store_order_placed_in_the_month_is_still_gp_free_when_paid_out_later(): void
    {
        [$owner, $store] = $this->makeSellerWithStore(['package_id' => $this->premium->id]);
        $store->forceFill(['gp_free_until' => self::END])->save();
        $product = $this->makeProduct($owner, $store, ['price' => 100, 'store_price' => 100]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $order = function () use ($buyer, $address, $product): Order {
            $this->app->forgetInstance(PricingEngine::class);
            $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
            $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet'])->assertCreated();

            return Order::where('user_id', $buyer->id)->latest('id')->firstOrFail();
        };

        $this->travelTo(Carbon::parse('2027-01-24 23:50:00'));
        $inMonth = $order();
        $this->assertEquals(0, (float) $inMonth->items()->sole()->commission_rate);

        // หมดเดือนแล้วค่อยแบ่งเงิน → ใช้อัตราที่บันทึกไว้ตอนสั่ง
        $this->travelTo(Carbon::parse('2027-01-30 09:00:00'));
        app(OrderDistributionService::class)->processOrderDistribution($inMonth->fresh());
        $ledger = EarningsLedger::where('source_type', 'Order')->where('source_id', $inMonth->id)->sole();
        $this->assertEquals(0, (float) $ledger->platform_fee);
        $this->assertEquals(100, (float) $ledger->net_amount);

        // ออเดอร์ใหม่หลังหมดเดือน: ลูกค้าจ่ายราคาบวก GP ร้านได้ราคาร้านเท่าเดิม
        $after = $order()->items()->sole();
        $this->assertEquals(7, (float) $after->commission_rate);
        $this->assertEquals(107, (float) $after->unit_price);
        $this->assertEquals(100, (float) $after->seller_earning);
    }

    public function test_fresh_order_placed_in_the_month_is_still_gp_free_when_completed_later(): void
    {
        $shop = $this->freshShop();
        $shop->forceFill(['gp_free_until' => self::END])->save();
        $listing = $this->freshListing($shop);
        $buyer = $this->makeBuyer(1000);
        $place = fn (): FreshMarketOrder => app(FreshMarketService::class)->createOrder($buyer, $listing->fresh(), [
            'quantity' => 1, 'delivery_type' => 'rider', 'payment_method' => 'wallet',
            'buyer_latitude' => 13.76, 'buyer_longitude' => 100.51, 'delivery_address' => 'บ้านลูกค้า',
        ]);

        $this->travelTo(Carbon::parse('2027-01-24 23:50:00'));
        $order = $place();
        $this->assertEquals(100, (float) $order->total_amount);
        $this->assertEquals(0, (float) $order->platform_fee);

        $this->travelTo(Carbon::parse('2027-01-25 00:10:00'));
        FreshMarketOrder::whereKey($order->id)->update(['order_status' => FreshMarketOrder::STATUS_DELIVERED]);
        $done = app(FreshMarketService::class)->completeOrder($order->fresh(), 'buyer', $buyer);
        $this->assertSame(FreshMarketOrder::STATUS_COMPLETED, $done->order_status);
        $this->assertEquals(0, (float) $done->platform_fee);
        $this->assertSame(100.0, $this->marketBalance($shop->user));

        // ออเดอร์ใหม่หลังหมดเดือน = 10% บวกบนราคาร้าน
        $this->travelTo(Carbon::parse('2027-01-25 10:00:00'));
        $next = $place();
        $this->assertEquals(110, (float) $next->total_amount);
        $this->assertEquals(10, (float) $next->platform_fee);
        $this->assertEquals(100, (float) $next->seller_earning);
    }
}
