<?php

namespace Tests\Feature\Analytics;

use App\Models\EscrowPayment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Analytics\EcommerceAnalytics;
use App\Services\Analytics\SalesBySource;
use App\Services\Analytics\ServiceJobs;
use App\Services\CloudflareService;
use App\Services\Escrow\EscrowService;
use App\Services\TicketService;
use App\Support\Analytics\Period;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Money\MoneyTestCase;

/**
 * หน้าสถิติเฉพาะเรื่องของหลังบ้าน: ใช้นิยามเดียวกับหน้าภาพรวม และไม่นับเงินที่ไม่ได้เกิดขึ้นจริง
 */
class BackofficeFiguresTest extends MoneyTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** แถวดิบ (ทดสอบการรวมยอดเท่านั้น) */
    private function raw(string $table, array $row): int
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table($table)->insertGetId($row + ['created_at' => now()->subDay(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();

        return (int) $id;
    }

    private function job(array $row = []): int
    {
        static $n = 0;

        return $this->raw('service_bookings', $row + [
            'booking_number' => 'SBF'.++$n, 'user_id' => $this->admin->id, 'fee_model' => 'call_fee', 'status' => 'completed', 'payment_status' => 'paid',
            'base_price' => 30, 'subtotal' => 30, 'total_amount' => 30, 'scheduled_at' => now(), 'service_duration_minutes' => 60,
            'search_started_at' => now()->subDay(), 'provider_accepted_at' => now()->subDay()->addMinutes(4), 'agreed_price' => 500,
        ]);
    }

    // ───────────── บริการช่าง ─────────────

    public function test_service_page_shows_what_customers_paid_and_who_found_nobody(): void
    {
        $job = $this->job();
        $this->raw('escrow_payments', ['kind' => EscrowService::SERVICE_JOB, 'reference_id' => $job, 'number' => 'ES1', 'payer_user_id' => $this->admin->id, 'payee_user_id' => $this->admin->id,
            'amount' => 500, 'gp_percent' => 10, 'refunded_amount' => 100, 'status' => EscrowPayment::RELEASED]);
        // เงินค่างานที่ยังพักไว้ยังไม่ใช่ยอดขาย
        $held = $this->job(['status' => 'in_progress']);
        $this->raw('escrow_payments', ['kind' => EscrowService::SERVICE_JOB, 'reference_id' => $held, 'number' => 'ES2', 'payer_user_id' => $this->admin->id, 'payee_user_id' => $this->admin->id,
            'amount' => 900, 'gp_percent' => 10, 'status' => EscrowPayment::HELD]);
        $this->job(['status' => 'cancelled', 'payment_status' => 'refunded', 'provider_accepted_at' => null]);
        $this->job(['status' => 'waiting_provider', 'payment_status' => 'pending', 'provider_accepted_at' => null]);

        $now = app(ServiceJobs::class)->totals(Period::preset('30d'));
        $this->assertSame([4, 1, 2, 1, 66.7, 1], [$now['calls'], $now['searching'], $now['matched'], $now['unmatched'], $now['match_rate'], $now['completed']]);
        $this->assertSame(4.0, $now['wait']);
        // 30 + 30 ค่าเรียก + (500 - 100) ค่างานที่จ่ายช่างแล้ว
        $sales = app(SalesBySource::class)->source('service', Period::preset('30d'));
        $this->assertSame([460.0, 2], [$sales['net'], $sales['orders']]);

        $this->get(route('admin.service-bookings.analytics'))->assertOk()->assertSee('฿460')->assertSee('66.7%');
        $csv = $this->get(route('admin.service-bookings.analytics', ['export' => 'csv', 'period' => '7d']))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-19,4,460', $csv);
    }

    // ───────────── โรงแรม ─────────────

    public function test_cancelled_and_unpaid_hotel_bookings_are_not_income(): void
    {
        $hotel = $this->raw('hotels', ['name' => 'โรงแรมทดสอบ', 'slug' => 'test-hotel', 'address' => 'อุดรธานี', 'city' => 'อุดรธานี']);
        $owner = User::factory()->create();
        $owner->forceFill(['is_hotel_admin' => true, 'managed_hotel_id' => $hotel])->save();
        $book = function (string $status, string $payment, float $amount) use ($hotel) {
            static $n = 0;
            $this->raw('hotel_bookings', ['booking_number' => 'HB'.++$n, 'hotel_id' => $hotel, 'user_id' => $this->admin->id, 'room_type_id' => 1, 'check_in_date' => '2026-12-25', 'check_out_date' => '2026-12-26',
                'number_of_nights' => 1, 'number_of_rooms' => 1, 'guest_name' => 'ก', 'guest_email' => 'g@example.test', 'guest_phone' => '0', 'status' => $status, 'payment_status' => $payment,
                'payment_date' => $payment === 'paid' ? now()->subDay() : null, 'room_price' => $amount, 'subtotal' => $amount, 'total_amount' => $amount, 'platform_gp_amount' => $amount / 10, 'hotel_net_amount' => $amount * 0.9]);
        };
        $book('confirmed', 'paid', 1000);
        $book('cancelled', 'paid', 2000);
        $book('confirmed', 'pending', 4000);

        $this->get(route('admin.hotels.bookings.analytics'))->assertOk()
            ->assertViewHas('now', fn (array $now) => $now['guest'] === 1000.0 && $now['gp'] === 100.0 && $now['bookings'] === 1)
            ->assertViewHas('top', fn ($top) => $top->count() === 1 && $top[0]->guest === 1000.0)
            ->assertViewHas('demand', fn (array $d) => $d['all'] === 3 && $d['cancelled'] === 1);
        $this->get(route('admin.hotels.bookings.analytics', ['start_date' => 'ไม่ใช่วันที่', 'end_date' => 'x']))->assertOk();
        $this->get(route('admin.hotel-owners.index'))->assertOk()->assertSee('฿1,000.00')->assertDontSee('฿5,000.00');
        $this->get(route('admin.hotel-owners.show', $owner->id))->assertOk()->assertSee('฿1,000.00');
    }

    // ───────────── ตั๋ว ─────────────

    public function test_ticket_times_are_positive_and_the_old_date_filter_works(): void
    {
        $ticket = fn (array $row) => $this->raw('tickets', $row + ['ticket_number' => 'T'.random_int(1, 999999), 'user_id' => $this->admin->id, 'subject' => 'ถาม', 'description' => '-', 'priority' => 'medium', 'status' => 'open', 'is_overdue' => 0]);
        $start = now()->subDays(2);
        $ticket(['created_at' => $start, 'first_response_at' => $start->copy()->addMinutes(30), 'due_at' => $start->copy()->addHour(), 'resolved_at' => $start->copy()->addMinutes(120), 'status' => 'closed', 'response_time_minutes' => -30]);
        $ticket(['created_at' => $start, 'due_at' => $start->copy()->addHour()]);
        $ticket(['created_at' => now()->subMinutes(5), 'due_at' => now()->addHour()]);

        $now = app(TicketService::class)->analytics(Period::preset('30d'));
        $this->assertSame([3, 30, 120, 50.0, 1], [$now['total'], $now['response'], $now['resolution'], $now['on_time_rate'], $now['late']]);
        $this->assertSame(1, $now['overdue']);
        $this->assertSame(30.0, (float) app(TicketService::class)->getStatistics()['avg_response_time']);

        $this->get(route('admin.tickets.analytics', ['date_from' => '2026-12-01', 'date_to' => '2026-12-20']))->assertOk()->assertSee('30 นาที')->assertSee('50.0%');
        $this->get(route('admin.tickets.index', ['overdue' => 1]))->assertOk()->assertViewHas('tickets', fn ($t) => $t->total() === 1);

        $fresh = Ticket::find($ticket(['created_at' => now()->subMinutes(10)]));
        $fresh->recordFirstResponse();
        $this->assertSame(10, $fresh->refresh()->response_time_minutes);
    }

    // ───────────── ร้านค้าออนไลน์ ─────────────

    public function test_shop_report_nets_refunds_and_ignores_unpaid_orders(): void
    {
        $seller = $this->makeSeller(10.0);
        $product = $this->makeProduct($seller, 100);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $this->makePaidOrder($buyer, [[$product, 2]]);
        $refunded = $this->makePaidOrder($buyer, [[$product, 5]]);
        $refunded->forceFill(['payment_status' => 'refunded', 'status' => 'refunded'])->save();
        $unpaid = $this->makePaidOrder($buyer, [[$product, 50]]);
        $unpaid->forceFill(['payment_status' => 'pending', 'paid_at' => null, 'status' => 'pending'])->save();

        $period = Period::preset('30d');
        $sales = app(SalesBySource::class)->source('shop', $period);
        $this->assertSame(1, $sales['orders']);
        $top = app(EcommerceAnalytics::class)->topProducts($period);
        $this->assertSame([1, 2, 200.0], [$top->count(), $top[0]->quantity, $top[0]->net]);
        $this->assertSame(2, app(EcommerceAnalytics::class)->itemsSold($period));
        $this->assertSame(['all' => 1, 'new' => 1, 'returning' => 0, 'twice' => 0, 'returning_rate' => 0.0], app(EcommerceAnalytics::class)->customers($period));

        $this->get(route('admin.ecommerce.reports'))->assertOk()->assertSee('฿'.number_format($sales['net']))->assertSee($product->name);
        $this->get(route('admin.ecommerce.reports', ['date_from' => '2026-12-01', 'date_to' => '2026-12-20']))->assertOk()
            ->assertViewHas('period', fn (Period $p) => $p->key === 'custom' && $p->days() === 20);
        $this->get(route('admin.ecommerce.dashboard'))->assertOk()
            ->assertViewHas('stats', fn (array $s) => (float) $s['total_revenue'] === $sales['net'] && (float) $s['monthly_revenue'] === $sales['net'])
            ->assertViewHas('monthlyRevenue', fn ($m) => $m->count() === 12)
            ->assertViewHas('orderStatusData', fn (array $s) => ($s['refunded'] ?? 0) === 1);
    }

    // ───────────── หน้าอื่น ─────────────

    public function test_the_admin_app_reports_platform_income_not_commissions_paid_out(): void
    {
        $this->raw('mlm_commissions', ['user_id' => $this->admin->id, 'mlm_member_id' => 1, 'mlm_plan_id' => 1, 'type' => 'unilevel_direct', 'commission_amount' => 700, 'status' => 'paid']);
        Sanctum::actingAs($this->admin, ['admin']);

        $home = $this->getJson('/api/admin/dashboard')->assertOk();
        $this->assertSame(0.0, (float) $home->json('data.hero.monthly_revenue'));
        $this->assertSame(700.0, (float) $home->json('data.hero.commissions_paid'));
        $this->assertCount(30, $home->json('data.sparkline'));
        foreach (['today' => 1, 'week' => 7, 'month' => 30] as $key => $days) {
            $res = $this->getJson('/api/admin/analytics/overview?period='.$key)->assertOk();
            $this->assertCount($days, $res->json('data.revenue_trend'));
            $this->assertSame(0.0, (float) array_sum(array_column($res->json('data.revenue_trend'), 'value')));
        }
    }

    public function test_the_other_back_office_dashboards_open(): void
    {
        foreach (['admin.fortune.dashboard', 'admin.nfc.dashboard', 'admin.mobile-app.analytics.index', 'admin.cashback.statistics', 'admin.crypto.dashboard'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('admin.users.dashboard', $this->makeUser('สมาชิก')))->assertOk()->assertViewHas('chartData', fn ($c) => $c->count() === 6 && $c->last()->month === '2026-12');
    }

    public function test_cloudflare_totals_come_from_the_graphql_api(): void
    {
        config(['services.cloudflare.api_token' => 't', 'services.cloudflare.zone_id' => 'z']);
        Http::fake(['api.cloudflare.com/client/v4/graphql' => Http::sequence()
            ->push(['data' => ['viewer' => ['zones' => [['totals' => [['sum' => ['requests' => 10, 'cachedRequests' => 4, 'bytes' => 99, 'threats' => 1], 'uniq' => ['uniques' => 3]]]]]]], 'errors' => null])
            ->push(['data' => null, 'errors' => [['message' => 'not authorized']]])]);

        $ok = app(CloudflareService::class)->getAnalyticsDashboard('z');
        $this->assertSame([10, 4, 3], [$ok['data']['totals']['requests']['all'], $ok['data']['totals']['requests']['cached'], $ok['data']['totals']['uniques']['all']]);
        $this->assertFalse(app(CloudflareService::class)->getAnalyticsDashboard('z')['success']);
    }
}
