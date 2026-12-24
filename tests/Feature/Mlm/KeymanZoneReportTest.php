<?php

namespace Tests\Feature\Mlm;

use App\Models\User;
use App\Services\GpSplitService;
use App\Services\KeymanZoneReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\Concerns\SplitsGpByZone;
use Tests\TestCase;

/**
 * 🗺️ (เจ้าของสั่ง 2026-12-23) กองคีย์แมน: ออเดอร์ในเขตตัวเองมาก = ได้มาก ไม่หารจำนวนคน และต้องลงตัว
 *
 * ส่วนของทุกคน + ที่เข้ากระเป๋ากลาง = 20% ของ GP ทุกออเดอร์พอดี และเท่ากับเงินที่เข้ากระเป๋าจริง
 */
class KeymanZoneReportTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase, SplitsGpByZone;

    private const SARAPHI = '5019';

    private const HANGDONG = '5015';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpZoneSplit();
    }

    private function ordersIn(string $district, int $count, float $gp = 100.0): void
    {
        $store = $this->store(['store_city' => $district]);
        for ($i = 0; $i < $count; $i++) {
            $this->split($this->paidOrder($store, $gp));
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function byDistrict(array $report): array
    {
        return array_column($report['rows'], null, 'label');
    }

    public function test_more_orders_in_the_own_district_means_a_bigger_share_and_the_pool_adds_up(): void
    {
        [$busy, $quiet, $idle] = User::factory()->count(3)->create()->all();
        $this->approveKeymen([$busy->id, $quiet->id, $idle->id]);
        $this->claimZone($busy, self::SARAPHI);
        $this->claimZone($quiet, self::HANGDONG);

        $this->ordersIn('สารภี', 3);
        $this->ordersIn('หางดง', 1);
        $this->ordersIn('แม่ริม', 1, 33.33);

        $this->assertSame([60.0, 20.0, 0.0], [$this->balance($busy), $this->balance($quiet), $this->balance($idle)]);

        $report = app(KeymanZoneReport::class)->forMonth(now());
        $rows = $this->byDistrict($report);
        $this->assertSame([$busy->id, 3, 300.0, 60.0], array_values(array_intersect_key($rows['อ.สารภี จ.เชียงใหม่'], array_flip(['user_id', 'orders', 'gp', 'amount']))));
        $this->assertSame([$quiet->id, 1, 100.0, 20.0], array_values(array_intersect_key($rows['อ.หางดง จ.เชียงใหม่'], array_flip(['user_id', 'orders', 'gp', 'amount']))));
        $this->assertNull($rows['อ.แม่ริม จ.เชียงใหม่']['user_id'], 'เขตไม่มีผู้ดูแล = กระเป๋ากลาง');
        $this->assertSame('อ.สารภี จ.เชียงใหม่', $report['rows'][0]['label'], 'เขตที่ได้มากสุดอยู่บนสุด');

        $this->assertSame([5, 433.33, 86.66, 80.0, 6.66], [$report['orders'], $report['gp'], $report['pool'], $report['paid'], $report['central']]);

        // อนุมัติคีย์แมนเพิ่มอีก 5 คน → ออเดอร์ถัดไปในเขตเดิมยังได้เท่าเดิม
        $this->approveKeymen([$busy->id, $quiet->id, $idle->id, ...User::factory()->count(5)->create()->modelKeys()]);
        $this->ordersIn('สารภี', 1);
        $this->assertSame(80.0, $this->balance($busy));

        $mine = app(KeymanZoneReport::class)->forMonth(now(), $busy->id);
        $this->assertSame([4, 80.0, 80.0, 0.0], [$mine['orders'], $mine['pool'], $mine['paid'], $mine['central']]);
        $this->assertCount(1, $mine['rows'], 'เห็นเฉพาะเขตของตัวเอง');
    }

    public function test_refunded_orders_other_months_and_orders_split_before_the_rule_are_not_counted(): void
    {
        $keeper = User::factory()->create();
        $this->approveKeymen([$keeper->id]);
        $this->claimZone($keeper, self::SARAPHI);

        $kept = $this->paidOrder($store = $this->store());
        $refunded = $this->paidOrder($store);
        $lastMonth = $this->paidOrder($store);
        array_map(fn ($order) => $this->split($order), [$kept, $refunded, $lastMonth]);
        app(GpSplitService::class)->reverseOrder($refunded, fn (int $userId, float $amount) => $amount);
        DB::table('gp_split_orders')->where('order_id', $lastMonth->id)->update(['created_at' => now()->startOfMonth()->subSecond()]);
        DB::table('gp_split_orders')->insert(['order_id' => 99000001, 'created_at' => now()]);
        // ออเดอร์อาหารของเขตเดียวกันรวมในแถวเดียว
        DB::table('fresh_market_gp_split_orders')->insert([
            'fresh_market_order_id' => 99000002, 'created_at' => now(), 'zone_amp_code' => self::SARAPHI, 'zone_user_id' => $keeper->id, 'zone_gp' => 20, 'zone_amount' => 4,
        ]);

        $report = app(KeymanZoneReport::class)->forMonth(now(), $keeper->id);
        $this->assertSame([2, 120.0, 24.0], [$report['orders'], $report['gp'], $report['paid']]);
        $this->assertCount(1, $report['rows']);

        $this->assertSame(1, app(KeymanZoneReport::class)->forMonth(now()->subMonthNoOverflow())['orders']);
    }

    public function test_an_approved_person_who_cannot_receive_money_shows_as_central(): void
    {
        $blocked = User::factory()->create();
        $blocked->forceFill(['blocked_at' => now()])->save();
        $this->approveKeymen([$blocked->id]);
        $this->claimZone($blocked, self::SARAPHI);

        $this->ordersIn('สารภี', 1);

        $report = app(KeymanZoneReport::class)->forMonth(now());
        $this->assertSame([0.0, 20.0], [$report['paid'], $report['central']]);
        $this->assertSame('อ.สารภี จ.เชียงใหม่', $report['rows'][0]['label']);
    }

    public function test_the_admin_page_lists_every_district_and_only_admins_open_it(): void
    {
        $keeper = User::factory()->create(['name' => 'สมชาย ดูแลเขต']);
        $this->approveManagers([$keeper->id]);
        $this->claimZone($keeper, self::SARAPHI);
        $this->ordersIn('สารภี', 2);
        $this->ordersIn('แม่ริม', 1);

        $this->actingAs($this->admin())->get(route('admin.pricing.gp-split.zone-totals'))
            ->assertOk()
            ->assertSee('กองคีย์แมนรายอำเภอ')->assertSee('อ.สารภี จ.เชียงใหม่')->assertSee('สมชาย ดูแลเขต')->assertSee('฿60.00')->assertSee('อ.แม่ริม จ.เชียงใหม่');
        $this->actingAs($this->admin())->get(route('admin.pricing.gp-split.zone-totals', ['month' => ['x']]))->assertOk();
        $this->assertNotSame(200, $this->actingAs($keeper)->get(route('admin.pricing.gp-split.zone-totals'))->getStatusCode());
    }

    public function test_a_keyman_sees_only_the_own_districts_on_the_map_page_and_in_the_app(): void
    {
        [$keeper, $other] = User::factory()->count(2)->create(['role' => 'user'])->all();
        $this->approveManagers([$keeper->id, $other->id]);
        $this->claimZone($keeper, self::SARAPHI);
        $this->claimZone($other, self::HANGDONG);
        $this->ordersIn('สารภี', 2);
        $this->ordersIn('หางดง', 1);

        $this->actingAs($keeper)->get(route('user.zone-map.index'))
            ->assertOk()->assertSee('ส่วนแบ่งจากออเดอร์ในเขตของฉัน')->assertSee('อ.สารภี จ.เชียงใหม่')->assertSee('฿40.00')->assertDontSee('อ.หางดง จ.เชียงใหม่');
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('user.zone-map.index'))
            ->assertOk()->assertDontSee('ส่วนแบ่งจากออเดอร์ในเขตของฉัน');

        Sanctum::actingAs($keeper);
        $this->getJson('/api/v1/zone-map')->assertOk()
            ->assertJsonPath('data.income.orders', 2)->assertJsonPath('data.income.paid', 40)
            ->assertJsonPath('data.income.approved', true)->assertJsonPath('data.income.percent', 20)
            ->assertJsonCount(1, 'data.income.rows');
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $this->getJson('/api/v1/zone-map')->assertOk()->assertJsonMissingPath('data.income');
    }

    public function test_the_month_box_accepts_only_real_past_months(): void
    {
        $this->travelTo('2027-02-10 12:00:00');

        $this->assertSame('2027-01', KeymanZoneReport::month('2027-01')->format('Y-m'));
        foreach (['2027-03', '2027-13', "2027-01' OR 1=1", '', null, ['2027-01']] as $bad) {
            $this->assertSame('2027-02', KeymanZoneReport::month($bad)->format('Y-m'));
        }
        $this->assertSame(['2027-02' => 'กุมภาพันธ์ 2570', '2027-01' => 'มกราคม 2570', '2026-12' => 'ธันวาคม 2569'], KeymanZoneReport::months());
    }
}
