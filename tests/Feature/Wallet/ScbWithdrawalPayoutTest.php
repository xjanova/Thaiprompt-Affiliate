<?php

namespace Tests\Feature\Wallet;

use App\Jobs\ProcessWithdrawalPayoutJob;
use App\Models\BankPayoutSetting;
use App\Models\Notification;
use App\Models\User;
use App\Models\WithdrawalPayout;
use App\Models\WithdrawalRequest;
use App\Services\Payout\ScbPayoutClient;
use App\Services\Payout\WithdrawalPayoutService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\ThaiBankCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🏦 โอนเงินถอนผ่าน SCB API (2026-12-21) — เจ้าของสั่ง "ทำระบบให้รองรับ เหลือแค่นำ API มากรอก"
 *
 * กติกาเงินที่ต้องจริง:
 * - SCB ยืนยันสำเร็จ → คำขอถอนเป็น "โอนแล้ว" ครั้งเดียว ผู้ใช้ได้แจ้งเตือน
 * - initiate ล้ม (ยังไม่ตัดเงิน) → รายการโอนล้ม คำขอยังรอโอน สั่งใหม่ได้
 * - confirm ตอบไม่ชัด → ห้ามยิง confirm/โอนซ้ำ ห้ามตีกลับคืนเงิน ห้ามปิดด้วยสลิป จน inquiry ได้ผล
 * - inquiry ล้ม → ปลดล็อก ตีกลับคืนเงินได้
 * - โอนอัตโนมัติเฉพาะเมื่อเปิดไว้และยอดไม่เกินเพดาน · ความลับเก็บแบบเข้ารหัส
 *
 * @group wallet
 */
class ScbWithdrawalPayoutTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '*/v1/oauth/token';

    private const INITIATE = '*/v1/payment/transfer/fcd/credit/initiate';

    private const CONFIRM = '*/v1/payment/transfer/fcd/credit/confirm';

    private const INQUIRY = '*/v1/payment/transfer/fcd/inquiry';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    // =====================================================================
    // ตัวช่วย
    // =====================================================================

    /**
     * ค่าเริ่มต้น = เงินจริง (production) ที่ผ่านปุ่มทดสอบแล้ว — Sandbox ไม่ปิดคำขอถอนจริง (2026-12-22)
     */
    private function configure(array $overrides = []): BankPayoutSetting
    {
        $settings = BankPayoutSetting::current();
        $settings->fill(array_merge([
            'is_enabled' => true,
            'auto_payout_on_approve' => false,
            'environment' => 'production',
            'cert_path' => 'bank-payout/test.crt',
            'key_path' => 'bank-payout/test.key',
            'last_test_ok' => true,
            'max_auto_amount' => 1000,
            'max_auto_daily_amount' => 5000,
            'api_key' => 'key-'.Str::random(6),
            'api_secret' => 'secret-'.Str::random(6),
            'corporate_id' => 'CORP001',
            'payer_account_no' => '1112223334',
            'payer_bank_code' => '014',
        ], $overrides))->save();

        return $settings->fresh();
    }

    private function member(): User
    {
        $user = User::factory()->create(['role' => 'user', 'email' => 'm.'.Str::lower(Str::random(8)).'@example.com']);
        $user->forceFill(['kyc_status' => 'approved'])->save();

        return $user->fresh();
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin->fresh();
    }

    /**
     * คำขอถอนที่กันเงินจากกระเป๋าแล้ว (ยอด 500 ค่าธรรมเนียม 10 สุทธิ 490)
     */
    private function withdrawal(string $status = 'approved', array $details = []): WithdrawalRequest
    {
        $user = $this->member();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => 0, 'status' => 'active'])->save();

        $details = array_merge([
            'type' => 'bank_transfer',
            'name' => 'บัญชีหลัก',
            'account_name' => 'สมชาย ใจดี',
            'account_number' => '123-4-56789-0',
            'bank_name' => 'ธนาคารกสิกรไทย',
        ], $details);

        // บัญชีรับเงินที่ยืนยันแล้ว ข้อมูลชุดเดียวกับคำขอ (กฎ 2026-12-22: บัญชีไม่ยืนยันอนุมัติไม่ได้)
        $method = $user->paymentMethods()->create(collect($details)->only(['type', 'name', 'account_name', 'account_number', 'bank_name'])->all() + ['is_active' => true]);
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return WithdrawalRequest::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'payment_method_id' => $method->id,
            'amount' => 500,
            'fee' => 10,
            'tax' => 0,
            'net_amount' => 490,
            'currency' => 'THB',
            'status' => $status,
            'payment_type' => $details['type'],
            'payment_details' => $details,
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }

    private function tokenOk(): array
    {
        return ['status' => ['code' => 1000, 'description' => 'Success'], 'data' => ['accessToken' => 'tok-123', 'tokenType' => 'Bearer', 'expiresIn' => 1800]];
    }

    private function ok(array $data = []): array
    {
        return ['status' => ['code' => 1000, 'description' => 'Success'], 'data' => $data];
    }

    private function inquiryStatus(string $status, array $extra = []): array
    {
        return $this->ok(array_merge(['tokenizerId' => 'TKZ-1', 'status' => $status, 'tranAmount' => ['amount' => 490.00, 'currency' => 'THB']], $extra));
    }

    /**
     * เรียกแล้วต้อง throw — คืนข้อความ error (ไม่ throw = เทสต์ล้ม)
     */
    private function errorOf(callable $fn): string
    {
        try {
            $fn();
        } catch (\Exception $e) {
            return $e->getMessage();
        }
        $this->fail('คาดว่าต้องถูกปฏิเสธ แต่ทำสำเร็จ');
    }

    private function countCalls(string $suffix): int
    {
        return collect(Http::recorded())->filter(fn ($pair) => str_ends_with(parse_url($pair[0]->url(), PHP_URL_PATH), $suffix))->count();
    }

    // =====================================================================
    // โอนสำเร็จ
    // =====================================================================

    public function test_successful_transfer_completes_the_withdrawal_once(): void
    {
        $this->configure();
        $w = $this->withdrawal();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
        ]);

        $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $this->superAdmin());

        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, $payout->status);
        $this->assertSame((int) $w->id, (int) $payout->active_withdrawal_id, 'โอนสำเร็จต้องคงล็อกไว้ตลอด');
        $this->assertSame('TKZ-1', $payout->tokenizer_id);
        $this->assertLessThanOrEqual(25, strlen($payout->partner_transaction_id));

        $w->refresh();
        $this->assertSame('completed', $w->status);
        $this->assertNotNull($w->transfer_completed_at);
        $this->assertStringContainsString($payout->partner_transaction_id, (string) $w->transfer_note);
        $this->assertSame($payout->id, $w->metadata['bank_payout']['payout_id'] ?? null);

        // ส่งปลายทาง = รหัสธนาคาร 3 หลัก + เลขบัญชีตัวเลขล้วน · ยอด = ยอดสุทธิ · ต้นทาง = บัญชีบริษัท
        Http::assertSent(function (HttpRequest $request) {
            if (! str_ends_with($request->url(), '/credit/initiate')) {
                return false;
            }
            $body = $request->data();

            return $body['payee']['accountInfo'] === ['accountNo' => '1234567890', 'bankCode' => '004']
                && (float) $body['tranAmount']['amount'] === 490.0
                && $body['payer']['accountInfo']['accountNo'] === '1112223334'
                && $body['corporateId'] === 'CORP001'
                && $request->hasHeader('Authorization', 'Bearer tok-123')
                && strlen($request->header('requestUId')[0] ?? '') === 32;
        });

        $this->assertTrue(Notification::where('user_id', $w->user_id)->where('title', 'การถอนเงินเสร็จสมบูรณ์')->exists());

        // สั่งซ้ำไม่ได้ (คำขอปิดแล้ว)
        $this->expectExceptionMessage('อนุมัติแล้ว รอโอน');
        app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $this->superAdmin());
    }

    // =====================================================================
    // initiate ล้ม = ยังไม่ตัดเงิน → สั่งใหม่ได้
    // =====================================================================

    public function test_initiate_rejection_fails_safely_and_can_be_retried(): void
    {
        $this->configure();
        $w = $this->withdrawal();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::sequence()
                ->push(['status' => ['code' => 8101, 'description' => 'Invalid Destination Account Number']], 409)
                ->push($this->ok(['tokenizerId' => 'TKZ-2'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-2'])),
        ]);

        $first = app(WithdrawalPayoutService::class)->start($w, 'manual', $this->superAdmin());

        $this->assertSame(WithdrawalPayout::STATUS_FAILED, $first->status);
        $this->assertNull($first->active_withdrawal_id);
        $this->assertStringContainsString('Invalid Destination Account Number', (string) $first->error_message);
        $this->assertSame(0, $this->countCalls('/credit/confirm'), 'initiate ล้มต้องไม่ confirm');
        $this->assertSame('approved', $w->fresh()->status);

        $second = app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $this->superAdmin());
        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, $second->status);
        $this->assertSame('completed', $w->fresh()->status);
    }

    // =====================================================================
    // confirm ไม่ชัด → ห้ามโอนซ้ำ ห้ามคืนเงิน จน inquiry ได้ผล
    // =====================================================================

    public function test_unclear_confirm_blocks_refund_and_retry_until_inquiry_says_completed(): void
    {
        $this->configure();
        $w = $this->withdrawal();
        $admin = $this->superAdmin();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
            self::CONFIRM => Http::response(['status' => ['code' => 9900, 'description' => 'API Request Timeout']], 504),
            self::INQUIRY => Http::sequence()
                ->push($this->inquiryStatus('CONFIRM_PROCESSING'))
                ->push($this->inquiryStatus('CONFIRM_COMPLETED')),
        ]);

        $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $admin);
        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->status);
        $this->assertSame('approved', $w->fresh()->status);

        // ตีกลับคืนเงิน / ปิดด้วยสลิป / สั่งโอนซ้ำ — ทำไม่ได้ระหว่างรอผล
        $this->assertStringContainsString('SCB', $this->errorOf(fn () => app(WithdrawalService::class)->rejectWithdrawal($w->fresh(), $admin, 'บัญชีผิด')));
        $this->assertStringContainsString('SCB', $this->errorOf(fn () => app(WithdrawalService::class)->completeWithdrawal($w->fresh(), $admin, null, 'โอนเอง')));
        $this->assertStringContainsString('มีรายการโอน', $this->errorOf(fn () => app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $admin)));
        $this->assertSame(0.0, (float) $w->wallet->fresh()->balance, 'ต้องไม่คืนเงินเข้ากระเป๋า');

        // รอบถามสถานะ (คำสั่งตามเวลา) ได้ผลสำเร็จ
        WithdrawalPayout::whereKey($payout->id)->update(['updated_at' => now()->subMinutes(6)]);
        $this->artisan('payouts:reconcile')->assertSuccessful();

        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, $payout->fresh()->status);
        $this->assertSame('completed', $w->fresh()->status);
        $this->assertSame(1, $this->countCalls('/credit/confirm'), 'confirm ต้องยิงครั้งเดียว');
        $this->assertSame(1, $this->countCalls('/credit/initiate'));
    }

    public function test_bank_reported_failure_releases_lock_so_admin_can_refund(): void
    {
        $this->configure();
        $w = $this->withdrawal();
        $admin = $this->superAdmin();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
            self::CONFIRM => Http::response(['status' => ['code' => 8101, 'description' => 'Business Error']], 409),
            self::INQUIRY => Http::response($this->inquiryStatus('CONFIRM_FAILED', ['code' => '182', 'description' => 'Account Not Found'])),
        ]);

        $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $admin);

        // ก่อนครบ 45 นาที สถานะของ SCB ยังไม่สิ้นสุด → ต้องล็อกไว้ก่อน
        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->status);
        $this->assertSame((int) $w->id, (int) $payout->active_withdrawal_id);
        $this->assertStringContainsString('Account Not Found', (string) $payout->error_message);
        $this->assertStringContainsString('SCB', $this->errorOf(fn () => app(WithdrawalService::class)->rejectWithdrawal($w->fresh(), $admin, 'ลองตีกลับ')));

        $this->travel(46)->minutes();
        $payout = app(WithdrawalPayoutService::class)->reconcile($payout->fresh());
        $this->assertSame(WithdrawalPayout::STATUS_FAILED, $payout->status);
        $this->assertNull($payout->active_withdrawal_id);
        $this->assertTrue(Notification::where('user_id', $admin->id)->where('title', 'โอนเงินถอนผ่าน SCB ต้องตรวจ')->exists());

        app(WithdrawalService::class)->rejectWithdrawal($w->fresh(), $admin, 'บัญชีปลายทางไม่มีอยู่');
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertSame(500.0, (float) $w->wallet->fresh()->balance, 'คืนเงินเต็มยอดที่กันไว้');
    }

    public function test_initiated_but_never_confirmed_is_failed_after_the_confirm_window(): void
    {
        $this->configure();
        $w = $this->withdrawal();

        $payout = WithdrawalPayout::create([
            'withdrawal_request_id' => $w->id,
            'active_withdrawal_id' => $w->id,
            'partner_transaction_id' => 'TPTEST'.Str::upper(Str::random(10)),
            'tokenizer_id' => 'TKZ-9',
            'status' => WithdrawalPayout::STATUS_INITIATED,
            'amount' => 490,
            'payee_bank_code' => '004',
            'payee_account_no' => '1234567890',
            'initiated_at' => now()->subMinutes(20),
        ]);
        WithdrawalPayout::whereKey($payout->id)->update(['updated_at' => now()->subMinutes(20)]);

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INQUIRY => Http::response($this->inquiryStatus('INITIATE_COMPLETED')),
        ]);

        $this->artisan('payouts:reconcile')->assertSuccessful();

        $payout->refresh();
        $this->assertSame(WithdrawalPayout::STATUS_FAILED, $payout->status);
        $this->assertSame('not_confirmed', $payout->error_code);
        $this->assertSame('approved', $w->fresh()->status);
        $this->assertSame(0, $this->countCalls('/credit/confirm'), 'ห้าม confirm ย้อนหลัง');
    }

    public function test_confirm_already_sent_is_never_auto_failed_even_if_bank_still_says_initiated(): void
    {
        $this->configure();
        $w = $this->withdrawal();
        $admin = $this->superAdmin();

        // confirm ส่งออกไปแล้ว (confirmed_at มีค่า) แต่ไม่รู้ผล — เช่น timeout / โปรเซสตายกลางทาง
        $payout = WithdrawalPayout::create([
            'withdrawal_request_id' => $w->id,
            'active_withdrawal_id' => $w->id,
            'partner_transaction_id' => 'TPTEST'.Str::upper(Str::random(10)),
            'tokenizer_id' => 'TKZ-8',
            'status' => WithdrawalPayout::STATUS_PROCESSING,
            'environment' => 'production',
            'amount' => 490,
            'payee_bank_code' => '004',
            'payee_account_no' => '1234567890',
            'initiated_at' => now()->subMinutes(20),
            'confirmed_at' => now()->subMinutes(20),
        ]);
        WithdrawalPayout::whereKey($payout->id)->update(['updated_at' => now()->subMinutes(20)]);

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INQUIRY => Http::response($this->inquiryStatus('INITIATE_COMPLETED')),
        ]);

        $this->artisan('payouts:reconcile')->assertSuccessful();
        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->fresh()->status, 'ส่ง confirm แล้ว ห้ามปิดเป็นล้มเอง');
        $this->assertSame($w->id, $payout->fresh()->active_withdrawal_id);
        $this->assertStringContainsString('SCB', $this->errorOf(fn () => app(WithdrawalService::class)->rejectWithdrawal($w->fresh(), $admin, 'ลองตีกลับ')));

        // เกิน 60 นาที → แจ้งแอดมินให้ตรวจเอง แต่ยังไม่ปิดผลเอง
        WithdrawalPayout::whereKey($payout->id)->update(['initiated_at' => now()->subMinutes(70), 'updated_at' => now()->subMinutes(10)]);
        $this->artisan('payouts:reconcile')->assertSuccessful();
        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->fresh()->status);
        $this->assertTrue(Notification::where('user_id', $admin->id)->where('title', 'โอนเงินถอนผ่าน SCB ต้องตรวจ')->exists());
    }

    public function test_confirm_is_recorded_as_sent_before_the_bank_call(): void
    {
        $this->configure();
        $w = $this->withdrawal();
        $admin = $this->superAdmin();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-2'])),
            self::CONFIRM => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'),
            self::INQUIRY => Http::response($this->inquiryStatus('CONFIRM_PROCESSING')),
        ]);

        $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $admin);

        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->status);
        $this->assertNotNull($payout->confirmed_at, 'ต้องบันทึกว่าส่ง confirm แล้วก่อนยิงจริง');
        $this->assertSame('approved', $w->fresh()->status);
    }

    public function test_reconcile_skips_inquiry_when_environment_was_switched(): void
    {
        $this->configure(['environment' => 'sandbox']);
        $w = $this->withdrawal();

        $payout = WithdrawalPayout::create([
            'withdrawal_request_id' => $w->id,
            'active_withdrawal_id' => $w->id,
            'partner_transaction_id' => 'TPTEST'.Str::upper(Str::random(10)),
            'tokenizer_id' => 'TKZ-7',
            'status' => WithdrawalPayout::STATUS_PROCESSING,
            'environment' => 'production',
            'amount' => 490,
            'initiated_at' => now()->subMinutes(5),
            'confirmed_at' => now()->subMinutes(5),
        ]);

        Http::fake();
        app(WithdrawalPayoutService::class)->reconcile($payout);

        Http::assertNothingSent();
        $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->fresh()->status);
    }

    public function test_reconcile_command_does_nothing_without_open_payouts(): void
    {
        Http::fake();

        $this->artisan('payouts:reconcile')->assertSuccessful();

        Http::assertNothingSent();
    }

    // =====================================================================
    // ปลายทางที่ API ใช้ไม่ได้
    // =====================================================================

    public function test_unsupported_payee_is_recorded_as_failed_without_calling_the_bank(): void
    {
        $this->configure();
        Http::fake();

        $phonePromptPay = $this->withdrawal('approved', ['type' => 'promptpay', 'bank_name' => 'พร้อมเพย์', 'account_number' => '0812345678']);
        $payout = app(WithdrawalPayoutService::class)->start($phonePromptPay, 'manual', $this->superAdmin());
        $this->assertSame(WithdrawalPayout::STATUS_FAILED, $payout->status);
        $this->assertStringContainsString('เลขบัตรประชาชน', (string) $payout->error_message);

        $unknownBank = $this->withdrawal('approved', ['bank_name' => 'ธนาคารที่ไม่มีจริง']);
        $payout = app(WithdrawalPayoutService::class)->start($unknownBank, 'manual', $this->superAdmin());
        $this->assertSame(WithdrawalPayout::STATUS_FAILED, $payout->status);
        $this->assertStringContainsString('รหัสธนาคาร', (string) $payout->error_message);

        Http::assertNothingSent();

        // พร้อมเพย์เลขบัตรประชาชน → proxy CID
        $cid = $this->withdrawal('approved', ['type' => 'promptpay', 'bank_name' => 'พร้อมเพย์', 'account_number' => '1-1037-00123-45-6']);
        $this->assertSame(
            ['ok' => true, 'proxy_type' => 'CID', 'proxy_id' => '1103700123456'],
            app(WithdrawalPayoutService::class)->resolvePayee($cid)
        );
    }

    public function test_bank_name_to_code_mapping(): void
    {
        $this->assertSame('014', ThaiBankCodes::resolve(null, 'ธนาคารไทยพาณิชย์'));
        $this->assertSame('004', ThaiBankCodes::resolve(null, 'ธนาคารกสิกรไทย'));
        $this->assertSame('002', ThaiBankCodes::resolve(null, 'ธนาคารกรุงเทพ'));
        $this->assertSame('006', ThaiBankCodes::resolve(null, 'ธนาคารกรุงไทย'));
        $this->assertSame('025', ThaiBankCodes::resolve(null, 'ธนาคารกรุงศรีอยุธยา'));
        $this->assertSame('011', ThaiBankCodes::resolve(null, 'ธนาคารทหารไทยธนชาต'));
        $this->assertSame('030', ThaiBankCodes::resolve(null, 'ธนาคารออมสิน'));
        $this->assertSame('034', ThaiBankCodes::resolve(null, 'ธนาคารเพื่อการเกษตรและสหกรณ์การเกษตร'));
        $this->assertSame('073', ThaiBankCodes::resolve(null, 'ธนาคารแลนด์ แอนด์ เฮ้าส์'));
        $this->assertSame('070', ThaiBankCodes::resolve(null, 'ธนาคารไอซีบีซี (ไทย)'));
        $this->assertSame('004', ThaiBankCodes::resolve('KBANK', 'อะไรก็ได้'));
        $this->assertSame('014', ThaiBankCodes::resolve('014', null));
        $this->assertNull(ThaiBankCodes::resolve('999', null));
        $this->assertNull(ThaiBankCodes::resolve(null, ''));
    }

    // =====================================================================
    // โอนอัตโนมัติหลังอนุมัติ
    // =====================================================================

    public function test_approval_queues_auto_payout_only_when_enabled_and_under_the_cap(): void
    {
        $admin = $this->superAdmin();

        // ปิดโอนอัตโนมัติ → ไม่ส่ง
        Bus::fake([ProcessWithdrawalPayoutJob::class]);
        $this->configure(['auto_payout_on_approve' => false]);
        app(WithdrawalService::class)->approveWithdrawal($this->withdrawal('pending'), $admin);
        Bus::assertNotDispatchedAfterResponse(ProcessWithdrawalPayoutJob::class);

        // เปิด + ยอดสุทธิ 490 เกินเพดาน 400 → ไม่ส่ง
        $this->configure(['auto_payout_on_approve' => true, 'max_auto_amount' => 400]);
        app(WithdrawalService::class)->approveWithdrawal($this->withdrawal('pending'), $admin);
        Bus::assertNotDispatchedAfterResponse(ProcessWithdrawalPayoutJob::class);

        // เปิด + ไม่เกินเพดาน → ส่งหลังตอบหน้าเว็บ
        $this->configure(['auto_payout_on_approve' => true, 'max_auto_amount' => 1000]);
        $w = $this->withdrawal('pending');
        app(WithdrawalService::class)->approveWithdrawal($w, $admin);
        Bus::assertDispatchedAfterResponse(ProcessWithdrawalPayoutJob::class, fn ($job) => $job->withdrawalId === $w->id && $job->trigger === 'auto');
    }

    public function test_auto_payout_waits_for_the_approval_transaction_to_commit(): void
    {
        Bus::fake([ProcessWithdrawalPayoutJob::class]);
        $this->configure(['auto_payout_on_approve' => true]);
        $w = $this->withdrawal('pending');

        try {
            DB::transaction(function () use ($w) {
                app(WithdrawalService::class)->approveWithdrawal($w, $this->superAdmin());
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('pending', $w->fresh()->status);
        Bus::assertNotDispatchedAfterResponse(ProcessWithdrawalPayoutJob::class);
    }

    public function test_disabled_or_incomplete_settings_refuse_to_start(): void
    {
        Http::fake();
        $w = $this->withdrawal();

        $this->configure(['is_enabled' => false]);
        $this->assertStringContainsString('ยังไม่ได้เปิด', $this->errorOf(fn () => app(WithdrawalPayoutService::class)->start($w, 'manual', $this->superAdmin())));

        $this->configure(['is_enabled' => true, 'environment' => 'production', 'cert_path' => null, 'key_path' => null]);
        $this->assertStringContainsString('ใบรับรอง', $this->errorOf(fn () => app(WithdrawalPayoutService::class)->start($w, 'manual', $this->superAdmin())));

        Http::assertNothingSent();
        $this->assertSame(0, WithdrawalPayout::count());
    }

    public function test_admin_cannot_pay_out_own_withdrawal(): void
    {
        $this->configure();
        Http::fake();
        $w = $this->withdrawal();

        $this->expectExceptionMessage('ของตัวเอง');
        app(WithdrawalPayoutService::class)->start($w, 'manual', $w->user);
    }

    // =====================================================================
    // หน้าแอดมิน
    // =====================================================================

    public function test_settings_page_encrypts_secrets_and_keeps_them_when_left_blank(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('admin.bank-payout.index'))->assertOk()->assertSee('โอนเงินถอนผ่าน SCB');

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
            'environment' => 'sandbox',
            'api_key' => 'my-api-key-123',
            'api_secret' => 'my-secret-456',
            'corporate_id' => 'CORP9',
            'payer_account_no' => '9876543210',
            'is_enabled' => '1',
            'auto_payout_on_approve' => '1',
            'max_auto_amount' => '5000',
            'max_auto_daily_amount' => '20000',
        ])->assertSessionHas('success');

        $raw = DB::table('bank_payout_settings')->first();
        $this->assertNotSame('my-api-key-123', $raw->api_key, 'ต้องเข้ารหัสในฐานข้อมูล');
        $this->assertStringNotContainsString('my-secret-456', (string) $raw->api_secret);

        $settings = BankPayoutSetting::current();
        $this->assertSame('my-api-key-123', $settings->api_key);
        $this->assertTrue($settings->isReady());
        $this->assertFalse($settings->allowsAutoPayout(100), 'Sandbox ห้ามโอนอัตโนมัติ');

        // เว้นช่องความลับว่าง = คงค่าเดิม
        $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
            'environment' => 'sandbox',
            'api_key' => '',
            'api_secret' => '',
            'corporate_id' => 'CORP9',
            'payer_account_no' => '9876543210',
            'is_enabled' => '1',
        ])->assertSessionHas('success');
        $this->assertSame('my-secret-456', BankPayoutSetting::current()->api_secret);

        // ความลับต้องไม่หลุดไปในหน้าเว็บ
        $this->actingAs($admin)->get(route('admin.bank-payout.index'))->assertOk()->assertDontSee('my-secret-456')->assertDontSee('my-api-key-123');
    }

    public function test_base_url_must_be_an_scb_host(): void
    {
        $admin = $this->superAdmin();

        foreach (['https://evil.example.com/partners', 'https://partners.scb.evil.com', 'http://api.partners.scb/partners', 'https://user@api.partners.scb'] as $bad) {
            $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
                'environment' => 'sandbox',
                'base_url' => $bad,
            ])->assertSessionHasErrors('base_url');
        }
        $this->assertNull(BankPayoutSetting::current()->base_url);

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
            'environment' => 'sandbox',
            'base_url' => 'https://api-uat.partners.scb/partners/sandbox',
        ])->assertSessionHas('success');
        $this->assertSame('https://api-uat.partners.scb/partners/sandbox', BankPayoutSetting::current()->base_url);

        // ค่าเก่าในฐานข้อมูลที่ไม่ใช่โดเมน SCB ต้องไม่ถูกใช้
        BankPayoutSetting::current()->forceFill(['base_url' => 'https://evil.example.com'])->save();
        $this->assertSame(ScbPayoutClient::SANDBOX_BASE_URL, ScbPayoutClient::make()->baseUrl());
    }

    public function test_environment_cannot_switch_while_a_payout_is_open(): void
    {
        $this->configure();
        $admin = $this->superAdmin();
        $w = $this->withdrawal();
        WithdrawalPayout::create([
            'withdrawal_request_id' => $w->id,
            'active_withdrawal_id' => $w->id,
            'partner_transaction_id' => 'TPTEST'.Str::upper(Str::random(10)),
            'tokenizer_id' => 'TKZ-6',
            'status' => WithdrawalPayout::STATUS_PROCESSING,
            'environment' => 'production',
            'amount' => 490,
        ]);

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
            'environment' => 'sandbox',
        ])->assertSessionHas('error');
        $this->assertSame('production', BankPayoutSetting::current()->environment);
    }

    public function test_enabling_with_missing_fields_is_refused(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), [
            'environment' => 'sandbox',
            'is_enabled' => '1',
        ])->assertSessionHas('error');

        $this->assertFalse(BankPayoutSetting::current()->is_enabled);
    }

    public function test_member_cannot_open_settings_or_trigger_payouts(): void
    {
        $member = $this->member();
        $w = $this->withdrawal();

        $page = $this->actingAs($member)->get('/admin/bank-payout');
        $this->assertContains($page->status(), [302, 403], 'สมาชิกทั่วไปต้องเข้าหน้าตั้งค่าไม่ได้');
        $this->assertStringNotContainsString('API Secret', (string) $page->getContent());

        $this->actingAs($member)->post('/admin/withdrawals/'.$w->id.'/bank-payout');
        $this->assertSame(0, WithdrawalPayout::count());
    }

    public function test_admin_button_pays_out_and_shows_history(): void
    {
        $this->configure();
        $admin = $this->superAdmin();
        $w = $this->withdrawal();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-1'])),
        ]);

        $this->actingAs($admin)->get(route('admin.withdrawals.show', $w->id))->assertOk()->assertSee('โอนผ่าน SCB');

        $this->actingAs($admin)
            ->post(route('admin.withdrawals.bank-payout', $w->id))
            ->assertRedirect(route('admin.withdrawals.show', $w->id))
            ->assertSessionHas('success');

        $this->assertSame('completed', $w->fresh()->status);
        $this->actingAs($admin)->get(route('admin.withdrawals.show', $w->id))->assertOk()->assertSee('ประวัติโอนผ่าน SCB')->assertSee('โอนสำเร็จ');
    }

    // =====================================================================
    // 2026-12-22 — ช่องโหว่ที่ตรวจพบก่อนเปิดใช้เงินจริง
    // =====================================================================

    /**
     * รหัสที่แปลว่า "ไม่แน่ใจ" (000 สำเร็จ / 020 รายการซ้ำ / 040 timeout) ห้ามปลดล็อกเอง ไม่ว่าจะรอนานแค่ไหน
     */
    public function test_ambiguous_bank_failure_codes_never_unlock_a_second_transfer(): void
    {
        $this->configure();
        $admin = $this->superAdmin();

        foreach (['000', '020', '040', '9900', ''] as $code) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake([
                self::TOKEN => Http::response($this->tokenOk()),
                self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-A'])),
                self::CONFIRM => Http::response(['status' => ['code' => 9900, 'description' => 'Timeout']], 504),
                self::INQUIRY => Http::response($this->inquiryStatus('CONFIRM_FAILED', ['code' => $code, 'description' => 'x'])),
            ]);
            $w = $this->withdrawal();
            $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $admin);

            $this->travel(70)->minutes();
            $payout = app(WithdrawalPayoutService::class)->reconcile($payout->fresh());

            $this->assertSame(WithdrawalPayout::STATUS_PROCESSING, $payout->status, "รหัส '{$code}' ต้องยังล็อกอยู่");
            $this->assertStringContainsString('มีรายการโอน', $this->errorOf(fn () => app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $admin)));
            $this->assertStringContainsString('SCB', $this->errorOf(fn () => app(WithdrawalService::class)->rejectWithdrawal($w->fresh(), $admin, 'ลองตีกลับ')));
            $this->travelBack();
        }
    }

    public function test_sandbox_transfer_never_closes_or_locks_a_real_withdrawal(): void
    {
        $this->configure(['environment' => 'sandbox']);
        $admin = $this->superAdmin();
        $w = $this->withdrawal();

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-S'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-S'])),
        ]);

        $payout = app(WithdrawalPayoutService::class)->start($w, 'manual', $admin);

        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, $payout->status);
        $this->assertSame('approved', $w->fresh()->status, 'ไม่มีเงินออกจริง คำขอต้องยังรอโอน');
        $this->assertNull($payout->active_withdrawal_id);
        $this->assertFalse(Notification::where('user_id', $w->user_id)->where('title', 'การถอนเงินเสร็จสมบูรณ์')->exists());
        $this->assertDatabaseMissing('platform_transactions', ['source_type' => 'WithdrawalRequest', 'source_id' => $w->id]);

        // เปลี่ยนเป็นเงินจริงแล้วยังโอนคำขอเดิมได้
        $this->configure();
        $real = app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $admin);
        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, $real->status);
        $this->assertSame('completed', $w->fresh()->status);
    }

    public function test_auto_payout_needs_both_caps_a_passed_test_and_stays_under_the_daily_total(): void
    {
        $on = ['auto_payout_on_approve' => true];

        $this->assertFalse($this->configure($on + ['max_auto_amount' => null])->allowsAutoPayout(1), 'เพดานว่างต้องไม่ใช่ "ไม่จำกัด"');
        $this->assertFalse($this->configure($on + ['max_auto_daily_amount' => null])->allowsAutoPayout(1));
        $this->assertFalse($this->configure($on + ['last_test_ok' => null])->allowsAutoPayout(1));
        $this->assertFalse($this->configure($on + ['environment' => 'sandbox'])->allowsAutoPayout(1));

        $settings = $this->configure($on + ['max_auto_amount' => 600, 'max_auto_daily_amount' => 900]);
        $this->assertTrue($settings->allowsAutoPayout(600));
        $this->assertFalse($settings->allowsAutoPayout(600.01));

        // รายการแรก 490 ผ่าน · รายการที่สองรวมเป็น 980 เกิน 900 → ไม่ยิงธนาคาร
        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-D'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-D'])),
        ]);
        $this->assertSame(WithdrawalPayout::STATUS_COMPLETED, app(WithdrawalPayoutService::class)->start($this->withdrawal(), 'auto')->status);

        $second = $this->withdrawal();
        $this->assertStringContainsString('เพดานรวมต่อวัน', $this->errorOf(fn () => app(WithdrawalPayoutService::class)->start($second, 'auto')));
        $this->assertSame('approved', $second->fresh()->status);
        $this->assertSame(1, $this->countCalls('/credit/initiate'));
    }

    public function test_settings_refuse_auto_without_caps_and_production_without_a_passed_test(): void
    {
        $admin = $this->superAdmin();
        $this->configure(['is_enabled' => false, 'last_test_ok' => null]);
        $form = ['environment' => 'production', 'corporate_id' => 'CORP001', 'payer_account_no' => '1112223334', 'is_enabled' => '1'];

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), $form + ['auto_payout_on_approve' => '1'])
            ->assertSessionHasErrors(['max_auto_amount', 'max_auto_daily_amount']);
        $this->actingAs($admin)->post(route('admin.bank-payout.update'), $form + ['auto_payout_on_approve' => '1', 'max_auto_amount' => '500', 'max_auto_daily_amount' => '100'])
            ->assertSessionHasErrors('max_auto_daily_amount');

        $this->actingAs($admin)->post(route('admin.bank-payout.update'), $form)->assertSessionHas('error');
        $this->assertFalse(BankPayoutSetting::current()->is_enabled, 'ยังไม่ผ่านปุ่มทดสอบ ห้ามเปิดเงินจริง');

        // เปลี่ยนคีย์ = ผลทดสอบเดิมใช้ไม่ได้
        BankPayoutSetting::current()->update(['last_test_ok' => true]);
        $this->actingAs($admin)->post(route('admin.bank-payout.update'), $form + ['api_key' => 'new-key-999']);
        $this->assertNull(BankPayoutSetting::current()->last_test_ok);
        $this->assertFalse(BankPayoutSetting::current()->is_enabled);
    }

    public function test_paid_withdrawal_books_fee_and_tax_in_the_platform_ledger_once(): void
    {
        $this->configure();
        $w = $this->withdrawal();
        $w->update(['tax' => 15, 'net_amount' => 475]);

        Http::fake([
            self::TOKEN => Http::response($this->tokenOk()),
            self::INITIATE => Http::response($this->ok(['tokenizerId' => 'TKZ-F'])),
            self::CONFIRM => Http::response($this->ok(['tokenizerId' => 'TKZ-F'])),
        ]);
        app(WithdrawalPayoutService::class)->start($w->fresh(), 'manual', $this->superAdmin());
        app(\App\Services\Wallet\WalletFeeLedger::class)->recordWithdrawal($w->fresh());

        $rows = \App\Models\PlatformTransaction::where('source_type', 'WithdrawalRequest')->where('source_id', $w->id)->get()->keyBy('sub_type');
        $this->assertCount(2, $rows, 'ค่าธรรมเนียม 1 + ภาษี 1 บันทึกซ้ำไม่ได้');
        $this->assertEquals(10.0, (float) $rows['withdrawal_fee']->amount);
        $this->assertEquals(15.0, (float) $rows['withholding_tax']->amount);
        $this->assertSame((int) $w->user_id, (int) $rows['withdrawal_fee']->related_user_id);
        $this->assertNotSame((int) $rows['withdrawal_fee']->platform_wallet_id, (int) $rows['withholding_tax']->platform_wallet_id, 'ภาษีรอนำส่งต้องแยกจากรายได้');
    }
}
