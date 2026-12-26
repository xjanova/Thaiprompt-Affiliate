<?php

namespace Tests\Feature\Wallet;

use App\Models\FortuneTellingSetting;
use App\Models\PaymentBankAccount;
use App\Models\PaymentTransaction;
use App\Models\SlipVerification;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\Payment\CompanyBankAccount;
use App\Services\PaymentGatewayService;
use App\Services\Wallet\WalletSlipAutoApprover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 🧾 เติมกระเป๋าด้วยการโอนเข้าบัญชีบริษัท + แนบสลิป → SlipOK ตรวจแล้วเติมเงินเอง (2026-12-21)
 *
 * - ผ่านครบ = เติมครั้งเดียว + จองเลขอ้างอิงในทะเบียนกลาง (ใช้ซ้ำข้ามระบบไม่ได้)
 * - บัญชีปลายทางผิด / เลขอ้างอิงเคยใช้ / ยอดขาด ≥ ฿1 / สวิตช์ปิด → ค้างให้แอดมิน พร้อมเหตุผล
 * - ขาดไม่ถึง ฿1 เติมตามสลิป · โอนเกินเติมตามที่แจ้ง + ตั้งธงส่วนเกิน
 * - แอดมินอนุมัติ/ปฏิเสธในหน้าเว็บ · ผู้ใช้ทั่วไปเข้าไม่ได้
 * - หน้าฝากเงินโชว์บัญชีบริษัท และซ่อนช่องทางโอนเมื่อยังไม่ตั้งบัญชี
 *
 * @group wallet
 */
class WalletSlipAutoApproveTest extends TestCase
{
    use RefreshDatabase;

    private const REF = '015355123456BTF09876';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Cache::flush();
        FortuneTellingSetting::clearSettingsCache();
        // รูปทดสอบไม่มี QR จริง — ปิดด่านถอด QR เอง ให้ผลมาจาก SlipOK (ปลอม) อย่างเดียว
        config(['smschecker.local_qr_precheck' => false]);
        // ห้ามยิงออกเน็ตจริง — ไม่ fake ตรงนี้ เพราะ Http::fake ตัวแรกที่ match ชนะเสมอ
        // (ถ้า fake 500 ไว้ที่นี่ slipOk() ในแต่ละเทสต์จะไม่มีผล) · เทสต์ที่ไม่ได้เรียก slipOk() = SlipOK ล้ม → รอแอดมิน
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        FortuneTellingSetting::clearSettingsCache();

