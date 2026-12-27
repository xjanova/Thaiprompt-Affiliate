<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้ากระเป๋าสมาชิกฝั่งแอดมิน: รวมต่อสมาชิก เรียงลำดับ กรอง และลิงก์ถึงกัน
 *
 * @group wallet
 */
class AdminWalletDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
    }

    /** สมาชิกพร้อมกระเป๋าตามชนิด => ยอด */
    private function member(string $name, array $balances, array $user = []): User
    {
        $member = User::factory()->create(['role' => 'user', 'name' => $name] + $user);
        foreach ($balances as $type => $balance) {
            Wallet::factory()->create(['user_id' => $member->id, 'type' => $type, 'balance' => $balance, 'status' => 'active']);
        }

        return $member;
    }

    private function wallet(User $member, string $type = Wallet::TYPE_PERSONAL): Wallet
    {
        return Wallet::where('user_id', $member->id)->where('type', $type)->sole();
    }

    private function withdrawal(Wallet $wallet, float $amount, string $status = 'pending'): WithdrawalRequest
    {
        return WithdrawalRequest::create(['user_id' => $wallet->user_id, 'wallet_id' => $wallet->id, 'amount' => $amount, 'fee' => 0, 'net_amount' => $amount, 'currency' => 'THB', 'status' => $status, 'payment_type' => 'bank_transfer', 'payment_details' => []]);
    }

    private function names(array $query): array
    {
        return $this->get(route('admin.wallet.all', $query))->assertOk()->viewData('rows')->pluck('name')->all();
    }

    public function test_members_are_grouped_and_sortable_both_ways(): void
    {
        $this->actingAs($this->admin());
        $this->member('กานดา', ['personal' => 100, 'shop' => 900]);
        $this->member('ขวัญใจ', ['personal' => 500]);
        $this->member('คำแก้ว', ['personal' => 50]);

        $this->assertSame(['กานดา', 'ขวัญใจ', 'คำแก้ว'], $this->names([]));
        $this->assertSame(['คำแก้ว', 'ขวัญใจ', 'กานดา'], $this->names(['sort' => 'balance']));
        $this->assertSame(['กานดา', 'ขวัญใจ', 'คำแก้ว'], $this->names(['sort' => 'name']));
        // ค่าเรียงที่ไม่ได้ประกาศไว้ถูกทิ้ง ไม่หลุดเข้า SQL
        $this->assertSame(['กานดา', 'ขวัญใจ', 'คำแก้ว'], $this->names(['sort' => 'balance; drop table users']));
        $this->assertSame(['กานดา', 'ขวัญใจ', 'คำแก้ว'], $this->names(['sort' => ['x' => 'y'], 'search' => ['a']]));

        $row = $this->get(route('admin.wallet.all'))->viewData('rows')->first();
        $this->assertEquals(1000, $row->w_total);
        $this->assertEquals(900, $row->w_shop);
        $this->assertNull($row->w_rider_id);
    }

    public function test_every_sort_option_renders_in_both_views(): void
    {
        $this->actingAs($this->admin());
        $this->member('กานดา', ['personal' => 100, 'market' => 5, 'shop' => 900, 'rider' => 1]);

        foreach ([null, 'wallets'] as $view) {
            $options = $this->get(route('admin.wallet.all', ['view' => $view]))->assertOk()->viewData('sort')->options();
            foreach (array_keys($options) as $sort) {
                $this->get(route('admin.wallet.all', ['view' => $view, 'sort' => $sort]))->assertOk()->assertSee('กานดา');
            }
        }
    }

    public function test_filters_find_the_right_members(): void
    {
        $this->actingAs($this->admin());
        $shop = $this->member('กานดา', ['personal' => 100, 'shop' => 900], ['phone' => '0899990001']);
        $debtor = $this->member('ขวัญใจ', ['personal' => 0]);
        $this->withdrawal($this->wallet($shop, 'shop'), 200);
        $this->withdrawal($this->wallet($debtor), 70, 'completed');
        WalletDebt::create(['user_id' => $debtor->id, 'original_amount' => 80, 'deducted_amount' => 0, 'remaining_amount' => 80, 'source_type' => 'Manual', 'source_id' => 1, 'reason' => 'ทดสอบ', 'status' => 'active', 'priority' => 1]);
        $this->wallet($debtor)->update(['status' => 'suspended']);

        $this->assertSame(['กานดา'], $this->names(['search' => '0899990001']));
        $this->assertSame(['กานดา'], $this->names(['search' => $this->wallet($shop, 'shop')->wallet_address]));
        $this->assertSame([], $this->names(['search' => '%']));
        $this->assertSame(['กานดา'], $this->names(['type' => 'shop']));
        $this->assertSame(['กานดา'], $this->names(['attention' => 'withdrawal']));
        $this->assertSame(['ขวัญใจ'], $this->names(['attention' => 'debt']));
        $this->assertSame(['ขวัญใจ'], $this->names(['attention' => 'restricted']));
        $this->assertSame(['ขวัญใจ'], $this->names(['status' => 'suspended']));
        $this->assertSame(['ขวัญใจ'], $this->names(['max_balance' => '0']));

        $rows = $this->get(route('admin.wallet.all', ['view' => 'wallets', 'attention' => 'withdrawal']))->assertOk()->viewData('rows');
        $this->assertSame([$this->wallet($shop, 'shop')->id], $rows->pluck('id')->all());
        $this->assertEquals(200, $rows->first()->pending_withdrawal);
    }

    public function test_member_page_gathers_every_wallet_and_links_onward(): void
    {
        $this->actingAs($this->admin());
        $member = $this->member('กานดา', ['personal' => 100, 'shop' => 900]);
        $request = $this->withdrawal($this->wallet($member, 'shop'), 200);
        WalletTransaction::create(['wallet_id' => $this->wallet($member, 'shop')->id, 'user_id' => $member->id, 'type' => 'withdrawal', 'amount' => 200, 'balance_before' => 1100, 'balance_after' => 900, 'currency' => 'THB', 'description' => 'คำขอถอนเงิน', 'reference_type' => 'withdrawal_request', 'reference_id' => $request->id, 'status' => 'completed']);

        $this->get(route('admin.wallet.member', $member->id))->assertOk()
            ->assertSee('฿1,000.00')
            ->assertSee(route('admin.wallet.show', $this->wallet($member)->id))
            ->assertSee(route('admin.wallet.show', $this->wallet($member, 'shop')->id))
            ->assertSee(route('admin.withdrawals.show', $request->id));
        $this->get(route('admin.wallet.all', ['user_id' => $member->id]))->assertRedirect(route('admin.wallet.member', $member->id));
        $this->get(route('admin.wallet.show', ['id' => $this->wallet($member)->id, 'panel' => 'debit']))->assertOk()
            ->assertSee(route('admin.wallet.show', $this->wallet($member, 'shop')->id));
        $this->get(route('admin.wallet.member', 999999))->assertNotFound();
    }

    public function test_pages_still_open_after_the_owner_deleted_the_account(): void
    {
        $this->actingAs($this->admin());
        $member = $this->member('กานดา', ['personal' => 0]);
        $wallet = $this->wallet($member);
        app(WalletService::class)->logAction($wallet, 'wallet_locked', 'ทดสอบ');
        $member->delete();

        foreach ([
            route('admin.wallet.all'), route('admin.wallet.all', ['view' => 'wallets']), route('admin.wallet.member', $member->id),
            route('admin.wallet.show', $wallet->id), route('admin.wallet.all-logs', ['user_id' => $member->id]),
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('กานดา');
        }
    }

    public function test_history_pages_sort_scope_and_export_what_is_on_screen(): void
    {
        $this->actingAs($this->admin());
        $member = $this->member('=กานดา', ['personal' => 100, 'shop' => 0]);
        $other = $this->member('ขวัญใจ', ['personal' => 100]);
        $add = fn (User $u, string $type, float $amount) => WalletTransaction::create(['wallet_id' => $this->wallet($u)->id, 'user_id' => $u->id, 'type' => $type, 'amount' => $amount, 'balance_before' => 0, 'balance_after' => $amount, 'currency' => 'THB', 'description' => 'ทดสอบ', 'status' => 'completed']);
        $add($member, 'deposit', 30);
        $add($member, 'fee', 10);
        $add($member, 'bonus', 20);
        $add($other, 'deposit', 99);

        $amounts = fn (array $q) => $this->get(route('admin.wallet.all-transactions', $q))->assertOk()->viewData('transactions')->map(fn ($t) => (int) $t->amount)->all();
        $this->assertSame([30, 20, 10], $amounts(['user_id' => $member->id, 'sort' => '-amount']));
        $this->assertSame([20, 30], $amounts(['user_id' => $member->id, 'sort' => 'amount', 'direction' => 'in']));
        $this->assertSame([], $amounts(['wallet_type' => 'shop']));

        $csv = $this->get(route('admin.wallet.export-transactions', ['user_id' => $member->id, 'direction' => 'in', 'sort' => 'amount']))->assertOk()->streamedContent();
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
        $this->assertStringNotContainsString('ขวัญใจ', $csv);
        $this->assertStringContainsString("'=กานดา", $csv);

        $list = $this->get(route('admin.wallet.all', ['export' => 'csv', 'search' => 'ขวัญใจ']))->assertOk()->streamedContent();
        $this->assertStringContainsString('ขวัญใจ', $list);
        $this->assertStringNotContainsString('กานดา', $list);

        foreach (['adjustments' => ['created', '-amount', 'admin'], 'all-logs' => ['created', '-severity']] as $page => $sorts) {
            foreach ($sorts as $sort) {
                $this->get(route("admin.wallet.{$page}", ['user_id' => $member->id, 'sort' => $sort]))->assertOk()->assertSee('กำลังดูเฉพาะ');
            }
        }
        // มีคำขอในตารางด้วย (เดิมหน้านี้ 500 ทันทีที่มีแถว)
        $request = $this->withdrawal($this->wallet($member), 50);
        foreach (['-amount', 'net', 'payout', '-created'] as $sort) {
            $this->get(route('admin.withdrawals.index', ['user_id' => $member->id, 'sort' => $sort]))->assertOk()->assertSee('กำลังดูเฉพาะ')->assertSee(route('admin.withdrawals.show', $request->id));
        }
    }

    public function test_pin_reset_and_unlock_from_a_shop_wallet_reach_the_personal_wallet(): void
    {
        $this->actingAs($this->admin());
        $member = $this->member('กานดา', ['personal' => 100, 'shop' => 900]);
        $this->wallet($member)->update(['pin_hash' => bcrypt('482915'), 'failed_attempts' => 5, 'locked_until' => now()->addMinutes(30)]);
        $shop = $this->wallet($member, 'shop');

        $this->post(route('admin.wallet.unlock-user', $shop->id))->assertSessionHas('success');
        $this->assertTrue($shop->fresh()->isActive());
        $this->assertTrue($shop->fresh()->hasPIN());

        $this->post(route('admin.wallet.reset-pin', $shop->id))->assertSessionHas('success');
        $this->assertFalse($shop->fresh()->hasPIN());
        $this->assertNull($this->wallet($member)->pin_hash);
    }

    public function test_an_ordinary_member_cannot_open_the_pages(): void
    {
        $member = $this->member('กานดา', ['personal' => 100]);

        foreach ([route('admin.wallet.all'), route('admin.wallet.member', $member->id)] as $url) {
            $this->actingAs($member)->get($url)->assertRedirect()->assertDontSee('ยอดรวมทุกกระเป๋า');
        }
    }
}
