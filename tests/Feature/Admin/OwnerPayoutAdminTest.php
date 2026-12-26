<?php

namespace Tests\Feature\Admin;

use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\Notification;
use App\Models\OwnerEarning;
use App\Models\OwnerPayout;
use App\Models\User;
use App\Models\WalletSetting;
use App\Services\AdminWorkQueueService;
use App\Services\MenuService;
use App\Services\RentalService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 💸 แอดมินจัดการคำขอถอนรายได้ของเจ้าของบอท: ตัดสินได้ครั้งเดียว ยกเลิกแล้วยอดกลับมา
 * และสิ่งที่เจ้าของบอทเห็นตรงกับสถานะจริง
 */
class OwnerPayoutAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['tax_enabled' => ['1', 'boolean'], 'tax_percentage' => ['3', 'percentage']] as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'label' => $key, 'group' => 'tax', 'is_active' => true]);
        }
        Cache::flush();
    }

    /** เจ้าของบอทที่ผ่าน KYC และมีรายได้ให้ถอน */
    private function owner(float $earned = 5000, string $kyc = 'approved'): User
    {
        $owner = User::factory()->create(['name' => 'สมหญิง ใจดี']);
        $owner->forceFill(['kyc_status' => $kyc, 'thai_first_name' => 'สมหญิง', 'thai_last_name' => 'ใจดี'])->save();
        $provider = AiProvider::firstOrCreate(['name' => 'openai'], ['display_name' => 'OpenAI', 'api_endpoint' => 'https://api.openai.com/v1', 'is_active' => true]);
        $model = AiModel::firstOrCreate(['model_identifier' => 'gpt-4o-mini'], ['provider_id' => $provider->id, 'display_name' => 'GPT-4o mini', 'is_active' => true]);
        $bot = AiBotProfile::create([
            'owner_id' => $owner->id, 'provider_id' => $provider->id, 'model_id' => $model->id,
            'name' => 'บอทร้านกาแฟ', 'is_active' => true, 'is_rentable' => true, 'rental_price_per_month' => 5000,
        ]);
        OwnerEarning::create([
            'owner_id' => $owner->id, 'bot_profile_id' => $bot->id, 'gross_amount' => $earned / 0.8, 'commission' => $earned / 4, 'net_amount' => $earned,
            'earning_date' => now(), 'earning_month' => now()->format('Y-m'), 'payout_status' => 'pending',
        ]);

        return $owner->fresh();
    }

    private function request(User $owner, float $amount = 1000, array $account = []): OwnerPayout
    {
        return app(RentalService::class)->requestPayout($owner, (string) Str::uuid(), $amount, 'bank_transfer', $account + [
            'bank_name' => 'ธนาคารกสิกรไทย', 'account_number' => '0123456789', 'account_name' => 'น.ส. สมหญิง  ใจดี',
        ]);
    }

    private function admin(array $permissions = ['approve_withdrawals']): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['permissions' => $permissions])->save();

        return $admin->fresh();
    }

    private function available(User $owner): float
    {
        return app(RentalService::class)->getOwnerBalance($owner)['available'];
    }

    private function decide(User $admin, OwnerPayout $payout, string $action, array $input = [])
    {
        return $this->actingAs($admin)->from(route('admin.owner-payouts.index'))
            ->post(route("admin.owner-payouts.$action", $payout), $input)
            ->assertRedirect(route('admin.owner-payouts.index'));
    }

    public function test_paid_is_recorded_once_and_the_owner_sees_it(): void
    {
        $payout = $this->request($owner = $this->owner(), 1000);
        $admin = $this->admin();

        $this->decide($admin, $payout, 'paid')->assertSessionHas('success', "บันทึกว่าโอนคำขอ #{$payout->id} แล้ว");
        $payout->refresh();
        $this->assertSame(['paid', $admin->id, null], [$payout->status, $payout->reviewed_by, $payout->cancel_reason]);
        $this->assertNotNull($reviewedAt = $payout->reviewed_at);

        // กดซ้ำ หรือแอดมินอีกคนกดยกเลิกทีหลัง ไม่เปลี่ยนอะไร
        $this->travel(5)->minutes();
        $message = "คำขอ #{$payout->id} ตัดสินไปแล้ว สถานะตอนนี้คือ จ่ายแล้ว";
        $this->decide($admin, $payout, 'paid')->assertSessionHas('error', $message)->assertSessionMissing('success');
        $this->decide($this->admin(), $payout, 'cancel', ['cancel_reason' => 'เลขบัญชีผิด'])->assertSessionHas('error', $message);
        $payout->refresh();
        $this->assertSame(['paid', $admin->id, null], [$payout->status, $payout->reviewed_by, $payout->cancel_reason]);
        $this->assertTrue($reviewedAt->equalTo($payout->reviewed_at));
        $this->assertEquals(4000, $this->available($owner));

        $notice = Notification::where('user_id', $owner->id)->where('type', 'withdrawal')->sole();
        $this->assertSame('โอนรายได้จากบอทแล้ว', $notice->title);
        $this->assertStringContainsString('โอน 970.00 บาท เข้า ธนาคารกสิกรไทย •••• 6789 แล้ว', $notice->message);
        $this->actingAs($owner)->get(route('owner-dashboard.payouts'))->assertOk()
            ->assertSeeInOrder(['฿1,000.00', '-฿30.00', '฿970.00', 'จ่ายแล้ว', $reviewedAt->format('d/m/Y H:i')]);
    }

    public function test_cancelling_needs_a_reason_and_gives_the_balance_back(): void
    {
        $payout = $this->request($owner = $this->owner(), 5000);
        $admin = $this->admin();
        $this->assertEquals(0, $this->available($owner));

        foreach (['', '   ', str_repeat('ก', 501)] as $reason) {
            $this->decide($admin, $payout, 'cancel', ['cancel_reason' => $reason])->assertSessionHasErrors('cancel_reason');
        }
        $this->assertSame('processing', $payout->fresh()->status);

        $this->decide($admin, $payout, 'cancel', ['cancel_reason' => 'เลขบัญชีผิด <b>แก้ก่อน</b>'])->assertSessionHas('success');
        $payout->refresh();
        $this->assertSame(['cancelled', $admin->id, 'เลขบัญชีผิด <b>แก้ก่อน</b>'], [$payout->status, $payout->reviewed_by, $payout->cancel_reason]);
        $this->assertEquals(5000, $this->available($owner));

        // โอนคำขอที่ยกเลิกแล้วไม่ได้ และเจ้าของขอใหม่ได้เต็มยอด
        $this->decide($admin, $payout, 'paid')->assertSessionHas('error');
        $this->assertSame('cancelled', $payout->fresh()->status);

        $notice = Notification::where('user_id', $owner->id)->where('type', 'withdrawal')->sole();
        $this->assertSame('คำขอถอนรายได้จากบอทถูกยกเลิก', $notice->title);
        $this->assertStringContainsString('เหตุผล: เลขบัญชีผิด', $notice->message);
        $this->actingAs($owner)->get(route('owner-dashboard.payouts'))->assertOk()
            ->assertSee('เหตุผล: เลขบัญชีผิด <b>แก้ก่อน</b>')->assertSee('฿5,000.00')->assertDontSee('฿4,850.00')->assertDontSee('฿150.00');
        $this->assertSame('processing', $this->request($owner, 5000)->status);
    }

    public function test_a_stale_copy_cannot_decide_again(): void
    {
        $payout = $this->request($this->owner());
        $stale = OwnerPayout::find($payout->id);
        $locks = [];
        DB::listen(function ($query) use (&$locks) {
            if (str_contains($query->sql, 'for update')) {
                $locks[] = $query->sql;
            }
        });

        app(RentalService::class)->markPayoutPaid($payout, $this->admin());
        $this->assertCount(1, $locks);
        $this->assertStringContainsString('ai_owner_payouts', $locks[0]);

        $this->assertSame('processing', $stale->status);
        $this->expectException(DomainException::class);
        app(RentalService::class)->cancelPayout($stale, $this->admin(), 'กดช้ากว่า');
    }

    public function test_only_admins_who_approve_withdrawals_get_in(): void
    {
        $payout = $this->request($owner = $this->owner());
        $urls = [['get', route('admin.owner-payouts.index')], ['post', route('admin.owner-payouts.paid', $payout)], ['post', route('admin.owner-payouts.cancel', $payout)]];

        foreach ($urls as [$method, $url]) {
            $this->{$method}($url, ['cancel_reason' => 'ลองเข้า'])->assertRedirect();
        }
        foreach ([$owner, $this->admin([])] as $visitor) {
            foreach ($urls as [$method, $url]) {
                $response = $this->actingAs($visitor)->{$method}($url, ['cancel_reason' => 'ลองเข้า']);
                $this->assertContains($response->getStatusCode(), [302, 403]);
                $response->assertDontSee('0123456789');
            }
        }
        $this->actingAs($plain = $this->admin([]))->get(route('admin.owner-payouts.index'))->assertForbidden();
        $this->assertSame(['processing', null], [$payout->fresh()->status, $payout->fresh()->reviewed_by]);

        // เมนูและรายการบนแดชบอร์ดซ่อนจากคนที่เข้าหน้านี้ไม่ได้
        $menuIds = fn (User $user) => array_column(app(MenuService::class)->getMenuForRole('admin', $user), 'id');
        $this->assertNotContains('owner-payouts', $menuIds($plain));
        $this->assertContains('owner-payouts', $menuIds($allowed = $this->admin()));
        $queue = app(AdminWorkQueueService::class);
        $this->assertNull($queue->previews($plain)['owner_payouts']);
        $this->assertSame([$payout->id], $queue->previews($allowed)['owner_payouts']->pluck('id')->all());
        $this->actingAs($allowed)->get(route('admin.owner-payouts.index'))->assertOk();
    }

    public function test_an_admin_cannot_pay_their_own_request(): void
    {
        $admin = $this->owner();
        $admin->forceFill(['role' => 'admin', 'permissions' => ['approve_withdrawals']])->save();
        $payout = $this->request($admin->fresh());

        $this->decide($admin->fresh(), $payout, 'paid')->assertSessionHas('error', 'เป็นคำขอของคุณเอง ต้องให้แอดมินคนอื่นโอน');
        $this->assertSame('processing', $payout->fresh()->status);
    }

    public function test_the_list_filters_by_status_and_shows_the_full_account(): void
    {
        $owner = $this->owner();
        $admin = $this->admin();
        $waiting = $this->request($owner, 1000, ['account_number' => '1112223334']);
        $paid = $this->request($owner, 200, ['account_number' => '5556667778', 'account_name' => 'สมชาย คนอื่น']);
        app(RentalService::class)->markPayoutPaid($paid, $admin);

        $this->actingAs($admin);
        // ไม่ระบุ หรือระบุค่าที่ไม่มี = คิวรอโอน
        foreach ([[], ['status' => 'xxx'], ['status' => ['paid']]] as $query) {
            $this->get(route('admin.owner-payouts.index', $query))->assertOk()
                ->assertSee('1112223334')->assertSee('฿970.00')->assertSee('ตรงกัน')->assertDontSee('5556667778');
        }
        $this->get(route('admin.owner-payouts.index', ['status' => 'paid']))->assertOk()
            ->assertSee('5556667778')->assertSee('฿194.00')->assertSee('ไม่ตรงกัน')->assertSee($admin->name)
            ->assertDontSee('1112223334')->assertDontSee(route('admin.owner-payouts.paid', $paid));
        $this->get(route('admin.owner-payouts.index', ['status' => 'all']))->assertOk()->assertSee('1112223334')->assertSee('5556667778');
        $this->get(route('admin.owner-payouts.index', ['status' => 'cancelled']))->assertOk()->assertSee('ไม่มีคำขอในสถานะนี้');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.owner-payouts.index', ['open' => $waiting->id]));
    }

    public function test_requests_follow_the_same_kyc_and_tax_rules_as_wallet_withdrawals(): void
    {
        $owner = $this->owner(5000, 'pending');
        $form = fn () => $this->actingAs($owner)->from(route('owner-dashboard.earnings'))->post(route('owner-dashboard.request-payout'), [
            'request_key' => (string) Str::uuid(), 'amount' => '333.33', 'payout_method' => 'promptpay',
            'account_number' => '0812345678', 'account_name' => 'สมหญิง ใจดี',
        ]);

        $form()->assertSessionHas('error', RentalService::KYC_REQUIRED_MESSAGE);
        $this->assertSame(0, OwnerPayout::count());
        foreach (['earnings', 'payouts'] as $page) {
            $this->get(route("owner-dashboard.$page"))->assertOk()
                ->assertSee(RentalService::KYC_REQUIRED_MESSAGE)->assertSee(route('user.kyc.index'))->assertDontSee('name="request_key"', false);
        }

        $owner->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($owner = $owner->fresh())->get(route('owner-dashboard.earnings'))->assertOk()
            ->assertDontSee(RentalService::KYC_REQUIRED_MESSAGE)->assertSee('name="request_key"', false);
        $form()->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 333.33 บาท หักภาษี 10.00 บาท ยอดโอน 323.33 บาท');
        $this->assertEquals(4666.67, $this->available($owner));

        // เปลี่ยนอัตราทีหลังไม่กระทบคำขอเดิม
        WalletSetting::set('tax_percentage', '10');
        Cache::flush();
        $payout = OwnerPayout::sole();
        $this->assertSame(['10.00', 323.33], [$payout->tax, $payout->net_amount]);
    }
}
