<?php

namespace Tests\Feature\Wallet;

use App\Exceptions\PayoutAccountNotVerifiedException;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\PayoutAccountVerificationService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesShopWallet;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🏦 ถอนเงินได้เฉพาะบัญชีรับเงินที่แอดมินยืนยันหน้าสมุดบัญชีแล้ว (กฎเจ้าของ 2026-12-21)
 *
 * กติกาที่ต้องจริง:
 * - บัญชียังไม่ยืนยัน → ถอนไม่ได้ทุกเส้นทาง (service / เว็บสมาชิก / ร้านค้า / API แอป) เงินไม่ถูกกัน
 * - บัญชียืนยันแล้ว → ถอนได้ · ปิดสวิตช์ withdraw_require_verified_bank → ถอนได้ทุกบัญชีเหมือนเดิม
 * - แก้เลขบัญชี/ธนาคาร/ชื่อบัญชีของบัญชีที่ยืนยันแล้ว → กลับเป็นรอตรวจ
 * - แอดมินยืนยัน/ตีกลับได้ (ผู้ใช้ได้แจ้งเตือนในกล่อง) · สมาชิกทั่วไป/แอดมินตรวจบัญชีตัวเอง ทำไม่ได้
 * - ลูกค้าตั้ง is_verified เองไม่ได้ (ทั้งเว็บและ API)
 *
 * @group wallet
 */
class WithdrawVerifiedBankTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;
    use UsesShopWallet;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Cache::flush();
    }

    // =====================================================================
    // ตัวช่วย
    // =====================================================================

    private function member(string $role = 'user'): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'email' => 'member.'.Str::lower(Str::random(8)).'@example.com',
        ]);
        $user->forceFill(['kyc_status' => 'approved'])->save();

        return $user->fresh();
    }

    private function fund(User $user, float $balance = 500, ?string $pin = null): void
    {
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $fill = ['balance' => $balance, 'status' => 'active'];
        if ($pin !== null) {
            $fill['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
        }
        $wallet->forceFill($fill)->save();
    }

    private function balance(User $user): float
    {
        return (float) app(WalletService::class)->getOrCreateWallet($user)->fresh()->balance;
    }

    private function bankAccount(User $user, bool $verified = false, bool $withProof = true): PaymentMethod
    {
        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer',
            'name' => 'บัญชีหลัก',
            'account_name' => 'สมชาย ใจดี',
            'account_number' => '1234567890',
            'bank_name' => 'ธนาคารกสิกรไทย',
            'is_active' => true,
            'is_default' => true,
        ]);

        if ($withProof) {
            app(PayoutAccountVerificationService::class)->storeProof($method, UploadedFile::fake()->image('book.jpg', 600, 400));
        }
        if ($verified) {
            $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();
        }

        return $method->fresh();
    }

    private function setRequireVerified(bool $on): void
    {
        WalletSetting::updateOrCreate(
            ['key' => PayoutAccountVerificationService::SETTING_KEY],
            ['group' => 'general', 'value' => $on ? '1' : '0', 'type' => 'boolean', 'label' => 'ถอนเฉพาะบัญชีที่ยืนยันแล้ว', 'is_active' => true]
        );
        Cache::forget('wallet_settings');
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin->fresh();
    }

    // =====================================================================
    // ด่านถอนเงิน
    // =====================================================================

    public function test_migration_adds_the_switch_turned_on(): void
    {
        // รัน up() ตรง ๆ — ทั้งชุดเทสต์มีไฟล์อื่นล้างตาราง wallet_settings ทิ้ง (TRUNCATE commit ทันที)
        // จึงพึ่งแถวที่ migrate ไว้ตอนเริ่มไม่ได้ (คอลัมน์มีอยู่แล้ว safeAddColumn/safeAddIndex จึงไม่รัน DDL)
        $migration = require database_path('migrations/2026_12_21_120000_add_verification_columns_to_payment_methods.php');
        WalletSetting::where('key', PayoutAccountVerificationService::SETTING_KEY)->delete();

        $migration->up();
        $this->assertDatabaseHas('wallet_settings', ['key' => 'withdraw_require_verified_bank', 'value' => '1']);
        $this->assertTrue(PayoutAccountVerificationService::requiredForWithdrawal());

        // แอดมินปิดไว้แล้ว รันซ้ำต้องไม่ทับค่าเดิม
        WalletSetting::where('key', PayoutAccountVerificationService::SETTING_KEY)->update(['value' => '0']);
        $migration->up();
        $this->assertSame(1, WalletSetting::where('key', PayoutAccountVerificationService::SETTING_KEY)->count());
        $this->assertSame('0', WalletSetting::where('key', PayoutAccountVerificationService::SETTING_KEY)->value('value'));
    }

    public function test_service_blocks_unverified_account_and_keeps_the_money(): void
    {
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: false);

        try {
            app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);
            $this->fail('บัญชียังไม่ยืนยันต้องถอนไม่ได้');
        } catch (PayoutAccountNotVerifiedException $e) {
            $this->assertStringContainsString('ยังไม่ผ่านการยืนยัน', $e->getMessage());
            $this->assertSame('pending', $e->state);
        }

        $this->assertSame(500.0, $this->balance($user), 'เงินต้องไม่ถูกกัน');
        $this->assertSame(0, WithdrawalRequest::count());
    }

    public function test_account_without_proof_tells_user_to_upload(): void
    {
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: false, withProof: false);

        $this->expectException(PayoutAccountNotVerifiedException::class);
        $this->expectExceptionMessage('อัปโหลดรูปหน้าสมุดบัญชี');
        app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);
    }

    public function test_verified_account_can_withdraw(): void
    {
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: true);

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);

        $this->assertSame('pending', $request->status);
        $this->assertSame(300.0, $this->balance($user));
        $this->assertSame('1234567890', $request->payment_details['account_number']);
    }

    public function test_switch_off_allows_unverified_account(): void
    {
        $this->setRequireVerified(false);
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: false);

        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);

        $this->assertSame('pending', $request->status);
    }

    public function test_web_member_withdraw_is_blocked_for_unverified_account(): void
    {
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: false);

        $this->actingAs($user)
            ->from(route('user.wallet.withdraw'))
            ->post(route('user.wallet.withdraw.submit'), ['amount' => '200', 'payment_method_id' => $method->id])
            ->assertRedirect(route('user.wallet.withdraw'))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'ยังไม่ผ่านการยืนยัน'));

        $this->assertSame(500.0, $this->balance($user));
        $this->assertSame(0, WithdrawalRequest::count());
    }

    public function test_web_withdraw_page_shows_status_and_disables_unverified_account(): void
    {
        $user = $this->member();
        $this->fund($user);
        $this->bankAccount($user, verified: false);

        $this->withoutVite()->actingAs($user)->get(route('user.wallet.withdraw'))
            ->assertOk()
            ->assertSee('บัญชีรับเงินยังไม่ผ่านการยืนยัน')
            ->assertSee('รอตรวจสอบ');
    }

    public function test_seller_withdraw_is_blocked_for_unverified_account(): void
    {
        [$seller] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved', 'email' => 'seller.'.$seller->id.'@example.com'])->save();
        $seller = $seller->fresh();
        $this->setShopBalance($seller, 500);
        $method = $this->bankAccount($seller, verified: false);

        $this->actingAs($seller)
            ->from(route('seller.wallet.withdraw'))
            ->post(route('seller.wallet.withdraw.submit'), ['amount' => '200', 'payment_method_id' => $method->id])
            ->assertRedirect(route('seller.wallet.withdraw'))
            ->assertSessionHasErrors(['amount' => PayoutAccountVerificationService::NOT_VERIFIED_MESSAGE]);

        $this->assertSame(500.0, $this->shopBalance($seller));
    }

    public function test_api_withdraw_returns_bank_not_verified_without_using_a_pin_attempt(): void
    {
        $user = $this->member();
        $this->fund($user, 500, '482913');
        $method = $this->bankAccount($user, verified: false);

        Sanctum::actingAs($user);
        $this->withHeader('Idempotency-Key', 'bank-gate-1')
            ->postJson('/api/v1/wallet/withdraw', ['amount' => 200, 'payment_method_id' => $method->id, 'pin' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'BANK_NOT_VERIFIED')
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.payment_method_id', $method->id);

        $wallet = app(WalletService::class)->getOrCreateWallet($user)->fresh();
        $this->assertSame(0, (int) $wallet->failed_attempts, 'บัญชียังไม่ยืนยันต้องไม่กินจำนวนครั้ง PIN');
        $this->assertSame(500.0, (float) $wallet->balance);
    }

    public function test_api_lists_verification_status_and_keeps_old_keys(): void
    {
        $user = $this->member();
        $method = $this->bankAccount($user, verified: false, withProof: false);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/wallet/bank-accounts')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $method->id)
            ->assertJsonPath('data.items.0.is_verified', false)
            ->assertJsonPath('data.items.0.verification_status', 'needs_proof')
            ->assertJsonPath('data.items.0.has_proof', false)
            ->assertJsonPath('data.items.0.can_withdraw', false)
            ->assertJsonStructure(['data' => ['items' => [['id', 'type', 'bank_name', 'account_name', 'account_number_masked', 'account_last4', 'is_default', 'is_verified']]]]);

        // ส่งรูปผ่านแอป → รอตรวจ
        $this->post('/api/v1/wallet/bank-accounts/'.$method->id.'/proof', [
            'verification_proof' => UploadedFile::fake()->image('book.png', 500, 300),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.has_proof', true);
    }

    // =====================================================================
    // แก้ข้อมูลบัญชี / ตั้งสถานะเอง
    // =====================================================================

    public function test_changing_account_number_resets_verification(): void
    {
        $user = $this->member();
        $method = $this->bankAccount($user, verified: true);
        $oldProof = $method->verification_proof_path;
        Storage::disk('local')->assertExists($oldProof);

        $method->update(['account_number' => '9999999999']);
        $method->refresh();

        $this->assertFalse($method->is_verified);
        $this->assertSame('pending', $method->verification_status);
        $this->assertNull($method->verification_proof_path, 'รูปเดิมพิสูจน์เลขบัญชีใหม่ไม่ได้');
        $this->assertSame('needs_proof', $method->verification_state);
        Storage::disk('local')->assertMissing($oldProof);

        // เปลี่ยนแค่ค่าเริ่มต้น/ชื่อเรียก ไม่ใช่ข้อมูลปลายทาง → ไม่ล้างการยืนยัน
        $other = $this->bankAccount($this->member(), verified: true);
        $other->update(['name' => 'ชื่อเรียกใหม่', 'is_default' => true]);
        $this->assertTrue($other->fresh()->is_verified);
    }

    public function test_client_cannot_self_verify_on_web_or_api(): void
    {
        $user = $this->member();
        $this->fund($user, 500, '482913');

        $this->actingAs($user)->post(route('user.wallet.payment-method.store'), [
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'สมชาย ใจดี',
            'account_number' => '123-4-56789-0', 'bank_name' => 'ธนาคารกสิกรไทย',
            'verification_proof' => UploadedFile::fake()->image('book.jpg', 600, 400),
            'is_verified' => '1', 'verification_status' => 'verified', 'verified_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $web = PaymentMethod::where('user_id', $user->id)->firstOrFail();
        $this->assertFalse($web->is_verified);
        $this->assertSame('pending', $web->verification_state, 'ส่งรูปแล้ว รอแอดมินตรวจ');

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/wallet/bank-accounts', [
            'type' => 'promptpay', 'account_name' => 'สมชาย ใจดี', 'account_number' => '0812345678',
            'pin' => '482913', 'is_verified' => true, 'verification_status' => 'verified',
        ])->assertCreated()->assertJsonPath('data.is_verified', false)->assertJsonPath('data.verification_status', 'needs_proof');
    }

    public function test_web_add_account_requires_a_proof_photo(): void
    {
        $user = $this->member();

        $this->actingAs($user)->post(route('user.wallet.payment-method.store'), [
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'สมชาย',
            'account_number' => '1234567890', 'bank_name' => 'ธนาคารกสิกรไทย',
        ])->assertSessionHasErrors('verification_proof');

        $this->assertSame(0, PaymentMethod::where('user_id', $user->id)->count());
    }

    // =====================================================================
    // แอดมินตรวจ
    // =====================================================================

    public function test_admin_can_verify_and_user_gets_an_in_app_notification(): void
    {
        $admin = $this->superAdmin();
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: false);

        $this->withoutVite()->actingAs($admin)->get(route('admin.payout-accounts.index'))
            ->assertOk()
            ->assertSee('สมชาย ใจดี');
        $this->actingAs($admin)->get(route('admin.payout-accounts.proof', $method->id))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.verify', $method->id), [
                'fingerprint' => PayoutAccountVerificationService::fingerprint($method),
            ])
            ->assertSessionHas('success');

        $method->refresh();
        $this->assertTrue($method->is_verified);
        $this->assertSame('verified', $method->verification_status);
        $this->assertSame($admin->id, (int) $method->verified_by);
        $this->assertTrue(Notification::where('user_id', $user->id)->where('title', 'บัญชีรับเงินผ่านการยืนยันแล้ว')->exists());

        // ยืนยันแล้ว → ถอนได้
        $this->assertSame('pending', app(WithdrawalService::class)->createWithdrawalRequest($user->fresh(), 200, $method->id)->status);
    }

    public function test_admin_can_reject_with_reason_and_user_can_resubmit(): void
    {
        $admin = $this->superAdmin();
        $user = $this->member();
        $method = $this->bankAccount($user, verified: false);

        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.reject', $method->id), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.reject', $method->id), [
                'reason' => 'ชื่อบัญชีไม่ตรงกับชื่อที่ยืนยันตัวตน',
                'fingerprint' => PayoutAccountVerificationService::fingerprint($method),
            ])
            ->assertSessionHas('success');

        $method->refresh();
        $this->assertSame('rejected', $method->verification_state);
        $this->assertSame('ชื่อบัญชีไม่ตรงกับชื่อที่ยืนยันตัวตน', $method->rejection_reason);
        $this->assertTrue(Notification::where('user_id', $user->id)->where('title', 'บัญชีรับเงินไม่ผ่านการตรวจสอบ')->exists());

        // ผู้ใช้ส่งรูปใหม่ → กลับเข้าคิวรอตรวจ
        $this->actingAs($user)
            ->post(route('user.wallet.payment-method.proof', $method->id), [
                'verification_proof' => UploadedFile::fake()->image('book2.jpg', 600, 400),
            ])->assertSessionHas('success');
        $this->assertSame('pending', $method->fresh()->verification_state);
    }

    public function test_stale_fingerprint_is_refused(): void
    {
        $admin = $this->superAdmin();
        $user = $this->member();
        $method = $this->bankAccount($user, verified: false);
        $seen = PayoutAccountVerificationService::fingerprint($method);

        // ผู้ใช้ส่งรูปใหม่ระหว่างที่แอดมินเปิดหน้าอยู่
        app(PayoutAccountVerificationService::class)->storeProof($method->fresh(), UploadedFile::fake()->image('new.jpg', 600, 400));

        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.verify', $method->id), ['fingerprint' => $seen])
            ->assertSessionHas('error');
        $this->assertFalse($method->fresh()->is_verified);
    }

    public function test_verify_without_fingerprint_is_refused(): void
    {
        $admin = $this->superAdmin();
        $method = $this->bankAccount($this->member(), verified: false);

        // ยิง POST เองโดยไม่ส่ง fingerprint = ข้ามด่านกันข้อมูลเปลี่ยนระหว่างตรวจไม่ได้
        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.verify', $method->id))
            ->assertSessionHasErrors('fingerprint');
        $this->assertFalse($method->fresh()->is_verified);
    }

    public function test_non_admin_and_unprivileged_admin_cannot_verify(): void
    {
        $user = $this->member();
        $method = $this->bankAccount($user, verified: false);

        // สมาชิกทั่วไป — ถูก role middleware กันก่อนถึง controller
        $member = $this->member();
        $this->actingAs($member)->post(route('admin.payout-accounts.verify', $method->id));
        $this->assertFalse($method->fresh()->is_verified);

        // แอดมินที่ไม่มีสิทธิ์ approve_withdrawals
        $plainAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($plainAdmin)->post(route('admin.payout-accounts.verify', $method->id))->assertForbidden();
        $this->assertFalse($method->fresh()->is_verified);
    }

    public function test_admin_cannot_verify_own_account(): void
    {
        $admin = $this->superAdmin();
        $method = $this->bankAccount($admin, verified: false);

        $this->actingAs($admin)
            ->post(route('admin.payout-accounts.verify', $method->id), [
                'fingerprint' => PayoutAccountVerificationService::fingerprint($method),
            ])
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'ของตัวเอง'));
        $this->assertFalse($method->fresh()->is_verified);
    }

    public function test_existing_pending_withdrawal_is_untouched_when_account_is_revoked(): void
    {
        $admin = $this->superAdmin();
        $user = $this->member();
        $this->fund($user);
        $method = $this->bankAccount($user, verified: true);
        $request = app(WithdrawalService::class)->createWithdrawalRequest($user, 200, $method->id);

        app(PayoutAccountVerificationService::class)->reject($method, $admin, 'เพิกถอนเพื่อทดสอบ');

        $this->assertSame('pending', $request->fresh()->status, 'คำขอที่สร้างไปแล้วไม่ถูกแตะ');
        $this->expectException(PayoutAccountNotVerifiedException::class);
        app(WithdrawalService::class)->createWithdrawalRequest($user->fresh(), 100, $method->id);
    }
}
