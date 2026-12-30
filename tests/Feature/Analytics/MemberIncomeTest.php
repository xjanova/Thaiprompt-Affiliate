<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Services\Analytics\MemberIncome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * รายได้ของสมาชิก: ทุกแหล่งนิยามเดียว ตัวเลขตรงกันทุกหน้า
 */
class MemberIncomeTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->member = User::factory()->create(['role' => 'user', 'kyc_status' => 'approved']);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    private function network(float $amount, string $status = 'paid', string $at = '2026-12-05 09:00', array $more = []): void
    {
        DB::table('mlm_commissions')->insert($more + ['mlm_member_id' => 1, 'mlm_plan_id' => 1, 'user_id' => $this->member->id, 'type' => 'unilevel_direct', 'commission_amount' => $amount, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function fortune(float $amount, string $status = 'paid', string $at = '2026-12-06 09:00'): void
    {
        static $reading = 0;
        DB::table('fortune_commissions')->insert(['user_id' => $this->member->id, 'from_user_id' => 1, 'fortune_reading_id' => ++$reading, 'level' => 1, 'commission_type' => 'fixed', 'commission_rate' => $amount, 'amount' => $amount, 'reading_price' => 99, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function management(float $amount, string $status = 'paid', string $at = '2026-12-07 09:00'): void
    {
        static $order = 0;
        DB::table('fresh_market_gp_split_payouts')->insert(['fresh_market_order_id' => ++$order, 'role' => 'keyman', 'level' => 1, 'user_id' => $this->member->id, 'percentage' => 1, 'gp_amount' => 100, 'amount' => $amount, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
    }

    public function test_every_source_counts_and_taken_back_or_waiting_money_does_not(): void
    {
        $this->network(100);
        $this->network(50, 'approved');
        $this->network(30, 'pending');
        $this->network(100, 'paid', '2026-12-05 09:00', ['calculation_details' => json_encode(['original_commission_amount' => 100, 'clawback_amount' => 40])]);
        $this->network(999, 'clawback');
        $this->network(999, 'cancelled');
        $this->fortune(20);
        $this->fortune(5, 'pending');
        $this->fortune(999, 'rejected');
        $this->management(7);
        $this->management(999, 'reversed');

        $sum = app(MemberIncome::class)->totals($this->member);

        $this->assertSame(237.0, $sum['earned']);
        $this->assertSame(35.0, $sum['pending']);
        $this->assertSame([210.0, 20.0, 7.0, 0.0], array_values(array_column($sum['sources'], 'earned')));
    }

    public function test_this_month_is_compared_with_the_same_days_of_last_month(): void
    {
        $this->network(100, 'paid', '2026-11-08 09:00');
        $this->network(900, 'paid', '2026-11-25 09:00');
        $this->network(150);

        $month = app(MemberIncome::class)->month($this->member);

        $this->assertSame(150.0, $month['now']['earned']);
        $this->assertSame(100.0, $month['before']);
        $this->assertSame(50.0, $month['change']);
    }

    public function test_months_are_complete_on_the_31st(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        $this->fortune(20, 'paid', '2026-02-03 09:00');
        $months = app(MemberIncome::class)->monthly($this->member);

        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_keys($months));
        $this->assertSame(20.0, $months['2026-02']);
    }

    public function test_home_dashboard_commissions_and_the_app_agree(): void
    {
        $this->network(100);
        $this->fortune(500);
        $this->management(7);
        $this->actingAs($this->member);

        $this->get(route('user.home'))->assertOk()->assertSee('฿607.00');
        $this->get(route('user.dashboard'))->assertOk()->assertSee('฿607')->assertSee('ค่าแนะนำดูดวง ฿500')->assertSee('คนที่แนะนำตรง')->assertDontSee('ทีมทั้งหมด');
        $this->get(route('user.commissions'))->assertOk()->assertSee('607')->assertSee('ค่าบริหารทีม จากอาหาร')->assertSee('ค่าแนะนำดูดวง ชั้นที่ 1');
        $this->get(route('user.commissions', ['source' => 'fortune']))->assertOk()->assertSee('กำลังดูเฉพาะค่าแนะนำดูดวง')->assertDontSee('ค่าบริหารทีม จากอาหาร');
        $this->get(route('user.commissions', ['source' => 'nonsense']))->assertOk();

        Sanctum::actingAs($this->member);
        $app = collect(app('router')->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'V1\DashboardController@statistics'));
        if ($app) {
            $this->getJson('/'.$app->uri())->assertOk()->assertJsonPath('data.total_earnings', 607);
        }
    }

    public function test_a_partly_taken_back_row_shows_what_is_left_and_why(): void
    {
        $this->network(100, 'paid', '2026-12-05 09:00', ['calculation_details' => json_encode(['clawback_amount' => 40])]);

        $this->actingAs($this->member)->get(route('user.commissions'))->assertOk()
            ->assertSee('+฿60.00')->assertSee('เดิม ฿100.00 ถูกเรียกคืน ฿40.00');
    }

    public function test_bot_owner_totals_do_not_turn_to_zero_on_page_two(): void
    {
        $bot = DB::table('ai_bot_profiles')->insertGetId($this->filler('ai_bot_profiles', ['owner_id' => $this->member->id]));
        foreach (range(1, 25) as $i) {
            DB::table('ai_owner_earnings')->insert($this->filler('ai_owner_earnings', ['owner_id' => $this->member->id, 'bot_profile_id' => $bot, 'gross_amount' => 10, 'commission' => 2, 'net_amount' => 8, 'earning_date' => '2026-12-05', 'earning_month' => '2026-12']));
        }

        $response = $this->actingAs($this->member)->get(route('owner-dashboard.earnings', ['page' => 2]))->assertOk();
        $this->assertEquals(200, $response->viewData('summary')['total_net']);
    }

    /** เติมคอลัมน์บังคับที่ไม่เกี่ยวกับเรื่องที่ทดสอบ */
    private function filler(string $table, array $values): array
    {
        foreach (DB::select("SHOW COLUMNS FROM {$table}") as $column) {
            if ($column->Null === 'NO' && $column->Default === null && $column->Extra !== 'auto_increment' && ! array_key_exists($column->Field, $values)) {
                $values[$column->Field] = match (true) {
                    str_starts_with($column->Type, 'enum') => trim(explode(',', substr($column->Type, 5, -1))[0], "'"),
                    str_contains($column->Type, 'int'), str_contains($column->Type, 'decimal') => 1,
                    str_contains($column->Type, 'date'), str_contains($column->Type, 'timestamp') => now(),
                    str_contains($column->Type, 'json') => '[]',
                    default => uniqid('x'),
                };
            }
        }

        return $values;
    }
}
