<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\ShoppingCart;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Services\Payment\OrderStripeService;
use App\Services\Payment\PaymentService;
use App\Services\SmsPaymentService;
use App\Support\Shop\PaymentMethod;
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
 * 💳 (2026-12-22) จ่ายบัตร/โอนธนาคารหน้าเว็บ ใช้กฎสั่งซื้อเดียวกับกระเป๋าเงิน/พร้อมเพย์
 *
 * เดิมมีโค้ดสร้างออเดอร์แยกอีกชุด: สั่งร้านที่ปิดอยู่ได้ หลายร้านรวมเป็นใบเดียวที่ไม่มีร้านเป็นเจ้าของ
 * และออเดอร์ที่ไม่จ่ายค้าง "รอชำระ" ตลอดไป
 */
class WebCardCheckoutTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(10);
        User::factory()->create(['role' => 'admin']);
    }

    private function product(float $price = 100, array $store = []): Product
    {
        [$seller, $vendor] = $this->makeSellerWithStore($store);

        return $this->makeProduct($seller, $vendor, ['price' => $price, 'stock_quantity' => 5]);
    }

    /** @param array<int, Product> $products */
    private function submit(User $buyer, array $products, string $method, array $extra = []): TestResponse
    {
        $address = ShippingAddress::where('user_id', $buyer->id)->first() ?? $this->makeAddress($buyer);
        foreach ($products as $product) {
            ShoppingCart::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);
        }

        return $this->actingAs($buyer)->post(route('checkout.process'), $extra + [
            'payment_method' => $method, 'shipping_address_id' => $address->id, 'delivery_method' => 'parcel',
        ]);
    }

    public function test_card_and_bank_carts_become_one_order_per_store_that_are_paid_separately(): void
    {
        foreach (['credit_card', 'bank_transfer'] as $method) {
            $buyer = $this->makeBuyer(0);
            [$a, $b] = [$this->product(100), $this->product(50)];

            $response = $this->submit($buyer, [$a, $b], $method);

            $orders = Order::where('user_id', $buyer->id)->orderBy('id')->get();
            $this->assertCount(2, $orders, $method);
            $response->assertRedirect(route('checkout.payment', $orders[0]->id));
            $this->assertEqualsCanonicalizing([$a->store_id, $b->store_id], $orders->pluck('store_id')->all(), 'ทุกใบต้องมีร้านเป็นเจ้าของ');
            $this->assertNotNull($orders[0]->checkout_group);
            $this->assertSame($orders[0]->checkout_group, $orders[1]->checkout_group);
            $this->assertSame([$method, $method], $orders->pluck('payment_method')->all());
            $this->assertSame(['pending', 'pending'], $orders->pluck('payment_status')->all());

            // หน้าชำระเงินใบแรกต้องบอกว่ายังมีอีกร้านที่ต้องจ่าย
            $this->get(route('checkout.payment', $orders[0]->id))->assertOk()
                ->assertSee('#'.$orders[1]->order_number)->assertSee(route('checkout.payment', $orders[1]->id));

            // แต่ละร้านกดรับออเดอร์ของตัวเองได้หลังจ่าย
            $bill = PaymentTransaction::where('order_id', $orders[0]->id)->latest('id')->firstOrFail();
            app(PaymentService::class)->completePayment($bill, (float) $orders[0]->total_amount);
            $this->assertSame('paid', $orders[0]->fresh()->payment_status);
            $this->assertSame('pending', $orders[1]->fresh()->payment_status, 'จ่ายใบหนึ่งไม่กระทบอีกใบ');
            Sanctum::actingAs($a->seller);
            $this->postJson('/api/v1/seller/orders/'.$orders[0]->id.'/action', ['action' => 'confirm'])->assertOk();
        }
    }

    public function test_card_cannot_order_from_a_closed_store(): void
    {
        $buyer = $this->makeBuyer(0);
        $product = $this->product(100, ['accepting_orders' => false]);

        $this->submit($buyer, [$product], 'credit_card')->assertRedirect(route('checkout.index'))->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, ShoppingCart::where('user_id', $buyer->id)->count(), 'ของยังอยู่ในตะกร้า');
    }

    public function test_card_amount_below_the_minimum_is_refused_before_an_order_exists(): void
    {
        $buyer = $this->makeBuyer(0);
        $products = [$this->product(100), $this->product(OrderStripeService::MIN_ORDER_BAHT - 10)];

        $this->submit($buyer, $products, 'credit_card')->assertRedirect(route('checkout.index'))->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        // โอนธนาคารไม่มีขั้นต่ำ
        ShoppingCart::where('user_id', $buyer->id)->delete();
        $this->submit($buyer, $products, 'bank_transfer');
        $this->assertSame(2, Order::count());
    }

    public function test_web_only_methods_stay_out_of_the_app_checkout_and_unknown_methods_are_refused(): void
    {
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);
        $product = $this->product();
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        foreach (PaymentMethod::WEB_CHECKOUT_VALUES as $method) {
            $status = $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => $method])->status();
            $this->assertSame(422, $status, $method);
        }

        $this->submit($buyer, [$product], 'paypal')->assertRedirect()->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());
    }

    public function test_an_order_never_paid_is_cancelled_after_24_hours(): void
    {
        $buyer = $this->makeBuyer(0);
        $this->submit($buyer, [$this->product()], 'credit_card');
        $order = Order::firstOrFail();

        $this->travel(23)->hours();
        app(SmsPaymentService::class)->cleanup();
        $this->assertSame('pending', $order->fresh()->status);

        $this->travel(2)->hours();
        $stats = app(SmsPaymentService::class)->cleanup();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('failed', $order->payment_status);
        $this->assertStringContainsString('24 ชั่วโมง', (string) $order->cancellation_reason);
        $this->assertSame(1, $stats['cancelled_orders']);
        $this->assertFalse($order->canRetryPayment());
    }

    public function test_cleanup_leaves_orders_that_may_still_be_paid(): void
    {
        $buyer = $this->makeBuyer(0);
        $payments = app(PaymentService::class);
        $make = fn (string $method, array $extra = []) => $this->makeOrder($buyer, [['product' => $this->product(), 'qty' => 1]], ['payment_method' => $method] + $extra);

        // โอนธนาคารที่ได้เลขบัญชีไปแล้ว (ไม่ได้ใช้ยอดทศนิยมจับคู่ SMS): อาจโอนแล้วรอแอดมินตรวจ
        $transferred = $make('bank_transfer');
        $payments->createOrderPayment($transferred, 'bank_transfer')->update(['status' => 'processing', 'expired_at' => now()->addMinutes(30)]);
        UniquePaymentAmount::query()->delete();
        // จ่ายปลายทางเก่า / จ่ายแล้ว
        $cod = $make('cod');
        $paid = $make('credit_card', ['status' => 'paid', 'payment_status' => 'paid', 'paid_at' => now()]);
        $this->travel(30)->hours();
        // เพิ่งกดจ่ายใหม่ บิลยังจ่ายได้
        $retrying = $make('credit_card');
        $retrying->forceFill(['created_at' => now()->subHours(30)])->save();
        $payments->createOrderPayment($retrying, 'credit_card');

        app(SmsPaymentService::class)->cleanup();

        foreach ([$transferred, $cod, $retrying] as $order) {
            $this->assertSame('pending', $order->fresh()->status, (string) $order->payment_method);
        }
        $this->assertSame('paid', $paid->fresh()->status);
    }
}
