<?php

namespace Tests\Feature\Admin;

use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmTeamTransferRequest;
use App\Models\User;
use App\Services\MlmTeamTransferService;
use App\Services\UnifiedReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * หลังบ้านแอดมิน MLM: หน้าสมาชิก, ผังสายงาน, รายงาน, การย้ายทีม
 */
class AdminMlmMembersReportsTest extends TestCase
{
    use RefreshDatabase;

    protected ?MlmPlan $plan = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['email' => 'admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    protected function plan(): MlmPlan
    {
        return $this->plan ??= MlmPlan::create([
            'name' => 'Test Plan',
            'name_th' => 'แผนทดสอบ',
            'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    protected function member(array $attrs = []): MlmMember
    {
        $user = User::factory()->create(['email' => 'm-'.Str::random(8).'@test.local']);

        return MlmMember::create(array_merge([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan()->id,
            'member_code' => 'MB'.Str::upper(Str::random(8)),
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now(),
        ], $attrs));
    }

    public function test_member_page_still_opens_after_the_user_account_was_deleted(): void
    {
        $member = $this->member();
        $member->user->delete(); // soft delete เหมือนตอนสมาชิกลบบัญชี

        $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.show', $member))
            ->assertOk();
    }

    public function test_genealogy_depth_is_clamped_and_cannot_inject_script(): void
    {
        $member = $this->member();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.genealogy', $member).'?depth='.urlencode('1;</script><script>alert(1)</script>'));

        $response->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertViewHas('maxDepth', 1);
    }

    public function test_old_reports_page_sends_admin_to_the_dashboard(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.mlm.reports.index'))
            ->assertRedirect(route('admin.mlm.reports.dashboard'));
    }

    public function test_members_list_counts_active_members_across_every_page(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->member();
        }
        $this->member(['status' => 'suspended']);

        $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.index'))
            ->assertOk()
            ->assertViewHas('activeCount', 52);
    }

    public function test_unified_mlm_report_reads_real_commissions(): void
    {
        $member = $this->member();
        $make = fn (string $status, float $amount) => MlmCommission::create([
            'mlm_member_id' => $member->id,
            'mlm_plan_id' => $this->plan()->id,
            'user_id' => $member->user_id,
            'type' => 'direct_referral',
            'level' => 1,
            'pv_amount' => 0,
            'sales_amount' => 1000,
            'commission_amount' => $amount,
            'status' => $status,
        ]);
        $make('paid', 100);
        $make('pending', 30);
        $make('approved', 20);
        $make('rejected', 999); // ไม่นับ

        $summary = app(UnifiedReportService::class)->getMlmReport('month')['summary'];

        $this->assertEqualsWithDelta(150, $summary['total_commissions'], 0.001);
        $this->assertEqualsWithDelta(100, $summary['paid_commissions'], 0.001);
        $this->assertEqualsWithDelta(50, $summary['pending_commissions'], 0.001);
    }

    public function test_team_transfer_without_new_binary_parent_keeps_member_in_binary_tree(): void
    {
        $oldSponsor = $this->member(['unilevel_level' => 1, 'unilevel_path' => '']);
        $newSponsor = $this->member(['unilevel_level' => 1, 'unilevel_path' => '']);
        $member = $this->member([
            'unilevel_sponsor_id' => $oldSponsor->id,
            'unilevel_level' => 2,
            'unilevel_path' => '/'.$oldSponsor->id,
            'binary_parent_id' => $oldSponsor->id,
            'binary_position' => 'left',
        ]);

        $request = MlmTeamTransferRequest::create([
            'mlm_member_id' => $member->id,
            'user_id' => $member->user_id,
            'old_unilevel_sponsor_id' => $oldSponsor->id,
            'new_unilevel_sponsor_id' => $newSponsor->id,
            'status' => MlmTeamTransferRequest::STATUS_PAID,
            'transfer_fee' => 0,
            'paid_at' => now(),
        ]);

        app(MlmTeamTransferService::class)->processTransfer($request->fresh(), $this->admin());

        $member->refresh();
        $this->assertSame($newSponsor->id, (int) $member->unilevel_sponsor_id);
        $this->assertSame($oldSponsor->id, (int) $member->binary_parent_id);
        $this->assertSame('left', $member->binary_position);
    }
}
