<?php

namespace Tests\Feature\Money;

use App\Models\CoinExchangeRate;
use App\Models\CoinExchangeRequest;
use App\Models\PlatformTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\UserQuestProgress;
use App\Models\VideoCoin;
use App\Models\VideoQuest;
use App\Models\VideoReferralReward;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\DebtCollectionService;
use App\Services\RefundService;
use App\Services\Wallet\WalletTopupPackageService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * 🛡️ ช่องโหว่กระเป๋าเงินที่ตรวจพบ 2026-12-22
 *
 * - โอนจากแอปกดซ้ำ/ส่งใหม่ = โอนครั้งเดียว
 * - โอนเงินต้องมี PIN ทุกช่องทาง (เว็บ / QR / แอป / แอดมิน) และมีเพดานต่อวัน
 * - แลกเหรียญ / รางวัลภารกิจ / รางวัลชวนเพื่อน / แพ็กเกจเติมเงิน / หักหนี้ → เงินขยับจริง ครั้งเดียว
 * - ค่าธรรมเนียมและภาษีที่หักจากสมาชิกลงบัญชีระบบ
 *
 * @group wallet
 */
class WalletHardeningTest extends MoneyTestCase
{
    private const PIN = '482913';

    private function setting(string $key, string $value, string $type = 'number'): void
    {
        WalletSetting::updateOrCreate(['key' => $key], ['group' => 'limits', 'value' => $value, 'type' => $type, 'label' => $key, 'is_active' => true]);
        Cache::forget('wallet_settings');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('transfer_fee_type', 'fixed', 'string');
        $this->setting('transfer_fee_amount', '5');
        $this->setting('transfer_min_amount', '10');
    }

    /** @return array{0: User, 1: Wallet, 2: Wallet} */
    private function pair(float $balance = 1000, bool $withPin = true): array
    {
        $sender = $this->makeUser('ผู้โอน', $balance);
        $from = $sender->wallet;
        if ($withPin) {
            $from->forceFill(['pin_hash' => password_hash(self::PIN, PASSWORD_DEFAULT)])->save();
        }

        return [$sender, $from->fresh(), $this->makeUser('ผู้รับ')->wallet];
    }

    private function admin(float $balance = 0): User
    {
        $admin = $this->makeUser('แอดมิน', $balance);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    // ───────────── โอนซ้ำจากแอป ─────────────

    public function test_repeated_app_transfer_moves_money_once(): void
    {
        [$sender, $from, $to] = $this->pair();
        Sanctum::actingAs($sender);
        $body = ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => self::PIN];

        // ส่งคร่อมนาทีของนาฬิกา (เดิม key ผูกกับนาที จึงหลุดเป็นรายการใหม่)
        $this->travelTo(now()->startOfDay()->addHours(12)->addSeconds(59));
        $this->postJson('/api/v1/wallet/transfer', $body)->assertOk()->assertHeaderMissing('X-Idempotent-Replay');
        $this->travel(2)->seconds();
        $this->postJson('/api/v1/wallet/transfer', $body)->assertOk()->assertHeader('X-Idempotent-Replay', 'true');

        $this->assertEquals(895.0, (float) $from->fresh()->balance);
        $this->assertEquals(100.0, (float) $to->fresh()->balance);

        // เกิน 60 วินาที = ตั้งใจโอนใหม่
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/wallet/transfer', $body)->assertOk()->assertHeaderMissing('X-Idempotent-Replay');
        $this->assertEquals(200.0, (float) $to->fresh()->balance);

        // key ที่แอปส่งมาเอง จำได้นานกว่า
        $this->withHeader('Idempotency-Key', 'app-key-1')->postJson('/api/v1/wallet/transfer', $body)->assertOk();
        $this->travel(10)->minutes();
        $this->withHeader('Idempotency-Key', 'app-key-1')->postJson('/api/v1/wallet/transfer', $body)->assertHeader('X-Idempotent-Replay', 'true');
        $this->assertEquals(300.0, (float) $to->fresh()->balance);
    }

    // ───────────── PIN บังคับทุกช่องทาง ─────────────

