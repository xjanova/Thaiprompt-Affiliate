<?php

namespace Tests\Feature\Admin;

use App\Jobs\RebuildUnilevelTreeJob;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmRebuildTask;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\GpSplitService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * หลังบ้าน MLM ให้ตรงกับแผนปัจจุบัน (2026-12-18)
 *
 * - ผังผู้บริโภคจ่ายคอม PV ไม่เกิน 5 ชั้น · ผังผู้บริหารแบ่งค่า GP · Binary เป็นระบบเดิม
 * - ถอดหน้า/ปุ่มที่ไม่ตรงแผน: ตัวอย่าง Placement, จัดเรียงผังใหม่, ถอนเงินของแอดมินเอง
 * - กันแอดมินอนุมัติคำขอถอนเงินของตัวเอง
 * - เพิ่มสมาชิกเองต่อสายแบบเดียวกับการสมัคร (ReferralShareService::enroll)
 */
class AdminMlmPlanAlignmentTest extends TestCase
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
        $this->withoutVite();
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

    public function test_settings_update_rejects_more_than_five_consumer_levels(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.mlm.settings.update-placement'), [
                'auto_placement_type' => 'balanced',
                'auto_placement' => true,
                'binary_enabled' => false,
                'unilevel_enabled' => true,
                'unilevel_levels' => 6,
                'unilevel_percentages' => '[5,3,2,1,1,1]',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('unilevel_levels');
    }

    public function test_settings_update_keeps_at_most_five_levels_from_percentages(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.mlm.settings.update-placement'), [
                'auto_placement_type' => 'balanced',
                'auto_placement' => true,
                'binary_enabled' => false,
                'unilevel_enabled' => true,
                'unilevel_percentages' => '[5,3,2,1,1,1,1]',
            ])
            ->assertOk();

        $levels = MlmGlobalSetting::get('unilevel_levels', []);
        $this->assertCount(5, $levels, 'ชั้นที่เกิน 5 ต้องไม่ถูกบันทึก');
    }

    public function test_placement_examples_and_rebuild_routes_are_gone(): void
    {
        $this->assertFalse(Route::has('admin.mlm.placement-examples'));
        $this->assertFalse(Route::has('admin.mlm.settings.rebuild-status'));
        $this->assertFalse(Route::has('admin.mlm.settings.start-rebuild'));
        $this->assertFalse(Route::has('admin.mlm.settings.cancel-rebuild'));
    }

    public function test_disabled_rebuild_job_cancels_pending_tasks_and_does_nothing_else(): void
    {
        $task = MlmRebuildTask::create(['type' => MlmRebuildTask::TYPE_UNILEVEL_REBUILD, 'status' => MlmRebuildTask::STATUS_PENDING]);

        (new RebuildUnilevelTreeJob($task->id))->handle();

        $this->assertSame(MlmRebuildTask::STATUS_CANCELLED, $task->fresh()->status);
    }

    public function test_calculator_page_renders_and_preview_uses_current_plan(): void
    {
        MlmGlobalSetting::set('unilevel_levels', [
            ['level' => 1, 'percentage' => 10],
            ['level' => 2, 'percentage' => 5],
            ['level' => 3, 'percentage' => 3],
            ['level' => 4, 'percentage' => 2],
            ['level' => 5, 'percentage' => 1],
            ['level' => 6, 'percentage' => 1],
        ]);
        MlmGlobalSetting::set('unilevel_enabled', true);
        MlmGlobalSetting::set('commission_per_pv', 1);
        MlmGlobalSetting::set('global_pv_rate', 1);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.mlm.calculator'))
            ->assertOk()
            ->assertSee('เครื่องคิดเลขสายงาน');

        $response = $this->actingAs($admin)
            ->postJson(route('admin.mlm.settings.preview-calculation'), [
                'sales_amount' => 1000,
                'gp_amount' => 100,
                'downline_counts' => [2, null, null, null, null],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $levels = $response->json('consumer.levels');
        $this->assertCount(5, $levels, 'ผังผู้บริโภคคิดไม่เกิน 5 ชั้น');
        $this->assertEquals(100.0, (float) $levels[0]['amount']); // 1000 PV × 10%
        $this->assertEquals(200.0, (float) $levels[0]['level_total']); // 2 คนในชั้น 1
        $this->assertArrayNotHasKey('binary_commission', $response->json());

        // GP 100 บาท แบ่งตามค่าตั้งปัจจุบัน (ค่าเริ่มต้น 20/10/20/50) — ทุกก้อนรวมกัน = GP พอดี
        $config = app(GpSplitService::class)->config();
        $this->assertEquals($config['ceo_percent'], (float) $response->json('gp.ceo.amount'));
        $this->assertEquals($config['management_percent'], (float) $response->json('gp.management.amount'));
        $this->assertEqualsWithDelta(100.0, (float) $response->json('gp.platform.amount')
            + (float) $response->json('gp.ceo.amount')
            + (float) $response->json('gp.keymen.amount')
            + (float) $response->json('gp.management.amount'), 0.001);
        $this->assertCount(count($config['management_levels']), $response->json('gp.management.levels'));
    }

    public function test_admin_wallet_withdraw_route_is_gone(): void
    {
        $this->assertFalse(Route::has('admin.wallet.withdraw'));
    }

    public function test_admin_cannot_approve_or_complete_own_withdrawal(): void
    {
        $admin = User::create([
            'name' => 'แอดมินถอนเอง',
            'email' => 'self-'.Str::random(6).'@test.local',
            'password' => bcrypt(Str::random(20)),
        ]);
        $admin->forceFill(['kyc_status' => 'approved', 'role' => 'super_admin', 'is_super_admin' => true])->save();
        $wallet = app(WalletService::class)->getOrCreateWallet($admin);
        $wallet->forceFill(['balance' => 500])->save();
        $method = $admin->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'แอดมิน',
            'account_number' => '1234567890', 'bank_name' => 'กสิกรไทย', 'is_active' => true,
        ]);
        // 🏦 (2026-12-21) ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว — เทสต์นี้ไม่ได้ทดสอบด่านนั้น จึงตั้งเป็นยืนยันแล้ว
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        $svc = app(WithdrawalService::class);
        $request = $svc->createWithdrawalRequest($admin, 200, $method->id);

        try {
            $svc->approveWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin);
            $this->fail('แอดมินต้องอนุมัติคำขอถอนเงินของตัวเองไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ห้ามอนุมัติคำขอถอนเงินของตัวเอง', $e->getMessage());
        }
        $this->assertNotSame('approved', $request->fresh()->status);

        // แอดมินอีกคนอนุมัติ → แอดมินเจ้าของคำขอยืนยันโอนเองไม่ได้
        $svc->approveWithdrawal(WithdrawalRequest::findOrFail($request->id), $this->admin());
        try {
            $svc->completeWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin, null);
            $this->fail('แอดมินต้องยืนยันโอนคำขอถอนเงินของตัวเองไม่ได้');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ห้ามอนุมัติคำขอถอนเงินของตัวเอง', $e->getMessage());
        }
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_manual_add_member_enrolls_under_sponsor_and_refuses_existing_member(): void
    {
        $sponsor = $this->member();
        $newUser = User::factory()->create(['email' => 'new-'.Str::random(6).'@test.local']);
        $admin = $this->admin();

        // ฟอร์ม V4: ผู้ใช้ = อีเมล/เบอร์/รหัส · ผู้แนะนำ = รหัสสมาชิก
        $this->actingAs($admin)
            ->post(route('admin.mlm.members.store'), [
                'user_ref' => $newUser->email,
                'sponsor_code' => $sponsor->member_code,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $created = MlmMember::where('user_id', $newUser->id)->first();
        $this->assertNotNull($created, 'ต้องสร้างสมาชิกผ่าน ReferralShareService::enroll');
        $this->assertSame($sponsor->id, (int) $created->original_sponsor_id);

        // ผู้ใช้ที่เป็นสมาชิกอยู่แล้ว → ไม่รับ
        $this->actingAs($admin)
            ->from(route('admin.mlm.members.create'))
            ->post(route('admin.mlm.members.store'), [
                'user_ref' => $newUser->email,
                'sponsor_code' => $sponsor->member_code,
            ])
            ->assertRedirect(route('admin.mlm.members.create'))
            ->assertSessionHasErrors('user_ref');
        $this->assertSame(1, MlmMember::where('user_id', $newUser->id)->count());
    }

    public function test_manual_add_member_refuses_suspended_sponsor(): void
    {
        $sponsor = $this->member(['status' => 'suspended']);
        $newUser = User::factory()->create(['email' => 'new-'.Str::random(6).'@test.local']);

        $this->actingAs($this->admin())
            ->post(route('admin.mlm.members.store'), [
                'user_ref' => $newUser->email,
                'sponsor_code' => $sponsor->member_code,
            ])
            ->assertSessionHasErrors('sponsor_code');

        $this->assertFalse(MlmMember::where('user_id', $newUser->id)->exists());
    }

    public function test_member_show_uses_live_team_counts(): void
    {
        // ตัวนับที่เก็บไว้ค้างค่าผิด — หน้าต้องไม่ใช้
        $root = $this->member(['total_direct_referrals' => 99, 'total_team_members' => 99]);
        $child = $this->member(['original_sponsor_id' => $root->id, 'unilevel_sponsor_id' => $root->id]);
        $this->member(['original_sponsor_id' => $child->id, 'unilevel_sponsor_id' => $child->id]);

        $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.show', $root))
            ->assertOk()
            ->assertViewHas('directReferrals', 1)
            ->assertViewHas('consumerTeamTotal', 2)
            ->assertViewHas('gpIncome', 0.0)
            ->assertSee('คอม PV สะสม');
    }
}
