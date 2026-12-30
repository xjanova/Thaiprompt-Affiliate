<?php

namespace Tests\Feature\Payment;

use App\Models\PaymentBankAccount;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use App\Services\AdminApp\WorkAlerts\WorkAlertCatalog;
use App\Services\Payment\CompanyBankAccount;
use App\Services\Payment\ReceivingAccountWatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 👂 (2026-12-30) บัญชีรับเงินที่ไม่มีมือถือได้ยิน: ลูกค้าถูกขอสลิปทันที และแอดมินรู้ตัว
 */
class ReceivingAccountWatchTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['smschecker.enabled' => true, 'smschecker.auto_confirm_matched' => true, 'smschecker.quiet_account_days' => 7]);
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminAppWorld();
        parent::tearDown();
    }

    private function account(string $bank, string $number, array $attrs = []): PaymentBankAccount
    {
        return PaymentBankAccount::create($attrs + [
            'bank_code' => $bank, 'bank_name' => 'ธนาคารทดสอบ '.$bank, 'account_number' => $number, 'account_name' => 'บริษัท ทดสอบ จำกัด',
            'is_active' => true, 'is_default' => false, 'sms_checker_enabled' => true,
        ]);
    }

    private function phone(int $minutesAgo = 1): SmsCheckerDevice
    {
        $device = SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-'.Str::random(8), 'device_name' => 'มือถือรับเงิน', 'platform' => 'android', 'status' => 'active',
            'api_key' => SmsCheckerDevice::generateApiKey(), 'secret_key' => SmsCheckerDevice::generateSecretKey(),
        ]);
        $device->forceFill(['last_active_at' => now()->subMinutes($minutesAgo)])->save();

        return $device;
    }

    private function heard(SmsCheckerDevice $phone, string $bank, ?string $account = null, ?string $party = null, int $daysAgo = 0): void
    {
        $row = SmsPaymentNotification::create([
            'device_id' => $phone->device_id, 'bank' => $bank, 'type' => 'credit', 'amount' => 5, 'account_number' => $account,
            'sender_or_receiver' => $party, 'sms_timestamp' => now(), 'nonce' => Str::random(12), 'status' => 'pending',
        ]);
        $row->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
    }

    private function state(PaymentBankAccount $account): string
    {
        return app(ReceivingAccountWatch::class)->check($account->bank_code, $account->account_number)['state'];
    }

    public function test_a_phone_that_hears_another_account_of_the_same_bank_is_not_listening_to_this_one(): void
    {
        $company = $this->account('SCB', '111-2-34567-8', ['is_default' => true]);
        $other = $this->account('SCB', '999-0-04769-0');
        $phone = $this->phone();
        $this->assertSame(ReceivingAccountWatch::NEVER, $this->state($company));

        $this->heard($phone, 'SCB', '4769');

        $this->assertSame(ReceivingAccountWatch::OK, $this->state($other), 'ธนาคารปิดหลักสุดท้ายไว้ก็ต้องจับคู่ได้');
        $this->assertSame(ReceivingAccountWatch::NEVER, $this->state($company));
        $this->assertTrue(app(ReceivingAccountWatch::class)->check('SCB', $company->account_number)['other_accounts']);
        $this->assertFalse(app(CompanyBankAccount::class)->smsListening(), 'ห้ามบอกลูกค้าให้รอเงินที่ไม่มีใครเห็น');
        $this->assertTrue(app(CompanyBankAccount::class)->smsListening($other));

        $this->heard($phone, 'SCB', 'xxxxxx5678');
        $this->assertSame(ReceivingAccountWatch::OK, $this->state($company), 'ได้ยินบัญชีนี้ครั้งแรก = กลับมาเอง');
        $this->assertTrue(app(CompanyBankAccount::class)->smsListening());
    }

    public function test_old_app_messages_carry_our_account_after_the_payers_name(): void
    {
        $mine = $this->account('SCB', '111-2-34567-8');
        $other = $this->account('SCB', '999-0-04769-0');

        // แอปรุ่นเก่าใส่เลขของผู้โอนเป็นบัญชีเรา
        $this->heard($this->phone(), 'SCB', '1234', 'KTB / xxxxxx1234 เข้าบัญชี xxxxxx5678');

        $this->assertSame(ReceivingAccountWatch::OK, $this->state($mine));
        $this->assertSame(ReceivingAccountWatch::NEVER, $this->state($other));
    }

    public function test_messages_without_an_account_number_still_count_for_the_bank(): void
    {
        $account = $this->account('KBANK', '123-4-55514-6');
        $this->heard($this->phone(), 'KBANK', '');

        $this->assertSame(ReceivingAccountWatch::OK, $this->state($account));
    }

    public function test_a_lost_phone_and_a_quiet_account_are_told_apart(): void
    {
        $account = $this->account('KBANK', '123-4-55514-6');
        $phone = $this->phone();
        $this->heard($phone, 'KBANK', '5514', daysAgo: 8);
        $watch = app(ReceivingAccountWatch::class);

        $this->assertSame(ReceivingAccountWatch::QUIET, $this->state($account));
        $this->assertSame([$account->id], $watch->needsAttention());
        $this->assertTrue(app(CompanyBankAccount::class)->smsListening($account), 'เงียบเพราะไม่มีใครโอนก็ได้ ลูกค้ายังรอได้');

        $this->heard($phone, 'KBANK', '5514');
        $this->assertSame([], $watch->needsAttention());

        // หลับไปครู่เดียว: ลูกค้าถูกขอสลิป แต่ยังไม่ปลุกแอดมิน
        $phone->forceFill(['last_active_at' => now()->subMinutes(45)])->save();
        $this->assertSame(ReceivingAccountWatch::OFFLINE, $this->state($account));
        $this->assertFalse(app(CompanyBankAccount::class)->smsListening($account));
        $this->assertSame([], $watch->needsAttention());

        $phone->forceFill(['last_active_at' => now()->subHours(3)])->save();
        $this->assertSame([$account->id], $watch->needsAttention());
    }

    public function test_the_admin_app_lists_only_accounts_that_should_be_heard(): void
    {
        $silent = $this->account('SCB', '111-2-34567-8');
        $this->account('SCB', '222-2-34567-9', ['is_active' => false]);
        $this->account('BBL', '333-2-34567-9', ['sms_checker_enabled' => false]);
        $fine = $this->account('KBANK', '123-4-55514-6', ['is_default' => true, 'sms_checker_enabled' => false]);
        $this->heard($this->phone(), 'KBANK', '5514');

        $box = app(WorkAlertCatalog::class)->read('bank_alerts_silent', now());
        $this->assertSame(['i'.$silent->id => (string) $silent->id], $box['items']);
        $this->assertSame(1, $box['count']);
        $body = WorkAlertCatalog::message('bank_alerts_silent', $box, [])['body'];
        $this->assertStringNotContainsString('34567', $body, 'ขึ้นหน้าจอล็อก ห้ามมีเลขบัญชี');

        config(['smschecker.enabled' => false]);
        $this->assertSame(0, app(WorkAlertCatalog::class)->read('bank_alerts_silent', now())['count']);
        config(['smschecker.enabled' => true]);

        $fine->update(['is_default' => false]);
        SmsPaymentNotification::query()->delete();
        $this->assertSame(1, app(WorkAlertCatalog::class)->read('bank_alerts_silent', now())['count'], 'บัญชีที่ไม่ใช้ SMS Checker ไม่ต้องเตือน');
    }

    public function test_the_bank_account_page_shows_what_each_account_hears(): void
    {
        $this->account('KBANK', '123-4-55514-6', ['is_default' => true]);
        $phone = $this->phone();
        $this->heard($phone, 'KBANK', '5514');
        $page = fn () => $this->withoutVite()->actingAs($this->makeSuperAdmin())->get(route('admin.payment-bank-accounts.index'))->assertOk();

        $page()->assertSee('ได้รับแจ้งเงินเข้า')->assertDontSee('บัญชีที่เงินเข้าแล้วเว็บอาจไม่เห็น');

        $this->account('SCB', '111-2-34567-8');
        $this->heard($phone, 'SCB', '4769');
        $page()->assertSee('ไม่มีแจ้งเงินเข้า')->assertSee('30 วันนี้มีแต่ของบัญชีอื่นในธนาคารนี้')
            ->assertSee('มี 1 บัญชีที่เงินเข้าแล้วเว็บอาจไม่เห็น');
    }
}
