<?php

namespace Tests\Feature\Mlm;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🧭 (2026-12-17) ผังบริหารสายงานลึก 20 ชั้น — ต้องไม่จ่ายเกินก้อน และไม่จ่ายซ้ำคนเดิม
 *
 * ทดสอบที่ plan() (แผนการแบ่ง ยังไม่ย้ายเงิน) ซึ่งเป็นที่ตัดสินว่าใครได้เท่าไร
 */
class GpSplitTwentyLevelsTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    /** @var array<int, MlmMember> ผู้ซื้ออยู่ index 0, upline คนที่ N อยู่ index N */
    private array $chain = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    /**
     * สร้างสายผู้แนะนำ: upline{n} → … → upline1 → ผู้ซื้อ
     *
     * 🧭 (2026-12-17) ทุกคน (รวมผู้ซื้อ) เป็นนักธุรกิจ ต่อกันในผังผู้บริหาร → ชั้น 1 = แม่ในผังผู้บริหารของผู้ซื้อ
     */
    private function buildChain(int $uplines): void
    {
        $sponsor = null;
        $members = [];
        for ($i = $uplines; $i >= 0; $i--) {
            $user = User::factory()->create(['name' => $i === 0 ? 'ผู้ซื้อ' : 'upline'.$i]);
            $sponsor = MlmMember::create([
                'user_id' => $user->id,
                'mlm_plan_id' => $this->plan->id,
                'member_code' => 'G20'.$i.Str::random(5),
                'unilevel_sponsor_id' => $sponsor?->id,
                'original_sponsor_id' => $sponsor?->id,
                'member_type' => MlmMember::TYPE_BUSINESS,
                'management_sponsor_id' => $sponsor?->id,
                'business_since' => now()->subMonth(),
                'unilevel_level' => $uplines + 1 - $i,
                'status' => 'active',
                'is_qualified' => true,
                'joined_at' => now()->subMonth(),
            ]);
            $members[$i] = $sponsor;
        }
        ksort($members);
        $this->chain = $members;
    }

    /** ค่าตั้ง: แพลตฟอร์ม 20 / CEO 10 / คีย์แมน 20 / ผังบริหาร 50 + ตาราง 20 ชั้นค่าเริ่มต้น */
    private function config(): array
    {
        return [
            'enabled' => true,
            'platform_percent' => 20.0,
            'ceo_percent' => 10.0,
            'ceo_user_id' => null,
            'keymen_percent' => 20.0,
            'keymen_user_ids' => [],
            'management_percent' => 50.0,
            'management_levels' => GpSplitService::defaultLevels(),
        ];
    }

    private function buyerOrder(): Order
    {
        return (new Order)->forceFill(['id' => 999101, 'user_id' => $this->chain[0]->user_id]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rowsOf(array $rows, string $role): array
    {
        return array_values(array_filter($rows, fn ($r) => $r['role'] === $role));
    }

    private function cents(array $rows): int
    {
        return (int) round(array_sum(array_column($rows, 'amount')) * 100);
    }

    public function test_default_weights_are_twenty_levels_that_sum_to_one_hundred(): void
    {
        $this->assertCount(GpSplitService::MAX_LEVELS, GpSplitService::DEFAULT_MANAGEMENT_WEIGHTS);
        $this->assertSame(100, array_sum(GpSplitService::DEFAULT_MANAGEMENT_WEIGHTS));
        $this->assertSame([], GpSplitService::validateConfig($this->config()));
    }

    public function test_unset_setting_falls_back_to_the_twenty_level_default(): void
    {
        Setting::where('key', GpSplitService::KEY_MANAGEMENT_LEVELS)->delete();

        $levels = app(GpSplitService::class)->config()['management_levels'];

        $this->assertCount(20, $levels);
        $this->assertSame(16.0, $levels[0]['percentage']);
        $this->assertSame(3.0, $levels[19]['percentage']);
    }

    public function test_migration_expands_the_old_five_level_default_but_keeps_a_custom_table(): void
    {
        $migration = require database_path('migrations/2026_12_17_090000_expand_gp_split_management_levels_to_20.php');
        $read = fn () => array_column(GpSplitService::normalizeLevels(Setting::get(GpSplitService::KEY_MANAGEMENT_LEVELS)), 'percentage');

        // ตาราง 5 ชั้นเดิมที่ยังไม่มีใครแก้ → อัปเป็น 20 ชั้น
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode(GpSplitService::weightsToLevels(GpSplitService::LEGACY_MANAGEMENT_WEIGHTS)), 'json', 'gp_split');
        $migration->up();
        $this->assertEquals(GpSplitService::DEFAULT_MANAGEMENT_WEIGHTS, $read());

        // ย้อนกลับได้
        $migration->down();
        $this->assertEquals(GpSplitService::LEGACY_MANAGEMENT_WEIGHTS, $read());

        // แอดมินตั้งเองแล้ว → ไม่ทับ
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode(GpSplitService::weightsToLevels([6, 4, 2])), 'json', 'gp_split');
        $migration->up();
        $this->assertEquals([6, 4, 2], $read());
    }

    public function test_full_twenty_level_chain_pays_exactly_the_management_pot_and_no_deeper(): void
    {
        $this->buildChain(22); // ลึกกว่า 20 ชั้น → ชั้น 21-22 ต้องไม่ได้

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config());
        $mgmt = $this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT);

        $this->assertCount(20, $mgmt);
        foreach ($mgmt as $i => $row) {
            $this->assertSame($i + 1, $row['level']);
            $this->assertSame($this->chain[$i + 1]->id, $row['mlm_member_id'], 'ชั้น '.($i + 1).' ต้องเป็น upline คนที่ '.($i + 1));
            // ก้อน 50 บาท × สัดส่วน/100
            $this->assertEqualsWithDelta(GpSplitService::DEFAULT_MANAGEMENT_WEIGHTS[$i] / 2, $row['amount'], 0.001);
        }
        $this->assertSame(5000, $this->cents($mgmt), 'ทั้ง 20 ชั้นรวมกัน = ก้อน 50% พอดี');
        $this->assertNotContains($this->chain[21]->id, array_column($mgmt, 'mlm_member_id'));
        $this->assertSame(10000, $this->cents($rows), 'ทุกก้อนรวมกันต้องเท่า GP พอดี');
    }

    public function test_short_chain_pays_only_existing_levels_and_the_rest_goes_to_central(): void
    {
        $this->buildChain(5);

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config());
        $mgmt = $this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT);

        $this->assertCount(5, $mgmt);
        // ชั้น 1-5 = 16+11+8+7+6 = 48 → 24 บาท · อีก 26 บาท (ชั้น 6-20) + CEO 10 + คีย์แมน 20 ไม่ได้ตั้ง → กระเป๋ากลาง
        $this->assertSame(2400, $this->cents($mgmt));
        $this->assertSame(5600, $this->cents($this->rowsOf($rows, GpSplitPayout::ROLE_CENTRAL)));
        $this->assertSame(10000, $this->cents($rows));
    }

    public function test_sponsor_loop_back_to_the_buyer_never_pays_anyone_twice(): void
    {
        $this->buildChain(5);
        // ข้อมูลเสีย: upline5 ถูกตั้งให้มีแม่ (ทั้งผังผู้บริหารและผู้แนะนำ) เป็นผู้ซื้อ → สายวน
        $this->chain[5]->forceFill([
            'unilevel_sponsor_id' => $this->chain[0]->id,
            'original_sponsor_id' => $this->chain[0]->id,
            'management_sponsor_id' => $this->chain[0]->id,
        ])->save();

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config());
        $mgmt = $this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT);

        $this->assertCount(5, $mgmt);
        $userIds = array_column($mgmt, 'user_id');
        $this->assertSame(count($userIds), count(array_unique($userIds)), 'ห้ามจ่ายคนเดิมซ้ำ');
        $this->assertNotContains($this->chain[0]->user_id, $userIds, 'ผู้ซื้อต้องไม่ได้ค่าบริหารสายงานจากออเดอร์ตัวเอง');
        $this->assertSame(2400, $this->cents($mgmt));
        $this->assertSame(10000, $this->cents($rows));
    }

    public function test_loop_in_the_middle_of_the_chain_stops_at_the_loop(): void
    {
        $this->buildChain(5);
        // upline5 → upline2 (วนกลางสาย)
        $this->chain[5]->forceFill([
            'unilevel_sponsor_id' => $this->chain[2]->id,
            'original_sponsor_id' => $this->chain[2]->id,
            'management_sponsor_id' => $this->chain[2]->id,
        ])->save();

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config());
        $mgmt = $this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT);

        $userIds = array_column($mgmt, 'user_id');
        $this->assertCount(5, $mgmt);
        $this->assertSame(count($userIds), count(array_unique($userIds)));
        $this->assertSame(10000, $this->cents($rows));
    }

    public function test_odd_gp_amounts_never_pay_more_than_the_pot_or_the_gp(): void
    {
        $this->buildChain(20);

        foreach ([0.01, 0.37, 1.99, 33.33, 99.99, 1234.57] as $gp) {
            $rows = app(GpSplitService::class)->plan($this->buyerOrder(), $gp, $this->config());
            $gpCents = (int) round($gp * 100);
            $potCents = intdiv($gpCents * 50, 100);

            $this->assertLessThanOrEqual($potCents, $this->cents($this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT)), "ผังบริหารเกินก้อน 50% ที่ GP {$gp}");
            $this->assertSame($gpCents, $this->cents($rows), "ทุกก้อนรวมกันต้องเท่า GP {$gp} พอดี");
            foreach ($rows as $row) {
                $this->assertGreaterThanOrEqual(0, $row['amount']);
            }
        }
    }
}
