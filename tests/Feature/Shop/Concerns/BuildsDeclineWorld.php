<?php

namespace Tests\Feature\Shop\Concerns;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Notification as InAppNotification;
use App\Models\Order;
use App\Models\Setting;
use App\Models\ShopOrderCase;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\FreshMarketService;
use App\Services\WalletService;

/**
 * ฉากทดสอบเรื่องร้านปฏิเสธ/ไม่กดรับออเดอร์ที่จ่ายแล้ว — ร้าน e-commerce + ร้านตลาดไทยพร้อม (ต้องใช้ MySQL)
 */
trait BuildsDeclineWorld
{
    use BuildsShopFixtures;

    protected function declineWorld(): void
    {
        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 0, 'fee_mode' => 'percentage',
            'escrow_enabled' => true, 'cod_enabled' => true, 'rider_enabled' => true, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        $this->setGpRate(0);
        Setting::set('pricing.fresh_market_gp_rate', '0', 'float', 'pricing');
        // CI โหลดแค่โครงตาราง → ตั้งวันเริ่มระบบเอง (migration ตั้งให้ตอน deploy)
        Setting::set('shop_cases.not_accepted_minutes', '60', 'integer', 'shop_cases');
        Setting::set('shop_cases.started_at', now()->subDay()->toIso8601String(), 'string', 'shop_cases');
    }

    /** ผ่าน KYC แล้ว (เข้าแผงร้านค้าบนเว็บ/สั่งตลาดไทยพร้อมได้) */
    protected function verified(User $user): User
    {
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        return $user->fresh();
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /**
     * @return array{0: User, 1: VendorStore}
     */
    protected function onlineShop(array $overrides = []): array
    {
        [$seller, $store] = $this->makeSellerWithStore($overrides);

        return [$this->verified($seller), $store];
    }

    /** ออเดอร์ร้าน e-commerce 200 บาท จ่ายด้วยกระเป๋าเงินแล้ว */
    protected function paidOrder(User $seller, VendorStore $store, ?User $buyer = null, array $overrides = []): Order
    {
        return $this->makeOrder($buyer ?? $this->makeBuyer(), [['product' => $this->makeProduct($seller, $store), 'qty' => 2]], array_merge([
            'store_id' => $store->id,
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
        ], $overrides));
    }

    protected function freshShop(array $overrides = []): FreshMarketSeller
    {
        $user = $this->verified(User::factory()->create());

        return FreshMarketSeller::create(array_merge([
            'user_id' => $user->id, 'shop_name' => 'ร้านป้าดา '.$user->id, 'phone' => '0812345678', 'address' => 'ตลาด', 'latitude' => 13.75, 'longitude' => 100.5,
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ], $overrides))->fresh();
    }

    /** ออเดอร์ตลาดไทยพร้อมนัดรับ 100 บาท จ่ายผ่านกระเป๋าเงินจริง (ผู้ซื้อเหลือ 400) */
    protected function freshOrder(FreshMarketSeller $shop, ?User $buyer = null): FreshMarketOrder
    {
        $buyer ??= $this->verified($this->makeBuyer(500));
        $listing = FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => 'ข้าวผัด', 'price' => 50, 'unit' => 'จาน', 'quantity_available' => 10,
            'latitude' => 13.75, 'longitude' => 100.5, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);

        $order = app(FreshMarketService::class)->createOrder($buyer, $listing->fresh(), ['quantity' => 2, 'delivery_type' => 'pickup', 'payment_method' => 'wallet']);
        $order = FreshMarketOrder::findOrFail($order->id);
        $this->assertSame('paid', $order->payment_status);

        return $order;
    }

    /** แถวเรื่องที่พร้อมให้แอดมินตัดสิน (ไม่ผ่านขั้นยกเลิกออเดอร์ — ใช้กับเทสต์ฝั่งแอดมิน/ร้าน) */
    protected function makeCase(VendorStore|FreshMarketSeller $shop, array $overrides = []): ShopOrderCase
    {
        $fresh = $shop instanceof FreshMarketSeller;
        $id = random_int(100000, 99999999);

        $case = new ShopOrderCase;
        $case->forceFill(array_merge([
            'source_type' => $fresh ? ShopOrderCase::SOURCE_FRESH : ShopOrderCase::SOURCE_ORDER,
            'source_id' => $id,
            'order_no' => 'T'.$id,
            'seller_user_id' => $shop->user_id,
            'vendor_store_id' => $fresh ? null : $shop->id,
            'fresh_market_seller_id' => $fresh ? $shop->id : null,
            'kind' => ShopOrderCase::KIND_DECLINED,
            'reason_code' => 'too_busy',
            'reason_given_at' => now(),
            'channel' => 'web',
            'was_paid' => true,
            'amount' => 200,
            'waited_minutes' => 12,
            'status' => ShopOrderCase::STATUS_OPEN,
            'opened_at' => now(),
        ], $overrides))->save();

        return $case->fresh();
    }

    protected function caseOf(Order|FreshMarketOrder $order): ShopOrderCase
    {
        return ShopOrderCase::where('source_type', $order instanceof Order ? ShopOrderCase::SOURCE_ORDER : ShopOrderCase::SOURCE_FRESH)
            ->where('source_id', $order->id)->sole();
    }

    protected function balanceOf(User $user): float
    {
        return round((float) app(WalletService::class)->getOrCreateWallet($user)->fresh()->balance, 2);
    }

    protected function lastNotice(User|int $user, string $type): ?InAppNotification
    {
        return InAppNotification::where('user_id', $user instanceof User ? $user->id : $user)->where('type', $type)->latest('id')->first();
    }

    protected function noticeCount(User|int $user, string $type): int
    {
        return InAppNotification::where('user_id', $user instanceof User ? $user->id : $user)->where('type', $type)->count();
    }
}
