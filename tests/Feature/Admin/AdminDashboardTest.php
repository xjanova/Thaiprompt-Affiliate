<?php

namespace Tests\Feature\Admin;

use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * แดชบอร์ดหลักแอดมิน (ดีไซน์กรมท่า-ทอง)
 *
 * เดิมหน้าเรียก with('mlmMember.user') ซึ่งไม่มี relation นี้ใน MlmCommission
 * ระบบที่ยังไม่มีคอมมิชชันจึงเปิดได้ปกติ แต่พอมีแม้แต่ 1 รายการ หน้าจะ 500
 * ต้องใช้ MySQL (RefreshDatabase)
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /**
     * มีคอมมิชชันแล้วหน้าต้องเปิดได้ และแสดงชื่อผู้รับ
     */
    public function test_dashboard_opens_when_commissions_exist(): void
    {
        $receiver = User::factory()->create(['name' => 'ผู้รับคอมมิชชันทดสอบ']);
        $plan = MlmPlan::forceCreate(['name' => 'แผนทดสอบ', 'slug' => 'dashboard-test-plan', 'type' => 'unilevel']);
        $member = MlmMember::forceCreate([
            'user_id' => $receiver->id,
            'mlm_plan_id' => $plan->id,
            'member_code' => 'DASH-TEST-1',
        ]);
        MlmCommission::forceCreate([
            'mlm_member_id' => $member->id,
            'mlm_plan_id' => $plan->id,
            'user_id' => $receiver->id,
            'type' => 'unilevel_direct',
            'commission_amount' => 123.45,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('ผู้รับคอมมิชชันทดสอบ')
            ->assertSee('123.45');
    }

    /**
     * "งานที่ต้องทำ" นับจากคำขอจริง และลิงก์ไปหน้าที่ใช้ทำงานนั้น
     */
    public function test_work_queue_counts_only_pending_withdrawals(): void
    {
        foreach (['pending', 'pending', 'completed', 'rejected'] as $i => $status) {
            $user = User::factory()->create();
            WithdrawalRequest::forceCreate([
                'user_id' => $user->id,
                'wallet_id' => app(WalletService::class)->getOrCreateWallet($user)->id,
                'request_id' => 'WD-DASH-'.$i,
                'amount' => 100,
                'fee' => 0,
                'net_amount' => 100,
                'status' => $status,
            ]);
        }

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()->assertSee(route('admin.withdrawals.pending'), false);
        $this->assertSame(2, $response->viewData('workQueue')['withdrawals'] ?? null);
    }
}
