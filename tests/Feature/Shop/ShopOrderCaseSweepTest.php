<?php

namespace Tests\Feature\Shop;

use App\Exceptions\ShopException;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\ShopOrderCase;
use App\Models\User;
use App\Services\Shop\SellerOrderService;
use App\Services\Shop\ShopOrderCaseService;
use App\Support\Shop\StoreHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\RunsDataMigrations;
use Tests\Feature\Shop\Concerns\BuildsDeclineWorld;
use Tests\TestCase;

/**
 * ⚖️ ร้านไม่กดรับออเดอร์ที่จ่ายแล้ว + ร้านชี้แจง (2026-12-23) — ต้องใช้ MySQL
 *
 * - ร้าน e-commerce: ครบ 60 นาทีที่ร้านเปิด → เปิดเรื่อง แจ้งร้านครั้งเดียว ออเดอร์ไม่ถูกยกเลิก · แยกตามร้านในออเดอร์ · ออเดอร์เก่าไม่เกี่ยว
 * - ไม่เปิดเรื่อง: ร้านปิด/พัก · กลางคืนของร้านที่ไม่ตั้งเวลา · แอดมินเปลี่ยนสถานะเอง · สินค้าของแพลตฟอร์มเอง
 * - 1 ออเดอร์ 1 ร้าน ลดดาวได้ครั้งเดียว ไม่ว่าร้านจะชี้แจงก่อนหรือหลังปฏิเสธ
 * - ตลาดไทยพร้อม: ระบบยกเลิกเพราะร้านไม่รับ → เปิดเรื่อง
 * - ร้านเขียนเหตุผลได้ครั้งเดียว เฉพาะเรื่องของตัวเอง ก่อนแอดมินตัดสิน · ครบ 24 ชม. เข้าคิวแอดมินเอง
 */
#[Group('shop')]
class ShopOrderCaseSweepTest extends TestCase
{
    use BuildsDeclineWorld;
    use RefreshDatabase;
    use RunsDataMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Cache::flush();
        // เที่ยงวันพุธ: ร้านที่ตั้งเวลา 09:00-18:00 เปิดอยู่
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $this->declineWorld();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function sweep(): void
    {
        Cache::flush();
        $this->artisan('shop-cases:sweep')->assertSuccessful();
    }

    /**
     * @return array<string, array{open: bool, from: string, to: string}>
     */
    private function hours(string $from, string $to): array
    {
        return array_fill_keys(StoreHours::DAYS, ['open' => true, 'from' => $from, 'to' => $to]);
    }

    public function test_not_accepted_opens_at_sixty_minutes_and_the_shop_is_told_once(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);

        $this->travel(59)->minutes();
        $this->sweep();
        $this->assertSame(0, ShopOrderCase::count(), '59 นาที');

        $this->travel(1)->minutes();
        $this->sweep();
        $case = $this->caseOf($order);
        $this->assertSame([ShopOrderCase::KIND_NOT_ACCEPTED, ShopOrderCase::STATUS_WAITING_REASON, 60, null, 'system'], [
            $case->kind, $case->status, (int) $case->waited_minutes, $case->reason_code, $case->channel,
        ]);
        $this->assertSame(['paid', 'paid'], [$order->fresh()->status, $order->fresh()->payment_status], 'ออเดอร์ไม่ถูกยกเลิก');

