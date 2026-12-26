<?php

namespace Tests\Feature\ShopApp;

use App\Models\EarningsLedger;
use App\Models\OrderItem;
use App\Models\OrderMessage;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorAnalytics;
use App\Models\VendorStore;
use App\Models\VendorStoreVisit;
use App\Models\WalletDebt;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\DebtCollectionService;
use App\Services\OrderDistributionService;
use App\Services\RefundService;
use App\Services\SellerPayoutService;
use App\Services\Shop\ShopPresenter;
use App\Services\VendorAnalyticsService;
use App\Support\Seller\SellerUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 💰 ตัวเลขเงินบนหน้าเว็บผู้ขาย (2026-12-23) — ต้องใช้ MySQL
 *
 * ถอนเงินเห็นค่าธรรมเนียม/ภาษี/ยอดโอนจริงจากเซิร์ฟเวอร์ + 2FA + กันบอต (withdraw-5, withdraw-9, seller-14)
 * ยอดที่ร้านได้รับตรงกับที่เข้ากระเป๋าจริง (reports-4) · รายงานขาย/รายได้/คืนเงิน (reports-5..12)
 */
class SellerWebMoneyTest extends HandoverTestCase
{
    use RefreshDatabase;

    // =====================================================
    // ถอนเงิน
    // =====================================================

