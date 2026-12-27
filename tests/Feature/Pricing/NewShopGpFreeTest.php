<?php

namespace Tests\Feature\Pricing;

use App\Models\AccountingActivityLog;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\FreshMarketService;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use App\Services\Seller\SellerApplicationService;
use App\Services\VendorSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ร้านเปิดใหม่ฟรีค่า GP เดือนแรก จากนั้นตามแพ็กเกจ · ตลาดไทยพร้อม 10% คงที่ (เจ้าของสั่ง 2026-12-23)
 *
 * ครอบคลุม: เริ่มนับเมื่อร้านขายได้จริง (ร้าน e-commerce: อนุมัติ + ยืนยันตัวตน สลับลำดับได้ · ตลาดไทยพร้อม: ยืนยันร้านแล้ว), ได้ครั้งเดียวต่อเจ้าของต่อประเภทร้าน,
 * ขอบเวลาสิ้นวัน, อัตราหลังหมดเดือน, ราคาออนไลน์ที่เก็บไว้ปรับเฉพาะร้านนั้น, ทดลองแพ็กเกจหมดอายุ,
 * แอดมินเปลี่ยนวัน (มีประวัติ), และข้อมูลที่แอปได้รับ
 *
 * ใช้ MySQL (RefreshDatabase)
 */
class NewShopGpFreeTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const START = '2027-01-31 10:00:00';

    /** 31 ม.ค. + 1 เดือน = สิ้นวัน 28 ก.พ. (ไม่ล้นไป มี.ค.) */
    private const END = '2027-02-28 23:59:59';

    private VendorPackage $free;

    private VendorPackage $premium;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->withoutVite();
        $this->travelTo(Carbon::parse(self::START));

        $this->setGpRate(0);
        // ค่าตั้งเก่าของตลาดไทยพร้อมจงใจให้ไม่ใช่ 10% — ต้องไม่มีผลกับอัตราแล้ว
        Setting::set('pricing.fresh_market_gp_rate', '3', 'float', 'pricing');
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x',
            'platform_fee_percentage' => 3, 'fee_mode' => 'subscription', 'monthly_subscription_fee' => 99, 'free_trial_days' => 30,
        ]);
        FreshMarketSetting::clearCache();

        $this->free = $this->package('free', 0, 15);
        $this->premium = $this->package('premium', 500, 7);
    }

    private function package(string $slug, float $price, float $gp): VendorPackage
    {
        VendorPackage::where('package_slug', $slug)->delete();

        return VendorPackage::create([
            'package_name' => ucfirst($slug), 'package_slug' => $slug, 'display_name' => 'แพ็กเกจ '.$slug,
            'price' => $price, 'yearly_price' => $price > 0 ? $price * 10 : null, 'setup_fee' => 0, 'currency' => 'THB',
            'commission_rate' => $gp, 'trial_days' => 0, 'sort_order' => 1, 'is_active' => true, 'features' => ['x'],
        ]);
    }

    private function pendingStore(User $owner, array $extra = []): VendorStore
    {
        return VendorStore::create(array_merge([
            'user_id' => $owner->id, 'store_name' => 'ร้านใหม่', 'store_slug' => 'new-'.uniqid(),
            'status' => 'pending', 'is_active' => false,
        ], $extra));
    }

    private function passKyc(User $user): void
    {
        $user->fresh()->forceFill(['kyc_status' => 'approved'])->save();
    }

    private function member(bool $kyc = false): User
    {
        $user = User::factory()->create(['role' => 'user']);
        if ($kyc) {
            $this->passKyc($user);
        }

        return $user->fresh();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /**
     * ร้าน e-commerce ที่เพิ่งได้เดือนฟรีจากการอนุมัติจริง
     */
    private function openedStore(): VendorStore
    {
        $store = $this->pendingStore($this->member(true));
        app(SellerApplicationService::class)->approve($store, $this->admin());

        return $store->fresh();
    }

    private function openedFreshShop(?User $owner = null): FreshMarketSeller
    {
        return app(FreshMarketService::class)->registerSeller($owner ?? $this->member(true), [
            'shop_name' => 'แผงผักป้าแดง', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ', 'latitude' => 13.75, 'longitude' => 100.5,
        ])->fresh();
    }

    private function freshListing(FreshMarketSeller $seller, float $price = 100): FreshMarketListing
    {
        return app(FreshMarketService::class)->createListing($seller, [
            'title' => 'ผักบุ้ง', 'description' => 'สด', 'price' => $price, 'unit' => 'กำ', 'quantity_available' => 10, 'created_via' => 'web',
        ]);
    }

    private function until(VendorStore|FreshMarketSeller $shop): ?string
    {
        return $shop->fresh()->gp_free_until?->toDateTimeString();
    }

    private function gpRate(Product $product): float
    {
        return (new PricingEngine)->gpRateForProduct($product->fresh());
    }

    private function freshRate(FreshMarketListing $listing): float
    {
        return (new PricingEngine)->gpRateForFreshListing($listing->fresh());
    }

    // =====================================================================
    // เริ่มนับเมื่อไร
    // =====================================================================

    public function test_month_starts_at_approval_when_the_owner_already_passed_kyc(): void
    {
        $owner = $this->member(true);
        $store = $this->pendingStore($owner);
        $this->assertNull($this->until($store), 'รออนุมัติอยู่ ยังไม่เริ่มนับ');

        $result = app(SellerApplicationService::class)->approve($store, $this->admin());

        $this->assertTrue($result['ok']);
        $this->assertSame(self::END, $this->until($store));
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'seller_application']);
        $this->assertStringContainsString(
            'ฟรีค่า GP ถึงวันที่ 28/02/2027',
            (string) \App\Models\Notification::where('user_id', $owner->id)->where('type', 'seller_application')->latest('id')->value('message')
        );

        // กดอนุมัติซ้ำอีกวัน → ไม่เลื่อนวัน
        $this->travel(3)->days();
        app(SellerApplicationService::class)->approve($store->fresh(), $this->admin());
        $this->assertSame(self::END, $this->until($store));
    }

    public function test_month_starts_at_kyc_when_the_store_was_approved_first(): void
    {
        $owner = $this->member();
        $store = $this->pendingStore($owner);
        app(SellerApplicationService::class)->approve($store, $this->admin());

        $this->assertNull($this->until($store), 'ยังขายไม่ได้ เดือนฟรีต้องไม่เดิน');
        $state = (new PricingEngine)->gpStateForStore($store->fresh());
        $this->assertTrue($state['pending']);
        $this->assertFalse($state['free']);

        $this->travel(10)->days();
        $this->passKyc($owner);

        $this->assertSame('2027-03-10 23:59:59', $this->until($store));
    }

    public function test_auto_approval_paths_grant_the_month_exactly_once(): void
    {
        // ยื่นคำขอไว้ก่อน แล้ว KYC ผ่าน → ระบบอนุมัติร้านให้เอง
        $waiting = $this->member();
        $first = $this->pendingStore($waiting);
        $this->passKyc($waiting);
        $this->assertSame('active', $first->fresh()->status);
        $this->assertSame(self::END, $this->until($first));

        // KYC ผ่านอยู่แล้ว แล้วยื่นคำขอ → อนุมัติทันที
        $ready = $this->member(true);
        $second = $this->pendingStore($ready);
        $this->assertNotNull(app(SellerApplicationService::class)->autoApproveIfEligible($second, $ready));
        $this->assertSame(self::END, $this->until($second));

        // เหตุการณ์เดิมเกิดซ้ำทีหลัง (ตรวจ KYC ใหม่ / สั่งให้สิทธิ์ซ้ำ) → วันเดิม
        $this->travel(20)->days();
        $waiting->fresh()->forceFill(['kyc_status' => 'pending'])->save();
        $this->passKyc($waiting);
        app(NewShopGpFree::class)->grantStoresOf($ready->fresh());
        $this->assertSame(self::END, $this->until($first));
        $this->assertSame(self::END, $this->until($second));
    }

    public function test_fresh_shop_month_starts_when_the_shop_can_sell(): void
    {
        // ตลาดไทยพร้อมไม่ต้องยืนยันตัวตน (eKYC) → สมัครวันไหน เริ่มนับวันนั้น แม้เปิดบังคับ eKYC กับงานอื่นอยู่
        config(['ekyc.enforce' => true]);
        $owner = $this->member();
        $shop = $this->openedFreshShop($owner);
        $this->assertFalse($owner->fresh()->isKycVerified());
        $this->assertTrue((bool) $shop->is_verified);
        $this->assertSame(self::END, $this->until($shop));

        // ยืนยันตัวตนทีหลัง (ตอนจะถอนเงิน) → วันเดิม ไม่ได้เพิ่ม
        $this->travel(5)->days();
        $this->passKyc($owner);
        $this->assertSame(self::END, $this->until($shop));

        // ปิดอนุมัติอัตโนมัติ → เดือนฟรีรอจนแอดมินยืนยันร้าน
        Setting::set('fresh_market.auto_approve_sellers', '0', 'boolean', 'fresh_market');
        $waiting = $this->openedFreshShop();
        $this->assertFalse((bool) $waiting->is_verified);
        $this->assertNull($this->until($waiting));
        $this->assertTrue((new PricingEngine)->gpStateForFreshSeller($waiting)['pending']);

        $this->travel(5)->days();
        $waiting->update(['is_verified' => true]);
        $this->assertSame('2027-03-10 23:59:59', $this->until($waiting));
    }

    // =====================================================================
    // ได้ครั้งเดียว
    // =====================================================================

    public function test_reopening_or_opening_another_store_never_gives_a_second_month(): void
    {
        $store = $this->openedStore();
        $this->travelTo(Carbon::parse('2027-04-01 09:00:00'));

        // ปิด/ระงับแล้วเปิดใหม่
        $store->update(['status' => 'suspended', 'is_active' => false]);
        $store->update(['status' => 'active', 'is_active' => true]);
        $this->assertSame(self::END, $this->until($store));

        // เปิดร้านที่สอง
        $second = $this->pendingStore($store->user);
        app(SellerApplicationService::class)->approve($second, $this->admin());
        $this->assertSame('active', $second->fresh()->status);
        $this->assertNull($this->until($second));
        $this->assertFalse((new PricingEngine)->gpStateForStore($second->fresh())['pending'], 'ใช้สิทธิ์ไปแล้ว ต้องไม่บอกว่ารอเริ่มนับ');

        // ลบร้านเดิมแล้วเปิดร้านใหม่
        $store->delete();
        $second->delete();
        $third = $this->pendingStore($store->user);
        app(SellerApplicationService::class)->approve($third, $this->admin());
        $this->assertNull($this->until($third));
        $this->assertSame(15.0, (new PricingEngine)->gpStateForStore($third->fresh())['rate']);
    }

    public function test_reopened_fresh_shop_keeps_the_used_month_and_store_month_is_separate(): void
    {
        $owner = $this->member(true);
        $shop = $this->openedFreshShop($owner);
        $this->assertSame(self::END, $this->until($shop));

        $this->travelTo(Carbon::parse('2027-04-01 09:00:00'));
        $shop->delete();
        $again = $this->openedFreshShop($owner);
        $this->assertSame((int) $shop->id, (int) $again->id);
        $this->assertSame(self::END, $this->until($again), 'ปิดร้านแล้วสมัครใหม่ไม่ได้เดือนฟรีรอบสอง');
        $this->assertSame(10.0, (new PricingEngine)->gpRateForFreshSeller($again));

        // คนเดียวกันเปิดร้าน e-commerce = อีกประเภทร้าน ได้เดือนฟรีของตัวเอง
        $store = $this->pendingStore($owner->fresh());
        app(SellerApplicationService::class)->approve($store, $this->admin());
        $this->assertSame('2027-05-01 23:59:59', $this->until($store));
    }

    // =====================================================================
    // อัตราระหว่างและหลังเดือนฟรี
    // =====================================================================

    public function test_rate_changes_exactly_at_the_end_of_the_last_day(): void
    {
        $store = $this->openedStore();
        $product = $this->makeProduct($store->user, $store, ['price' => 100]);
        $listing = $this->freshListing($this->openedFreshShop());

        $this->travelTo(Carbon::parse(self::END));
        $info = (new PricingEngine)->gpRateInfoForProduct($product->fresh());
        $this->assertSame(0.0, $info['rate']);
        $this->assertSame(PricingEngine::GP_SOURCE_NEW_SHOP_FREE, $info['source']);
        $this->assertSame('ร้านใหม่ฟรีค่า GP เดือนแรก ถึงวันที่ 28/02/2027', $info['label_th']);
        $this->assertSame(0.0, $this->freshRate($listing));
        $this->assertSame(0, (new PricingEngine)->gpStateForStore($store->fresh())['days_left']);

        $this->travelTo(Carbon::parse('2027-03-01 00:00:00'));
        $info = (new PricingEngine)->gpRateInfoForProduct($product->fresh());
        $this->assertSame(15.0, $info['rate']);
        $this->assertSame(PricingEngine::GP_SOURCE_PACKAGE, $info['source']);
        $this->assertSame(10.0, $this->freshRate($listing));
    }

    public function test_after_the_month_the_rate_follows_the_package_and_admin_rate_always_wins(): void
    {
        $store = $this->openedStore();
        $product = $this->makeProduct($store->user, $store, ['price' => 100]);
        $special = $this->makeProduct($store->user, $store, ['price' => 100]);
        $special->forceFill(['admin_gp_rate' => 8])->save();

        // อัปเกรดระหว่างเดือนฟรี: ยังฟรีอยู่ และบอกอัตราใหม่ล่วงหน้า
        $store->update(['package_id' => $this->premium->id, 'commission_rate' => 7]);
        $state = (new PricingEngine)->gpStateForStore($store->fresh());
        $this->assertSame(0.0, $this->gpRate($product));
        $this->assertSame(7.0, $state['rate_after']);
        $this->assertStringContainsString('28/02/2027 จากนั้น 7% (แพ็กเกจ premium)', $state['note']);
        $this->assertSame(8.0, $this->gpRate($special), 'อัตราที่แอดมินตั้งรายสินค้าอยู่เหนือเดือนฟรี');

        $this->travelTo(Carbon::parse('2027-03-01 00:00:00'));
        $this->assertSame(7.0, $this->gpRate($product));
    }

    public function test_a_shop_loaded_without_the_column_is_read_again_instead_of_charged(): void
    {
        $shop = $this->openedFreshShop();
        $partial = FreshMarketSeller::select(['id', 'shop_name'])->findOrFail($shop->id);
        $this->assertSame(0.0, (new PricingEngine)->gpRateForFreshSeller($partial));
        $this->assertFalse($partial->isDirty());

        $this->assertStringContainsString('gp_free_until', FreshMarketSeller::SUMMARY_COLUMNS);
        $this->assertSame(10.0, (new PricingEngine)->gpRateForFreshSeller(null));
    }

    public function test_campaign_switch_and_free_month_report_the_later_end_date(): void
    {
        $store = $this->openedStore();
        Setting::set('pricing.gp_free', '1', 'boolean', 'pricing');
        Setting::set('pricing.gp_free_until', '2027-02-10', 'string', 'pricing');

        $state = (new PricingEngine)->gpStateForStore($store->fresh());
        $this->assertSame('new_shop', $state['reason']);
        $this->assertSame(self::END, $state['free_until']->toDateTimeString());

        Setting::set('pricing.gp_free_until', '2027-06-30', 'string', 'pricing');
        $state = (new PricingEngine)->gpStateForStore($store->fresh());
        $this->assertSame('campaign', $state['reason']);
        $this->assertSame('2027-06-30', $state['free_until']->toDateString());
    }

    // =====================================================================
    // ราคาออนไลน์ที่เก็บไว้
    // =====================================================================

    public function test_stored_prices_follow_the_end_of_the_month_through_the_daily_command(): void
    {
        $store = $this->openedStore();
        $product = $this->makeProduct($store->user, $store, ['price' => 100, 'store_price' => 100]);
        $listing = $this->freshListing($this->openedFreshShop());
        $this->assertEquals(100, (float) $product->fresh()->price);
        $this->assertEquals(100, (float) $listing->fresh()->price);

        $this->travelTo(Carbon::parse('2027-03-01 00:01:00'));
        $this->artisan('pricing:sync-online-prices')->assertSuccessful();

        $this->assertEquals(115, (float) $product->fresh()->price);
        $this->assertEquals(110, (float) $listing->fresh()->price);
        // ราคาร้านไม่ขยับ — GP เป็นส่วนที่บวกเพิ่ม
        $this->assertEquals(100, (float) $product->fresh()->store_price);
        $this->assertEquals(100, (float) $listing->fresh()->store_price);
    }

    public function test_only_the_changed_shop_is_repriced(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        // ให้ id ของร้านตลาดไทยพร้อมไม่ตรงกับ user_id ของร้านไหน — เดิมซิงก์รายร้านเทียบผิดคอลัมน์
        $shopA = $this->openedFreshShop();
        $shopB = $this->openedFreshShop();
        $listingA = $this->freshListing($shopA);
        $listingB = $this->freshListing($shopB);
        $storeA = $this->openedStore();
        $storeB = $this->openedStore();
        $productA = $this->makeProduct($storeA->user, $storeA, ['price' => 100, 'store_price' => 100]);
        $productB = $this->makeProduct($storeB->user, $storeB, ['price' => 100, 'store_price' => 100]);

        // เปลี่ยนวันของร้าน A ให้จบเมื่อวาน → ราคา A คิดใหม่ทันที B ไม่แตะ
        $yesterday = now()->subDay()->endOfDay()->startOfSecond();
        $shopA->forceFill(['gp_free_until' => $yesterday])->save();
        $storeA->forceFill(['gp_free_until' => $yesterday])->save();

        $this->assertEquals(110, (float) $listingA->fresh()->price);
        $this->assertEquals(115, (float) $productA->fresh()->price);
        $this->assertEquals(100, (float) $listingB->fresh()->price);
        $this->assertEquals(100, (float) $productB->fresh()->price);

        // ซิงก์ตาม user_id ต้องถึงสินค้าตลาดไทยพร้อมของคนนั้นด้วย
        FreshMarketListing::whereKey($listingA->id)->update(['price' => 1]);
        FreshMarketListing::whereKey($listingB->id)->update(['price' => 1]);
        $changed = app(OnlinePriceSync::class)->syncAll((int) $shopA->user_id);
        $this->assertSame(1, $changed['fresh_listings']);
        $this->assertEquals(110, (float) $listingA->fresh()->price);
        $this->assertEquals(1, (float) $listingB->fresh()->price);
    }

    public function test_unpaid_trial_falls_back_to_the_free_package_after_it_ends(): void
    {
        $store = $this->openedStore();
        $store->update([
            'package_id' => $this->premium->id, 'commission_rate' => 7, 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(40),
        ]);
        $product = $this->makeProduct($store->user, $store, ['price' => 100, 'store_price' => 100]);
        $waiting = $this->pendingStore($this->member(), [
            'package_id' => $this->premium->id, 'commission_rate' => 7, 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(40),
        ]);

        $this->travelTo(Carbon::parse('2027-03-05 09:00:00'));
        $this->assertSame(0, app(VendorSubscriptionService::class)->expireDueStores(), 'ยังไม่ครบกำหนดทดลอง');
        $this->assertSame(7.0, $this->gpRate($product));

        $this->travelTo(Carbon::parse('2027-03-20 09:00:00'));
        $this->assertSame(1, app(VendorSubscriptionService::class)->expireDueStores());
        $this->assertSame(0, app(VendorSubscriptionService::class)->expireDueStores(), 'รันซ้ำไม่มีอะไรเปลี่ยน');

        $store->refresh();
        $this->assertSame((int) $this->free->id, (int) $store->package_id);
        $this->assertSame('active', $store->subscription_status);
        $this->assertNull($store->trial_ends_at);
        $this->assertSame(15.0, $this->gpRate($product));
        $this->assertEquals(115, (float) $product->fresh()->price);
        $this->assertSame('trial', $waiting->fresh()->subscription_status, 'ร้านที่ยังรออนุมัติไม่ถูกแตะ');
    }

    // =====================================================================
    // อัตราหลังหมดเดือนที่บอกร้าน ต้องตรงกับที่โดนจริง
    // =====================================================================

    /**
     * ชื่อและวันทดลองใช้แบบที่ใช้จริง (VendorPackageSeeder): ชื่อขึ้นต้นด้วยคำว่าแพ็คเกจอยู่แล้ว
     */
    private function useRealPackageNames(int $trialDays = 30): void
    {
        $this->free->update(['display_name' => 'แพ็คเกจฟรี', 'is_default' => true]);
        $this->premium->update(['display_name' => 'แพ็คเกจพรีเมียม', 'trial_days' => $trialDays]);
    }

    /**
     * เปิดร้านจากหน้าเปิดร้านจริง เลือกแพ็กเกจพรีเมียมแบบทดลองใช้
     */
    private function storeOpenedOnPremiumTrial(): VendorStore
    {
        $owner = $this->member(true);
        $owner->forceFill(['role' => 'seller'])->save();
        $this->actingAs($owner->fresh())->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านทดลอง', 'package_id' => $this->premium->id, 'subscription_type' => 'monthly',
        ])->assertRedirect(route('seller.dashboard'));

        $store = VendorStore::currentFor($owner);
        $this->assertSame('active', $store->status);
        $this->assertSame('trial', $store->subscription_status);

        return $store;
    }

    /**
     * @return array<int, string>
     */
    private function endingNotices(VendorStore $store): array
    {
        return \App\Models\Notification::where('user_id', $store->user_id)->where('type', 'seller_gp_free_ending')
            ->orderBy('id')->pluck('message')->all();
    }

    private function gpNote(VendorStore $store): string
    {
        return (new PricingEngine)->gpStateForStore($store->fresh())['note'];
    }

    public function test_unpaid_trial_is_told_the_rate_it_will_really_get(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));
        $this->useRealPackageNames();
        $store = $this->storeOpenedOnPremiumTrial();
        $product = $this->makeProduct($store->user, $store, ['price' => 100, 'store_price' => 100]);
        $this->assertSame('2027-04-01 23:59:59', $this->until($store));
        $this->assertSame('2027-03-31 10:00:00', $store->trial_ends_at->toDateTimeString());

        $promise = 'ฟรีค่า GP ถึงวันที่ 01/04/2027 จากนั้น 15% (แพ็คเกจฟรี) ถ้าชำระค่าแพ็คเกจพรีเมียม จะเป็น 7%';
        $this->assertSame($promise, $this->gpNote($store));
        $state = (new PricingEngine)->gpStateForStore($store->fresh());
        $this->assertSame([0.0, 15.0, 'แพ็คเกจฟรี'], [$state['rate'], $state['rate_after'], $state['rate_after_label']]);
        $this->actingAs($store->user->fresh())->get(route('seller.packages'))->assertOk()->assertSee($promise);

        // เตือนรอบแรกตอนยังทดลองใช้อยู่ · รอบสองหลังทดลองใช้หมด → ตัวเลขเดียวกัน
        $this->travelTo(Carbon::parse('2027-03-25 10:20:00'));
        $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        $this->travelTo(Carbon::parse('2027-03-31 11:00:00'));
        $this->artisan('seller:expire-packages')->assertSuccessful();
        $this->artisan('pricing:notify-gp-free-ending')->assertSuccessful();
        [$first, $second] = $this->endingNotices($store);
        $this->assertStringContainsString($promise, $first);
        $this->assertStringContainsString('จากนั้น 15% (แพ็คเกจฟรี) ราคาร้านของคุณเท่าเดิม', $second);

        // สิ่งที่เกิดขึ้นจริงตรงกับที่บอก
        $this->travelTo(Carbon::parse('2027-04-02 00:01:00'));
        $this->artisan('pricing:sync-online-prices')->assertSuccessful();
        $this->assertSame(15.0, $this->gpRate($product));
        $this->assertEquals(115, (float) $product->fresh()->price);
        $this->assertSame('ค่า GP 15% (แพ็คเกจฟรี)', $this->gpNote($store));
    }

    public function test_paying_for_the_package_during_the_trial_brings_the_package_rate_back(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));
        $this->useRealPackageNames();
        $store = $this->storeOpenedOnPremiumTrial();
        $product = $this->makeProduct($store->user, $store, ['price' => 100, 'store_price' => 100]);
        app(\App\Services\WalletService::class)->getOrCreateShopWallet($store->user)->forceFill(['balance' => 1000, 'status' => 'active'])->save();
        $subscriptions = app(VendorSubscriptionService::class);
        $pay = fn () => $subscriptions->payWithWallet(
            $subscriptions->createPendingSubscription($store->fresh(), $this->premium, 'monthly'), $store->user->fresh()
        );

        // จ่ายเร็วเกินไป: รอบที่จ่ายไว้หมด 01/04 เที่ยง ก่อนช่วงฟรีหมดสิ้นวันเดียวกัน → ยังต้องต่ออายุถึงจะได้ 7%
        $this->travelTo(Carbon::parse('2027-03-01 12:00:00'));
        $pay();
        $this->assertSame('2027-04-01 12:00:00', $store->fresh()->subscription_expires_at->toDateTimeString());
        $this->assertSame(
            'ฟรีค่า GP ถึงวันที่ 01/04/2027 จากนั้น 15% (แพ็คเกจฟรี) ถ้าต่ออายุแพ็คเกจพรีเมียม จะเป็น 7%',
            $this->gpNote($store)
        );

        $this->travelTo(Carbon::parse('2027-03-26 09:00:00'));
        $pay();
        $this->assertSame('ฟรีค่า GP ถึงวันที่ 01/04/2027 จากนั้น 7% (แพ็คเกจพรีเมียม)', $this->gpNote($store));

        $this->travelTo(Carbon::parse('2027-04-02 00:01:00'));
        $this->assertSame(0, $subscriptions->expireDueStores());
        $this->artisan('pricing:sync-online-prices')->assertSuccessful();
        $this->assertEquals(107, (float) $product->fresh()->price);
    }

    public function test_trial_longer_than_the_free_month_and_waiting_store_are_told_both_rates(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));
        $this->useRealPackageNames(45);
        $store = $this->storeOpenedOnPremiumTrial();
        $this->assertSame(
            'ฟรีค่า GP ถึงวันที่ 01/04/2027 จากนั้น 7% (แพ็คเกจพรีเมียม) ถ้าไม่ชำระค่าแพ็กเกจหลังทดลองใช้ถึงวันที่ 15/04/2027 จะเป็น 15%',
            $this->gpNote($store)
        );

        // หมดเดือนฟรีแล้วแต่ยังทดลองใช้อยู่ → อัตราที่ใช้คิดจริงตอนนี้
        $this->travelTo(Carbon::parse('2027-04-02 09:00:00'));
        $this->assertSame('ค่า GP 7% (แพ็คเกจพรีเมียม)', $this->gpNote($store));

        // ร้านรออนุมัติ: วันทดลองเดินไปแล้ว แต่เดือนฟรียังไม่เริ่ม → หมดทดลองก่อนแน่นอน
        $waiting = $this->pendingStore($this->member(), [
            'package_id' => $this->premium->id, 'commission_rate' => 7, 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $this->assertSame(
            NewShopGpFree::PENDING_NOTE.' จากนั้น 15% (แพ็คเกจฟรี) ถ้าชำระค่าแพ็คเกจพรีเมียม จะเป็น 7%',
            $this->gpNote($waiting)
        );

        // ไม่มีแพ็กเกจฟรีให้กลับไปใช้ → ระบบคงอัตราเดิมไว้ จึงบอกอัตราเดิม
        VendorPackage::where('price', '<=', 0)->update(['is_active' => false]);
        $this->assertSame(NewShopGpFree::PENDING_NOTE.' จากนั้น 7% (แพ็คเกจพรีเมียม)', $this->gpNote($waiting));
    }

    public function test_package_word_is_never_doubled(): void
    {
        foreach ([
            'แพ็คเกจฟรี' => 'แพ็คเกจฟรี',
            'แพ็กเกจพรีเมียม' => 'แพ็กเกจพรีเมียม',
            'พรีเมียม' => 'แพ็กเกจ พรีเมียม',
            'Premium' => 'แพ็กเกจ Premium',
            '' => 'แพ็กเกจร้าน',
        ] as $name => $expected) {
            $this->assertSame($expected, (new VendorPackage)->forceFill(['display_name' => $name])->nameInSentence());
        }

        $this->useRealPackageNames();
        $store = $this->endFreeGpMonth($this->openedStore());
        $product = $this->makeProduct($store->user, $store);
        $this->assertSame('ค่า GP 15% (แพ็คเกจฟรี)', $this->gpNote($store));
        $this->assertSame('อัตรา GP ตามแพ็คเกจฟรี', (new PricingEngine)->gpRateInfoForProduct($product->fresh())['label_th']);
        $this->assertContains('แพ็คเกจพรีเมียม', array_column((new \App\Services\Pricing\StrategyAdvisor)->packageGpOptions(), 'label'));
    }

    public function test_onboarding_shows_an_existing_store_its_own_gp_state(): void
    {
        $this->useRealPackageNames();
        $store = $this->openedStore();
        $store->user->forceFill(['role' => 'seller'])->save();
        $store->update([
            'package_id' => $this->premium->id, 'commission_rate' => 7, 'subscription_status' => 'active', 'subscription_expires_at' => '2027-02-10 09:00:00',
        ]);
        $page = fn (User $user) => preg_replace('/\s+/u', ' ', strip_tags(
            (string) $this->actingAs($user->fresh())->get(route('seller.onboarding.index'))->assertOk()->getContent()
        ));

        // แพ็กเกจหมดอายุระหว่างเดือนฟรี → บอกวันของร้านนี้ ไม่ใช่ข้อเสนอร้านใหม่
        $this->travelTo(Carbon::parse('2027-02-10 09:05:00'));
        $html = $page($store->user);
        $this->assertStringContainsString('ฟรีค่า GP ถึงวันที่ 28/02/2027 จากนั้น 15% (แพ็คเกจฟรี)', $html);
        $this->assertStringContainsString('ค่า GP: หลังช่วงฟรี 7% เมื่อชำระค่าแพ็กเกจ', $html);
        $this->assertStringNotContainsString('เดือนแรกฟรี', $html);

        // ใช้เดือนฟรีไปแล้ว → อัตราจริงเท่านั้น
        $store->update(['subscription_expires_at' => '2027-08-01 09:00:00']);
        $this->travelTo(Carbon::parse('2027-08-01 09:05:00'));
        $html = $page($store->user);
        $this->assertStringContainsString('ค่า GP 7% (แพ็คเกจพรีเมียม)', $html);
        $this->assertStringContainsString('ค่า GP: 15%', $html);
        $this->assertStringContainsString('ค่า GP: 7%', $html);
        foreach (['เดือนแรกฟรี', 'ฟรีค่า GP เดือนแรก', 'หลังช่วงฟรี'] as $offer) {
            $this->assertStringNotContainsString($offer, $html);
        }

        // ยังไม่มีร้าน → ข้อเสนอเดิม และอัตราแพ็กเกจเสียเงินบอกเงื่อนไขด้วย
        $newSeller = $this->member(true);
        $newSeller->forceFill(['role' => 'seller'])->save();
        $html = $page($newSeller);
        $this->assertStringContainsString(NewShopGpFree::storeRuleText(), $html);
        $this->assertStringContainsString('ค่า GP: เดือนแรกฟรี จากนั้น 7% เมื่อชำระค่าแพ็กเกจ', $html);
    }

    // =====================================================================
    // สินค้าที่ไม่ได้ผูกร้าน + เจ้าของมีหลายแถวร้าน
    // =====================================================================

    public function test_unlinked_product_keeps_the_free_month_when_a_second_store_appears(): void
    {
        $store = $this->openedStore();
        $product = $this->makeProduct($store->user, null, ['price' => 100, 'store_price' => 100]);
        $this->assertSame(0.0, $this->gpRate($product));

        // คำขอเปิดร้านที่สองค้างอยู่ → ราคาไม่โดดกลางเดือนฟรี
        $second = $this->pendingStore($store->user);
        $this->assertSame(0.0, $this->gpRate($product));

        // ร้านที่สองเปิดแล้วใช้แพ็กเกจอื่น (ไม่ได้เดือนฟรีของตัวเอง)
        app(SellerApplicationService::class)->approve($second, $this->admin());
        $second->fresh()->update(['package_id' => $this->premium->id, 'commission_rate' => 7]);
        $this->assertNull($this->until($second));
        $this->assertSame(0.0, $this->gpRate($product));
        app(OnlinePriceSync::class)->syncAll((int) $store->user_id);
        $this->assertEquals(100, (float) $product->fresh()->price);

        // สินค้าที่ผูกกับร้านที่สองชัดเจนใช้อัตราของร้านนั้น
        $this->assertSame(7.0, $this->gpRate($this->makeProduct($store->user, $second)));

        // หมดเดือนฟรี → ร้านที่เปิดอยู่ล่าสุด · ร้านนั้นถูกระงับ → ร้านที่ยังเปิดอยู่
        $this->travelTo(Carbon::parse('2027-03-01 00:00:00'));
        $this->assertSame(7.0, $this->gpRate($product));
        $second->fresh()->update(['status' => 'suspended', 'is_active' => false]);
        $this->assertSame(15.0, $this->gpRate($product));
    }

    // =====================================================================
    // แอดมินเปลี่ยนวัน
    // =====================================================================

    public function test_admin_changes_a_fresh_shops_end_date_with_a_reason_and_it_is_audited(): void
    {
        $shop = $this->openedFreshShop();
        $listing = $this->freshListing($shop);
        $admin = $this->admin();
        $url = route('admin.fresh-market.sellers.gp-free', $shop);

        $this->actingAs($shop->user)->post($url, ['gp_free_until' => '2027-06-30', 'gp_free_note' => 'ขอเอง']);
        $this->assertSame(self::END, $this->until($shop), 'เจ้าของร้านเปลี่ยนวันเองไม่ได้');

        $this->actingAs($admin)->post($url, ['gp_free_until' => '2027-06-30'])
            ->assertSessionHasErrors(['gp_free_note' => 'กรุณาใส่เหตุผลที่เปลี่ยนวันสิ้นสุดฟรีค่า GP']);
        $this->actingAs($admin)->post($url, ['gp_free_until' => '2037-06-30', 'gp_free_note' => 'พิมพ์ปีผิด'])
            ->assertSessionHasErrors('gp_free_until');
        $this->actingAs($admin)->post($url, ['gp_free_until' => '30/06/2027', 'gp_free_note' => 'รูปแบบผิด'])
            ->assertSessionHasErrors('gp_free_until');
        $this->assertSame(self::END, $this->until($shop));

        $this->actingAs($admin)->post($url, ['gp_free_until' => '2027-03-31', 'gp_free_note' => 'ชดเชยระบบล่ม'])
            ->assertRedirect(route('admin.fresh-market.sellers.show', $shop))
            ->assertSessionHas('success');
        $this->assertSame('2027-03-31 23:59:59', $this->until($shop));

        $log = AccountingActivityLog::where('action', 'fresh_seller.gp_free_until_changed')->sole();
        $this->assertSame((int) $admin->id, (int) $log->user_id);
        $this->assertSame(self::END, $log->old_values['gp_free_until']);
        $this->assertSame('2027-03-31 23:59:59', $log->new_values['gp_free_until']);
        $this->assertSame('ชดเชยระบบล่ม', $log->new_values['note']);

        // ส่งวันเดิมซ้ำ (กดสองครั้ง) → ไม่มีประวัติเพิ่ม
        $this->actingAs($admin)->post($url, ['gp_free_until' => '2027-03-31', 'gp_free_note' => 'กดซ้ำ']);
        $this->assertSame(1, AccountingActivityLog::where('action', 'fresh_seller.gp_free_until_changed')->count());

        // เลือกเมื่อวาน = จบทันที ราคาที่ลูกค้าเห็นปรับเลย
        $this->actingAs($admin)->post($url, ['gp_free_until' => now()->subDay()->format('Y-m-d'), 'gp_free_note' => 'ปิดก่อนกำหนด'])
            ->assertSessionHas('success');
        $this->assertEquals(110, (float) $listing->fresh()->price);

        $this->actingAs($admin)->get(route('admin.fresh-market.sellers.show', $shop))->assertOk()->assertSee('30/01/2027');
    }

    public function test_admin_store_form_changes_the_date_only_when_it_really_changed(): void
    {
        $store = $this->openedStore();
        $admin = $this->admin();
        $url = route('admin.storefront.vendor-stores.update', $store);
        $form = [
            'store_name' => 'ชื่อใหม่', 'commission_rate' => 15, 'is_active' => 1, 'package_id' => $this->free->id,
            'primary_color' => '#f97316', 'secondary_color' => '#ec4899', 'gp_free_until' => '2027-02-28',
        ];

        // เดือนฟรีจบไปนานแล้ว ฟอร์มส่งวันเดิมกลับมา → ยังแก้ช่องอื่นได้ ไม่ต้องใส่เหตุผล
        $this->travelTo(Carbon::parse('2027-05-01 09:00:00'));
        $this->actingAs($admin)->put($url, $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('ชื่อใหม่', $store->fresh()->store_name);
        $this->assertSame(0, AccountingActivityLog::where('action', 'store.gp_free_until_changed')->count());

        $this->actingAs($admin)->put($url, ['gp_free_until' => '2027-05-31'] + $form)->assertSessionHasErrors('gp_free_note');
        $this->assertSame(self::END, $this->until($store));

        $this->actingAs($admin)->put($url, ['gp_free_until' => '2027-05-31', 'gp_free_note' => 'ต่อให้พิเศษ'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('2027-05-31 23:59:59', $this->until($store));
        $this->assertSame(1, AccountingActivityLog::where('action', 'store.gp_free_until_changed')->where('user_id', $admin->id)->count());

        $this->actingAs($admin)->get(route('admin.storefront.vendor-stores.show', $store))->assertOk()->assertSee('31/05/2027');
        $this->actingAs($admin)->get(route('admin.storefront.vendor-stores.edit', $store))->assertOk()->assertSee('2027-05-31');
    }

    public function test_shops_cannot_set_the_date_themselves(): void
    {
        $this->assertNotContains('gp_free_until', (new VendorStore)->getFillable());
        $this->assertNotContains('gp_free_until', (new FreshMarketSeller)->getFillable());

        $shop = $this->openedFreshShop();
        Sanctum::actingAs($shop->user);
        $this->putJson('/api/v1/fresh-market/seller/profile', [
            'shop_name' => 'ชื่อใหม่', 'phone' => '0812345678', 'address' => 'ที่เดิม', 'gp_free_until' => '2030-01-01 00:00:00',
        ])->assertOk();
        $this->assertSame(self::END, $this->until($shop));
    }

    // =====================================================================
    // ข้อมูลที่แอปได้รับ
    // =====================================================================

    public function test_fresh_seller_api_describes_this_shops_own_month(): void
    {
        $shop = $this->openedFreshShop();
        $expired = $this->openedFreshShop();
        $expired->forceFill(['gp_free_until' => now()->subDay()])->save();

        Sanctum::actingAs($shop->user);
        $this->getJson('/api/v1/fresh-market/seller/profile')->assertOk()
            ->assertJsonPath('data.gp_rate', 0)
            ->assertJsonPath('data.gp_free', true)
            ->assertJsonPath('data.gp_free_until', Carbon::parse(self::END)->toIso8601String())
            ->assertJsonPath('data.gp_free_reason', 'new_shop')
            ->assertJsonPath('data.gp_free_days_left', 28)
            ->assertJsonPath('data.gp_free_pending', false)
            ->assertJsonPath('data.gp_rate_after', 10)
            ->assertJsonPath('data.gp_note', 'ฟรีค่า GP ถึงวันที่ 28/02/2027 จากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)')
            // คีย์เดิมของแอปรุ่นเก่า: ไม่มีแพ็กเกจ
            ->assertJsonPath('data.subscription_type', 'free')
            ->assertJsonPath('data.subscription_expires_at', null)
            ->assertJsonPath('data.fee_mode', 'percentage')
            ->assertJsonPath('data.can_create_listing', true);

        $this->getJson('/api/v1/fresh-market/seller/price-preview?store_price=100')->assertOk()
            ->assertJsonPath('data.online_price', 100)
            ->assertJsonPath('data.gp_rate', 0)
            ->assertJsonPath('data.gp_rate_after', 10);

        // แอปรุ่นเก่ากดสมัครแพ็กเกจ → ได้คำตอบชัดเจน ไม่หักเงิน
        $this->postJson('/api/v1/fresh-market/seller/subscribe')
            ->assertStatus(422)
            ->assertJsonPath('code', 'SUBSCRIPTION_DISABLED');
        $this->assertDatabaseMissing('wallet_transactions', ['reference_type' => FreshMarketService::REF_SUBSCRIPTION]);

        Sanctum::actingAs($expired->user);
        $this->getJson('/api/v1/fresh-market/seller/earnings')->assertOk()
            ->assertJsonPath('data.gp_rate', 10)
            ->assertJsonPath('data.gp_free', false)
            ->assertJsonPath('data.gp_free_until', null)
            ->assertJsonPath('data.gp_rate_after', 10);
        $this->getJson('/api/v1/fresh-market/seller/price-preview?store_price=100')->assertOk()
            ->assertJsonPath('data.online_price', 110)
            ->assertJsonPath('data.gp_rate', 10);
    }

    public function test_store_product_api_describes_this_stores_own_month(): void
    {
        $store = $this->openedStore();
        $product = $this->makeProduct($store->user->fresh(), $store, ['price' => 100, 'store_price' => 100]);
        Sanctum::actingAs($store->user->fresh());

        $this->getJson('/api/v1/seller/products/meta')->assertOk()
            ->assertJsonPath('data.gp.rate', 0)
            ->assertJsonPath('data.gp.promo_active', true)
            ->assertJsonPath('data.gp.gp_free', true)
            ->assertJsonPath('data.gp.gp_free_until', Carbon::parse(self::END)->toIso8601String())
            ->assertJsonPath('data.gp.gp_rate_after', 15);

        $this->postJson('/api/v1/seller/products/quote', ['price' => 100, 'product_id' => $product->id])->assertOk()
            ->assertJsonPath('data.gp_rate', 0)
            ->assertJsonPath('data.online_price', 100)
            ->assertJsonPath('data.gp_rate_after', 15);

        $this->travelTo(Carbon::parse('2027-03-01 00:00:00'));
        $this->app->forgetInstance(PricingEngine::class);
        $this->getJson("/api/v1/seller/products/{$product->id}")->assertOk()->assertJsonPath('data.gp_rate', 15);
        $this->postJson('/api/v1/seller/products/quote', ['price' => 100, 'product_id' => $product->id])->assertOk()
            ->assertJsonPath('data.gp_rate', 15)
            ->assertJsonPath('data.online_price', 115)
            ->assertJsonPath('data.gp_promo_active', false)
            ->assertJsonPath('data.gp_free', false);
    }

    public function test_seller_pages_show_this_shops_state_and_public_pages_show_the_rule(): void
    {
        $store = $this->openedStore();
        $shop = $this->openedFreshShop();

        foreach (['seller.packages', 'seller.pricing.planner'] as $route) {
            $this->actingAs($store->user->fresh())->get(route($route))->assertOk()
                ->assertSee('28/02/2027')->assertSee('15%')->assertDontSee('ช่วงเปิดตัว');
        }
        foreach (['taladsod.seller.dashboard', 'taladsod.seller.earnings'] as $route) {
            $this->actingAs($shop->user)->get(route($route))->assertOk()
                ->assertSee('ฟรีค่า GP ถึง')->assertSee('จากนั้น 10%')->assertDontSee('ช่วงเปิดตัว');
        }

        $newSeller = $this->member(true);
        $newSeller->forceFill(['role' => 'seller'])->save();
        $this->actingAs($newSeller->fresh())->get(route('seller.onboarding.index'))->assertOk()
            ->assertSee('เดือนแรกฟรี')->assertDontSee('ช่วงเปิดตัว');

        // หน้าสาธารณะบอกอัตราจริง ไม่ใช่ขั้นค่าคอมที่แต่งขึ้น
        auth()->logout();
        config(['classroom.user_manual_enabled' => true]);
        $wiki = (string) $this->getJson(route('wiki.content', ['category' => 'vendor']))->assertOk()->json('content');
        $this->assertStringContainsString(NewShopGpFree::storeRuleText(), $wiki);
        $this->assertStringContainsString('ร้าน e-commerce แพ็กเกจ premium', $wiki);
        $this->assertStringNotContainsString('Silver Tier - 12% commission', $wiki);
        $this->assertStringContainsString(NewShopGpFree::storeRuleText(), view('frontend.platform-wiki', ['stats' => [
            'version' => '1', 'last_updated' => '2027-01-31', 'total_users' => 1, 'total_affiliates' => 1, 'total_commissions' => 1, 'database_tables' => 1,
            'database_models' => 1, 'http_controllers' => 1, 'migrations_count' => 1, 'services_count' => 1, 'api_endpoints' => 1,
        ]])->render());
    }

    public function test_buyers_never_see_a_shops_free_month(): void
    {
        $shop = $this->openedFreshShop();
        $this->assertArrayNotHasKey('gp_free_until', $shop->toArray());
        $this->assertArrayNotHasKey('gp_free_until', $this->openedStore()->toArray());
    }
}
