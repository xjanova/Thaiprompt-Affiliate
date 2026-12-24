<?php

namespace Tests\Feature\ShopApp;

use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WalletDebt;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Payment\WalletPaymentProvider;
use App\Services\PayoutAccountVerificationService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\ThaiBankCodes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Money\MoneyTestCase;

/**
 * 💰 กระเป๋าเงิน: ประวัติเข้า/ออก ยอดรอดำเนินการ รายรับ-รายจ่าย และการถอนเงิน (ตรวจพบ 2026-12-23)
 *
 * แอปและเว็บต้องบอกเรื่องเดียวกัน และบอกเหตุผลจริงเมื่อถอนไม่ได้
 */
class WalletAccuracyTest extends MoneyTestCase
{
    private const PIN = '482913';

    protected function setUp(): void
    {
        parent::setUp();

        // ค่าธรรมเนียมถอนคงที่ในเทสต์ (2.5% ไม่มีภาษี)
        $this->setting('withdrawal_min_amount', 100);
        $this->setting('withdrawal_max_amount', 50000);
        $this->setting('withdrawal_fee_type', 'percentage');
        $this->setting('withdrawal_fee_amount', 2.5);
        $this->setting('withdrawal_fee_min', 0);
        $this->setting('withdrawal_fee_max', 999999);
        $this->setting('tax_enabled', false);
    }

    private function setting(string $key, mixed $value): void
    {
        WalletSetting::updateOrCreate(['key' => $key], [
            'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            'type' => is_bool($value) ? 'boolean' : (is_string($value) ? 'string' : 'number'),
            'label' => $key,
            'group' => 'withdrawal',
            'is_active' => true,
        ]);
        Cache::flush();
    }

    /** สมาชิกพร้อมถอน: KYC ผ่าน + PIN + บัญชีที่ยืนยันแล้ว */
    private function member(float $balance = 1000): array
    {
        $user = $this->makeUser('สมาชิกทดสอบ', $balance);
        $user->forceFill(['kyc_status' => 'approved'])->save();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['pin_hash' => password_hash(self::PIN, PASSWORD_DEFAULT)])->save();

