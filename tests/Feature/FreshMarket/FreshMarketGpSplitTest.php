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
use Tests\TestCase;

/**
 * 🥬 (เจ้าของตัดสิน 2026-12-19 ข้อ 3) แบ่ง GP ตลาดสด — ใช้สัดส่วนเดียวกับร้านค้า (20/10/20/50)
 *
 * - แบ่งจาก GP ที่เหลือหลังจ่ายแคชแบ็คผู้ซื้อและค่าแนะนำเพื่อน (เจ้าของเลือก 1ก)
 * - ปิดออเดอร์ = แบ่งทันที ครั้งเดียว (ปิดซ้ำไม่แบ่งซ้ำ)
 * - ออเดอร์ที่ปิดก่อนเปิดใช้ไม่ย้อนจ่าย · cron ตามเก็บออเดอร์ที่ยังไม่ได้แบ่ง
 */
class FreshMarketGpSplitTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;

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
            'brand_name' => 'ตลาดสดทดสอบ',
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
        $this->assertSame(100.0, $this->balanceOf($this->sellerUser));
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