    public function test_transfer_without_a_pin_is_refused_everywhere(): void
    {
        [$sender, $from, $to] = $this->pair(withPin: false);

        $this->actingAs($sender)->post(route('user.wallet.transfer.submit'), [
            'wallet_address' => $to->wallet_address, 'amount' => 100, 'transfer_token' => (string) Str::uuid(),
        ])->assertRedirect(route('user.wallet.transfer'))->assertSessionHas('error', WalletService::PIN_NOT_SET_MESSAGE);

        $this->actingAs($sender)->postJson(route('user.wallet.qr-transfer.process'), ['wallet_address' => $to->wallet_address, 'amount' => 100])
            ->assertStatus(422)->assertJsonPath('code', 'PIN_NOT_SET');

        // หน้าเว็บขึ้นช่องตั้ง PIN แทนฟอร์มโอน
        foreach (['user.wallet.transfer', 'user.wallet.qr-transfer'] as $page) {
            $this->actingAs($sender)->get(route($page))->assertOk()->assertSee('ตั้ง PIN ก่อนโอนเงิน')->assertSee('nvmPinSetup', false);
        }

        $admin = $this->admin(500);
        $this->actingAs($admin)->from('/admin/wallet')->post(route('admin.wallet.transfer'), ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => 'x']);

