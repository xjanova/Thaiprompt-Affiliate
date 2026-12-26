<?php

namespace Tests\Feature\Admin;

use App\Models\KycVerification;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WithdrawalRequest;
use App\Services\AdminNotificationSettler;
use App\Services\FreshMarketOrderNotifier;
use App\Services\LineKycService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 🔔 ตัวเลขแจ้งเตือนของแอดมินต้องตรงกับงานที่ยังรอจริง (2026-12-25)
 *
 * แอดมินคนหนึ่งเคลียร์งานแล้ว → กระดิ่งของทุกคน + ป้ายเมนู + กล่องแจ้งเตือนในแอปลดทันที
 * แจ้งเตือนที่ไม่ใช่งาน หรืองานที่ยังไม่เสร็จ ต้องอยู่ครบ
 */
class AdminCounterAccuracyTest extends TestCase
{
    use RefreshDatabase;

    private User $first;

    private User $second;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->first = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->second = User::factory()->create(['role' => 'admin']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมชาย ใจดี']);
    }

    private function bell(User $admin): array
    {
        return $this->actingAs($admin)->getJson(route('admin.notifications.unread'))->assertOk()->json();
    }

    private function kyc(): KycVerification
    {
        return KycVerification::create(['user_id' => $this->member->id, 'status' => 'pending', 'submitted_at' => now()]);
    }

    public function test_clearing_a_kyc_drops_the_numbers_for_every_admin_at_once(): void
    {
        $kyc = $this->kyc();

        foreach ([$this->first, $this->second] as $admin) {
            $bell = $this->bell($admin);
            $this->assertSame([1, 1], [$bell['unread_count'], $bell['work_counts']['kyc']]);
        }

        $this->actingAs($this->first)->post(route('admin.kyc.approve', $kyc))->assertSessionHas('success');

        // ไม่เลื่อนเวลา: ป้ายเมนูต้องลดทันที ไม่รอแคชหมดอายุ · คนที่ไม่ได้กดอนุมัติเองก็ต้องลด
        foreach ([$this->second, $this->first] as $admin) {
            $bell = $this->bell($admin);
            $this->assertSame([0, 0, []], [$bell['unread_count'], $bell['work_counts']['kyc'], $bell['notifications']]);
        }

        // ไม่ลบ — ยังเปิดดูย้อนหลังได้
        $this->assertSame(2, Notification::where('type', 'kyc')->where('notifiable_id', $kyc->id)->whereIn('user_id', [$this->first->id, $this->second->id])->read()->count());
    }

    public function test_withdrawal_alerts_follow_the_request_but_the_admins_own_results_stay(): void
    {
        $wallet = DB::table('wallets')->insertGetId(['user_id' => $this->member->id, 'wallet_address' => 'W-TEST-1', 'created_at' => now(), 'updated_at' => now()]);
        $request = WithdrawalRequest::forceCreate(['user_id' => $this->member->id, 'wallet_id' => $wallet, 'request_id' => 'WD-1', 'amount' => 500, 'net_amount' => 485, 'status' => 'pending']);
        $notify = app(NotificationService::class);
        $notify->notifyAdminNewWithdrawal($request);
        // แอดมินถอนเงินของตัวเอง: ผลใช้ type เดียวกัน ลิงก์ไปหน้าสมาชิก
        $notify->notifyWithdrawalApproved($this->first, $request);

        $this->assertSame(2, $this->bell($this->first)['unread_count']);

        // เปลี่ยนด้วย query ตรงๆ (event ของ model ไม่ยิง) ก็ต้องลด
        DB::table('withdrawal_requests')->where('id', $request->id)->update(['status' => 'approved']);
        $notify->notifyAdminPayoutProblem($request, 'โอนไม่สำเร็จ');

        $left = $this->bell($this->first);
        $this->assertSame(2, $left['unread_count']);
        $this->assertEqualsCanonicalizing(['โอนเงินถอนผ่าน SCB ต้องตรวจ', $notify->notifyWithdrawalApproved($this->second, $request)->title], array_column($left['notifications'], 'title'));

        DB::table('withdrawal_requests')->where('id', $request->id)->update(['status' => 'completed']);
        $this->assertSame(1, $this->bell($this->first)['unread_count']);
    }