        $this->travel(5)->minutes();
        $this->sweep();
        $this->assertSame(1, ShopOrderCase::count());
        $this->assertSame(1, $this->noticeCount($seller, 'shop_order_case'));
        $notice = $this->lastNotice($seller, 'shop_order_case');
        $this->assertSame(['reason_needed', 'shop', $order->id, $case->id], [
            $notice->data['event'], $notice->data['source'], $notice->data['order_id'], $notice->data['case_id'],
        ]);
        $this->assertStringContainsString('24 ชั่วโมง', $notice->message);
    }

    public function test_accepting_late_keeps_the_case_and_records_the_minutes(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $accepted = $this->paidOrder($seller, $store);
        app(SellerOrderService::class)->perform($accepted, $seller, 'confirm');

        $this->travel(61)->minutes();
        $this->sweep();
        $this->assertSame([(int) $order->id], ShopOrderCase::pluck('source_id')->map(fn ($id) => (int) $id)->all(), 'ร้านรับทันเวลา = ไม่เปิดเรื่อง');

        $this->travel(19)->minutes();
        app(SellerOrderService::class)->perform($order->fresh(), $seller, 'confirm');
        $case = $this->caseOf($order);
        $this->assertSame([80, ShopOrderCase::STATUS_WAITING_REASON], [(int) $case->accepted_after_minutes, $case->status]);
    }

    public function test_closed_hours_do_not_count_and_a_shop_that_is_closed_now_is_left_alone(): void
    {
        [$seller, $store] = $this->onlineShop(['opening_hours' => $this->hours('09:00', '18:00')]);
        // ลูกค้าจ่ายตอน 03:00 ร้านเปิด 09:00 → ครบ 60 นาทีตอน 10:00
        $order = $this->paidOrder($seller, $store, null, ['paid_at' => now()->setTime(3, 0)]);
        Order::whereKey($order->id)->update(['created_at' => now()->setTime(3, 0)]);

        $this->travelTo(now()->setTime(9, 59));
        $this->sweep();
        $this->assertSame(0, ShopOrderCase::count(), 'ร้านเพิ่งเปิดได้ 59 นาที');

        [$closedSeller, $closedStore] = $this->onlineShop(['opening_hours' => $this->hours('20:00', '22:00')]);
        $closed = $this->paidOrder($closedSeller, $closedStore, null, ['paid_at' => now()->subHours(3)]);

        $this->travelTo(now()->setTime(10, 0));
        $this->sweep();
        $case = $this->caseOf($order);
        $this->assertSame(420, (int) $case->waited_minutes, 'ลูกค้ารอจริง 7 ชั่วโมง (เกณฑ์เปิดเรื่องนับเฉพาะเวลาที่ร้านเปิด)');
        $this->assertStringContainsString('7 ชม.', $this->lastNotice($seller, 'shop_order_case')->message);
        $this->assertSame(0, ShopOrderCase::where('source_id', $closed->id)->count(), 'ร้านปิดอยู่ = ยังไม่นับ');

        // ร้านมากดรับ → ตัวเลขสองตัวบนหน้าแอดมินต้องไม่ขัดกัน (ลูกค้ารอ ≤ รับหลังลูกค้าจ่าย)
        $this->travel(5)->minutes();
        app(SellerOrderService::class)->perform($order->fresh(), $seller, 'confirm');
        $this->actingAs($this->admin())->get(route('admin.shop-order-cases.show', $case))->assertOk()
            ->assertSee('7 ชม.')->assertSee('รวมช่วงที่ร้านปิด')->assertSee('ร้านกดรับหลังลูกค้าจ่าย 7 ชม. 5 นาที');
    }

    public function test_night_orders_of_a_shop_without_hours_are_counted_from_the_morning(): void
    {
        [$seller, $store] = $this->onlineShop();
        $this->travelTo(now()->setTime(23, 0));
        $order = $this->paidOrder($seller, $store);

        foreach ([now()->addDay()->setTime(0, 1), now()->addDay()->setTime(8, 59)] as $at) {
            $this->travelTo($at);
            $this->sweep();
            $this->assertSame(0, ShopOrderCase::count(), $at->format('H:i'));
        }

        $this->travelTo(now()->setTime(9, 0));
        $this->sweep();
        $this->assertSame(600, (int) $this->caseOf($order)->waited_minutes);
    }

    public function test_a_short_pause_stops_the_clock_but_does_not_reset_it(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $sweepAt = function (int $minute, bool $accepting) use ($order, $store): int {
            $this->travelTo($order->paid_at->copy()->addMinutes($minute));
            $store->newQuery()->whereKey($store->id)->update(['accepting_orders' => $accepting]);
            $this->artisan('shop-cases:sweep')->assertSuccessful(); // ไม่ล้างแคช: เวลาพักจดไว้ในแคช

            return ShopOrderCase::count();
        };

        // เปิด 40 นาที พัก 10 นาที เปิดต่อ 19 นาที = 59
        $this->assertSame([0, 0, 0, 0], [$sweepAt(40, false), $sweepAt(45, false), $sweepAt(50, true), $sweepAt(69, true)]);
        $this->assertSame(1, $sweepAt(70, true));
        $this->assertSame(70, (int) $this->caseOf($order)->waited_minutes);
    }

    public function test_paused_time_is_not_blamed_on_the_shop_when_reminders_are_off(): void
    {
        Setting::set('voice_alerts.accept_reminders_enabled', '0', 'boolean', 'voice_alerts');
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);

        // ร้านพักนาทีที่ 5-58 · ตัวตรวจรันทุก 5 นาที เห็นร้านพักตั้งแต่ออเดอร์ยังไม่ครบ 60 นาที
        for ($minute = 5; $minute <= 110; $minute += 5) {
            $this->travelTo($order->paid_at->copy()->addMinutes($minute));
            $store->newQuery()->whereKey($store->id)->update(['accepting_orders' => $minute >= 58]);
            $this->artisan('voice-alerts:remind-unaccepted')->assertSuccessful();
            $this->artisan('shop-cases:sweep')->assertSuccessful();
        }
        $this->assertSame(0, ShopOrderCase::count(), 'ร้านเปิดจริงแค่ 5 + 50 นาที');

        $this->travel(5)->minutes();
        $this->artisan('shop-cases:sweep')->assertSuccessful();
        $this->assertSame(1, ShopOrderCase::count());
    }

    public function test_an_order_the_admin_moved_to_processing_is_not_blamed_on_the_shop(): void
    {
        [$seller, $store] = $this->onlineShop();
        [$other, $otherStore] = $this->onlineShop();
        $single = $this->paidOrder($seller, $store);
        $multi = $this->makeOrder($this->makeBuyer(), [
            ['product' => $this->makeProduct($seller, $store), 'qty' => 1],
            ['product' => $this->makeProduct($other, $otherStore), 'qty' => 1],
        ], ['status' => 'paid', 'payment_status' => 'paid', 'payment_method' => 'wallet', 'paid_at' => now()]);

        $this->actingAs($this->admin());
        foreach ([$single, $multi] as $order) {
            $this->post(route('admin.ecommerce.orders.status.update', $order), ['status' => 'processing'])->assertSessionHas('success');
            $this->assertSame(['processing', 'pending'], [$order->fresh()->status, OrderItem::where('order_id', $order->id)->value('status')]);
        }

        $this->travel(65)->minutes();
        $this->sweep();
        $this->assertSame(0, ShopOrderCase::count());

        // อีกร้านในออเดอร์กดรับแล้ว → ร้านที่เหลือยังต้องรับ
        app(SellerOrderService::class)->perform($multi->fresh(), $other, 'confirm');
        $this->sweep();
        $this->assertSame([(int) $multi->id, (int) $seller->id], [(int) ShopOrderCase::sole()->source_id, (int) ShopOrderCase::sole()->seller_user_id]);
    }

    public function test_platform_products_open_no_case_and_a_seller_without_a_store_is_named(): void
    {
        [$official, $officialStore] = $this->onlineShop();
        $official->forceFill(['email' => config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com')])->save();
        [$legacy, $legacyStore] = $this->onlineShop();
        $legacy->forceFill(['name' => 'สมชาย ขายดี'])->save();
        $this->paidOrder($official, $officialStore, null, ['store_id' => null]);
        $order = $this->paidOrder($legacy, $legacyStore, null, ['store_id' => null]);
        $officialStore->delete();
        $legacyStore->delete();

        $this->travel(60)->minutes();
        $this->sweep();
        $case = ShopOrderCase::sole();
        $this->assertSame([(int) $order->id, null], [(int) $case->source_id, $case->vendor_store_id]);

        $this->travel(24)->hours();
        $this->sweep();
        $this->actingAs($this->admin());
        $this->get(route('admin.shop-order-cases.index', ['q' => 'สมชาย']))->assertOk()
            ->assertSee('ผู้ขาย สมชาย ขายดี (ไม่มีหน้าร้าน)')->assertDontSee('ร้านที่ลบไปแล้ว');
        $this->get(route('admin.shop-order-cases.show', $case))->assertOk()->assertSee('ไม่มีหน้าร้าน จึงลดดาวไม่ได้')
            ->assertDontSee('value="penalize"', false)->assertDontSee('ลดซ้ำไม่ได้');
        $this->post(route('admin.shop-order-cases.decide', $case), ['decision' => 'warn', 'admin_note' => 'รับออเดอร์ให้ไวขึ้น'])->assertSessionHas('success');
    }

    public function test_multi_seller_orders_open_one_case_per_late_shop_only(): void
    {
        [$late, $lateStore] = $this->onlineShop();
        [$fast, $fastStore] = $this->onlineShop();
        $order = $this->makeOrder($this->makeBuyer(), [
            ['product' => $this->makeProduct($late, $lateStore, ['price' => 70]), 'qty' => 1],
            ['product' => $this->makeProduct($fast, $fastStore, ['price' => 30]), 'qty' => 1],
        ], ['status' => 'processing', 'payment_status' => 'paid', 'payment_method' => 'wallet', 'paid_at' => now()]);
        OrderItem::where('order_id', $order->id)->where('seller_id', $fast->id)->update(['status' => 'processing']);

        $this->travel(60)->minutes();
        $this->sweep();

        $case = $this->caseOf($order);
        $this->assertSame([(int) $late->id, (int) $lateStore->id, 70.0], [(int) $case->seller_user_id, (int) $case->vendor_store_id, (float) $case->amount]);
    }

    public function test_old_unpaid_cancelled_and_cod_orders_are_ignored(): void
    {
        [$seller, $store] = $this->onlineShop();
        $old = $this->paidOrder($seller, $store, null, ['paid_at' => now()->subDays(3)]);
        Order::whereKey($old->id)->update(['created_at' => now()->subDays(3)]);
        $this->paidOrder($seller, $store, null, ['status' => 'pending', 'payment_status' => 'pending', 'paid_at' => null]);
        $this->paidOrder($seller, $store, null, ['status' => 'cancelled']);
        $this->paidOrder($seller, $store, null, ['payment_method' => 'cod', 'payment_status' => 'pending', 'paid_at' => null]);

        $this->travel(2)->hours();
        $this->sweep();
        $this->assertSame(0, ShopOrderCase::count());

        // ยังไม่ตั้งวันเริ่มระบบ = ไม่เปิดเรื่องเลย
        $this->paidOrder($seller, $store);
        Setting::set('shop_cases.started_at', '', 'string', 'shop_cases');
        $this->travel(2)->hours();
        $this->sweep();
        $this->assertSame(0, ShopOrderCase::count());
    }

    public function test_rollout_migration_sets_the_start_once(): void
    {
        Setting::query()->where('key', 'like', '%shop_cases%')->orWhere('group', 'shop_cases')->delete();
        Cache::flush();
        $this->runDataMigration('2026_12_23_190100_start_shop_order_cases.php');
        Cache::flush();
        $first = Setting::get('shop_cases.started_at');
        $this->assertNotEmpty($first);

        $this->travel(3)->hours();
        $this->runDataMigration('2026_12_23_190100_start_shop_order_cases.php');
        Cache::flush();
        $this->assertSame((string) $first, (string) Setting::get('shop_cases.started_at'));
    }

    public function test_fresh_market_order_the_shop_never_accepted_opens_a_case_and_still_refunds(): void
    {
        $shop = $this->freshShop();
        $buyer = $this->verified($this->makeBuyer(500));
        $order = $this->freshOrder($shop, $buyer);
        $minutes = max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30));

        $this->travel($minutes + 1)->minutes();
        $this->artisan('fresh-market:sweep-orders')->assertSuccessful();
        $this->artisan('fresh-market:sweep-orders')->assertSuccessful();

        $this->assertSame([FreshMarketOrder::STATUS_CANCELLED, 'refunded', 500.0], [$order->fresh()->order_status, $order->fresh()->payment_status, $this->balanceOf($buyer)]);
        $case = $this->caseOf($order);
        $this->assertSame([ShopOrderCase::KIND_NOT_ACCEPTED, ShopOrderCase::STATUS_WAITING_REASON, 100.0], [$case->kind, $case->status, (float) $case->amount]);
        $this->assertSame(1, $this->noticeCount($shop->user_id, 'shop_order_case'));
        $this->assertSame('fresh-market', $this->lastNotice($shop->user_id, 'shop_order_case')->data['source']);
    }

    public function test_no_reason_for_twenty_four_hours_goes_to_the_admin_queue(): void
    {
        [$seller, $store] = $this->onlineShop();
        $admin = $this->admin();
        $order = $this->paidOrder($seller, $store);
        $this->travel(60)->minutes();
        $this->sweep();
        $this->assertSame(0, $this->noticeCount($admin, 'shop_order_case'), 'ร้านยังอยู่ในเวลาชี้แจง');

        $this->travel(23)->hours();
        $this->sweep();
        $this->assertSame(ShopOrderCase::STATUS_WAITING_REASON, $this->caseOf($order)->status);

        $this->travel(1)->hours();
        $this->sweep();
        $case = $this->caseOf($order);
        $this->assertSame([ShopOrderCase::STATUS_OPEN, 'ร้านไม่ชี้แจง'], [$case->status, $case->reasonLabel()]);
        $this->assertSame(1, $this->noticeCount($admin, 'shop_order_case'));
        $this->assertSame('admin_review', $this->lastNotice($admin, 'shop_order_case')->data['event']);

        // เข้าคิวแล้วร้านยังเขียนได้จนกว่าแอดมินจะตัดสิน · แอดมินไม่โดนแจ้งซ้ำ
        app(ShopOrderCaseService::class)->giveReason((int) $case->id, $seller, 'technical', null);
        $this->sweep();
        $this->assertSame(['technical', 1], [$case->fresh()->reason_code, $this->noticeCount($admin, 'shop_order_case')]);
    }

    public function test_declining_an_order_that_is_already_waiting_for_a_reason_keeps_one_case(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $this->travel(60)->minutes();
        $this->sweep();

        app(SellerOrderService::class)->perform($order->fresh(), $seller, 'cancel', ['reason_code' => 'out_of_stock', 'channel' => 'web']);

        $case = $this->caseOf($order);
        $this->assertSame([ShopOrderCase::KIND_DECLINED, ShopOrderCase::STATUS_OPEN, 'out_of_stock'], [$case->kind, $case->status, $case->reason_code]);
    }

    public function test_explaining_first_and_then_declining_is_still_one_case(): void
    {
        [$seller, $store] = $this->onlineShop();
        $same = $this->paidOrder($seller, $store);
        $different = $this->paidOrder($seller, $store);
        $silent = $this->paidOrder($seller, $store);
        $this->travel(60)->minutes();
        $this->sweep();
        $ids = ShopOrderCase::pluck('id', 'source_id');
        $openedAt = now()->copy();

        Sanctum::actingAs($seller);
        foreach ([[$same, 'out_of_stock'], [$different, 'technical']] as [$order, $code]) {
            $this->postJson("/api/v1/seller/order-cases/{$ids[$order->id]}/reason", ['reason_code' => $code])->assertOk();
        }
        // ใบที่สาม: ไม่ชี้แจงจนครบ 24 ชม. เข้าคิวแอดมินแล้วค่อยปฏิเสธ
        $this->travel(24)->hours();
        $this->sweep();
        $this->assertSame(ShopOrderCase::STATUS_OPEN, $this->caseOf($silent)->status);

        foreach ([$same, $different, $silent] as $order) {
            $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'cancel', 'reason_code' => 'out_of_stock'])->assertOk();
            $case = $this->caseOf($order); // sole() = มีเรื่องเดียว
            $this->assertSame([(int) $ids[$order->id], ShopOrderCase::KIND_DECLINED, ShopOrderCase::STATUS_OPEN, 'out_of_stock', 'app'], [
                (int) $case->id, $case->kind, $case->status, $case->reason_code, $case->channel,
            ]);
            $this->assertSame('refunded', $order->fresh()->payment_status);
        }

        // เหตุผลเดิม = ไม่พูดซ้ำ · คนละเหตุผล = แอดมินเห็นทั้งสอง · คิวแอดมินนับจากตอนที่เรื่องเข้าคิวครั้งแรก
        $this->assertSame('สินค้าหมด', $this->caseOf($same)->reasonDisplay());
        $this->assertSame('สินค้าหมด - ชี้แจงก่อนยกเลิก: ระบบหรืออุปกรณ์ขัดข้อง', $this->caseOf($different)->reasonDisplay());
        $this->assertTrue($this->caseOf($same)->opened_at->equalTo($openedAt->startOfSecond()));
    }

    public function test_one_order_never_costs_the_shop_stars_twice(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $this->travel(60)->minutes();
        $this->sweep();
        $first = $this->caseOf($order);
        $service = app(ShopOrderCaseService::class);
        $service->giveReason((int) $first->id, $seller, 'too_busy', null);
        $admin = $this->admin();
        $service->decide((int) $first->id, $admin, 'penalize', 1, 'ปล่อยลูกค้ารอ');

        // ตัดสินไปแล้วร้านค่อยปฏิเสธ → เป็นเรื่องใหม่ให้แอดมินเห็น แต่ลดดาวซ้ำไม่ได้
        app(SellerOrderService::class)->perform($order->fresh(), $seller, 'cancel', ['reason_code' => 'out_of_stock', 'channel' => 'web']);
        $second = ShopOrderCase::where('source_id', $order->id)->where('kind', ShopOrderCase::KIND_DECLINED)->sole();
        $rating = fn () => [(float) $store->fresh()->rating_average, (int) $store->fresh()->rating_count];
        $this->assertSame([1.0, 1], $rating());

        Sanctum::actingAs($admin, ['admin']);
        $url = "/api/admin/approvals/shop-order-cases/{$second->id}";
        $this->getJson($url)->assertOk()->assertJsonPath('data.rating.penalty_options', [])->assertJsonPath('data.actions.can_decide', true);
        $this->postJson("{$url}/decide", ['decision' => 'penalize', 'penalty_stars' => 1, 'admin_note' => 'ซ้ำ'])
            ->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_PENALIZED');
        $this->actingAs($admin)->get(route('admin.shop-order-cases.show', $second))->assertOk()
            ->assertSee('ลดซ้ำไม่ได้')->assertDontSee('value="penalize"', false);
        $this->assertSame([[1.0, 1], ShopOrderCase::STATUS_OPEN], [$rating(), $second->fresh()->status]);

        // คืนดาวเรื่องแรกก่อน → เรื่องที่สองลดได้ แล้วเรื่องแรกลดซ้ำไม่ได้
        $service->void((int) $first->id, $admin);
        $service->decide((int) $second->id, $admin, 'penalize', 2, 'ของมีแต่ไม่ขาย');
        $this->assertSame([2.0, 1], $rating());
        try {
            $service->decide((int) $first->id, $admin, 'penalize', 1, 'ซ้ำ');
            $this->fail('ออเดอร์เดียวลดดาวสองครั้งไม่ได้');
        } catch (ShopException $e) {
            $this->assertSame('ALREADY_PENALIZED', $e->errorCode);
        }
        $service->decide((int) $first->id, $admin, 'warn', null, 'ตักเตือนได้');
        $this->assertSame([2.0, 1], $rating());
    }

    public function test_many_new_cases_reach_admins_as_one_notice(): void
    {
        $admin = $this->admin();
        [, $store] = $this->onlineShop();
        foreach (range(1, 3) as $ignored) {
            $this->makeCase($store);
        }

        $this->sweep();
        $this->sweep();

        $this->assertSame(1, $this->noticeCount($admin, 'shop_order_case'));
        $this->assertStringContainsString('มี 3 เรื่อง', $this->lastNotice($admin, 'shop_order_case')->message);
    }

    // =====================================================
    // ร้านเขียนเหตุผล (เว็บ + แอป)
    // =====================================================

    public function test_seller_writes_the_reason_once_and_only_for_own_cases(): void
    {
        [$seller, $store] = $this->onlineShop();
        [$other] = $this->onlineShop();
        $case = $this->makeCase($store, ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED, 'status' => ShopOrderCase::STATUS_WAITING_REASON, 'reason_code' => null, 'reason_given_at' => null, 'opened_at' => null]);
        $url = "/api/v1/seller/order-cases/{$case->id}/reason";

        Sanctum::actingAs($other);
        $this->postJson($url, ['reason_code' => 'technical'])->assertStatus(404)->assertJsonPath('code', 'CASE_NOT_FOUND');
        $this->getJson('/api/v1/seller/order-cases')->assertOk()->assertJsonCount(0, 'data.cases')->assertJsonPath('data.needs_reason_count', 0);

        Sanctum::actingAs($seller);
        $this->getJson('/api/v1/seller/order-cases?filter=needs_reason')->assertOk()
            ->assertJsonPath('data.needs_reason_count', 1)
            ->assertJsonPath('data.cases.0.id', $case->id)
            ->assertJsonPath('data.cases.0.can_give_reason', true)
            ->assertJsonPath('data.cases.0.source', 'shop')
            ->assertJsonPath('data.reasons.0.code', 'out_of_stock')
            ->assertJsonPath('pagination.total', 1);
        $this->postJson($url, [])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->postJson($url, ['reason_code' => 'other', 'reason' => 'งด'])->assertStatus(422);
        $this->postJson($url, ['reason_code' => 'other', 'reason' => "\u{200B}\u{200B}\u{200B}\u{200B}\u{200B}\u{200B}"])->assertStatus(422);

        $this->postJson($url, ['reason_code' => 'other', 'reason' => 'มือถือร้านเสียทั้งวัน'])->assertOk()
            ->assertJsonPath('data.status', ShopOrderCase::STATUS_OPEN)
            ->assertJsonPath('data.reason', 'มือถือร้านเสียทั้งวัน')
            ->assertJsonPath('data.can_give_reason', false);
        $this->postJson($url, ['reason_code' => 'too_busy'])->assertStatus(409)->assertJsonPath('code', 'REASON_ALREADY_GIVEN');
        $this->getJson('/api/v1/seller/order-cases?filter=reviewing')->assertJsonCount(1, 'data.cases');

        $this->assertSame(['other', 'มือถือร้านเสียทั้งวัน'], [$case->fresh()->reason_code, $case->fresh()->reason_text]);
    }

    public function test_reason_is_refused_after_the_admin_decided(): void
    {
        [$seller, $store] = $this->onlineShop();
        $case = $this->makeCase($store, ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED, 'reason_code' => null, 'reason_given_at' => null]);
        app(ShopOrderCaseService::class)->decide((int) $case->id, $this->admin(), 'warn', null, 'ครั้งหน้าให้ปิดร้านก่อน');

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/order-cases/{$case->id}/reason", ['reason_code' => 'technical'])
            ->assertStatus(409)->assertJsonPath('code', 'CASE_CLOSED');
        $this->assertNull($case->fresh()->reason_code);
    }

    public function test_seller_cases_can_be_filtered_by_one_order(): void
    {
        [$seller, $store] = $this->onlineShop();
        $case = $this->makeCase($store);
        $this->makeCase($store);
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/order-cases?source=shop&order_id={$case->source_id}")->assertOk()
            ->assertJsonCount(1, 'data.cases')->assertJsonPath('data.cases.0.id', $case->id);
        $this->getJson("/api/v1/seller/order-cases?source=fresh-market&order_id={$case->source_id}")->assertOk()->assertJsonCount(0, 'data.cases');
        $this->getJson("/api/v1/seller/order-cases?order_id={$case->source_id}")->assertStatus(422);
    }

    public function test_seller_web_pages_show_cases_and_take_the_reason_in_both_shop_kinds(): void
    {
        [$seller, $store] = $this->onlineShop();
        $shop = $this->freshShop();
        $waiting = ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED, 'status' => ShopOrderCase::STATUS_WAITING_REASON, 'reason_code' => null, 'reason_given_at' => null, 'opened_at' => null];

        foreach ([
            [$seller, $store, 'seller.order-cases.index', 'seller.order-cases.reason'],
            [$shop->user, $shop, 'taladsod.seller.order-cases', 'taladsod.seller.order-cases.reason'],
        ] as [$user, $owner, $list, $post]) {
            $this->actingAs($user)->get(route($list))->assertOk()->assertSee('ไม่มีออเดอร์ในหมวดนี้')->assertSee('ร้านเขียนเหตุผลครบแล้ว')
                ->assertDontSee('tp-card', false);

            $case = $this->makeCase($owner, $waiting);
            $this->makeCase($owner, ['status' => ShopOrderCase::STATUS_PENALIZED, 'penalty_stars' => 2, 'admin_note' => 'ของมีแต่ไม่ขาย', 'resolved_at' => now()]);
            $this->get(route($list))->assertOk()
                ->assertSee('มี 1 ออเดอร์ที่ร้านยังไม่เขียนเหตุผล')
                ->assertSee('id="case-'.$case->id.'"', false)
                ->assertSee(route($post, $case->id), false)
                ->assertSee('ของมีแต่ไม่ขาย');
            $this->get(route($list, ['filter' => 'decided']))->assertOk()->assertDontSee('id="case-'.$case->id.'"', false);

            $this->from(route($list))->post(route($post, $case->id), ['case_id' => $case->id, 'reason_code' => 'other', 'reason' => 'งด'])
                ->assertRedirect(route($list))->assertSessionHasErrors('reason');
            $this->get(route($list))->assertSee('งด</textarea>', false);

            $this->post(route($post, $case->id), ['case_id' => $case->id, 'reason_code' => 'other', 'reason' => '<script>alert(1)</script>'])
                ->assertRedirect(route($list))->assertSessionHas('success');
            $this->get(route($list))->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('ร้านเขียนเหตุผลครบแล้ว');
            $this->post(route($post, $case->id), ['reason_code' => 'too_busy'])->assertSessionHas('error');
        }

        // เรื่องของร้านอื่น = 404 · คนที่ไม่มีร้านเข้าไม่ได้
        $foreign = $this->makeCase($shop, $waiting);
        $this->actingAs($seller)->post(route('seller.order-cases.reason', $foreign->id), ['reason_code' => 'too_busy'])->assertNotFound();
        $visitor = $this->verified(User::factory()->create());
        $this->actingAs($visitor)->get(route('taladsod.seller.order-cases'))->assertForbidden();
        $this->assertFalse($this->actingAs($visitor)->get(route('seller.order-cases.index'))->isOk());
    }
}
