<?php

namespace Tests\Feature\Admin;

use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * บั๊กฟอร์มการเงินหลังบ้านที่พบตอนเปลี่ยนหน้าตา
 *
 * - กดบันทึกเกตเวย์แล้วคีย์ที่ฟอร์มไม่ได้ส่งมาถูกล้างเป็น null
 * - เปิดโหมดทดสอบแล้วช่องคีย์จริงแสดงคีย์ทดสอบ พอกดบันทึกคีย์จริงหาย
 * - คีย์ลับถูกพิมพ์ลง HTML (เจ้าของสั่งซ่อน 2026-12-22: บอกแค่ว่าตั้งค่าแล้ว เว้นว่าง = ใช้คีย์เดิม)
 * - หน้าสถิติ Cashback แสดง 0 ตลอดเพราะ service ไม่ส่งคีย์ที่หน้าอ่าน
 */
class AdminFinanceFormFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
    }

    private function gateway(string $code, array $attributes = []): PaymentGateway
    {
        $gateway = PaymentGateway::where('code', $code)->first() ?? new PaymentGateway(['code' => $code, 'name' => $code, 'slug' => $code]);
        $gateway->fill($attributes + ['name' => $code])->save();

        return $gateway->fresh();
    }

    public function test_saving_gateway_keeps_keys_the_form_does_not_send(): void
    {
        // เกตเวย์ที่ใช้ฟอร์มกลาง ไม่มีช่องคีย์เลย
        $thaiepay = $this->gateway('thaiepay', ['credentials' => ['merchant_id' => 'M-1', 'secret_key' => 'keep-me']]);
        $this->actingAs($this->admin)
            ->put(route('admin.payment-gateways.update', $thaiepay), ['name' => 'ThaiePay'])
            ->assertSessionHasNoErrors();
        $this->assertSame('keep-me', $thaiepay->fresh()->credentials['secret_key']);

        // ฟอร์มโอนธนาคารไม่มีช่อง bank_code แต่ช่องอื่นต้องแก้ได้ และค่าว่างที่ส่งมายังล้างได้
        $bank = $this->gateway('bank_transfer', ['credentials' => ['bank_name' => 'เดิม', 'bank_code' => '014', 'branch' => 'สาขาเดิม']]);
        $this->actingAs($this->admin)->put(route('admin.payment-gateways.update', $bank), [
            'credentials' => ['bank_name' => 'ใหม่', 'account_number' => '0000000000', 'account_name' => 'ทดสอบ', 'branch' => ''],
        ]);
        $saved = $bank->fresh()->credentials;
        $this->assertSame('014', $saved['bank_code']);
        $this->assertSame('ใหม่', $saved['bank_name']);
        $this->assertNull($saved['branch']);
    }

    public function test_public_key_fields_show_live_keys_while_test_mode_is_on(): void
    {
        $stripe = $this->gateway('stripe', [
            'test_mode' => true,
            'credentials' => ['api_key' => 'live-value-a', 'secret_key' => 'live-value-b'],
            'test_credentials' => ['api_key' => 'trial-value-a', 'secret_key' => 'trial-value-b'],
        ]);

        $html = $this->actingAs($this->admin)->get(route('admin.payment-gateways.edit', $stripe))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="credentials\[api_key\]"[^>]*value="live-value-a"/s', $html);
        $this->assertMatchesRegularExpression('/name="test_credentials\[api_key\]"[^>]*value="trial-value-a"/s', $html);
    }

    /** คีย์ลับสมมติครบทุกช่องของช่องทางนั้น + ค่าสาธารณะ */
    private function fakeKeys(string $code): array
    {
        $keys = [];
        foreach (PaymentGateway::SECRET_KEYS[$code] as $key) {
            $keys[$key] = "fake-hidden-{$code}-{$key}";
        }

        return $keys;
    }

    public function test_secret_keys_never_reach_the_browser(): void
    {
        foreach (array_keys(PaymentGateway::SECRET_KEYS) as $code) {
            $gateway = $this->gateway($code, [
                'test_mode' => true,
                'credentials' => $this->fakeKeys($code),
                'test_credentials' => ['api_key' => 'fake-shown', 'secret_key' => "fake-hidden-{$code}-trial"],
            ]);

            $html = $this->actingAs($this->admin)->get(route('admin.payment-gateways.edit', $gateway))->assertOk()->getContent();
            $this->assertStringNotContainsString('fake-hidden', $html, $code);
            $this->assertStringNotContainsString((string) $gateway->getRawOriginal('credentials'), $html, $code);
            $this->assertStringNotContainsString('fake-hidden', $gateway->toJson(), $code);
            $this->assertStringNotContainsString('fake-hidden', $this->postJson(route('admin.payment-gateways.test', $gateway))->getContent(), $code);
        }

        $this->assertStringNotContainsString('fake-hidden', $this->get(route('admin.payment-gateways.index'))->assertOk()->getContent());
    }

    public function test_edit_page_says_whether_each_secret_is_set(): void
    {
        $stripe = $this->gateway('stripe', ['credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'fake-hidden']]);
        $html = $this->actingAs($this->admin)->get(route('admin.payment-gateways.edit', $stripe))->assertOk()->getContent();

        // Secret Key ตั้งแล้ว (ไม่บังคับกรอกซ้ำ + มีปุ่มลบ) ส่วน Webhook Secret และคีย์ทดสอบยังไม่ตั้ง
        $this->assertSame(1, substr_count($html, 'เว้นว่างไว้ = ใช้คีย์เดิม'));
        $this->assertStringContainsString('value="credentials.secret_key"', $html);
        $this->assertStringNotContainsString('value="credentials.webhook_secret"', $html);
        preg_match('/<input[^>]*name="credentials\[secret_key\]"[^>]*>/s', $html, $input);
        $this->assertDoesNotMatchRegularExpression('/\s(value|required)\b/', $input[0]);
    }

    public function test_saving_with_blank_secrets_keeps_every_saved_key(): void
    {
        foreach (array_keys(PaymentGateway::SECRET_KEYS) as $code) {
            $keys = $this->fakeKeys($code);
            foreach ([null, '', '   ', '••••••••', '********', ['x']] as $blank) {
                $gateway = $this->gateway($code, ['credentials' => $keys]);
                $this->actingAs($this->admin)->put(route('admin.payment-gateways.update', $gateway), [
                    'is_active' => 1, 'credentials' => array_map(fn () => $blank, $keys),
                ])->assertSessionHas('success');

                $saved = $gateway->fresh()->credentials;
                foreach ($keys as $key => $value) {
                    $this->assertSame($value, $saved[$key], "{$code}.{$key} เมื่อส่ง ".json_encode($blank));
                }
            }
        }

        // คีย์ทดสอบใช้กติกาเดียวกัน
        $stripe = $this->gateway('stripe', ['test_credentials' => ['api_key' => 'pk_trial', 'secret_key' => 'fake-trial']]);
        $this->put(route('admin.payment-gateways.update', $stripe), [
            'test_mode' => 1, 'test_credentials' => ['api_key' => 'pk_trial_new', 'secret_key' => ''],
        ])->assertSessionHas('success');
        $this->assertSame(['api_key' => 'pk_trial_new', 'secret_key' => 'fake-trial'], $stripe->fresh()->test_credentials);
    }

    public function test_entering_a_new_secret_changes_only_that_field(): void
    {
        $stripe = $this->gateway('stripe', [
            'credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'old-secret', 'webhook_secret' => 'old-webhook'],
            'test_credentials' => ['api_key' => 'pk_trial', 'secret_key' => 'old-trial'],
        ]);
        $this->actingAs($this->admin)->put(route('admin.payment-gateways.update', $stripe), [
            'credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'new-secret', 'webhook_secret' => ''],
        ])->assertSessionHas('success');

        $this->assertSame(['api_key' => 'pk_fake', 'secret_key' => 'new-secret', 'webhook_secret' => 'old-webhook'], $stripe->fresh()->credentials);
        $this->assertSame(['api_key' => 'pk_trial', 'secret_key' => 'old-trial'], $stripe->fresh()->test_credentials);
    }

    public function test_a_secret_is_removed_only_by_its_own_button(): void
    {
        $stripe = $this->gateway('stripe', ['credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'fake-secret', 'webhook_secret' => 'fake-webhook']]);
        $url = route('admin.payment-gateways.secret.destroy', $stripe);

        // ช่องที่ไม่ใช่คีย์ลับ / ชื่อมั่ว ลบไม่ได้
        foreach (['credentials.api_key', 'fees.deposit_fee_amount', 'credentials', ''] as $field) {
            $this->actingAs($this->admin)->delete($url, ['field' => $field])->assertSessionHas('error');
        }
        $this->actingAs(User::factory()->create(['role' => 'user']))->delete($url, ['field' => 'credentials.webhook_secret']);
        $this->assertCount(3, $stripe->fresh()->credentials);

        $this->actingAs($this->admin)->delete($url, ['field' => 'credentials.webhook_secret'])->assertSessionHas('success');
        $this->assertSame(['api_key' => 'pk_fake', 'secret_key' => 'fake-secret'], $stripe->fresh()->credentials);
    }

    public function test_failed_save_does_not_leak_keys_to_the_page_or_the_log(): void
    {
        $stripe = $this->gateway('stripe', ['credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'old-secret']]);
        $lines = [];
        \Illuminate\Support\Facades\Log::listen(function ($log) use (&$lines) {
            $lines[] = $log->message.json_encode($log->context);
        });
        $cipher = null;
        PaymentGateway::updating(function (PaymentGateway $g) use (&$cipher) {
            $cipher = $g->getAttributes()['credentials'];
            throw new \Illuminate\Database\QueryException('mysql', 'update payment_gateways set credentials = ?', [$cipher], new \PDOException('gone away'));
        });

        $this->actingAs($this->admin)->put(route('admin.payment-gateways.update', $stripe), [
            'credentials' => ['api_key' => 'pk_fake', 'secret_key' => 'typed-secret'],
        ])->assertSessionHas('error', 'บันทึกไม่สำเร็จ ยังใช้ค่าเดิมอยู่ กรุณาลองใหม่');

        $all = implode("\n", $lines).json_encode(session()->all());
        $this->assertNotNull($cipher);
        $this->assertStringContainsString('gone away', $all);
        $this->assertStringNotContainsString('typed-secret', $all);
        $this->assertStringNotContainsString(substr($cipher, 0, 40), $all);
        PaymentGateway::flushEventListeners();
    }

    public function test_cashback_statistics_show_real_numbers_including_the_last_day(): void
    {
        $member = User::factory()->create(['name' => 'ผู้รับเงินคืนทดสอบ']);
        $wallet = app(WalletService::class)->getOrCreateWallet($member);
        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id, 'user_id' => $member->id, 'transaction_id' => 'CB-TEST-1',
            'type' => 'deposit', 'amount' => 45.50, 'balance_before' => 0, 'balance_after' => 45.50,
            'currency' => 'THB', 'description' => 'Cash Back', 'reference_type' => 'cashback', 'reference_id' => 77,
            'status' => 'completed', 'created_at' => '2026-03-10 18:30:00',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.cashback.statistics', ['start_date' => '2026-03-01', 'end_date' => '2026-03-10']))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total_orders'] === 1
                && (float) $stats['total_cashback'] === 45.5
                && $stats['monthly_trend']['2026-03']['count'] === 1
                && $stats['top_users'][0]['name'] === 'ผู้รับเงินคืนทดสอบ')
            ->assertSee('ผู้รับเงินคืนทดสอบ');
    }
}
