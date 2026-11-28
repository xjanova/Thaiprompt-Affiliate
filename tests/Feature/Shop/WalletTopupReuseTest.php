<?php

namespace Tests\Feature\Shop;

use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * 🔁 เติมเงินจากแอป (POST /api/v1/wallet/topup) — กดซ้ำหลังเน็ตหลุดต้องได้ QR เดิม (B7) · ใช้ MySQL
 *
 * เดิมทุกคำขอสร้างบิลใหม่ (ยอดเศษสตางค์คนละตัว) → บิลค้างซ้อนกัน ผู้ใช้สับสน/โอนซ้ำ
 */
#[Group('shop')]
class WalletTopupReuseTest extends TestCase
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
            // ต้องมีพร้อมเพย์ ID ไม่งั้น PromptPayProvider คืน QR ว่าง → บิลไม่มีอะไรให้สแกน ระบบจึงไม่คืนบิลเดิม (ถูกต้อง)
            'payment.promptpay.id' => '0812345678',
        ]);

        // มือถือรับ SMS ของแพลตฟอร์ม → บิลพร้อมเพย์ได้ยอดเศษสตางค์ (metadata.original_amount)
        SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-TOPUP01',
            'device_name' => 'มือถือรับเงินเติมกระเป๋า',
            'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(),
            'platform' => 'android',
            'status' => 'active',
        ]);
    }

    public function test_repeating_same_topup_returns_the_pending_qr_instead_of_a_new_one(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $transactionId = $first->json('data.transaction_id');
        $this->assertNotNull($transactionId);
        $this->assertNotEmpty($first->json('data.qr_code'), 'บิลแรกต้องได้ QR จริง (ค่าว่างแปลว่าไม่ได้ตั้งพร้อมเพย์ ID)');

        // คำตอบแรกหาย → แอปส่งคำขอเดิมซ้ำ
        $second = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.transaction_id', $transactionId)
            ->assertJsonPath('data.reused', true);

        $this->assertSame($first->json('data.qr_code'), $second->json('data.qr_code'));
        $this->assertEquals($first->json('data.amount'), $second->json('data.amount'), 'ยอดเศษสตางค์ต้องเป็นตัวเดิม');
        $this->assertSame(1, PaymentTransaction::where('user_id', $user->id)->where('type', 'wallet_topup')->count());
    }

    public function test_different_amount_or_expired_bill_creates_a_new_topup(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])->assertOk();

        // ยอดต่างกัน = ตั้งใจเติมอีกรายการ
        $other = $this->postJson('/api/v1/wallet/topup', ['amount' => 200, 'payment_method' => 'promptpay'])->assertOk();
        $this->assertNotSame($first->json('data.transaction_id'), $other->json('data.transaction_id'));
        $this->assertNull($other->json('data.reused'));

        // บิลเดิมใกล้หมดอายุ (เหลือไม่ถึง 5 นาที) → ไม่คืนบิลเดิม
        PaymentTransaction::where('transaction_id', $first->json('data.transaction_id'))
            ->update(['expired_at' => now()->addMinutes(2)]);
        $fresh = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])->assertOk();
        $this->assertNotSame($first->json('data.transaction_id'), $fresh->json('data.transaction_id'));

        $this->assertSame(3, PaymentTransaction::where('user_id', $user->id)->where('type', 'wallet_topup')->count());
    }

    public function test_another_users_pending_topup_is_never_reused(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $mine = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])->assertOk();

        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $theirs = $this->postJson('/api/v1/wallet/topup', ['amount' => 100, 'payment_method' => 'promptpay'])->assertOk();

        $this->assertNotSame($mine->json('data.transaction_id'), $theirs->json('data.transaction_id'));
        $this->assertNull($theirs->json('data.reused'));
    }
}
