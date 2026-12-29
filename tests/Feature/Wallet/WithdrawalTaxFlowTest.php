<?php

namespace Tests\Feature\Wallet;

use App\Models\PaymentTransaction;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\Payment\PaymentService;
use App\Services\PlatformRevenueService;
use App\Services\Wallet\WalletFeeLedger;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RunsDataMigrations;

/**
 * 🧾 ภาษีตอนถอนเงินตั้งแต่หน้าจอถึงบัญชีระบบ (2026-12-23) — ต้องใช้ MySQL
 *
 * ทุกหน้า (เว็บสมาชิก ร้านค้า แอป) เห็นเลขเดียวกับที่บันทึกจริง · ปฏิเสธ/ยกเลิกคืนที่มาเดิม · ลงบัญชีครั้งเดียว
 */
class WithdrawalTaxFlowTest extends WithdrawalTaxTestCase
{
    use RunsDataMigrations;

    /** ร้าน e-commerce 600 + ไรเดอร์ 400 */
    private function fillMixed(User $user): User
    {
        $this->credit($user, 600, 'EarningsLedger');
        $this->credit($user, 400, 'rider_job');

        return $user;
    }

    /** ผู้ขายที่เข้าหน้าร้านได้ */
    private function seller(): User
    {
        $seller = $this->readyToWithdraw($this->makeSeller(), true);
        VendorStore::where('user_id', $seller->id)->update(['subscription_status' => 'active']);

        return $seller->fresh();
    }

    // ───────────── ทุกหน้าได้เลขเดียวกัน ─────────────

