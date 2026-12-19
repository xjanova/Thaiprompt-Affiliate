<?php

namespace Tests\Feature\Shop;

use App\Models\FortuneTellingSetting;
use App\Services\Payment\OrderStripeService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 💳 (เจ้าของตัดสิน 2026-12-19 ข้อ 10) จ่ายด้วยบัตร: กดซ้ำใช้หน้าจ่าย Stripe เดิมถ้ายังไม่หมดอายุ กันตัดบัตรซ้ำ
 */
class StripeSessionReuseTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Cache::flush();

        $this->setGpRate(10);
    }

    private function stripe(): OrderStripeService
    {
        return new OrderStripeService((new FortuneTellingSetting)->forceFill([
            'stripe_secret_key' => 'sk_test_x',
            'stripe_webhook_secret' => 'whsec_x',
        ]));
    }

    /** @return array{0: \App\Models\Order, 1: \App\Models\PaymentTransaction} */
    private function cardOrderWithSession(string $sessionId): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $order = $this->makeOrder($this->makeBuyer(0), [['product' => $product, 'qty' => 1]], ['payment_method' => 'credit_card']);
        $tx = app(PaymentService::class)->createOrderPayment($order, 'credit_card', ['metadata' => ['stripe_session_id' => $sessionId]]);

        return [$order->fresh(), $tx];
    }

    public function test_open_session_with_the_same_amount_is_reused(): void
    {
        [$order, $tx] = $this->cardOrderWithSession('cs_old');
        $satang = (int) round(((float) $order->total_amount) * 100);

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_old' => Http::response([
                'id' => 'cs_old', 'status' => 'open', 'amount_total' => $satang,
                'expires_at' => time() + 1200, 'url' => 'https://checkout.stripe.com/c/pay/cs_old',
                'metadata' => ['order_id' => (string) $order->id],
            ]),
            '*' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_new']),
        ]);

        $res = $this->stripe()->createCheckoutSession($order, $tx);

        $this->assertTrue($res['success']);
        $this->assertSame('cs_old', $res['session_id']);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_old', $res['url']);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    public function test_open_session_with_another_amount_is_closed_before_a_new_one(): void
    {
        [$order, $tx] = $this->cardOrderWithSession('cs_old');

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_old/expire' => Http::response(['id' => 'cs_old', 'status' => 'expired']),
            'api.stripe.com/v1/checkout/sessions/cs_old' => Http::response([
                'id' => 'cs_old', 'status' => 'open', 'amount_total' => 1,
                'expires_at' => time() + 1200, 'url' => 'https://checkout.stripe.com/c/pay/cs_old',
                'metadata' => ['order_id' => (string) $order->id],
            ]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_new']),
        ]);

        $res = $this->stripe()->createCheckoutSession($order, $tx);

        $this->assertTrue($res['success']);
        $this->assertSame('cs_new', $res['session_id']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/cs_old/expire'));
        $this->assertSame('cs_new', $tx->fresh()->metadata['stripe_session_id']);
    }

    public function test_paid_session_sends_the_buyer_to_the_return_page_instead_of_paying_again(): void
    {
        [$order, $tx] = $this->cardOrderWithSession('cs_paid');

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_paid' => Http::response([
                'id' => 'cs_paid', 'status' => 'complete', 'payment_status' => 'paid',
                'metadata' => ['order_id' => (string) $order->id],
            ]),
            '*' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_new']),
        ]);

        $res = $this->stripe()->createCheckoutSession($order, $tx);

        $this->assertStringContainsString('/stripe/'.$order->id.'/return', $res['url']);
        $this->assertStringContainsString('session_id=cs_paid', $res['url']);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }
}