    public function test_ticket_alert_clears_after_a_staff_answer_and_returns_with_the_next_question(): void
    {
        $category = TicketCategory::create(['name' => 'ทั่วไป', 'icon' => 'fa', 'color' => '#000000', 'sort_order' => 1, 'is_active' => true]);
        $ticket = Ticket::create(['user_id' => $this->member->id, 'category_id' => $category->id, 'subject' => 'ถอนเงินไม่ได้', 'description' => 'ช่วยดูหน่อย', 'priority' => 'medium', 'status' => 'open']);
        $queue = fn () => [$this->bell($this->second)['work_counts']['tickets'], Ticket::awaitingStaff()->count(), Ticket::awaitingCustomer()->count(), $ticket->fresh()->isAwaitingStaff()];
        $this->assertSame(1, $this->bell($this->second)['unread_count']);
        $this->assertSame([1, 1, 0, true], $queue());

        // บันทึกภายใน = ลูกค้ายังไม่ได้คำตอบ
        $this->travel(1)->minutes();
        $this->actingAs($this->first)->post(route('admin.tickets.reply', $ticket), ['message' => 'รอเช็กกับบัญชี', 'is_internal_note' => 1])->assertSessionHas('success');
        $this->assertSame(1, $this->bell($this->second)['unread_count']);
        $this->assertSame([1, 1, 0, true], $queue());

        // ตอบแล้วแต่ยังไม่ปิดตั๋ว: กระดิ่ง ป้ายเมนู และรายการต้องลดพร้อมกัน
        $this->travel(1)->minutes();
        $this->actingAs($this->first)->post(route('admin.tickets.reply', $ticket), ['message' => 'แก้ให้แล้วค่ะ'])->assertSessionHas('success');
        $this->assertSame(0, $this->bell($this->second)['unread_count']);
        $this->assertSame([0, 0, 1, false], $queue());
        $this->assertSame('open', $ticket->fresh()->status);
        $this->get(route('admin.tickets.index', ['status' => 'awaiting_staff']))->assertOk()->assertDontSee('ถอนเงินไม่ได้');

        $this->travel(1)->minutes();
        $ticket->refresh()->replies()->create(['user_id' => $this->member->id, 'message' => 'ยังไม่ได้เลย']);
        $assignee = $ticket->fresh()->assigned_to ? User::find($ticket->fresh()->assigned_to) : $this->second;
        $this->assertSame(1, $this->bell($assignee)['unread_count']);
        $this->travel(1)->minutes();
        $this->assertSame([1, 1, 0, true], $queue());
        $this->get(route('admin.tickets.index', ['status' => 'awaiting_staff']))->assertOk()->assertSee('ถอนเงินไม่ได้');

        $ticket->fresh()->update(['status' => 'closed']);
        $this->assertSame(0, $this->bell($assignee)['unread_count']);
        $this->assertSame([0, 0, false], [Ticket::awaitingStaff()->count(), Ticket::awaitingCustomer()->count(), $ticket->fresh()->isAwaitingStaff()]);

        // แอดมินตั้งเป็น "รอลูกค้า" เองโดยไม่ได้พิมพ์ตอบ = ไม่ใช่งานค้างของทีม
        $asked = Ticket::create(['user_id' => $this->member->id, 'category_id' => $category->id, 'subject' => 'ขอเอกสาร', 'description' => '-', 'priority' => 'low', 'status' => 'waiting_customer']);
        $this->assertSame([0, 1, false], [Ticket::awaitingStaff()->count(), Ticket::awaitingCustomer()->count(), $asked->isAwaitingStaff()]);
    }