        Sanctum::actingAs($sender);
        $this->postJson('/api/v1/wallet/transfer', ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => '111111'])
            ->assertStatus(403)->assertJsonPath('code', 'PIN_NOT_SET');

        $this->assertEquals(1000.0, (float) $from->fresh()->balance);
        $this->assertEquals(500.0, $this->walletBalance($admin));
        $this->assertEquals(0.0, (float) $to->fresh()->balance);
    }

    public function test_member_can_set_a_pin_and_then_transfer(): void
    {
        [$sender, $from, $to] = $this->pair(withPin: false);

        $this->actingAs($sender)->postJson(route('gifts.pin'), ['pin' => self::PIN, 'pin_confirmation' => self::PIN])
            ->assertOk()->assertJsonPath('success', true);
        // PIN แรกที่ตั้งบนเว็บใช้โอนได้หลังช่วงรอ (ทางยืนยันตัวเพื่อใช้ทันที: OwnerConfirmationTest)
        $this->travel(25)->hours();
        $this->actingAs($sender)->get(route('user.wallet.transfer'))->assertOk()
            ->assertDontSee('ตั้ง PIN ก่อนโอนเงิน')->assertSee('วันนี้โอนได้อีก');
        $this->actingAs($sender)->get(route('user.wallet.qr-transfer'))->assertOk()->assertDontSee('ตั้ง PIN ก่อนโอนเงิน');

        $this->actingAs($sender)->post(route('user.wallet.transfer.submit'), [
            'wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => self::PIN,
        ])->assertRedirect(route('user.wallet.index'));
        $this->assertEquals(895.0, (float) $from->fresh()->balance);
    }

    // ───────────── เพดานต่อวัน + ค่าธรรมเนียมลงบัญชีระบบ ─────────────

    public function test_daily_transfer_limit_counts_todays_total(): void
    {
        $this->setting('transfer_daily_limit', '300');
        [, $from, $to] = $this->pair();
        $service = app(WalletService::class);

        $service->transferWithFee($from, $to, 200, self::PIN);
        $this->assertSame(100.0, $service->transferRemainingToday($from));
        try {
            $service->transferWithFee($from->fresh(), $to->fresh(), 100.01, self::PIN);
            $this->fail('ต้องถูกปฏิเสธ');
        } catch (\Exception $e) {
            $this->assertStringContainsString('เพดานโอนต่อวัน', $e->getMessage());
            $this->assertStringContainsString('100.00', $e->getMessage());
        }
        $service->transferWithFee($from->fresh(), $to->fresh(), 100, self::PIN);
        $this->assertEquals(300.0, (float) $to->fresh()->balance);

        // วันใหม่เริ่มนับใหม่ · 0 = ไม่จำกัด
        $this->travel(1)->days();
        $service->transferWithFee($from->fresh(), $to->fresh(), 50, self::PIN);
        $this->setting('transfer_daily_limit', '0');
        $this->assertNull($service->transferRemainingToday($from));
        $service->transferWithFee($from->fresh(), $to->fresh(), 400, self::PIN);
        $this->assertEquals(750.0, (float) $to->fresh()->balance);
    }

    public function test_default_daily_limit_comes_from_the_migration(): void
    {
        Cache::forget('wallet_settings');
        $this->assertSame(50000.0, WalletSetting::transferDailyLimit());
    }

    public function test_transfer_fee_becomes_platform_revenue(): void
    {
        [$sender, $from, $to] = $this->pair();
        $before = $this->platformBalance('fee');

        app(WalletService::class)->transferWithFee($from, $to, 200, self::PIN);

        $row = PlatformTransaction::where('sub_type', 'wallet_transfer_fee')->sole();
        $this->assertEquals(5.0, (float) $row->amount);
        $this->assertSame((int) $sender->id, (int) $row->related_user_id);
        $this->assertEqualsWithDelta($before + 5, $this->platformBalance('fee'), 0.001);

        // ไม่มีค่าธรรมเนียม = ไม่มีรายการ
        $this->setting('transfer_fee_amount', '0');
        app(WalletService::class)->transferWithFee($from->fresh(), $to->fresh(), 50, self::PIN);
        $this->assertSame(1, PlatformTransaction::where('sub_type', 'wallet_transfer_fee')->count());
    }

    public function test_manually_completed_withdrawal_books_fee_and_rejected_one_does_not(): void
    {
        $user = $this->makeUser('ผู้ถอน');
        $make = fn () => \App\Models\WithdrawalRequest::create([
            'user_id' => $user->id, 'wallet_id' => $user->wallet->id, 'amount' => 500, 'fee' => 10, 'tax' => 15, 'net_amount' => 475,
            'currency' => 'THB', 'status' => 'approved', 'payment_type' => 'bank_transfer', 'payment_details' => ['type' => 'bank_transfer'], 'approved_at' => now(),
        ]);
        $admin = $this->admin();

        $paid = $make();
        app(WithdrawalService::class)->completeWithdrawal($paid, $admin, null, 'โอนเองแล้ว');
        $rejected = $make();
        app(WithdrawalService::class)->rejectWithdrawal($rejected, $admin, 'บัญชีผิด');

        $rows = PlatformTransaction::where('source_type', 'WithdrawalRequest')->get();
        $this->assertSame([(int) $paid->id], $rows->pluck('source_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['withdrawal_fee', 'withholding_tax'], $rows->pluck('sub_type')->all());
        $this->assertEqualsWithDelta(15.0, $this->platformBalance('withholding_tax'), 0.001);
    }

    // ───────────── เงินรางวัลที่เคยไม่เข้า ─────────────

    private function exchangeRequest(User $user, string $status = 'pending'): CoinExchangeRequest
    {
        $rate = CoinExchangeRate::create(['coins_amount' => 100, 'money_amount' => 10, 'rate' => 0.1, 'min_level' => 1, 'min_coins' => 100, 'is_active' => true]);

        return CoinExchangeRequest::create([
            'user_id' => $user->id, 'exchange_rate_id' => $rate->id, 'coins_amount' => 500, 'money_amount' => 50, 'exchange_rate' => 0.1, 'status' => $status,
        ]);
    }

    public function test_approving_a_coin_exchange_pays_the_wallet_once(): void
    {
        $user = $this->makeUser();
        $admin = $this->admin();
        $pending = $this->exchangeRequest($user);

        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.approve', $pending->id))->assertOk()->assertJsonPath('success', true);
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.approve', $pending->id))->assertStatus(400);
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.reject', $pending->id))->assertStatus(400);

        $this->assertEquals(50.0, $this->walletBalance($user));
        $tx = WalletTransaction::where('reference_type', 'CoinExchangeRequest')->where('reference_id', $pending->id)->sole();
        $this->assertSame('bonus', $tx->type);
        $this->assertSame('completed', $pending->fresh()->status);
        $this->assertSame((int) $tx->id, (int) $pending->fresh()->wallet_transaction_id);

        // คำขอที่ค้าง approved จากบั๊กเดิม (ยังไม่มีรายการเงิน) กดอนุมัติซ้ำเพื่อจ่ายได้
        $stuck = $this->exchangeRequest($user, 'approved');
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.approve', $stuck->id))->assertOk();
        $this->assertEquals(100.0, $this->walletBalance($user));
    }

    public function test_two_admins_approving_the_same_exchange_pay_once_and_record_who(): void
    {
        $user = $this->makeUser();
        [$first, $second] = [$this->admin(), $this->admin()];
        $request = $this->exchangeRequest($user);

        // ทั้งสองคนเปิดหน้าไว้ตอนยังรอตรวจ (สำเนาในหน่วยความจำยังเป็น pending ทั้งคู่)
        $a = CoinExchangeRequest::findOrFail($request->id);
        $b = CoinExchangeRequest::findOrFail($request->id);
        $a->approve($first->id);
        try {
            $b->approve($second->id);
            $this->fail('คนที่สองต้องจ่ายไม่ได้');
        } catch (\DomainException $e) {
            $this->assertSame('คำขอนี้ถูกดำเนินการไปแล้ว', $e->getMessage());
        }

        $this->assertEquals(50.0, $this->walletBalance($user));
        $tx = WalletTransaction::where('reference_type', 'CoinExchangeRequest')->where('reference_id', $request->id)->sole();
        $this->assertSame((int) $first->id, (int) $tx->metadata['approved_by']);
        $this->assertSame((int) $first->id, (int) $request->fresh()->approved_by);
        $this->assertNotNull($request->fresh()->approved_at);
    }

    public function test_paid_exchange_without_a_linked_transaction_cannot_be_paid_or_refunded_again(): void
    {
        $user = $this->makeUser();
        VideoCoin::create(['user_id' => $user->id, 'balance' => 0, 'lifetime_earned' => 500, 'lifetime_spent' => 500, 'lifetime_exchanged' => 500]);
        $admin = $this->admin();
        $request = $this->exchangeRequest($user);
        $request->approve($admin->id);
        // จำลองคำขอที่เงินเข้าแล้วแต่สถานะ/เลขรายการไม่ถูกบันทึก
        $request->forceFill(['status' => 'approved', 'wallet_transaction_id' => null])->save();

        $this->actingAs($admin)->get(route('admin.video-rewards.exchange.requests', ['status' => 'approved']))
            ->assertOk()->assertDontSee(route('admin.video-rewards.exchange.approve', $request->id));
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.approve', $request->id))->assertStatus(400);
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.reject', $request->id))->assertStatus(400);

        $this->assertEquals(50.0, $this->walletBalance($user));
        $this->assertEquals(0.0, (float) VideoCoin::where('user_id', $user->id)->value('balance'));
    }

    public function test_repaying_a_stuck_exchange_keeps_both_admins_on_record(): void
    {
        $user = $this->makeUser();
        [$first, $second] = [$this->admin(), $this->admin()];
        $stuck = $this->exchangeRequest($user, 'approved');
        $stuck->forceFill(['approved_by' => $first->id])->save();

        $this->actingAs($second)->postJson(route('admin.video-rewards.exchange.approve', $stuck->id))->assertOk();
        $this->actingAs($first)->postJson(route('admin.video-rewards.exchange.approve', $stuck->id))->assertStatus(400);

        $tx = WalletTransaction::where('reference_type', 'CoinExchangeRequest')->where('reference_id', $stuck->id)->sole();
        $this->assertSame((int) $second->id, (int) $tx->metadata['approved_by']);
        $this->assertSame((int) $first->id, (int) $tx->metadata['first_approved_by']);
        $this->assertEquals(50.0, $this->walletBalance($user));
    }

    public function test_rejecting_a_coin_exchange_returns_the_coins_once(): void
    {
        $user = $this->makeUser();
        VideoCoin::create(['user_id' => $user->id, 'balance' => 0, 'lifetime_earned' => 500, 'lifetime_spent' => 500, 'lifetime_exchanged' => 500]);
        $request = $this->exchangeRequest($user);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.reject', $request->id), ['note' => 'ทดสอบ'])->assertOk();
        $this->actingAs($admin)->postJson(route('admin.video-rewards.exchange.reject', $request->id), ['note' => 'ทดสอบ'])->assertStatus(400);

        $this->assertEquals(500.0, (float) VideoCoin::where('user_id', $user->id)->value('balance'));
        $this->assertEquals(0.0, $this->walletBalance($user));
    }

    public function test_quest_money_reward_reaches_the_wallet_once(): void
    {
        $user = $this->makeUser();
        $quest = VideoQuest::create(['name' => 'ดูครบ 5 คลิป', 'type' => 'watch_videos', 'frequency' => 'daily', 'target_value' => 5, 'reward_coins' => 20, 'reward_money' => 7.5, 'is_active' => true]);
        UserQuestProgress::create([
            'user_id' => $user->id, 'quest_id' => $quest->id, 'current_progress' => 5, 'target_value' => 5, 'progress_percentage' => 100,
            'completed' => true, 'completed_at' => now(), 'coins_earned' => 20, 'exp_earned' => 0, 'money_earned' => 7.5,
            'period_start' => $quest->getCurrentPeriod()['start'], 'period_end' => $quest->getCurrentPeriod()['end'],
        ]);
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/video-rewards/quests/{$quest->id}/claim")->assertOk()->assertJsonPath('success', true);
        $this->postJson("/api/v1/video-rewards/quests/{$quest->id}/claim")->assertStatus(400);

        $this->assertEquals(7.5, $this->walletBalance($user));
        $this->assertEquals(20.0, (float) VideoCoin::where('user_id', $user->id)->value('balance'));
    }

    public function test_video_referral_reward_pays_money_once(): void
    {
        $referrer = $this->makeUser();
        $reward = VideoReferralReward::create([
            'referrer_id' => $referrer->id, 'referred_id' => $this->makeUser()->id, 'reward_type' => 'signup', 'coins_amount' => 10, 'money_amount' => 3,
        ]);

        $this->assertNotNull($reward->claim());
        $this->assertNull(VideoReferralReward::find($reward->id)->claim());
        $this->assertTrue($reward->claimed);
        $this->assertEquals(3.0, $this->walletBalance($referrer));
    }

    // ───────────── แพ็กเกจเติมกระเป๋า ─────────────

    public function test_topup_package_credits_what_was_paid_and_refund_does_not_pay_again(): void
    {
        $category = ProductCategory::where('slug', Product::WALLET_TOPUP_CATEGORY_SLUG)->first()
            ?? ProductCategory::create(['name' => 'เติมเงิน', 'slug' => Product::WALLET_TOPUP_CATEGORY_SLUG, 'is_active' => true]);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $package = $this->makeProduct($this->makeSeller(), 500, ['category_id' => $category->id, 'is_virtual' => true]);
        $service = app(WalletTopupPackageService::class);

        // ลด 50 บาท → เติมเท่าที่จ่ายจริง
        $order = $this->makePaidOrder($buyer, [[$package, 1]], 0, ['total_amount' => 450]);
        $this->assertNotNull($service->creditForOrder($order));
        $service->creditForOrder($order);
        $this->assertEquals(450.0, $this->walletBalance($buyer));
        $this->assertSame('deposit', WalletTransaction::where('reference_type', WalletTopupPackageService::REFERENCE_TYPE)->sole()->type);

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'ยกเลิก');
        $this->assertEquals(450.0, $this->walletBalance($buyer), 'เงินเข้ากระเป๋าไปแล้ว ห้ามคืนซ้ำ');

        // ยังไม่จ่าย / สินค้าธรรมดา = ไม่เติม
        $this->assertNull($service->creditForOrder($this->makePaidOrder($buyer, [[$package, 1]], 0, ['payment_status' => 'pending'])));
        $this->assertNull($service->creditForOrder($this->makePaidOrder($buyer, [[$this->makeProduct($this->makeSeller(), 100), 1]])));
    }

    // ───────────── หักเงินคืนจากกระเป๋า ─────────────

    public function test_refund_debt_is_taken_from_the_wallet_first_then_becomes_debt(): void
    {
        $service = app(DebtCollectionService::class);

        $rich = $this->makeUser('มีเงินพอ');
        $this->setShopBalance($rich, 100);
        $this->assertNull($service->createDebtFromRefund($rich->id, 30, 'Order', 1, 'หักคืน'));
        $this->assertEquals(70.0, $this->shopBalance($rich));
        $tx = WalletTransaction::where('user_id', $rich->id)->sole();
        $this->assertSame('fee', $tx->type);
        $this->assertEquals(30.0, (float) $tx->amount);
        $this->assertEquals(100.0, (float) $tx->balance_before);

        $poor = $this->makeUser('เงินไม่พอ');
        $this->setShopBalance($poor, 20);
        $debt = $service->createDebtFromRefund($poor->id, 50, 'Order', 2, 'หักคืน');
        $this->assertEquals(0.0, $this->shopBalance($poor));
        $this->assertEquals(30.0, (float) $debt->remaining_amount);

        // กระเป๋าถูกระงับ → ทั้งยอดเป็นหนี้ ไม่ล้ม
        $frozen = $this->makeUser('ถูกระงับ');
        $this->setShopBalance($frozen, 100);
        $frozen->wallet->forceFill(['status' => 'suspended'])->save();
        $this->assertInstanceOf(WalletDebt::class, $service->createDebtFromRefund($frozen->id, 40, 'Order', 3, 'หักคืน'));
        $this->assertEquals(100.0, $this->shopBalance($frozen));
    }
}
