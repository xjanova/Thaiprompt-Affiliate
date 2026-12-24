<?php

namespace Tests\Feature\Admin;

use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\MlmCalculationService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * หลังบ้านแอดมิน MLM ฝั่งเงิน: อนุมัติ/ปฏิเสธคอมต้องไม่เขียนทับสถานะที่เปลี่ยนไปแล้ว
 * และคำขอถอนเงินต้องไม่มียอดโอนติดลบ
 */
class AdminMlmMoneyGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Queue::fake();
        Cache::flush();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['email' => 'admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    protected function commission(string $status): MlmCommission
    {
        $plan = MlmPlan::create([
            'name' => 'Test Plan', 'name_th' => 'แผนทดสอบ', 'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel', 'is_active' => true, 'is_default' => true,
        ]);
        $earner = User::factory()->create(['email' => 'e-'.Str::random(6).'@test.local']);
        $member = MlmMember::create([
            'user_id' => $earner->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'CM'.Str::upper(Str::random(6)),
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);

        return MlmCommission::create([
            'mlm_member_id' => $member->id,
            'mlm_plan_id' => $plan->id,
            'user_id' => $earner->id,
            'type' => 'direct_referral',
            'level' => 1,
            'pv_amount' => 0,
            'sales_amount' => 1000,
            'commission_amount' => 50,
            'status' => $status,
        ]);
    }

    public function test_stale_approve_does_not_bring_back_a_cancelled_commission(): void
    {
        $commission = $this->commission('pending');
        $stale = MlmCommission::findOrFail($commission->id); // โหลดไว้ก่อน (เหมือนวนลูปอนุมัติทั้งชุด)

        // ระหว่างนั้นออเดอร์ถูกคืนเงิน → clawback ยกเลิกคอมแถวนี้
        MlmCommission::whereKey($commission->id)->update(['status' => 'cancelled']);

        $this->assertFalse($stale->approve());
        $this->assertSame('cancelled', $commission->fresh()->status);

        $this->assertSame(0, app(MlmCalculationService::class)->approvePendingCommissions([$commission->id]));
        $this->assertSame('cancelled', $commission->fresh()->status);
    }

    public function test_stale_reject_does_not_turn_a_paid_commission_into_rejected(): void
    {
        $commission = $this->commission('approved');
        $stale = MlmCommission::findOrFail($commission->id);

        MlmCommission::whereKey($commission->id)->update(['status' => 'paid', 'paid_at' => now()]);

        $this->assertFalse($stale->reject('ช้าไป'));
        $this->assertSame('paid', $commission->fresh()->status);
    }

    public function test_admin_reject_of_paid_commission_reports_conflict(): void
    {
        $commission = $this->commission('paid');

        $this->actingAs($this->admin())
            ->postJson(route('admin.mlm.commissions.reject', $commission), ['reason' => 'ทดสอบ'])
            ->assertStatus(409)
            ->assertJson(['success' => false]);

        $this->assertSame('paid', $commission->fresh()->status);
    }

    public function test_admin_bulk_approve_counts_only_rows_it_changed(): void
    {
        $pending = $this->commission('pending');
        $paid = $this->commission('paid');

        $this->actingAs($this->admin())
            ->postJson(route('admin.mlm.commissions.bulk-action'), [
                'action' => 'approve',
                'commission_ids' => [$pending->id, $paid->id],
            ])
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
    }

    public function test_withdrawal_with_fee_above_amount_is_refused_and_refunds_are_booked_as_refund(): void
    {
        $user = User::create([
            'name' => 'ลูกค้าทดสอบ',
            'email' => 'w-'.Str::random(6).'@example.com', // ถอนเงินต้องมีอีเมลจริง (2026-12-18)
            'password' => bcrypt(Str::random(20)),
        ]);
        $user->forceFill(['kyc_status' => 'approved'])->save();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => 500])->save();
        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ลูกค้าทดสอบ',
            'account_number' => '1234567890', 'bank_name' => 'กสิกรไทย', 'is_active' => true,
        ]);
        // 🏦 (2026-12-21) ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว — เทสต์นี้ไม่ได้ทดสอบด่านนั้น จึงตั้งเป็นยืนยันแล้ว
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        foreach (['withdrawal_fee_type' => ['fixed', 'string'], 'withdrawal_fee_amount' => ['30', 'number'], 'tax_enabled' => ['0', 'boolean']] as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'label' => $key, 'group' => 'withdrawal', 'is_active' => true]);
        }
        Cache::forget('wallet_settings');

        $svc = app(WithdrawalService::class);

        try {
            $svc->createWithdrawalRequest($user, 20, $method->id);
            $this->fail('ค่าธรรมเนียม 30 บาทกับยอดถอน 20 บาท ต้องไม่สร้างคำขอ');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ยอดถอนน้อยเกินไป', $e->getMessage());
        }
        $this->assertSame(0, WithdrawalRequest::where('user_id', $user->id)->count());
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);

        // ยอดปกติยังถอนได้ และถ้าถูกปฏิเสธ เงินคืนเป็นรายการประเภท refund (ไม่ใช่ deposit)
        $request = $svc->createWithdrawalRequest($user, 200, $method->id);
        $this->assertEquals(170.0, (float) $request->net_amount);
        $svc->rejectWithdrawal(WithdrawalRequest::findOrFail($request->id), $this->admin(), 'ทดสอบ');

        $refund = WalletTransaction::where('reference_type', 'withdrawal_refund')->where('reference_id', $request->id)->sole();
        $this->assertSame('refund', $refund->type);
        $this->assertEquals(500.0, (float) $wallet->fresh()->balance);
    }
}
