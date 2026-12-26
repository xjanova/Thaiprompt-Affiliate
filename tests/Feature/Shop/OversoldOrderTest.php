<?php

namespace Tests\Feature\Shop;

use App\Models\Notification as InboxNotification;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\TpixPay\TpixPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 📦 (2026-12-22) ของชิ้นสุดท้ายถูกซื้อตัดหน้า → ออเดอร์ที่ยังไม่จ่ายออกบิลใหม่ไม่ได้ และจ่ายเข้ามาแล้วต้องบอกร้าน
 */
class OversoldOrderTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(0);
        $this->admin = User::factory()->create(['role' => 'admin']);
        [$this->seller, $store] = $this->makeSellerWithStore();
        $this->product = $this->makeProduct($this->seller, $store, ['name' => 'ของชิ้นสุดท้าย', 'stock_quantity' => 1]);
    }

    private function order(?User $buyer = null, int $qty = 1): Order
    {
        return $this->makeOrder($buyer ?? $this->makeBuyer(0), [['product' => $this->product, 'qty' => $qty]]);
    }

    private function stockNotices(User $user): int
    {
        return InboxNotification::where('user_id', $user->id)->where('data->event', 'stock_short')->count();
    }

    public function test_seller_and_admin_are_told_when_a_paid_order_cannot_be_filled(): void
    {
        $payments = app(PaymentService::class);
        // QR สองใบเปิดไว้ก่อน แล้วจ่ายทั้งคู่
        [$first, $second] = [$this->order(), $this->order()];
        $bills = [$payments->createOrderPayment($first, 'promptpay'), $payments->createOrderPayment($second, 'promptpay')];

        $payments->completePayment($bills[0]);
        $this->assertSame(0, $this->stockNotices($this->seller), 'ของพอ = ไม่ต้องเตือน');

        $payments->completePayment($bills[1]);
        $this->assertSame('paid', $second->fresh()->status, 'รับเงินแล้วห้ามล้ม');
        $this->assertSame(1, $this->stockNotices($this->seller));
        $this->assertSame(1, $this->stockNotices($this->admin));

        // แจ้งเตือนรอบสองของผู้ให้บริการไม่เตือนซ้ำ
        $payments->completePayment($bills[1]->fresh());
        $this->assertSame(1, $this->stockNotices($this->seller));
    }

    public function test_no_new_bill_is_issued_once_the_goods_are_gone(): void
    {
        $buyer = $this->makeBuyer(1000);
        $order = $this->order($buyer);
        $this->product->update(['stock_quantity' => 0]);

        Sanctum::actingAs($buyer);
        foreach (['promptpay', 'wallet', 'tpix'] as $method) {
            $this->postJson('/api/v1/payment/order', ['order_id' => $order->id, 'payment_method' => $method])
                ->assertStatus(409)->assertJsonPath('code', 'OUT_OF_STOCK');
        }
        $this->assertSame('promptpay', $order->fresh()->payment_method);

        $this->actingAs($buyer)->get(route('checkout.payment', $order->id))
            ->assertRedirect(route('orders.show', $order->id))->assertSessionHas('error');
        $this->assertNull(app(TpixPaymentService::class)->openQuoteForOrder($order->fresh())['reference']);

        $this->assertSame(0, PaymentTransaction::count());
        $this->assertSame(1000.0, $this->walletBalance($buyer));
    }

    public function test_a_partly_stocked_order_says_how_many_are_left(): void
    {
        $this->assertNull($this->order()->paymentStockProblem());
        $this->assertStringContainsString('เหลือ 1 ชิ้น', (string) $this->order(null, 2)->paymentStockProblem());

        // ร้านไม่นับสต็อก = จ่ายได้เสมอ
        $this->product->update(['track_inventory' => false, 'stock_quantity' => 0]);
        $this->assertNull($this->order(null, 2)->paymentStockProblem());
    }

    public function test_a_qr_that_is_already_open_can_still_be_viewed(): void
    {
        $buyer = $this->makeBuyer(0);
        $order = $this->order($buyer);
        app(PaymentService::class)->createOrderPayment($order, 'promptpay');
        $this->product->update(['stock_quantity' => 0]);

        $this->actingAs($buyer)->get(route('checkout.payment', $order->id))->assertOk();
    }
}
