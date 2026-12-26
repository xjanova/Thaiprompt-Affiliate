<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceCommission;
use App\Models\MarketplaceOrder;
use App\Models\User;
use App\Models\WalletDebt;
use App\Services\Marketplace\LazadaConversionSyncService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * audit: ลาซาด้ายกเลิกออเดอร์ → ค่าคอมที่จ่ายแล้วถูกดึงคืน (หักกระเป๋า/หนี้) ที่อนุมัติแล้วถูกยกเลิก
 */
class LazadaCancelledConversionReversalTest extends TestCase
{
    use RefreshDatabase;

    private MarketplaceAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('marketplace_platforms')->insert(['id' => 1, 'name' => 'Lazada', 'slug' => 'lazada', 'created_at' => now(), 'updated_at' => now()]);
        $accountId = DB::table('marketplace_accounts')->insertGetId([
            'platform_id' => 1, 'account_name' => 'LZ', 'app_key' => 'k', 'app_secret' => 's',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->account = MarketplaceAccount::findOrFail($accountId);
    }

    private function service(bool $verified = true): LazadaConversionSyncService
    {
        $service = new LazadaConversionSyncService;
        $prop = new \ReflectionProperty($service, 'mappingVerified');
        $prop->setAccessible(true);
        $prop->setValue($service, $verified);

        return $service;
    }

    private function sync(LazadaConversionSyncService $service, string $status): array
    {
        $summary = $service->emptySummary();
        $method = new \ReflectionMethod($service, 'processRow');
        $method->setAccessible(true);
        $method->invokeArgs($service, [$this->account, [
            'orderId' => 'LZ-1001', 'commission' => 50, 'orderAmount' => 1000,
            'settlementStatus' => $status, 'orderTime' => now()->subDays(3)->toDateTimeString(), 'currency' => 'THB',
        ], &$summary]);

        return $summary;
    }

    /** @return array{0: MarketplaceOrder, 1: MarketplaceCommission, 2: User} */
    private function world(string $commissionStatus, float $walletBalance): array
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $walletBalance])->save();

        $order = MarketplaceOrder::create([
            'account_id' => $this->account->id, 'platform_id' => 1, 'external_order_id' => 'LZ-1001',
            'order_number' => 'LZ-1001', 'subtotal' => 1000, 'total_amount' => 1000, 'currency' => 'THB',
            'commission_amount' => 50, 'net_commission' => 50, 'affiliate_user_id' => $user->id,
            'commission_status' => $commissionStatus === 'paid' ? 'paid' : 'approved',
        ]);
        $commission = new MarketplaceCommission;
        $commission->forceFill([
            'user_id' => $user->id, 'order_id' => $order->id, 'platform_id' => 1, 'commission_type' => 'direct',
            'order_amount' => 1000, 'commission_rate' => 5, 'commission_amount' => 50, 'net_commission' => 50,
            'currency' => 'THB', 'status' => $commissionStatus, 'paid_at' => $commissionStatus === 'paid' ? now() : null,
        ])->save();

        return [$order, $commission, $user];
    }

    public function test_paid_commission_is_clawed_back_from_the_wallet_once(): void
    {
        [$order, $commission, $user] = $this->world('paid', 30);
        $service = $this->service();

        $summary = $this->sync($service, 'cancelled');

        $this->assertSame(1, $summary['reversed']);
        $this->assertSame('cancelled', $commission->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->commission_status);
        $this->assertEqualsWithDelta(0.0, (float) $user->wallet()->first()->balance, 0.001, 'หักเท่าที่มี ไม่ติดลบ');
        $debt = WalletDebt::where('source_type', LazadaConversionSyncService::REVERSAL_SOURCE)->where('source_id', $commission->id)->first();
        $this->assertNotNull($debt);
        $this->assertEqualsWithDelta(20.0, (float) $debt->remaining_amount, 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $commission->fresh()->net_commission, 0.001, 'ตัวเลขหลักฐานไม่ถูกแก้');

        // sync ซ้ำ → ไม่ดึงซ้ำ
        $again = $this->sync($service, 'cancelled');
        $this->assertSame(0, $again['reversed']);
        $this->assertSame(1, WalletDebt::count());
    }

    public function test_approved_commission_is_cancelled_without_touching_the_wallet(): void
    {
        [$order, $commission, $user] = $this->world('approved', 100);

        $this->sync($this->service(), 'refunded');

        $this->assertSame('cancelled', $commission->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->commission_status);
        $this->assertEqualsWithDelta(100.0, (float) $user->wallet()->first()->balance, 0.001);
        $this->assertSame(0, WalletDebt::count());
    }

    public function test_nothing_is_reversed_while_the_field_mapping_is_unverified(): void
    {
        [$order, $commission, $user] = $this->world('paid', 100);

        $this->sync($this->service(false), 'cancelled');

        $this->assertSame('paid', $commission->fresh()->status);
        $this->assertSame('paid', $order->fresh()->commission_status);
        $this->assertEqualsWithDelta(100.0, (float) $user->wallet()->first()->balance, 0.001);
    }
}
