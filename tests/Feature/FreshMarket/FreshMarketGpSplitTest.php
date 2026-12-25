<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketGpSplitPayout;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\GpSplitPayout;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FreshMarketService;
use App\Services\GpSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\Concerns\UsesShopWallet;
use Tests\TestCase;

/**
 * 🥬 (เจ้าของตัดสิน 2026-12-19 ข้อ 3) แบ่ง GP ตลาดไทยพร้อม — ใช้สัดส่วนเดียวกับร้านค้า (20/10/20/50)
 *
 * - แบ่งจาก GP ที่เหลือหลังจ่ายแคชแบ็คผู้ซื้อและค่าแนะนำเพื่อน (เจ้าของเลือก 1ก)
 * - ปิดออเดอร์ = แบ่งทันที ครั้งเดียว (ปิดซ้ำไม่แบ่งซ้ำ)
 * - ออเดอร์ที่ปิดก่อนเปิดใช้ไม่ย้อนจ่าย · cron ตามเก็บออเดอร์ที่ยังไม่ได้แบ่ง
 */
class FreshMarketGpSplitTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;
    use UsesShopWallet;

    private FreshMarketService $service;

    private User $buyer;

    private User $sellerUser;

    private User $ceo;

    private User $keyman;

    private FreshMarketListing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        FreshMarketSetting::clearCache();

        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => false,
            'rider_enabled' => false,
            'cashback_enabled' => false,
            'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();

        Setting::set('pricing.fresh_market_gp_rate', '10', 'float', 'pricing');
        Setting::set('pricing.gp_free', '0', 'boolean', 'pricing');
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');

        $this->buyer = User::factory()->create();
        $this->sellerUser = User::factory()->create();
        $this->ceo = User::factory()->create();
        $this->keyman = User::factory()->create();
        // ร้านทดสอบปักหมุดที่เขตพระนคร (1001) — คีย์แมนคนนี้ดูแลเขตนี้ จึงได้ส่วนแบ่งกองคีย์แมน
        $this->claimZone($this->keyman, '1001');

        Wallet::create(['user_id' => $this->buyer->id, 'balance' => 1000, 'currency' => 'THB', 'status' => 'active']);
        Wallet::create(['user_id' => $this->sellerUser->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        // ค่าตั้งแบ่ง GP: 20/10/20/50 มี CEO 1 คน คีย์แมน 1 คน (ผู้ซื้อไม่อยู่ในผัง → ค่าบริหารสายงานเข้ากระเป๋ากลาง)
        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        Setting::set(GpSplitService::KEY_PLATFORM_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_PERCENT, '10', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_PERCENT, '50', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_USER_ID, (string) $this->ceo->id, 'string', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$this->keyman->id]), 'json', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode(GpSplitService::defaultLevels()), 'json', 'gp_split');
        Setting::set(GpSplitService::KEY_FRESH_MARKET_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'gp_split');

        $seller = FreshMarketSeller::create([
            'user_id' => $this->sellerUser->id,
            'shop_name' => 'ร้านผักทดสอบ',
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ]);

        $this->listing = FreshMarketListing::create([
            'seller_id' => $seller->id,
            'title' => 'ผักบุ้งจีน',
            'price' => 50,
            'unit' => 'กำ',
            'quantity_available' => 20,
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'status' => 'active',
            'is_available' => true,
            'created_via' => 'web',
        ]);

        $this->service = new FreshMarketService;
    }

    /**
     * ออเดอร์ที่ปิดแล้ว — $withGp = true: ออเดอร์มี GP 10% (แบบออเดอร์เก่า/ส่งไรเดอร์) ไว้ตรวจการปันผล GP
     * รับเองที่ร้านตามกติกาใหม่ (2026-12-19) ไม่มี GP จึงไม่มีอะไรให้แบ่ง
     */
    private function completedOrder(int $quantity = 2, bool $withGp = true): FreshMarketOrder
    {
        $order = $this->service->createOrder($this->buyer, $this->listing->fresh(), [
            'quantity' => $quantity,
            'delivery_type' => 'pickup',
            'payment_method' => 'wallet',
        ]);
        if ($withGp) {
            $gp = round((float) $order->total_amount * 0.10, 2);
            $order->forceFill(['gp_rate' => 10, 'platform_fee' => $gp, 'seller_earning' => round((float) $order->total_amount - $gp, 2)])->save();
            foreach ($order->items as $item) {
                $item->forceFill(['gp_rate' => 10, 'platform_fee' => round((float) $item->line_total * 0.10, 2)])->save();
            }
            $order = $order->fresh();
        }
        $this->service->applyAction($order, 'accept', 'seller', $this->sellerUser);
        $this->service->applyAction($order, 'ready', 'seller', $this->sellerUser);
        $this->service->applyAction($order, 'handover', 'seller', $this->sellerUser);

        return $this->service->completeOrder($order->fresh(), 'buyer', $this->buyer);
    }

    /** ค่า GP บวกบนราคาร้าน ไม่ได้หักจากร้าน — ข้อความถึงร้านและประวัติกระเป๋าต้องไม่บอกว่าถูกหัก */
    public function test_shop_is_never_told_that_gp_was_deducted(): void
    {
        foreach ([true, false] as $withGp) {
            $order = $this->completedOrder(2, $withGp);
            $net = number_format((float) $order->seller_earning, 2);

            $notice = (string) \App\Models\Notification::where('user_id', $this->sellerUser->id)
                ->where('title', "ออเดอร์ #{$order->order_number} เสร็จสมบูรณ์")->value('message');
            $this->assertStringContainsString("ค่าสินค้าส่วนของร้าน ฿{$net}", $notice);

            $line = (string) \App\Models\WalletTransaction::where('user_id', $this->sellerUser->id)
                ->where('reference_id', $order->id)->where('type', 'deposit')->value('description');
            $this->assertStringContainsString('(ค่าสินค้าส่วนของร้าน)', $line);
            $this->assertStringNotContainsString('หัก GP', $notice.$line);
        }
    }

    private function balanceOf(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->value('balance'), 2);
    }

    public function test_completing_order_splits_gp_once(): void
    {
        $centralBefore = (float) GpSplitService::centralWallet()->fresh()->balance;

        // ออเดอร์ 100 บาท → GP 10 บาท: CEO 1 · คีย์แมน 2 · แพลตฟอร์ม 2 · ค่าบริหารสายงาน 5 → กระเป๋ากลาง
        $order = $this->completedOrder(2);
        $this->assertSame(FreshMarketOrder::STATUS_COMPLETED, $order->order_status);

        $this->assertSame(1.0, $this->balanceOf($this->ceo));
        $this->assertSame(2.0, $this->balanceOf($this->keyman));

        $rows = FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->get();
        $this->assertSame(10.0, round((float) $rows->sum('amount'), 2));
        $this->assertSame(2.0, (float) $rows->firstWhere('role', GpSplitPayout::ROLE_PLATFORM)->amount);
        $this->assertSame(5.0, (float) $rows->firstWhere('role', GpSplitPayout::ROLE_CENTRAL)->amount);
        $this->assertSame(5.0, round((float) GpSplitService::centralWallet()->fresh()->balance - $centralBefore, 2));

        // ปิดซ้ำ / เรียกแบ่งซ้ำ → ไม่จ่ายซ้ำ
        $this->service->completeOrder($order->fresh(), 'system');
        $again = app(GpSplitService::class)->splitFreshMarketOrder($order->fresh());
        $this->assertSame('already_split', $again['reason'] ?? null);
        $this->assertSame(1.0, $this->balanceOf($this->ceo));
        $this->assertSame($rows->count(), FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->count());
    }

    /** (2026-12-23) ส่วนแบ่ง GP จากออเดอร์อาหารต้องขึ้นในผังของสมาชิก ยอดรวมแอดมิน ประวัติ และ CSV ให้ตรงกับกระเป๋า */
    public function test_food_gp_shows_in_member_tree_admin_totals_history_and_csv(): void
    {
        $this->withoutVite();
        $plan = \App\Models\MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-food-gp', 'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
        $make = fn (User $user, string $code, ?\App\Models\MlmMember $sponsor, string $type) => \App\Models\MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => $code,
            'original_sponsor_id' => $sponsor?->id, 'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? 2 : 1, 'unilevel_path' => $sponsor ? '/'.$sponsor->id : '',
            'member_type' => $type, 'business_since' => $type === 'business' ? now() : null,
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
        $leaderUser = User::factory()->create(['name' => 'หัวหน้าสายอาหาร']);
        $leader = $make($leaderUser, 'FOODLEAD1', null, 'business');
        $make($this->buyer, 'FOODBUY1', $leader, 'consumer');

        $order = $this->completedOrder(2);
        $paid = (float) FreshMarketGpSplitPayout::where('user_id', $leaderUser->id)->where('role', GpSplitPayout::ROLE_MANAGEMENT)->sum('amount');
        $this->assertGreaterThan(0, $paid);
        $this->assertSame($paid, $this->balanceOf($leaderUser));

        // ผังของสมาชิก
        $payouts = app(\App\Services\ManagementTreeService::class)->summaryFor($leader->fresh())['payouts'];
        $this->assertSame($paid, $payouts['this_month']);
        $this->assertSame($paid, $payouts['all_time']);
        $this->assertSame($paid, $payouts['by_level_this_month'][1]);
        $this->assertSame('food', $payouts['latest'][0]['source']);
        $this->assertSame($order->id, $payouts['latest'][0]['order_id']);
        $this->assertSame($order->order_number, $payouts['latest'][0]['order_number']);
        $this->actingAs($leaderUser->fresh())->get(route('user.mlm.management'))->assertOk()->assertSee($order->order_number);

        // แอดมิน
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin->fresh());
        $page = $this->get(route('admin.pricing.gp-split'))->assertOk()->assertSee($order->order_number);
        $totals = $page->viewData('totals');
        $this->assertSame($paid, round((float) $totals[GpSplitPayout::ROLE_MANAGEMENT]->total, 2));
        $this->assertSame(1, (int) $totals[GpSplitPayout::ROLE_CEO]->orders);

        $this->get(route('admin.pricing.gp-split.payouts', ['order' => $order->order_number]))->assertOk()->assertSee($order->order_number)->assertSee('อาหาร');
        $this->assertSame(0, $this->get(route('admin.pricing.gp-split.payouts', ['source' => 'shop']))->assertOk()->viewData('payouts')->total());
        $this->assertSame(
            FreshMarketGpSplitPayout::count(),
            $this->get(route('admin.pricing.gp-split.payouts', ['source' => 'food']))->assertOk()->viewData('payouts')->total()
        );

        $csv = $this->get(route('admin.pricing.gp-split.payouts', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($order->order_number, $csv);
        $this->assertStringContainsString('หัวหน้าสายอาหาร', $csv);
        // หัวตาราง 1 + ทุกแถว
        $this->assertSame(1 + FreshMarketGpSplitPayout::count(), substr_count(trim($csv), "\n") + 1);

        // หน้าสมาชิกของแอดมิน + แดชบอร์ดรวม
        $this->assertSame($paid, $this->get(route('admin.mlm.members.show', $leader))->assertOk()->viewData('gpIncome'));
        $gp = app(\App\Services\MlmAdminOverviewService::class)->gpSummary(app(GpSplitService::class)->config());
        $this->assertSame(1, $gp['orders_split']);
        $this->assertSame($paid, $gp['roles'][GpSplitPayout::ROLE_MANAGEMENT]['all']);
    }

    public function test_splittable_gp_excludes_cashback_and_referral(): void
    {
        Setting::set(GpSplitService::KEY_ENABLED, '0', 'boolean', 'gp_split');
        $order = $this->completedOrder(2); // GP 10 บาท ยังไม่แบ่ง (ปิดการแบ่งไว้)

        $fee = PlatformWallet::getFeeWallet();
        $fee->deductFunds(3.0, FreshMarketService::PLATFORM_CASHBACK, FreshMarketOrder::class, (int) $order->id, []);
        $fee->deductFunds(1.0, FreshMarketService::PLATFORM_REFERRAL, FreshMarketOrder::class, (int) $order->id, []);

        $gp = app(GpSplitService::class);
        $this->assertSame(6.0, $gp->splittableFreshGp((int) $order->id));

        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        $res = $gp->splitFreshMarketOrder($order->fresh());

        $this->assertSame('split', $res['status']);
        $this->assertSame(6.0, $res['gp']);
        $this->assertSame(0.6, $this->balanceOf($this->ceo));
        $this->assertSame(1.2, $this->balanceOf($this->keyman));
    }

    public function test_pickup_order_has_no_gp_so_nothing_is_split(): void
    {
        // รับเองที่ร้าน = ราคาร้าน GP 0 → ไม่มีเงินปันผล ไม่มีแถวแบ่ง ร้านได้เต็ม 100
        $order = $this->completedOrder(2, false);

        $this->assertSame(0.0, (float) $order->platform_fee);
        $this->assertSame(0, FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->count());
        $this->assertSame(0.0, $this->balanceOf($this->ceo));
        $this->assertSame(0.0, $this->balanceOf($this->keyman));
        $this->assertSame(100.0, $this->marketBalance($this->sellerUser));
    }

    public function test_orders_completed_before_start_are_not_split(): void
    {
        Setting::set(GpSplitService::KEY_FRESH_MARKET_SINCE, now()->addDay()->toDateTimeString(), 'string', 'gp_split');

        $order = $this->completedOrder(2);

        $this->assertSame(0, FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->count());
        $this->assertSame(0.0, $this->balanceOf($this->ceo));
        $this->assertSame('before_start', app(GpSplitService::class)->splitFreshMarketOrder($order->fresh())['reason'] ?? null);
        $this->assertSame(0, app(GpSplitService::class)->processPendingFreshMarket());
    }

    public function test_cron_catches_up_unsplit_orders(): void
    {
        Setting::set(GpSplitService::KEY_ENABLED, '0', 'boolean', 'gp_split');
        $order = $this->completedOrder(2);
        $this->assertSame(0, FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->count());

        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        $this->artisan('gp:split-fresh-market')->assertSuccessful();

        $this->assertSame(1.0, $this->balanceOf($this->ceo));
        $this->assertTrue(FreshMarketGpSplitPayout::where('fresh_market_order_id', $order->id)->exists());

        // รอบถัดไปไม่แบ่งซ้ำ
        $this->assertSame(0, app(GpSplitService::class)->processPendingFreshMarket());
        $this->assertSame(1.0, $this->balanceOf($this->ceo));
    }
}
