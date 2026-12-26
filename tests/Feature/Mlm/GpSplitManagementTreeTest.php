<?php

namespace Tests\Feature\Mlm;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Services\GpSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\TestCase;

/**
 * 🧭 (2026-12-16) ผังบริหารสายงาน (แบ่ง GP) — ชั้นต้องตรงคน และผู้รับที่รับเงินไม่ได้ต้องไม่ทำให้ทั้งออเดอร์ค้าง
 *
 * ทดสอบที่ plan() (แผนการแบ่ง ยังไม่ย้ายเงิน) ซึ่งเป็นที่ตัดสินว่าใครได้เท่าไร
 */
class GpSplitManagementTreeTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;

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

        // สาย 5 ชั้น: upline5 → upline4 → … → upline1 → ผู้ซื้อ
        // 🧭 (2026-12-17) upline ทุกคนเป็นนักธุรกิจ ต่อกันในผังผู้บริหาร · ผู้ซื้อเป็นผู้บริโภค
        //    → ชั้น 1 = นักธุรกิจคนแรกบนสายผู้แนะนำจริง (upline1) แล้วไล่ต่อตามแม่ในผังผู้บริหาร
        $sponsor = null;
        $members = [];
        for ($i = 5; $i >= 0; $i--) {
            $user = User::factory()->create(['name' => $i === 0 ? 'ผู้ซื้อ' : 'upline'.$i]);
            $sponsor = MlmMember::create([
                'user_id' => $user->id,
                'mlm_plan_id' => $this->plan->id,
                'member_code' => 'GPS'.$i.Str::random(4),
                'unilevel_sponsor_id' => $sponsor?->id,
                'original_sponsor_id' => $sponsor?->id,
                'member_type' => $i === 0 ? MlmMember::TYPE_CONSUMER : MlmMember::TYPE_BUSINESS,
                'management_sponsor_id' => $i === 0 ? null : $sponsor?->id,
                'business_since' => $i === 0 ? null : now()->subMonth(),
                'unilevel_level' => 6 - $i,
                'status' => 'active',
                'is_qualified' => true,
                'joined_at' => now()->subMonth(),
            ]);
            $members[$i] = $sponsor;
        }
        ksort($members);
        $this->chain = $members;
    }

    private function config(array $overrides = []): array
    {
        return array_merge([
            'enabled' => true,
            'platform_percent' => 20.0,
            'ceo_percent' => 10.0,
            'ceo_user_id' => null,
            'keymen_percent' => 20.0,
            'keymen_user_ids' => [],
            'management_percent' => 50.0,
            'management_levels' => [['level' => 1, 'percentage' => 5.0], ['level' => 2, 'percentage' => 3.0]],
        ], $overrides);
    }

    private function buyerOrder(): Order
    {
        // ร้านของออเดอร์อยู่ใน อ.สารภี — คีย์แมนที่จองเขตนี้ (claimZone) ได้ส่วนแบ่งกองคีย์แมน
        return (new Order)->forceFill(['id' => 999001, 'user_id' => $this->chain[0]->user_id, 'store_id' => 990001, 'created_at' => now()])
            ->setRelation('store', $this->storeInZone());
    }

    private function assertSumsToGp(array $rows, float $gp): void
    {
        $this->assertSame((int) round($gp * 100), (int) round(array_sum(array_column($rows, 'amount')) * 100), 'ทุกก้อนรวมกันต้องเท่า GP พอดี');
    }

    /** @return array<int, array<string, mixed>> */
    private function managementRows(array $rows): array
    {
        return array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_MANAGEMENT));
    }

    public function test_level_number_maps_to_that_upline_even_when_levels_skip(): void
    {
        // ตารางข้ามชั้น 2 (เช่นแปลงมาจาก "5,0,2" ที่ตัดชั้น 0 ทิ้ง)
        $config = $this->config(['management_levels' => [
            ['level' => 1, 'percentage' => 5.0],
            ['level' => 3, 'percentage' => 2.0],
        ]]);

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $config);
        $mgmt = $this->managementRows($rows);

        $this->assertCount(2, $mgmt);
        $this->assertSame(1, $mgmt[0]['level']);
        $this->assertSame($this->chain[1]->id, $mgmt[0]['mlm_member_id']);
        $this->assertSame(3, $mgmt[1]['level']);
        $this->assertSame($this->chain[3]->id, $mgmt[1]['mlm_member_id'], 'ชั้น 3 ต้องเป็น upline คนที่ 3 ไม่ใช่คนที่ 2');
        $this->assertSumsToGp($rows, 100.0);
    }

    public function test_contiguous_levels_pay_the_whole_management_pot(): void
    {
        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config());
        $mgmt = $this->managementRows($rows);

        // ก้อน 50 บาท แบ่ง 5:3 → 31.25 + 18.75
        $this->assertSame($this->chain[1]->id, $mgmt[0]['mlm_member_id']);
        $this->assertEqualsWithDelta(31.25, $mgmt[0]['amount'], 0.001);
        $this->assertSame($this->chain[2]->id, $mgmt[1]['mlm_member_id']);
        $this->assertEqualsWithDelta(18.75, $mgmt[1]['amount'], 0.001);
        $this->assertSumsToGp($rows, 100.0);
    }

    public function test_frozen_ceo_wallet_sends_ceo_share_to_central_instead_of_blocking_the_order(): void
    {
        $ceo = User::factory()->create();
        Wallet::create(['user_id' => $ceo->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'locked']);

        $keyman = User::factory()->create();
        $this->claimZone($keyman);

        // ตั้งคีย์แมนที่รับเงินได้ → แถวกระเป๋ากลางมีเฉพาะส่วนของ CEO
        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config([
            'ceo_user_id' => $ceo->id,
            'keymen_user_ids' => [$keyman->id],
        ]));

        $this->assertEmpty(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_CEO));
        $central = array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_CENTRAL));
        $this->assertCount(1, $central);
        $this->assertEqualsWithDelta(10.0, $central[0]['amount'], 0.001);
        // ผังบริหารยังได้ตามปกติ
        $this->assertCount(2, $this->managementRows($rows));
        $this->assertSumsToGp($rows, 100.0);
    }

    public function test_deleted_upline_user_share_goes_to_central_and_others_still_get_paid(): void
    {
        User::whereKey($this->chain[1]->user_id)->first()->delete(); // soft delete ผู้ใช้ของ upline1
        $ceo = User::factory()->create();
        $keyman = User::factory()->create();
        $this->claimZone($keyman);

        // ตั้ง CEO + คีย์แมนที่รับเงินได้ → แถวกระเป๋ากลางมีเฉพาะส่วนของ upline1
        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config([
            'ceo_user_id' => $ceo->id,
            'keymen_user_ids' => [$keyman->id],
        ]));
        $mgmt = $this->managementRows($rows);

        $this->assertCount(1, $mgmt);
        $this->assertSame(2, $mgmt[0]['level']);
        $this->assertSame($this->chain[2]->id, $mgmt[0]['mlm_member_id']);
        $central = array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_CENTRAL));
        $this->assertEqualsWithDelta(31.25, $central[0]['amount'], 0.001);
        $this->assertSumsToGp($rows, 100.0);
    }

    public function test_frozen_area_keyman_share_goes_to_central_not_to_other_keymen(): void
    {
        $k1 = User::factory()->create();
        $k2 = User::factory()->create();
        $this->claimZone($k1, '5015');
        $this->claimZone($k2);
        Wallet::create(['user_id' => $k2->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'locked']);

        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $this->config(['keymen_user_ids' => [$k1->id, $k2->id]]));

        $this->assertEmpty(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_KEYMAN), 'คีย์แมนเขตอื่นต้องไม่ได้แทน');
        $central = array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_CENTRAL));
        $this->assertEqualsWithDelta(30.0, $central[0]['amount'], 0.001, 'CEO 10 (ไม่ได้ตั้ง) + คีย์แมน 20');
        $this->assertSumsToGp($rows, 100.0);
    }

    public function test_deleted_area_keyman_share_goes_to_central_and_the_area_keyman_gets_the_whole_pool(): void
    {
        $k1 = User::factory()->create();
        $k2 = User::factory()->create();
        $this->claimZone($k1);
        $config = $this->config(['keymen_user_ids' => [$k1->id, $k2->id]]);

        // ผู้ดูแลเขตได้ทั้งก้อน 20% ไม่หารกับคีย์แมนคนอื่น
        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $config);
        $keymen = array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_KEYMAN));
        $this->assertCount(1, $keymen);
        $this->assertSame($k1->id, $keymen[0]['user_id']);
        $this->assertEqualsWithDelta(20.0, $keymen[0]['amount'], 0.001);
        $this->assertSumsToGp($rows, 100.0);

        $k1->delete(); // soft delete
        $rows = app(GpSplitService::class)->plan($this->buyerOrder(), 100.0, $config);
        $this->assertEmpty(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_KEYMAN));
        $this->assertSumsToGp($rows, 100.0);
    }
}
