<?php

namespace Tests\Feature\Refunds\Concerns;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketOrderItem;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\OrderRefund;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Services\FreshMarketService;
use App\Services\GpSplitService;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Refunds\FreshMarketRefundService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * โลกทดสอบคืนเงินตลาดไทยพร้อม: GP 10% · ผู้ซื้อมี 1,000 · กระเป๋า fee แพลตฟอร์มตั้งต้น 1,000 (กันเงินไม่พอโดยไม่ตั้งใจ)
 *
 * สมการบัญชี (assertBooks): เงินทุกกระเป๋า (ผู้ใช้ + แพลตฟอร์ม) − หนี้คงค้างที่แพลตฟอร์มออกเงินแทน − รายจ่ายค้างจ่าย
 *   + เงินที่ระบบพักไว้ของออเดอร์ที่ยังไม่ปล่อย = เงินตั้งต้น  (ไม่มีเงินงอก/หาย)
 */
trait BuildsFreshMarketRefundWorld
{
    protected FreshMarketService $market;

    protected FreshMarketRefundService $refunds;

    protected User $buyer;

    protected User $sellerUser;

    protected User $admin;

    protected FreshMarketSeller $seller;

    protected float $initialMoney = 0.0;

    protected function setUpFreshMarketRefundWorld(bool $cashback = false): void
    {
        Cache::flush();
        FreshMarketSetting::clearCache();

        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => true,
            'rider_enabled' => false,
            'cashback_enabled' => $cashback,
            'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();

        Setting::set('pricing.fresh_market_gp_rate', '10', 'float', 'pricing');
        Setting::set('pricing.gp_free', '0', 'boolean', 'pricing');
        Setting::set(GpSplitService::KEY_ENABLED, '0', 'boolean', 'gp_split'); // ปิดการแบ่ง GP เป็นค่าเริ่มต้น ให้ยอดกระเป๋า fee ตรวจง่าย
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        Setting::set('fresh_market.referral_fee_amount', '0', 'float', 'fresh_market');

        $this->buyer = User::factory()->create(['name' => 'ผู้ซื้อทดสอบ']);
        $this->sellerUser = User::factory()->create(['name' => 'ผู้ขายทดสอบ']);
        $this->admin = User::factory()->create(['name' => 'แอดมินทดสอบ', 'role' => 'admin']);

        Wallet::create(['user_id' => $this->buyer->id, 'balance' => 1000, 'currency' => 'THB', 'status' => 'active']);
        Wallet::create(['user_id' => $this->sellerUser->id, 'type' => Wallet::TYPE_MARKET, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        PlatformWallet::getFeeWallet()->update(['balance' => 1000]);

        $this->seller = FreshMarketSeller::create([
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

        // ร้านพ้นเดือนฟรีค่า GP แล้ว
        $this->seller->forceFill([NewShopGpFree::COLUMN => now()->subDay()])->saveQuietly();

        $this->market = new FreshMarketService;
        $this->refunds = app(FreshMarketRefundService::class);
        $this->initialMoney = $this->totalMoney();
    }

    protected function makeListing(float $price, array $overrides = []): FreshMarketListing
    {
        return FreshMarketListing::create(array_merge([
            'seller_id' => $this->seller->id,
            'title' => 'สินค้า '.Str::random(4),
            'price' => $price,
            'unit' => 'ชิ้น',
            'quantity_available' => 100,
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'status' => 'active',
            'is_available' => true,
            'created_via' => 'web',
        ], $overrides))->fresh();
    }

    /**
     * @param  array<int, array{0: FreshMarketListing, 1: int}>  $lines
     */
    protected function placeOrder(array $lines, string $payment = 'wallet', ?User $buyer = null): FreshMarketOrder
    {
        // ระบบไม่รับ COD ใหม่แล้ว — จำลองออเดอร์ COD ที่ค้างจากก่อน 2026-12-17
        $service = $payment !== 'cod' ? $this->market : new class extends FreshMarketService
        {
            public function resolvePaymentMethod(?string $requested, ?string $preferredDefault = null, ?string $cashProblem = null): string
            {
                return $requested === 'cod' ? 'cod' : parent::resolvePaymentMethod($requested, $preferredDefault);
            }
        };

        $order = $service->createOrderFromItems($buyer ?? $this->buyer, (int) $this->seller->id, array_map(fn ($l) => [
            'listing_id' => $l[0]->id,
            'quantity' => $l[1],
        ], $lines), ['delivery_type' => 'pickup', 'payment_method' => $payment])->fresh(['items']);

        // รับเองที่ร้านไม่มี GP ตามกติกาใหม่ (2026-12-19) — ใส่ GP 10% แบบออเดอร์เก่าเพื่อตรวจเส้นทางเงิน GP
        $gp = 0.0;
        $cashback = 0.0;
        foreach ($order->items as $item) {
            $fee = round((float) $item->line_total * 0.10, 2);
            $gp = round($gp + $fee, 2);
            $item->forceFill(['gp_rate' => 10, 'platform_fee' => $fee, 'cashback_amount' => $this->cashbackFor($item, $fee)])->save();
            $cashback = round($cashback + (float) $item->cashback_amount, 2);
        }
        $order->forceFill(['gp_rate' => 10, 'platform_fee' => $gp, 'cashback_amount' => $cashback, 'seller_earning' => round((float) $order->total_amount - $gp, 2)])->save();

        return $order->fresh(['items']);
    }

    private function cashbackFor(FreshMarketOrderItem $item, float $fee): float
    {
        if (! FreshMarketSetting::query()->value('cashback_enabled')) {
            return 0.0;
        }
        $percent = (float) FreshMarketListing::whereKey($item->listing_id)->value('cashback_percentage');

        return round(min($fee, (float) $item->line_total * $percent / 100), 2);
    }

    /** ร้านรับ → พร้อม → ส่งมอบ (ของถึงมือผู้ซื้อ เงินยังพักอยู่) */
    protected function handOver(FreshMarketOrder $order): FreshMarketOrder
    {
        $this->market->applyAction($order, 'accept', 'seller', $this->sellerUser);
        $this->market->applyAction($order->fresh(), 'ready', 'seller', $this->sellerUser);
        $this->market->applyAction($order->fresh(), 'handover', 'seller', $this->sellerUser);

        return $order->fresh(['items']);
    }

    protected function complete(FreshMarketOrder $order): FreshMarketOrder
    {
        return $this->market->completeOrder($order->fresh(), 'buyer', $this->buyer)->fresh(['items']);
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $lines  [[item_id, qty], ...]
     */
    protected function refundLines(FreshMarketOrder $order, array $lines, array $extra = [], string $role = 'admin', ?User $actor = null): OrderRefund
    {
        return $this->refunds->refund($order->fresh(), array_merge([
            'lines' => array_map(fn ($l) => ['item_id' => $l[0], 'quantity' => $l[1]], $lines),
            'reason' => 'สินค้าเสียหาย',
            'idempotency_key' => 'test-'.Str::random(10),
        ], $extra), $role, $actor ?? ($role === 'seller' ? $this->sellerUser : $this->admin));
    }

    protected function itemId(FreshMarketOrder $order, int $index): int
    {
        return (int) $order->items->values()[$index]->id;
    }

    protected function balanceOf(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)
            ->where('type', $user->is($this->sellerUser) ? Wallet::TYPE_MARKET : Wallet::TYPE_PERSONAL)->value('balance'), 2);
    }

    protected function fee(): float
    {
        return round((float) PlatformWallet::getFeeWallet()->fresh()->balance, 2);
    }

    protected function totalMoney(): float
    {
        return round((float) Wallet::sum('balance') + (float) PlatformWallet::sum('balance'), 2);
    }

    /**
     * สมการบัญชี: ไม่มีเงินงอก/หาย
     *
     * @param  float  $pot  เงินที่ระบบยังพักไว้ (ออเดอร์ที่ยังไม่ปล่อย)
     */
    protected function assertBooks(float $pot = 0.0, string $message = ''): void
    {
        $debts = round((float) WalletDebt::where('status', WalletDebt::STATUS_ACTIVE)
            ->where('source_type', '<>', FreshMarketService::DEBT_SOURCE_GP)
            ->sum('remaining_amount'), 2);
        $unfunded = round((float) PlatformTransaction::where('status', 'pending')->where('sub_type', 'like', '%_unfunded')->sum('amount'), 2);

        $this->assertEqualsWithDelta(
            $this->initialMoney,
            round($this->totalMoney() - $debts - $unfunded + $pot, 2),
            0.001,
            'บัญชีต้องสมดุล (เงินตั้งต้น = กระเป๋าทั้งหมด − หนี้ที่แพลตฟอร์มออกแทน − ค้างจ่าย + เงินพัก) '.$message
        );
    }
}