        parent::tearDown();
    }

    // ───────────────────────────── helpers ─────────────────────────────

    private function setting(string $key, bool $on): void
    {
        WalletSetting::updateOrCreate(
            ['key' => $key],
            ['group' => 'payment_methods', 'value' => $on ? '1' : '0', 'type' => 'boolean', 'label' => $key, 'is_active' => true]
        );
        Cache::forget('wallet_settings');
    }

    private function companyAccount(): PaymentBankAccount
    {
        return PaymentBankAccount::create([
            'bank_code' => 'KBANK',
            'bank_name' => 'ธนาคารกสิกรไทย',
            'account_number' => '123-4-55514-6',
            'account_name' => 'บริษัท เอ็กแมน เอนเตอร์ไพรส์ จำกัด',
            'promptpay_id' => '0812345678',
            'promptpay_type' => 'phone',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function enableSlipOk(): void
    {
        $settings = FortuneTellingSetting::getSettings();
        $settings->enable_slipok_verify = true;
        $settings->slipok_branch_id = 'test-branch';
        $settings->slipok_api_key = 'test-key';
        $settings->slipok_use_log = true;
        $settings->save();
        FortuneTellingSetting::clearSettingsCache();
    }

    /** เปิดทุกอย่างที่ต้องใช้: โอนธนาคาร + บัญชีบริษัท + SlipOK + อนุมัติอัตโนมัติ */
    private function ready(): void
    {
        $this->setting('bank_transfer_enabled', true);
        $this->setting('topup_auto_approve_slip', true);
        $this->companyAccount();
        $this->enableSlipOk();
    }

    private function slipOk(array $data = [], bool $success = true, ?int $code = null): void
    {
        $body = [
            'success' => $success,
            'message' => $success ? '✅' : 'error',
            'data' => array_merge([
                'success' => $success,
                'transRef' => self::REF,
                'amount' => 500.00,
                'sendingBank' => '014',
                'receivingBank' => '004',
                'transTimestamp' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                'sender' => ['displayName' => 'นาย ทดสอบ ผู้โอน'],
                'receiver' => ['displayName' => 'บจก. เอ็กแมน เอนเตอร์', 'account' => ['value' => 'xxx-x-x5514-x']],
            ], $data),
        ];
        if ($code !== null) {
            $body['code'] = $code;
        }

        Http::fake(['api.slipok.com/*' => Http::response($body, 200)]);
    }

    /** แอดมินที่มีสิทธิ์ approve_withdrawals (super admin มีทุกสิทธิ์) */
    private function superAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function member(float $balance = 0): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => $balance, 'status' => 'active']);

        return [$user, $wallet];
    }

    private function slipFile(): UploadedFile
    {
        $file = UploadedFile::fake()->image('slip.jpg', 400, 600);
        file_put_contents($file->getRealPath(), file_get_contents($file->getRealPath()).Str::random(16));

        return $file;
    }

    /** บิลโอนธนาคาร + สลิป ที่รอตรวจ (แบบเดียวกับ processBankTransfer สร้าง) */
    private function slipBill(User $user, float $amount = 500): PaymentTransaction
    {
        $path = 'bank-transfer-slips/test/'.Str::random(8).'.jpg';
        Storage::disk('local')->put($path, 'fake-slip-'.Str::random(8));

        return PaymentTransaction::create([
            'user_id' => $user->id,
            'type' => 'wallet_topup',
            'payment_method' => PaymentGatewayService::BANK_SLIP_METHOD,
            'status' => 'pending',
            'amount' => $amount,
            'currency' => 'THB',
            'gateway' => 'manual_slip',
            'gateway_transaction_id' => 'slip:'.Str::random(40),
            'metadata' => [
                'source' => 'deposit_bank_transfer',
                'original_amount' => $amount,
                'slip_path' => $path,
                'slip_disk' => 'local',
                'requires_admin_review' => true,
            ],
        ]);
    }

    private function check(PaymentTransaction $txn, string $trigger = 'auto'): array
    {
        return app(WalletSlipAutoApprover::class)->check($txn, $trigger);
    }

    private function deposits(Wallet $wallet): int
    {
        return WalletTransaction::where('wallet_id', $wallet->id)->where('type', 'deposit')->count();
    }

    // ───────────────────────────── SlipOK auto-approve ─────────────────────────────

    public function test_a_valid_slip_credits_the_wallet_once_and_claims_the_reference(): void
    {
        $this->ready();
        $this->slipOk();
        [$user, $wallet] = $this->member(100);
        $txn = $this->slipBill($user, 500);

        $result = $this->check($txn);
        $this->assertSame(WalletSlipAutoApprover::APPROVED, $result['decision'], $result['reason']);

        $txn->refresh();
        $this->assertSame('completed', $txn->status);
        $this->assertSame('slipok', $txn->metadata['auto_approved']['by']);
        $this->assertSame(self::REF, $txn->metadata['slip_check']['trans_ref']);
        $this->assertEquals(600.0, (float) $wallet->fresh()->balance);

        $claim = SlipVerification::where('trans_ref', self::REF)->sole();
        $this->assertSame(WalletSlipAutoApprover::PLATFORM, $claim->consumed_by_platform);
        $this->assertSame($txn->id, (int) $claim->raw['payment_transaction_id']);

        // ตรวจซ้ำ (อัตโนมัติ/แอดมิน) ต้องไม่เติมซ้ำ
        $this->check($txn->fresh());
        $this->check($txn->fresh(), 'admin');
        $this->assertEquals(600.0, (float) $wallet->fresh()->balance);
        $this->assertSame(1, $this->deposits($wallet));
    }

    public function test_slip_paid_to_another_account_stays_pending_for_admin(): void
    {
        $this->ready();
        $this->slipOk(['receiver' => ['displayName' => 'คนอื่น', 'account' => ['value' => 'xxx-x-x9999-x']]]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user);

        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($txn)['decision']);

        $txn->refresh();
        $this->assertSame('pending', $txn->status);
        $this->assertSame('receiver_mismatch', $txn->metadata['slip_check']['code']);
        $this->assertTrue($txn->metadata['requires_admin_review']);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
        $this->assertSame(0, SlipVerification::count());
    }

    public function test_receiver_masked_in_a_different_format_goes_to_admin(): void
    {
        $this->ready();
        // ความยาวไม่เท่าเลขบริษัท แม้ 4 หลักท้ายตรงกัน → ไม่เดา ให้แอดมินดู
        $this->slipOk(['receiver' => ['displayName' => 'บจก. อื่น', 'account' => ['value' => 'xxx-x-5514-6']]]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user);

        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($txn)['decision']);
        $this->assertSame('receiver_mismatch', $txn->fresh()->metadata['slip_check']['code']);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_same_amount_as_a_manual_approval_without_reference_goes_to_admin(): void
    {
        $this->ready();
        $this->slipOk();
        [$user, $wallet] = $this->member();

        // บิลแรก: SlipOK อ่านเลขอ้างอิงไม่ได้ แอดมินอนุมัติมือ (ไม่มีเลขในทะเบียนกลาง)
        $first = $this->slipBill($user, 500);
        app(PaymentGatewayService::class)->approveBankTransfer($first, User::factory()->create(['role' => 'super_admin']));
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);

        // บิลสอง: แคปสลิปรายการเดิมใหม่ ยอดเท่ากัน → ไม่เติมเอง
        $second = $this->slipBill($user, 500);
        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($second)['decision']);
        $this->assertSame('possible_manual_duplicate', $second->fresh()->metadata['slip_check']['code']);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
        $this->assertSame(0, SlipVerification::count());
    }

    public function test_a_reference_already_used_by_another_system_is_never_credited(): void
    {
        $this->ready();
        $this->slipOk();
        // บอทแม่หมอใช้สลิปใบนี้ตัดบิลดูดวงไปแล้ว (บัญชีบริษัทเดียวกันรับเงินทุกระบบ)
        SlipVerification::create([
            'trans_ref' => self::REF,
            'fortune_reading_id' => 77,
            'consumed_by_platform' => 'facebook',
            'consumed_by_user_id' => 'PSID-1',
            'amount' => 500,
            'status' => 'verified',
            'verified_at' => now(),
        ]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user);

        $this->assertSame(WalletSlipAutoApprover::DUPLICATE, $this->check($txn)['decision']);

        $txn->refresh();
        $this->assertSame('pending', $txn->status);
        $this->assertSame('used', $txn->metadata['slip_check']['code']);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_amount_short_by_one_baht_or_more_waits_for_admin(): void
    {
        $this->ready();
        $this->slipOk(['amount' => 498.00]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user, 500);

        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($txn)['decision']);
        $this->assertSame('amount_short', $txn->fresh()->metadata['slip_check']['code']);
        $this->assertSame('pending', $txn->fresh()->status);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_amount_short_by_satang_credits_what_was_actually_paid(): void
    {
        $this->ready();
        $this->slipOk(['amount' => 499.50]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user, 500);

        $this->assertSame(WalletSlipAutoApprover::APPROVED, $this->check($txn)['decision']);
        $this->assertEquals(499.50, (float) $wallet->fresh()->balance);
        $this->assertEquals(499.50, (float) $txn->fresh()->metadata['slip_check']['credited_amount']);
    }

    public function test_overpayment_credits_the_requested_amount_and_flags_the_rest(): void
    {
        $this->ready();
        $this->slipOk(['amount' => 600.00]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user, 500);

        $this->assertSame(WalletSlipAutoApprover::APPROVED, $this->check($txn)['decision']);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
        $this->assertEquals(100.0, (float) $txn->fresh()->metadata['overpay']['amount']);
        $this->assertNull($txn->fresh()->metadata['overpay']['resolved_at']);
    }

    public function test_a_bill_already_approved_elsewhere_is_not_credited_twice(): void
    {
        $this->ready();
        $this->slipOk();
        [$user, $wallet] = $this->member();
        [$admin] = $this->member();
        $txn = $this->slipBill($user, 500);

        // แอดมินกดอนุมัติในแอป SMS Checker ก่อน SlipOK ตรวจเสร็จ
        app(PaymentGatewayService::class)->approveBankTransfer($txn, $admin);

        $this->assertSame(WalletSlipAutoApprover::ALREADY_DONE, $this->check($txn->fresh())['decision']);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
        $this->assertSame(1, $this->deposits($wallet));
    }

    public function test_auto_approve_switch_off_leaves_every_slip_to_admin_without_calling_slipok(): void
    {
        $this->ready();
        $this->setting('topup_auto_approve_slip', false);
        $this->slipOk();
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user);

        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($txn)['decision']);
        $this->assertSame('auto_off', $txn->fresh()->metadata['slip_check']['code']);
        $this->assertSame('pending', $txn->fresh()->status);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
        Http::assertNothingSent();
    }

    public function test_slipok_outage_keeps_the_bill_pending(): void
    {
        $this->ready();
        Http::fake(['api.slipok.com/*' => Http::response(['message' => 'down'], 503)]);
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user);

        $this->assertSame(WalletSlipAutoApprover::REVIEW, $this->check($txn)['decision']);
        $this->assertSame('pending', $txn->fresh()->status);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_submitting_through_the_web_verifies_and_credits_after_the_response(): void
    {
        $this->ready();
        $this->slipOk();
        [$user, $wallet] = $this->member();

        $res = $this->actingAs($user)->post(route('user.wallet.deposit.bank-transfer'), [
            'amount' => 500,
            'slip' => $this->slipFile(),
        ]);

        $txn = PaymentTransaction::sole();
        $res->assertRedirect(route('user.wallet.topup.status', $txn->transaction_id));
        $this->assertSame('completed', $txn->fresh()->status);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);

        $this->actingAs($user)->getJson(route('user.wallet.topup.check', $txn->transaction_id))
            ->assertOk()
            ->assertJsonPath('data.is_completed', true)
            ->assertJsonPath('data.slip_check', WalletSlipAutoApprover::APPROVED);
    }

    // ───────────────────────────── admin queue ─────────────────────────────

    public function test_admin_can_list_approve_and_reject_slip_bills(): void
    {
        $this->setting('bank_transfer_enabled', true);
        $this->companyAccount();
        $admin = $this->superAdmin();
        [$user, $wallet] = $this->member();
        $toApprove = $this->slipBill($user, 300);
        $toReject = $this->slipBill($user, 700);

        $this->actingAs($admin)->get(route('admin.wallet-topup-slips.index'))
            ->assertOk()
            ->assertSee($toApprove->transaction_id)
            ->assertSee($toReject->transaction_id);

        $this->actingAs($admin)->get(route('admin.wallet-topup-slips.slip', $toApprove->id))->assertOk();

        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.approve', $toApprove->id))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.approve', $toApprove->id))->assertSessionHas('info');
        $this->assertSame('completed', $toApprove->fresh()->status);
        $this->assertSame($admin->id, $toApprove->fresh()->metadata['approved_by']);
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);
        $this->assertSame(1, $this->deposits($wallet));

        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.reject', $toReject->id), [])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.reject', $toReject->id), ['reason' => 'ไม่พบยอดเข้าบัญชี'])
            ->assertSessionHas('success');
        $this->assertSame('failed', $toReject->fresh()->status);
        $this->assertSame('ไม่พบยอดเข้าบัญชี', $toReject->fresh()->notes);

        // ปฏิเสธแล้วอนุมัติไม่ได้ (ไม่เติมเงิน)
        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.approve', $toReject->id))->assertSessionHas('error');
        $this->assertEquals(300.0, (float) $wallet->fresh()->balance);
    }

    public function test_admin_approval_refuses_a_slip_reference_used_elsewhere(): void
    {
        $admin = $this->superAdmin();
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user, 500);
        $txn->update(['metadata' => array_merge($txn->metadata, ['slip_check' => ['decision' => 'review', 'code' => 'x', 'trans_ref' => self::REF]])]);
        SlipVerification::create(['trans_ref' => self::REF, 'consumed_by_platform' => 'juntraweb', 'consumed_by_user_id' => '9', 'amount' => 500, 'status' => 'verified']);

        $this->actingAs($admin)->post(route('admin.wallet-topup-slips.approve', $txn->id))->assertSessionHas('error');
        $this->assertSame('pending', $txn->fresh()->status);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_non_admin_cannot_use_the_admin_queue(): void
    {
        [$user, $wallet] = $this->member();
        $txn = $this->slipBill($user, 500);

        $index = $this->actingAs($user)->get(route('admin.wallet-topup-slips.index'));
        $this->assertNotSame(200, $index->status());
        $approve = $this->actingAs($user)->post(route('admin.wallet-topup-slips.approve', $txn->id));
        $this->assertNotSame(200, $approve->status());

        // แอดมินที่ไม่มีสิทธิ์ approve_withdrawals — ปุ่มบนหน้านี้ขยับเงินจริง
        $plainAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($plainAdmin)->get(route('admin.wallet-topup-slips.index'))->assertForbidden();
        $this->actingAs($plainAdmin)->post(route('admin.wallet-topup-slips.approve', $txn->id))->assertForbidden();

        $this->assertSame('pending', $txn->fresh()->status);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    // ───────────────────────────── deposit page / toggles ─────────────────────────────

    public function test_deposit_page_shows_the_company_account_when_configured(): void
    {
        $this->setting('bank_transfer_enabled', true);
        $this->companyAccount();
        [$user] = $this->member();

        $this->actingAs($user)->get(route('user.wallet.deposit'))
            ->assertOk()
            ->assertSee(route('user.wallet.deposit.bank-bill'), false);

        // เลขบัญชีโชว์พร้อมยอดเฉพาะในหน้าบิล (กันลูกค้าโอนยอดกลมก่อนได้ยอดจริง)
        $this->actingAs($user)->post(route('user.wallet.deposit.bank-bill'), ['amount' => 500])->assertRedirect();
        $bill = PaymentTransaction::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('bank_transfer', $bill->payment_method);
        $this->assertGreaterThan(500.0, (float) $bill->amount);
        $this->assertLessThan(501.0, (float) $bill->amount);
        $this->actingAs($user)->get(route('user.wallet.topup.status', $bill->transaction_id))
            ->assertOk()
            ->assertSee('123-4-55514-6')
            ->assertSee('บริษัท เอ็กแมน เอนเตอร์ไพรส์ จำกัด')
            ->assertSee(number_format((float) $bill->amount, 2))
            ->assertSee(route('user.wallet.topup.slip', $bill->transaction_id), false);
    }

    public function test_slip_on_a_unique_amount_bill_credits_once_and_survives_the_cleanup(): void
    {
        $this->ready();
        $this->slipOk();
        [$user, $wallet] = $this->member();

        // กดซ้ำยอดเดิม = บิลเดิม ยอดไม่เปลี่ยน
        $this->actingAs($user)->post(route('user.wallet.deposit.bank-bill'), ['amount' => 500]);
        $this->actingAs($user)->post(route('user.wallet.deposit.bank-bill'), ['amount' => 500]);
        $this->assertSame(1, PaymentTransaction::count());
        $bill = PaymentTransaction::firstOrFail();

        // คนอื่นแนบสลิปใส่บิลนี้ไม่ได้
        [$other] = $this->member();
        $this->actingAs($other)->post(route('user.wallet.topup.slip', $bill->transaction_id), ['slip' => $this->slipFile()])->assertNotFound();

        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Bus::fake();
        $this->actingAs($user)->post(route('user.wallet.topup.slip', $bill->transaction_id), ['slip' => $this->slipFile()])
            ->assertSessionHas('success');
        $bill->refresh();
        $this->assertSame('bank_transfer_slip', $bill->payment_method);
        $this->assertNull($bill->expired_at);

        // ยอดจองหมดเวลา → บิลที่แนบสลิปแล้วต้องไม่ถูกยกเลิก
        \App\Models\UniquePaymentAmount::where('transaction_id', $bill->id)->update(['expires_at' => now()->subMinute()]);
        app(\App\Services\SmsPaymentService::class)->cleanup();
        $this->assertSame('pending', $bill->fresh()->status);

        $this->assertSame(WalletSlipAutoApprover::APPROVED, $this->check($bill->fresh())['decision']);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
        app(\App\Services\Payment\PaymentService::class)->completePayment($bill->fresh());
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
    }

    public function test_bank_transfer_is_hidden_and_refused_without_a_company_account(): void
    {
        $this->setting('bank_transfer_enabled', true);
        [$user, $wallet] = $this->member();

        $this->assertNull(app(CompanyBankAccount::class)->resolve());
        $this->actingAs($user)->get(route('user.wallet.deposit'))
            ->assertOk()
            ->assertDontSee(route('user.wallet.deposit.bank-transfer'), false)
            ->assertDontSee('ไม่ได้ระบุเลขบัญชี');

        $this->actingAs($user)->post(route('user.wallet.deposit.bank-transfer'), ['amount' => 500, 'slip' => $this->slipFile()])
            ->assertSessionHas('error');
        $this->assertSame(0, PaymentTransaction::count());
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_admin_sees_a_warning_when_bank_transfer_is_on_without_an_account(): void
    {
        $this->setting('bank_transfer_enabled', true);
        $admin = User::factory()->create(['role' => 'admin']);
        Wallet::factory()->create(['user_id' => $admin->id, 'balance' => 0, 'status' => 'active']);

        $this->actingAs($admin)->get(route('user.wallet.deposit'))
            ->assertOk()
            ->assertSee('ช่องทางโอนธนาคารถูกซ่อนจากลูกค้า');
    }

    public function test_switches_are_honoured_on_every_topup_path(): void
    {
        [$user] = $this->member();

        // โอนธนาคารปิด → API มือถือไม่รับ
        $this->setting('bank_transfer_enabled', false);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/wallet/topup', ['amount' => 500, 'payment_method' => 'bank_transfer'])
            ->assertStatus(400);

        // พร้อมเพย์ปิด → POST ฝากเงินพร้อมเพย์ของเว็บไม่สร้างบิล
        $this->setting('promptpay_enabled', false);
        $this->actingAs($user)->post(route('user.wallet.deposit.promptpay'), ['amount' => 100])
            ->assertSessionHas('error');
        $this->assertSame(0, PaymentTransaction::where('user_id', $user->id)->count());
    }

    public function test_verify_endpoint_reports_the_real_status(): void
    {
        [$user] = $this->member();
        [$other] = $this->member();
        $pending = $this->slipBill($user, 500);

        $this->actingAs($user)->get(route('user.wallet.deposit.verify', 'PRE-NOT-REAL'))
            ->assertSessionHas('error');
        $this->actingAs($user)->get(route('user.wallet.deposit.verify', $pending->transaction_id))
            ->assertRedirect(route('user.wallet.topup.status', $pending->transaction_id))
            ->assertSessionMissing('success');
        // บิลของคนอื่นห้ามเห็น
        $this->actingAs($other)->get(route('user.wallet.deposit.verify', $pending->transaction_id))
            ->assertSessionHas('error');
    }
}