    public function test_withdraw_preview_uses_the_same_numbers_as_the_real_withdrawal_rules(): void
    {
        $seller = $this->webSeller(1000);
        $this->withdrawRules();
        $this->bankAccount($seller);

        $this->actingAs($seller)->getJson(route('seller.wallet.withdraw.preview', ['amount' => '500']))
            ->assertOk()
            ->assertJsonPath('data.fee', 0)
            ->assertJsonPath('data.tax', 15)
            ->assertJsonPath('data.net_amount', 485)
            ->assertJsonPath('data.can_submit', true);

        // เงินจากยอดขายร้าน e-commerce เข้ามาอีก 1,000 → ครึ่งหนึ่งของยอดถอนไม่ถูกหักภาษี
        app(\App\Services\WalletService::class)->deposit($seller->shopWallet->fresh(), 1000, 'รายได้จากการขาย', 'EarningsLedger', 1);
        $this->actingAs($seller->fresh())->getJson(route('seller.wallet.withdraw.preview', ['amount' => '500']))
            ->assertOk()
            ->assertJsonPath('data.tax', 7.5)
            ->assertJsonPath('data.net_amount', 492.5)
            ->assertJsonPath('data.tax_breakdown.1.source', 'shop')
            ->assertJsonPath('data.tax_breakdown.1.tax', 0);
        $this->assertSame(2000.0, (float) $seller->shopWallet->fresh()->balance);

        // เกินยอดในกระเป๋า / ต่ำกว่าขั้นต่ำ / กรอกผิด
        $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => '2000.01']))
            ->assertOk()->assertJsonPath('data.can_submit', false)->assertJsonPath('data.errors.0', 'ยอดเงินในกระเป๋าไม่เพียงพอ');
        $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => '50']))
            ->assertOk()->assertJsonPath('data.can_submit', false);
        foreach (['abc', '', '-5', '10.999'] as $bad) {
            $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => $bad]))->assertStatus(422)->assertJsonPath('success', false);
        }

        $this->withoutVite()->get(route('seller.wallet.withdraw'))
            ->assertOk()
            ->assertSee('sellerWithdraw', false)
            ->assertDontSee('1-3 วันทำการ');
    }

    public function test_withdraw_page_and_preview_tell_about_a_blocking_debt_first(): void
    {
        $seller = $this->webSeller(2000);
        $this->withdrawRules();
        $this->bankAccount($seller);
        $this->withoutVite()->actingAs($seller)->get(route('seller.wallet.withdraw'))->assertOk()->assertDontSee('มียอดค้างชำระ');

        $debt = WalletDebt::createDebt((int) $seller->id, 300, 'Refund', 1, 'คืนเงินลูกค้า');
        $message = DebtCollectionService::withdrawalBlockedMessage((int) $seller->id);

        $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => '1000']))
            ->assertOk()
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.errors.0', $message);
        $this->get(route('seller.wallet.withdraw'))->assertOk()
            ->assertSee('มียอดค้างชำระ ยังถอนเงินไม่ได้')->assertSee($message)->assertSee(route('user.wallet.debts'))
            ->assertSee(':disabled="true || loading || busy"', false);

        // หักครบแล้ว → ถอนได้ตามปกติ
        $debt->deduct(300);
        $this->getJson(route('seller.wallet.withdraw.preview', ['amount' => '1000']))->assertOk()->assertJsonPath('data.can_submit', true)->assertJsonPath('data.errors', []);
    }

    public function test_withdraw_route_has_the_same_guards_as_the_member_route_and_never_keeps_the_pin(): void
    {
        $guards = fn (string $name) => collect(app('router')->getRoutes()->getByName($name)->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && (str_starts_with($m, 'turnstile:') || str_starts_with($m, 'two-factor:')))->sort()->values()->all();
        $this->assertSame($guards('user.wallet.withdraw.submit'), $guards('seller.wallet.withdraw.submit'));
        $this->assertCount(2, $guards('seller.wallet.withdraw.submit'));

        $seller = $this->webSeller(1000);
        $this->withdrawRules();
        $this->bankAccount($seller);

        config(['turnstile.enabled' => true, 'turnstile.site_key' => 'site', 'turnstile.secret_key' => 'secret', 'turnstile.points.withdrawal_request' => true]);
        $this->withoutVite()->actingAs($seller)->get(route('seller.wallet.withdraw'))->assertOk()->assertSee('cf-turnstile', false);
        $this->from(route('seller.wallet.withdraw'))
            ->post(route('seller.wallet.withdraw.submit'), ['amount' => '200', 'pin' => '135790'])
            ->assertRedirect(route('seller.wallet.withdraw'));
        $this->assertSame(0, WithdrawalRequest::count(), 'ไม่ผ่านกันบอต = ไม่สร้างรายการถอน');
        $this->assertPinNotInSession('135790');

        config(['turnstile.enabled' => false]);
        $this->from(route('seller.wallet.withdraw'))
            ->post(route('seller.wallet.withdraw.submit'), ['amount' => '50', 'pin' => '135790'])
            ->assertRedirect();
        $this->assertPinNotInSession('135790');
        $this->assertSame('50', session()->getOldInput('amount'), 'ช่องอื่นยังจำไว้ให้');

        // ยืนยัน PIN ก็ต้องไม่ติดไปกับ session ในทุกฟอร์มของโปรเจกต์
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_t/pin', fn (\Illuminate\Http\Request $r) => $r->validate(['x' => 'required']));
        $this->from('/')->post('/_t/pin', ['pin' => '135790', 'pin_confirmation' => '135790', 'name' => 'ok']);
        $this->assertPinNotInSession('135790');
        $this->assertSame('ok', session()->getOldInput('name'));
    }

    public function test_withdraw_history_shows_fee_tax_net_and_approved_counts_as_pending(): void
    {
        $seller = $this->webSeller(0);
        $wallet = $this->setShopBalance($seller, 0);
        foreach (['pending' => 200, 'approved' => 500] as $status => $amount) {
            WithdrawalRequest::forceCreate([
                'user_id' => $seller->id, 'wallet_id' => $wallet->id, 'amount' => $amount, 'fee' => 15, 'tax' => 6, 'net_amount' => $amount - 21,
                'status' => $status, 'request_id' => 'WD-'.$status.$seller->id, 'currency' => 'THB', 'payment_type' => 'bank_transfer', 'payment_details' => [],
            ]);
        }

        $this->withoutVite()->actingAs($seller)->get(route('seller.wallet.withdrawals'))
            ->assertOk()->assertSee('479.00')->assertSee('179.00')->assertSee('ค่าธรรมเนียม');
        $this->get(route('seller.wallet.index'))->assertOk()->assertViewHas('pendingWithdrawals', fn ($v) => (float) $v === 700.0);
    }

    // =====================================================
    // ยอดที่ร้านได้รับจากออเดอร์
    // =====================================================

    public function test_order_pages_show_what_the_shop_really_receives(): void
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder(bonus: 12, subsidy: 5);
        $this->approve($seller);
        $payout = app(OrderDistributionService::class)->sellerPayoutFor($order, $seller->id);
        $this->assertFalse($payout['final']);
        $net = number_format($payout['net_payout'], 2);
        $this->assertLessThan(90.0, $payout['net_payout'], 'โบนัสไรเดอร์และค่าส่งที่ร้านออกต้องถูกหักด้วย');

        $this->withoutVite()->actingAs($seller)->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertSee('ร้านจะได้รับ (ประมาณการ)')->assertSee('฿'.$net)
            ->assertSee('โบนัสที่ร้านเติมให้ไรเดอร์')->assertSee('−฿12.00')
            ->assertSee('ค่าส่งที่ร้านออกแทนลูกค้า')
            ->assertSee('เงินเข้ากระเป๋าทันทีเมื่อส่งมอบสินค้าให้ลูกค้าแล้ว')
            ->assertDontSee('รายได้สุทธิของร้าน');
        $this->get(route('seller.orders.index'))->assertOk()->assertSee('฿'.$net);
        $this->get(route('seller.orders.pending-shipping'))->assertOk()->assertSee('฿'.$net);

        // ส่งมอบแล้ว = แบ่งเงินจริง ตัวเลขต้องเป็นยอดที่เข้ากระเป๋า
        $rider = $this->makeRider();
        $this->completeByScans($buyer, $order, $rider, $this->makeHandoverJob($order, $rider));
        $this->app['auth']->forgetGuards();
        $this->actingAs($seller);
        $ledger = EarningsLedger::where('source_id', $order->id)->where('user_id', $seller->id)->firstOrFail();
        $final = app(OrderDistributionService::class)->sellerPayoutFor($order->fresh(), $seller->id);
        $this->assertTrue($final['final']);
        $this->assertSame(round((float) $ledger->net_amount, 2), $final['net_payout']);
        $this->assertSame($final['net_payout'], $this->shopBalance($seller), 'ตัวเลขบนหน้าเว็บ = เงินที่เข้ากระเป๋าจริง');
        $this->get(route('seller.orders.show', $order))->assertOk()->assertSee('ร้านได้รับจริง')->assertSee('฿'.number_format($final['net_payout'], 2));

        // หน้ารายได้: ทุกยอดหักรวมกันแล้วลงตัวกับที่ได้สุทธิ
        $deduct = SellerUi::earningDeductions($ledger);
        $this->assertSame(17.0, $deduct['other']);
        $this->assertStringContainsString('โบนัสไรเดอร์', $deduct['other_label']);
        $this->assertSame(round((float) $ledger->gross_amount - (float) $ledger->net_amount, 2), $deduct['total']);
        $this->get(route('seller.commissions'))->assertOk()->assertSee('17.00')->assertSee('โบนัสไรเดอร์');
        $this->get(route('seller.wallet.index'))->assertOk()->assertSee(number_format($deduct['total'], 2));

        // ร้านอื่นเปิดออเดอร์นี้ไม่ได้
        $this->actingAs($this->webSeller(0))->get(route('seller.orders.show', $order))->assertStatus(404);
    }

    public function test_cancelled_order_never_promises_income(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $this->approve($seller);
        $order->forceFill(['status' => 'cancelled', 'payment_status' => 'refunded'])->save();

        $this->withoutVite()->actingAs($seller)->get(route('seller.orders.show', $order))
            ->assertOk()->assertSee('ร้านไม่ได้รับเงินจากออเดอร์นี้')->assertDontSee('ร้านจะได้รับ');
        $this->get(route('seller.orders.index'))->assertOk();
    }

    public function test_paid_orders_not_handed_over_yet_are_shown_as_awaiting_handover(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $this->approve($seller);
        $expected = app(OrderDistributionService::class)->sellerPayoutFor($order, $seller->id)['net_payout'];

        $summary = app(SellerPayoutService::class)->summaryForSeller($seller->id);
        $this->assertSame($expected, round((float) $summary['awaiting_handover_amount'], 2));
        $this->assertSame(1, $summary['awaiting_handover_count']);

        $this->withoutVite()->actingAs($seller)->get(route('seller.wallet.index'))->assertOk()->assertSee('รอส่งมอบ')->assertSee(number_format($expected, 2));
        $this->get(route('seller.commissions'))->assertOk()->assertSee('รอส่งมอบ');

        // ร้านอื่นไม่เห็นเงินก้อนนี้
        $this->assertSame(0, app(SellerPayoutService::class)->summaryForSeller($this->webSeller(0)->id)['awaiting_handover_count']);
    }

    // =====================================================
    // คืนเงิน
    // =====================================================

    public function test_buyer_sees_how_much_was_refunded_and_what_was_kept_for_the_rider(): void
    {
        [$order, $buyer] = $this->makeDeferredShopOrder();
        $this->assertSame(['refunded_amount' => null, 'withheld_rider_fee' => 0.0], ShopPresenter::refundSummary($order));

        // ส่งสำเร็จไปแล้ว 1 งาน (ค่าวิ่ง 40) → คืนแค่ค่าสินค้า
        $this->makeHandoverJob($order, $this->makeRider(), 'completed', ['completed_at' => now()]);
        app(RefundService::class)->processFullRefund($order->fresh(), null, 'ทดสอบคืนเงิน');
        $order = $order->fresh();

        $this->assertSame(['refunded_amount' => 100.0, 'withheld_rider_fee' => 40.0], ShopPresenter::refundSummary($order));
        $this->assertSame(100.0, $this->walletBalance($buyer));
        $this->withoutVite()->actingAs($buyer)->get(route('orders.show', $order))
            ->assertOk()->assertSee('100.00')->assertSee('หักค่าวิ่งไรเดอร์');

        $payload = ShopPresenter::order($order->load('items.product'));
        $this->assertSame(100.0, $payload['refunded_amount']);
        $this->assertSame(40.0, $payload['withheld_rider_fee']);
    }

    // =====================================================
    // รายงาน
    // =====================================================

    public function test_sales_report_totals_cover_every_page(): void
    {
        $seller = $this->webSeller(0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 10);
        foreach (range(1, 22) as $i) {
            $this->makePaidOrder($buyer, [[$product, 1]]);
        }

        $this->withoutVite()->actingAs($seller)->get(route('seller.reports.sales'))
            ->assertOk()
            ->assertViewHas('salesTotals', fn ($t) => (int) $t['line_count'] === 22 && round((float) $t['earning_total'], 2) === 220.0)
            ->assertSee('220.00')
            ->assertSee('รอดำเนินการ');
    }

    public function test_analytics_counts_orders_not_lines_and_refreshes_today(): void
    {
        $seller = $this->webSeller(0);
        $store = VendorStore::currentFor($seller);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $a = $this->makeProduct($seller, 100);
        $b = $this->makeProduct($seller, 50);
        $this->makePaidOrder($buyer, [[$a, 1], [$b, 1]]);
        // เวลาเดียวกันทุกแถว — เรียก now() ในลูปแล้ววินาทีขยับ ระยะเวลาเข้าชมจะเพี้ยนเป็น 61 วินาที
        $visitBase = now();
        foreach (['s1', 's1', 's2'] as $i => $session) {
            VendorStoreVisit::forceCreate(['store_id' => $store->id, 'session_id' => $session, 'visitor_id' => $session, 'visited_at' => $visitBase->copy()->subSeconds(90 - $i * 60), 'page_url' => '/', 'ip_address' => '127.0.0.1']);
        }

        $service = app(VendorAnalyticsService::class);
        $stats = $service->getRealTimeStats($store);
        $this->assertSame(1, (int) $stats['orders_today'], '2 รายการสินค้าในออเดอร์เดียว = 1 ออเดอร์');
        $row = VendorAnalytics::where('store_id', $store->id)->sole();
        $this->assertSame(150.0, (float) $row->avg_order_value);
        $this->assertSame(50.0, (float) $row->conversion_rate);
        $this->assertSame(2, (int) $row->unique_visitors);
        $this->assertSame(30, (int) $row->avg_session_duration);
        $this->assertSame(50.0, (float) $row->bounce_rate);

        // ขายเพิ่ม: ยังไม่ถึง 5 นาทีใช้ค่าเดิม · เกิน 5 นาทีคำนวณใหม่
        $this->makePaidOrder($buyer, [[$a, 1]]);
        $this->assertSame(1, (int) $service->getRealTimeStats($store)['orders_today']);
        VendorAnalytics::query()->toBase()->update(['updated_at' => now()->subMinutes(6)]);
        $this->assertSame(2, (int) $service->getRealTimeStats($store)['orders_today']);
        $this->assertSame(125.0, $service->getAnalyticsSummary($store, now()->toDateString(), now()->toDateString())['avg_order_value']);
        $this->assertSame(1, VendorAnalytics::where('store_id', $store->id)->count());

        $this->withoutVite()->actingAs($seller)->get(route('seller.analytics.index'))->assertOk();
    }

    public function test_recount_command_only_reports_until_apply_is_given(): void
    {
        $seller = $this->webSeller(0);
        $store = VendorStore::currentFor($seller);
        $product = $this->makeProduct($seller, 100);
        $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$product, 1], [$product, 1]]);
        $row = VendorAnalytics::create(['store_id' => $store->id, 'date' => now()->toDateString(), 'orders_count' => 2, 'total_sales' => 200, 'page_views' => 9, 'unique_visitors' => 4]);

        $this->artisan('analytics:recount-vendor-orders', ['--store' => $store->id])->assertSuccessful();
        $this->assertSame(2, (int) $row->fresh()->orders_count);

        $this->artisan('analytics:recount-vendor-orders', ['--store' => $store->id, '--apply' => true])->assertSuccessful();
        $row = $row->fresh();
        $this->assertSame(1, (int) $row->orders_count);
        $this->assertSame(200.0, (float) $row->avg_order_value);
        $this->assertSame(9, (int) $row->page_views, 'ยอดเข้าชมเดิมต้องไม่หาย');
    }

    public function test_recount_command_never_breaks_a_correct_past_row_after_a_refund(): void
    {
        $seller = $this->webSeller(0);
        $store = VendorStore::currentFor($seller);
        $a = $this->makeProduct($seller, 100);
        $b = $this->makeProduct($seller, 80);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $command = fn () => $this->artisan('analytics:recount-vendor-orders', ['--store' => $store->id, '--apply' => true])->assertSuccessful();
        $numbers = fn (VendorAnalytics $row) => [(int) $row->fresh()->orders_count, (float) $row->fresh()->total_sales, (float) $row->fresh()->avg_order_value];

        // เมื่อวาน: 2 ออเดอร์ (3 รายการสินค้า) จ่ายแล้วทั้งคู่
        $this->travelTo(now()->subDay()->setTime(10, 0));
        $orders = [$this->makePaidOrder($buyer, [[$a, 1], [$b, 1]]), $this->makePaidOrder($buyer, [[$b, 1]])];
        // ออเดอร์ที่ลูกค้าไม่เคยจ่าย ไม่นับ
        $this->makePaidOrder($buyer, [[$a, 1]], 0, ['status' => 'pending', 'payment_status' => 'pending', 'paid_at' => null]);
        $date = now()->toDateString();
        $row = VendorAnalytics::create(['store_id' => $store->id, 'date' => $date, 'orders_count' => 3, 'total_sales' => 260, 'gross_revenue' => 260, 'avg_order_value' => 86.67, 'unique_visitors' => 4]);
        $this->travelBack();

        // คืนเงินทีหลังแล้ว 1 ออเดอร์ → ยอดขายวันนั้นยังเป็นของ 2 ออเดอร์
        $orders[0]->forceFill(['status' => 'refunded', 'payment_status' => 'refunded', 'refunded_at' => now()])->saveQuietly();
        $command();
        $this->assertSame([2, 260.0, 130.0], $numbers($row));

        $orders[1]->forceFill(['status' => 'refunded', 'payment_status' => 'refunded', 'refunded_at' => now()])->saveQuietly();
        $command();
        $this->assertSame([2, 260.0, 130.0], $numbers($row), 'คืนครบทุกออเดอร์ก็ต้องไม่กลายเป็น 0 ออเดอร์');

        // ยอดขายที่เก็บไว้ไม่ตรงกับออเดอร์ที่พบ → ไม่เดา ไม่แก้
        $row->update(['orders_count' => 5, 'total_sales' => 999, 'gross_revenue' => 999, 'avg_order_value' => 199.8]);
        $command();
        $this->assertSame([5, 999.0, 199.8], $numbers($row));
    }

    public function test_recount_command_keeps_a_row_that_was_saved_after_a_same_day_refund(): void
    {
        $seller = $this->webSeller(0);
        $store = VendorStore::currentFor($seller);
        $product = $this->makeProduct($seller, 100);
        $buyer = $this->makeUser('ผู้ซื้อ');

        $this->travelTo(now()->subDay()->setTime(10, 0));
        $this->makePaidOrder($buyer, [[$product, 1], [$product, 1]]);
        $this->makePaidOrder($buyer, [[$product, 3]])->forceFill(['status' => 'refunded', 'payment_status' => 'refunded', 'refunded_at' => now()])->saveQuietly();
        // ยอดขายของคืนนั้นไม่รวมออเดอร์ที่คืนเงินไปแล้ว
        $row = VendorAnalytics::create(['store_id' => $store->id, 'date' => now()->toDateString(), 'orders_count' => 2, 'total_sales' => 200, 'gross_revenue' => 200, 'avg_order_value' => 100]);
        $this->travelBack();

        $this->artisan('analytics:recount-vendor-orders', ['--store' => $store->id, '--apply' => true])->assertSuccessful();
        $row->refresh();
        $this->assertSame([1, 200.0, 200.0], [(int) $row->orders_count, (float) $row->total_sales, (float) $row->avg_order_value]);
    }

    // =====================================================
    // แชท + ตัวเลือกสินค้า
    // =====================================================

    public function test_unread_chat_counts_only_customer_messages(): void
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder();
        $this->approve($seller);
        OrderMessage::forceCreate(['order_id' => $order->id, 'sender_id' => $seller->id, 'sender_type' => 'seller', 'message' => 'ร้านตอบ', 'is_read' => false]);

        $this->withoutVite()->actingAs($seller)->get(route('seller.dashboard'))->assertOk()->assertViewHas('todo', fn ($t) => (int) $t['chats'] === 0);
        $this->get(route('seller.messages.unread'))->assertOk()->assertDontSee($order->order_number);

        OrderMessage::forceCreate(['order_id' => $order->id, 'sender_id' => $buyer->id, 'sender_type' => 'customer', 'message' => 'ส่งวันไหนคะ', 'is_read' => false]);
        $this->get(route('seller.dashboard'))->assertOk()->assertViewHas('todo', fn ($t) => (int) $t['chats'] === 1);
        $this->get(route('seller.messages.unread'))->assertOk()->assertSee($order->order_number);
        $this->get(route('seller.orders.index'))->assertOk();
    }

    public function test_seller_sees_which_option_the_customer_ordered(): void
    {
        $seller = $this->webSeller(0);
        $parent = $this->makeProduct($seller, 100, ['name' => 'เสื้อยืด']);
        $child = $this->makeProduct($seller, 100, ['name' => 'เสื้อยืด (แดง / L)']);
        $child->forceFill(['parent_product_id' => $parent->id, 'variant_label' => 'แดง / L'])->save();
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ'), [[$child->fresh(), 1], [$parent, 1]]);

        $items = collect(ShopPresenter::order($order->load('items.product'))['items']);
        $this->assertSame(['แดง / L', null], $items->pluck('variant_label')->all());

        // ร้านแก้ชื่อตัวเลือกทีหลัง → ออเดอร์เดิมยังเป็นชื่อตอนสั่ง
        Product::whereKey($child->id)->update(['variant_label' => 'น้ำเงิน / M']);
        $this->assertSame('แดง / L', ShopPresenter::variantLabel(OrderItem::where('order_id', $order->id)->where('product_id', $child->id)->first()));

        $this->withoutVite()->actingAs($seller)->get(route('seller.orders.show', $order))->assertOk()->assertSee('แดง / L');
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    private function webSeller(float $balance): User
    {
        $seller = $this->makeSeller(10.0);
        $this->setShopBalance($seller, $balance);

        return $this->approve($seller);
    }

    private function approve(User $seller): User
    {
        $seller->forceFill(['kyc_status' => 'approved', 'email' => 'seller.'.$seller->id.'@example.com'])->save();
        VendorStore::where('user_id', $seller->id)->update(['subscription_status' => 'active']);

        return $seller->fresh();
    }

    private function bankAccount(User $seller): void
    {
        $seller->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'สมชาย ใจดี', 'account_number' => '1234567890',
            'bank_name' => 'ธนาคารกสิกรไทย', 'is_active' => true, 'is_default' => true,
        ])->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();
    }

    /** ค่าธรรมเนียม 3% ขั้นต่ำ 10 · ภาษี 3% (ยอดขายร้าน e-commerce 0%) · ถอนขั้นต่ำ 100 */
    private function withdrawRules(): void
    {
        $rules = [
            'withdrawal_fee_type' => ['percentage', 'string'], 'withdrawal_fee_amount' => ['3', 'decimal'], 'withdrawal_fee_min' => ['10', 'decimal'],
            'withdrawal_fee_max' => ['999999', 'decimal'], 'tax_enabled' => ['1', 'boolean'], 'tax_percentage' => ['3', 'decimal'], 'tax_rate_shop' => ['0', 'decimal'],
            'withdrawal_min_amount' => ['100', 'decimal'],
        ];
        foreach ($rules as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['group' => 'general', 'value' => $value, 'type' => $type, 'label' => $key, 'is_active' => true]);
        }
        Cache::flush();
    }

    private function assertPinNotInSession(string $pin): void
    {
        $this->assertStringNotContainsString($pin, serialize(session()->all()), 'PIN ต้องไม่ถูกเก็บใน session');
    }
}
