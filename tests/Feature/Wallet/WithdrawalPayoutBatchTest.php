<?php

namespace Tests\Feature\Wallet;

use App\Models\User;
use App\Models\WithdrawalPayout;
use App\Models\WithdrawalPayoutBatch;
use App\Models\WithdrawalRequest;
use App\Services\Payout\WithdrawalPayoutBatchService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * 🏦 โอนเงินถอนเป็นรอบด้วยไฟล์ SCB Business Anywhere — ตรวจบัญชีก่อนเข้าไฟล์ ห้ามโอนซ้ำ ปิดเฉพาะรายการที่ธนาคารโอนแล้ว
 *
 * @group wallet
 */
class WithdrawalPayoutBatchTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function withdrawal(array $details = [], array $fields = [], string $kycLast = 'ใจดี'): WithdrawalRequest
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->forceFill(['kyc_status' => 'approved', 'thai_first_name' => 'สมชาย', 'thai_last_name' => $kycLast])->save();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => 0, 'status' => 'active'])->save();

        $details += ['type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'นาย สมชาย  ใจดี', 'account_number' => '012-3-45678-9', 'bank_name' => 'ธนาคารกสิกรไทย'];
        $method = $user->paymentMethods()->create($details + ['is_active' => true]);
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        return WithdrawalRequest::create($fields + [
            'user_id' => $user->id, 'wallet_id' => $wallet->id, 'payment_method_id' => $method->id,
            'amount' => 500, 'fee' => 10, 'tax' => 0, 'net_amount' => 490.55, 'currency' => 'THB', 'status' => 'approved',
            'payment_type' => $details['type'], 'payment_details' => $details, 'approved_at' => now(),
        ]);
    }

    private function store(User $admin, array $withdrawals)
    {
        return $this->actingAs($admin)->post(route('admin.withdrawal-batches.store'), [
            'withdrawal_ids' => collect($withdrawals)->pluck('id')->all(),
            'payer_account_no' => '1112223334',
            'value_date' => today()->toDateString(),
        ]);
    }

    public function test_file_matches_the_bank_template_and_results_close_only_paid_rows(): void
    {
        Http::fake();
        $admin = $this->admin();
        [$a, $b] = [$this->withdrawal(), $this->withdrawal()];

        $this->actingAs($admin)->get(route('admin.withdrawal-batches.index'))->assertOk()->assertSee('0123456789');
        $this->store($admin, [$a, $b])->assertSessionHas('success');

        $batch = WithdrawalPayoutBatch::sole();
        $this->assertSame(['orft', 2, '981.10'], [$batch->product, $batch->items_count, $batch->total_amount]);
        $this->get(route('admin.withdrawal-batches.show', $batch))->assertOk()->assertSee('B9')->assertSee('G10')->assertDontSee('scb-batch-data');
        $this->get(route('admin.withdrawal-batches.extension'))->assertOk()->assertDownload('thaiprompt-scb-transfer.zip');

        $response = $this->post(route('admin.withdrawal-batches.download', $batch))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'wpb');
        file_put_contents($path, $response->getContent());
        $sheet = IOFactory::createReader('Xlsx')->load($path)->getActiveSheet();
        @unlink($path);
        $this->assertSame('1112223334', $sheet->getCell('C3')->getValue());
        $this->assertSame(['กสิกรไทย', '0123456789', 'นาย สมชาย ใจดี'], [$sheet->getCell('B9')->getValue(), $sheet->getCell('C9')->getValue(), $sheet->getCell('D9')->getValue()]);
        $this->assertEqualsWithDelta(490.55, $sheet->getCell('E9')->getValue(), 0.0001);
        $this->assertSame("W{$a->id}B{$batch->id}", $sheet->getCell('F9')->getValue());

        // ดาวน์โหลดแล้ว ยกเลิกทั้งไฟล์ไม่ได้
        $this->post(route('admin.withdrawal-batches.cancel', $batch))->assertSessionHas('error');
        $this->assertTrue($batch->fresh()->isOpen());

        [$pa, $pb] = $batch->payouts()->get()->all();
        $this->get(route('admin.withdrawal-batches.show', $batch))->assertOk()->assertSee('results['.$pa->id.']', false)
            ->assertSee('"ref":"'.$batch->batch_ref.'"', false)->assertSee('"account":"0123456789"', false);
        $this->post(route('admin.withdrawal-batches.results', $batch), ['results' => [$pa->id => 'completed', $pb->id => ''], 'note' => 'SCB TRANSFER123'])->assertSessionHas('success');
        $this->assertSame(['completed', 'approved'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertTrue($batch->fresh()->isOpen());

        $this->post(route('admin.withdrawal-batches.results', $batch), ['results' => [$pb->id => 'failed'], 'note' => 'เลขบัญชีปิดแล้ว']);
        $this->assertSame('closed', $batch->fresh()->status);
        $this->assertSame('approved', $b->fresh()->status);

        // รายการที่ไม่สำเร็จเข้าไฟล์ใหม่ได้ รายการที่โอนแล้วเข้าไม่ได้
        $this->assertSame([$b->id], app(WithdrawalPayoutBatchService::class)->candidates()->pluck('id')->all());
        $this->store($admin, [$a])->assertSessionHas('error');
        $this->store($admin, [$b])->assertSessionHas('success');
        Http::assertNothingSent();
    }

    public function test_request_in_a_file_cannot_be_paid_or_refunded_another_way(): void
    {
        $admin = $this->admin();
        $w = $this->withdrawal();
        $this->store($admin, [$w])->assertSessionHas('success');
        $this->store($admin, [$w])->assertSessionHas('error');
        $this->assertSame(1, WithdrawalPayout::count());

        foreach ([fn ($s) => $s->completeWithdrawal($w->fresh(), $admin, null), fn ($s) => $s->rejectWithdrawal($w->fresh(), $admin, 'ทดสอบ')] as $act) {
            try {
                $act(app(WithdrawalService::class));
                $this->fail('ต้องทำไม่ได้ระหว่างอยู่ในไฟล์');
            } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                throw $e;
            } catch (\Exception) {
                $this->assertSame('approved', $w->fresh()->status);
            }
        }

        // รอบเช็กสถานะ SCB API ต้องไม่ปิดรายการในไฟล์เอง แม้ค้างนาน
        WithdrawalPayout::query()->update(['initiated_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        Http::fake();
        $this->artisan('payouts:reconcile')->assertSuccessful();
        Http::assertNothingSent();
        $payout = WithdrawalPayout::sole();
        $this->assertTrue($payout->isOpen());
        $this->actingAs($admin)->post(route('admin.withdrawals.bank-payout.resolve', [$w->id, $payout->id]), ['outcome' => 'failed', 'note' => 'ทดสอบปิดเอง'])->assertSessionHas('error');
        $this->get(route('admin.withdrawals.show', $w->id))->assertOk()->assertSee('เปิดรอบโอนด้วยไฟล์')->assertDontSee('ถามสถานะกับ SCB ตอนนี้');

        // ยังไม่ดาวน์โหลด: บันทึกผลไม่ได้ ยกเลิกได้ แล้วคำขอกลับมารอโอน
        $batch = WithdrawalPayoutBatch::sole();
        $this->post(route('admin.withdrawal-batches.results', $batch), ['results' => [$payout->id => 'completed'], 'note' => 'ทดสอบ'])->assertSessionHas('error');
        $this->post(route('admin.withdrawal-batches.cancel', $batch))->assertSessionHas('success');
        $this->assertSame('cancelled', $batch->fresh()->status);
        $this->post(route('admin.withdrawal-batches.download', $batch))->assertSessionHas('error');
        $this->assertCount(1, app(WithdrawalPayoutBatchService::class)->candidates());
    }

    public function test_bad_rows_are_refused_and_products_are_split(): void
    {
        $admin = $this->admin();
        $service = app(WithdrawalPayoutBatchService::class);

        $good = $this->withdrawal();
        $wrongName = $this->withdrawal([], [], 'คนอื่น');
        $notDue = $this->withdrawal([], ['payout_date' => today()->addDays(3)->toDateString()]);
        $pending = $this->withdrawal([], ['status' => 'pending']);
        $unverified = $this->withdrawal();
        $unverified->paymentMethod->forceFill(['is_verified' => false])->save();
        foreach ([$wrongName, $notDue, $pending, $unverified] as $bad) {
            $this->assertFalse($service->check($bad->fresh(), $admin)['ok']);
            $this->store($admin, [$good, $bad])->assertSessionHas('error');
        }
        $this->assertSame(0, WithdrawalPayoutBatch::count());

        // คำขอของแอดมินเอง
        $own = $this->withdrawal();
        $this->assertFalse($service->check($own, $own->user)['ok']);

        $scb = $this->withdrawal(['bank_name' => 'ธนาคารไทยพาณิชย์', 'account_number' => '1234567890']);
        $pp = $this->withdrawal(['type' => 'promptpay', 'account_number' => '0812345678', 'bank_name' => null]);
        $this->store($admin, [$good, $scb, $pp])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['orft', 'scb', 'promptpay'], WithdrawalPayoutBatch::pluck('product')->all());
        $this->assertSame(3, WithdrawalPayoutBatch::distinct()->count('batch_ref'));
        $this->actingAs($admin)->get(route('admin.withdrawal-batches.index'))->assertOk()->assertSee('ชื่อบัญชีไม่ตรงกับ KYC');

        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.withdrawal-batches.index'));
        $this->assertSame(3, WithdrawalPayoutBatch::count());
    }

    public function test_admin_without_permission_is_refused(): void
    {
        $plain = User::factory()->create(['role' => 'admin']);
        $w = $this->withdrawal();
        $response = $this->actingAs($plain)->post(route('admin.withdrawal-batches.store'), ['withdrawal_ids' => [$w->id], 'payer_account_no' => '1112223334', 'value_date' => today()->toDateString()]);
        $plain->hasPermission('approve_withdrawals') ? $this->markTestSkipped('บทบาท admin มีสิทธิ์นี้โดยค่าเริ่มต้น') : $response->assertForbidden();
        $this->assertSame(0, WithdrawalPayoutBatch::count());
    }
}
