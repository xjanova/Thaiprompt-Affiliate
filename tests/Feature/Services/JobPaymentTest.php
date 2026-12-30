<?php

namespace Tests\Feature\Services;

use App\Models\EscrowPayment;
use App\Models\GpSplitPayout;
use App\Models\PlatformTransaction;
use App\Models\RiderFeeSplitPayout;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingDispute;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\GpSplitService;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\ProviderIncome;
use App\Services\ThaiAmphoeLocator;
use App\Services\WalletService;
use App\Services\ZoneMapService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlacesOrdersInZones;

/**
 * จ่ายค่างานผ่านแพลตฟอร์ม (2026-12-30): พักเงินไว้ → จ่ายคนรับงานหลังหัก GP 10% · GP แบ่งเหมือนร้านค้า
 *
 * งานมาตรฐาน: ค่างาน 1,000 → คนรับงานได้ 900 · GP 100 = แพลตฟอร์ม 20 / CEO 10 / คีย์แมน 20 / ผัง 20 ชั้น 50
 * ลูกค้าเริ่มที่ 5,000 จ่ายค่าธรรมเนียมเรียก 30 เสมอ
 */
class JobPaymentTest extends ServiceCallTestCase
{
    use PlacesOrdersInZones;

    private ServiceProvider $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worker = $this->provider();
    }

    private function jobs(): JobPayments
    {
        return app(JobPayments::class);
    }

    /** งานที่มีคนรับและตกลงราคากันแล้ว */
    private function agreedJob(float $price = 1000): ServiceBooking
    {
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);
        $this->bookings()->proposeAgreement($booking, 'provider', ['price' => $price]);
        $this->bookings()->respondAgreement($booking, 'customer', true);

        return $booking->fresh();
    }

    private function paidJob(float $price = 1000): ServiceBooking
    {
        $booking = $this->agreedJob($price);
        $this->jobs()->pay($booking, $price);

        return $booking->fresh();
    }

    private function finished(ServiceBooking $booking): ServiceBooking
    {
        $this->bookings()->startService($booking);
        $this->bookings()->completeService($booking);

        return $booking->fresh();
    }

    private function escrow(ServiceBooking $booking): EscrowPayment
    {
        return EscrowPayment::where('reference_id', $booking->id)->latest('id')->firstOrFail();
    }

    private function gpIncome(): float
    {
        return (float) PlatformTransaction::where('sub_type', 'service_job_gp')->sum('amount');
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (\DomainException $e) {
            $this->assertNotSame('', $e->getMessage());

            return;
        }
        $this->fail('ควรถูกปฏิเสธ');
    }

    // ── จ่ายและยืนยัน ──

    public function test_customer_pays_the_agreed_price_and_the_provider_gets_it_less_ten_percent(): void
    {
        $booking = $this->agreedJob();

        // สองทางเลือกวางคู่กัน พร้อมยอดที่คนรับงานจะได้
        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()
            ->assertSee('จ่ายกันเอง')->assertSee('จ่ายผ่านแพลตฟอร์ม')->assertSee('900 บาท');

        $this->post(route('user.bookings.payment', $booking), ['amount' => 1000])->assertSessionHas('success');
        $wallet = $this->buyer->wallet->fresh();
        $this->assertSame(3970.0, $wallet->availableAmount());
        $this->assertSame(1000.0, $wallet->heldAmount());
        $this->assertSame(0.0, $this->balance($this->worker->user), 'คนรับงานยังไม่ได้เงิน');
        $this->assertSame(0.0, $this->gpIncome());
        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee('ระบบพักเงินไว้');
        $this->actingAs($this->worker->user)->get(route('provider.bookings.show', $booking))->assertOk()->assertSee('ลูกค้าจ่ายแล้ว ระบบพักเงินไว้')->assertSee('900');

        // กดจ่ายซ้ำ และยืนยันก่อนเริ่มงาน = ไม่ได้
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 1000));
        $this->assertRefused(fn () => $this->jobs()->confirm($booking));

        $this->finished($booking);
        $this->assertTrue($this->escrow($booking)->release_due_at->isFuture());
        $this->actingAs($this->buyer)->post(route('user.bookings.payment.confirm', $booking))->assertSessionHas('success');
        $this->post(route('user.bookings.payment.confirm', $booking))->assertSessionHas('error');

        $this->assertSame(900.0, $this->balance($this->worker->user));
        $this->assertSame(3970.0, $this->balance());
        $this->assertSame(0.0, $this->buyer->wallet->fresh()->heldAmount());
        $this->assertSame(100.0, $this->gpIncome());
        $this->assertSame('released', $this->escrow($booking)->status);

        $paid = WalletTransaction::where('user_id', $this->buyer->id)->where('reference_type', 'service_job_payment')->sole();
        $this->assertSame(['จ่ายค่างาน', 'จ่ายแล้ว'], [$paid->type_label, $paid->status_label]);
        foreach ([$this->buyer, $this->worker->user] as $user) {
            $this->assertNotSame('merged', app(WalletService::class)->lifetimeTotals($user->wallet->fresh())['skip']);
        }
        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee('จ่ายค่างานแล้ว');
        $this->get(route('user.wallet.index'))->assertOk();
    }

    public function test_silence_pays_the_provider_a_day_after_the_job_is_done_and_only_once(): void
    {
        $booking = $this->finished($this->paidJob(155.55));

        $this->travel(23)->hours();
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->assertSame(0.0, $this->balance($this->worker->user));

        $this->travel(2)->hours();
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->artisan('escrow:release-due')->assertSuccessful();
        // GP ปัดลงเป็นสตางค์ เศษเป็นของคนรับงาน
        $this->assertSame(15.55, $this->gpIncome());
        $this->assertSame(140.0, $this->balance($this->worker->user));
        $this->assertSame('auto_release', $this->escrow($booking)->settled_reason);
    }

    public function test_money_that_already_left_the_hold_is_never_paid_a_second_time(): void
    {
        $booking = $this->finished($this->paidJob());
        $escrow = $this->escrow($booking);
        app(\App\Services\Wallet\WalletHoldService::class)->release($escrow->hold, 'คืนทางอื่น', 'service_job_refund');
        $this->travel(25)->hours();

        $this->artisan('escrow:release-due')->assertSuccessful();

        $this->assertSame(EscrowPayment::HELD, $escrow->fresh()->status);
        $this->assertSame(0, WalletTransaction::where('reference_type', 'service_job_income')->count());
        $this->assertSame(0.0, $this->gpIncome());
    }

    public function test_paying_directly_still_works_and_nothing_is_taken(): void
    {
        $booking = $this->finished($this->agreedJob());

        $this->assertSame(0, EscrowPayment::count());
        $this->assertSame(0.0, $this->balance($this->worker->user));
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame(0.0, $this->gpIncome());
        // จบงานแล้วไม่ชวนจ่ายผ่านแพลตฟอร์มซ้ำ
        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()->assertDontSee('เลือกจ่ายแบบไหนก็ได้');
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 1000));
    }

    public function test_paying_needs_an_agreed_price_enough_money_and_the_price_on_screen(): void
    {
        $booking = $this->placeCall();
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 1000));
        $this->bookings()->acceptBooking($booking);
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 1000));

        $this->bookings()->proposeAgreement($booking, 'provider', ['price' => 6000]);
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 6000));
        $this->bookings()->respondAgreement($booking, 'customer', true);
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 6000)); // มีแค่ 4,970
        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()->assertSee('ยังไม่พอ');

        $this->bookings()->proposeAgreement($booking, 'provider', ['price' => 700]);
        $this->bookings()->respondAgreement($booking, 'customer', true);
        $this->assertRefused(fn () => $this->jobs()->pay($booking, 6000)); // ราคาบนจอเก่ากว่า
        $this->assertSame(4970.0, $this->balance());

        // คนอื่นกดจ่าย/ยืนยันแทนไม่ได้
        $this->actingAs($this->makeUser('คนอื่น', 9000))->post(route('user.bookings.payment', $booking), ['amount' => 700])->assertForbidden();
    }

    public function test_price_is_frozen_while_the_money_is_held_until_the_provider_gives_it_back(): void
    {
        $booking = $this->paidJob();
        $this->assertRefused(fn () => $this->bookings()->proposeAgreement($booking, 'provider', ['price' => 1500]));
        // เลื่อนนัดยังได้
        $this->bookings()->proposeAgreement($booking, 'provider', ['scheduled_at' => now()->addDay()->toIso8601String(), 'price' => 1000]);
        $this->bookings()->respondAgreement($booking, 'customer', true);

        $this->actingAs($this->worker->user)->post(route('provider.bookings.payment.return', $booking))->assertSessionHas('success');
        $this->post(route('provider.bookings.payment.return', $booking))->assertSessionHas('error');
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame('refunded', $this->escrow($booking)->status);

        // ตกลงราคาใหม่แล้วจ่ายใหม่ได้
        $this->bookings()->proposeAgreement($booking, 'provider', ['price' => 1500]);
        $this->bookings()->respondAgreement($booking, 'customer', true);
        $this->jobs()->pay($booking->fresh(), 1500);
        $this->assertSame(3470.0, $this->balance());
    }

    // ── ยกเลิก ──

    public function test_cancelling_before_the_start_returns_the_whole_job_price(): void
    {
        $booking = $this->paidJob();
        $this->actingAs($this->buyer)->post(route('user.bookings.cancel', $booking), ['reason' => 'เปลี่ยนใจ'])->assertSessionHas('success');

        // ค่าธรรมเนียม 30 ไม่คืน ค่างานคืนเต็ม
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame(0.0, $this->buyer->wallet->fresh()->heldAmount());
        $this->assertSame(0.0, $this->balance($this->worker->user));
        $this->assertSame(0.0, $this->gpIncome());
        $this->assertSame(0.0, app(WalletService::class)->periodTotals($this->buyer->wallet->fresh(), now()->subDay())['expense'] - 30.0);
    }

    public function test_provider_dropping_out_returns_the_job_price_before_looking_for_someone_else(): void
    {
        $booking = $this->paidJob();
        $this->bookings()->withdrawBooking($booking, 'รถเสีย', $this->worker->id);

        $this->assertSame('refunded', $this->escrow($booking)->status);
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame(30.0, $this->buyer->wallet->fresh()->heldAmount(), 'เหลือล็อกแค่ค่าธรรมเนียมเรียก');
    }

    // ── มีปัญหา ──

    public function test_a_report_keeps_the_money_until_staff_decide_and_gp_is_taken_from_the_rest_only(): void
    {
        $booking = $this->finished($this->paidJob());
        $this->actingAs($this->buyer)->post(route('user.bookings.payment.report', $booking), ['type' => 'service_quality', 'description' => 'กุญแจยังเปิดไม่ได้'])
            ->assertSessionHas('success');
        $dispute = ServiceBookingDispute::sole();
        $this->travel(3)->days();
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->assertSame('disputed', $this->escrow($booking)->status);
        $this->assertRefused(fn () => $this->jobs()->confirm($booking));

        $admin = $this->makeUser('แอดมิน');
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin->fresh());
        $this->get(route('admin.anti-abuse.disputes.show', $dispute))->assertOk()->assertSee('ค่างานพักอยู่');
        $resolve = fn (array $data) => $this->post(route('admin.anti-abuse.disputes.resolve', $dispute), $data + ['resolution' => 'favor_reporter', 'resolution_notes' => 'งานเสร็จครึ่งเดียว']);
        // ลืมใส่ยอด หรือใส่เกินค่างาน = ยังไม่ตัดสิน
        $resolve([])->assertSessionHasErrors('refund_amount');
        $resolve(['refund_amount' => 1200])->assertSessionHasErrors('refund_amount');
        $this->assertTrue($dispute->fresh()->isOpen());

        $resolve(['refund_amount' => 400])->assertSessionHasNoErrors();
        $resolve(['refund_amount' => 400]);
        $this->assertSame(4370.0, $this->balance());
        $this->assertSame(540.0, $this->balance($this->worker->user)); // 600 หัก 10%
        $this->assertSame(60.0, $this->gpIncome());
        $this->get(route('admin.service-bookings.show', $booking))->assertOk()->assertSee('จ่ายค่างานผ่านแพลตฟอร์ม');
    }

    public function test_a_dismissed_report_on_an_unfinished_job_goes_back_to_waiting(): void
    {
        $booking = $this->paidJob();
        $this->bookings()->startService($booking);
        $dispute = $this->jobs()->report($booking->fresh(), 'other', 'ยังไม่เห็นเริ่มงาน');
        DB::transaction(fn () => $this->jobs()->applyDecision($dispute, 0));

        $this->assertSame('held', $this->escrow($booking)->status);
        $this->assertNull($this->escrow($booking)->release_due_at);
        $this->bookings()->completeService($booking->fresh());
        $this->assertNotNull($this->escrow($booking)->release_due_at);
    }

    // ── GP แบ่งเหมือนร้านค้า ──

    public function test_the_gp_is_shared_like_a_shop_order_and_the_call_fee_is_not(): void
    {
        $ceo = $this->makeUser('ซีอีโอ');
        $keyman = $this->makeUser('คีย์แมน');
        $this->claimZone($keyman, app(ThaiAmphoeLocator::class)->locate(self::LAT, self::LNG));
        $this->gpSettings($ceo, $keyman);

        $booking = $this->finished($this->paidJob());
        $this->jobs()->confirm($booking);
        $this->artisan('gp:split-rider-fees')->assertSuccessful(); // ตามเก็บซ้ำต้องไม่แบ่งซ้ำ

        $income = fn (User $user) => round((float) WalletTransaction::where('user_id', $user->id)->where('reference_type', GpSplitService::REF_RIDER_FEE)->sum('amount'), 2);
        $this->assertSame(10.0, $income($ceo));
        $this->assertSame(20.0, $income($keyman));
        $rows = RiderFeeSplitPayout::where('source_type', RiderFeeSplitPayout::SOURCE_SERVICE)->where('source_id', $this->escrow($booking)->id)->get();
        $this->assertEqualsWithDelta(100.0, $rows->sum(fn ($r) => (float) $r->amount), 0.001, 'แบ่งทั้งก้อน ไม่ใช่ครึ่งเดียวแบบค่าเที่ยว');
        $this->assertEqualsWithDelta(20.0, $rows->where('role', GpSplitPayout::ROLE_PLATFORM)->sum(fn ($r) => (float) $r->amount), 0.001);
        $this->assertSame($booking->booking_number, $rows->first()->order_number);
        $this->assertSame(1, DB::table('rider_fee_splits')->count(), 'ค่าธรรมเนียมเรียก 30 บาทไม่ถูกแบ่ง');
        $this->assertStringContainsString('งานบริการ', (string) WalletTransaction::where('user_id', $keyman->id)->value('description'));

        $admin = $this->makeUser('แอดมิน');
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin->fresh())->get(route('admin.pricing.gp-split.payouts', ['source' => 'service']))->assertOk()->assertSee($booking->booking_number);
    }

    private function gpSettings(User $ceo, User $keyman): void
    {
        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'],
            GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'],
            GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'],
            GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => [(string) $ceo->id, 'string'],
            GpSplitService::KEY_KEYMEN_USER_IDS => [json_encode([$keyman->id]), 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, '[]', 'json', 'zone_map');
    }

    // ── รายได้และแอป ──

    public function test_income_counts_each_job_once_and_shows_what_is_still_held(): void
    {
        $this->finished($this->agreedJob(300)); // จ่ายกันเอง
        $paid = $this->finished($this->paidJob());
        $summary = fn () => app(ProviderIncome::class)->summary($this->worker, 'today');
        $this->assertSame([300.0, 0.0, 1000.0, 300.0], [$summary()['direct'], $summary()['wallet'], $summary()['held'], $summary()['total']]);

        $this->jobs()->confirm($paid);
        $this->assertSame([300.0, 900.0, 0.0, 1200.0], [$summary()['direct'], $summary()['wallet'], $summary()['held'], $summary()['total']]);
        $this->actingAs($this->worker->user)->get(route('provider.earnings.index'))->assertOk()->assertSee('1,200');
        $this->get(route('provider.dashboard'))->assertOk();
        $this->assertStringContainsString('900.00', $this->get(route('provider.earnings.export'))->assertOk()->streamedContent());

        Sanctum::actingAs($this->worker->user);
        $this->getJson('/api/v1/provider/earnings')->assertOk()
            ->assertJsonPath('data.total', 900)->assertJsonPath('data.agreed_total', 300)->assertJsonPath('data.jobs', 2);
    }

    public function test_the_app_pays_confirms_reports_and_returns_with_the_same_rules(): void
    {
        $booking = $this->agreedJob();
        Sanctum::actingAs($this->buyer);
        $url = "/api/v1/bookings/{$booking->id}";
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.job.payment.state', 'none')
            ->assertJsonPath('data.job.payment.can_pay', true)
            ->assertJsonPath('data.job.payment.provider_amount', 900)
            ->assertJsonPath('data.job.payment.wallet_available', 4970);
        $this->postJson("{$url}/payment", ['amount' => 999])->assertStatus(422);
        $this->postJson("{$url}/payment", ['amount' => 1000])->assertOk()->assertJsonPath('data.job.payment.state', 'held');

        Sanctum::actingAs($this->worker->user);
        $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.job.payment.can_return', true)->assertJsonPath('data.job.payment.can_pay', false);
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/start-service")->assertOk();
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/complete")->assertOk()->assertJsonPath('data.job.payment.state', 'held');

        Sanctum::actingAs($this->buyer);
        $this->postJson("{$url}/payment/report", ['type' => 'other', 'description' => 'มีรอยขีดข่วนที่ประตู'])->assertOk()->assertJsonPath('data.job.payment.state', 'disputed');
        $this->postJson("{$url}/payment/confirm")->assertStatus(422);

        Sanctum::actingAs($this->worker->user);
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/payment/return")->assertOk()->assertJsonPath('data.job.payment.state', 'refunded');
        $this->assertSame(4970.0, $this->balance());
    }
}
