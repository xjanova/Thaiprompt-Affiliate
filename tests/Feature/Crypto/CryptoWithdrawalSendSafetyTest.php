<?php

namespace Tests\Feature\Crypto;

use App\Exceptions\BroadcastUncertainException;
use App\Models\CryptoAddress;
use App\Models\CryptoCurrency;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Models\CryptoWithdrawalRequest;
use App\Models\User;
use App\Services\Crypto\BlockchainTransactionService;
use App\Services\Crypto\WithdrawalProcessingService;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Web3\Providers\HttpProvider;
use Web3\RequestManagers\HttpRequestManager;
use Web3\Web3;

/**
 * ถอนคริปโต: คืนยอดได้เฉพาะเมื่อรู้แน่ว่าเหรียญยังไม่ออก และหนึ่งคำขอส่งได้ครั้งเดียว
 *
 * ใช้ blockchain ปลอมทั้งหมด ไม่มีเทสต์ไหนต่อเครือข่ายจริง
 */
class CryptoWithdrawalSendSafetyTest extends TestCase
{
    use RefreshDatabase;

    private const HASH = '0xabc0000000000000000000000000000000000000000000000000000000000001';

    private object $chain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Http::preventStrayRequests();
        Notification::fake();

        $this->chain = new class extends BlockchainTransactionService
        {
            public int $sends = 0;

            /** @var \Closure(): array */
            public \Closure $onSend;

            public array $status = ['status' => 'pending'];

            public function __construct() {}

            public function sendTransaction(CryptoWallet $wallet, string $toAddress, float $amount, CryptoCurrency $currency, string $network = 'ethereum'): array
            {
                $this->sends++;

                return ($this->onSend)();
            }

            public function checkTransactionStatus(string $txHash, string $network): array
            {
                return $this->status;
            }
        };
        $this->chain->onSend = fn () => ['success' => true, 'broadcast' => 'sent', 'tx_hash' => self::HASH];