    /**
     * ตาราง · แถวงานที่ยังรอ · ค่าที่ทำให้จบ · แจ้งเตือน (REF = เลขงาน)
     *
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>, 3: array<string, mixed>}>
     */
    public static function jobs(): array
    {
        $job = ['job_number' => 'J1', 'title' => 'ส่งของ', 'pickup_address' => 'ก', 'pickup_latitude' => 13, 'pickup_longitude' => 100, 'delivery_address' => 'ข', 'delivery_latitude' => 13, 'delivery_longitude' => 100];
        $rider = ['user_id' => 1, 'full_name' => 'ไรเดอร์', 'phone' => '0800000000'];
        $order = ['order_number' => 'F1', 'buyer_id' => 1, 'seller_id' => 1, 'unit_price' => 50, 'total_amount' => 50];
        $later = '2030-01-01 00:00:00';

        return [
            'คำขอเปิดร้าน' => ['vendor_stores', ['user_id' => 1, 'store_name' => 'ร้าน', 'store_slug' => 'ran', 'status' => 'pending'], ['status' => 'active'],
                ['type' => 'seller_application', 'data' => ['store_id' => 'REF', 'auto_approved' => false], 'action_url' => '/admin/seller-applications']],
            'ย้ายทีมจ่ายเงินแล้ว' => ['mlm_team_transfer_requests', ['mlm_member_id' => 1, 'user_id' => 1, 'old_unilevel_sponsor_id' => 1, 'new_unilevel_sponsor_id' => 1, 'status' => 'paid'], ['status' => 'completed'],
                ['type' => 'team_transfer', 'data' => ['request_id' => 'REF'], 'action_url' => '/admin/team-transfer/1/edit']],
            'เลื่อนตำแหน่ง (ข้อมูลซ้อน JSON)' => ['rank_promotions', ['user_id' => 1, 'to_rank_id' => 1, 'status' => 'pending'], ['status' => 'approved'],
                ['type' => 'rank_approval_needed', 'data' => '{"promotion_id":REF}']],
            'ร้านปฏิเสธออเดอร์' => ['shop_order_cases', ['source_type' => 'shop_order', 'source_id' => 1, 'order_no' => 'O1', 'kind' => 'declined', 'status' => 'open'], ['status' => 'warned'],
                ['type' => 'shop_order_case', 'data' => ['case_id' => 'REF'], 'action_url' => '/admin/shop-order-cases/1']],
            'ร้านปฏิเสธออเดอร์ แจ้งรวม' => ['shop_order_cases', ['source_type' => 'shop_order', 'source_id' => 1, 'order_no' => 'O1', 'kind' => 'declined', 'status' => 'open', 'admin_notified_at' => '2020-01-01 00:00:00'], ['status' => 'warned'],
                ['type' => 'shop_order_case', 'data' => ['count' => 3], 'action_url' => '/admin/shop-order-cases']],
            'รายงานพฤติกรรม' => ['party_reports', ['reporter_user_id' => 1, 'reporter_role' => 'buyer', 'target_user_id' => 2, 'target_role' => 'rider', 'category' => 'rude', 'source_type' => 'x', 'source_id' => 1, 'status' => 'open'], ['status' => 'dismissed'],
                ['type' => 'party_report', 'data' => ['report_id' => 'REF'], 'action_url' => '/admin/moderation/reports/1']],
            'ร้องเรียนการส่งมอบ' => ['delivery_handovers', ['rider_job_id' => 77, 'secret' => 's', 'status' => 'disputed'], ['status' => 'released'],
                ['type' => 'handover_disputed', 'data' => ['job_id' => 77], 'action_url' => '/admin/rider-jobs/77']],
            'ถอน TPIX' => ['crypto_transactions', ['user_id' => 1, 'crypto_wallet_id' => 1, 'crypto_currency_id' => 1, 'transaction_id' => 'T1', 'network' => 'tpix', 'type' => 'withdrawal', 'amount' => 5, 'status' => 'pending'], ['status' => 'cancelled'],
                ['type' => 'withdrawal', 'data' => ['crypto_transaction_id' => 'REF'], 'action_url' => '/admin/tpix/withdrawals']],
            'ใบสมัครไรเดอร์' => ['riders', $rider + ['status' => 'pending'], ['status' => 'approved'],
                ['type' => 'rider_admin', 'data' => ['rider_id' => 'REF', 'event' => 'rider_application']]],
            'ไรเดอร์เปลี่ยนเอกสาร' => ['riders', $rider + ['status' => 'approved', 'documents_changed_at' => '2020-01-01 00:00:00'], ['documents_changed_at' => null],
                ['type' => 'rider_admin', 'data' => ['rider_id' => 'REF', 'event' => 'rider_document_changed']]],
            'ไม่มีไรเดอร์รับงาน' => ['rider_jobs', $job + ['status' => 'pending'], ['status' => 'accepted', 'accepted_at' => $later],
                ['type' => 'rider_admin', 'data' => ['job_id' => 'REF']]],
            'ค้างนำส่ง COD' => ['rider_jobs', $job + ['status' => 'completed', 'completed_at' => $later], ['cod_settled_at' => $later],
                ['type' => 'rider_admin', 'data' => ['job_id' => 'REF', 'shortfall' => 20]]],
            'ตลาดไทยพร้อมส่งไม่สำเร็จ' => ['fresh_market_orders', $order + ['order_status' => 'delivery_failed'], ['order_status' => 'ready'],
                ['type' => FreshMarketOrderNotifier::TYPE, 'data' => ['order_id' => 'REF', 'role' => 'admin', 'status' => 'delivery_failed']]],
        ];
    }

