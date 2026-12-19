<?php

namespace Tests\Feature\Shop;

use App\Models\ProductCategory;
use App\Services\Payment\PaymentService;
use App\Services\Seller\SellerProductService;
use App\Services\Shop\SellerOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🛒 กติการ้านค้าที่เจ้าของตัดสิน 2026-12-19
 *
 * - ข้อ 7: PV ที่ร้านตั้งเองไม่เกิน 10% ของราคาสินค้า
 * - ข้อ 8: ออเดอร์ที่จ่ายผ่านพร้อมเพย์/บัตรแล้ว ขึ้น "รอยืนยัน" ให้ร้านกดรับก่อน เหมือนจ่ายด้วยกระเป๋า
 * - ข้อ 11: สินค้าแบบเติมกระเป๋า (หมวด wallet-topup) สั่งซื้อไม่ได้แล้ว
 */
class ShopRulesDecisionsTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        $this->setGpRate(10);
    }

    public function test_seller_pv_cap_is_ten_percent_of_the_price(): void
    {
        $this->assertSame(10.0, SellerProductService::maxSellerPv(100));
        $this->assertSame(12.34, SellerProductService::maxSellerPv(123.45));
        $this->assertSame(0.0, SellerProductService::maxSellerPv(0));

        $validate = fn ($pv, $price) => validator(['pv_value' => $pv], ['pv_value' => SellerProductService::sellerPvRules($price)]);

        $this->assertTrue($validate(10, 100)->passes());
        $this->assertTrue($validate(0, 100)->passes());
        $this->assertTrue($validate(null, 100)->passes());
        $this->assertTrue($validate(10.01, 100)->fails());
        $this->assertStringContainsString('10%', $validate(50, 100)->errors()->first('pv_value'));
    }

    public function test_promptpay_paid_order_waits_for_the_shop_to_confirm(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(0);
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['payment_method' => 'promptpay']);

        $payments = app(PaymentService::class);
        $payments->completePayment($payments->createOrderPayment($order, 'promptpay'));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->status);

        $shop = app(SellerOrderService::class);
        $this->assertContains('confirm', $shop->allowedActions($order, (int) $seller->id));
        $this->assertSame(1, $shop->summary($seller)['counts']['to_confirm']);
    }

    public function test_wallet_topup_products_cannot_be_bought_any_more(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $topupCategory = ProductCategory::create(['name' => 'เติมเงิน Wallet', 'slug' => 'wallet-topup', 'is_active' => true, 'sort_order' => 0]);

        $topup = $this->makeProduct($seller, $store, ['category_id' => $topupCategory->id, 'is_virtual' => true]);
        $normal = $this->makeProduct($seller, $store);

        $this->assertStringContainsString('เติมเงิน', (string) $topup->purchaseBlockReason());
        $this->assertNull($normal->purchaseBlockReason());
    }
}