        $this->app->instance(BlockchainTransactionService::class, $this->chain);
        $this->app->forgetInstance(WithdrawalProcessingService::class);
    }

    private function service(): WithdrawalProcessingService
    {
        return app(WithdrawalProcessingService::class);
    }

    /** คำขอถอน 5 + ค่าธรรมเนียม 0.5 จากกระเป๋าที่มี 10 */
    private function request(string $status = 'pending', array $user = []): CryptoWithdrawalRequest
    {
        $owner = User::factory()->create($user);
        $coin = CryptoCurrency::firstOrCreate(['code' => 'QAC'], [
            'name' => 'QAC', 'symbol' => 'QAC', 'network' => 'ethereum', 'decimals' => 18, 'is_active' => true,
        ]);
        $wallet = CryptoWallet::create(['user_id' => $owner->id, 'wallet_type' => 'custodial', 'status' => 'active', 'is_default' => true]);
        CryptoAddress::create([
            'crypto_wallet_id' => $wallet->id, 'crypto_currency_id' => $coin->id, 'network' => 'ethereum',
            'address' => '0x'.str_pad((string) $wallet->id, 40, '0', STR_PAD_LEFT), 'balance' => '10', 'is_active' => true,
        ]);

        return CryptoWithdrawalRequest::create([
            'user_id' => $owner->id, 'crypto_wallet_id' => $wallet->id, 'crypto_currency_id' => $coin->id,
            'to_address' => '0x'.str_repeat('b', 40), 'network' => 'ethereum',
            'amount' => '5', 'network_fee' => '0.5', 'platform_fee' => '0', 'total_fee' => '0.5', 'net_amount' => '4.5', 'status' => $status,
        ])->refresh();
    }

    private function approved(): CryptoWithdrawalRequest
    {
        $w = $this->request();
        $this->assertTrue($this->service()->approveWithdrawal($w));

        return $w;
    }

    /** ตรวจกระเป๋า + ยอดที่กันไว้ จากฐานข้อมูลจริง */
    private function assertMoney(CryptoWithdrawalRequest $w, string $balance, string $held): void
    {
        $this->assertSame(0, bccomp($balance, (string) DB::table('crypto_addresses')->where('crypto_wallet_id', $w->crypto_wallet_id)->value('balance'), 18), 'ยอดในกระเป๋าไม่ตรง');
        $this->assertSame(0, bccomp($held, (string) DB::table('crypto_withdrawal_requests')->where('id', $w->id)->value('locked_amount'), 18), 'ยอดที่กันไว้ไม่ตรง');
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    public function test_failure_before_broadcast_refunds_exactly_once(): void
    {
        $w = $this->approved();
        $this->assertMoney($w, '4.5', '5.5');
        $stale = CryptoWithdrawalRequest::find($w->id);
        $this->chain->onSend = fn () => ['success' => false, 'broadcast' => 'not_sent', 'error' => 'No address found for this network'];

        $this->assertFalse($this->service()->executeWithdrawal($w));

        $this->assertSame('failed', $w->status);
        $this->assertSame('failed', $w->fresh()->status);
        $this->assertMoney($w, '10', '0');

        // โมเดลเก่าที่ยังเห็นเป็น approved ต้องส่งซ้ำ ปฏิเสธ หรือยกเลิกเพื่อเอายอดคืนอีกไม่ได้
        $this->assertFalse($this->service()->executeWithdrawal($stale));
        foreach (['rejectWithdrawal' => ['ลอง'], 'cancelWithdrawal' => []] as $method => $args) {
            $old = CryptoWithdrawalRequest::find($w->id)->forceFill(['status' => 'approved', 'locked_amount' => '5.5']);
            try {
                $this->service()->{$method}($old, ...$args);
                $this->fail($method.' ต้องไม่ผ่าน');
            } catch (\RuntimeException) {
            }
        }
        $this->assertSame(1, $this->chain->sends);
        $this->assertMoney($w, '10', '0');
    }

    public function test_sent_coin_is_never_refunded_when_saving_the_result_fails(): void
    {
        $w = $this->approved();
        $stale = CryptoWithdrawalRequest::find($w->id);
        CryptoWithdrawalRequest::updating(function ($row) {
            if ($row->isDirty('tx_hash')) {
                throw new \RuntimeException('db write failed');
            }
        });

        $this->assertFalse($this->service()->executeWithdrawal($w));

        $row = $w->fresh();
        $this->assertSame('send_review', $row->status);
        $this->assertSame(self::HASH, $row->tx_hash);
        $this->assertSame('send_review', $w->status);
        $this->assertMoney($w, '4.5', '5.5');

        $this->assertFalse($this->service()->executeWithdrawal($stale));
        $this->assertSame(1, $this->chain->sends);
        $this->assertMoney($w, '4.5', '5.5');
    }

    public function test_sent_coin_stays_locked_when_the_database_is_down_and_is_flagged_later(): void
    {
        $w = $this->approved();
        $down = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$down) {
            if ($down && str_contains($sql, 'crypto_withdrawal_requests')) {
                throw new \RuntimeException('server has gone away');
            }
        });
        $this->chain->onSend = function () use (&$down) {
            $down = true;

            return ['success' => true, 'broadcast' => 'sent', 'tx_hash' => self::HASH];
        };
        Log::spy();

        $this->assertFalse($this->service()->executeWithdrawal($w));
        $down = false;

        // tx_hash ต้องเหลือใน log อย่างน้อยหนึ่งที่
        Log::shouldHaveReceived('critical')->withArgs(fn ($m, $c) => ($c['tx_hash'] ?? null) === self::HASH && $c['withdrawal_id'] === $w->id)->atLeast()->once();
        $this->assertSame('sending', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '5.5');

        // ยังไม่ครบเวลา = อาจกำลังส่งอยู่จริง ห้ามแตะ
        $this->service()->processPendingWithdrawals();
        $this->assertSame('sending', $w->fresh()->status);

        $this->travel(16)->minutes();
        $this->service()->processPendingWithdrawals();
        $this->assertSame('send_review', $w->fresh()->status);
        $this->assertSame(1, $this->chain->sends);
        $this->assertMoney($w, '4.5', '5.5');
    }

    public static function unknownResults(): array
    {
        return [
            'timeout หลุดออกมาเป็น exception' => [fn () => throw new \RuntimeException('cURL error 28: Operation timed out')],
            'PHP Error ระหว่างส่ง' => [fn () => throw new \TypeError('Return value must be of type string, null returned')],
            'บริการบอกว่าไม่แน่ใจ' => [fn () => ['success' => false, 'broadcast' => 'unknown', 'error' => 'timed out']],
            'ล้มแต่ไม่บอกว่าส่งหรือยัง' => [fn () => ['success' => false, 'error' => 'boom']],
            'สำเร็จแต่ไม่มี tx_hash' => [fn () => ['success' => true, 'broadcast' => 'sent', 'tx_hash' => '']],
        ];
    }

    #[DataProvider('unknownResults')]
    public function test_unknown_result_waits_for_a_human_instead_of_refunding(\Closure $onSend): void
    {
        $w = $this->approved();
        $this->chain->onSend = $onSend;

        $this->assertFalse($this->service()->executeWithdrawal($w));

        $this->assertSame('send_review', $w->status);
        $this->assertSame('send_review', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '5.5');

        // cron รอบถัดไปต้องไม่ส่งซ้ำและไม่คืนยอด
        $this->service()->processPendingWithdrawals();
        $this->service()->updateWithdrawalConfirmations();
        $this->assertSame(1, $this->chain->sends);
        $this->assertSame('send_review', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '5.5');
    }

    public function test_two_callers_send_once_and_no_transaction_is_open_while_sending(): void
    {
        $w = $this->approved();
        $second = CryptoWithdrawalRequest::find($w->id);
        $baseLevel = DB::transactionLevel();
        $levelWhileSending = null;
        $secondResult = null;

        // ผู้เรียกคนที่สองเข้ามาตอนคนแรกกำลังส่งพอดี
        $this->chain->onSend = function () use ($second, &$levelWhileSending, &$secondResult) {
            $levelWhileSending = DB::transactionLevel();
            $secondResult = $this->service()->executeWithdrawal($second);

            return ['success' => true, 'broadcast' => 'sent', 'tx_hash' => self::HASH];
        };

        $this->assertTrue($this->service()->executeWithdrawal($w));

        $this->assertSame($baseLevel, $levelWhileSending, 'ห้ามถือ transaction ระหว่างเรียกบล็อกเชน');
        $this->assertFalse($secondResult);
        $this->assertSame('sending', $second->status);
        $this->assertSame(1, $this->chain->sends);
        $this->assertSame('processing', $w->fresh()->status);
        $this->assertSame(self::HASH, $w->fresh()->tx_hash);
        $this->assertMoney($w, '4.5', '5.5');
    }

    public function test_approving_twice_takes_the_money_once_and_a_short_balance_takes_nothing(): void
    {
        $w = $this->request();
        $second = CryptoWithdrawalRequest::find($w->id);
        $this->assertTrue($this->service()->approveWithdrawal($w));
        try {
            $this->service()->approveWithdrawal($second);
            $this->fail('อนุมัติซ้ำต้องไม่ผ่าน');
        } catch (\RuntimeException) {
        }
        $this->assertMoney($w, '4.5', '5.5');

        // ยอดเหลือ 4.5 ไม่พอ 5.5
        $next = $w->replicate(['tx_hash', 'locked_amount', 'locked_address_id', 'request_id']);
        $next->forceFill(['status' => 'pending'])->save();
        $this->assertFalse($this->service()->approveWithdrawal($next));
        $this->assertSame('failed', $next->fresh()->status);
        $this->assertMoney($next, '4.5', '0');
    }

    public function test_reject_refunds_an_approved_request_once_and_refuses_one_being_sent(): void
    {
        $w = $this->approved();
        $second = CryptoWithdrawalRequest::find($w->id);
        $this->service()->rejectWithdrawal($w, 'ที่อยู่ผิด');
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertMoney($w, '10', '0');
        try {
            $this->service()->rejectWithdrawal($second, 'ซ้ำ');
            $this->fail('ปฏิเสธซ้ำต้องไม่ผ่าน');
        } catch (\RuntimeException) {
        }
        $this->assertFalse($this->service()->executeWithdrawal($second));
        $this->assertSame(0, $this->chain->sends);
        $this->assertMoney($w, '10', '0');

        $sending = $this->approved();
        $stale = CryptoWithdrawalRequest::find($sending->id);
        $this->chain->onSend = function () use ($stale) {
            $this->assertThrows(fn () => $this->service()->rejectWithdrawal($stale, 'ระหว่างส่ง'), \RuntimeException::class);
            $this->assertThrows(fn () => $this->service()->cancelWithdrawal($stale), \RuntimeException::class);

            return ['success' => true, 'broadcast' => 'sent', 'tx_hash' => self::HASH];
        };
        $this->assertTrue($this->service()->executeWithdrawal($sending));
        $this->assertMoney($sending, '4.5', '5.5');
    }

    public function test_refund_reaches_the_original_address_even_after_the_wallet_was_deleted(): void
    {
        $w = $this->approved();
        CryptoAddress::where('crypto_wallet_id', $w->crypto_wallet_id)->delete();
        CryptoWallet::whereKey($w->crypto_wallet_id)->delete();

        $this->assertFalse($this->service()->executeWithdrawal($w));

        $this->assertSame(0, $this->chain->sends);
        $this->assertSame('failed', $w->fresh()->status);
        $this->assertMoney($w, '10', '0');
    }

    public function test_chain_result_settles_the_held_amount_once(): void
    {
        $ok = $this->approved();
        $this->service()->executeWithdrawal($ok);
        $this->chain->status = ['status' => 'confirmed', 'confirmations' => 20];
        $this->assertSame(1, $this->service()->updateWithdrawalConfirmations()['confirmed']);
        $this->assertSame(0, $this->service()->updateWithdrawalConfirmations()['confirmed']);
        $this->assertSame('completed', $ok->fresh()->status);
        $this->assertMoney($ok, '4.5', '0');

        $reverted = $this->approved();
        $this->service()->executeWithdrawal($reverted);
        $this->chain->status = ['status' => 'failed'];
        $this->assertSame(1, $this->service()->updateWithdrawalConfirmations()['failed']);
        $this->assertSame(0, $this->service()->updateWithdrawalConfirmations()['failed']);
        $this->assertSame('failed', $reverted->fresh()->status);
        $this->assertMoney($reverted, '10', '0');
    }

    public function test_cron_sends_verified_users_holds_others_for_review_and_keeps_a_status_set_by_someone_else(): void
    {
        $auto = $this->request('pending', ['kyc_status' => 'approved']);
        $manual = $this->request('pending', ['kyc_status' => 'not_submitted']);

        $results = $this->service()->processPendingWithdrawals();

        $this->assertSame(['processed' => 2, 'approved' => 1, 'rejected' => 0, 'sent' => 1, 'errors' => 0], $results);
        $this->assertSame('processing', $auto->fresh()->status);
        $this->assertSame('reviewing', $manual->fresh()->status);

        // มีคนอนุมัติตัดหน้าระหว่างที่ cron กำลังพิจารณา: error ของ cron ห้ามทับเป็น failed
        $raced = $this->request('pending', ['kyc_status' => 'approved']);
        $service = new class($this->chain, app(\App\Services\Crypto\CryptoWalletService::class)) extends WithdrawalProcessingService
        {
            public ?\Closure $before = null;

            protected function shouldAutoApprove(CryptoWithdrawalRequest $withdrawal): bool
            {
                ($this->before)($withdrawal);

                return true;
            }
        };
        $service->before = fn ($w) => $this->service()->approveWithdrawal(CryptoWithdrawalRequest::find($w->id));

        $this->assertSame(1, $service->processPendingWithdrawals()['errors']);
        $this->assertSame('approved', $raced->fresh()->status);
        $this->assertMoney($raced, '4.5', '5.5');
    }

    public function test_user_cancel_works_while_pending_and_cannot_overwrite_an_approved_request(): void
    {
        $w = $this->request();
        $this->actingAs($w->user)->delete(route('user.crypto-wallet.withdrawal.cancel', $w->id))->assertSessionHas('success');
        $this->assertSame('cancelled', $w->fresh()->status);

        $w = $this->approved();
        $this->actingAs($w->user)->delete(route('user.crypto-wallet.withdrawal.cancel', $w->id))->assertSessionHas('error');
        $this->assertSame('approved', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '5.5');
    }

    public function test_admin_desk_tells_the_truth_and_never_resends_a_request_under_review(): void
    {
        $this->actingAs($this->admin());

        $failed = $this->request();
        $this->chain->onSend = fn () => ['success' => false, 'broadcast' => 'not_sent', 'error' => 'no route'];
        $this->post(route('admin.crypto.withdrawals.approve', $failed->id))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'คืนยอดเข้ากระเป๋าผู้ใช้แล้ว'));

        $unknown = $this->request();
        $this->chain->onSend = fn () => throw new \RuntimeException('timed out');
        $this->post(route('admin.crypto.withdrawals.approve', $unknown->id))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ห้ามส่งซ้ำ') && ! str_contains($m, 'คืนยอดเข้ากระเป๋าผู้ใช้แล้ว'));

        $this->post(route('admin.crypto.withdrawals.approve', $unknown->id))->assertSessionHas('error');
        $this->post(route('admin.crypto.withdrawals.reject', $unknown->id), ['reason' => 'ลอง'])->assertSessionHas('error');
        $this->assertSame(2, $this->chain->sends);
        $this->assertSame('send_review', $unknown->fresh()->status);
        $this->assertMoney($unknown, '4.5', '5.5');

        $this->get(route('admin.crypto.withdrawals', ['status' => 'send_review']))->assertOk()
            ->assertSee('ต้องตรวจการส่ง')
            ->assertSee('ห้ามส่งซ้ำและห้ามคืนยอดจนกว่าจะตรวจบนบล็อกเชน')
            ->assertDontSee(route('admin.crypto.withdrawals.approve', $unknown->id));

        $this->actingAs($unknown->user)->get(route('user.crypto-wallet.withdrawals'))->assertOk()->assertSee('กำลังตรวจสอบการส่ง');
    }

    /** คำขอที่ค้างตรวจการส่ง (มีหรือไม่มี tx hash) */
    private function underReview(?string $hash = null): CryptoWithdrawalRequest
    {
        $w = $this->approved();
        $w->forceFill(['status' => 'send_review', 'tx_hash' => $hash, 'send_started_at' => now()])->save();

        return $w;
    }

    private function resolve(CryptoWithdrawalRequest $w, string $outcome, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.crypto.withdrawals.resolve', $w->id), $extra + [
            'withdrawal_id' => $w->id, 'outcome' => $outcome, 'checked' => '1', 'note' => 'ตรวจบนบล็อกเชนแล้วตรงกับคำขอ',
        ]);
    }

    public function test_admin_closes_a_review_as_sent_without_refunding(): void
    {
        $this->actingAs($admin = $this->admin());
        $hash = '0x'.str_repeat('Ab', 32);

        $w = $this->underReview();
        $this->resolve($w, 'sent')->assertSessionHas('error', 'ต้องใส่ tx hash ของธุรกรรมที่ส่งสำเร็จ');
        $this->resolve($w, 'sent', ['tx_hash' => '0x123'])->assertSessionHasErrors('tx_hash');
        $this->assertSame('send_review', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '5.5');

        $this->resolve($w, 'sent', ['tx_hash' => $hash])->assertSessionHas('success');
        $row = $w->fresh();
        $this->assertSame('completed', $row->status);
        $this->assertSame(strtolower($hash), $row->tx_hash);
        $this->assertNotNull($row->completed_at);
        $this->assertSame($admin->id, $row->metadata['send_review']['admin_id']);
        $this->assertSame('sent', $row->metadata['send_review']['result']);
        $this->assertMoney($w, '4.5', '0');

        // ปิดแล้วเปลี่ยนใจคืนยอดไม่ได้
        $this->resolve($w, 'not_sent')->assertSessionHas('error');
        $this->assertSame('completed', $w->fresh()->status);
        $this->assertMoney($w, '4.5', '0');

        // tx hash เดียวใช้ปิดสองคำขอไม่ได้ แม้พิมพ์แบบไม่มี 0x
        $other = $this->underReview();
        $this->resolve($other, 'sent', ['tx_hash' => substr($hash, 2)])->assertSessionHas('error', fn ($m) => str_contains($m, 'คำขออื่น'));
        $this->assertSame('send_review', $other->fresh()->status);

        // hash ที่ระบบเก็บไว้เองไม่ถูกแทนด้วยค่าที่ส่งมา
        $known = $this->underReview(self::HASH);
        $this->resolve($known, 'sent', ['tx_hash' => '0x'.str_repeat('c', 64)])->assertSessionHas('success');
        $this->assertSame(self::HASH, $known->fresh()->tx_hash);
        $this->assertSame(0, $this->chain->sends);
    }

    public function test_admin_closes_a_review_as_not_sent_and_refunds_once(): void
    {
        $this->actingAs($this->admin());
        $w = $this->underReview();

        $this->resolve($w, 'not_sent')->assertSessionHas('success');
        $this->assertSame('failed', $w->fresh()->status);
        $this->assertNotNull($w->fresh()->failed_at);
        $this->assertMoney($w, '10', '0');

        foreach (['not_sent', 'sent'] as $outcome) {
            $this->resolve($w, $outcome, ['tx_hash' => '0x'.str_repeat('d', 64)])->assertSessionHas('error');
        }
        $this->assertSame('failed', $w->fresh()->status);
        $this->assertMoney($w, '10', '0');
    }

    public function test_a_review_cannot_be_closed_without_evidence_by_its_owner_or_by_a_normal_user(): void
    {
        $admin = $this->admin();
        $w = $this->underReview();

        $this->actingAs($admin);
        $this->resolve($w, 'not_sent', ['checked' => '0'])->assertSessionHasErrors('checked');
        $this->resolve($w, 'not_sent', ['note' => 'สั้น'])->assertSessionHasErrors('note');
        $this->resolve($w, 'other')->assertSessionHasErrors('outcome');

        // แอดมินปิดคำขอของตัวเองไม่ได้ และหน้าจอไม่ให้ปุ่ม
        $own = $this->underReview();
        $own->forceFill(['user_id' => $admin->id])->save();
        $this->resolve($own, 'not_sent')->assertSessionHas('error', 'ห้ามปิดคำขอถอนของตัวเอง');
        $this->get(route('admin.crypto.withdrawals', ['status' => 'send_review']))->assertOk()
            ->assertSee(route('admin.crypto.withdrawals.resolve', $w->id))
            ->assertDontSee(route('admin.crypto.withdrawals.resolve', $own->id))
            ->assertSee('ต้องให้แอดมินคนอื่นตรวจ');

        // คำขอที่ไม่ได้ค้างตรวจ ปิดด้วยปุ่มนี้ไม่ได้
        $approved = $this->approved();
        $this->resolve($approved, 'not_sent')->assertSessionHas('error');
        $this->assertSame('approved', $approved->fresh()->status);

        $this->actingAs($w->user);
        $response = $this->resolve($w, 'not_sent');
        $this->assertContains($response->status(), [302, 403]);
        $response->assertSessionMissing('success');

        foreach ([$w, $own, $approved] as $row) {
            $this->assertMoney($row, '4.5', '5.5');
        }
        $this->assertSame('send_review', $w->fresh()->status);
    }

    public static function nodeAnswers(): array
    {
        $timeout = fn () => throw new ConnectException('cURL error 28: timed out', new Request('POST', 'http://fake'));

        return [
            'ได้ tx_hash' => [fn ($cb) => $cb(null, self::HASH), self::HASH],
            'gas ไม่พอ = node ปฏิเสธชัด' => [fn ($cb) => $cb(new \RuntimeException('insufficient funds for gas * price + value'), null), \Exception::class],
            'timeout' => [$timeout, BroadcastUncertainException::class],
            'already known = อาจเคยส่งแล้ว' => [fn ($cb) => $cb(new \RuntimeException('already known'), null), BroadcastUncertainException::class],
            'nonce too low = อาจเคยส่งแล้ว' => [fn ($cb) => $cb(new \RuntimeException('nonce too low'), null), BroadcastUncertainException::class],
            'ไม่มีคำตอบ' => [fn ($cb) => null, BroadcastUncertainException::class],
            'คำตอบว่าง' => [fn ($cb) => $cb(null, null), BroadcastUncertainException::class],
        ];
    }

    #[DataProvider('nodeAnswers')]
    public function test_node_answers_are_classified(\Closure $answer, string $expected): void
    {
        // request manager ปลอม: ไม่มีการเปิด socket ออกไปไหน
        $manager = new class('http://fake', 1) extends HttpRequestManager
        {
            public \Closure $answer;

            public function sendPayload($payload, $callback)
            {
                ($this->answer)($callback);
            }
        };
        $manager->answer = $answer;
        $service = new class extends BlockchainTransactionService
        {
            public function __construct() {}

            public function broadcast(Web3 $web3): string
            {
                return $this->broadcastRawTransaction($web3, '0xabcd');
            }
        };

        try {
            $result = $service->broadcast(new Web3(new HttpProvider($manager)));
        } catch (\Exception $e) {
            $result = $e::class;
        }

        $this->assertSame($expected, $result);
    }

    public function test_send_keeps_the_hash_when_its_own_record_cannot_be_saved_and_reports_where_it_failed(): void
    {
        $w = $this->request();
        $wallet = $w->cryptoWallet;
        $wallet->setAttribute('type', 'custodial');

        $service = new class extends BlockchainTransactionService
        {
            public \Closure $execute;

            public ?CryptoTransaction $record = null;

            public function __construct() {}

            protected function getWalletBalance(CryptoWallet $wallet, CryptoCurrency $currency): float
            {
                return 100;
            }

            protected function estimateGasFee(string $network, CryptoCurrency $currency): float
            {
                return 1;
            }

            protected function createPendingTransaction(CryptoWallet $wallet, CryptoCurrency $currency, string $fromAddress, string $toAddress, float $amount, float $fee, string $type): CryptoTransaction
            {
                return $this->record = CryptoTransaction::create([
                    'user_id' => $wallet->user_id, 'crypto_wallet_id' => $wallet->id, 'crypto_currency_id' => $currency->id,
                    'network' => 'ethereum', 'type' => $type, 'amount' => $amount, 'fee' => $fee, 'status' => 'pending',
                ]);
            }

            protected function executeBlockchainTransaction(CryptoAddress $fromAddress, string $toAddress, float $amount, CryptoCurrency $currency, string $network): string
            {
                return ($this->execute)();
            }
        };
        $send = fn () => $service->sendTransaction($wallet, $w->to_address, 5, $w->currency, 'ethereum');

        $service->execute = fn () => throw new \Exception('no key');
        $this->assertSame('not_sent', $send()['broadcast']);
        $this->assertSame('failed', $service->record->fresh()->status);

        $service->execute = fn () => throw new BroadcastUncertainException('timed out');
        $this->assertSame('unknown', $send()['broadcast']);
        $this->assertSame('pending', $service->record->fresh()->status);

        CryptoTransaction::updating(fn () => throw new \RuntimeException('db write failed'));
        $service->execute = fn () => self::HASH;
        $result = $send();
        $this->assertTrue($result['success']);
        $this->assertSame('sent', $result['broadcast']);
        $this->assertSame(self::HASH, $result['tx_hash']);
    }
}
