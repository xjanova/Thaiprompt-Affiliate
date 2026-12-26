<?php

namespace Tests\Feature\Money;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\GpSplitService;
use App\Services\Payment\PaymentService;
use App\Services\RefundService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 🔒 (2026-12-22) ฐานข้อมูลชนล็อก (deadlock) กลางงานเงิน → ต้องล้มทั้งก้อนแล้วเริ่มใหม่ ห้ามกลืน error แล้วทำต่อ
 *
 * InnoDB ย้อนทั้ง transaction เมื่อชนล็อก ถ้าโค้ดจับ error แล้วเดินต่อ ส่วนที่เหลือจะถูกเขียนแบบ autocommit
 * = คืนเงินครึ่งเดียว / จ่ายส่วนแบ่งแค่บางคน / ออเดอร์หายแต่ตอบว่าสั่งสำเร็จ
 */
class TransactionDeadlockSafetyTest extends MoneyTestCase
{
    private const DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private MlmMember $business;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        Cache::flush();

        $plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);

        // นักธุรกิจ 1 คน = ชั้น 1 ของผู้ซื้อ (ผู้บริโภคที่เขาแนะนำมา)
        $this->business = MlmMember::create([
            'user_id' => $this->makeUser('นักธุรกิจ')->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'GPTX'.Str::random(4),
            'unilevel_level' => 1, 'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
            'member_type' => MlmMember::TYPE_BUSINESS, 'business_since' => now()->subMonth(),
        ]);

        $this->buyer = $this->makeUser('ผู้ซื้อ');
        MlmMember::create([
            'user_id' => $this->buyer->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'GPTB'.Str::random(4),
            'original_sponsor_id' => $this->business->id, 'unilevel_sponsor_id' => $this->business->id,
            'unilevel_level' => 2, 'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
        ]);
    }

    /** ออเดอร์ชำระแล้ว + GP 100 บาทเข้ากระเป๋า fee แล้ว (ยังไม่เปลี่ยนสถานะเป็นส่งสำเร็จ) */
    private function paidOrderWithGp(): Order
    {
        $order = $this->makePaidOrder($this->buyer, []);
        PlatformWallet::getFeeWallet()->addFunds(100, 'order_fee', 'Order', (int) $order->id);

        return $order;
    }

    private function unpaidOrder(User $buyer, string $method): Order
    {
        return $this->makePaidOrder($buyer, [[$this->makeProduct($this->makeSeller(10.0), 100), 1]], 0, [
            'status' => 'pending', 'payment_status' => 'pending', 'paid_at' => null, 'payment_method' => $method,
        ]);
    }

    /** จำลอง InnoDB เลือกคำสั่งที่ตรงเงื่อนไขเป็นเหยื่อ deadlock */
    private function deadlockWhen(callable $matches): void
    {
        DB::beforeExecuting(function (string $query, array $bindings) use ($matches) {
            if ($matches(strtolower($query), $bindings)) {
                throw new \PDOException(self::DEADLOCK);
            }
        });
    }

    private function assertDeadlockEscapes(callable $work): void
    {
        $level = DB::transactionLevel();

        try {
            $work();
        } catch (\Throwable $e) {
            $this->assertTrue(TransactionGuard::isConcurrencyError($e), 'ต้องเป็น error ชนล็อก ได้ '.get_class($e).': '.$e->getMessage());
            // ตัวนับชั้น transaction ต้องกลับมาเท่าเดิม ไม่งั้นงานถัดไปจะเขียนแบบ autocommit
            $this->assertSame($level, DB::transactionLevel());

            return;
        }

        $this->fail('ชนล็อกกลาง transaction ต้องโยนออกมา ไม่ใช่ถูกกลืนแล้วทำต่อ');
    }

    // =====================================================
    // แบ่งกำไร (GP)
    // =====================================================

    public function test_deadlock_while_collecting_debt_fails_the_whole_split_instead_of_paying_half(): void
    {
        $order = $this->paidOrderWithGp();
        Order::withoutEvents(fn () => $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays(8)])->save());
        WalletDebt::createDebt((int) $this->business->user_id, 5, 'Test', 1, 'หนี้ทดสอบ', null, 1, []);

        $this->deadlockWhen(fn (string $q) => str_contains($q, 'wallet_debts') && str_contains($q, 'for update'));

        $this->assertDeadlockEscapes(fn () => app(GpSplitService::class)->splitOrder($order));
    }

    public function test_split_from_an_order_update_inside_another_transaction_waits_for_commit(): void
    {
        $order = $this->paidOrderWithGp();

        DB::transaction(function () use ($order) {
            $order->update(['status' => 'delivered', 'delivered_at' => now()->subDays(8)]);

            $this->assertSame(0, GpSplitPayout::where('order_id', $order->id)->count(), 'ยังไม่ commit ต้องยังไม่แบ่ง');
        });

        $this->assertTrue(
            GpSplitPayout::where('order_id', $order->id)->where('role', GpSplitPayout::ROLE_MANAGEMENT)->where('mlm_member_id', $this->business->id)->exists(),
            'commit แล้วต้องแบ่ง · ชั้น 1 = นักธุรกิจที่แนะนำผู้ซื้อ'
        );
    }

    public function test_rolled_back_order_update_does_not_split(): void
    {
        $order = $this->paidOrderWithGp();

        try {
            DB::transaction(function () use ($order) {
                $order->update(['status' => 'delivered', 'delivered_at' => now()->subDays(8)]);
                throw new \RuntimeException('งานไรเดอร์ล้ม');
            });
        } catch (\RuntimeException) {
            // ตั้งใจให้ย้อน
        }

        $this->assertSame(0, GpSplitPayout::where('order_id', $order->id)->count());
    }

    public function test_order_update_outside_a_transaction_still_splits_right_away(): void
    {
        $order = $this->paidOrderWithGp();

        $order->update(['status' => 'delivered', 'delivered_at' => now()->subDays(8)]);

        $this->assertGreaterThan(0, GpSplitPayout::where('order_id', $order->id)->count());
    }

    // =====================================================
    // คืนเงิน
    // =====================================================

    public function test_deadlock_while_taking_shares_back_fails_the_whole_refund(): void
    {
        $order = $this->makePaidOrder($this->buyer, [[$this->makeProduct($this->makeSeller(10.0), 100), 1]]);
        PlatformWallet::getFeeWallet()->addFunds(100, 'order_fee', 'Order', (int) $order->id);
        $order->update(['status' => 'delivered', 'delivered_at' => now()->subDays(8)]);
        $this->assertGreaterThan(0, (float) Wallet::where('user_id', $this->business->user_id)->value('balance'), 'นักธุรกิจต้องได้ส่วนแบ่งก่อน');

        // ชนล็อกตอนดึงส่วนแบ่งคืนจากกระเป๋านักธุรกิจ
        $walletId = (int) Wallet::where('user_id', $this->business->user_id)->value('id');
        $this->deadlockWhen(fn (string $q, array $b) => str_starts_with($q, 'update `wallets`') && in_array($walletId, array_map('intval', $b), true));

        $this->assertDeadlockEscapes(fn () => app(RefundService::class)->processFullRefund($order->fresh(), null, 'ทดสอบ'));
    }

    // =====================================================
    // ปิดบิล
    // =====================================================

    public function test_deadlock_during_order_events_does_not_leave_the_bill_half_closed(): void
    {
        $order = $this->unpaidOrder($this->buyer, 'promptpay');
        $bill = app(PaymentService::class)->createOrderPayment($order, 'promptpay');

        // ตัวเฝ้าออเดอร์แบ่งเงินร้าน/แพลตฟอร์มตอนออเดอร์กลายเป็นจ่ายแล้ว → ชนล็อกที่กระเป๋าแพลตฟอร์ม
        $this->deadlockWhen(fn (string $q) => str_starts_with($q, 'update `platform_wallets`'));

        $this->assertDeadlockEscapes(fn () => app(PaymentService::class)->completePayment($bill));
    }

    public function test_outermost_transaction_is_retried_after_a_deadlock(): void
    {
        // RefreshDatabase เปิด transaction ครอบเทสต์ไว้ → ทดสอบกติกา "ลองใหม่เฉพาะชั้นนอกสุด" ด้วยการนับรอบของตัวช่วยโดยตรง
        $this->assertGreaterThan(1, TransactionGuard::ATTEMPTS);
        $this->assertTrue(TransactionGuard::isConcurrencyError(new \PDOException(self::DEADLOCK)));
        $this->assertTrue(TransactionGuard::isConcurrencyError(new \RuntimeException('ห่ออีกชั้น', 0, new \PDOException(self::DEADLOCK))));
        $this->assertFalse(TransactionGuard::isConcurrencyError(new \RuntimeException('ยอดเงินไม่พอ')));

        // error ธรรมดาใน transaction ห้ามถูกโยนต่อ (พฤติกรรมเดิมของจุดที่ห้ามทำให้งานหลักล้ม)
        DB::transaction(fn () => TransactionGuard::rethrowIfAborted(new \RuntimeException('ธรรมดา')));
        $this->expectException(\PDOException::class);
        DB::transaction(fn () => TransactionGuard::rethrowIfAborted(new \PDOException(self::DEADLOCK)));
    }

    // =====================================================
    // จ่ายด้วยกระเป๋า: หักเงินกับปิดบิลต้องไปด้วยกัน
    // =====================================================

    public function test_wallet_is_not_charged_when_closing_the_bill_fails(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อกระเป๋า', 500);
        $order = $this->unpaidOrder($buyer, 'wallet');
        $bill = app(PaymentService::class)->createOrderPayment($order, 'wallet');

        $service = new class extends PaymentService
        {
            protected function completeOrderPayment(\App\Models\PaymentTransaction $transaction, ?float $verifiedAmount = null)
            {
                throw new \Exception('ปิดบิลไม่สำเร็จ');
            }
        };

        $result = $service->processPayment($bill->fresh(), []);

        $this->assertFalse($result['success']);
        $this->assertSame(500.0, $this->walletBalance($buyer), 'ปิดบิลไม่ได้ = ต้องไม่ถูกหักเงิน');
        $this->assertSame(0, WalletTransaction::where('wallet_id', Wallet::where('user_id', $buyer->id)->value('id'))->count());
        $this->assertSame('failed', $bill->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
    }
}
