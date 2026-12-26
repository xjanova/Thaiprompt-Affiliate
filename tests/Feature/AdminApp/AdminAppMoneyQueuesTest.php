<?php

namespace Tests\Feature\AdminApp;

use App\Models\OwnerPayout;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\StoreVatRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Kyc\KycDocumentStorage;
use App\Services\PaymentGatewayService;
use App\Services\PayoutAccountVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\Concerns\BuildsApprovalsWorld;
use Tests\TestCase;

/**
 * 💰 คิวเงินในแอปแอดมิน (finance/*) + รายการ "ต้องจัดการตอนนี้" (ops/tasks)
 */
#[Group('admin-app')]
class AdminAppMoneyQueuesTest extends TestCase
{
    use BuildsAdminAppWorld;
    use BuildsApprovalsWorld;
    use RefreshDatabase;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Queue::fake();
        Cache::flush();
        Storage::fake('local');
        Storage::fake(KycDocumentStorage::DISK);
        $this->boss = $this->makeAdmin();
        $this->boss->forceFill(['permissions' => ['approve_withdrawals']])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminAppWorld();
        parent::tearDown();
    }

    public function test_every_money_queue_is_closed_without_the_permission(): void
    {
        $bill = $this->slipBill($this->makeMember());
        $account = $this->account($this->makeMember());
        $vat = $this->vatRequest();
        $payout = $this->ownerPayout($this->makeMember());
        $this->actAs($this->makeAdmin());

        foreach (['topup-slips', "topup-slips/{$bill->id}", "topup-slips/{$bill->id}/slips/1", 'payout-accounts', "payout-accounts/{$account->id}/proof",
            'vat-requests', "vat-requests/{$vat->id}/document", 'owner-payouts'] as $path) {
            $this->getJson("/api/admin/finance/{$path}")->assertForbidden()->assertJsonPath('error_code', 'PERMISSION_DENIED');
        }
        foreach (["topup-slips/{$bill->id}/approve", "topup-slips/{$bill->id}/reject", "topup-slips/{$bill->id}/recheck", "topup-slips/{$bill->id}/resolve-overpay",
            "payout-accounts/{$account->id}/verify", "payout-accounts/{$account->id}/reject", "vat-requests/{$vat->id}/approve", "vat-requests/{$vat->id}/reject",
            "owner-payouts/{$payout->id}/paid", "owner-payouts/{$payout->id}/cancel"] as $path) {
            $this->postJson("/api/admin/finance/{$path}", ['reason' => 'ลองดู', 'registry_checked' => true])->assertForbidden();
        }
        $this->assertSame('pending', $bill->fresh()->status);

        // คนไม่มีสิทธิ์ไม่เห็นคิวเงินในงานตอนนี้ด้วย
        $types = array_column($this->getJson('/api/admin/ops/tasks')->assertOk()->json('data.tasks'), 'type');
        $this->assertSame([], array_intersect($types, ['topup_slips', 'payout_accounts', 'store_vat_requests', 'owner_payouts']));
    }

    public function test_slip_is_seen_then_credited_once(): void
    {
        [$user, $wallet] = $this->memberWithWallet();
        $bill = $this->slipBill($user, 500, ['slip_check' => ['decision' => 'review', 'reason' => 'ยอดไม่ตรง', 'slip_amount' => 450, 'sender_name' => 'นาย ก']]);
        $this->actAs($this->boss);

        $this->getJson('/api/admin/finance/topup-slips')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.data.0.amount', 500.0)->assertJsonPath('data.data.0.slip_amount', 450.0)
            ->assertJsonPath('data.data.0.check.label', 'รอคนตรวจ');

        $detail = $this->getJson("/api/admin/finance/topup-slips/{$bill->id}")->assertOk()->json('data');
        $this->assertCount(1, $detail['slips']);
        $this->assertTrue($detail['actions']['can_decide']);
        $this->get($detail['slips'][0]['image_url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson("/api/admin/finance/topup-slips/{$bill->id}/slips/2")->assertNotFound();

        $url = "/api/admin/finance/topup-slips/{$bill->id}/approve";
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['slips_key' => $detail['slips_key'], 'credit_amount' => 501])->assertStatus(422);
        $this->assertSame('pending', $bill->fresh()->status);

        $this->postJson($url, ['slips_key' => $detail['slips_key'], 'credit_amount' => 450])->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.actions.can_decide', false)
            ->assertJsonPath('data.decided_by', $this->boss->name);
        $this->assertEquals(450, $wallet->fresh()->balance);

        // กดซ้ำ / เครื่องอื่นกดตาม = ไม่เติมซ้ำ
        $this->postJson($url, ['slips_key' => $detail['slips_key']])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/admin/finance/topup-slips/{$bill->id}/reject", ['slips_key' => $detail['slips_key'], 'reason' => 'ไม่ผ่าน'])->assertStatus(409);
        $this->assertEquals(450, $wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('wallet_id', $wallet->id)->where('type', 'deposit')->count());
    }

    public function test_a_newer_slip_must_be_looked_at_before_deciding(): void
    {
        $bill = $this->slipBill($this->makeMember());
        $this->actAs($this->boss);
        $key = $this->getJson("/api/admin/finance/topup-slips/{$bill->id}")->json('data.slips_key');

        // บิลหลายสลิป: ใบเดิมย้ายไป slip_history ใบใหม่อยู่ที่เดิม
        $meta = $bill->metadata;
        Storage::disk('local')->put('bank-transfer-slips/test/new.jpg', 'new');
        $bill->update(['metadata' => ['slip_history' => [['path' => $meta['slip_path'], 'disk' => 'local']], 'slip_path' => 'bank-transfer-slips/test/new.jpg'] + $meta]);

        foreach (['approve' => [], 'reject' => ['reason' => 'ไม่ผ่าน']] as $action => $body) {
            $this->postJson("/api/admin/finance/topup-slips/{$bill->id}/{$action}", ['slips_key' => $key] + $body)
                ->assertStatus(409)->assertJsonPath('error_code', 'NEW_SLIP')->assertJsonCount(2, 'data.slips');
        }
        $this->assertSame('pending', $bill->fresh()->status);

        $fresh = $this->getJson("/api/admin/finance/topup-slips/{$bill->id}")->json('data');
        $this->assertSame('new', $this->get($fresh['slips'][1]['image_url'])->streamedContent());
        $this->postJson("/api/admin/finance/topup-slips/{$bill->id}/reject", ['slips_key' => $fresh['slips_key'], 'reason' => 'สลิปไม่ใช่บัญชีบริษัท'])
            ->assertOk()->assertJsonPath('data.reject_reason', 'สลิปไม่ใช่บัญชีบริษัท');
        $this->assertSame('failed', $bill->fresh()->status);
    }

    public function test_overpaid_bills_leave_the_list_when_settled(): void
    {
        $this->slipBill($this->makeMember(), 100, ['overpay' => ['amount' => 0.5]])->update(['status' => 'completed']);
        $bill = $this->slipBill($this->makeMember(), 100, ['overpay' => ['amount' => 40]]);
        $bill->update(['status' => 'completed']);
        $this->actAs($this->boss);

        $this->getJson('/api/admin/finance/topup-slips?tab=overpaid')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $bill->id)->assertJsonPath('data.data.0.overpay.amount', 40.0);
        $this->postJson("/api/admin/finance/topup-slips/{$bill->id}/resolve-overpay", ['note' => 'คืนแล้ว'])->assertOk()
            ->assertJsonPath('data.overpay.resolved', true);
        $this->getJson('/api/admin/finance/topup-slips?tab=overpaid')->assertJsonPath('data.total', 0);
    }

    public function test_payout_account_is_verified_only_as_the_admin_saw_it(): void
    {
        $account = $this->account($this->makeMember());
        $mine = $this->account($this->boss);
        $this->actAs($this->boss);

        $row = collect($this->getJson('/api/admin/finance/payout-accounts')->assertOk()->assertJsonPath('data.counts.pending', 2)->json('data.data'))->firstWhere('id', $account->id);
        $this->assertSame('pending', $row['status']);
        $this->assertFalse($row['is_mine']);
        $this->get($row['proof_url'])->assertOk();

        // เจ้าของบัญชีเปลี่ยนรูประหว่างที่แอดมินเปิดดูอยู่
        app(PayoutAccountVerificationService::class)->storeProof($account->fresh(), UploadedFile::fake()->image('new.jpg', 500, 400));
        $this->postJson("/api/admin/finance/payout-accounts/{$account->id}/verify", ['fingerprint' => $row['fingerprint']])->assertStatus(409);
        $this->assertFalse((bool) $account->fresh()->is_verified);

        $fresh = PayoutAccountVerificationService::fingerprint($account->fresh());
        $this->postJson("/api/admin/finance/payout-accounts/{$account->id}/reject", ['fingerprint' => $fresh])->assertStatus(422);
        $this->postJson("/api/admin/finance/payout-accounts/{$account->id}/verify", ['fingerprint' => $fresh])->assertOk();
        $this->assertTrue((bool) $account->fresh()->is_verified);
        $this->postJson("/api/admin/finance/payout-accounts/{$mine->id}/verify", ['fingerprint' => PayoutAccountVerificationService::fingerprint($mine)])->assertStatus(409);
    }

    public function test_vat_request_needs_the_registry_check(): void
    {
        $vat = $this->vatRequest();
        $this->actAs($this->boss);

        $this->getJson('/api/admin/finance/vat-requests')->assertOk()->assertJsonPath('data.data.0.tax_id', $vat->tax_id);
        $this->get("/api/admin/finance/vat-requests/{$vat->id}/document")->assertOk();
        $this->postJson("/api/admin/finance/vat-requests/{$vat->id}/approve")->assertStatus(422);
        $this->postJson("/api/admin/finance/vat-requests/{$vat->id}/approve", ['registry_checked' => true])->assertOk();
        $this->assertTrue((bool) $vat->store->fresh()->vat_registered);
        $this->postJson("/api/admin/finance/vat-requests/{$vat->id}/reject", ['reason' => 'เปลี่ยนใจ'])->assertStatus(409);
        $this->assertSame('approved', $vat->fresh()->status);
    }

    public function test_owner_payout_is_decided_once_and_never_by_its_owner(): void
    {
        $payout = $this->ownerPayout($this->makeMember());
        $mine = $this->ownerPayout($this->boss);
        $this->actAs($this->boss);

        $this->getJson('/api/admin/finance/owner-payouts')->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.data.0.net_amount', 970.0);
        $this->postJson("/api/admin/finance/owner-payouts/{$mine->id}/paid")->assertStatus(409);
        $this->postJson("/api/admin/finance/owner-payouts/{$payout->id}/paid")->assertOk();
        $this->postJson("/api/admin/finance/owner-payouts/{$payout->id}/cancel", ['reason' => 'ช้าไป'])->assertStatus(409);
        $this->assertSame('paid', $payout->fresh()->status);
    }

    public function test_wallets_and_withdrawals_tell_which_wallet_and_which_round(): void
    {
        [$user, $personal] = $this->memberWithWallet();
        $market = Wallet::factory()->create(['user_id' => $user->id, 'type' => Wallet::TYPE_MARKET, 'balance' => 700, 'status' => 'active']);
        $method = $this->account($user);
        foreach ([[$personal, now()->addDays(3)], [$market, now()->subDay()]] as [$wallet, $day]) {
            WithdrawalRequest::forceCreate(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'request_id' => 'WD-T-'.$wallet->id, 'amount' => 100, 'fee' => 0,
                'net_amount' => 100, 'payment_method_id' => $method->id, 'payment_type' => 'bank_transfer', 'payment_details' => [], 'status' => 'approved', 'payout_date' => $day->toDateString()]);
        }
        $this->actAs($this->boss);

        $this->getJson('/api/admin/finance/withdrawals?status=approved')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson('/api/admin/finance/withdrawals?status=approved&due=1')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.wallet_type', 'market')->assertJsonPath('data.data.0.is_due', true)
            ->assertJsonPath('data.data.0.wallet_label', 'กระเป๋าร้านตลาดไทยพร้อม');
        $this->getJson('/api/admin/finance/withdrawals?wallet_type=personal')->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.is_due', false);

        $types = collect($this->getJson('/api/admin/finance/wallets/system-stats')->assertOk()->json('data.by_type'))->keyBy('type');
        $this->assertSame(Wallet::TYPES, $types->keys()->all());
        $this->assertEquals(700, $types['market']['balance']);
        $this->assertSame('ทุกวันศุกร์', $types['rider']['payout_days']);
    }

    public function test_tasks_put_urgent_and_oldest_work_first(): void
    {
        $this->actAs($this->boss);
        $this->getJson('/api/admin/ops/tasks')->assertOk()->assertJsonPath('data.tasks', [])->assertJsonPath('data.total', 0)->assertJsonPath('data.degraded', []);

        Cache::flush();
        $this->slipBill($this->makeMember())->forceFill(['created_at' => now()->subMinutes(5)])->save();
        $this->makeShopOrderCase(['opened_at' => now()->subMinutes(50)]);
        $this->ownerPayout($this->makeMember())->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->account($this->makeMember());

        $tasks = $this->getJson('/api/admin/ops/tasks')->assertOk()->assertJsonPath('data.total', 4)->json('data.tasks');
        $this->assertSame(['shop_order_cases', 'topup_slips', 'payout_accounts', 'owner_payouts'], array_column($tasks, 'type'));
        $this->assertSame(['alarm', 'alarm', 'notice', 'quiet'], array_column($tasks, 'level'));
        $this->assertSame(5, $tasks[1]['oldest_minutes']);
        $this->assertSame('/finance/topup-slips', $tasks[1]['route']);
        $this->assertEquals(970, $tasks[3]['amount']);

        // ทำรายการจากแอป = ตัวเลขหน้าแรกตรงทันที ไม่ต้องรอแคชหมดอายุ
        $this->postJson('/api/admin/finance/owner-payouts/'.OwnerPayout::sole()->id.'/paid')->assertOk();
        $this->getJson('/api/admin/ops/tasks')->assertJsonPath('data.total', 3);
    }

    /** @return array{0: User, 1: Wallet} */
    private function memberWithWallet(): array
    {
        $user = $this->makeMember();

        return [$user, Wallet::factory()->create(['user_id' => $user->id, 'balance' => 0, 'status' => 'active'])];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function slipBill(User $user, float $amount = 500, array $meta = []): PaymentTransaction
    {
        $path = 'bank-transfer-slips/test/'.Str::random(8).'.jpg';
        Storage::disk('local')->put($path, 'slip');

        return PaymentTransaction::create([
            'user_id' => $user->id, 'type' => 'wallet_topup', 'payment_method' => PaymentGatewayService::BANK_SLIP_METHOD,
            'status' => 'pending', 'amount' => $amount, 'currency' => 'THB', 'gateway' => 'manual_slip',
            'gateway_transaction_id' => 'slip:'.Str::random(40),
            'metadata' => $meta + ['original_amount' => $amount, 'slip_path' => $path, 'slip_disk' => 'local'],
        ]);
    }

    private function account(User $user): PaymentMethod
    {
        $method = $user->paymentMethods()->create(['type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ทดสอบ ระบบ',
            'account_number' => '1234567890', 'bank_name' => 'ธนาคารทดสอบ', 'is_active' => true]);

        return app(PayoutAccountVerificationService::class)->storeProof($method, UploadedFile::fake()->image('book.jpg', 600, 400));
    }

    private function vatRequest(): StoreVatRequest
    {
        $store = $this->makePendingStore(attrs: ['status' => 'active', 'tax_id' => null]);
        $path = UploadedFile::fake()->image('pp20.jpg', 600, 800)
            ->store(app(KycDocumentStorage::class)->directoryFor((int) $store->user_id), KycDocumentStorage::DISK);

        return StoreVatRequest::create(['store_id' => $store->id, 'user_id' => $store->user_id, 'tax_id' => '0105561234560',
            'registered_name' => 'บริษัท ทดสอบ จำกัด', 'document_path' => $path, 'status' => 'pending']);
    }

    private function ownerPayout(User $owner): OwnerPayout
    {
        return OwnerPayout::create(['owner_id' => $owner->id, 'request_key' => (string) Str::uuid(), 'amount' => 1000, 'tax' => 30, 'status' => 'processing',
            'payout_method' => 'bank_transfer', 'bank_name' => 'ธนาคารทดสอบ', 'account_number' => '0123456789', 'account_name' => 'ทดสอบ ระบบ']);
    }
}
