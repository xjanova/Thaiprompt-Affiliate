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

    public function test_live_key_fields_show_live_keys_while_test_mode_is_on(): void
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