        return [$user->fresh(), $wallet->fresh(), $this->bankAccount($user, true)];
    }

    private function bankAccount(User $user, bool $default = false): PaymentMethod
    {
        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer',
            'name' => 'บัญชีหลัก',
            'account_name' => 'สมาชิกทดสอบ',
            'account_number' => (string) random_int(1000000000, 9999999999),
            'bank_name' => 'ธนาคารกสิกรไทย',
            'is_active' => true,
            'is_default' => $default,
        ]);
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return $method->fresh();
    }

    private function debt(User $user, float $amount): WalletDebt
    {
        return WalletDebt::createDebt((int) $user->id, $amount, 'Order', 1, 'คืนเงินลูกค้า');
    }

    // ---------------------------------------------------------------- withdraw-1 / reports-1 / withdraw-7 / withdraw-3

    public function test_history_direction_comes_from_the_type_not_the_sign(): void
    {
        [$user, $wallet] = $this->member(1000);
        $service = app(WalletService::class);
        $service->deposit($wallet, 300, 'ค่าคอม', type: 'commission');
        $service->deductForService($wallet->fresh(), 200, 'จ่ายค่าของ', 'order', 77);
        $service->deposit($wallet->fresh(), 50, 'คืนเงิน', 'order_refund', 77, type: 'refund');
        Sanctum::actingAs($user);

        $all = collect($this->historyItems());
        $this->assertCount(3, $all);
        $byTitle = $all->keyBy('title');
        $this->assertSame('in', $byTitle['ค่าคอม']['type']);
        $this->assertSame('out', $byTitle['จ่ายค่าของ']['type']);
        $this->assertSame('in', $byTitle['คืนเงิน']['type']);
        $this->assertTrue($byTitle['คืนเงิน']['isRefund']);
        $this->assertFalse($byTitle['ค่าคอม']['isRefund']);
        $this->assertEquals(200, $byTitle['จ่ายค่าของ']['amount']);

        $this->assertSame(['จ่ายค่าของ'], collect($this->historyItems('out'))->pluck('title')->all());
        $this->assertEqualsCanonicalizing(['ค่าคอม', 'คืนเงิน'], collect($this->historyItems('in'))->pluck('title')->all());
    }

    /** @return array<int, array<string, mixed>> */
    private function historyItems(?string $type = null): array
    {
        return $this->getJson('/api/v1/wallet/transactions'.($type ? '?type='.$type : ''))->assertOk()->json('data.items');
    }

    public function test_every_stored_type_has_a_direction_and_unknown_types_are_not_income(): void
    {
        foreach (['deposit', 'withdrawal', 'transfer_in', 'transfer_out', 'commission', 'refund', 'fee', 'bonus'] as $type) {
            $this->assertTrue(
                in_array($type, WalletTransaction::INCOMING_TYPES, true) xor in_array($type, WalletTransaction::OUTGOING_TYPES, true),
                $type
            );
        }

        // ประเภทใหม่ที่ยังไม่อยู่ในรายการ → ดูจากยอดก่อน/หลัง
        $unknown = new WalletTransaction(['type' => 'mystery', 'amount' => 10, 'balance_before' => 100, 'balance_after' => 90, 'currency' => 'THB']);
        $this->assertFalse($unknown->isIncoming());
        $this->assertStringStartsWith('-', $unknown->formatted_amount);
        $unknown->balance_after = 110;
        $this->assertTrue($unknown->isIncoming());
    }

    public function test_wallet_card_sends_numbers_and_the_pending_withdrawal(): void
    {
        [$user, , $method] = $this->member(2196);
        app(WithdrawalService::class)->createWithdrawalRequest($user, 500, $method->id, null, self::PIN);
        Sanctum::actingAs($user->fresh());

        $data = $this->getJson('/api/v1/wallet')->assertOk()->json('data');
        foreach (['balance', 'availableBalance', 'pendingBalance', 'totalIncome', 'totalExpense', 'thisMonthIncome', 'thisMonthExpense', 'thisMonthRefund'] as $key) {
            $this->assertIsNotString($data[$key], $key);
        }
        $this->assertEquals(1696, $data['balance']);
        $this->assertEquals(1696, $data['availableBalance']);
        $this->assertEquals(500, $data['pendingBalance']);
        $this->assertEquals(500, $data['thisMonthExpense']);
        $this->assertSame('fixed', $data['transferPolicy']['fee_type']);
    }

    // ---------------------------------------------------------------- withdraw-8 / reports-13

    public function test_cancelled_withdrawal_leaves_no_expense_and_no_income(): void
    {
        [$user, $wallet, $method] = $this->member(5000);
        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 1000, $method->id, null, self::PIN);
        app(WithdrawalService::class)->cancelWithdrawal($request, $user);

        $stats = app(WalletService::class)->getWalletStatistics($wallet->fresh());
        $this->assertEquals(0, $stats['this_month_expense']);
        $this->assertEquals(0, $stats['last_30_days_expense']);
        $this->assertEquals(0, $stats['this_month_income']);
        $this->assertEquals(1000, $stats['this_month_refund']);
        $this->assertEquals(0, (float) $wallet->fresh()->total_expense);
        $this->assertEquals(0, (float) $wallet->fresh()->total_income);
    }

    public function test_paying_an_order_from_the_wallet_counts_as_lifetime_expense(): void
    {
        [$user, $wallet] = $this->member(1000);
        $order = $this->makePaidOrder($user, [[$this->makeProduct($this->makeSeller(), 300), 1]], 0, ['status' => 'pending', 'payment_status' => 'pending', 'paid_at' => null]);
        $tx = PaymentTransaction::create([
            'user_id' => $user->id, 'order_id' => $order->id, 'type' => 'order_payment',
            'payment_method' => 'wallet', 'status' => 'pending', 'amount' => 300, 'currency' => 'THB',
        ]);

        $provider = app(WalletPaymentProvider::class);
        $provider->process($tx, []);
        $this->assertEquals(700, (float) $wallet->fresh()->balance);
        $this->assertEquals(300, (float) $wallet->fresh()->total_expense);

        $provider->refund($tx->fresh(), 100);
        $wallet->refresh();
        $this->assertEquals(800, (float) $wallet->balance);
        $this->assertEquals(200, (float) $wallet->total_expense);
        $this->assertEquals(0, (float) $wallet->total_income);
        $this->assertEquals(200, app(WalletService::class)->getWalletStatistics($wallet)['this_month_expense']);
    }

    public function test_refund_of_an_order_paid_by_promptpay_does_not_hide_other_spending(): void
    {
        [, $wallet] = $this->member(1000);
        $service = app(WalletService::class);
        $service->deductForService($wallet, 400, 'จ่ายค่าของ', 'order', 501);
        // ออเดอร์ 502 จ่ายด้วยพร้อมเพย์ — ไม่มีรายการหักกระเป๋าของออเดอร์นี้
        $service->deposit($wallet->fresh(), 250, 'คืนเงิน', 'Order', 502, type: 'refund');

        $wallet->refresh();
        $stats = $service->getWalletStatistics($wallet);
        $this->assertEquals(400, $stats['this_month_expense']);
        $this->assertEquals(0, $stats['this_month_income']);
        $this->assertEquals(250, $stats['this_month_refund']);
        $this->assertEquals(400, (float) $wallet->total_expense);
    }

    public function test_recompute_command_is_dry_run_by_default_and_skips_unexplained_wallets(): void
    {
        [$user, $wallet] = $this->member(0);
        $service = app(WalletService::class);
        $service->deposit($wallet, 1000, 'เติมเงิน');
        $service->deductForService($wallet->fresh(), 300, 'จ่ายค่าของ', 'order', 9);
        // จำลองข้อมูลเก่า: จ่ายออเดอร์แล้วไม่นับรายจ่าย
        $wallet->fresh()->update(['total_expense' => 0]);

        // กระเป๋าที่ยอดไม่มีรายการรองรับ → ห้ามแตะ
        [$other, $otherWallet] = $this->member(777);
        $otherWallet->update(['total_income' => 777]);

        Artisan::call('wallet:recompute-totals');
        $this->assertStringContainsString('ยังไม่ได้บันทึกอะไร', Artisan::output());
        $this->assertEquals(0, (float) $wallet->fresh()->total_expense);

        Artisan::call('wallet:recompute-totals', ['--apply' => true]);
        $this->assertStringContainsString('แก้แล้ว 1', Artisan::output());
        $wallet->refresh();
        $this->assertEquals(300, (float) $wallet->total_expense);
        $this->assertEquals(1000, (float) $wallet->total_income);
        $this->assertEquals(700, (float) $wallet->balance);
        $this->assertEquals(777, (float) $otherWallet->fresh()->total_income);

        Artisan::call('wallet:recompute-totals', ['--apply' => true, '--user' => $user->id]);
        $this->assertStringContainsString('แก้แล้ว 0', Artisan::output());
        $this->assertSame(1, Artisan::call('wallet:recompute-totals', ['--user' => 'abc']));
    }

    public function test_lifetime_totals_follow_the_clawback_rule_and_skip_merged_wallets(): void
    {
        [$user, $wallet] = $this->member(0);
        $service = app(WalletService::class);
        $service->deposit($wallet, 1000, 'ค่าแนะนำ');
        // ดึงคืนค่าแนะนำ 500: หักได้ 300 อีก 200 เป็นหนี้ แล้วเก็บหนี้ได้ 50 → รายรับลด 500 ครั้งเดียว ไม่ใช่รายจ่าย
        $service->deductForService($wallet->fresh(), 300, 'ดึงคืน', 'clawback', 1, ['mode' => 'fortune_commission_reversal']);
        WalletDebt::createDebt((int) $user->id, 200, 'FortuneClawback', 1, 'ดึงคืนไม่ครบ');
        $service->deductForService($wallet->fresh(), 50, 'หักหนี้', 'clawback', 2, ['mode' => 'fortune_clawback_debt_collect']);

        $totals = $service->lifetimeTotals($wallet->fresh());
        $this->assertSame(['income' => 500.0, 'expense' => 0.0, 'skip' => null], $totals);

        // รวมจากบัญชีจันทรา → คำนวณจากรายการไม่ได้ครบ
        $service->deposit($wallet->fresh(), 20, 'รวมบัญชี', null, null, ['mode' => 'juntra_account_merge'], 'transfer_in');
        $this->assertSame('merged', $service->lifetimeTotals($wallet->fresh())['skip']);
    }

    // ---------------------------------------------------------------- withdraw-2 / 12 / 13 / 14

    public function test_debt_is_explained_before_and_after_submitting(): void
    {
        [$user, $wallet, $method] = $this->member(1000);
        $this->debt($user, 200);
        Sanctum::actingAs($user);

        $info = $this->getJson('/api/v1/wallet/withdraw/info')->assertOk()->json('data');
        $this->assertEquals(200, $info['blocking_debt_amount']);
        $this->assertStringContainsString('ยอดค้างชำระ', $info['blocking_debt_message']);

        $response = $this->postJson('/api/v1/wallet/withdraw', ['amount' => 500, 'pin' => '000001', 'payment_method_id' => $method->id])
            ->assertStatus(422)->assertJsonPath('code', 'OUTSTANDING_DEBT');
        $this->assertStringContainsString('200.00', $response->json('message'));
        $this->assertEquals(200, $response->json('data.blocking_debt_amount'));
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);

        // เว็บบอกตั้งแต่เปิดหน้า
        $this->withoutVite()->actingAs($user)->get('/user/wallet/withdraw')->assertOk()->assertSee('มียอดค้างชำระ ยังถอนเงินไม่ได้');
    }

    public function test_info_has_no_debt_and_no_lock_for_a_normal_member(): void
    {
        [$user] = $this->member();
        Sanctum::actingAs($user);

        $info = $this->getJson('/api/v1/wallet/withdraw/info')->assertOk()->json('data');
        $this->assertEquals(0, $info['blocking_debt_amount']);
        $this->assertNull($info['blocking_debt_message']);
        $this->assertFalse($info['wallet_locked']);
        $this->assertNull($info['lock_reason']);
        $this->assertNull($info['lock_message']);
        $this->assertCount(count(ThaiBankCodes::PAYOUT_BANKS), $info['banks']);
        $this->assertContains(['code' => 'GHB', 'name' => 'ธนาคารอาคารสงเคราะห์'], $info['banks']);
    }

    public function test_every_payout_bank_resolves_to_its_transfer_code(): void
    {
        foreach (ThaiBankCodes::PAYOUT_BANKS as $code => $name) {
            $this->assertSame(ThaiBankCodes::CODES[$code], ThaiBankCodes::resolve(null, $name), $name);
        }
    }

    public function test_preview_says_the_balance_is_not_enough(): void
    {
        [$user] = $this->member(800);
        Sanctum::actingAs($user);

        $errors = $this->getJson('/api/v1/wallet/withdraw/preview?amount=1000')->assertOk()->json('data.errors');
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('ไม่เพียงพอ', $errors[0]);
        $this->assertSame([], $this->getJson('/api/v1/wallet/withdraw/preview?amount=800')->json('data.errors'));
    }

    public function test_amount_eaten_by_the_fee_is_refused_with_a_reason(): void
    {
        [$user, $wallet, $method] = $this->member(800);
        $this->setting('withdrawal_fee_type', 'fixed');
        $this->setting('withdrawal_fee_amount', 150);
        Sanctum::actingAs($user);

        $this->assertSame([WithdrawalService::AMOUNT_TOO_SMALL_MESSAGE], $this->getJson('/api/v1/wallet/withdraw/preview?amount=120')->json('data.errors'));
        $this->postJson('/api/v1/wallet/withdraw', ['amount' => 120, 'pin' => self::PIN, 'payment_method_id' => $method->id])
            ->assertStatus(422)->assertJsonPath('code', 'AMOUNT_OUT_OF_RANGE')->assertJsonPath('message', WithdrawalService::AMOUNT_TOO_SMALL_MESSAGE);
        $this->assertEquals(800, (float) $wallet->fresh()->balance);
    }

    public function test_suspended_and_pin_locked_wallets_give_different_reasons(): void
    {
        [$user, $wallet, $method] = $this->member();
        Sanctum::actingAs($user);

        $wallet->update(['locked_until' => now()->addMinutes(20)]);
        $info = $this->getJson('/api/v1/wallet/withdraw/info')->json('data');
        $this->assertTrue($info['wallet_locked']);
        $this->assertSame('pin_locked', $info['lock_reason']);
        $this->assertNotNull($info['locked_until']);
        $this->assertStringContainsString('PIN', $info['lock_message']);

        $wallet->update(['locked_until' => null, 'status' => 'suspended']);
        Sanctum::actingAs($user->fresh());
        $info = $this->getJson('/api/v1/wallet/withdraw/info')->json('data');
        $this->assertSame('suspended', $info['lock_reason']);
        $this->assertNull($info['locked_until']);
        $this->assertStringContainsString('ติดต่อทีมงาน', $info['lock_message']);

        $this->postJson('/api/v1/wallet/withdraw', ['amount' => 200, 'pin' => self::PIN, 'payment_method_id' => $method->id])
            ->assertStatus(403)->assertJsonPath('code', 'WALLET_LOCKED')->assertJsonPath('data.lock_reason', 'suspended');
    }

    public function test_pin_attempts_start_over_after_the_lock_expires(): void
    {
        [, $wallet] = $this->member();
        foreach (range(1, 5) as $i) {
            $wallet->incrementFailedAttempts();
        }
        $this->assertFalse($wallet->fresh()->isActive());

        $this->travel(31)->minutes();
        $wallet = $wallet->fresh();
        $this->assertTrue($wallet->isActive());
        $wallet->incrementFailedAttempts();

        $this->assertSame(1, (int) $wallet->fresh()->failed_attempts);
        $this->assertTrue($wallet->fresh()->isActive());

        // ครบ 5 ครั้งรอบใหม่ยังล็อกเหมือนเดิม
        foreach (range(1, 4) as $i) {
            $wallet->incrementFailedAttempts();
        }
        $this->assertFalse($wallet->fresh()->isActive());
    }

    // ---------------------------------------------------------------- withdraw-11

    public function test_account_with_an_open_withdrawal_cannot_be_deleted_on_web_or_app(): void
    {
        [$user, , $method] = $this->member(1000);
        $spare = $this->bankAccount($user);
        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id, null, self::PIN);

        $this->actingAs($user)->delete(route('user.wallet.payment-method.delete', $method->id))
            ->assertRedirect()->assertSessionHas('error', WithdrawalService::PAYOUT_ACCOUNT_IN_USE_MESSAGE);
        $this->assertNotSoftDeleted($method);

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/wallet/bank-accounts/{$method->id}/delete", ['pin' => self::PIN])
            ->assertStatus(409)->assertJsonPath('code', 'IN_USE');

        // จบคำขอแล้วลบได้ · บัญชีที่เหลือขึ้นเป็นหลัก · คำขอเก่ายังเห็นปลายทาง
        app(WithdrawalService::class)->cancelWithdrawal($request, $user);
        $this->actingAs($user)->delete(route('user.wallet.payment-method.delete', $method->id))->assertSessionHas('success');
        $this->assertSoftDeleted($method);
        $this->assertTrue((bool) $spare->fresh()->is_default);
        $this->assertSame($method->id, $request->fresh()->paymentMethod?->id);
    }

    public function test_deleting_somebody_elses_account_is_not_found(): void
    {
        [, , $method] = $this->member();
        [$stranger] = $this->member();

        $this->actingAs($stranger)->delete(route('user.wallet.payment-method.delete', $method->id))->assertNotFound();
        $this->assertNotSoftDeleted($method);
    }

    public function test_request_whose_account_was_deleted_still_cannot_be_approved(): void
    {
        [$user, , $method] = $this->member(1000);
        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id, null, self::PIN);
        // ข้อมูลเก่า: บัญชีถูกลบไปก่อนมีด่านนี้
        $method->delete();

        $request = $request->fresh();
        $this->assertNotNull($request->paymentMethod);
        $this->assertNotNull(PayoutAccountVerificationService::approvalBlockedReason($request->paymentMethod, $request));
        $this->assertSame(1, WithdrawalRequest::where('user_id', $user->id)->open()->count());
    }

    // ---------------------------------------------------------------- withdraw-4

    public function test_topup_status_tells_the_amount_that_reaches_the_wallet(): void
    {
        $user = $this->makeUser();
        $tx = PaymentTransaction::create([
            'user_id' => $user->id, 'type' => 'wallet_topup', 'payment_method' => 'pending', 'status' => 'pending',
            'amount' => 500.37, 'currency' => 'THB', 'metadata' => ['original_amount' => 500],
        ]);
        Sanctum::actingAs($user);

        $data = $this->getJson("/api/v1/payment/{$tx->transaction_id}/status")->assertOk()->json('data');
        $this->assertEquals(500, $data['credit_amount']);
        $this->assertEquals(500.37, (float) $data['amount']);

        $order = PaymentTransaction::create([
            'user_id' => $user->id, 'type' => 'order_payment', 'payment_method' => 'pending', 'status' => 'pending',
            'amount' => 120, 'currency' => 'THB',
        ]);
        $this->assertNull($this->getJson("/api/v1/payment/{$order->transaction_id}/status")->assertOk()->json('data.credit_amount'));
    }

    // ---------------------------------------------------------------- หน้าเว็บ

    public function test_web_wallet_pages_render_with_shared_data(): void
    {
        [$user] = $this->member(1000);
        $this->withoutVite()->actingAs($user);

        $banks = $this->get('/user/wallet/payment-methods')->assertOk();
        foreach (ThaiBankCodes::PAYOUT_BANKS as $name) {
            $banks->assertSee($name);
        }
        // หน้าถอนไม่คิดเงินเองแล้ว — ตัวเลขทุกตัวมาจาก user.wallet.withdraw.preview
        $this->get('/user/wallet/withdraw')->assertOk()
            ->assertSee('nvmWithdraw(', false)
            ->assertDontSee('this.r2(', false)
            ->assertDontSee('มียอดค้างชำระ ยังถอนเงินไม่ได้');
        $this->get('/user/wallet/transfer')->assertOk()->assertSee('this.r2(', false);
    }
}
