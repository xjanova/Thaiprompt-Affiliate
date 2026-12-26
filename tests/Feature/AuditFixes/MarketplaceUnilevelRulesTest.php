<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MarketplaceCommission;
use App\Models\MarketplaceOrder;
use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\Marketplace\MarketplaceCommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: คอม unilevel ของออเดอร์ marketplace (Lazada/Shopee) ใช้กติกาของตัวเอง ไม่ใช่ MlmUnilevelService
 *
 * ตรึงพฤติกรรมปัจจุบัน (ห้ามเปลี่ยนยอดจ่ายเงียบๆ):
 *  - กติกา calculateUnilevelCommissions: ฐาน = ยอดออเดอร์ × % ของชั้น (ไม่ใช่ PV × commission_per_pv)
 *    เขียน marketplace_commissions สถานะ pending · ไม่เขียน mlm_commissions · สายหยุดที่ผู้แนะนำที่ไม่ active
 *  - ทางเข้า calculateCommissions ยังไม่สร้างคอม unilevel (อ่าน relation mlmPlan ที่ไม่มีอยู่) — รอเจ้าของตัดสิน
 */
class MarketplaceUnilevelRulesTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        MlmGlobalSetting::set('unilevel_levels', [['level' => 1, 'percentage' => 5], ['level' => 2, 'percentage' => 3]]);
        MlmGlobalSetting::set('unilevel_max_depth', 10);
        MlmGlobalSetting::set('commission_per_pv', 2); // engine กลางใช้ค่านี้ — marketplace ต้องไม่ใช้
        Cache::flush();

        DB::table('marketplace_platforms')->insert(['id' => 1, 'name' => 'Lazada', 'slug' => 'lazada', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('marketplace_accounts')->insert([
            'id' => 1, 'platform_id' => 1, 'account_name' => 'LZ', 'app_key' => 'k', 'app_secret' => 's',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->plan = MlmPlan::create(['name' => 'U', 'name_th' => 'ยู', 'slug' => 'u-'.Str::random(5), 'type' => 'unilevel', 'is_active' => true, 'is_default' => true]);
    }

    private function member(?MlmMember $sponsor, string $status = 'active'): MlmMember
    {
        return MlmMember::create([
            'user_id' => User::factory()->create()->id, 'mlm_plan_id' => $this->plan->id,
            'member_code' => 'MK'.Str::random(6), 'status' => $status, 'is_qualified' => true,
            'joined_at' => now()->subMonth(), 'unilevel_sponsor_id' => $sponsor?->id,
        ]);
    }

    private function order(MlmMember $affiliate): MarketplaceOrder
    {
        $order = MarketplaceOrder::create([
            'account_id' => 1, 'platform_id' => 1, 'external_order_id' => 'LZ-'.Str::random(6),
            'order_number' => 'LZ-'.Str::random(6), 'subtotal' => 1000, 'total_amount' => 1000, 'currency' => 'THB',
            'affiliate_user_id' => $affiliate->user_id, 'commission_status' => 'pending',
        ]);
        $order->forceFill(['commission_rate' => 0])->save(); // ปิดคอมตรง ให้เห็นเฉพาะ unilevel

        return $order->fresh();
    }

    /** @return array<int, MarketplaceCommission> */
    private function unilevel(MarketplaceOrder $order, MlmMember $member): array
    {
        $method = new \ReflectionMethod(MarketplaceCommissionService::class, 'calculateUnilevelCommissions');
        $method->setAccessible(true);

        return $method->invoke(new MarketplaceCommissionService, $order, $member, $this->plan);
    }

    public function test_unilevel_rule_is_percentage_of_order_amount_per_level(): void
    {
        $c = $this->member(null);
        $b = $this->member($c);
        $a = $this->member($b);

        $rows = collect($this->unilevel($this->order($a), $a));

        $this->assertCount(2, $rows);
        $this->assertSame([$b->user_id, $c->user_id], $rows->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([1, 2], $rows->pluck('mlm_level')->map(fn ($v) => (int) $v)->all());
        $this->assertEqualsWithDelta(50.0, (float) $rows[0]->commission_amount, 0.001, '5% × 1000 (ไม่ใช่ PV × commission_per_pv)');
        $this->assertEqualsWithDelta(30.0, (float) $rows[1]->commission_amount, 0.001);
        $this->assertSame(['pending', 'pending'], $rows->pluck('status')->all());
        $this->assertSame(0, MlmCommission::count(), 'ไม่เขียน mlm_commissions');
    }

    public function test_unilevel_chain_stops_at_an_inactive_sponsor(): void
    {
        $c = $this->member(null);
        $b = $this->member($c, 'inactive');
        $a = $this->member($b);

        $this->assertSame([], $this->unilevel($this->order($a), $a));
    }

    public function test_entry_point_currently_creates_no_unilevel_rows(): void
    {
        $c = $this->member(null);
        $b = $this->member($c);
        $a = $this->member($b);

        (new MarketplaceCommissionService)->calculateCommissions($this->order($a));

        $this->assertSame(0, MarketplaceCommission::where('commission_type', 'mlm_unilevel')->count(),
            'เปลี่ยนตรงนี้ = เริ่มจ่ายคอม unilevel ของ marketplace ที่ไม่เคยจ่าย ต้องให้เจ้าของตัดสินก่อน');
    }
}
