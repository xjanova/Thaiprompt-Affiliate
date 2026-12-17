<?php

namespace Tests\Feature\AuditFixes;

use App\Http\Middleware\VerifyWebhookSignature;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * audit 2026-12-18: ช่องทางเติมเงินของแอป + webhook Stripe
 *
 * - POST /api/v1/wallet/topup เดิมรับ payment_method อะไรก็ได้ที่มี provider (wallet / nfc_card ฯลฯ)
 *   ทั้งที่หน้าเว็บรับเฉพาะช่องทางที่เปิดให้เติมเงิน
 * - webhook payment_intent.succeeded เดิมเชื่อ metadata.transaction_id อย่างเดียว ไม่เทียบเลข intent/ยอด/สกุลเงิน
 */
class TopupMethodAndStripeWebhookAuditFixesTest extends TestCase
{
    use RefreshDatabase;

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
            // ต้องมีพร้อมเพย์ ID ไม่งั้น PromptPayProvider คืน QR ว่าง
            'payment.promptpay.id' => '0812345678',
        ]);

        SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-AUDIT01',
            'device_name' => 'มือถือรับเงินเติมกระเป๋า',
            'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(),
            'platform' => 'android',
            'status' => 'active',
        ]);
    }

    private function gateway(string $code, array $attributes = []): PaymentGateway
    {
        return PaymentGateway::create(array_merge([
            'code' => $code,
            'name' => 'Gateway '.$code,
            'slug' => $code,
            'is_active' => true,
            'is_available' => true,
            'is_coming_soon' => false,
            'supports_deposit' => true,
        ], $attributes));
    }

    // ───────────────────────── 7. ช่องทางเติมเงินของแอป ─────────────────────────

    public function test_api_topup_refuses_wallet_and_other_methods_that_are_not_offered(): void
    {
        $user = User::factory()->create();
        Wallet::factory()->create(['user_id' => $user->id, 'balance' => 1000, 'status' => 'active']);
        Sanctum::actingAs($user);

        foreach (['wallet', 'nfc_card', 'cash_on_delivery'] as $method) {
            $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => $method])
                ->assertStatus(400)
                ->assertJsonPath('success', false);
        }

        $this->assertSame(0, PaymentTransaction::where('user_id', $user->id)->count(), 'ต้องไม่สร้างบิลเติมเงิน');
        $this->assertEquals(1000.0, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }

    public function test_api_topup_still_accepts_an_offered_method(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, PaymentTransaction::where('user_id', $user->id)->where('type', 'wallet_topup')->count());
    }

    public function test_api_topup_follows_the_same_gateway_list_as_the_web(): void
    {
        // แอดมินเปิดพร้อมเพย์ · ปิดรับเติมเงินทางโอนธนาคาร · และมีแถว wallet ที่ตั้งค่าเปิดเติมเงินไว้ผิด ๆ
        $this->gateway('promptpay');
        $this->gateway('bank_transfer', ['supports_deposit' => false]);
        $this->gateway('wallet');

        $codes = PaymentGateway::topupMethodCodes();
        $this->assertContains('promptpay', $codes);
        $this->assertNotContains('bank_transfer', $codes, 'ช่องทางที่ปิดรับฝากต้องไม่อยู่ในรายการ (ชุดเดียวกับหน้าเว็บ)');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        foreach (['bank_transfer', 'wallet'] as $method) {
            $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => $method])
                ->assertStatus(400)
                ->assertJsonPath('success', false);
        }
        $this->assertSame(0, PaymentTransaction::where('user_id', $user->id)->count());
    }

    public function test_topup_method_codes_fall_back_when_no_gateway_is_configured(): void
    {
        $this->assertSame(['promptpay', 'bank_transfer'], PaymentGateway::topupMethodCodes());
    }

    // ───────────────────────── 9. webhook Stripe ─────────────────────────

    /**
     * บิลเติมเงิน Stripe 500 บาทที่รอชำระ (intent pi_real_500)
     */
    private function stripeTopup(User $user): PaymentTransaction
    {
        Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0]);

        return PaymentTransaction::create([
            'transaction_id' => 'TOPUP-'.uniqid(),
            'user_id' => $user->id,
            'type' => 'wallet_topup',
            'payment_method' => 'stripe',
            'status' => 'pending',
            'amount' => 500,
            'currency' => 'THB',
            'gateway' => 'stripe',
            'gateway_transaction_id' => 'pi_real_500',
        ]);
    }

    private function stripeSucceeded(PaymentTransaction $tx, array $intent)
    {
        return $this->postJson('/api/webhook/stripe', [
            'id' => 'evt_'.uniqid(),
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => array_merge([
                'id' => 'pi_real_500',
                'amount_received' => 50000,
                'currency' => 'thb',
                'metadata' => ['transaction_id' => $tx->transaction_id],
            ], $intent)],
        ]);
    }

    public function test_stripe_success_event_that_does_not_match_the_bill_does_not_complete_it(): void
    {
        $this->withoutMiddleware(VerifyWebhookSignature::class);
        $user = User::factory()->create();
        $tx = $this->stripeTopup($user);

        $mismatches = [
            'ยอดน้อยกว่าบิล' => ['amount_received' => 100],
            'คนละสกุลเงิน' => ['currency' => 'jpy'],
            'intent ใบอื่น' => ['id' => 'pi_someone_else'],
            'ไม่มียอดที่รับจริง' => ['amount_received' => null],
        ];

        foreach ($mismatches as $label => $intent) {
            $this->stripeSucceeded($tx, $intent)->assertSuccessful();

            $this->assertSame('pending', $tx->fresh()->status, "{$label}: บิลต้องยังไม่ถูกปิด");
            $this->assertEquals(0.0, (float) Wallet::where('user_id', $user->id)->value('balance'), "{$label}: ต้องไม่เติมเงิน");
        }
    }

    public function test_stripe_success_event_that_matches_the_bill_completes_it_once(): void
    {
        $this->withoutMiddleware(VerifyWebhookSignature::class);
        $user = User::factory()->create();
        $tx = $this->stripeTopup($user);

        $this->stripeSucceeded($tx, [])->assertSuccessful();

        $this->assertSame('completed', $tx->fresh()->status);
        $this->assertEquals(500.0, (float) Wallet::where('user_id', $user->id)->value('balance'));

        // Stripe ส่ง event เดิมซ้ำ → ไม่เติมเงินรอบสอง
        $this->stripeSucceeded($tx, [])->assertSuccessful();
        $this->assertEquals(500.0, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }
}
