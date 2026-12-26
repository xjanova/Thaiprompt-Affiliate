<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\PaymentBankAccount;
use App\Models\PaymentGateway;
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
use Database\Seeders\PaymentGatewaySeeder;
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

        // โอนธนาคารที่ไม่ได้ตั้งยอดขั้นต่ำไว้ = ไม่จำกัด
        ShoppingCart::where('user_id', $buyer->id)->delete();
        $this->submit($buyer, $products, 'bank_transfer');
        $this->assertSame(2, Order::count());
    }

    private function bankGateway(): void
    {
        $this->seed(PaymentGatewaySeeder::class);
        PaymentGateway::where('code', 'bank_transfer')->update(['is_active' => true]);
        PaymentBankAccount::create([
            'bank_code' => 'KBANK', 'bank_name' => 'ธนาคารกสิกรไทย', 'account_number' => '123-4-55514-6',
            'account_name' => 'บริษัท ทดสอบ จำกัด', 'is_active' => true, 'is_default' => true,
        ]);
    }

    /** ตะกร้าหลายร้านแยกเป็นหลายใบ → ร้านที่ยอดไม่ถึงขั้นต่ำของโอนธนาคารจะได้ออเดอร์ที่จ่ายไม่ได้ */
    public function test_bank_transfer_outside_the_configured_amounts_is_refused_before_an_order_exists(): void
    {
        $this->bankGateway();
        $limits = PaymentGateway::findByCode('bank_transfer')->limits;
        $buyer = $this->makeBuyer(0);

        foreach ([$limits['min_deposit'] / 2, $limits['max_deposit'] + 1] as $price) {
            ShoppingCart::where('user_id', $buyer->id)->delete();
            $this->submit($buyer, [$this->product(200), $this->product($price)], 'bank_transfer')
                ->assertRedirect(route('checkout.index'))->assertSessionHas('error', fn ($m) => str_contains($m, 'โอนเงินผ่านธนาคาร'));
            $this->assertSame(0, Order::count(), (string) $price);
        }

        ShoppingCart::where('user_id', $buyer->id)->delete();
        $this->submit($buyer, [$this->product($limits['min_deposit'])], 'bank_transfer');
        $this->assertSame(1, Order::count());
    }

    public function test_the_next_store_link_on_the_transfer_page_opens_a_page_that_can_be_paid(): void
    {
        $this->bankGateway();
        $buyer = $this->makeBuyer(0);
        $first = $this->submit($buyer, [$this->product(200), $this->product(300)], 'bank_transfer');
        [$a, $b] = Order::orderBy('id')->get()->all();
        $this->get($first->headers->get('Location'))->assertOk();
        $this->post(route('checkout.payment.process', $a->id))->assertRedirect(route('checkout.processing', $a->id));

        $this->get(route('checkout.processing', $a->id))->assertOk()
            ->assertSee(route('checkout.payment', $b->id), false)->assertDontSee(route('checkout.processing', $b->id), false);
        $this->get(route('checkout.payment', $b->id))->assertOk();
        $this->post(route('checkout.payment.process', $b->id))->assertRedirect(route('checkout.processing', $b->id));
    }

    /** ย้อนกลับไปหน้าเดิมแล้วกดสั่งด้วยวิธีชำระอื่น = ออเดอร์เดิม ต้องไม่บอกว่าจ่ายแล้ว */
    public function test_submitting_the_same_form_again_with_another_method_tells_the_truth(): void
    {
        $buyer = $this->makeBuyer(5000);
        $product = $this->product(200);
        $this->submit($buyer, [$product], 'credit_card', ['idempotency_key' => 'form-1'])->assertSessionHas('success');
        $order = Order::firstOrFail();

        foreach (['wallet', 'promptpay'] as $method) {
            $this->submit($buyer, [], $method, ['idempotency_key' => 'form-1'])
                ->assertRedirect(route('orders.show', $order->id))
                ->assertSessionHas('info', fn ($m) => str_contains($m, 'บัตรเครดิต') && str_contains($m, 'ชำระต่อได้'));
        }
        $this->assertSame(1, Order::count());
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame(5000.0, $this->walletBalance($buyer));
        $this->get(route('orders.show', $order->id))->assertOk()->assertSee(route('orders.retry-payment', $order->id));

        $order->forceFill(['payment_status' => 'paid', 'status' => 'paid', 'paid_at' => now()])->save();
        $this->submit($buyer, [], 'wallet', ['idempotency_key' => 'form-1'])->assertSessionHas('info', fn ($m) => str_contains($m, 'ไปแล้ว'));
        // วิธีเดิม = ไปหน้าชำระเงินตามปกติ
        $this->submit($buyer, [], 'credit_card', ['idempotency_key' => 'form-1'])->assertRedirect(route('checkout.payment', $order->id));
    }

    /** ตะกร้าหลายร้าน = หลายใบ: กดสั่งซ้ำต้องบอกสถานะของทั้งชุด ไม่ใช่แค่ใบแรก */
    public function test_repeating_a_multi_store_checkout_describes_every_order(): void
    {
        $this->bankGateway();
        $buyer = $this->makeBuyer(0);
        $again = fn (string $method) => $this->submit($buyer, [], $method, ['idempotency_key' => 'form-2']);
        $this->submit($buyer, [$this->product(200), $this->product(300)], 'bank_transfer', ['idempotency_key' => 'form-2']);
        [$a, $b] = Order::orderBy('id')->get()->all();

        // ใบแรกจ่ายแล้ว ใบสองยังค้าง → พาไปใบที่ยังจ่ายได้
        $a->forceFill(['payment_status' => 'paid', 'status' => 'paid', 'paid_at' => now()])->save();
        $again('bank_transfer')->assertRedirect(route('checkout.payment', $b->id));

        // ใบแรกถูกยกเลิก ใบสองยังค้าง
        $a->forceFill(['payment_status' => 'refunded', 'status' => 'cancelled'])->save();
        foreach (['bank_transfer', 'wallet'] as $method) {
            $again($method)->assertRedirect(route('orders.show', $b->id))->assertSessionHas('info', fn ($m) => str_contains($m, 'ชำระต่อได้'));
        }

        // ใบแรกถูกยกเลิก ใบสองจ่ายแล้ว → ไม่เหมารวมว่าจ่ายแล้วหรือปิดแล้ว
        $b->forceFill(['payment_status' => 'paid', 'status' => 'paid', 'paid_at' => now()])->save();
        foreach (['bank_transfer', 'wallet'] as $method) {
            $again($method)->assertRedirect(route('orders.index'))->assertSessionHas('info', fn ($m) => str_contains($m, 'ไม่ได้สั่งซ้ำ'));
        }

        $b->forceFill(['payment_status' => 'failed', 'status' => 'cancelled'])->save();
        $again('bank_transfer')->assertRedirect(route('orders.show', $a->id))->assertSessionHas('info', fn ($m) => str_contains($m, 'ปิดไปแล้ว'));
        $this->assertSame(2, Order::count());
    }

    public function test_repeating_a_wallet_checkout_after_a_refund_does_not_say_it_was_paid(): void
    {
        $buyer = $this->makeBuyer(1000);
        $this->submit($buyer, [$this->product(200)], 'wallet', ['idempotency_key' => 'form-3']);
        $order = Order::firstOrFail();
        $this->assertSame('paid', $order->payment_status);
        $this->submit($buyer, [], 'wallet', ['idempotency_key' => 'form-3'])->assertRedirect(route('checkout.success', $order->id));

        $order->forceFill(['payment_status' => 'refunded', 'status' => 'cancelled'])->save();
        $this->submit($buyer, [], 'wallet', ['idempotency_key' => 'form-3'])
            ->assertRedirect(route('orders.show', $order->id))
            ->assertSessionMissing('success')
            ->assertSessionHas('info', fn ($m) => str_contains($m, 'ปิดไปแล้ว'));
        $this->get(route('checkout.success', $order->id))->assertRedirect(route('orders.show', $order->id));
    }

    private function promptPayGateway(): void
    {
        $this->seed(PaymentGatewaySeeder::class);
        PaymentGateway::findByCode('promptpay')->forceFill([
            'is_active' => true, 'credentials' => ['promptpay_id' => '0812345678', 'promptpay_name' => 'บริษัท ทดสอบ จำกัด'],
        ])->save();
        PaymentBankAccount::create([
            'bank_code' => 'KBANK', 'bank_name' => 'ธนาคารกสิกรไทย', 'account_number' => '123-4-55514-6', 'account_name' => 'บริษัท ทดสอบ จำกัด',
            'promptpay_id' => '0812345678', 'promptpay_type' => 'phone', 'is_active' => true, 'is_default' => true,
        ]);
    }

    /** ตั้งเพดานของช่องทาง (อ่านค่าใหม่ทุกคำขอ — ตัวให้บริการชำระเงินจำค่าไว้ในอินสแตนซ์) */
    private function setMaximum(string $gateway, float $max): void
    {
        $row = PaymentGateway::findByCode($gateway);
        $row->forceFill(['limits' => ['max_deposit' => $max] + $row->limits])->save();
        $this->app->forgetInstance(PaymentService::class);
    }

    /** พอดีเพดาน = จ่ายได้ (เศษสตางค์ที่ระบบเติมเพื่อจับคู่ SMS ต้องไม่ทำให้บิลเกินเพดาน) · เกินบาทเดียว = บอกก่อนมีออเดอร์ */
    public function test_the_maximum_of_promptpay_and_transfer_is_exact(): void
    {
        $this->bankGateway();
        $this->promptPayGateway();
        $buyer = $this->makeBuyer(0);
        $product = $this->product(500);

        foreach (['promptpay' => 'พร้อมเพย์', 'bank_transfer' => 'โอนเงินผ่านธนาคาร'] as $method => $label) {
            $this->submit($buyer, [$product], $method);
            $total = (float) Order::latest('id')->firstOrFail()->total_amount;

            $count = Order::count();
            $this->setMaximum($method, $total - 1);
            $this->submit($buyer, [$product], $method)->assertRedirect(route('checkout.index'))
                ->assertSessionHas('error', fn ($m) => str_contains($m, $label) && str_contains($m, 'เกินยอดสูงสุด'));
            $this->assertSame($count, Order::count(), $method);

            $this->setMaximum($method, $total);
            ShoppingCart::where('user_id', $buyer->id)->delete();
            $this->submit($buyer, [$product], $method);
            $order = Order::latest('id')->firstOrFail();
            $this->assertSame($count + 1, Order::count(), $method);
            if ($method === 'bank_transfer') {
                $this->get(route('checkout.payment', $order->id))->assertOk();
                $this->post(route('checkout.payment.process', $order->id))->assertRedirect(route('checkout.processing', $order->id));
            }
            $bill = PaymentTransaction::where('order_id', $order->id)->latest('id')->firstOrFail();
            $this->assertSame('processing', $bill->status, $method);
            $this->assertGreaterThan($total, (float) $bill->amount, 'บิลมีเศษสตางค์จริง');
        }
    }

    public function test_a_bill_that_cannot_be_issued_shows_the_reason_instead_of_a_qr(): void
    {
        $this->promptPayGateway();
        $buyer = $this->makeBuyer(0);
        $this->submit($buyer, [$this->product(500)], 'promptpay');
        $order = Order::firstOrFail();
        PaymentTransaction::query()->update(['status' => 'failed']);
        $this->setMaximum('promptpay', 100);

        $this->get(route('checkout.processing', $order->id))
            ->assertRedirect(route('orders.show', $order->id))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'จำนวนเงินสูงสุด'));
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
