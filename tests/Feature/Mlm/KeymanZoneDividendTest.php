<?php

namespace Tests\Feature\Mlm;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\GpSplitPayout;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\ZoneClaimPeriod;
use App\Models\ZoneManagerProfile;
use App\Services\GpSplitService;
use App\Services\OrderZoneService;
use App\Services\ThaiAmphoeLocator;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\TestCase;

/**
 * 🗺️ (เจ้าของสั่ง 2026-12-23) ปันผลกองคีย์แมนต้องตรงกับเขตพื้นที่ของตัวเอง
 *
 * - ออเดอร์เกิดที่ร้านในอำเภอไหน ผู้ดูแลอำเภอนั้นได้ทั้งก้อน 20% คนเดียว คีย์แมนเขตอื่นไม่ได้
 * - นับผู้ดูแล ณ วันที่สั่งซื้อ (คนที่มาจองทีหลังไม่ได้เงินของออเดอร์ก่อนหน้า)
 * - จองเขตเองอย่างเดียวไม่พอ ต้องอยู่ในรายชื่อที่แอดมินอนุมัติ
 * - ไม่มีผู้ดูแล/ไม่อนุมัติ/ไม่รู้เขตร้าน/รับเงินไม่ได้ → กระเป๋ากลาง และผลรวม = GP พอดีเสมอ
 */
class KeymanZoneDividendTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;

    private const SARAPHI = '5019';

    private const HANGDONG = '5015';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();

        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'],
            GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'],
            GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'],
            GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => ['', 'string'],
            GpSplitService::KEY_KEYMEN_USER_IDS => ['[]', 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }
        $this->approveManagers([]);
    }

    // ===== ตัวช่วย =====

    private function approveKeymen(array $ids): void
    {
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode($ids), 'json', 'gp_split');
    }

    private function approveManagers(array $ids): void
    {
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode($ids), 'json', 'zone_map');
    }

    private function store(array $overrides = []): VendorStore
    {
        return VendorStore::create($overrides + [
            'user_id' => User::factory()->create()->id,
            'store_name' => 'ร้านทดสอบเขต '.Str::random(4),
            'store_city' => 'สารภี',
            'store_state' => 'เชียงใหม่',
            'is_active' => true,
            'status' => 'active',
        ]);
    }

    /** ออเดอร์ส่งสำเร็จพ้นระยะคืนสินค้าแล้ว + GP เข้ากระเป๋า fee */
    private function paidOrder(?VendorStore $store, float $gp = 100.0, ?Carbon $orderedAt = null): Order
    {
        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => User::factory()->create()->id,
            'store_id' => $store?->id,
            'order_number' => 'KZ-'.Str::upper(Str::random(8)),
            'status' => 'completed',
            'payment_method' => 'wallet',
            'payment_status' => 'paid',
            'paid_at' => now()->subDays(31),
            'delivered_at' => now()->subDays(30),
            'subtotal' => 1000,
            'shipping_fee' => 0,
            'total_amount' => 1000,
        ]));
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $orderedAt ?? now()->subDays(31)]);
        PlatformWallet::getFeeWallet()->addFunds($gp, 'order_fee', 'Order', (int) $order->id);

        return $order->fresh();
    }

    private function rider(): Rider
    {
        $user = User::factory()->create();

        return Rider::withoutEvents(fn () => Rider::create([
            'user_id' => $user->id, 'rider_code' => 'KZ'.Str::upper(Str::random(8)), 'full_name' => 'ไรเดอร์ทดสอบ', 'phone' => '0812345678',
            'id_card_number' => (string) random_int(1000000000000, 9999999999999), 'date_of_birth' => '1990-01-01', 'gender' => 'male',
            'address' => 'ทดสอบ', 'district' => 'หาดใหญ่', 'province' => 'สงขลา', 'postal_code' => '90110',
            'vehicle_type' => 'motorcycle', 'status' => 'approved',
        ]));
    }

    private function balance(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->value('balance'), 2);
    }

    /** @return array{keyman: array<int, float>, central: float, note: string} */
    private function split(Order $order): array
    {
        $result = app(GpSplitService::class)->splitOrder($order);
        $this->assertSame('split', $result['status'], json_encode($result, JSON_UNESCAPED_UNICODE));

        $rows = GpSplitPayout::where('order_id', $order->id)->get();
        $this->assertSame((int) round($result['gp'] * 100), (int) round($rows->sum(fn ($r) => (float) $r->amount) * 100), 'ผลรวมทุกก้อนต้องเท่ากับ GP');
        $central = $rows->firstWhere('role', GpSplitPayout::ROLE_CENTRAL);

        return [
            'keyman' => $rows->where('role', GpSplitPayout::ROLE_KEYMAN)->mapWithKeys(fn ($r) => [(int) $r->user_id => (float) $r->amount])->all(),
            'central' => (float) ($central->amount ?? 0),
            'note' => (string) ($central->note ?? ''),
        ];
    }

    // ===== หาเขต =====

    public function test_locator_finds_the_district_from_a_pin(): void
    {
        $locator = app(ThaiAmphoeLocator::class);

        foreach ([
            '5001' => [18.7883, 98.9853],   // ประตูท่าแพ เมืองเชียงใหม่
            '1001' => [13.7563, 100.5018],  // ศาลาว่าการ กทม. พระนคร
            '9011' => [7.0086, 100.4747],   // หาดใหญ่
            '8301' => [7.8804, 98.3923],    // เมืองภูเก็ต
            '2004' => [12.9276, 100.8771],  // พัทยา บางละมุง (ริมทะเล)
            '4001' => [16.4322, 102.8236],  // เมืองขอนแก่น
        ] as $code => [$lat, $lng]) {
            $this->assertSame((string) $code, $locator->fromPoint($lat, $lng), $locator->label((string) $code));
        }

        $this->assertNull($locator->fromPoint(35.68, 139.76), 'นอกประเทศไทย');
        $this->assertNull($locator->fromPoint(0.0, 0.0), 'ยังไม่ปักหมุด');
    }

    public function test_locator_reads_names_and_checks_them_against_the_pin(): void
    {
        $locator = app(ThaiAmphoeLocator::class);

        $this->assertSame(self::SARAPHI, $locator->fromNames('สารภี', 'เชียงใหม่'));
        $this->assertSame(self::SARAPHI, $locator->fromNames('อำเภอ สารภี', 'จังหวัดเชียงใหม่'));
        $this->assertSame('5001', $locator->fromNames('อ.เมือง', 'จ.เชียงใหม่'));
        $this->assertSame('1004', $locator->fromNames('เขตบางรัก', 'กรุงเทพฯ'));
        $this->assertNull($locator->fromNames('สารภี', 'ลำพูน'), 'ชื่ออำเภอไม่ตรงจังหวัด = ไม่เดา');
        $this->assertNull($locator->fromNames('สารภี', null));

        // หมุดอยู่ใกล้เขตที่กรอก → เชื่อที่กรอก · หมุดอยู่ไกลคนละจังหวัด → เชื่อหมุด
        $this->assertSame(self::SARAPHI, $locator->locate(18.7130, 99.0350, 'สารภี', 'เชียงใหม่'));
        $this->assertSame('9011', $locator->locate(7.0086, 100.4747, 'สารภี', 'เชียงใหม่'));
        $this->assertSame(self::SARAPHI, $locator->locate(null, null, 'สารภี', 'เชียงใหม่'));
        $this->assertSame('9011', $locator->locate(7.0086, 100.4747, null, null));
        $this->assertNull($locator->locate(null, null, null, null));

        $this->assertSame('อ.สารภี จ.เชียงใหม่', $locator->label(self::SARAPHI));
        $this->assertSame('เขตบางรัก กรุงเทพมหานคร', $locator->label('1004'));
    }

    // ===== จ่ายเงิน =====

    public function test_only_the_manager_of_the_shops_district_gets_the_keyman_pool(): void
    {
        $here = User::factory()->create();
        $elsewhere = User::factory()->create();
        $noArea = User::factory()->create();
        $this->approveKeymen([$elsewhere->id, $noArea->id]);
        $this->approveManagers([$here->id]);
        $this->claimZone($here, self::SARAPHI);
        $this->claimZone($elsewhere, self::HANGDONG);

        $order = $this->paidOrder($this->store());
        $got = $this->split($order);

        $this->assertSame([$here->id => 20.0], $got['keyman'], 'ผู้ดูแลเขตของร้านได้ทั้งก้อน 20%');
        $this->assertSame(20.0, $this->balance($here));
        $this->assertSame(0.0, $this->balance($elsewhere));
        $this->assertSame(0.0, $this->balance($noArea));

        $this->assertSame('อ.สารภี จ.เชียงใหม่', GpSplitPayout::where('order_id', $order->id)->where('role', 'keyman')->value('note'));
        $this->assertStringContainsString('อ.สารภี จ.เชียงใหม่', (string) WalletTransaction::where('user_id', $here->id)->latest('id')->value('description'));

        // ออเดอร์อีกเขต → อีกคนได้ คนแรกไม่ได้เพิ่ม · แบ่งซ้ำไม่จ่ายซ้ำ
        $got = $this->split($this->paidOrder($this->store(['store_city' => 'หางดง'])));
        $this->assertSame([$elsewhere->id => 20.0], $got['keyman']);
        $this->assertSame(20.0, $this->balance($here));
        $this->assertSame('already_split', app(GpSplitService::class)->splitOrder($order)['reason'] ?? null);
        $this->assertSame(20.0, $this->balance($here));
    }

    public function test_claiming_a_district_without_admin_approval_pays_nothing(): void
    {
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        $squatter = User::factory()->create();
        $keyman = User::factory()->create();
        $this->approveKeymen([$keyman->id]);
        $this->claimZone($squatter, self::SARAPHI);

        $got = $this->split($this->paidOrder($this->store()));

        $this->assertSame([], $got['keyman']);
        $this->assertSame(0.0, $this->balance($squatter));
        $this->assertSame(0.0, $this->balance($keyman), 'ต้องไม่ไหลไปให้คีย์แมนเขตอื่น');
        $this->assertStringContainsString('ยังไม่ได้รับอนุมัติ', $got['note']);
        $this->assertSame(80.0, $got['central'], 'CEO 10 + คีย์แมน 20 + สายงาน 50 ไม่มีผู้รับ');
    }

    public function test_the_manager_on_the_order_date_is_paid_not_the_later_one(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->approveManagers([$first->id, $second->id]);
        foreach ([$first, $second] as $u) {
            ZoneManagerProfile::create(['user_id' => $u->id, 'display_name' => 'ผู้จัดการเขต '.$u->id]);
        }
        $zones = app(ZoneMapService::class);
        $store = $this->store();

        $this->travelTo(now()->subDays(60));
        $this->assertSame([self::SARAPHI], $zones->claim($first, [self::SARAPHI])['claimed']);
        $this->travelBack();

        $order = $this->paidOrder($store, 100.0, now()->subDays(31));

        // คนแรกคืนเขต แล้วคนที่สองมาจองต่อ ก่อนระบบแบ่งเงิน
        $this->travelTo(now()->subDays(20));
        $this->assertSame([self::SARAPHI], $zones->release($first, [self::SARAPHI]));
        $this->travelTo(now()->addDay());
        $this->assertSame([self::SARAPHI], $zones->claim($second, [self::SARAPHI])['claimed']);
        $this->travelBack();

        $this->assertSame([$first->id => 20.0], $this->split($order)['keyman']);

        // ออเดอร์หลังเปลี่ยนมือ → คนที่สอง · ช่วงที่ไม่มีใครดูแล → กระเป๋ากลาง
        $this->assertSame([$second->id => 20.0], $this->split($this->paidOrder($store, 100.0, now()->subDays(10)))['keyman']);
        $gap = $this->split($this->paidOrder($store, 100.0, now()->subDays(19)->subHours(12)));
        $this->assertSame([], $gap['keyman']);
        $this->assertStringContainsString('ไม่มีผู้ดูแลเขตตอนสั่งซื้อ', $gap['note']);
        $this->assertSame(2, ZoneClaimPeriod::where('amp_code', self::SARAPHI)->count());
    }

    public function test_shop_without_a_known_district_and_frozen_manager_send_the_pool_to_central(): void
    {
        $manager = User::factory()->create();
        $this->approveManagers([$manager->id]);
        $this->claimZone($manager, self::SARAPHI);

        $got = $this->split($this->paidOrder($this->store(['store_city' => null, 'store_state' => null])));
        $this->assertSame([], $got['keyman']);
        $this->assertStringContainsString('ยังไม่รู้เขตของร้าน', $got['note']);

        // ออเดอร์เก่าที่ไม่มีร้านเลย
        $this->assertSame([], $this->split($this->paidOrder(null))['keyman']);

        Wallet::create(['user_id' => $manager->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'locked']);
        $got = $this->split($this->paidOrder($this->store()));
        $this->assertSame([], $got['keyman']);
        $this->assertStringContainsString('ผู้ดูแลเขตถูกระงับ', $got['note']);
    }

    public function test_refund_takes_the_area_share_back_from_the_same_manager(): void
    {
        $manager = User::factory()->create();
        $this->approveManagers([$manager->id]);
        $this->claimZone($manager, self::SARAPHI);
        $order = $this->paidOrder($this->store());
        $this->split($order);

        $asked = [];
        app(GpSplitService::class)->reverseOrder($order, function (int $userId, float $amount) use (&$asked) {
            $asked[$userId] = $amount;

            return $amount;
        });

        $this->assertSame([$manager->id => 20.0], $asked);
        $this->assertSame(0, GpSplitPayout::where('order_id', $order->id)->where('status', '!=', GpSplitPayout::STATUS_REVERSED)->count());
    }

    // ===== ร้านอาหาร/ตลาดสด =====

    public function test_food_orders_use_the_shops_district_and_a_mobile_shops_real_pickup(): void
    {
        $saraphi = User::factory()->create();
        $hatyai = User::factory()->create();
        $this->approveManagers([$saraphi->id, $hatyai->id]);
        $this->claimZone($saraphi, self::SARAPHI);
        $this->claimZone($hatyai, '9011');

        $seller = (new FreshMarketSeller)->forceFill(['id' => 990002, 'shop_name' => 'ส้มตำ', 'latitude' => 18.7130, 'longitude' => 99.0350, 'district' => 'สารภี', 'province' => 'เชียงใหม่', 'is_mobile' => false]);
        $order = (new FreshMarketOrder)->forceFill(['id' => 990003, 'created_at' => now()]);
        $order->setRelation('seller', $seller);
        $zones = app(OrderZoneService::class);

        $this->assertSame($saraphi->id, $zones->forFreshMarketOrder($order, [])['user_id']);

        // ร้านเคลื่อนที่ไปขายที่หาดใหญ่ ไรเดอร์รับของที่นั่น → เขตหาดใหญ่
        $seller->forceFill(['is_mobile' => true]);
        RiderJob::withoutEvents(fn () => (new RiderJob)->forceFill([
            'job_number' => 'KZ'.Str::random(6), 'job_type' => 'fresh_market', 'customer_id' => $saraphi->id, 'status' => 'completed',
            'source_type' => $order->getMorphClass(), 'source_id' => 990003,
            'rider_id' => $this->rider()->id, 'title' => 'ส่งอาหาร', 'pickup_address' => 'หาดใหญ่', 'pickup_latitude' => 7.0086, 'pickup_longitude' => 100.4747,
            'delivery_address' => 'หาดใหญ่', 'delivery_latitude' => 7.01, 'delivery_longitude' => 100.48,
        ])->save());
        $this->assertSame($hatyai->id, $zones->forFreshMarketOrder($order, [])['user_id']);
    }

    // ===== ประวัติเขต + หน้าแอดมิน =====

    public function test_migration_starts_history_from_the_existing_claims(): void
    {
        $manager = User::factory()->create();
        $this->claimZone($manager, self::SARAPHI, now()->subDays(40));

        Schema::dropIfExists('zone_claim_periods');
        (require database_path('migrations/2026_12_23_170000_create_zone_claim_periods_table.php'))->up();

        $zones = app(ZoneMapService::class);
        $this->assertSame($manager->id, $zones->responsibleAt(self::SARAPHI, now()->subDays(39)));
        $this->assertNull($zones->responsibleAt(self::SARAPHI, now()->subDays(41)), 'ก่อนวันจองยังไม่ใช่ผู้ดูแล');

        // ปล่อยเขตแล้ว ประวัติช่วงก่อนหน้ายังอยู่
        $zones->release($manager, [self::SARAPHI]);
        $this->assertSame($manager->id, $zones->responsibleAt(self::SARAPHI, now()->subDays(2)));
        $this->assertNull($zones->responsibleAt(self::SARAPHI, now()->addMinute()));
    }

    public function test_admin_page_explains_the_rule_and_lists_shops_without_a_district(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();
        $known = $this->store(['store_name' => 'ร้านรู้เขต']);
        $unknown = $this->store(['store_name' => 'ร้านไม่รู้เขต', 'store_city' => null, 'store_state' => null]);

        $res = $this->actingAs($admin->fresh())->get(route('admin.pricing.gp-split'))->assertOk()
            ->assertSee('ส่วนแบ่งกองคีย์แมนจ่ายตามเขตของร้าน')
            ->assertSee('ร้านไม่รู้เขต')
            ->assertDontSee('แบ่ง % คีย์แมนเท่ากันทุกคน');

        $ids = array_column(array_filter($res->viewData('shopsWithoutZone'), fn ($s) => $s['type'] === 'shop'), 'id');
        $this->assertContains($unknown->id, $ids);
        $this->assertNotContains($known->id, $ids);
    }
}
