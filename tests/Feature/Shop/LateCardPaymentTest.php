<?php

namespace Tests\Feature\Shop;

use App\Jobs\CloseStripeCheckoutSessionJob;
use App\Models\FortuneTellingSetting;
use App\Models\Notification as InboxNotification;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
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
 * 💳 (2026-12-22) เงินบัตรเข้ามาหลังออเดอร์ถูกยกเลิก หรือจ่ายซ้ำ → คืนเข้ากระเป๋าลูกค้าครั้งเดียว และปิดหน้าจ่ายที่ค้างอยู่
 *
 * เดิมบันทึก log อย่างเดียว ลูกค้าถูกตัดบัตรโดยไม่มีของ และไม่มีใครรู้
 */
class LateCardPaymentTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Cache::flush();

        $this->setGpRate(10);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function stripe(): OrderStripeService
    {
        return new OrderStripeService((new FortuneTellingSetting)->forceFill([
            'stripe_secret_key' => 'sk_test_x',
            'stripe_webhook_secret' => 'whsec_x',
        ]));
    }

    /** @return array{0: Order, 1: PaymentTransaction, 2: User} */
    private function cardOrder(string $sessionId = 'cs_1'): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(0);
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['payment_method' => 'credit_card']);
        $bill = app(PaymentService::class)->createOrderPayment($order, 'credit_card', ['metadata' => ['stripe_session_id' => $sessionId]]);
        $bill->update(['gateway' => 'stripe', 'gateway_transaction_id' => $sessionId]);

        return [$order->fresh(), $bill->fresh(), $buyer];
    }

    /** @return array<string, mixed> ข้อมูล session ที่ Stripe ยืนยันว่าจ่ายแล้ว */
    private function paidSession(Order $order, PaymentTransaction $bill, string $intent = 'pi_1', string $id = 'cs_1'): array
    {
        return [
            'id' => $id, 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => $intent,
            'amount_total' => (int) round((float) $order->total_amount * 100),
            'metadata' => ['order_id' => (string) $order->id, 'transaction_id' => (string) $bill->id],
        ];
    }

    private function refundsOf(PaymentTransaction $bill): int
    {
        return WalletTransaction::where('reference_type', PaymentService::REF_UNUSABLE_PAYMENT)->where('reference_id', $bill->id)->count();
    }

    public function test_card_paid_after_cancel_is_credited_to_the_buyer_wallet_once(): void
    {
        [$order, $bill, $buyer] = $this->cardOrder();
        $order->cancel('เปลี่ยนใจ', null, 'buyer');

        $this->assertTrue($this->stripe()->completeOrderFromSession($this->paidSession($order, $bill)));

        $this->assertSame((float) $order->total_amount, $this->walletBalance($buyer));
        $this->assertSame('refunded', $bill->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->status, 'ออเดอร์ที่ยกเลิกแล้วห้ามเปิดกลับ');
        $this->assertTrue(InboxNotification::where('user_id', $buyer->id)->where('type', 'order_payment_refunded')->exists(), 'ต้องบอกลูกค้า');
        $this->assertTrue(InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->exists(), 'ต้องบอกแอดมิน');

        // Stripe แจ้งซ้ำ (webhook + หน้ากลับ + ตัวสำรอง) → ไม่คืนซ้ำ
        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill));
        app(PaymentService::class)->completePayment($bill->fresh(), (float) $order->total_amount);
        $this->assertSame((float) $order->total_amount, $this->walletBalance($buyer));
        $this->assertSame(1, $this->refundsOf($bill));
    }

    public function test_late_card_money_reaches_a_pin_locked_wallet(): void
    {
        [$order, $bill, $buyer] = $this->cardOrder();
        $order->cancel('เปลี่ยนใจ', null, 'buyer');
        $buyer->wallet()->update(['status' => 'locked']);

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill));

        $this->assertSame((float) $order->total_amount, $this->walletBalance($buyer));
        $this->assertSame('locked', $buyer->wallet()->value('status'), 'รับเงินได้แต่ยังถอนไม่ได้');
    }

    public function test_card_paid_on_an_order_already_paid_another_way_is_credited_back(): void
    {
        [$order, $cardBill, $buyer] = $this->cardOrder();
        $qr = app(PaymentService::class)->createOrderPayment($order, 'promptpay');
        app(PaymentService::class)->completePayment($qr);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $stock = (int) $order->items->first()->product->fresh()->stock_quantity;

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $cardBill));

        $this->assertSame((float) $order->total_amount, $this->walletBalance($buyer));
        $this->assertSame('refunded', $cardBill->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame($stock, (int) $order->items->first()->product->fresh()->stock_quantity, 'ห้ามตัดสต็อกซ้ำ');
    }

    public function test_repeated_webhook_after_a_timed_out_bill_was_paid_is_not_a_second_payment(): void
    {
        [$order, $bill, $buyer] = $this->cardOrder();
        // บิลถูกปิดเพราะหมดเวลา แต่ออเดอร์ยังรอจ่าย แล้วบัตรจ่ายสำเร็จ
        $bill->markAsFailed('หมดเวลา');

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('completed', $bill->fresh()->status);

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill));
        $this->assertSame(0.0, $this->walletBalance($buyer), 'เงินก้อนเดิมแจ้งซ้ำ ห้ามคืน');
    }

    public function test_unclear_money_is_left_for_the_admin_instead_of_paid_out(): void
    {
        // ข้อมูลเก่าก่อนแก้: ออเดอร์จ่ายด้วยบิลนี้เองแต่บิลค้าง failed → แจ้งซ้ำแล้วคืน = จ่ายเงินเปล่า
        [$order, $bill, $buyer] = $this->cardOrder();
        Order::withoutEvents(fn () => $order->update(['payment_status' => 'paid', 'status' => 'paid', 'paid_at' => now()]));
        PaymentTransaction::whereKey($bill->id)->update(['status' => 'failed']);

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill));

        $this->assertSame(0.0, $this->walletBalance($buyer));
        $this->assertTrue(InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->exists());
        $this->assertFalse(InboxNotification::where('user_id', $buyer->id)->where('type', 'order_payment_refunded')->exists());
    }

    public function test_late_transfer_without_provider_proof_only_alerts_the_admin(): void
    {
        [$order, , $buyer] = $this->cardOrder();
        $qr = app(PaymentService::class)->createOrderPayment($order, 'promptpay');
        $order->fresh()->cancel('เปลี่ยนใจ', null, 'buyer');
        PaymentTransaction::whereKey($qr->id)->update(['status' => 'pending']);

        app(PaymentService::class)->completePayment($qr->fresh());

        $this->assertSame(0.0, $this->walletBalance($buyer));
        $this->assertTrue(InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->exists());
    }

    public function test_second_charge_on_the_same_bill_is_reported(): void
    {
        [$order, $bill] = $this->cardOrder();
        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill, 'pi_1'));
        $this->assertFalse(InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->exists());

        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill, 'pi_2', 'cs_2'));

        $this->assertTrue(InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->exists());
    }

    public function test_cancelling_the_order_closes_the_open_card_page(): void
    {
        [$order, $bill] = $this->cardOrder('cs_open');

        $order->cancel('เปลี่ยนใจ', null, 'buyer');

        $this->assertSame('cancelled', $bill->fresh()->status);
        Queue::assertPushed(CloseStripeCheckoutSessionJob::class, fn ($job) => $job->sessionId === 'cs_open');

        Http::fake(['*' => Http::response(['id' => 'cs_open', 'status' => 'expired'])]);
        (new CloseStripeCheckoutSessionJob('cs_open'))->handle($this->stripe());
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/cs_open/expire'));
    }

    public function test_backup_poll_finds_card_money_of_a_cancelled_order_and_stops_asking_expired_pages(): void
    {
        [$paidOrder, $paidBill, $buyer] = $this->cardOrder('cs_paid');
        [$deadOrder, $deadBill] = $this->cardOrder('cs_dead');
        $paidOrder->cancel('เปลี่ยนใจ', null, 'buyer');
        $deadOrder->cancel('เปลี่ยนใจ', null, 'buyer');

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_paid' => Http::response($this->paidSession($paidOrder, $paidBill, 'pi_1', 'cs_paid')),
            'api.stripe.com/v1/checkout/sessions/cs_dead' => Http::response(['id' => 'cs_dead', 'status' => 'expired', 'payment_status' => 'unpaid', 'metadata' => ['order_id' => (string) $deadOrder->id, 'transaction_id' => (string) $deadBill->id]]),
        ]);

        $this->stripe()->pollPendingSessions();
        $this->stripe()->pollPendingSessions();

        $this->assertSame((float) $paidOrder->total_amount, $this->walletBalance($buyer));
        $this->assertSame(1, $this->refundsOf($paidBill));
        $this->assertTrue($deadBill->fresh()->metadata['stripe_session_expired']);
        $this->assertCount(2, Http::recorded(), 'ถามแต่ละหน้าจ่ายครั้งเดียว');
    }

    // =====================================================
    // หน้าจ่ายบัตรต้องปิดทุกทางที่บิลจบ
    // =====================================================

    private function closed(string $sessionId): int
    {
        return Queue::pushed(CloseStripeCheckoutSessionJob::class, fn ($job) => $job->sessionId === $sessionId)->count();
    }

    private function adminAlerts(): int
    {
        return InboxNotification::where('user_id', $this->admin->id)->where('type', 'order_payment_review')->count();
    }

    public function test_every_way_a_card_bill_ends_closes_its_page(): void
    {
        [, $timedOut] = $this->cardOrder('cs_timeout');
        $timedOut->markAsFailed('หมดเวลา');
        $this->assertSame(1, $this->closed('cs_timeout'), 'บิลหมดเวลา');

        [$byHand] = $this->cardOrder('cs_admin_paid');
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($this->admin)->post(route('admin.ecommerce.orders.payment-status.update', $byHand), [
            'payment_status' => 'paid', 'reason' => 'ตรวจสลิปแล้ว', 'payment_reference' => 'SLIP-1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $byHand->fresh()->payment_status);
        $this->assertSame(1, $this->closed('cs_admin_paid'), 'แอดมินเปลี่ยนเป็นชำระแล้ว');

        [$rejected, $rejectedBill] = $this->cardOrder('cs_reject');
        $this->actingAs($this->admin)->post(route('admin.smschecker.order-reject', $rejected), ['reason' => 'ไม่พบเงินเข้า']);
        $this->assertSame('cancelled', $rejected->fresh()->status);
        $this->assertSame('failed', $rejected->fresh()->payment_status);
        $this->assertSame('failed', $rejectedBill->fresh()->status);
        $this->assertGreaterThanOrEqual(1, $this->closed('cs_reject'), 'แอดมินปฏิเสธ');

        [, $confirmed] = $this->cardOrder('cs_confirmed');
        app(PaymentService::class)->completePayment($confirmed); // ไม่มียอดยืนยันจาก Stripe = คนกดเอง
        $this->assertSame(1, $this->closed('cs_confirmed'), 'แอดมินยืนยันบิลด้วยมือ');

        [$paid, $paidBill] = $this->cardOrder('cs_paid_ok');
        $this->stripe()->completeOrderFromSession($this->paidSession($paid, $paidBill, 'pi_ok', 'cs_paid_ok'));
        $this->assertSame(0, $this->closed('cs_paid_ok'), 'จ่ายผ่านหน้านั้นเองสำเร็จ ไม่ต้องสั่งปิด');
    }

    public function test_closing_a_page_retries_only_when_stripe_is_unreachable(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 503)->push(['error' => 'not open'], 400)->push(['error' => 'no such session'], 404)]);
        $job = new CloseStripeCheckoutSessionJob('cs_x');
        $this->assertGreaterThan(1, $job->tries);

        try {
            $job->handle($this->stripe());
            $this->fail('Stripe ขัดข้อง ต้องโยนให้คิวลองใหม่');
        } catch (\RuntimeException) {
            // ถูกต้อง
        }
        $job->handle($this->stripe());
        $job->handle($this->stripe());

        Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);
        $this->stripe()->expireSession('cs_x'); // เรียกจากหน้าเว็บ = ห้ามพัง
        $this->assertTrue(true);
    }

    // =====================================================
    // ออเดอร์ที่ปิดแล้วเปิดหน้าจ่ายไม่ได้
    // =====================================================

    public function test_a_cancelled_order_cannot_open_a_card_page(): void
    {
        [$order, $bill, $buyer] = $this->cardOrder();
        $order->cancel('เปลี่ยนใจ', null, 'buyer');
        Http::fake();

        $this->assertFalse($this->stripe()->createCheckoutSession($order->fresh(), $bill->fresh())['success']);
        Http::assertNothingSent();

        foreach (['checkout.payment', 'checkout.processing', 'checkout.stripe.cancel'] as $page) {
            $this->actingAs($buyer)->get(route($page, $order->id))->assertRedirect(route('orders.show', $order->id));
        }
        $this->actingAs($buyer)->post(route('checkout.payment.process', $order->id))->assertRedirect(route('orders.show', $order->id));
        $this->assertSame(1, PaymentTransaction::where('order_id', $order->id)->count(), 'ห้ามออกบิลใหม่ให้ออเดอร์ที่ยกเลิกแล้ว');
    }

    public function test_an_order_cancelled_while_the_page_is_being_created_gets_its_page_closed(): void
    {
        [$order, $bill] = $this->cardOrder('');
        Http::fake(function (Request $request) use ($order) {
            if (str_ends_with($request->url(), '/checkout/sessions')) {
                $order->fresh()->cancel('เปลี่ยนใจ', null, 'buyer'); // ลูกค้ายกเลิกจากอีกแท็บระหว่างรอ Stripe

                return Http::response(['id' => 'cs_race', 'url' => 'https://checkout.stripe.com/c/cs_race']);
            }

            return Http::response(['id' => 'cs_race', 'status' => 'expired']);
        });

        $this->assertFalse($this->stripe()->createCheckoutSession($order, $bill)['success']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/cs_race/expire'));
    }

    // =====================================================
    // เงินที่คืนเองไม่ได้: แจ้งแอดมินครั้งเดียว
    // =====================================================

    public function test_card_money_on_a_bill_confirmed_by_hand_is_reported_once(): void
    {
        [$order, $bill, $buyer] = $this->cardOrder('cs_hand');
        app(PaymentService::class)->completePayment($bill);
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::fake(['*' => Http::response($this->paidSession($order, $bill, 'pi_hand', 'cs_hand'))]);

        for ($i = 0; $i < 3; $i++) {
            $this->stripe()->pollPendingSessions();
        }
        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill, 'pi_hand', 'cs_hand'));

        $this->assertSame(1, $this->adminAlerts());
        $this->assertSame(0.0, $this->walletBalance($buyer), 'อาจเป็นเงินก้อนที่แอดมินเห็นแล้ว ห้ามคืนเอง');
    }

    public function test_money_that_cannot_be_credited_is_reported_once_however_often_it_is_found(): void
    {
        [$order, $bill] = $this->cardOrder('cs_old');
        Order::withoutEvents(fn () => $order->update(['payment_status' => 'paid', 'status' => 'paid', 'paid_at' => now()]));
        PaymentTransaction::whereKey($bill->id)->update(['status' => 'failed']);
        Http::fake(['*' => Http::response($this->paidSession($order, $bill, 'pi_old', 'cs_old'))]);

        for ($i = 0; $i < 3; $i++) {
            $this->stripe()->pollPendingSessions();
        }
        $this->stripe()->completeOrderFromSession($this->paidSession($order, $bill, 'pi_old', 'cs_old'));

        $this->assertSame(1, $this->adminAlerts());
    }

    public function test_poll_closes_a_page_still_open_for_a_cancelled_bill(): void
    {
        [$order, $bill] = $this->cardOrder('cs_left_open');
        $order->cancel('เปลี่ยนใจ', null, 'buyer');
        Http::fake(['*' => Http::response(['id' => 'cs_left_open', 'status' => 'open', 'payment_status' => 'unpaid', 'metadata' => ['order_id' => (string) $order->id, 'transaction_id' => (string) $bill->id]])]);

        $this->stripe()->pollPendingSessions();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/cs_left_open/expire'));
    }

    // =====================================================
    // หน้ากลับจากบัตรต้องพูดตามจริง
    // =====================================================

    public function test_return_page_says_what_really_happened_to_the_money(): void
    {
        FortuneTellingSetting::query()->delete();
        $this->app->bind(OrderStripeService::class, fn () => $this->stripe());
        [$order, $bill, $buyer] = $this->cardOrder('cs_back');
        $order->cancel('เปลี่ยนใจ', null, 'buyer');
        $url = route('checkout.stripe.return', ['orderId' => $order->id]).'?session_id=cs_back';

        $session = $this->paidSession($order, $bill, 'pi_back', 'cs_back');
        Http::fake(['*' => Http::sequence()->push(['status' => 'open', 'payment_status' => 'unpaid'] + $session)->push($session)]);

        $this->actingAs($buyer)->get($url)->assertRedirect(route('orders.show', $order->id));
        $this->assertStringNotContainsString('คืนเงินที่จ่ายด้วยบัตรเข้ากระเป๋าเงิน', (string) session('info'));

        $this->actingAs($buyer)->get($url)->assertRedirect(route('orders.show', $order->id));
        $this->assertStringContainsString('คืนเงินที่จ่ายด้วยบัตรเข้ากระเป๋าเงิน', (string) session('info'));
        $this->assertSame((float) $order->total_amount, $this->walletBalance($buyer));
    }
}
