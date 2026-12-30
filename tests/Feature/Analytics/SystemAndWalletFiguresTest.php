<?php

namespace Tests\Feature\Analytics;

use App\Models\LiveSession;
use App\Models\SystemAnalytic;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Analytics\RequestWindow;
use App\Services\AnalyticsService;
use App\Services\Live\LivePresenter;
use App\Services\UnifiedReportService;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\WalletService;
use App\Support\Analytics\Period;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Money\MoneyTestCase;

/** สุขภาพระบบ การเรียน ไลฟ์สด และกระเป๋าเงิน: ตัวเลขต้องมาจากสิ่งที่วัดจริง */
class SystemAndWalletFiguresTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-20 12:02:00');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_collector_reads_the_last_finished_five_minutes_and_sees_an_outage(): void
    {
        foreach (range(1, 90) as $i) {
            RequestWindow::record(200, 40);
        }
        foreach (range(1, 10) as $i) {
            RequestWindow::record(500, 2400);
        }
        // ช่วงที่กำลังเดินอยู่ยังไม่นับ
        $this->assertSame(0, RequestWindow::last()['requests']);
        $this->assertNull(RequestWindow::last()['avg']);

        Carbon::setTestNow('2026-12-20 12:06:00');
        $last = RequestWindow::last();
        $this->assertSame([100, 0.33, 276.0, 50.0, 3000.0, 10, 10.0], [$last['requests'], $last['rate'], $last['avg'], $last['p50'], $last['p95'], $last['errors'], $last['error_rate']]);

        $row = app(AnalyticsService::class)->collectMetrics();
        $this->assertSame([90, 10], [(int) $row->http_2xx, (int) $row->http_5xx]);
        $this->assertContains('หน้าเว็บผิดพลาดบ่อย', SystemAnalytic::getHealthStatus()['issues']);

        // ตัวเก็บหยุดทำงาน = ไม่รู้ ไม่ใช่ปกติ
        Carbon::setTestNow('2026-12-20 13:00:00');
        $this->assertSame('stale', SystemAnalytic::getHealthStatus()['status']);
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin)->get(route('admin.analytics.index'))->assertOk()->assertSee('ยังบอกไม่ได้ว่าระบบปกติไหม')->assertDontSee('ระบบทำงานปกติ');
        $this->get(route('admin.unified-reports.index'))->assertOk()->assertDontSee('บุคลากร');
        $this->get(route('admin.unified-reports.learning'))->assertOk();
    }

    public function test_learning_report_counts_real_enrolments(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('classroom_courses')->where('id', '>', 0)->update(['is_active' => false]);
        $course = DB::table('classroom_courses')->insertGetId(['title' => 'คอร์สทดสอบ', 'role' => 'member', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([null, now(), null, now()->subDay()] as $i => $done) {
            DB::table('classroom_enrollments')->insert(['user_id' => $i + 1, 'course_id' => $course, 'enrolled_at' => now()->subDays(2), 'completed_at' => $done, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::enableForeignKeyConstraints();

        $report = app(UnifiedReportService::class)->getLearningReport(Period::preset('7d'));
        $this->assertSame(['total_courses' => 1, 'total_enrollments' => 4, 'completions' => 2, 'completion_rate' => 50.0], $report['summary']);
        $this->assertSame([7, 4], [count($report['enrollments']), array_sum(array_column($report['enrollments'], 'count'))]);
        $this->assertSame('คอร์สทดสอบ', $report['completion_rate'][0]['title']);
    }

    public function test_live_sales_count_only_what_was_paid(): void
    {
        $seller = $this->makeSeller(10.0);
        $product = $this->makeProduct($seller, 100);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $live = new LiveSession;
        $live->forceFill(['id' => 991, 'total_viewers' => 10]);
        $paid = $this->makePaidOrder($buyer, [[$product, 2]]);
        $waiting = $this->makePaidOrder($this->makeUser('คนที่สอง'), [[$product, 5]]);
        $waiting->forceFill(['payment_status' => 'pending', 'status' => 'pending'])->save();
        Schema::disableForeignKeyConstraints();
        DB::table('orders')->whereIn('id', [$paid->id, $waiting->id])->update(['live_session_id' => 991]);
        DB::table('orders')->where('id', $paid->id)->update(['refunded_amount' => 50]);
        Schema::enableForeignKeyConstraints();

        $report = app(LivePresenter::class)->report($live);
        $this->assertSame([1, round((float) $paid->fresh()->total_amount - 50, 2), 2, 1, 10.0], [$report['orders_count'], $report['sales_amount'], $report['units_sold'], $report['buyers_count'], $report['conversion_rate']]);
        $this->assertSame([1, round((float) $waiting->fresh()->total_amount, 2)], [$report['waiting_orders_count'], $report['waiting_sales_amount']]);
    }

    public function test_moving_money_between_own_wallets_is_not_income_or_spending(): void
    {
        $member = $this->makeUser('ไรเดอร์');
        $wallet = app(WalletService::class)->getOrCreateWallet($member);
        $row = fn (string $type, float $amount, ?string $reference) => WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id, 'user_id' => $member->id, 'transaction_id' => uniqid('T'), 'type' => $type, 'amount' => $amount, 'balance_before' => 0, 'balance_after' => 0,
            'currency' => 'THB', 'description' => '-', 'reference_type' => $reference, 'status' => 'completed',
        ]);
        $row('transfer_out', 5000, WalletIncomeSource::OWN_TRANSFER);
        $row('transfer_in', 700, WalletIncomeSource::OWN_TRANSFER);
        $row('deposit', 120, null);
        $row('withdrawal', 40, 'Order');

        $this->assertSame(['income' => 120.0, 'expense' => 40.0, 'refund' => 0.0], app(WalletService::class)->periodTotals($wallet, now()->startOfMonth()));
    }
}
