<?php

namespace Tests\Feature\Shop;

use App\Models\CashbackSetting;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletDebt;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🔐 (2026-12-22) ลูกค้าใส่ PIN ผิดจนกระเป๋าล็อกชั่วคราว → ยกเลิกออเดอร์และรับเงินคืนได้ตามปกติ
 *
 * เดิมนับเป็นกระเป๋าใช้ไม่ได้ ร้านกดยกเลิกไม่ผ่าน ออเดอร์ค้างจนกว่าจะปลดล็อก · กระเป๋าที่ถูกระงับจริงยังคืนอัตโนมัติไม่ได้
 */
class RefundToLockedWalletTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(0);
        $this->buyer = $this->makeBuyer(1000);
        $this->buyer->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
    }

    private function cancelShopOrder(): TestResponse
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 200]);
        $address = $this->makeAddress($this->buyer);
        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet'])->assertCreated();
        $order = Order::latest('id')->firstOrFail();
        $this->lockWallet();

        Sanctum::actingAs($seller);

        return $this->postJson('/api/v1/seller/orders/'.$order->id.'/action', ['action' => 'cancel', 'reason' => 'ของหมด']);
    }

    private function cancelFoodOrder(): TestResponse
    {
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อม', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 0, 'fee_mode' => 'percentage',
            'escrow_enabled' => true, 'cod_enabled' => false, 'rider_enabled' => false, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        $owner = $this->makeBuyer(0);
        $shop = FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => 'ร้านอาหาร', 'phone' => '0812345678', 'address' => 'ตลาด', 'latitude' => 13.75, 'longitude' => 100.5,
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $listing = FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => 'ข้าวผัด', 'price' => 100, 'unit' => 'จาน', 'quantity_available' => 5,
            'latitude' => 13.75, 'longitude' => 100.5, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/fresh-market/orders', [
            'items' => [['listing_id' => $listing->id, 'quantity' => 1]], 'delivery_type' => 'pickup', 'payment_method' => 'wallet',
        ])->assertSuccessful();
        $order = FreshMarketOrder::latest('id')->firstOrFail();
        $this->lockWallet();

        Sanctum::actingAs($owner);

        return $this->postJson('/api/v1/fresh-market/seller/orders/'.$order->id.'/action', ['action' => 'cancel', 'reason' => 'ของหมด']);
    }

    private function lockWallet(): void
    {
        $this->assertLessThan(1000.0, $this->walletBalance($this->buyer), 'ต้องถูกหักเงินไปแล้ว');
        $this->buyer->wallet()->firstOrFail()->lockTemporary(30);
    }

    public function test_shop_order_can_be_cancelled_and_refunded(): void
    {
        $this->cancelShopOrder()->assertOk();

        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
        $this->assertTrue($this->buyer->wallet()->firstOrFail()->isLocked(), 'รับเงินคืนได้แต่ยังใช้จ่ายไม่ได้');
    }

    /** Cash Back ของออเดอร์ที่คืนเงินต้องถูกหักกลับจากกระเป๋าใบเดียวกัน ไม่ใช่กลายเป็นหนี้ */
    public function test_cashback_is_taken_back_even_when_the_pin_is_locked(): void
    {
        CashbackSetting::create(['type' => 'global', 'value_type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $this->cancelShopOrder()->assertOk();

        $this->assertGreaterThan(0, (float) Order::latest('id')->value('cashback_amount'));
        $this->assertSame(1000.0, $this->walletBalance($this->buyer), 'กลับมาเท่าก่อนซื้อพอดี');
        $this->assertSame(0, WalletDebt::where('user_id', $this->buyer->id)->count());
        $this->assertTrue($this->buyer->wallet()->firstOrFail()->isLocked());
    }

    /** ล็อก PIN ยังกันการใช้จ่ายปกติเหมือนเดิม */
    public function test_a_pin_locked_wallet_still_cannot_pay(): void
    {
        $wallet = $this->buyer->wallet()->firstOrFail();
        $wallet->lockTemporary(30);

        $this->expectException(\Exception::class);
        app(WalletService::class)->deductForService($wallet, 10, 'จ่ายค่าบริการ', 'Test', 1);
    }

    public function test_food_order_can_be_cancelled_and_refunded(): void
    {
        $this->cancelFoodOrder()->assertOk();

        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
        $this->assertSame('cancelled', FreshMarketOrder::firstOrFail()->order_status);
    }

    public function test_a_suspended_wallet_still_needs_an_admin(): void
    {
        $this->assertFalse($this->buyer->wallet()->firstOrFail()->forceFill(['status' => 'suspended'])->canReceiveRefund());
        $this->assertFalse($this->buyer->wallet()->firstOrFail()->forceFill(['status' => 'locked'])->canReceiveRefund());
    }
}