    #[DataProvider('jobs')]
    public function test_each_kind_of_job_stays_until_it_is_done(string $table, array $row, array $done, array $note): void
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table($table)->insertGetId($row + ['created_at' => now(), 'updated_at' => now()]);
        $data = is_string($note['data'])
            ? str_replace('REF', (string) $id, $note['data'])
            : array_map(fn ($v) => $v === 'REF' ? $id : $v, $note['data']);
        Notification::create(['user_id' => $this->second->id, 'title' => 'งาน', 'message' => '-', 'data' => $data] + $note);

        $this->assertSame(1, $this->bell($this->second)['unread_count'], 'งานยังไม่เสร็จ ต้องยังแจ้งอยู่');

        DB::table($table)->where('id', $id)->update($done);
        $this->assertSame(0, $this->bell($this->second)['unread_count'], 'งานเสร็จแล้ว ต้องหายจากตัวเลข');
    }

    public function test_notices_without_a_job_to_finish_are_left_for_the_admin_to_read(): void
    {
        Schema::disableForeignKeyConstraints();
        $failedJob = DB::table('rider_jobs')->insertGetId(['job_number' => 'J9', 'title' => 'ส่งของ', 'pickup_address' => 'ก', 'pickup_latitude' => 13, 'pickup_longitude' => 100, 'delivery_address' => 'ข', 'delivery_latitude' => 13, 'delivery_longitude' => 100,
            'status' => 'failed', 'failed_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);

        foreach ([
            ['type' => 'seller_application', 'data' => ['store_id' => 999, 'auto_approved' => true], 'action_url' => '/admin/seller-applications'],
            ['type' => 'order_payment_review', 'data' => ['order_id' => 999]],
            // งานล้มก่อนแจ้ง: ยังต้องประสานคืนของ ระบบไม่รู้ว่าคืนแล้วหรือยัง
            ['type' => 'rider_admin', 'data' => ['job_id' => $failedJob, 'rider_id' => null]],
            ['type' => 'rider_admin', 'data' => ['job_id' => 999, 'event' => 'no_rider_auto_cancelled']],
            ['type' => FreshMarketOrderNotifier::TYPE, 'data' => ['order_id' => 999, 'role' => 'admin', 'status' => 'cancelled']],
            ['type' => FreshMarketOrderNotifier::TYPE, 'data' => ['order_id' => 999, 'role' => 'buyer', 'status' => 'delivered']],
            ['type' => 'system', 'data' => []],
        ] as $note) {
            Notification::create(['user_id' => $this->second->id, 'title' => 'แจ้งให้ทราบ', 'message' => '-'] + $note);
        }

        $this->assertSame(7, $this->bell($this->second)['unread_count']);
    }

    public function test_members_are_untouched_and_cost_no_extra_query(): void
    {
        $kyc = $this->kyc();
        app(NotificationService::class)->notifyKycRejected($this->member, $kyc, 'รูปไม่ชัด');
        $kyc->updateQuietly(['status' => 'rejected']);

        $member = $this->member->fresh('roleModel');
        DB::enableQueryLog();
        $this->assertSame(0, app(AdminNotificationSettler::class)->settle($member));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        $this->actingAs($this->member)->getJson(route('user.notifications.unread'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonMissingPath('work_counts');
    }

    public function test_menu_and_dashboard_numbers_can_be_refreshed_in_place(): void
    {
        $kyc = $this->kyc();

        $html = $this->actingAs($this->first)->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="tp-count"[^>]*data-work-count="kyc">1</', $html);
        $this->assertMatchesRegularExpression('/class="tp-count"[^>]*data-work-count="tickets" hidden>0</', $html);
        $this->assertStringContainsString('data-work-count="*">1<', $html);

        $this->actingAs($this->first)->post(route('admin.kyc.reject', $kyc), ['rejection_reason' => 'รูปไม่ชัด', 'reason' => 'รูปไม่ชัด']);
        $this->assertSame('rejected', $kyc->fresh()->status);

        $html = $this->actingAs($this->first)->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="tp-count"[^>]*data-work-count="kyc" hidden>0</', $html);
        $this->assertStringNotContainsString('data-work-count="*"', $html);
    }

    public function test_the_copy_in_the_mobile_app_clears_too(): void
    {
        $kyc = $this->kyc();
        $source = Notification::where('user_id', $this->second->id)->where('type', 'kyc')->firstOrFail();
        foreach ([[$source->id, 'kyc'], [$source->id + 5000, 'shop_order']] as [$sourceId, $type]) {
            UserNotification::create(['user_id' => $this->second->id, 'title' => 'แจ้งเตือน', 'body' => '-', 'data' => ['source_notification_id' => $sourceId, 'source_type' => $type]]);
        }

        Sanctum::actingAs($this->second);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unreadCount', 2);

        $kyc->updateQuietly(['status' => 'approved']);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unreadCount', 1);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unreadCount', 1);
    }

    public function test_kyc_sent_from_line_tells_admins_once_per_request(): void
    {
        $kyc = $this->kyc();
        $kyc->updateQuietly(['method' => KycVerification::METHOD_MANUAL]);

        $selfie = new ReflectionMethod(LineKycService::class, 'processSelfieImage');
        $send = fn () => $selfie->invoke(app(LineKycService::class), $this->member, 'kyc/selfie.jpg', 'U-test');

        $this->assertTrue($send()['success']);
        $this->assertSame(1, Notification::where('user_id', $this->second->id)->where('type', 'kyc')->count());

        // ถูกปฏิเสธแล้วส่งใหม่ = งานใหม่ ต้องแจ้งอีกครั้ง
        $kyc->fresh()->updateQuietly(['status' => 'rejected']);
        $this->assertSame(0, $this->bell($this->second)['unread_count']);
        $send();
        $this->assertSame(1, $this->bell($this->second)['unread_count']);
    }
}
