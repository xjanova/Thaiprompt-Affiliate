<?php

namespace Tests\Feature\Shop;

use App\Http\Controllers\Api\V1\SmsPaymentController;
use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\SmsPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🔒 (2026-12-22) ตัดบิลเติมเงิน/ร้านค้าได้เมื่อมีหลักฐานเท่านั้น และตัดได้ครั้งเดียว
 *
 *   1. ถามด้วยยอดเงินอย่างเดียว (/orders/match) ห้ามเติมเงินให้ใคร
 *   2. กดอนุมัติบิลที่หมดเวลาพร้อมกันสองเครื่อง ต้องเติมครั้งเดียว
 *   3. SMS ใบจริงที่มาช้ากว่าเวลาของบิลเติมเงินเล็กน้อยยังเติมให้ (เดิมพึ่งข้อ 1 กู้ให้)
 */
class SmsBillApprovalSafetyTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private SmsCheckerDevice $device;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        config([
            'smschecker.enabled' => true,
            'smschecker.unique_amount_expiry' => 1440,
            'smschecker.auto_confirm_matched' => true,
            'smschecker.orphan.match_window_minutes' => 60,
        ]);

        User::factory()->create(['role' => 'admin']);
        $this->device = SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-SAFE01', 'device_name' => 'มือถือรับเงินแพลตฟอร์ม', 'platform' => 'android', 'status' => 'active',
            'api_key' => SmsCheckerDevice::generateApiKey(), 'secret_key' => SmsCheckerDevice::generateSecretKey(),
        ]);
        $this->buyer = $this->makeBuyer(0);
    }

    private function topup(float $amount = 500): PaymentTransaction
    {
        return app(PaymentService::class)->createWalletTopup($this->buyer, $amount, 'promptpay')->fresh();
    }

    private function amountOf(PaymentTransaction $bill): UniquePaymentAmount
    {
        return UniquePaymentAmount::where('transaction_id', $bill->id)->where('transaction_type', 'wallet_topup')->firstOrFail();
    }

    private function app(string $method, string $path, array $data = [])
    {
        return $this->json($method, '/api/v1/sms-payment/'.$path, $data, ['X-Api-Key' => $this->device->api_key]);
    }

    /** @return array<string, mixed> */
    private function sms(float $amount): array
    {
        return app(SmsPaymentService::class)->processNotification([
            'bank' => 'KBANK', 'type' => 'credit', 'amount' => $amount, 'account_number' => 'xxx-x-x1234-x',
            'sender_or_receiver' => 'นาย ผู้ซื้อ ทดสอบ', 'reference_number' => '',
            'sms_timestamp' => now()->getTimestampMs(), 'nonce' => Str::random(16),
        ], $this->device, '127.0.0.1');
    }

    // =====================================================
    // 1) ถามด้วยยอดเงิน = ดูได้อย่างเดียว
    // =====================================================

    public function test_asking_by_amount_shows_the_topup_bill_but_never_credits_it(): void
    {
        $bill = $this->topup();

        $this->app('GET', 'orders/match?amount='.$bill->amount)
            ->assertOk()
            ->assertJsonPath('data.matched', true);

        $this->assertSame(0.0, $this->walletBalance($this->buyer), 'ไม่มี SMS = ไม่มีเงินเข้า');
        $this->assertSame('pending', $bill->fresh()->status);
        $this->assertSame('reserved', $this->amountOf($bill)->status);
        $this->assertSame(0, SmsPaymentNotification::count());

        // SMS ใบจริงตามมา → เติมให้ครั้งเดียว
        $this->assertTrue($this->sms((float) $bill->amount)['data']['matched']);
        $this->assertSame('completed', $bill->fresh()->status);
        $credited = $this->walletBalance($this->buyer);
        $this->assertGreaterThanOrEqual(500.0, $credited);

        $this->sms((float) $bill->amount);
        $this->assertSame($credited, $this->walletBalance($this->buyer));
    }

    public function test_asking_by_amount_does_not_reopen_a_closed_bill(): void
    {
        $bill = $this->topup();
        $bill->markAsFailed('หมดเวลา');

        $this->app('GET', 'orders/match?amount='.$bill->amount)->assertOk();

        $this->assertSame('failed', $bill->fresh()->status);
        $this->assertSame(0.0, $this->walletBalance($this->buyer));
    }

    // =====================================================
    // 2) SMS ใบจริงมาช้า
    // =====================================================

    public function test_real_sms_shortly_after_the_topup_expired_is_still_credited(): void
    {
        $bill = $this->topup();
        $bill->markAsFailed('หมดเวลา');
        $this->amountOf($bill)->update(['status' => 'expired', 'expires_at' => now()->subMinutes(20)]);

        $this->assertTrue($this->sms((float) $bill->amount)['data']['matched']);

        $this->assertSame('completed', $bill->fresh()->status);
        $this->assertGreaterThanOrEqual(500.0, $this->walletBalance($this->buyer));
    }

    public function test_sms_after_the_grace_period_or_after_a_rejection_is_not_credited(): void
    {
        $old = $this->topup(300);
        $old->markAsFailed('หมดเวลา');
        $this->amountOf($old)->update(['status' => 'expired', 'expires_at' => now()->subMinutes(90)]);
        $this->assertFalse($this->sms((float) $old->amount)['data']['matched']);

        // แอดมินกดปฏิเสธ = ยอดจองถูกปล่อยเป็น cancelled
        $rejected = $this->topup(700);
        $rejected->markAsFailed('แอดมินปฏิเสธ');
        $this->amountOf($rejected)->update(['status' => 'cancelled']);
        $this->assertFalse($this->sms((float) $rejected->amount)['data']['matched']);

        $this->assertSame(0.0, $this->walletBalance($this->buyer));
    }

    // =====================================================
    // 3) อนุมัติซ้ำ
    // =====================================================

    public function test_two_force_approvals_holding_old_copies_credit_once(): void
    {
        $bill = $this->topup();
        $this->amountOf($bill)->update(['status' => 'expired']);
        PaymentTransaction::whereKey($bill->id)->update(['status' => 'cancelled']);
        $first = PaymentTransaction::find($bill->id);
        $second = PaymentTransaction::find($bill->id);

        $approve = new \ReflectionMethod(SmsPaymentController::class, 'approveTransactionOnce');
        $controller = app(SmsPaymentController::class);

        $this->assertSame('approved', $approve->invoke($controller, $first, null, true));
        $credited = $this->walletBalance($this->buyer);
        $this->assertGreaterThanOrEqual(500.0, $credited, 'แอดมินอนุมัติบิลที่หมดเวลาได้เสมอ');

        $this->assertSame('already', $approve->invoke($controller, $second, null, true));
        $this->assertSame($credited, $this->walletBalance($this->buyer), 'คำขอที่สองห้ามเติมซ้ำ');
        $this->assertSame('completed', $bill->fresh()->status);
        $this->assertSame('used', $this->amountOf($bill)->status);
    }

    public function test_approve_button_works_on_an_expired_bill_and_is_repeatable(): void
    {
        $bill = $this->topup();
        PaymentTransaction::whereKey($bill->id)->update(['status' => 'cancelled']);

        $this->app('POST', 'orders/'.$bill->id.'/approve')->assertOk()->assertJsonPath('success', true);
        $credited = $this->walletBalance($this->buyer);
        $this->assertGreaterThanOrEqual(500.0, $credited);

        $this->app('POST', 'orders/'.$bill->id.'/approve')->assertOk();
        $this->app('POST', 'orders/bulk-approve', ['ids' => [$bill->id]]);
        $this->assertSame($credited, $this->walletBalance($this->buyer));
    }

    public function test_a_refunded_bill_cannot_be_force_approved(): void
    {
        $bill = $this->topup();
        PaymentTransaction::whereKey($bill->id)->update(['status' => 'refunded']);

        $this->app('POST', 'orders/'.$bill->id.'/approve')->assertStatus(422);

        $this->assertSame(0.0, $this->walletBalance($this->buyer));
        $this->assertSame('refunded', $bill->fresh()->status);
    }

    public function test_an_old_copy_cannot_turn_a_paid_bill_into_a_failed_one(): void
    {
        $bill = $this->topup();
        $oldCopy = PaymentTransaction::find($bill->id);
        app(PaymentService::class)->completePayment($bill);

        $this->assertFalse($oldCopy->markAsFailed('หมดเวลา'));

        $this->assertSame('completed', $bill->fresh()->status);
        $this->assertSame('completed', $oldCopy->status);
    }
}
