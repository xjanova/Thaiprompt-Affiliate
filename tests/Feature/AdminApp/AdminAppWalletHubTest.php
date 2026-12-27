<?php

namespace Tests\Feature\AdminApp;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletLog;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 👛 แอปแอดมิน: ศูนย์รวมกระเป๋าเงิน — รวมต่อสมาชิก หน้าการเงินรายคน ประวัติปรับยอด และสิทธิ์เปิดดู
 */
class AdminAppWalletHubTest extends TestCase
{
    use BuildsAdminAppWorld, RefreshDatabase;

    private const HUB = '/api/admin/finance/wallets';

    /** สมาชิกพร้อมกระเป๋าตามชนิด => ยอด */
    private function memberWith(string $name, array $balances, array $attrs = []): User
    {
        $member = $this->makeMember(['name' => $name] + $attrs);
        Wallet::where('user_id', $member->id)->delete();
        foreach ($balances as $type => $balance) {
            Wallet::factory()->create(['user_id' => $member->id, 'type' => $type, 'balance' => $balance, 'status' => 'active']);
        }

        return $member;
    }

    private function wallet(User $member, string $type = Wallet::TYPE_PERSONAL): Wallet
    {
        return Wallet::where('user_id', $member->id)->where('type', $type)->sole();
    }

    private function openWithdrawal(Wallet $wallet, float $amount): WithdrawalRequest
    {
        return WithdrawalRequest::create(['user_id' => $wallet->user_id, 'wallet_id' => $wallet->id, 'amount' => $amount, 'fee' => 0, 'net_amount' => $amount, 'currency' => 'THB', 'status' => 'pending', 'payment_type' => 'bank_transfer', 'payment_details' => []]);
    }

    public function test_every_wallet_page_needs_a_wallet_permission(): void
    {
        $member = $this->memberWith('กานดา', ['personal' => 100]);
        $paths = ['', '/directory', '/transactions', '/adjustments', '/logs', '/members/'.$member->id, '/'.$this->wallet($member)->id];

        $this->actAs($this->makeAdmin());
        foreach ($paths as $path) {
            $this->getJson(self::HUB.$path)->assertForbidden()->assertJsonPath('error_code', 'PERMISSION_DENIED');
        }

        foreach (['view_all_wallets', 'manage_wallets'] as $permission) {
            $this->actAs($this->makeAdmin(['permissions' => [$permission]]));
            foreach ($paths as $path) {
                $this->getJson(self::HUB.$path)->assertOk();
            }
        }
    }

    public function test_directory_groups_by_member_filters_and_sorts(): void
    {
        $this->actAs($this->makeSuperAdmin());
        $shop = $this->memberWith('กานดา', ['personal' => 100, 'shop' => 900]);
        $debtor = $this->memberWith('ขวัญใจ', ['personal' => 500]);
        $this->openWithdrawal($this->wallet($shop, 'shop'), 200);
        WalletDebt::create(['user_id' => $debtor->id, 'original_amount' => 80, 'deducted_amount' => 0, 'remaining_amount' => 80, 'source_type' => 'Manual', 'source_id' => 1, 'reason' => 'ทดสอบ', 'status' => 'active', 'priority' => 1]);

        $names = fn (string $query) => array_column($this->getJson(self::HUB.'/directory?'.$query)->assertOk()->json('data.data'), 'name');
        $ours = fn (string $query) => array_values(array_intersect($names($query), ['กานดา', 'ขวัญใจ']));

        $this->assertSame(['กานดา', 'ขวัญใจ'], $ours(''));
        $this->assertSame(['ขวัญใจ', 'กานดา'], $ours('sort=balance'));
        $this->assertSame(['กานดา'], $names('type=shop'));
        $this->assertSame(['กานดา'], $names('attention=withdrawal'));
        $this->assertSame(['ขวัญใจ'], $names('attention=debt'));
        $this->getJson(self::HUB.'/directory?type=gold')->assertStatus(422)->assertJsonPath('error_code', 'VALIDATION_ERROR');

        $data = $this->getJson(self::HUB.'/directory?search='.urlencode('กานดา'))->assertOk()->json('data');
        $row = $data['data'][0];
        $this->assertSame([1000.0, 200.0, 0.0], [$row['total'], $row['pending_withdrawal'], $row['active_debt']]);
        $this->assertSame(['personal', 'shop'], array_column($row['wallets'], 'type'));
        $this->assertArrayNotHasKey('email', $row);
        $this->assertSame('-balance', $data['sort']);
        $this->assertSame(Wallet::TYPES, array_column($data['by_type'], 'type'));

        // มุมมองรายใบ: หนึ่งแถวต่อกระเป๋า พร้อมชื่อเจ้าของและยอดรอถอนของใบนั้น
        $wallets = $this->getJson(self::HUB.'/directory?view=wallets&search='.urlencode('กานดา'))->assertOk()->json('data.data');
        $this->assertSame([['shop', 200.0], ['personal', 0.0]], array_map(fn ($w) => [$w['type'], $w['pending_withdrawal']], $wallets));
        $this->assertSame('กานดา', $wallets[0]['user']['name']);
    }

