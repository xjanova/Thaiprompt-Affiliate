<?php

namespace Tests\Feature\Analytics;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Services\Analytics\PlatformIncome;
use App\Services\Analytics\PlatformInsights;
use App\Services\Analytics\SalesBySource;
use App\Services\Escrow\EscrowService;
use App\Services\GpSplitService;
use App\Services\OrderDistributionService;
use App\Services\Refunds\ShopRefundService;
use App\Services\RefundService;
use App\Services\ServiceBookingService;
use App\Services\Wallet\WalletHoldService;
use App\Support\Analytics\Period;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ตัวเลขของหน้าภาพรวม: ยอดขายกับรายได้ของแพลตฟอร์มต้องไม่ปนกัน และทุกหน้าทุกไฟล์ต้องได้เลขเดียวกัน
 */
class PlatformFiguresTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    /** แถวดิบของตารางที่มีตารางแม่เยอะ (ทดสอบการรวมยอดเท่านั้น) */
    private function raw(string $table, array $row): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table($table)->insert($row + ['created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();
    }

    private function sales(string $period = '30d'): array
    {
        return app(SalesBySource::class)->totals(Period::preset($period));
    }

    private function income(string $period = '30d'): array
    {
        return app(PlatformIncome::class)->totals(Period::preset($period));
    }

    // ───────────── รายได้ของแพลตฟอร์ม ─────────────

    public function test_only_the_gp_of_a_sale_is_platform_revenue(): void
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$this->makeProduct($seller, 1000), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $this->assertEqualsWithDelta(1000, $this->sales()['net'], 0.001);
        $income = $this->income();
        $this->assertEqualsWithDelta(100, $income['revenue'], 0.001, 'เงินพักของผู้ขาย 900 บาทไม่ใช่รายได้');
        $this->assertEqualsWithDelta(100, $income['by_revenue']['gp_shop'], 0.001);
        $this->assertEqualsWithDelta(100, array_sum(array_column($income['buckets'], 'revenue')), 0.001, 'ผลรวมบนกราฟเท่ากับตัวเลขหัวหน้า');
    }

    public function test_full_refund_takes_the_sale_and_the_revenue_back(): void
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$this->makeProduct($seller, 1000), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        app(RefundService::class)->processFullRefund($order->fresh(), null, 'สินค้าหมด');

        $sales = $this->sales();
        $this->assertEqualsWithDelta(0, $sales['net'], 0.001);
        $this->assertEqualsWithDelta(1000, $sales['refunded'], 0.001);
        $this->assertSame(0, $sales['orders']);
        $this->assertEqualsWithDelta(0, $this->income()['net'], 0.001);
    }

    public function test_partial_refund_is_subtracted_once(): void
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$this->makeProduct($seller, 400), 1], [$this->makeProduct($seller, 100), 2]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        app(ShopRefundService::class)->refund($order->fresh(), [
            'lines' => [['item_id' => $order->items()->orderByDesc('id')->value('id'), 'quantity' => 1]],
            'reason' => 'สินค้ามีตำหนิ',
            'idempotency_key' => 'shop-'.Str::random(8),
        ], 'admin', $this->admin());

        $sales = $this->sales();
        $this->assertEqualsWithDelta(500, $sales['net'], 0.001);
        $this->assertSame(1, $sales['orders']);
        $this->assertEqualsWithDelta(50, $this->income()['revenue'], 0.001);
    }

    public function test_moving_money_between_own_wallets_is_not_revenue(): void
    {
        $fee = PlatformWallet::getFeeWallet();
        $fee->addFunds(100, 'order_fee', 'Order', 1);
        $fee->deductFunds(40, 'gp_split_to_central', 'Order', 1);
        GpSplitService::centralWallet()->addFunds(40, 'gp_split_unallocated', 'Order', 1);
        $fee->deductFunds(30, 'gp_split_payout', 'Order', 1);

        $income = $this->income();
        $this->assertEqualsWithDelta(100, $income['revenue'], 0.001);
        $this->assertEqualsWithDelta(30, $income['by_cost']['gp_split'], 0.001);
        $this->assertEqualsWithDelta(70, $income['net'], 0.001);
    }

    public function test_a_new_money_code_still_reaches_the_total(): void
    {
        $fee = PlatformWallet::getFeeWallet();
        $fee->addFunds(10, 'code_nobody_knows', 'Test', 1);
        $this->assertEqualsWithDelta(10, $this->income()['by_revenue']['other'], 0.001, 'รหัสใหม่ต้องไม่หายไปจากยอดรวม');
    }

    // ───────────── ยอดขาย ─────────────

    public function test_sales_count_every_source_by_paid_date(): void
    {
        Carbon::setTestNow('2026-12-30 15:00:00');
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 100);
        // สั่งเดือนก่อน เพิ่งจ่ายวันนี้ (โอนช้าหรือเก็บปลายทาง) = ยอดของวันนี้
        $late = $this->makePaidOrder($buyer, [[$product, 1]], 0, ['paid_at' => now()]);
        DB::table('orders')->where('id', $late->id)->update(['created_at' => now()->subDays(40)]);
        // ยังไม่จ่าย = ไม่นับ
        $this->makePaidOrder($buyer, [[$product, 5]], 0, ['payment_status' => 'pending', 'paid_at' => null]);

        $fresh = ['seller_id' => 1, 'unit_price' => 80, 'buyer_id' => $buyer->id];
        $this->raw('fresh_market_orders', $fresh + ['order_number' => 'FM1', 'total_amount' => 80, 'delivery_fee' => 20, 'payment_status' => 'released', 'paid_at' => now()]);
        $this->raw('fresh_market_orders', $fresh + ['order_number' => 'FM2', 'total_amount' => 80, 'delivery_fee' => 20, 'payment_status' => 'pending']);
        $pos = ['pos_device_id' => 1, 'pos_session_id' => 1, 'user_id' => $seller->id, 'transaction_date' => now(), 'subtotal' => 50, 'total_amount' => 50, 'amount_paid' => 50];
        $this->raw('pos_transactions', $pos + ['transaction_code' => 'P1', 'receipt_number' => 'R1', 'status' => 'completed']);
        $this->raw('pos_transactions', $pos + ['transaction_code' => 'P2', 'receipt_number' => 'R2', 'status' => 'refunded']);
        $room = ['hotel_id' => 1, 'user_id' => $buyer->id, 'room_type_id' => 1, 'guest_name' => 'ก', 'guest_email' => 'a@example.com', 'guest_phone' => '0', 'check_in_date' => today(), 'check_out_date' => today()->addDay(), 'number_of_nights' => 1, 'room_price' => 700, 'subtotal' => 700, 'total_amount' => 700, 'payment_status' => 'paid', 'payment_date' => now(), 'platform_gp_amount' => 70];
        $this->raw('hotel_bookings', $room + ['booking_number' => 'H1', 'status' => 'confirmed']);
        $this->raw('hotel_bookings', $room + ['booking_number' => 'H2', 'status' => 'cancelled']);

        $sales = $this->sales('today');
        $this->assertSame([], $sales['failed']);
        $this->assertEqualsWithDelta(100, $sales['sources']['shop']['net'], 0.001);
        $this->assertEqualsWithDelta(100, $sales['sources']['fresh']['net'], 0.001);
        $this->assertEqualsWithDelta(50, $sales['sources']['pos']['net'], 0.001);
        $this->assertEqualsWithDelta(700, $sales['sources']['hotel']['net'], 0.001);
        $this->assertEqualsWithDelta(950, $sales['net'], 0.001);
        $this->assertSame(4, $sales['orders']);
        $this->assertEqualsWithDelta(950, $sales['buckets']['2026-12-30 15']['net'], 0.001);
        $this->assertSame(1, app(SalesBySource::class)->buyers(now()->startOfDay(), now()), 'คนเดียวซื้อสามที่ = 1 คน');
        $this->assertEqualsWithDelta(70, $this->income('today')['by_revenue']['hotel'], 0.001);
    }

    public function test_locked_service_money_is_held_for_others_until_the_job_settles(): void
    {
        $payer = $this->makeUser('ลูกค้า', 1000);
        $payee = $this->makeUser('ช่าง');
        $locked = fn () => collect(app(PlatformIncome::class)->held())->firstWhere('label', 'ล็อกไว้ระหว่างรองานบริการ')['amount'];

        // ค่าเรียก 30 บาท ล็อกไว้ ยังไม่มีคนรับงาน → ไม่ใช่ยอดขาย ไม่ใช่รายได้
        $this->raw('service_bookings', ['id' => 1, 'booking_number' => 'SB1', 'user_id' => $payer->id, 'service_id' => 1, 'base_price' => 30, 'total_amount' => 30, 'payment_status' => 'paid', 'status' => 'pending', 'scheduled_at' => now()]);
        $fee = app(WalletHoldService::class)->hold($payer->wallet, 30, ServiceBookingService::HOLD_CALL_FEE, ServiceBookingService::HOLD_REFERENCE, 1, 'ค่าเรียก');
        $this->assertSame([0.0, 0.0, 30.0], [$this->sales()['net'], $this->income()['revenue'], $locked()]);

        // มีคนรับงาน → ตัดจริง
        app(WalletHoldService::class)->capture($fee);
        $this->assertSame([30.0, 0.0], [$this->sales()['net'], $locked()]);

        // ค่างาน 500 บาทจ่ายผ่านระบบ พักไว้จนงานจบ แล้ว GP 10% จึงเป็นรายได้
        $escrow = app(EscrowService::class)->open(EscrowService::SERVICE_JOB, 1, 'SB1', $payer, $payee, 500);
        $this->assertSame([0.0, 500.0], [$this->income()['revenue'], $locked()]);
        app(EscrowService::class)->settle($escrow, 0, 'done');
        $this->assertSame([50.0, 0.0], [$this->income()['by_revenue']['service'], $locked()]);
    }

    public function test_a_source_that_cannot_be_read_is_reported_not_hidden(): void
    {
        $service = new class extends SalesBySource
        {
            public function rows(string $source, $from, $to): \Illuminate\Database\Query\Builder
            {
                return $source === 'pos' ? DB::table('table_that_does_not_exist') : parent::rows($source, $from, $to);
            }
        };
        $this->assertSame(['pos'], $service->totals(Period::preset('7d'))['failed']);
    }

    // ───────────── หน้าและไฟล์ ─────────────

    public function test_pages_and_files_show_the_same_numbers(): void
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$this->makeProduct($seller, 1234), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        Cache::flush();
        $this->actingAs($this->admin());

        $this->get(route('admin.unified-reports.executive'))->assertOk()
            ->assertSee('฿1,234')->assertSee('฿123')->assertSee('พักรอจ่ายผู้ขาย')->assertDontSee('ยอดด้านล่างยังไม่ครบ');
        $this->getJson(route('admin.unified-reports.executive'))->assertOk()
            ->assertJsonPath('data.metrics.sales.value', 1234)->assertJsonPath('data.metrics.income.value', 123.4);

        $csv = $this->get(route('admin.unified-reports.export-csv', ['type' => 'executive', 'period' => '30d']))->assertOk()->streamedContent();
        $this->assertStringContainsString('ยอดขายทั้งแพลตฟอร์ม,1234,0,บาท', $csv);
        $this->assertStringContainsString('รายได้ไทยพร้อม,123.4,0,บาท', $csv);
        $this->get(route('admin.unified-reports.export', ['type' => 'executive']))->assertOk()->assertDownload();

        $this->get(route('admin.platform-revenue.index'))->assertOk()->assertSee('฿123.40');
        $this->get(route('admin.platform-revenue.reports'))->assertOk()->assertSee('฿123.40')->assertDontSee('฿1,234.00');
        $this->get(route('admin.unified-reports.ecommerce'))->assertOk()->assertSee('฿1,234.00');
        $this->get(route('admin.unified-reports.business-intelligence'))->assertOk()->assertSee('฿1,234');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('วันนี้ของไทยพร้อม')->assertSee('฿1,234');
    }

    public function test_every_report_opens_and_exports_for_odd_periods(): void
    {
        $this->actingAs($this->admin());
        foreach (['executive', 'mlm', 'ecommerce', 'finance', 'ai_bot', 'hotel', 'pos', 'crypto', 'hrm', 'learning'] as $type) {
            $this->get(route('admin.unified-reports.'.$type, ['period' => 'custom', 'start_date' => 'abc', 'end_date' => '1']))->assertOk();
            $this->get(route('admin.unified-reports.export', ['type' => $type, 'period' => 'yesterday']))->assertOk();
            $this->get(route('admin.unified-reports.export-csv', ['type' => $type, 'period' => '365d']))->assertOk();
        }
        $this->get(route('admin.unified-reports.export', ['type' => 'nope']))->assertNotFound();
        $this->getJson(route('admin.unified-reports.trends'))->assertOk()->assertJsonCount(30, 'data.revenue');
        $this->getJson(route('admin.unified-reports.compare'))->assertOk();
    }

    public function test_finance_counts_real_cash_in_and_out_only(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ', 500);
        $wallet = $buyer->wallet()->first();
        // ซื้อของด้วยกระเป๋าและเงินเข้าร้าน ไม่ใช่การถอนหรือเติมเงิน
        foreach (['deposit', 'withdrawal'] as $type) {
            $this->raw('wallet_transactions', ['wallet_id' => $wallet->id, 'user_id' => $buyer->id, 'transaction_id' => Str::uuid(), 'type' => $type, 'amount' => 900, 'balance_before' => 0, 'balance_after' => 0, 'status' => 'completed']);
        }
        $this->raw('payment_transactions', ['transaction_id' => 'TOP1', 'user_id' => $buyer->id, 'type' => 'wallet_topup', 'payment_method' => 'promptpay', 'status' => 'completed', 'amount' => 300, 'paid_at' => now()]);
        $this->raw('payment_transactions', ['transaction_id' => 'TOP2', 'user_id' => $buyer->id, 'type' => 'wallet_topup', 'payment_method' => 'promptpay', 'status' => 'pending', 'amount' => 999]);
        $this->raw('withdrawal_requests', ['user_id' => $buyer->id, 'wallet_id' => $wallet->id, 'request_id' => 'WD1', 'amount' => 120, 'fee' => 0, 'net_amount' => 120, 'status' => 'completed', 'transfer_completed_at' => now()]);
        $this->raw('withdrawal_requests', ['user_id' => $buyer->id, 'wallet_id' => $wallet->id, 'request_id' => 'WD2', 'amount' => 777, 'fee' => 0, 'net_amount' => 777, 'status' => 'rejected']);

        $summary = $this->actingAs($this->admin())->getJson(route('admin.unified-reports.finance'))->assertOk()->json('data.summary');
        $this->assertEquals([300, 120, 180], [$summary['total_deposits'], $summary['total_withdrawals'], $summary['net_flow']]);
    }

    public function test_ledger_filters_and_export_follow_the_screen(): void
    {
        $fee = PlatformWallet::getFeeWallet();
        $fee->addFunds(11, 'order_fee', 'Order', 77)->update(['description' => '=HYPERLINK("x")']);
        $old = $fee->addFunds(22, 'order_fee', 'Order', 78);
        PlatformTransaction::whereKey($old->id)->update(['created_at' => now()->subYears(1)]);
        $this->actingAs($this->admin());

        $this->get(route('admin.platform-revenue.transactions', ['wallet_id' => $fee->id]))->assertOk()->assertSee('Order#77');
        $this->get(route('admin.platform-revenue.transactions', ['wallet_id' => $fee->id + 99, 'date_from' => 'abc']))->assertOk()->assertDontSee('Order#77');
        $this->get(route('admin.platform-revenue.reports', ['year' => 'abc', 'month' => 99, 'period' => 'daily']))->assertOk();

        $year = now()->year - 1;
        $csv = $this->get(route('admin.platform-revenue.reports.export', ['date_from' => "$year-01-01", 'date_to' => "$year-12-31"]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Order#78', $csv);
        $this->assertStringNotContainsString('Order#77', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $this->get(route('admin.platform-revenue.reports.export'))->streamedContent());
    }

    // ───────────── คำแนะนำ ─────────────

    public function test_insights_say_what_happened_why_and_where_to_go(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 100);
        $this->assertSame([], $this->insights(), 'ข้อมูลน้อยต้องไม่เดา');

        for ($i = 0; $i < 12; $i++) {
            $this->makePaidOrder($buyer, [[$product, 1]], 0, ['status' => 'processing', 'paid_at' => now()->subDays(4)]);
            $this->makePaidOrder($buyer, [[$product, 1]], 0, ['status' => 'delivered', 'paid_at' => now()->subDays(40)]);
            $this->makePaidOrder($buyer, [[$product, 1]], 0, ['status' => 'delivered', 'paid_at' => now()->subDays(41)]);
        }

        $found = collect($this->insights())->keyBy('key');
        $this->assertStringContainsString('12 ออเดอร์', $found['waitingToShip']['title']);
        $this->assertStringContainsString('ลดลง 50%', $found['salesChange']['title']);
        $this->assertSame('waitingToShip', $found->keys()->first(), 'เรื่องที่ลูกค้ารออยู่มาก่อน');

        $this->actingAs($this->admin());
        foreach ($found as $insight) {
            $this->assertNotSame('', $insight['why']);
            $this->get($insight['href'])->assertOk();
        }
    }

    private function insights(): array
    {
        $period = Period::preset('30d');
        $sales = app(SalesBySource::class);

        return app(PlatformInsights::class)->build($period, $sales->totals($period), $sales->totals($period, true), app(PlatformIncome::class)->totals($period));
    }
}
