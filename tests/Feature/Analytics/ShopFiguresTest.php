<?php

namespace Tests\Feature\Analytics;

use App\Models\Order;
use App\Models\User;
use App\Models\VendorAnalytics;
use App\Models\VendorAnalyticsSetting;
use App\Models\VendorStore;
use App\Models\VendorStoreVisit;
use App\Services\Analytics\ShopAnalytics;
use App\Services\Analytics\ShopInsights;
use App\Support\Analytics\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ตัวเลขหน้าวิเคราะห์ของร้าน: นิยามเดียวทุกหน้า นับเฉพาะเงินที่ได้จริง และไม่ปนร้านอื่น
 */
class ShopFiguresTest extends MoneyTestCase
{
    private User $seller;

    private VendorStore $store;

    private ShopAnalytics $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-30 12:00:00'));
        $this->seller = $this->makeSeller(10.0);
        $this->seller->forceFill(['kyc_status' => 'approved', 'email' => 'seller@example.com'])->save();
        VendorStore::where('user_id', $this->seller->id)->update(['subscription_status' => 'active']);
        $this->store = VendorStore::currentFor($this->seller);
        $this->shop = app(ShopAnalytics::class);
    }

    /** ออเดอร์ที่จ่ายเมื่อ $at (สั่งก่อนหน้านั้นสองวัน เพื่อให้เห็นว่าใช้เวลาจ่าย) */
    private function sale(User $buyer, array $lines, string $at, array $overrides = []): Order
    {
        $order = $this->makePaidOrder($buyer, $lines, 40, $overrides + ['paid_at' => $at]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => Carbon::parse($at)->subDays(2)]);
        DB::table('order_items')->where('order_id', $order->id)->update(['seller_earning' => DB::raw('total * 0.9')]);

        return $order;
    }

    private function pos(float $amount, string $at, string $status = 'completed'): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('pos_transactions')->insert(['pos_device_id' => 1, 'pos_session_id' => 1, 'store_id' => $this->store->id, 'user_id' => $this->seller->id, 'transaction_code' => uniqid('T'), 'receipt_number' => uniqid('R'), 'transaction_date' => $at, 'subtotal' => $amount, 'total_amount' => $amount, 'amount_paid' => $amount, 'status' => $status]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_sales_are_paid_goods_minus_refunds_on_the_day_they_were_paid(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $a = $this->makeProduct($this->seller, 100);
        $b = $this->makeProduct($this->seller, 50);

        $this->sale($buyer, [[$a, 1], [$b, 1]], '2026-12-29 10:00');
        $partial = $this->sale($buyer, [[$a, 2]], '2026-12-29 11:00');
        $partial->items()->update(['refunded_quantity' => 1, 'refunded_amount' => 100]);
        $this->sale($buyer, [[$a, 5]], '2026-12-29 12:00', ['payment_status' => 'refunded', 'status' => 'refunded']);
        $this->sale($buyer, [[$a, 9]], '2026-12-29 13:00', ['payment_status' => 'pending', 'status' => 'pending', 'paid_at' => null]);
        $this->pos(80, '2026-12-29 14:00');
        $this->pos(500, '2026-12-29 15:00', 'refunded');
        $this->pos(700, '2026-12-29 16:00', 'void');

        // ร้านอื่น
        $other = $this->makeSeller(10.0);
        $this->sale($buyer, [[$this->makeProduct($other, 999), 1]], '2026-12-29 10:00');

        $totals = $this->shop->totals($this->store, Period::preset('yesterday'));
        $this->assertSame(330.0, $totals['net'], '150 + (200 - คืน 100) + หน้าร้าน 80 ไม่รวมค่าส่ง');
        $this->assertSame(3, $totals['orders'], 'คืนเต็มจำนวนไม่นับเป็นออเดอร์');
        $this->assertSame(110.0, $totals['average']);
        $this->assertSame(305.0, $totals['earning'], 'ออนไลน์ได้ 90% ของ 250 หน้าร้านได้เต็ม');
        $this->assertSame([250.0, 2], [$totals['online']['net'], $totals['online']['orders']]);
        $this->assertSame(225.0, $this->shop->onlineEarning($this->store));
        $this->assertSame(['2026-12-29' => 225.0], $this->shop->onlineEarningBy($this->store, now()->subDays(5), '%Y-%m-%d'));

        // วันที่สั่ง (27 ธ.ค.) ต้องไม่มียอด
        $this->assertSame(0.0, $this->shop->totals($this->store, Period::custom('2026-12-27', '2026-12-27'))['net']);
    }

    public function test_an_open_period_compares_with_the_same_time_before(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $a = $this->makeProduct($this->seller, 100);
        $this->sale($buyer, [[$a, 2]], '2026-12-30 09:00');
        $this->sale($buyer, [[$a, 1]], '2026-12-29 09:00');
        $this->sale($buyer, [[$a, 7]], '2026-12-29 20:00');

        $today = Period::preset('today');
        $this->assertSame(200.0, $this->shop->totals($this->store, $today)['net']);
        $this->assertSame(100.0, $this->shop->totals($this->store, $today, true)['net'], 'เมื่อวานนับถึงเที่ยงเท่านั้น');
    }

    public function test_products_rank_by_money_received_and_say_how_long_stock_lasts(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $hot = $this->makeProduct($this->seller, 100, ['name' => 'ตัวขายดี', 'stock_quantity' => 7, 'track_inventory' => true]);
        $refunded = $this->makeProduct($this->seller, 900, ['name' => 'ถูกคืน', 'track_inventory' => true]);
        $this->sale($buyer, [[$hot, 30]], '2026-12-20 10:00');
        $this->sale($buyer, [[$hot, 10]], '2026-11-20 10:00');
        $this->sale($buyer, [[$refunded, 5]], '2026-12-20 11:00', ['payment_status' => 'refunded', 'status' => 'refunded']);

        $rows = $this->shop->products($this->store, Period::preset('30d'));
        $this->assertSame(['ตัวขายดี'], $rows->pluck('name')->all(), 'สินค้าที่ถูกคืนหมดไม่ใช่สินค้าขายดี');
        $this->assertSame([3000.0, 1000.0, 200.0, 30, 100.0], [$rows[0]->net, $rows[0]->previous, $rows[0]->change, $rows[0]->quantity, $rows[0]->share]);
        $this->assertSame(7, $rows[0]->days_left, 'ขายวันละ 1 ชิ้น เหลือ 7 ชิ้น');

        $tip = collect(app(ShopInsights::class)->build($this->store, Period::preset('30d')))->firstWhere('key', 'runningOut');
        $this->assertSame('warn', $tip['tone']);
        $this->assertStringContainsString('ตัวขายดี เหลือ 7 ชิ้น', $tip['why']);
        $this->assertSame(route('seller.products.edit', $hot->id), $tip['href']);
    }

    public function test_idle_products_are_old_in_stock_and_unsold(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $sold = $this->makeProduct($this->seller, 100, ['track_inventory' => true]);
        $idle = $this->makeProduct($this->seller, 100, ['track_inventory' => true]);
        $empty = $this->makeProduct($this->seller, 100, ['track_inventory' => true, 'stock_quantity' => 0]);
        DB::table('products')->whereIn('id', [$sold->id, $idle->id, $empty->id])->update(['created_at' => '2026-01-01']);
        $this->makeProduct($this->seller, 100, ['track_inventory' => true]); // เพิ่งลง
        $this->sale($buyer, [[$sold, 1]], '2026-12-01 10:00');

        $this->assertSame([$idle->id], $this->shop->idleProducts($this->store)->pluck('id')->all());
    }

    public function test_segments_and_cohorts_count_people_not_orders(): void
    {
        $a = $this->makeProduct($this->seller, 100);
        $people = ['champions' => ['2026-10-05', '2026-11-05', '2026-12-05'], 'loyal' => ['2026-11-20', '2026-12-20'], 'new' => ['2026-12-10'], 'at_risk' => ['2026-10-10'], 'lost' => ['2026-05-01']];
        foreach ($people as $name => $dates) {
            $buyer = $this->makeUser($name);
            foreach ($dates as $date) {
                // สองรายการในออเดอร์เดียว = ซื้อครั้งเดียว
                $this->sale($buyer, [[$a, 1], [$a, 1]], $date.' 10:00');
            }
        }

        $segments = $this->shop->segments($this->store);
        foreach ($people as $name => $dates) {
            $this->assertSame(1, $segments[$name]['count'], $name);
            $this->assertSame([$name, count($dates)], [$segments[$name]['people'][0]['name'], $segments[$name]['people'][0]['orders']]);
        }
        $this->assertSame(600.0, $segments['champions']['spent']);

        $cohorts = collect($this->shop->cohorts($this->store))->keyBy(fn ($c) => $c['month']->format('Y-m'));
        $this->assertSame(['2026-10', '2026-11', '2026-12'], $cohorts->keys()->all());
        $this->assertSame(2, $cohorts['2026-10']['size']);
        $this->assertSame([100.0, 50.0, 50.0], array_column($cohorts['2026-10']['months'], 'rate'));
        $this->assertSame([1, 1], array_column($cohorts['2026-11']['months'], 'people'));

        $buyers = $this->shop->buyers($this->store, Carbon::parse('2026-12-01'), now());
        $this->assertSame(['all' => 3, 'new' => 1, 'returning' => 2], $buyers);
    }

    public function test_visitors_compare_up_to_the_same_time_and_unknown_is_not_zero(): void
    {
        $period = Period::preset('7d');
        $this->assertNull($this->shop->visitors($this->store, $period, true)['total'], 'ไม่มีสถิติ = ไม่รู้ ไม่ใช่ศูนย์');

        VendorAnalytics::create(['store_id' => $this->store->id, 'date' => '2026-12-28', 'unique_visitors' => 10]);
        VendorAnalytics::create(['store_id' => $this->store->id, 'date' => '2026-12-23', 'unique_visitors' => 99]);
        foreach (['2026-12-23 09:00', '2026-12-23 21:00', '2026-12-30 09:00'] as $i => $at) {
            VendorStoreVisit::forceCreate(['store_id' => $this->store->id, 'visitor_id' => "v$i", 'session_id' => "s$i", 'visited_at' => $at]);
        }

        $this->assertSame(11, $this->shop->visitors($this->store, $period)['total']);
        $this->assertSame(1, $this->shop->visitors($this->store, $period, true)['total'], 'วันสุดท้ายของช่วงก่อนนับถึงเที่ยง');
    }

    public function test_month_forecast_needs_history_and_adds_what_is_left(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $a = $this->makeProduct($this->seller, 100);
        $this->sale($buyer, [[$a, 1]], '2026-12-15 10:00');
        $this->assertNull($this->shop->monthForecast($this->store), 'ขายมาแค่ 15 วัน');

        // วันละ 100 ทุกวันตั้งแต่ 1 พ.ย. ถึงเมื่อวาน
        DB::table('order_items')->delete();
        for ($day = Carbon::parse('2026-11-01 10:00'); $day->lt('2026-12-30'); $day->addDay()) {
            $this->sale($buyer, [[$a, 1]], $day->toDateTimeString());
        }
        $forecast = $this->shop->monthForecast($this->store);
        $this->assertSame([2900.0, 100.0, 1, 3100.0, 3100.0, 3000.0], [$forecast['so_far'], $forecast['daily'], $forecast['days_left'], $forecast['expected'], $forecast['low'], $forecast['last_month']]);
        $this->assertSame([], $this->shop->unusualDays($this->store), 'ร้านที่ขายวันละหนึ่งออเดอร์แกว่งเป็นปกติ');
    }

    public function test_unusual_day_compares_with_the_same_weekday(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $a = $this->makeProduct($this->seller, 100);
        for ($week = 0; $week <= 6; $week++) {
            for ($n = 0; $n < 3; $n++) {
                $this->sale($buyer, [[$a, $week === 0 ? 4 : 1]], Carbon::parse('2026-12-26 10:00')->subWeeks($week)->toDateTimeString());
            }
        }

        $days = $this->shop->unusualDays($this->store);
        $this->assertSame(['2026-12-26', 1200.0, 300.0, true], [$days[0]['date']->toDateString(), $days[0]['net'], $days[0]['usual'], $days[0]['up']]);
    }

    public function test_a_new_shop_gets_no_made_up_advice(): void
    {
        $this->assertSame([], app(ShopInsights::class)->build($this->store, Period::preset('30d')));
    }

    public function test_pages_and_csv_show_the_same_figures(): void
    {
        $buyer = $this->makeUser('ผู้ซื้อ');
        $this->sale($buyer, [[$this->makeProduct($this->seller, 1234, ['name' => 'ผ้าไหม']), 1]], '2026-12-29 10:00');
        $this->withoutVite()->actingAs($this->seller);

        $this->get(route('seller.analytics.index', ['period' => '7d']))->assertOk()->assertSee('฿1,234')->assertSee('มีออเดอร์รอส่ง 1 ออเดอร์')->assertSee('ผ้าไหม');
        $this->get(route('seller.analytics.products', ['period' => '7d']))->assertOk()->assertSee('฿1,234');
        $this->get(route('seller.analytics.segmentation'))->assertOk()->assertSee('ผู้ซื้อ');
        $this->get(route('seller.analytics.cohort'))->assertOk();
        $this->get(route('seller.analytics.ai-insights'))->assertOk()->assertSee('ข้อมูลยังไม่พอ');
        $this->getJson(route('seller.analytics.api.insights'))->assertOk()->assertJsonPath('insights.0.key', 'waitingToShip');

        // ลิงก์เดิมที่มีแค่วันที่ยังใช้ได้
        $csv = $this->get(route('seller.analytics.export', ['start_date' => '2026-12-28', 'end_date' => '2026-12-29']))->assertOk()->streamedContent();
        $this->assertStringContainsString("2026-12-29,1234,1110.6,1,1234,0\n", $csv);
        $this->assertStringContainsString("รวม,1234,1110.6,1,1234,0\n", $csv);
    }

    public function test_visit_counting_follows_the_shop_settings(): void
    {
        $visit = fn (array $headers = []) => VendorStoreVisit::recordVisit($this->store, tap(\Illuminate\Http\Request::create('/shop', 'GET', server: $headers + ['REMOTE_ADDR' => '203.0.113.7']), fn ($r) => $r->setLaravelSession(app('session.store'))));

        $this->assertNotSame('203.0.113.7', $visit()->ip_address);
        $this->assertNull($visit(['HTTP_DNT' => '1']));
        VendorAnalyticsSetting::getForStore($this->store)->update(['respect_dnt' => false, 'anonymize_ip' => false]);
        $this->assertSame('203.0.113.7', $visit(['HTTP_DNT' => '1'])->ip_address);
        VendorAnalyticsSetting::getForStore($this->store)->update(['track_visits' => false]);
        $this->assertNull($visit());
    }
}
