<?php

namespace Tests\Feature\AuditFixes;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * audit 2026-12-18: โอนเงินระหว่างกระเป๋า — แอปมือถือ / นับ PIN ผิด / ทศนิยมเกิน 2 ตำแหน่ง
 *
 * - POST /api/v1/wallet/transfer เดิม 500 ทุกครั้ง (ไม่ใส่ balance_before) และข้ามด่านของเว็บทั้งหมด
 * - PIN ผิดตอนโอน (เว็บ/QR/แอป) ตัวนับ failed_attempts ถูก rollback → เดา PIN ได้ไม่จำกัด กระเป๋าไม่เคยล็อก
 * - ยอด 1.005 หักผู้โอน 1.00 แต่เข้าผู้รับ 1.01
 *
 * @group wallet
 */
class WalletTransferPinAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function setFee(float $fee, float $min): void
    {
        WalletSetting::updateOrCreate(['key' => 'transfer_fee_amount'], ['group' => 'fees', 'value' => (string) $fee, 'type' => 'number', 'label' => 'ค่าธรรมเนียมการโอน', 'is_active' => true]);
        WalletSetting::updateOrCreate(['key' => 'transfer_min_amount'], ['group' => 'limits', 'value' => (string) $min, 'type' => 'number', 'label' => 'ยอดโอนขั้นต่ำ', 'is_active' => true]);
        Cache::forget('wallet_settings');
    }

    /** @return array{0: User, 1: Wallet, 2: Wallet} */
    private function makePair(float $balance = 1000, ?string $pin = '123456'): array
    {
        $sender = User::factory()->create(['role' => 'user']);
        $receiver = User::factory()->create(['role' => 'user']);
        $from = Wallet::factory()->create(['user_id' => $sender->id, 'balance' => $balance, 'status' => 'active']);
        if ($pin !== null) {
            $from->forceFill(['pin_hash' => password_hash($pin, PASSWORD_DEFAULT)])->save();
        }
        $to = Wallet::factory()->create(['user_id' => $receiver->id, 'balance' => 0, 'status' => 'active']);

        return [$sender, $from->fresh(), $to];
    }

    // ───────────────────────── 1. โอนเงินจากแอปมือถือ ─────────────────────────

    public function test_mobile_transfer_with_correct_pin_moves_money_and_records_transactions(): void
    {
        $this->setFee(5, 10);
        [$sender, $from, $to] = $this->makePair(1000, '123456');
        Sanctum::actingAs($sender);

        $res = $this->postJson('/api/v1/wallet/transfer', [
            'wallet_address' => $to->wallet_address,
            'amount' => 200,
            'pin' => '123456',
            'note' => 'ค่าข้าว',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.recipient.wallet_address', $to->wallet_address);
        $this->assertEquals(200.0, (float) $res->json('data.amount'));
        $this->assertEquals(5.0, (float) $res->json('data.fee'));
        $this->assertEquals(205.0, (float) $res->json('data.total_deduction'));
        $this->assertEquals(795.0, (float) $res->json('data.new_balance'));

        $this->assertEquals(795.0, (float) $from->fresh()->balance, 'ต้องหัก 200 + ค่าธรรมเนียม 5 (ค่าเดียวกับหน้าเว็บ)');
        $this->assertEquals(200.0, (float) $to->fresh()->balance);

        $out = WalletTransaction::where('wallet_id', $from->id)->where('type', 'transfer_out')->get();
        $in = WalletTransaction::where('wallet_id', $to->id)->where('type', 'transfer_in')->get();
        $this->assertCount(1, $out, 'ต้องมีรายการโอนออกของผู้โอน 1 รายการ');
        $this->assertCount(1, $in, 'ต้องมีรายการรับโอนของผู้รับ 1 รายการ');
        $this->assertEquals(200.0, (float) $out[0]->amount);
        $this->assertEquals(1000.0, (float) $out[0]->balance_before);
        $this->assertEquals(200.0, (float) $in[0]->amount);
    }

    public function test_mobile_transfer_with_wrong_pin_is_refused_and_counted(): void
    {
        $this->setFee(0, 0);
        [$sender, $from, $to] = $this->makePair(1000, '123456');
        Sanctum::actingAs($sender);

        $this->postJson('/api/v1/wallet/transfer', [
            'wallet_address' => $to->wallet_address,
            'amount' => 100,
            'pin' => '000000',
        ])->assertStatus(403)->assertJsonPath('success', false);

        $this->assertSame(1, (int) $from->fresh()->failed_attempts, 'PIN ผิดต้องถูกนับ (เดิมไม่นับเลย)');
        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
        $this->assertSame(0, WalletTransaction::whereIn('wallet_id', [$from->id, $to->id])->count());
    }

    public function test_mobile_transfer_is_refused_while_the_wallet_is_pin_locked(): void
    {
        $this->setFee(0, 0);
        [$sender, $from, $to] = $this->makePair(1000, '123456');
        $from->forceFill(['failed_attempts' => 5, 'locked_until' => now()->addMinutes(30)])->save();
        Sanctum::actingAs($sender);

        $this->postJson('/api/v1/wallet/transfer', [
            'wallet_address' => $to->wallet_address,
            'amount' => 100,
            'pin' => '123456',
        ])->assertStatus(403)->assertJsonPath('success', false);

        $this->assertEquals(1000.0, (float) $from->fresh()->balance, 'กระเป๋าถูกล็อกอยู่ PIN ถูกก็โอนไม่ได้');
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
    }

    // ───────────────────────── 3. PIN ผิดต้องถูกนับจริง (ไม่ถูก rollback) ─────────────────────────

    public function test_five_wrong_pins_on_transfer_lock_the_wallet_and_the_right_pin_is_then_refused(): void
    {
        $this->setFee(0, 0);
        [, $from, $to] = $this->makePair(1000, '123456');
        $service = app(WalletService::class);

        for ($i = 1; $i <= 5; $i++) {
            try {
                $service->transferWithFee($from->fresh(), $to->fresh(), 100, '000000');
                $this->fail('PIN ผิดต้องโอนไม่ได้');
            } catch (\Exception $e) {
                $this->assertSame('Invalid PIN', $e->getMessage());
            }
            $this->assertSame($i, (int) $from->fresh()->failed_attempts, 'ตัวนับ PIN ผิดต้องอยู่ในฐานข้อมูลหลังรายการล้ม');
        }

        $locked = $from->fresh();
        $this->assertNotNull($locked->locked_until, 'ผิดครบ 5 ครั้งกระเป๋าต้องถูกล็อก');
        $this->assertFalse($locked->isActive());

        try {
            $service->transferWithFee($from->fresh(), $to->fresh(), 100, '123456');
            $this->fail('กระเป๋าถูกล็อกอยู่ PIN ถูกก็ต้องโอนไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('not active', $e->getMessage());
        }

        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
    }

    public function test_wrong_pin_on_web_transfer_is_counted(): void
    {
        $this->setFee(0, 0);
        [$sender, $from, $to] = $this->makePair(1000, '123456');

        $this->actingAs($sender)->post(route('user.wallet.transfer.submit'), [
            'wallet_address' => $to->wallet_address,
            'amount' => 100,
            'pin' => '000000',
            'transfer_token' => (string) Str::uuid(),
        ])->assertSessionHas('error');

        $this->assertSame(1, (int) $from->fresh()->failed_attempts);
        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
    }

    public function test_wrong_pin_on_qr_transfer_is_counted(): void
    {
        $this->setFee(0, 0);
        [$sender, $from, $to] = $this->makePair(1000, '123456');

        $this->actingAs($sender)->postJson(route('user.wallet.qr-transfer.process'), [
            'wallet_address' => $to->wallet_address,
            'amount' => 100,
            'pin' => '000000',
        ])->assertStatus(400)->assertJsonPath('success', false);

        $this->assertSame(1, (int) $from->fresh()->failed_attempts);
        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
    }

    public function test_qr_transfer_with_correct_pin_still_goes_through(): void
    {
        $this->setFee(5, 10);
        [$sender, $from, $to] = $this->makePair(1000, '123456');

        $this->actingAs($sender)->postJson(route('user.wallet.qr-transfer.process'), [
            'wallet_address' => $to->wallet_address,
            'amount' => 200,
            'pin' => '123456',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertEquals(795.0, (float) $from->fresh()->balance);
        $this->assertEquals(200.0, (float) $to->fresh()->balance);
        $this->assertSame(0, (int) $from->fresh()->failed_attempts);
    }

    // ───────────────────────── 6. ทศนิยมเกิน 2 ตำแหน่ง ─────────────────────────

    public function test_web_transfer_with_three_decimals_is_rejected(): void
    {
        $this->setFee(0, 0);
        [$sender, $from, $to] = $this->makePair(1000);

        $this->actingAs($sender)->post(route('user.wallet.transfer.submit'), [
            'wallet_address' => $to->wallet_address,
            'amount' => '1.005',
            'pin' => '123456',
            'transfer_token' => (string) Str::uuid(),
        ])->assertSessionHasErrors('amount');

        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
    }

    public function test_service_transfer_of_a_three_decimal_amount_moves_the_same_amount_out_and_in(): void
    {
        [, $from, $to] = $this->makePair(100, null);

        app(WalletService::class)->transfer($from, $to, 1.005, '');

        $moved = round(100 - (float) $from->fresh()->balance, 2);
        $received = (float) $to->fresh()->balance;
        $this->assertGreaterThan(0, $moved);
        $this->assertEquals($moved, $received, 'ยอดที่หักจากผู้โอนต้องเท่ากับยอดที่เข้าผู้รับ');
        $this->assertEquals(100.0, round((float) $from->fresh()->balance + $received, 2), 'เงินรวมสองกระเป๋าต้องเท่าเดิม');

        $out = WalletTransaction::where('wallet_id', $from->id)->where('type', 'transfer_out')->firstOrFail();
        $in = WalletTransaction::where('wallet_id', $to->id)->where('type', 'transfer_in')->firstOrFail();
        $this->assertEquals((float) $out->amount, (float) $in->amount);
        $this->assertEquals($moved, (float) $out->amount);
    }
}