    public function test_member_page_gathers_every_wallet(): void
    {
        $super = $this->actAs($this->makeSuperAdmin());
        $member = $this->memberWith('กานดา', ['personal' => 100, 'shop' => 900]);
        $friend = $this->memberWith('ขวัญใจ', ['personal' => 0]);
        $request = $this->openWithdrawal($this->wallet($member, 'shop'), 200);
        $tx = ['user_id' => $member->id, 'currency' => 'THB', 'status' => 'completed', 'balance_before' => 0, 'balance_after' => 0];
        WalletTransaction::create($tx + ['wallet_id' => $this->wallet($member, 'shop')->id, 'type' => 'withdrawal', 'amount' => 200, 'description' => 'คำขอถอนเงิน', 'reference_type' => 'withdrawal_request', 'reference_id' => $request->id]);
        WalletTransaction::create($tx + ['wallet_id' => $this->wallet($member)->id, 'type' => 'transfer_out', 'amount' => 30, 'description' => 'โอน', 'related_wallet_id' => $this->wallet($friend)->id]);

        $data = $this->getJson(self::HUB.'/members/'.$member->id)->assertOk()->json('data');
        $this->assertSame(1000.0, $data['stats']['total']);
        $this->assertSame([200.0, 1], [$data['stats']['pending_withdrawal'], $data['stats']['open_withdrawals']]);
        $this->assertSame(['personal', 'shop'], array_column($data['wallets'], 'type'));
        $this->assertSame(['ถึง ขวัญใจ', 'คำขอถอน'], array_column($data['transactions'], 'link_label'));
        $this->assertSame([$friend->id, null], array_column($data['transactions'], 'related_user_id'));
        $this->assertSame(['กระเป๋าส่วนตัว', 'กระเป๋าร้าน e-commerce'], array_column($data['transactions'], 'wallet_label'));
        $this->assertSame([false, false], array_column($data['transactions'], 'is_incoming'));
        $this->assertTrue($data['can']['adjust']);

        // บัญชีที่ลบแล้วยังเปิดดูได้ · กระเป๋าของตัวเองปรับยอดไม่ได้ · ไม่มีคนนี้ = 404
        $member->delete();
        $this->getJson(self::HUB.'/members/'.$member->id)->assertOk()->assertJsonPath('data.member.is_deleted', true);
        $this->getJson(self::HUB.'/members/'.$super->id)->assertOk()->assertJsonPath('data.can.adjust', false);
        $this->getJson(self::HUB.'/members/99999999')->assertNotFound();
    }

    public function test_adjusting_leaves_a_history_that_can_be_filtered_by_member(): void
    {
        $this->actAs($this->makeSuperAdmin(['name' => 'แอดมินใหญ่']));
        $member = $this->memberWith('กานดา', ['personal' => 100]);
        $wallet = $this->wallet($member);
        $body = ['amount' => '-40.00', 'reason' => 'แก้ยอดผิด', 'expected_balance' => '100.00'];

        $this->postJson(self::HUB.'/'.$wallet->id.'/adjust', $body)->assertStatus(422)->assertJsonPath('error_code', 'IDEMPOTENCY_KEY_REQUIRED');
        $this->postJson(self::HUB.'/'.$wallet->id.'/adjust', $body, ['Idempotency-Key' => 'k-1'])->assertOk()->assertJsonPath('data.replayed', false);
        $this->postJson(self::HUB.'/'.$wallet->id.'/adjust', $body, ['Idempotency-Key' => 'k-1'])->assertOk()->assertJsonPath('data.replayed', true);
        // ยอดเปลี่ยนไปแล้วแต่หน้าจอยังเห็นยอดเก่า → ไม่ปรับ
        $this->postJson(self::HUB.'/'.$wallet->id.'/adjust', $body, ['Idempotency-Key' => 'k-2'])->assertStatus(422);
        $this->assertSame('60.00', $wallet->fresh()->balance);

        $rows = $this->getJson(self::HUB.'/adjustments?user_id='.$member->id)->assertOk()->json('data.data');
        $this->assertCount(1, $rows);
        $this->assertSame(['debit', false, 40.0, 60.0, 'แก้ยอดผิด', 'แอดมินใหญ่'], [$rows[0]['action'], $rows[0]['is_credit'], $rows[0]['amount'], $rows[0]['balance_after'], $rows[0]['reason'], $rows[0]['admin_name']]);
        $this->getJson(self::HUB.'/adjustments?user_id='.($member->id + 1))->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson(self::HUB.'/adjustments?search=%25')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_logs_and_transactions_filter_by_member_without_device_details(): void
    {
        $this->actAs($this->makeSuperAdmin());
        $member = $this->memberWith('กานดา', ['personal' => 100, 'market' => 10]);
        app(WalletService::class)->logAction($this->wallet($member), 'pin_failed', 'ใส่ PIN ผิด', 'warning');
        app(WalletService::class)->logAction($this->wallet($this->memberWith('ขวัญใจ', ['personal' => 1])), 'pin_failed', 'ใส่ PIN ผิด', 'warning');

        $logs = $this->getJson(self::HUB.'/logs?user_id='.$member->id)->assertOk()->json('data.data');
        $this->assertCount(WalletLog::where('user_id', $member->id)->count(), $logs);
        $this->assertSame('PIN ไม่ถูกต้อง', $logs[0]['action_label']);
        $this->assertSame([], array_intersect(['ip_address', 'user_agent', 'metadata'], array_keys($logs[0])));

        $tx = ['user_id' => $member->id, 'currency' => 'THB', 'status' => 'completed', 'balance_before' => 0, 'balance_after' => 0, 'amount' => 5];
        WalletTransaction::create($tx + ['wallet_id' => $this->wallet($member)->id, 'type' => 'deposit']);
        WalletTransaction::create($tx + ['wallet_id' => $this->wallet($member, 'market')->id, 'type' => 'fee']);
        $labels = fn (string $query) => array_column($this->getJson(self::HUB.'/transactions?user_id='.$member->id.$query)->assertOk()->json('data.data'), 'type_label');
        $this->assertCount(2, $labels(''));
        $this->assertSame(['ฝากเงิน'], $labels('&direction=in'));
        $this->assertSame(['ค่าธรรมเนียม'], $labels('&wallet_type=market'));
        $this->assertCount(2, $labels('&type[]=x'));
    }
}
