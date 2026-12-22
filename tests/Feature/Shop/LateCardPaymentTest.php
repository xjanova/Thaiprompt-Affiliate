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
}