    public function test_member_page_seller_page_app_and_stored_request_agree(): void
    {
        $this->settings(['withdrawal_fee_amount' => '2', 'withdrawal_fee_min' => '5']);
        $seller = $this->fillMixed($this->seller());

        // ถอน 500 = ร้าน 300 (0%) + ไรเดอร์ 200 (1.5% = 3) · ค่าธรรมเนียม 10
        $keys = ['amount', 'fee', 'tax', 'tax_platform_share', 'tax_breakdown', 'tax_effective_rate', 'tax_note', 'net_amount'];
        $member = $this->actingAs($seller)->getJson(route('user.wallet.withdraw.preview', ['amount' => '500']))->assertOk()->json('data');
        // เงินชุดเดียวกันในกระเป๋าร้าน → หน้าร้านต้องคิดได้เท่ากัน
        $shopWallet = $this->setShopBalance($seller, 0);
        app(WalletService::class)->deposit($shopWallet, 600, 'เงินเข้า', 'EarningsLedger', 1);
        app(WalletService::class)->deposit($shopWallet->fresh(), 400, 'เงินเข้า', 'rider_job', 1);
        $shop = $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => '500']))->assertOk()->json('data');
        Sanctum::actingAs($seller);
        $app = $this->getJson('/api/v1/wallet/withdraw/preview?amount=500')->assertOk()->json('data');

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $app);
            $this->assertSame($member[$key], $app[$key], $key);
            // กระเป๋าร้านไม่มีค่าธรรมเนียม ภาษีต้องเท่ากัน
            if (! in_array($key, ['fee', 'net_amount'], true)) {
                $this->assertSame($member[$key], $shop[$key], $key);
            }
        }
        $this->assertEquals([0, 497], [$shop['fee'], $shop['net_amount']]);
        $this->assertEquals([500, 10, 3, 3, 487], [$app['amount'], $app['fee'], $app['tax'], $app['tax_platform_share'], $app['net_amount']]);
        $this->assertSame([], $app['errors']);

        $response = $this->withHeader('Idempotency-Key', 'tax-parity-1')->postJson('/api/v1/wallet/withdraw', [
            'amount' => 500, 'pin' => self::PIN, 'payment_method_id' => $this->method($seller)->id, 'expected_net_amount' => $app['net_amount'],
        ])->assertCreated();
        $this->assertSame('ส่งคำขอถอนเงินสำเร็จ รอบโอน'.\App\Support\Wallet\PayoutRound::dateText(\App\Support\Wallet\PayoutRound::next(\App\Models\Wallet::TYPE_PERSONAL)), $response->json('message'));
        $this->assertEquals(3, $response->json('data.tax'));
        $this->assertEquals(3, $response->json('data.tax_platform_share'));
        // คอลัมน์ JSON ของ MySQL เรียงชื่อช่องใหม่ จึงเทียบค่า ไม่เทียบลำดับช่อง
        $this->assertEquals($app['tax_breakdown'], $response->json('data.tax_breakdown'));

        $stored = WithdrawalRequest::where('user_id', $seller->id)->sole();
        $this->assertSame(['3.00', '3.00', '487.00'], [$stored->tax, $stored->tax_platform_share, $stored->net_amount]);
        $this->assertSame(['rider', 'shop'], array_column($stored->tax_breakdown, 'source'));

        $history = $this->getJson('/api/v1/wallet/withdrawals')->assertOk()->assertJsonPath('data.items.0.tax_platform_share', 3);
        $this->assertEquals($app['tax_breakdown'], $history->json('data.items.0.tax_breakdown'));
    }

    public function test_info_tells_the_rules_with_the_members_own_income_first(): void
    {
        $user = $this->member();
        $this->credit($user, 100, 'EarningsLedger');
        Sanctum::actingAs($user);

        $data = $this->getJson('/api/v1/wallet/withdraw/info')->assertOk()->json('data');
        $this->assertCount(6, $data['tax_policy']);
        $this->assertSame(['source', 'label', 'rate', 'platform_rate', 'reason', 'is_yours'], array_keys($data['tax_policy'][0]));
        $this->assertSame(['shop', true], [$data['tax_policy'][0]['source'], $data['tax_policy'][0]['is_yours']]);
        $this->assertNotSame('', $data['tax_mixed_note']);

        $this->settings(['tax_enabled' => '0']);
        $this->getJson('/api/v1/wallet/withdraw/info')->assertOk()->assertJsonPath('data.tax_policy', []);
        $preview = $this->getJson('/api/v1/wallet/withdraw/preview?amount=100')->assertOk()->json('data');
        $this->assertEquals([0, 0, [], 100], [$preview['tax'], $preview['tax_platform_share'], $preview['tax_breakdown'], $preview['net_amount']]);
    }

    public function test_client_cannot_choose_its_own_source_or_tax(): void
    {
        $user = $this->member(1000, true);
        Sanctum::actingAs($user);

        $tricks = ['source' => 'shop', 'tax' => 0, 'tax_rate_own' => 0, 'tax_platform_share' => 999, 'tax_breakdown' => [['source' => 'shop']]];
        $preview = $this->getJson('/api/v1/wallet/withdraw/preview?'.http_build_query(['amount' => 200] + $tricks))->assertOk()->json('data');
        $this->assertEquals(6, $preview['tax']);

        $this->withHeader('Idempotency-Key', 'tax-trick-1')
            ->postJson('/api/v1/wallet/withdraw', ['amount' => 200, 'pin' => self::PIN, 'payment_method_id' => $this->method($user)->id] + $tricks)
            ->assertCreated();
        $stored = WithdrawalRequest::where('user_id', $user->id)->sole();
        $this->assertSame(['6.00', '0.00', '194.00'], [$stored->tax, $stored->tax_platform_share, $stored->net_amount]);
        $this->assertSame(['general'], array_column($stored->tax_breakdown, 'source'));
    }

    // ───────────── ยอดเปลี่ยนระหว่างดูกับกดยืนยัน ─────────────

    public function test_amounts_that_changed_after_the_preview_are_shown_again_before_submitting(): void
    {
        $user = $this->member(0, true);
        $this->credit($user, 500, 'EarningsLedger');
        Sanctum::actingAs($user);
        $seen = $this->getJson('/api/v1/wallet/withdraw/preview?amount=400')->assertOk()->json('data.net_amount');
        $this->assertEquals(400, $seen);

        // มีคนโอนเงินเข้ามาระหว่างที่ลูกค้าดูยอด → สัดส่วนที่มาเปลี่ยน
        $this->credit($user, 500, null, null, 'transfer_in');

        $body = ['amount' => 400, 'pin' => self::PIN, 'payment_method_id' => $this->method($user)->id];
        $changed = $this->withHeader('Idempotency-Key', 'tax-race-1')->postJson('/api/v1/wallet/withdraw', $body + ['expected_net_amount' => $seen])
            ->assertStatus(409)->assertJsonPath('code', 'AMOUNTS_CHANGED');
        $this->assertEquals(394, $changed->json('data.net_amount'));
        $this->assertCount(2, $changed->json('data.tax_breakdown'));
        $this->assertSame(1000.0, $this->walletBalance($user), 'ยังไม่กันเงิน');
        $this->assertSame(0, WithdrawalRequest::where('user_id', $user->id)->count());

        $this->withHeader('Idempotency-Key', 'tax-race-2')->postJson('/api/v1/wallet/withdraw', $body + ['expected_net_amount' => 394])->assertCreated();

        // แอปรุ่นเก่าไม่ส่งยอดที่เห็น → ยังถอนได้ และบันทึกยอดจริง
        $old = $this->withHeader('Idempotency-Key', 'tax-race-3')->postJson('/api/v1/wallet/withdraw', $body)->assertCreated();
        $this->assertEquals(394, $old->json('data.net_amount'));
    }

    public function test_web_form_keeps_the_input_and_asks_to_check_the_new_amount(): void
    {
        $user = $this->member(1000);
        $body = ['amount' => '100', 'payment_method_id' => $this->method($user)->id];

        $this->actingAs($user)->from(route('user.wallet.withdraw'))
            ->post(route('user.wallet.withdraw.submit'), $body + ['expected_net_amount' => '100'])
            ->assertRedirect(route('user.wallet.withdraw'))
            ->assertSessionHas('error', fn (string $text) => str_contains($text, WithdrawalService::AMOUNTS_CHANGED_MESSAGE));
        $this->assertSame('100', session()->getOldInput('amount'));
        $this->assertNull(session()->getOldInput('expected_net_amount'), 'ยอดเก่าต้องไม่ถูกส่งซ้ำ');
        $this->assertSame(0, WithdrawalRequest::where('user_id', $user->id)->count());

        $this->post(route('user.wallet.withdraw.submit'), $body + ['expected_net_amount' => '97'])->assertRedirect(route('user.wallet.withdrawals'));
        $this->assertSame('3.00', WithdrawalRequest::where('user_id', $user->id)->sole()->tax);
    }

    // ───────────── ปฏิเสธ / ยกเลิก ─────────────

    public function test_reject_and_cancel_restore_the_exact_mix(): void
    {
        $user = $this->fillMixed($this->member(200));
        $before = $this->mix($user);
        $this->assertSame(['general' => 200.0, 'rider' => 400.0, 'shop' => 600.0], $before);
        $service = app(WithdrawalService::class);

        $cancelled = $this->withdrawRequest($user, 333.33);
        // มีเงินเข้าระหว่างรอ → สัดส่วนตอนคืนต่างจากตอนหัก แต่ต้องคืนตามที่หักไปจริง
        $this->credit($user, 77, 'commission');
        $service->cancelWithdrawal($cancelled, $user);
        $this->assertSame(['general' => 277.0, 'rider' => 400.0, 'shop' => 600.0], $this->mix($user));

        $rejected = $this->withdrawRequest($user, 500);
        $service->rejectWithdrawal($rejected, $this->admin(), 'บัญชีผิด');
        $this->assertSame(['general' => 277.0, 'rider' => 400.0, 'shop' => 600.0], $this->mix($user));

        $this->assertSame(0, PlatformTransaction::where('source_type', 'WithdrawalRequest')->count(), 'คืนเงินเต็ม = ไม่มีอะไรลงบัญชี');
    }

    // ───────────── บัญชีระบบ ─────────────

    private function complete(WithdrawalRequest $request): WithdrawalRequest
    {
        $service = app(WithdrawalService::class);
        $admin = $this->admin();
        $service->approveWithdrawal($request, $admin);
        $service->completeWithdrawal($request, $admin, null, 'โอนแล้ว');

        return $request->fresh();
    }

    public function test_ledger_books_the_members_tax_and_the_platforms_share_once(): void
    {
        PlatformWallet::getFeeWallet()->addFunds(100, 'platform_fee', 'Test', 1);
        $feeBefore = $this->platformBalance('fee');
        $taxBefore = $this->platformBalance('withholding_tax');
        $user = $this->fillMixed($this->member());

        $paid = $this->complete($this->withdrawRequest($user, 1000)); // ไรเดอร์ 400 → 6 + 6
        app(WalletFeeLedger::class)->recordWithdrawal($paid);

        $rows = PlatformTransaction::where('source_type', 'WithdrawalRequest')->where('source_id', $paid->id)->pluck('amount', 'sub_type')->map(fn ($v) => (float) $v)->all();
        $this->assertEqualsCanonicalizing(['withholding_tax' => 6.0, 'withholding_tax_platform' => 6.0, 'rider_tax_subsidy' => 6.0], $rows);
        $this->assertCount(3, $rows);
        $this->assertSame(round($feeBefore - 6, 2), $this->platformBalance('fee'));
        $this->assertSame(round($taxBefore + 12, 2), $this->platformBalance('withholding_tax'), 'ยอดรอนำส่ง = 3% เต็มของรายได้ไรเดอร์');
    }

    public function test_ledger_still_books_what_is_owed_when_the_fee_wallet_is_short(): void
    {
        DB::table('platform_wallets')->where('id', PlatformWallet::getFeeWallet()->id)->update(['balance' => 1]);
        $user = $this->member();
        $this->credit($user, 1000, 'rider_job');

        $paid = $this->complete($this->withdrawRequest($user, 1000));
        app(WalletFeeLedger::class)->recordWithdrawal($paid);

        $this->assertSame('completed', $paid->status, 'เงินระบบไม่พอต้องไม่ทำให้ไรเดอร์ไม่ได้เงิน');
        $this->assertSame(1.0, $this->platformBalance('fee'), 'ไม่ติดลบ');
        $this->assertSame(1, PlatformTransaction::where('sub_type', 'rider_tax_subsidy_unfunded')->where('source_id', $paid->id)->where('status', 'pending')->count());
        $this->assertSame(30.0, (float) PlatformTransaction::where('source_id', $paid->id)->whereIn('sub_type', ['withholding_tax', 'withholding_tax_platform'])->sum('amount'));
    }

    public function test_withheld_tax_is_not_counted_as_platform_revenue(): void
    {
        $this->settings(['withdrawal_fee_type' => 'fixed', 'withdrawal_fee_amount' => '20']);
        $user = $this->member(1000);
        $revenue = app(PlatformRevenueService::class);
        $before = $revenue->getDailyStats(now());

        $this->complete($this->withdrawRequest($user, 1000)); // ค่าธรรมเนียม 20 · ภาษี 30

        $after = $revenue->getDailyStats(now());
        $this->assertEqualsWithDelta(20.0, (float) $after['income'] - (float) $before['income'], 0.001);
        $this->assertEqualsWithDelta(30.0, $after['withheld_tax'] - $before['withheld_tax'], 0.001);
        $this->assertEqualsWithDelta(30.0, (float) $revenue->getMonthlyStats(now()->year, now()->month)['withheld_tax'], 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $revenue->getDashboardStats()['today']['income'] - (float) $before['income'], 0.001);
    }

    // ───────────── หน้าเว็บ ─────────────

    public function test_pages_show_the_rule_and_the_breakdown(): void
    {
        $seller = $this->fillMixed($this->seller());
        $request = $this->withdrawPin($seller, 500);
        $this->setShopBalance($seller, 500);
        $general = 'หักภาษี ณ ที่จ่าย 3% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ';
        $shop = 'ยอดขายจากร้าน e-commerce ไม่ถูกหักภาษีตอนถอน';

        $this->withoutVite()->actingAs($seller);
        foreach (['user.wallet.withdraw', 'seller.wallet.withdraw'] as $page) {
            $this->get(route($page))->assertOk()->assertSee($general)->assertSee($shop)->assertSee('ไรเดอร์จ่ายภาษีเพียง 1.5%');
        }
        foreach (['user.wallet.withdrawals', 'seller.wallet.withdrawals'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('ยอดขายร้าน e-commerce')->assertSee('รายได้ไรเดอร์');
        }
        config(['classroom.user_manual_enabled' => true]);
        $this->get(route('seller.user-guide.index'))->assertOk()->assertSee($shop)->assertSee('ยอดขายตลาดไทยพร้อมและรายได้อื่น '.$general);

        $this->actingAs($this->admin());
        $this->get(route('admin.withdrawals.show', $request))->assertOk()->assertSee('ภาษีที่แพลตฟอร์มออกให้')->assertSee('รายได้ไรเดอร์');
        $this->get(route('admin.withdrawals.pending'))->assertOk()->assertSee('ภาษีที่แพลตฟอร์มออกให้');
        $this->get(route('admin.wallet-settings.index'))->assertOk()->assertSee($shop)->assertDontSee('ยอดเงินขั้นต่ำที่ต้องเสียภาษี');
    }

    public function test_public_guides_tell_the_live_withdrawal_rules(): void
    {
        $this->settings([
            'withdrawal_min_amount' => '150', 'withdrawal_max_amount' => '40000',
            'withdrawal_fee_amount' => '2.5', 'withdrawal_fee_min' => '10', 'withdrawal_fee_max' => '500',
        ]);
        $rules = app(WithdrawalService::class)->policyTexts();
        config(['classroom.user_manual_enabled' => true]);

        $wiki = $this->getJson(route('wiki.content', ['category' => 'crypto']))->assertOk()->json('content');
        $wallet = $this->withoutVite()->get(route('documents.multi-currency-wallet'))->assertOk()->getContent();
        foreach (['150 บาท', '40,000 บาท', '2.5% ขั้นต่ำ 10 บาท สูงสุด 500 บาท', $rules['tax'], $rules['schedule']] as $text) {
            $this->assertStringContainsString($text, $wiki);
            $this->assertStringContainsString($text, $wallet);
        }
        foreach (['฿500/ครั้ง', '฿100,000/วัน', 'ขึ้นอยู่กับ Rank', '1-3 วันทำการ'] as $old) {
            $this->assertStringNotContainsString($old, $wiki);
        }
        foreach (['10-30 บาท', '5-15 บาท', '500,000 บาท/วัน', '1-3 วันทำการ'] as $old) {
            $this->assertStringNotContainsString($old, $wallet);
        }
        $this->get(route('documents.mlm-commission'))->assertOk()->assertDontSee('ถอนเงินได้ทันที');

        // หน้าร้านค้าในคู่มือสาธารณะ และหน้าสมัครสมาชิก ใช้ข้อความชุดเดียวกับหน้าถอนเงิน
        $vendor = $this->getJson(route('wiki.content', ['category' => 'vendor']))->assertOk()->json('content');
        foreach (['150 บาท', '40,000 บาท', $rules['tax'], $rules['schedule']] as $text) {
            $this->assertStringContainsString($text, $vendor);
        }
        foreach (['Next-day', 'PayPal', '14-day hold', 'net earnings'] as $old) {
            $this->assertStringNotContainsString($old, $vendor);
        }
        $this->get(route('register'))->assertOk()->assertSee($rules['schedule'])->assertDontSee('ภายใน 24 ชม.');
        $this->get(route('line.registration.register'))->assertOk()->assertSee($rules['schedule'])->assertDontSee('ภายใน 24 ชม.');

        // ปิดการหักภาษี = ไม่พูดถึงภาษี
        $this->settings(['tax_enabled' => '0']);
        $this->assertStringNotContainsString('หักภาษี', $this->getJson(route('wiki.content', ['category' => 'crypto']))->assertOk()->json('content'));
        $this->get(route('documents.multi-currency-wallet'))->assertOk()->assertDontSee('หักภาษี');
    }

    public function test_old_requests_without_a_breakdown_still_display(): void
    {
        $user = $this->member(100);
        $old = WithdrawalRequest::create([
            'user_id' => $user->id, 'wallet_id' => $this->wallet($user)->id, 'amount' => 2000, 'fee' => 50, 'tax' => 60, 'net_amount' => 1890,
            'currency' => 'THB', 'status' => 'pending', 'payment_type' => 'bank_transfer', 'payment_method_id' => $this->method($user)->id,
            'payment_details' => ['type' => 'bank_transfer', 'account_number' => '1234567890'],
        ]);
        $this->assertNull($old->fresh()->tax_breakdown);

        $this->withoutVite()->actingAs($user)->get(route('user.wallet.withdrawals'))->assertOk()->assertSee('1,890.00');
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/wallet/withdrawals')->assertOk()
            ->assertJsonPath('data.items.0.tax_breakdown', [])->assertJsonPath('data.items.0.tax_platform_share', 0);
        $this->actingAs($this->admin())->get(route('admin.withdrawals.show', $old))->assertOk()->assertDontSee('ภาษีที่แพลตฟอร์มออกให้');
    }

    public function test_member_preview_needs_login_and_a_valid_amount(): void
    {
        $this->getJson(route('user.wallet.withdraw.preview', ['amount' => '100']))->assertUnauthorized();

        $user = $this->member(50);
        $this->actingAs($user);
        foreach (['abc', '', '-5', '10.999', '0'] as $bad) {
            $this->getJson(route('user.wallet.withdraw.preview', ['amount' => $bad]))->assertStatus(422)->assertJsonPath('success', false);
        }
        $this->getJson(route('user.wallet.withdraw.preview', ['amount' => '100']))->assertOk()
            ->assertJsonPath('data.can_submit', false)->assertJsonPath('data.errors.0', 'ยอดเงินในกระเป๋าไม่เพียงพอ');
    }

    // ───────────── แอดมินตั้งค่า ─────────────

    public function test_admin_can_only_save_sensible_rates(): void
    {
        $this->actingAs($this->admin())->from(route('admin.wallet-settings.index'));

        foreach (['tax_percentage' => '101', 'tax_rate_rider' => '-1', 'tax_rate_shop' => 'abc', 'tax_rate_own' => '3.5'] as $key => $bad) {
            $this->put(route('admin.wallet-settings.update', $key), ['value' => $bad])->assertSessionHas('error');
        }
        $this->post(route('admin.wallet-settings.bulk-update'), ['settings' => ['tax_percentage' => '1', 'tax_rate_rider' => '1.5']])->assertSessionHas('error');
        Cache::flush();
        $this->assertSame(['3', '1.5', '0', '3'], array_map(
            fn (string $key) => rtrim(rtrim((string) WalletSetting::where('key', $key)->value('value'), '0'), '.') ?: '0',
            ['tax_percentage', 'tax_rate_rider', 'tax_rate_shop', 'tax_rate_own']
        ), 'ค่าที่ไม่ผ่านต้องไม่ถูกบันทึกแม้แต่ช่องเดียว');

        $this->post(route('admin.wallet-settings.bulk-update'), ['settings' => ['tax_percentage' => '5', 'tax_rate_rider' => '2']])->assertSessionHas('success');
        Cache::flush();
        $this->assertSame(2.0, app(\App\Services\Wallet\WithdrawalTaxService::class)->rates()['rider']);
    }

    public function test_reset_to_defaults_does_not_bring_the_floor_back(): void
    {
        $this->settings(['tax_percentage' => '7', 'tax_rate_rider' => '7', 'tax_rate_shop' => '7', 'tax_rate_own' => '7', 'tax_threshold' => '0']);
        WalletSetting::where('key', 'tax_threshold')->update(['is_active' => false]);

        $this->actingAs($this->admin())->post(route('admin.wallet-settings.reset-defaults'))->assertSessionHas('success');
        Cache::flush();

        $this->assertEquals(['general' => 3.0, 'fresh' => 3.0, 'own' => 0.0, 'rider' => 3.0, 'shop' => 0.0, 'shop_no_vat' => 3.0], app(\App\Services\Wallet\WithdrawalTaxService::class)->rates());
        $floor = WalletSetting::where('key', 'tax_threshold')->first();
        $this->assertSame(['0', false], [$floor->value, $floor->is_active]);
    }

    public function test_admin_calculator_takes_the_source(): void
    {
        $this->actingAs($this->admin());
        $calc = fn (array $extra) => $this->postJson(route('admin.wallet-settings.calculate-fee'), ['type' => 'withdrawal', 'amount' => 1000] + $extra);

        $this->assertEquals(30, $calc([])->assertOk()->json('tax'));
        $rider = $calc(['source' => 'rider'])->assertOk()->json();
        $this->assertEquals([15, 15, 985], [$rider['tax'], $rider['tax_platform_share'], $rider['net_amount']]);
        $this->assertEquals(0, $calc(['source' => 'shop'])->assertOk()->json('tax'));
        $calc(['source' => 'free'])->assertStatus(422);
    }

    // ───────────── ทางออกเงินอื่น / migration ─────────────

    public function test_a_withdrawal_payment_bill_cannot_take_money_out_of_the_wallet(): void
    {
        $user = $this->member(1000);
        $bill = PaymentTransaction::create([
            'user_id' => $user->id, 'type' => 'withdrawal', 'payment_method' => 'pending', 'status' => 'pending', 'amount' => 500, 'currency' => 'THB',
        ]);

        try {
            app(PaymentService::class)->completePayment($bill);
            $this->fail('บิลถอนเงินต้องปิดไม่ได้');
        } catch (\RuntimeException) {
            // ตั้งใจให้หยุด
        }

        $this->assertSame(1000.0, $this->walletBalance($user));
        $this->assertSame('pending', $bill->fresh()->status);
    }

    public function test_settings_migration_adds_rates_drops_the_floor_and_keeps_admin_changes(): void
    {
        WalletSetting::query()->delete();
        DB::table('wallet_settings')->insert([
            ['key' => 'tax_threshold', 'group' => 'tax', 'value' => '1000', 'type' => 'number', 'label' => 'ขั้นต่ำ', 'description' => null, 'is_active' => true],
            ['key' => 'tax_rate_shop', 'group' => 'tax', 'value' => '1', 'type' => 'percentage', 'label' => 'แอดมินตั้งเอง', 'description' => null, 'is_active' => true],
            ['key' => 'tax_percentage', 'group' => 'tax', 'value' => '3', 'type' => 'percentage', 'label' => 'เปอร์เซ็นต์ภาษี', 'description' => 'เปอร์เซ็นต์ภาษีหัก ณ ที่จ่าย (%)', 'is_active' => true],
        ]);

        foreach (range(1, 2) as $run) {
            $this->runDataMigration('2026_12_23_190100_add_withdrawal_tax_rates_to_wallet_settings.php');
            $rows = DB::table('wallet_settings')->get()->keyBy('key');
            $this->assertCount(5, $rows, "รอบที่ {$run}");
            $this->assertSame(['1.5', '1', '3', '0'], [$rows['tax_rate_rider']->value, $rows['tax_rate_shop']->value, $rows['tax_rate_own']->value, $rows['tax_threshold']->value]);
            $this->assertSame(0, (int) $rows['tax_threshold']->is_active);
            $this->assertStringContainsString('ไม่มียอดขั้นต่ำ', $rows['tax_percentage']->description);
        }
    }

    public function test_rider_rate_migration_uses_the_base_rate_and_corrects_the_lessons(): void
    {
        $old = $this->migrationLessonTexts('2026_12_29_100000_set_rider_withdraw_tax_to_base_rate.php');
        $courseId = DB::table('classroom_courses')->insertGetId(['role' => 'rider', 'title' => 'ทดสอบ', 'created_at' => now(), 'updated_at' => now()]);
        $ids = array_map(fn (array $pair) => DB::table('classroom_lessons')->insertGetId([
            'course_id' => $courseId, 'title' => 'ทดสอบ', 'youtube_id' => 'aaaaaaaaaaa', 'content' => "ก่อน\n\n{$pair[0]}\n\nหลัง", 'created_at' => now(), 'updated_at' => now(),
        ]), $old);
        $request = $this->withdrawRequest($this->fillMixed($this->member()), 1000);
        $taxBefore = (float) $request->fresh()->tax;

        foreach (range(1, 2) as $run) {
            $this->runDataMigration('2026_12_29_100000_set_rider_withdraw_tax_to_base_rate.php');
            $this->assertSame(3.0, app(\App\Services\Wallet\WithdrawalTaxService::class)->rates()['rider'], "รอบที่ {$run}");
            foreach ($old as $i => $pair) {
                $this->assertSame("ก่อน\n\n{$pair[1]}\n\nหลัง", DB::table('classroom_lessons')->where('id', $ids[$i])->value('content'), "รอบที่ {$run}");
            }
        }
        $this->assertSame($taxBefore, (float) $request->fresh()->tax, 'คำขอที่สร้างไว้ก่อนเปลี่ยนอัตราต้องไม่ถูกคิดใหม่');
    }

    /**
     * ประโยค [เดิม, ใหม่] ในตัว migration
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function migrationLessonTexts(string $file): array
    {
        $migration = require database_path('migrations/'.$file);

        return (new \ReflectionMethod($migration, 'lessonTexts'))->invoke($migration);
    }

    /** ชื่อร้านชุดใหม่ที่ migration 2026_12_25_220000 เปลี่ยนให้ในฐานข้อมูล */
    private function newShopNames(string $text): string
    {
        $renamed = strtr($text, ['ตลาดสด' => 'ตลาดไทยพร้อม', 'ร้านค้าออนไลน์' => 'ร้าน e-commerce', 'ร้านออนไลน์' => 'ร้าน e-commerce']);

        return preg_replace('/ร้าน e-commerce(?=\p{Thai})/u', 'ร้าน e-commerce ', $renamed);
    }

    public function test_text_migration_updates_only_lessons_that_still_have_the_old_sentence(): void
    {
        $course = DB::table('classroom_courses')->insertGetId($this->courseRow());
        $lesson = fn (string $title, string $content) => DB::table('classroom_lessons')->insertGetId([
            'course_id' => $course, 'title' => $title, 'type' => 'article', 'content' => $content, 'youtube_id' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $old = "ก่อนหน้า\n- ระบบแสดงขั้นต่ำและค่าธรรมเนียมก่อนยืนยัน\nท้ายบท";
        $rider = $lesson('ดูรายได้และถอนเงิน', $old);
        $partner = $lesson('คอมมิชชั่น การเรียกคืน และการถอนเงิน', $old);
        $seller = $lesson('เงินพัก รอโอน และการถอนเงิน', '3. ระบบจะ **แสดงขั้นต่ำและค่าธรรมเนียมก่อนยืนยันทุกครั้ง**');
        $edited = $lesson('ดูรายได้และถอนเงิน', 'แอดมินเขียนใหม่แล้ว');
        $other = $lesson('บทอื่น', $old);

        // ส่วนลดค่าถอนตามยศ: ไม่มีโค้ดใช้จริง ต้องไม่ส่งตัวเลขออกไปให้แอป
        $rank = \App\Models\Rank::create(['name' => 'ยศทดสอบ', 'name_th' => 'ยศทดสอบ', 'slug' => 'tax-text-rank', 'level' => 901, 'withdrawal_fee_discount' => 50]);

        foreach (range(1, 2) as $run) {
            $this->runDataMigration('2026_12_23_190200_update_withdrawal_tax_texts.php');
            // 2026-12-25 แยกข้อความร้านจด VAT / ไม่จด VAT ต่อจากข้อความชุดแรก
            $this->runDataMigration('2026_12_25_170200_update_shop_withdraw_tax_texts.php');
            $this->assertSame(0.0, (float) $rank->fresh()->withdrawal_fee_discount);
            $content = DB::table('classroom_lessons')->pluck('content', 'id');
            $this->assertSame(1, substr_count($content[$rider], 'คุณจ่ายเพียงส่วนหนึ่ง'), "รอบที่ {$run}");
            $this->assertStringEndsWith("\nท้ายบท", $content[$rider]);
            $this->assertStringContainsString('ค่าคอมมิชชั่น **หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน**', $content[$partner]);
            $this->assertSame(1, substr_count($content[$seller], 'ไม่ถูกหักภาษีตอนถอน'));
            $this->assertSame('แอดมินเขียนใหม่แล้ว', $content[$edited]);
            $this->assertSame($old, $content[$other]);
        }

        // 2026-12-29 ไรเดอร์จ่ายอัตราหลักเหมือนรายได้อื่น ต่อจากข้อความสองชุดแรก
        $this->runDataMigration('2026_12_29_100000_set_rider_withdraw_tax_to_base_rate.php');
        $content = DB::table('classroom_lessons')->pluck('content', 'id');
        $this->assertStringNotContainsString('คุณจ่ายเพียงส่วนหนึ่ง', $content[$rider]);

        // ข้อความใหม่ใน migration ต้องตรงกับหลักสูตรตั้งต้น — ติดตั้งใหม่กับเครื่องเดิมได้บทเรียนเดียวกัน
        $curriculum = file_get_contents(database_path('seeders/data/ClassroomCurriculum.php'));
        foreach ([$rider, $partner, $seller] as $id) {
            foreach (array_filter(explode("\n", $content[$id])) as $line) {
                if (! in_array($line, ['ก่อนหน้า', 'ท้ายบท'], true) && ! str_starts_with($line, '3. ')) {
                    $this->assertStringContainsString($this->newShopNames($line), $curriculum);
                }
            }
        }
    }

    /** บทเรียนชุดเส้นทางเศรษฐีที่ลงเว็บจริงไปแล้ว ต้องได้ข้อความเดียวกับหลักสูตรตั้งต้นที่แยกร้านจด VAT / ไม่จด VAT */
    public function test_path_lessons_already_on_the_site_get_the_vat_shop_wording(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_12_25_170200_update_shop_withdraw_tax_texts.php'));
        preg_match_all("/^        '(.+)' => '(.+)',$/mu", $migration, $pairs, PREG_SET_ORDER);
        $this->assertCount(4, $pairs);
        $seeders = file_get_contents(database_path('seeders/data/classroom/seller-growth.php')).file_get_contents(database_path('seeders/data/classroom/seller-tools.php'));

        $course = DB::table('classroom_courses')->insertGetId($this->courseRow());
        $id = DB::table('classroom_lessons')->insertGetId([
            'course_id' => $course, 'title' => 'บทเดิม', 'type' => 'article', 'youtube_id' => '', 'summary' => $pairs[3][1],
            'content' => implode("\n", array_column(array_slice($pairs, 0, 3), 1)), 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (range(1, 2) as $run) {
            $this->runDataMigration('2026_12_25_170200_update_shop_withdraw_tax_texts.php');
            $lesson = DB::table('classroom_lessons')->find($id);
            $this->assertSame([implode("\n", array_column(array_slice($pairs, 0, 3), 2)), $pairs[3][2]], [$lesson->content, $lesson->summary], "รอบที่ {$run}");
        }
        foreach ($pairs as [, $old, $new]) {
            $this->assertStringContainsString($this->newShopNames($new), $seeders);
            $this->assertStringNotContainsString($old, $seeders);
        }
    }

    private function courseRow(): array
    {
        return ['role' => 'rider', 'title' => 'คอร์สทดสอบ', 'seed_key' => 'tax-text-test', 'created_at' => now(), 'updated_at' => now()];
    }

    private function withdrawPin(User $user, float $amount): WithdrawalRequest
    {
        return app(WithdrawalService::class)->createWithdrawalRequest($user, $amount, $this->method($user)->id, null, self::PIN);
    }
}
