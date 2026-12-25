<?php

namespace Tests\Feature\ShopApp;

use App\Models\Department;
use App\Models\Employee;
use App\Models\PosCashMovement;
use App\Models\PosCategory;
use App\Models\PosClockRecord;
use App\Models\PosDevice;
use App\Models\Position;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosStaffAssignment;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletLog;
use App\Services\Seller\ProductVariantService;
use App\Services\UnifiedReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * เงินของการขายหน้าร้าน: เลขใบเสร็จ ราคา บิลซ้ำ กะ พนักงาน คืนเงิน เงินเข้า-ออกลิ้นชัก
 *
 * มีหน้าขายสองหน้า (/seller/pos/terminal และ /pos/cashier) — ทุกกติกาเงินต้องเหมือนกันทั้งสองหน้า
 */
class PosCounterSaleTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private PosDevice $device;

    private PosSession $session;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->withoutVite();
        Http::fake();
        $this->travelTo('2026-12-23 10:00:00');

        [$this->seller, $this->store] = $this->makeSellerWithStore();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->device = $this->makeDevice($this->store);
        $this->session = $this->openShift($this->device, $this->seller, 500);
        $this->product = $this->makeProduct($this->seller, $this->store, [
            'price' => 100, 'store_price' => 100, 'stock_quantity' => 10, 'track_inventory' => true,
        ]);
    }

    // ── เลขใบเสร็จ (pos-7) ─────────────────────────────────────────

    public function test_both_sell_pages_share_one_receipt_number_run(): void
    {
        // ใบเสร็จรูปแบบเก่าของวันนี้ที่เคยทำให้เลขชนกันทั้งวัน
        $this->makeSale(['receipt_number' => 'POS-'.$this->store->id.'-20261223-0007']);

        $numbers = [];
        foreach (range(1, 3) as $i) {
            $numbers[] = $this->cashierSale()->assertOk()->json('transaction.receipt_number');
            $numbers[] = $this->terminalSale()->assertOk()->json('transaction.receipt_number');
        }

        $prefix = 'RCP-'.$this->store->id.'-20261223-';
        $this->assertSame(array_map(fn ($n) => $prefix.str_pad($n, 6, '0', STR_PAD_LEFT), range(1, 6)), $numbers);

        // วันใหม่นับหนึ่งใหม่ · ตัวนับหาย/ตามหลังเลขที่ใช้แล้ว ก็ยังขายได้
        $this->travelTo('2026-12-24 09:00:00');
        $this->makeSale(['receipt_number' => 'RCP-'.$this->store->id.'-20261224-000001']);
        \DB::table('pos_receipt_counters')->where('store_id', $this->store->id)->update(['counter_date' => '2026-12-24', 'last_number' => 0]);
        $this->assertSame('RCP-'.$this->store->id.'-20261224-000002', $this->cashierSale()->assertOk()->json('transaction.receipt_number'));
    }

    // ── ราคา ส่วนลด ยอดรับ (pos-5) ─────────────────────────────────

    public function test_both_pages_charge_the_shop_price_and_refuse_short_cash(): void
    {
        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}(['paid' => 99.99])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_SHORT');

            $sale = $this->{$page}(['paid' => 120])->assertOk();
            $this->assertEquals(100, $sale->json('transaction.total_amount'), $page);
            $this->assertEquals(20, $sale->json('transaction.change_amount'), $page);
        }

        $this->assertSame(8, (int) $this->product->fresh()->stock_quantity);
        $this->assertSame(2, PosTransaction::count());
    }

    public function test_a_price_change_during_the_sale_returns_the_new_price_instead_of_saving(): void
    {
        $this->product->update(['store_price' => 120, 'price' => 120]);

        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}(['total' => 100, 'paid' => 100])
                ->assertStatus(422)
                ->assertJsonPath('code', 'PRICE_CHANGED')
                ->assertJsonPath('expected_total', 120)
                ->assertJsonPath("unit_prices.{$this->product->id}", 120);
        }
        $this->assertSame(0, PosTransaction::count());

        // หน้าจอเก่าของแคชเชียร์ไม่ส่งยอดรวมมา → ใช้ราคาร้านล่าสุด เงินที่รับต้องพอ
        $this->cashierSale(['total' => null, 'paid' => 100])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_SHORT');
        $this->cashierSale(['total' => null, 'paid' => 120])->assertOk();
    }

    public function test_discount_limit_and_service_charge_are_the_same_on_both_pages(): void
    {
        PosSetting::create([
            'store_id' => $this->store->id, 'max_discount_percentage' => 10,
            'service_charge_enabled' => true, 'service_charge_percentage' => 10,
        ]);

        $this->cashierSale(['discount_percentage' => 11, 'paid' => 500, 'total' => null])->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_TOO_HIGH');
        $this->terminalSale(['discount_amount' => 11, 'paid' => 500])->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_TOO_HIGH');

        // (100 − 10) + ค่าบริการ 10% = 99
        $a = $this->cashierSale(['discount_percentage' => 10, 'total' => 99, 'paid' => 99])->assertOk();
        $b = $this->terminalSale(['discount_amount' => 10, 'total' => 99, 'paid' => 99])->assertOk();

        foreach ([$a, $b] as $sale) {
            $this->assertEquals(99, $sale->json('transaction.total_amount'));
            $this->assertEquals(10, $sale->json('transaction.discount_amount'));
            $this->assertEquals(9, $sale->json('transaction.service_charge'));
        }

        PosSetting::where('store_id', $this->store->id)->update(['allow_discounts' => false]);
        $this->cashierSale(['discount_percentage' => 1, 'total' => null, 'paid' => 500])->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_NOT_ALLOWED');
    }

    // ── ส่งบิลเดิมซ้ำ (pos-4) ──────────────────────────────────────

    public function test_resending_the_same_sale_returns_the_first_bill(): void
    {
        foreach (['cashierSale', 'terminalSale'] as $i => $page) {
            $key = 'sale-key-'.$i;
            $first = $this->{$page}(['client_sale_id' => $key])->assertOk()->assertJsonPath('duplicate', false);

            // เน็ตหลุดแล้วกดใหม่ — ราคาเปลี่ยนไปแล้วและเปลี่ยนวิธีจ่ายก็ยังต้องได้บิลเดิม
            $this->product->update(['store_price' => 150]);
            $again = $this->{$page}(['client_sale_id' => $key, 'method' => 'qr'])->assertOk()->assertJsonPath('duplicate', true);
            $this->product->update(['store_price' => 100]);

            $this->assertSame($first->json('transaction.id'), $again->json('transaction.id'));
            $this->assertStringContainsString('ไม่ได้บันทึกซ้ำ', $again->json('message'));
            $this->assertStringContainsString('เงินสด', $again->json('message'));
        }

        // หน้าเก่าที่ไม่ส่งเลขบิล = คนละบิลเหมือนเดิม
        $this->cashierSale()->assertOk();
        $this->cashierSale()->assertOk();

        $this->assertSame(4, PosTransaction::count());
        $this->assertSame(6, (int) $this->product->fresh()->stock_quantity);
        $this->assertEquals(400, $this->session->fresh()->total_sales);

        // เลขบิลเดียวกันของอีกร้านไม่ชนกัน
        [$other, $otherStore] = $this->makeSellerWithStore();
        $device = $this->makeDevice($otherStore);
        $shift = $this->openShift($device, $other, 0);
        $product = $this->makeProduct($other, $otherStore, ['price' => 100, 'store_price' => 100, 'stock_quantity' => 5]);
        $this->cashierSale(['client_sale_id' => 'sale-key-0', 'device' => $device, 'session' => $shift, 'product' => $product, 'as' => $other])
            ->assertOk()->assertJsonPath('duplicate', false);
    }

    // ── กะ (pos-6, pos-2) ───────────────────────────────────────────

    public function test_a_closed_shift_takes_no_sale_and_is_closed_only_once(): void
    {
        $this->cashierSale()->assertOk();

        $this->actingAs($this->seller)
            ->post(route('pos.session.close.post', $this->session), ['closing_cash' => 590])
            ->assertRedirect(route('pos.session.report', $this->session));
        $closed = $this->session->fresh();
        $this->assertEquals([600, 590, -10], [(float) $closed->expected_cash, (float) $closed->closing_cash, (float) $closed->cash_difference]);

        // แท็บเก่ากดปิดซ้ำด้วยยอดอื่น → ยอดที่นับไว้ไม่ถูกทับ
        $this->post(route('pos.session.close.post', $this->session), ['closing_cash' => 1])->assertRedirect();
        $this->assertEquals(590, $this->session->fresh()->closing_cash);
        $this->get(route('pos.session.close', $this->session))->assertRedirect(route('pos.session.report', $this->session));

        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}()->assertStatus(422)->assertJsonPath('code', 'SESSION_CLOSED');
        }
        $this->assertSame(9, (int) $this->product->fresh()->stock_quantity);
        $this->assertEquals(100, $this->session->fresh()->total_sales);
    }

    public function test_a_shift_opened_by_another_account_cannot_be_sold_into(): void
    {
        $clerk = User::factory()->create(['role' => 'seller']);
        $foreign = $this->openShift($this->device, $clerk, 0);

        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}(['session' => $foreign])->assertForbidden()->assertJsonPath('code', 'SESSION_NOT_YOURS');
        }
        $this->assertSame(0, PosTransaction::count());
    }

    public function test_the_sell_page_in_the_menu_asks_for_opening_cash_and_can_close_the_shift(): void
    {
        $terminal = route('seller.pos.terminal');
        $redirect = $this->actingAs($this->seller)->get($terminal)->assertRedirect();
        $web = PosDevice::where('device_name', 'Web POS - '.$this->seller->name)->sole();
        $open = route('pos.session.open', ['device_code' => $web->device_code, 'from' => 'terminal']);
        $redirect->assertRedirect($open);
        $this->assertSame(0, PosSession::forDevice($web->id)->count(), 'ต้องไม่เปิดกะด้วยเงิน 0 บาทเอง');

        $this->get($open)->assertOk()->assertSee('เงินสดเริ่มต้น')->assertSee('name="from" value="terminal"', false);
        $this->post($open, ['opening_cash' => 'abc'])->assertSessionHasErrors('opening_cash');
        $this->post($open, ['opening_cash' => 300, 'from' => 'terminal'])->assertRedirect($terminal);

        $shift = PosSession::forDevice($web->id)->sole();
        $this->assertEquals(300, $shift->opening_cash);

        $close = route('pos.session.close', ['session' => $shift, 'from' => 'terminal']);
        $report = route('pos.session.report', ['session' => $shift, 'from' => 'terminal']);
        $this->get($terminal)->assertOk()
            ->assertSee(e($close), false)
            ->assertSee(e($report), false)
            ->assertSee(e(route('pos.cashier', ['device_code' => $web->device_code])), false)
            ->assertSee('ได้รับเงินแล้ว')
            ->assertSee('เงินเข้า-ออก')
            ->assertDontSee('ควรนับเงินและปิดกะก่อนขายต่อ');

        // ยกเลิกการปิดกะ → กลับหน้าขายที่มา ไม่ใช่ 404 (pos-16)
        $this->get($close)->assertOk()->assertSee('href="'.$terminal.'"', false);
        $this->post($close, ['closing_cash' => 300, 'from' => 'terminal'])->assertRedirect($report);
        $this->get($report)->assertOk()->assertSee('href="'.$terminal.'"', false)->assertSee('ถูกต้อง');

        // กะค้างข้ามวัน → เตือนให้นับเงินก่อนขายต่อ
        $this->openShift($web, $this->seller, 0)->update(['opened_at' => now()->subMonths(2)]);
        $this->get($terminal)->assertOk()->assertSee('ควรนับเงินและปิดกะก่อนขายต่อ');
    }

    public function test_cancel_on_the_close_page_returns_to_the_cashier_page(): void
    {
        $sell = route('pos.cashier', ['device_code' => $this->device->device_code]);

        $this->actingAs($this->seller)->get(route('pos.session.close', $this->session))
            ->assertOk()->assertSee('href="'.e($sell).'"', false);
        $this->get($sell)->assertOk();
    }

    public function test_shop_without_cash_management_starts_selling_at_once(): void
    {
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
        $device = $this->makeDevice($this->store);

        $this->actingAs($this->seller)->get(route('pos.cashier', ['device_code' => $device->device_code]))->assertOk();
        $this->get(route('seller.pos.terminal'))->assertOk();

        // เดิมหน้าแคชเชียร์เปิดได้แต่ไม่มีกะ → ชำระเงินไม่ได้เลย
        $this->cashierSale(['device' => $device, 'session' => PosSession::forDevice($device->id)->open()->sole()])->assertOk();
    }

    // ── ปุ่ม "ได้รับเงินแล้ว" + แยกวิธีจ่าย (pos-13) ───────────────────

    public function test_non_cash_sale_needs_the_received_tick_and_the_report_splits_the_methods(): void
    {
        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}(['method' => 'qr', 'payment_confirmed' => false])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_NOT_CONFIRMED');
        }

        $this->cashierSale(['method' => 'qr', 'payment_confirmed' => true])->assertOk();
        $this->terminalSale(['method' => 'bank_transfer', 'payment_confirmed' => true])->assertOk();
        $this->terminalSale(['method' => 'card', 'payment_confirmed' => true, 'paid' => 900])->assertOk();
        // หน้าที่เปิดค้างไว้ก่อนอัปเดตไม่ส่งค่านี้ → ยังขายได้
        $this->cashierSale(['method' => 'qr'])->assertOk();

        // จ่ายด้วยบัตรไม่มีเงินทอนออกจากลิ้นชัก
        $card = PosTransaction::where('payment_method', 'card')->sole();
        $this->assertEquals([100, 0], [(float) $card->amount_paid, (float) $card->change_amount]);

        $this->actingAs($this->seller);
        foreach ([route('pos.session.report', $this->session), route('pos.session.close', $this->session), route('seller.pos.sessions.show', $this->session)] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder(['QR พร้อมเพย์', '฿200.00'])
                ->assertSee('โอนเงิน')->assertSee('บัตร');
        }
    }

    // ── พนักงานในบิลและในรายงาน (pos-8) ─────────────────────────────

    public function test_sales_are_recorded_and_reported_per_employee(): void
    {
        $somchai = $this->makeStaff('สมชาย', '4821', ['sales']);
        $malee = $this->makeStaff('มาลี', '7733', ['sales']);

        $this->terminalSale()->assertOk(); // ยังไม่มีใครลงเวลา = บัญชีร้าน
        $this->clock($somchai, 'in', '4821');
        $this->cashierSale(['quantity' => 2])->assertOk();
        // เปิดจากหน้าขายในเมนูบนเครื่องเดียวกัน ก็ต้องเป็นชื่อคนที่ลงเวลาอยู่ และส่วนลดต้องมีสิทธิ์
        $this->terminalSale(['method' => 'qr'])->assertOk();
        $this->terminalSale(['discount_amount' => 5, 'total' => 95])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->clock($malee, 'in', '7733');
        $this->cashierSale()->assertOk();

        $this->assertSame([null, $somchai->id, $somchai->id, $malee->id], PosTransaction::orderBy('id')->pluck('pos_staff_assignment_id')->all());
        $record = PosClockRecord::where('pos_staff_assignment_id', $somchai->id)->sole();
        $this->assertEquals([2, 300, 200], [$record->transactions_count, (float) $record->sales_amount, (float) $record->cash_handled]);
        $this->assertEquals(300, $somchai->fresh()->total_sales);

        $this->get(route('pos.session.report', $this->session))->assertOk()
            ->assertSeeInOrder(['ยอดขายรายพนักงาน', 'สมชาย ใจดี', '฿300.00', '฿200.00'])
            ->assertSee('ไม่ได้ลงเวลา (บัญชีร้าน)');
        $sale = PosTransaction::where('pos_staff_assignment_id', $malee->id)->sole();
        foreach (['seller.pos.receipt', 'pos.receipt', 'seller.pos.transactions.show'] as $route) {
            $this->get(route($route, $sale))->assertOk()->assertSee('มาลี ใจดี');
        }
        $this->get(route('seller.pos.transactions'))->assertOk()->assertSee('มาลี ใจดี');
    }

    // ── คืนเงิน (pos-3) ─────────────────────────────────────────────

    public function test_refund_reverses_one_sale_once_with_stock_vat_and_the_open_drawer(): void
    {
        // เฉพาะร้านจด VAT ที่ขายหน้าร้านแล้วถูกหัก VAT (เจ้าของสั่ง 2026-12-25)
        $this->store->forceFill(['vat_registered' => true])->save();
        $this->product->update(['stock_quantity' => 2]);
        $sale = $this->saleOf($this->cashierSale(['quantity' => 2]));
        $this->assertSame('out_of_stock', $this->product->fresh()->stock_status);
        $this->assertGreaterThan(0, (float) $sale->tax_amount);
        $debts = fn () => (float) WalletDebt::where('user_id', $this->seller->id)->whereNotIn('status', ['cancelled'])->sum('remaining_amount');
        $this->assertEqualsWithDelta((float) $sale->tax_amount, $debts(), 0.001);

        $url = route('pos.transactions.refund', $sale);
        $this->postJson($url, ['reason' => ''])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame('completed', $sale->fresh()->status);

        $this->postJson($url, ['reason' => 'คีย์ราคาผิด'])->assertOk()->assertJsonPath('success', true);
        // กดซ้ำ / อีกเครื่องกดพร้อมกัน → ไม่คืนซ้ำ
        $this->postJson($url, ['reason' => 'คีย์ราคาผิด'])->assertStatus(409)->assertJsonPath('code', 'NOT_REFUNDABLE');

        $sale->refresh();
        $this->assertSame(['refunded', 'refunded', 'คีย์ราคาผิด', $this->seller->id, $this->session->id], [
            $sale->status, $sale->payment_status, $sale->refund_reason, (int) $sale->approved_by, (int) $sale->refund_session_id,
        ]);
        $this->assertSame([2, 'in_stock'], [(int) $this->product->fresh()->stock_quantity, $this->product->fresh()->stock_status]);
        $this->assertEquals(0, $debts(), 'VAT ของบิลที่คืนเงินต้องไม่ค้างหักจากร้าน');

        $shift = $this->session->fresh();
        $this->assertEquals([200, 200, 500], [(float) $shift->total_sales, (float) $shift->total_refund_amount, $shift->expectedCash()]);

        // ทุกยอดของร้านไม่นับบิลนี้แล้ว
        $this->get(route('seller.pos.index'))->assertOk()
            ->assertViewHas('stats', fn ($s) => (int) $s['today_transactions'] === 0 && (float) $s['today_sales'] === 0.0 && (float) $s['month_sales'] === 0.0);
        $this->get(route('seller.pos.devices.show', $this->device))->assertOk()
            ->assertViewHas('stats', fn ($s) => (int) $s['total_transactions'] === 0 && (float) $s['total_sales'] === 0.0);
        $this->get(route('seller.pos.transactions'))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['count'] === 0 && (float) $s['total'] === 0.0 && $s['refunded_total'] === 200.0);
        $this->get(route('seller.pos.analytics'))->assertOk()
            ->assertViewHas('analytics', fn ($a) => collect($a)->every(fn ($rows) => $rows->isEmpty()));
        $this->assertEquals(0, $this->device->fresh()->total_sales);
        $this->get(route('seller.pos.devices'))->assertOk()->assertDontSee('฿200.00');

        $this->get(route('seller.pos.transactions.show', $sale))->assertOk()->assertSee('คืนเงินแล้ว ฿200.00')->assertSee('คีย์ราคาผิด')->assertDontSee($url);
        foreach (['pos.receipt', 'seller.pos.receipt'] as $receipt) {
            $this->get(route($receipt, $sale))->assertOk()->assertSee('*** คืนเงินแล้ว 23/12/2026 10:00 ***');
        }
    }

    public function test_refund_of_an_old_bill_leaves_the_closed_shift_report_alone(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $this->session->closeSession(600);
        $before = $this->session->fresh()->only(['total_sales', 'total_refund_amount', 'expected_cash', 'closing_cash', 'cash_difference']);

        // ไม่มีกะเปิดอยู่ → เงินสดไม่รู้จะลงลิ้นชักไหน ต้องให้เปิดกะก่อน
        $url = route('pos.transactions.refund', $sale);
        $this->actingAs($this->seller)->postJson($url, ['reason' => 'ลูกค้าคืนของ'])->assertStatus(422)->assertJsonPath('code', 'NO_OPEN_SESSION');
        $this->get(route('seller.pos.transactions.show', $sale))->assertOk()->assertSee('ต้องเปิดกะก่อน');

        $today = $this->openShift($this->device, $this->seller, 1000);
        $this->from(route('seller.pos.transactions.show', $sale))->post($url, ['reason' => 'ลูกค้าคืนของ', 'session_id' => $today->id])
            ->assertRedirect(route('seller.pos.transactions.show', $sale))->assertSessionHas('success');

        $this->assertSame($before, $this->session->fresh()->only(array_keys($before)));
        $this->assertEquals(900, $today->fresh()->expectedCash());
        $this->get(route('pos.session.report', $today))->assertOk()->assertSee('ลูกค้าคืนของ')->assertSee('฿900.00');
    }

    public function test_non_cash_refund_does_not_touch_the_drawer(): void
    {
        $sale = $this->saleOf($this->cashierSale(['method' => 'qr']));
        $this->session->closeSession(500);

        $this->actingAs($this->seller)->postJson(route('pos.transactions.refund', $sale), ['reason' => 'ลูกค้าคืนของ'])
            ->assertOk()->assertJsonFragment(['message' => "คืนเงินบิล {$sale->receipt_number} จำนวน ฿100.00 แล้ว กรุณาโอนคืนลูกค้าทางQR พร้อมเพย์"]);
        $this->assertEquals(0, $this->session->fresh()->total_refund_amount);
    }

    public function test_who_may_refund(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $url = route('pos.transactions.refund', $sale);

        [$other] = $this->makeSellerWithStore();
        $this->actingAs($other)->postJson($url, ['reason' => 'ร้านอื่น'])->assertForbidden();
        $this->assertContains($this->actingAs(User::factory()->create())->postJson($url, ['reason' => 'ลูกค้า'])->status(), [302, 403]);

        // พนักงานที่ไม่มีสิทธิ์ — แม้เปิดจากหลังบ้านร้านในเบราว์เซอร์เดียวกัน
        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);
        $this->clock($clerk, 'in', '4821');
        $this->postJson($url, ['reason' => 'ลองคืน'])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->get(route('seller.pos.transactions.show', $sale))->assertOk()->assertSee('สมชาย ใจดี ไม่มีสิทธิ์คืนเงิน');
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertDontSee('pos-refund-title', false);

        $lead = $this->makeStaff('หัวหน้า', '9900', ['sales', 'refund']);
        $this->clock($lead, 'in', '9900');
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('pos-refund-title', false);
        $this->postJson($url, ['reason' => 'ลูกค้าคืนของ'])->assertOk();
        $this->assertSame($lead->id, (int) $sale->fresh()->refund_staff_assignment_id);
    }

    // ── ไม่มีใครลงเวลา แต่ร้านมีพนักงานตั้ง PIN ────────────────────────

    public function test_after_clock_out_refund_drawer_and_discount_still_need_the_right(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $refundUrl = route('pos.transactions.refund', $sale);
        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);
        $this->clock($clerk, 'in', '4821');
        $this->clock($clerk, 'out', '4821');

        $this->postJson($refundUrl, ['reason' => 'ลองคืน'])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->postJson(route('pos.session.cash', $this->session), ['type' => 'out', 'amount' => 100, 'reason' => 'ลองหยิบ'])
            ->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->cashierSale(['discount_percentage' => 5, 'total' => 95])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->terminalSale(['discount_amount' => 5, 'total' => 95])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertSame(0, PosCashMovement::count());

        // ขายธรรมดาไม่ต้องลงเวลา (เจ้าของกำหนด)
        $this->cashierSale()->assertOk();
        $this->terminalSale()->assertOk();

        // หน้าจอบอกตรงกับเซิร์ฟเวอร์ และบอกทางออก (เจ้าของยังไม่ได้ตั้ง PIN กระเป๋าเงิน)
        $this->get(route('pos.session.report', $this->session))->assertOk()
            ->assertDontSee('pos-refund-title', false)->assertSee('ให้พนักงานที่มีสิทธิ์คืนเงินลงเวลาก่อน')->assertSee('ตั้ง PIN กระเป๋าเงิน');
        $this->get(route('seller.pos.transactions.show', $sale))->assertOk()
            ->assertDontSee($refundUrl, false)->assertSee('ให้พนักงานที่มีสิทธิ์คืนเงินลงเวลาก่อน');
        $this->get($this->cashierUrl())->assertOk()
            ->assertViewHas('staffState', fn ($state) => $state['permissions'] === ['sales', 'clock'] && $state['drawer_confirm']['pin'] === false);
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
        $this->get(route('seller.pos.terminal'))->assertOk()
            ->assertViewHas('canDiscount', false)->assertViewHas('drawerConfirm', fn ($confirm) => $confirm['pin'] === false)
            ->assertSee('ให้พนักงานที่มีสิทธิ์ให้ส่วนลดลงเวลาก่อน');

        // พนักงานที่มีสิทธิ์ลงเวลาแล้วทำได้ทั้งหมด
        $lead = $this->makeStaff('หัวหน้า', '9900', ['sales', 'refund', 'drawer', 'discount']);
        $this->clock($lead, 'in', '9900');
        $this->cashierSale(['discount_percentage' => 5, 'total' => 95])->assertOk();
        $this->postJson(route('pos.session.cash', $this->session), ['type' => 'out', 'amount' => 100, 'reason' => 'ค่าของ'])->assertOk();
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('pos-refund-title', false)->assertDontSee('name="pin"', false);
        $this->postJson($refundUrl, ['reason' => 'ลูกค้าคืนของ'])->assertOk();
        $this->assertSame('ลูกค้าคืนของ', $sale->fresh()->refund_reason);
    }

    public function test_the_shop_owner_can_confirm_refund_and_drawer_moves_with_the_wallet_pin(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $refundUrl = route('pos.transactions.refund', $sale);
        $cashUrl = route('pos.session.cash', $this->session);
        $wallet = $this->walletWithPin($this->seller, '482916');

        // ร้านไม่มีพนักงานตั้ง PIN → ไม่ถาม PIN
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('pos-refund-title', false)->assertDontSee('name="pin"', false);

        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);

        foreach ([route('pos.session.report', $this->session), route('seller.pos.transactions.show', $sale)] as $page) {
            $this->get($page)->assertOk()->assertSee('name="pin"', false)->assertSee('PIN กระเป๋าเงินของเจ้าของร้าน');
        }
        $this->get($this->cashierUrl())->assertOk()->assertViewHas('staffState', fn ($state) => $state['drawer_confirm']['pin'] === true);

        // ไม่ใส่ PIN = ยังไม่นับว่าใส่ผิด · ใส่ผิด = นับที่ตัวนับเดิมของกระเป๋าเงิน
        $this->postJson($refundUrl, ['reason' => 'ลูกค้าคืนของ'])->assertForbidden()->assertJsonPath('code', 'OWNER_PIN_REQUIRED');
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);
        $this->postJson($refundUrl, ['reason' => 'ลูกค้าคืนของ', 'pin' => '111222'])->assertStatus(422)->assertJsonPath('code', 'OWNER_PIN_REQUIRED')
            ->assertJsonFragment(['message' => 'PIN กระเป๋าเงินไม่ถูกต้อง ใส่ผิดได้อีก 4 ครั้ง']);
        $this->assertSame(1, (int) $wallet->fresh()->failed_attempts);
        $this->assertSame('completed', $sale->fresh()->status);

        $this->from(route('pos.session.report', $this->session))->post($refundUrl, ['reason' => 'ลูกค้าคืนของ', 'pin' => '482916'])
            ->assertRedirect()->assertSessionHas('success');
        $sale->refresh();
        $this->assertSame(['refunded', 'ลูกค้าคืนของ (เจ้าของร้านยืนยันด้วย PIN)', $this->seller->id, null], [
            $sale->status, $sale->refund_reason, (int) $sale->approved_by, $sale->refund_staff_assignment_id,
        ]);
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);

        // เหตุผลยาวเต็มช่องก็บันทึกได้ครบพร้อมหมายเหตุ
        $this->postJson($cashUrl, ['type' => 'out', 'amount' => 50, 'reason' => str_repeat('ก', 255), 'pin' => '482916'])->assertOk();
        $reason = PosCashMovement::firstOrFail()->reason;
        $this->assertSame(255, mb_strlen($reason));
        $this->assertStringEndsWith('(เจ้าของร้านยืนยันด้วย PIN)', $reason);
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('(เจ้าของร้านยืนยันด้วย PIN)');

        // ส่วนลดใช้ PIN เจ้าของไม่ได้ ต้องลงเวลา
        $this->cashierSale(['discount_percentage' => 5, 'total' => 95])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');

        // มีพนักงานที่ไม่มีสิทธิ์ใช้เครื่องอยู่ → PIN เจ้าของไม่ช่วย ต้องเปลี่ยนคนใช้เครื่องก่อน
        $this->clock($clerk, 'in', '4821');
        $this->postJson($cashUrl, ['type' => 'out', 'amount' => 10, 'reason' => 'ลอง', 'pin' => '482916'])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
    }

    public function test_a_first_pin_set_on_the_web_cannot_approve_a_refund_right_away(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $refund = ['reason' => 'ลูกค้าคืนของ', 'pin' => '482916'];
        $url = route('pos.transactions.refund', $sale);
        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);
        $this->clock($clerk, 'in', '4821');
        $this->clock($clerk, 'out', '4821');

        // พนักงานออกงานแล้วตั้ง PIN แรกเองจากเครื่องที่ล็อกอินบัญชีเจ้าของค้างไว้
        $this->postJson(route('gifts.pin'), ['pin' => '482916', 'pin_confirmation' => '482916'])->assertOk();
        \Illuminate\Support\Facades\Cache::flush(); // อัปเดตระบบล้างแคช ต้องไม่ทำให้ใช้ได้เร็วขึ้น

        $this->postJson($url, $refund)->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $this->postJson(route('pos.session.cash', $this->session), ['type' => 'out', 'amount' => 10, 'reason' => 'ลอง', 'pin' => '482916'])->assertForbidden();
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('ใช้ยืนยันได้หลัง 24/12')->assertDontSee('name="pin"', false);
        $this->assertSame('completed', $sale->fresh()->status);

        // ครบเวลาแล้วใช้ได้ตามปกติ
        $this->travel(25)->hours();
        $this->actingAs($this->seller)->postJson($url, $refund)->assertOk();
        $this->assertSame('refunded', $sale->fresh()->status);
    }

    public function test_a_pin_set_again_in_the_app_ends_the_wait(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $url = route('pos.transactions.refund', $sale);
        $this->makeStaff('สมชาย', '4821', ['sales']);
        $this->postJson(route('gifts.pin'), ['pin' => '482916', 'pin_confirmation' => '482916'])->assertOk();
        $this->postJson($url, ['reason' => 'ลูกค้าคืนของ', 'pin' => '482916'])->assertForbidden();

        Sanctum::actingAs($this->seller);
        $this->postJson('/api/v1/wallet/pin', ['current_pin' => '482916', 'pin' => '730518', 'pin_confirmation' => '730518'])->assertOk();

        $this->actingAs($this->seller, 'web')->postJson($url, ['reason' => 'ลูกค้าคืนของ', 'pin' => '730518'])->assertOk();
        $this->assertSame('refunded', $sale->fresh()->status);
    }

    public function test_changing_who_may_use_the_counter_needs_the_owner_pin(): void
    {
        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);
        $employee = $clerk->employee;
        $form = fn (array $o = []) => array_merge([
            'first_name' => 'Test', 'last_name' => 'Staff', 'first_name_th' => 'สมชาย', 'last_name_th' => 'ใจดี',
            'department_id' => $employee->department_id, 'position_id' => $employee->position_id,
            'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => 9000, 'pos_permissions' => ['sales'],
        ], $o);
        $edit = route('seller.staff.edit', $employee);
        $update = route('seller.staff.update', $employee);
        $this->actingAs($this->seller);

        // เจ้าของยังไม่มี PIN กระเป๋าเงิน → บอกวิธีตั้ง ไม่มีช่องให้กรอก
        $this->get($edit)->assertOk()->assertSee('ตั้ง PIN กระเป๋าเงินที่หน้าถอนเงินในแอป')->assertDontSee('name="pin"', false);
        $this->walletWithPin($this->seller, '482916');
        $this->get($edit)->assertOk()->assertSee('name="pin"', false);

        // แก้ข้อมูลทั่วไป ไม่ต้องใส่
        $this->from($edit)->put($update, $form(['nickname' => 'ชาย']))->assertSessionHasNoErrors()->assertRedirect(route('seller.staff.index'));
        $this->assertSame('ชาย', $employee->fresh()->nickname);

        // เพิ่มสิทธิ์ · ตั้ง PIN ใหม่ · ให้ออกทั้งร้าน · ลบ · เพิ่มคนใหม่ที่มี PIN → ต้องใส่
        foreach ([['pos_permissions' => ['sales', 'refund', 'drawer']], ['pin_code' => '9999'], ['employment_status' => 'resigned']] as $change) {
            $this->from($edit)->put($update, $form($change))->assertRedirect($edit)->assertSessionHasErrors('pin');
            $this->from($edit)->put($update, $form([...$change, 'pin' => '111222']))->assertRedirect($edit)->assertSessionHasErrors('pin');
        }
        $this->assertArrayNotHasKey('pin', (array) session('_old_input'));
        $this->delete(route('seller.staff.destroy', $employee))->assertSessionHasErrors('pin');
        $new = $form(['first_name' => 'New', 'hire_date' => '2026-12-01', 'pin_code' => '5511', 'pos_permissions' => ['sales', 'refund']]);
        $this->post(route('seller.staff.store'), $new)->assertSessionHasErrors('pin');
        $this->post(route('seller.staff.store'), [...$new, 'pin_code' => null])->assertSessionHasNoErrors(); // ไม่มี PIN = ยังเข้าเครื่องไม่ได้

        $clerk->refresh();
        $this->assertSame([['sales'], true, true], [$clerk->pos_permissions, (bool) $clerk->is_active, $clerk->verifyPin('4821')]);
        $this->assertNotSoftDeleted($employee);

        // หน้ารายชื่อพาไปลบที่หน้าพนักงาน ซึ่งมีช่อง PIN
        $this->get(route('seller.staff.index'))->assertOk()->assertSee(route('seller.staff.show', $employee).'#delete', false);
        $this->get(route('seller.staff.show', $employee))->assertOk()->assertSee('name="pin"', false);

        $this->put($update, $form(['pos_permissions' => ['sales', 'refund'], 'pin' => '482916']))->assertSessionHasNoErrors();
        $this->assertSame(['sales', 'refund'], $clerk->fresh()->pos_permissions);
        $this->delete(route('seller.staff.destroy', $employee), ['pin' => '482916'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($employee);

        // ไม่เหลือพนักงานที่มี PIN = เจ้าของใช้เครื่องเอง ไม่ต้องยืนยัน
        $this->get(route('seller.staff.create'))->assertOk()->assertDontSee('name="pin"', false);
        $this->post(route('seller.staff.store'), $new)->assertSessionHasNoErrors();
    }

    public function test_wrong_owner_pin_locks_the_wallet_and_the_pin_is_never_stored(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $refundUrl = route('pos.transactions.refund', $sale);
        $wallet = $this->walletWithPin($this->seller, '482916');
        $this->makeStaff('สมชาย', '4821', ['sales']);

        foreach (range(1, 5) as $i) {
            $last = $this->postJson($refundUrl, ['reason' => 'ลองคืน', 'pin' => '77318'.$i])->assertStatus(422);
        }
        $this->assertStringContainsString('ถูกล็อกชั่วคราว', $last->json('message'));
        $this->assertTrue($wallet->fresh()->isLocked());
        $this->postJson($refundUrl, ['reason' => 'ลองคืน', 'pin' => '482916'])->assertStatus(422);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertSame(5, WalletLog::where('wallet_id', $wallet->id)->where('action', 'pin_failed')->count());

        // PIN ไม่ค้างในบันทึก และไม่ถูกเก็บลงเซสชันตอนฟอร์มเด้งกลับ
        $this->from(route('pos.session.report', $this->session))->post($refundUrl, ['reason' => '', 'pin' => '482916'])->assertSessionHasErrors('reason');
        $this->assertArrayNotHasKey('pin', (array) session('_old_input'));
        foreach (WalletLog::all() as $log) {
            $this->assertStringNotContainsString('77318', json_encode($log->getAttributes()));
        }
    }

    public function test_only_the_shop_owner_account_can_use_the_owner_pin(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $this->walletWithPin($this->seller, '482916');
        $this->makeStaff('สมชาย', '4821', ['sales']);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->walletWithPin($admin, '135790');
        foreach (['482916', '135790'] as $pin) {
            $this->actingAs($admin)->postJson(route('pos.transactions.refund', $sale), ['reason' => 'ลองคืน', 'pin' => $pin])
                ->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        }
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertDontSee('name="pin"', false)->assertDontSee('ตั้ง PIN กระเป๋าเงิน');
        $this->assertSame(0, (int) Wallet::where('user_id', $this->seller->id)->value('failed_attempts'));
        $this->assertSame('completed', $sale->fresh()->status);
    }

    // ── คืนเงินสดเกินเงินในลิ้นชัก ───────────────────────────────────

    public function test_cash_refund_needs_enough_money_in_the_drawer_when_cash_is_managed(): void
    {
        $sale = $this->saleOf($this->cashierSale());
        $this->session->closeSession(600);
        $today = $this->openShift($this->device, $this->seller, 0);
        $url = route('pos.transactions.refund', $sale);

        $this->actingAs($this->seller)->postJson($url, ['reason' => 'ลูกค้าคืนของ'])->assertStatus(422)->assertJsonPath('code', 'CASH_NOT_ENOUGH');
        $this->assertSame(['completed', 0.0], [$sale->fresh()->status, $today->fresh()->expectedCash()]);

        $this->postJson(route('pos.session.cash', $today), ['type' => 'in', 'amount' => 100, 'reason' => 'เงินทอน'])->assertOk();
        $this->postJson($url, ['reason' => 'ลูกค้าคืนของ'])->assertOk();
        $this->assertEquals(0, $today->fresh()->expectedCash());
    }

    public function test_cash_refund_is_not_blocked_when_the_shop_does_not_manage_cash(): void
    {
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
        $sale = $this->saleOf($this->cashierSale());
        $this->session->closeSession(600);
        $this->openShift($this->device, $this->seller, 0);

        $this->actingAs($this->seller)->postJson(route('pos.transactions.refund', $sale), ['reason' => 'ลูกค้าคืนของ'])->assertOk();
    }

    // ── สินค้ามีตัวเลือก (สี/ขนาด) ────────────────────────────────────

    public function test_a_product_with_options_is_sold_as_the_chosen_option(): void
    {
        [$parent, $red, $black] = $this->shirtWithOptions();

        foreach (['cashierSale', 'terminalSale'] as $page) {
            $this->{$page}(['product' => $parent, 'quantity' => 2, 'total' => 200])
                ->assertStatus(422)->assertJsonPath('code', 'OPTION_REQUIRED')
                ->assertJsonPath('message', 'เสื้อยืดหน้าร้าน มีตัวเลือก กรุณาเลือกตัวเลือกสินค้า (สี/ขนาด)');
        }
        $this->assertSame([0, 2], [PosTransaction::count(), (int) $parent->fresh()->stock_quantity]);

        // ขายตัวเลือก → ราคาและสต็อกของตัวเลือกนั้น ยอดรวมของสินค้าหลักตามทัน
        $sale = $this->saleOf($this->cashierSale(['product' => $black, 'total' => 150]));
        $this->assertSame('เสื้อยืดหน้าร้าน (ดำ)', $sale->items()->first()->product_name);
        $this->assertSame([0, 1, 1], $this->stocks($black, $red, $parent));
        $this->terminalSale(['product' => $red, 'total' => 100])->assertOk();
        $this->assertSame([0, 0, 0], $this->stocks($black, $red, $parent));
        $this->assertSame('out_of_stock', $parent->fresh()->stock_status);

        $this->postJson(route('pos.transactions.refund', $sale), ['reason' => 'ลูกค้าคืนของ'])->assertOk();
        $this->assertSame([1, 0, 1], $this->stocks($black, $red, $parent));
        $this->assertSame('in_stock', $parent->fresh()->stock_status);
    }

    public function test_refund_of_an_old_option_leaves_the_stock_of_a_shirt_without_options_alone(): void
    {
        [$parent, $red, $black] = $this->shirtWithOptions();
        $sale = $this->saleOf($this->cashierSale(['product' => $black, 'total' => 150]));

        // ร้านเลิกใช้ตัวเลือก แล้วตั้งสต็อกของสินค้าหลักเอง
        $variants = app(ProductVariantService::class);
        $variants->sync($parent->fresh(), $variants->parsePayload(json_encode(['enabled' => false]), 100));
        $parent->refresh()->update(['stock_quantity' => 20, 'stock_status' => 'in_stock']);
        $this->assertFalse($parent->fresh()->hasVariantOptions());

        $this->postJson(route('pos.transactions.refund', $sale), ['reason' => 'ลูกค้าคืนของ'])->assertOk();
        $this->assertSame([20, 'in_stock'], [(int) $parent->fresh()->stock_quantity, $parent->fresh()->stock_status]);
    }

    public function test_scanning_the_code_of_the_main_product_finds_its_options(): void
    {
        [$parent, $red, $black] = $this->shirtWithOptions();
        $parent->update(['sku' => 'SHIRT-01', 'barcode' => '8850009998887']);
        $category = PosCategory::create(['store_id' => $this->store->id, 'name' => 'เสื้อ', 'slug' => 'c-'.uniqid(), 'is_active' => true, 'show_in_pos' => true]);
        $category->products()->attach($parent->id);
        $options = [$red->id, $black->id];
        $this->actingAs($this->seller);
        $found = fn (string $url, string $key = '') => collect($this->getJson($url)->assertOk()->json($key ?: null))->pluck('id')->all();

        foreach (['SHIRT-01', '8850009998887'] as $code) {
            $this->assertEqualsCanonicalizing($options, $found(route('pos.products.search', ['q' => $code])));
            $this->assertEqualsCanonicalizing($options, $found(route('seller.pos.search-products', ['q' => $code])));
            $this->assertEqualsCanonicalizing($options, $found('/pos/api/products/search?q='.$code, 'data'));
        }

        // หน้าขายได้รหัสของสินค้าหลักไปกับตัวเลือก ใช้จับคู่ตอนยิงบาร์โค้ด
        $this->assertSame(1, preg_match('/const productsData = (.*);\R/', $this->get($this->cashierUrl())->assertOk()->getContent(), $match));
        $rows = collect(json_decode($match[1], true))->keyBy('id');
        $this->assertSame(['shirt-01', '8850009998887'], $rows[$red->id]['parent_codes']);

        // ยอดรวมของสินค้าหลักค้างที่ 0 → ตัวเลือกที่ยังมีของต้องยังขายได้ในหมวด
        $parent->update(['stock_quantity' => 0, 'stock_status' => 'out_of_stock']);
        $this->assertEqualsCanonicalizing($options, $this->get($this->cashierUrl())->viewData('categories')->first()->products->modelKeys());
    }

    public function test_options_of_a_closed_product_are_not_offered(): void
    {
        [$parent] = $this->shirtWithOptions();
        $parent->update(['is_active' => false]);
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
        $this->actingAs($this->seller);

        $this->assertSame([$this->product->id], $this->get(route('seller.pos.terminal'))->assertOk()->viewData('products')->modelKeys());
        foreach ([[route('pos.products.search', ['q' => 'เสื้อยืด']), null], [route('seller.pos.search-products', ['q' => 'เสื้อยืด']), null], ['/pos/api/products/search?q=เสื้อยืด', 'data']] as [$url, $key]) {
            $this->assertSame([], $this->getJson($url)->assertOk()->json($key), $url);
        }
        $updated = collect($this->getJson('/pos/api/products/updated?since=2026-01-01')->assertOk()->json('data'))->where('name', '!=', $this->product->name);
        $this->assertSame([false], $updated->pluck('is_active')->unique()->values()->all());
    }

    public function test_sell_pages_and_search_list_the_options_not_the_parent(): void
    {
        [$parent, $red, $black] = $this->shirtWithOptions();
        $category = PosCategory::create(['store_id' => $this->store->id, 'name' => 'เสื้อ', 'slug' => 'c-'.uniqid(), 'is_active' => true, 'show_in_pos' => true]);
        $category->products()->attach([$parent->id, $this->product->id]);
        $options = [$red->id, $black->id];

        // หมวดของแคชเชียร์ผูกไว้กับสินค้าหลัก → แสดงตัวเลือกแทน
        $page = $this->actingAs($this->seller)->get($this->cashierUrl())->assertOk()->assertSee('เสื้อยืดหน้าร้าน (ดำ)');
        $this->assertEqualsCanonicalizing([...$options, $this->product->id], $page->viewData('categories')->first()->products->modelKeys());

        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
        $terminal = $this->get(route('seller.pos.terminal'))->assertOk();
        $this->assertEqualsCanonicalizing([...$options, $this->product->id], $terminal->viewData('products')->modelKeys());

        $found = fn (string $url, string $key = '') => collect($this->getJson($url)->assertOk()->json($key ?: null))->pluck('id')->all();
        $q = ['q' => 'เสื้อยืดหน้าร้าน'];
        $this->assertEqualsCanonicalizing($options, $found(route('pos.products.search', $q)));
        $this->assertEqualsCanonicalizing($options, $found(route('seller.pos.search-products', $q)));
        $this->assertEqualsCanonicalizing($options, $found('/pos/api/products/search?'.http_build_query($q), 'data'));
        $this->assertNotContains($parent->id, $found('/pos/api/products/all', 'data'));

        // เครื่องที่เก็บรายการไว้: สินค้าที่เพิ่งมีตัวเลือกต้องถูกบอกว่าเลิกขายที่แถวหลัก
        $updated = collect($this->getJson('/pos/api/products/updated?since=2026-01-01')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame([false, true], [$updated[$parent->id]['is_active'], $updated[$red->id]['is_active']]);
    }

    // ── เสียงเตือนออเดอร์บนหน้าเต็มจอ ────────────────────────────────

    public function test_order_alert_is_on_the_standalone_cashier_pages(): void
    {
        $pages = [
            'cashier' => $this->cashierUrl(),
            'open' => route('pos.session.open', ['device_code' => $this->makeDevice($this->store)->device_code]),
            'close' => route('pos.session.close', $this->session),
            'report' => route('pos.session.report', $this->session),
        ];

        foreach ($pages as $name => $url) {
            $html = $this->actingAs($this->seller)->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-seller-order-alert'), $name);
            $this->assertStringContainsString('[x-cloak] { display: none !important; }', $html, $name);
        }
    }

    // ── เลขประจำบิลบนหน้าจอ ─────────────────────────────────────────

    public function test_both_sell_pages_start_a_new_bill_after_the_cart_is_emptied(): void
    {
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);

        foreach ([$this->cashierUrl(), route('seller.pos.terminal')] as $url) {
            $html = $this->actingAs($this->seller)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('abandon()', $html);
            $this->assertSame(2, substr_count($html, 'this.startNewBill()'), $url);
        }
        $this->assertStringContainsString("lastSale?.duplicate ? 'บิลนี้บันทึกไว้แล้ว' : 'บันทึกการขายแล้ว'", $this->get($this->cashierUrl())->getContent());
    }

    public function test_admin_pos_report_skips_refunded_sales(): void
    {
        $this->cashierSale()->assertOk();
        $refunded = $this->saleOf($this->cashierSale());
        $this->postJson(route('pos.transactions.refund', $refunded), ['reason' => 'ลูกค้าคืนของ'])->assertOk();

        $service = app(UnifiedReportService::class);
        $dates = ['start' => now()->startOfDay(), 'end' => now()->endOfDay()];
        $call = fn (string $method) => (new \ReflectionMethod($service, $method))->invoke($service, $dates);

        $this->assertSame(1, $call('getPosStats')['total_transactions']);
        $this->assertEquals(100, $call('getSalesByDevice')[0]['total']);
        $this->assertEquals(100, $call('getPeakHours')[0]['revenue']);
        $this->assertEquals(100, $call('getPaymentMethodStats')[0]['total']);
    }

    // ── เงินเข้า-ออกลิ้นชัก (pos-14) ─────────────────────────────────

    public function test_cash_in_and_out_change_the_expected_cash(): void
    {
        $this->cashierSale()->assertOk();
        $move = fn (array $data) => $this->actingAs($this->seller)->postJson(route('pos.session.cash', $this->session), $data);

        $move(['type' => 'out', 'amount' => 150.25, 'reason' => 'ค่าน้ำแข็ง', 'client_ref' => 'a'])->assertOk()->assertJsonPath('expected_cash', 449.75);
        // กดซ้ำหลังเน็ตหลุด → รายการเดียว
        $move(['type' => 'out', 'amount' => 200, 'reason' => 'ค่าน้ำแข็ง', 'client_ref' => 'a'])->assertOk()
            ->assertJsonPath('expected_cash', 449.75)->assertJsonPath('message', 'หยิบเงินออก ฿150.25 บันทึกไว้แล้ว ไม่ได้บันทึกซ้ำ');
        $move(['type' => 'in', 'amount' => 50.25, 'reason' => 'แลกเงินทอน', 'client_ref' => 'b'])->assertOk()->assertJsonPath('expected_cash', 500);
        $this->assertSame(2, PosCashMovement::count());

        $move(['type' => 'out', 'amount' => 500.01, 'reason' => 'เกินที่มี'])->assertStatus(422)->assertJsonPath('code', 'CASH_NOT_ENOUGH');
        $move(['type' => 'out', 'amount' => 0, 'reason' => 'ศูนย์'])->assertStatus(422);
        $move(['type' => 'out', 'amount' => 10, 'reason' => ' '])->assertStatus(422);
        [$other] = $this->makeSellerWithStore();
        $this->actingAs($other)->postJson(route('pos.session.cash', $this->session), ['type' => 'out', 'amount' => 1, 'reason' => 'ร้านอื่น'])->assertForbidden();

        $clerk = $this->makeStaff('สมชาย', '4821', ['sales']);
        $this->clock($clerk, 'in', '4821');
        $move(['type' => 'out', 'amount' => 10, 'reason' => 'ไม่มีสิทธิ์'])->assertForbidden();
        // ร้านเลิกใช้ PIN พนักงาน = บัญชีร้านใช้เครื่องเองเหมือนเดิม
        $clerk->update(['is_active' => false]);

        $this->get(route('pos.session.close', $this->session))->assertOk()->assertSeeInOrder(['ใส่เงินเข้า', '฿50.25', 'หยิบเงินออก', '฿150.25', '฿500.00']);
        $this->post(route('pos.session.close.post', $this->session), ['closing_cash' => 500])->assertRedirect();
        $this->assertEquals([500, 0], [(float) $this->session->fresh()->expected_cash, (float) $this->session->fresh()->cash_difference]);
        $move(['type' => 'in', 'amount' => 10, 'reason' => 'หลังปิดกะ'])->assertStatus(422)->assertJsonPath('code', 'SESSION_CLOSED');
        $this->get(route('pos.session.report', $this->session))->assertOk()->assertSee('ค่าน้ำแข็ง')->assertSee('แลกเงินทอน');
    }

    // ── หน้าจอ (pos-19, pos-21, IDOR) ───────────────────────────────

    public function test_cashier_and_customer_screens_do_not_promise_pv_or_points(): void
    {
        $category = PosCategory::create(['store_id' => $this->store->id, 'name' => 'ทั่วไป', 'slug' => 'c-'.uniqid(), 'is_active' => true, 'show_in_pos' => true]);
        $category->products()->attach($this->product->id);

        $cashier = $this->actingAs($this->seller)->get(route('pos.cashier', ['device_code' => $this->device->device_code]))->assertOk()
            ->assertSee('ได้รับเงินแล้ว')->assertSee('บิลกะนี้ / คืนเงิน');
        $display = $this->get(route('pos.customer-display', ['device_code' => $this->device->device_code]))->assertOk();

        foreach ([$cashier, $display] as $page) {
            $page->assertDontSee(' pts')->assertDontSee('cartPV')->assertDontSee('totalPv')->assertDontSee('คะแนน');
        }
    }

    public function test_owner_with_two_store_rows_uses_the_same_store_on_every_pos_page(): void
    {
        $newer = VendorStore::create([
            'user_id' => $this->seller->id, 'store_name' => 'ร้านแถวใหม่', 'store_slug' => 'newer-'.uniqid(),
            'status' => 'active', 'is_active' => true, 'subscription_status' => 'active',
        ]);
        PosSetting::create(['store_id' => $newer->id, 'require_cash_management' => false]);

        $this->actingAs($this->seller)->get(route('seller.pos.terminal'))->assertOk()->assertSee('ร้านแถวใหม่');
        $this->assertSame($newer->id, (int) PosDevice::where('device_name', 'Web POS - '.$this->seller->name)->sole()->store_id);
    }

    public function test_another_shop_cannot_use_our_device_shift_or_products(): void
    {
        [$other, $otherStore] = $this->makeSellerWithStore();
        $other->forceFill(['kyc_status' => 'approved'])->save();
        $device = $this->makeDevice($otherStore);
        $shift = $this->openShift($device, $other, 0);

        foreach (['cashierSale', 'terminalSale'] as $page) {
            // เครื่อง+กะของเรา · สินค้าของเราผ่านเครื่องเขา · กะของเครื่องอื่น
            $this->{$page}(['as' => $other])->assertForbidden();
            $this->{$page}(['as' => $other, 'device' => $device, 'session' => $shift])->assertForbidden()->assertJsonPath('code', 'NOT_YOUR_STORE');
            $this->{$page}(['as' => $other, 'device' => $device])->assertForbidden();
        }
        foreach (['pos.session.report', 'pos.session.close', 'seller.pos.sessions.show'] as $route) {
            $this->actingAs($other)->get(route($route, $this->session))->assertForbidden();
        }
        $this->assertSame(0, PosTransaction::count());
        $this->assertSame(10, (int) $this->product->fresh()->stock_quantity);
    }

    public function test_a_suspended_shop_cannot_sell_but_can_still_close_its_shift(): void
    {
        $this->store->update(['status' => 'suspended']);

        // หน้าขายหน้าร้านถูก middleware กันอยู่แล้ว — หน้าแคชเชียร์ต้องกันเหมือนกัน
        $this->cashierSale()->assertForbidden()->assertJsonPath('code', 'STORE_SUSPENDED');
        $this->terminalSale()->assertForbidden();
        $this->assertSame(0, PosTransaction::count());

        $this->post(route('pos.session.close.post', $this->session), ['closing_cash' => 500])->assertRedirect();
        $this->assertFalse($this->session->fresh()->isOpen());
    }

    // ── ตัวช่วย ─────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $o */
    private function cashierSale(array $o = []): TestResponse
    {
        [$quantity, $total] = $this->totals($o);

        return $this->actingAs($o['as'] ?? $this->seller)->postJson(route('pos.checkout'), array_filter([
            'device_id' => ($o['device'] ?? $this->device)->id,
            'session_id' => ($o['session'] ?? $this->session)->id,
            'items' => [['product_id' => ($o['product'] ?? $this->product)->id, 'quantity' => $quantity, 'price' => 100]],
            'payment_method' => $o['method'] ?? 'cash',
            'amount_paid' => $o['paid'] ?? $total,
            'total_amount' => $total,
            'discount_percentage' => $o['discount_percentage'] ?? null,
            'client_sale_id' => $o['client_sale_id'] ?? null,
            'payment_confirmed' => $o['payment_confirmed'] ?? null,
        ], fn ($value) => $value !== null));
    }

    /** @param  array<string, mixed>  $o */
    private function terminalSale(array $o = []): TestResponse
    {
        [$quantity, $total] = $this->totals($o);

        return $this->actingAs($o['as'] ?? $this->seller)->postJson(route('seller.pos.create-transaction'), array_filter([
            'device_id' => ($o['device'] ?? $this->device)->id,
            'session_id' => ($o['session'] ?? $this->session)->id,
            'items' => [['product_id' => ($o['product'] ?? $this->product)->id, 'quantity' => $quantity, 'unit_price' => 100, 'discount' => 0]],
            'subtotal' => 100 * $quantity,
            'payment_method' => $o['method'] ?? 'cash',
            'payment_amount' => $o['paid'] ?? $total,
            'total_amount' => $total,
            'discount_amount' => $o['discount_amount'] ?? 0,
            'client_sale_id' => $o['client_sale_id'] ?? null,
            'payment_confirmed' => $o['payment_confirmed'] ?? null,
        ], fn ($value) => $value !== null));
    }

    /**
     * @param  array<string, mixed>  $o
     * @return array{0: int, 1: float|int|null}
     */
    private function totals(array $o): array
    {
        $quantity = $o['quantity'] ?? 1;

        return [$quantity, array_key_exists('total', $o) ? $o['total'] : 100 * $quantity];
    }

    private function saleOf(TestResponse $response): PosTransaction
    {
        return PosTransaction::findOrFail($response->assertOk()->json('transaction.id'));
    }

    /** @param  array<string, mixed>  $overrides */
    private function makeSale(array $overrides = []): PosTransaction
    {
        return PosTransaction::create($overrides + [
            'pos_device_id' => $this->device->id, 'pos_session_id' => $this->openShift($this->makeDevice($this->store), $this->seller, 0)->id,
            'store_id' => $this->store->id, 'user_id' => $this->seller->id, 'subtotal' => 1, 'total_amount' => 1, 'amount_paid' => 1, 'payment_method' => 'cash',
        ]);
    }

    private function cashierUrl(): string
    {
        return route('pos.cashier', ['device_code' => $this->device->device_code]);
    }

    private function walletWithPin(User $user, string $pin): Wallet
    {
        $wallet = Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $wallet->setPIN($pin);

        return $wallet->fresh();
    }

    /**
     * เสื้อ 2 สี: แดง 100 บาท 1 ตัว · ดำ 150 บาท 1 ตัว
     *
     * @return array{0: Product, 1: Product, 2: Product} สินค้าหลัก, แดง, ดำ
     */
    private function shirtWithOptions(): array
    {
        $parent = $this->makeProduct($this->seller, $this->store, [
            'name' => 'เสื้อยืดหน้าร้าน', 'price' => 100, 'store_price' => 100, 'stock_quantity' => 0, 'track_inventory' => true,
        ]);
        $variants = app(ProductVariantService::class);
        $variants->sync($parent, $variants->parsePayload(json_encode([
            'enabled' => true,
            'options' => [['name' => 'สี', 'values' => ['แดง', 'ดำ']]],
            'rows' => [
                ['values' => ['แดง'], 'price' => 100, 'stock' => 1, 'active' => true],
                ['values' => ['ดำ'], 'price' => 150, 'stock' => 1, 'active' => true],
            ],
        ], JSON_UNESCAPED_UNICODE), 100));
        $option = fn (string $label) => Product::where('parent_product_id', $parent->id)->where('variant_label', $label)->firstOrFail();

        return [$parent->fresh(), $option('แดง'), $option('ดำ')];
    }

    /** @return array<int, int> */
    private function stocks(Product ...$products): array
    {
        return array_map(fn (Product $product) => (int) $product->fresh()->stock_quantity, $products);
    }

    private function makeDevice(VendorStore $store): PosDevice
    {
        return PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'tablet',
            'subscription_status' => 'active', 'is_active' => true,
        ]);
    }

    private function openShift(PosDevice $device, User $user, float $cash): PosSession
    {
        return PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $user->id, 'status' => 'open', 'opened_at' => now(), 'opening_cash' => $cash,
        ])->fresh();
    }

    private function clock(PosStaffAssignment $staff, string $action, string $pin): void
    {
        $this->actingAs($this->seller)->postJson(route('pos.api.staff.clock'), [
            'device_id' => $this->device->id, 'staff_id' => $staff->id, 'action' => $action, 'pin' => $pin,
        ])->assertOk();
    }

    /** @param  array<int, string>  $permissions */
    private function makeStaff(string $name, string $pin, array $permissions): PosStaffAssignment
    {
        $department = Department::firstOrCreate(['store_id' => $this->store->id, 'name' => 'ทั่วไป'], ['code' => 'D-'.uniqid(), 'is_active' => true]);
        $position = Position::firstOrCreate(
            ['store_id' => $this->store->id, 'title' => 'พนักงาน'],
            ['code' => 'P-'.uniqid(), 'department_id' => $department->id, 'is_active' => true],
        );
        $code = 'EMP-'.uniqid();
        $employee = Employee::create([
            'store_id' => $this->store->id, 'employee_id' => $code, 'first_name' => 'Test', 'last_name' => 'Staff',
            'first_name_th' => $name, 'last_name_th' => 'ใจดี', 'department_id' => $department->id, 'position_id' => $position->id,
            'hire_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => 0,
        ]);

        return PosStaffAssignment::create([
            'store_id' => $this->store->id, 'employee_id' => $employee->id, 'staff_code' => $code, 'pin_code' => $pin,
            'pos_permissions' => $permissions, 'is_active' => true,
        ]);
    }
}
