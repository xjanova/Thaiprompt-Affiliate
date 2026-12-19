<?php

namespace Tests\Feature\Mlm;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\ManagementTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🧭 (เจ้าของตัดสิน 2026-12-19 ข้อ 2) คนที่อัปเป็นนักธุรกิจก่อนผู้แนะนำ → ย้ายไปอยู่ใต้ผู้แนะนำเมื่อผู้แนะนำอัปเกรด
 *
 * - ลูกที่ระบบต่อไว้ใต้นักธุรกิจคนถัดขึ้นไป / รากกลาง / บนสุด → ย้ายมาใต้ผู้แนะนำ (ลูกของเขาตามมาทั้งสาย)
 * - ผ่านผู้บริโภคคั่นกลางได้ แต่ไม่ผ่านนักธุรกิจคนอื่น
 * - คนที่แอดมินย้ายไปอยู่ใต้คนนอกสาย → ไม่แตะ
 */
class ManagementTreeAdoptTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    private function member(string $code, ?MlmMember $referrer = null, string $type = MlmMember::TYPE_CONSUMER, ?MlmMember $mgmtParent = null): MlmMember
    {
        $user = User::factory()->create(['name' => 'ผู้ใช้ '.$code]);

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'original_sponsor_id' => $referrer?->id,
            'unilevel_sponsor_id' => $referrer?->id,
            'member_type' => $type,
            'management_sponsor_id' => $type === MlmMember::TYPE_BUSINESS ? $mgmtParent?->id : null,
            'business_since' => $type === MlmMember::TYPE_BUSINESS ? now()->subMonth() : null,
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    public function test_child_placed_under_the_next_business_moves_under_the_referrer_when_the_referrer_upgrades(): void
    {
        $tree = app(ManagementTreeService::class);
        $top = $this->member('ADTOP', null, MlmMember::TYPE_BUSINESS);
        $ref = $this->member('ADREF', $top);
        $child = $tree->linkAsBusiness($this->member('ADCHILD', $ref));
        $grand = $tree->linkAsBusiness($this->member('ADGRAND', $child));

        // ตอนลูกอัปเกรด ผู้แนะนำยังเป็นผู้บริโภค → ระบบต่อลูกไว้ใต้นักธุรกิจคนถัดขึ้นไป
        $this->assertSame($top->id, (int) $child->fresh()->management_sponsor_id);

        $tree->upgradeToBusiness($ref->user, 'ADTOP');

        $this->assertSame($top->id, (int) $ref->fresh()->management_sponsor_id);
        $this->assertSame($ref->id, (int) $child->fresh()->management_sponsor_id);
        // หลานยังอยู่ใต้ลูกเหมือนเดิม (ตามมาทั้งสาย)
        $this->assertSame($child->id, (int) $grand->fresh()->management_sponsor_id);
    }

    public function test_children_at_the_top_or_under_the_root_move_and_consumers_in_between_are_passed_through(): void
    {
        $tree = app(ManagementTreeService::class);
        $root = $this->member('ADROOT', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');

        $ref = $this->member('ADREF2');
        $consumer = $this->member('ADCONS', $ref);
        $underRoot = $tree->linkAsBusiness($this->member('ADUNDROOT', $consumer));
        $atTop = $this->member('ADATTOP', $ref, MlmMember::TYPE_BUSINESS, null);

        $this->assertSame($root->id, (int) $underRoot->fresh()->management_sponsor_id);

        $tree->upgradeToBusiness($ref->user, '');

        $this->assertSame($ref->id, (int) $underRoot->fresh()->management_sponsor_id);
        $this->assertSame($ref->id, (int) $atTop->fresh()->management_sponsor_id);
    }

    public function test_child_moved_by_an_admin_to_someone_outside_the_line_is_left_alone(): void
    {
        $tree = app(ManagementTreeService::class);
        $top = $this->member('ADTOP3', null, MlmMember::TYPE_BUSINESS);
        $other = $this->member('ADOTHER', null, MlmMember::TYPE_BUSINESS);
        $ref = $this->member('ADREF3', $top);
        $child = $this->member('ADCHILD3', $ref, MlmMember::TYPE_BUSINESS, $other);

        $tree->upgradeToBusiness($ref->user, 'ADTOP3');

        $this->assertSame($other->id, (int) $child->fresh()->management_sponsor_id);
    }

    public function test_a_business_below_another_business_is_not_pulled_up(): void
    {
        $tree = app(ManagementTreeService::class);
        $ref = $this->member('ADREF4');
        $child = $tree->linkAsBusiness($this->member('ADCHILD4', $ref));
        $grand = $tree->linkAsBusiness($this->member('ADGRAND4', $child));

        $tree->upgradeToBusiness($ref->user, null);

        $this->assertSame($ref->id, (int) $child->fresh()->management_sponsor_id);
        $this->assertSame($child->id, (int) $grand->fresh()->management_sponsor_id);
    }
}
