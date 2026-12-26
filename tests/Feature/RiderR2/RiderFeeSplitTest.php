<?php

namespace Tests\Feature\RiderR2;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderFeeSplitPayout;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletTransaction;
use App\Services\GpSplitService;
use App\Services\KeymanZoneReport;
use App\Services\ManagementTreeService;
use App\Services\RiderEarningService;
use App\Services\ZoneMapService;
use App\Support\GpPayoutLedger;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\PlacesOrdersInZones;

/**
 * 🛵 (เจ้าของสั่ง 2026-12-25) ค่าเที่ยวไรเดอร์: ไรเดอร์ 80% · ระบบหัก 20% → แพลตฟอร์มเก็บครึ่งหนึ่ง
 * อีกครึ่งแบ่ง แพลตฟอร์ม 20 / CEO 10 / คีย์แมน 20 / ผัง 20 ชั้น 50 (นับจากสายผู้ซื้อ เฉพาะนักธุรกิจ)
 *
 * งานมาตรฐานของเทสต์: ค่าเที่ยว 40 = ไรเดอร์ 32 · แพลตฟอร์ม 4.80 · CEO 0.40 · คีย์แมน 0.80 · 20 ชั้น 2.00 (ชั้น 1 = 0.32)
 */
#[Group('rider')]
class RiderFeeSplitTest extends HandoverTestCase
{
    use PlacesOrdersInZones;

    private User $ceo;

    private User $keyman;

    private ?MlmPlan $plan = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->ceo = $this->makeUser('ซีอีโอ ทดสอบ');
        $this->keyman = $this->makeUser('คีย์แมน ทดสอบ');
        $this->claimZone($this->keyman);

        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'],
            GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'],
            GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'],
            GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => [(string) $this->ceo->id, 'string'],
            GpSplitService::KEY_KEYMEN_USER_IDS => [json_encode([$this->keyman->id]), 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
            GpSplitService::KEY_RIDER_FEE_SINCE => [now()->subMinute()->toDateTimeString(), 'string'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, '[]', 'json', 'zone_map');
    }

    public function test_a_finished_trip_pays_the_ceo_the_keyman_and_business_members_only(): void
    {
        [$order, $buyer] = $this->orderInZone();
        // สายผู้ซื้อ: นักธุรกิจ (ชั้น 2) ← นักธุรกิจ (ชั้น 1) ← ผู้บริโภค (ถูกข้าม ไม่นับชั้น) ← ผู้ซื้อที่เป็นนักธุรกิจเอง
        $top = $this->member('นักธุรกิจชั้นสอง', null, 'business');
        $leader = $this->member('นักธุรกิจชั้นหนึ่ง', $top, 'business');
        $consumer = $this->member('ผู้บริโภคในสาย', $leader, 'consumer');
        $this->member('', $consumer, 'business', $buyer);

        [$job, $rider] = $this->finishTrip($order, $buyer);

        $this->assertEqualsWithDelta(32.0, $this->riderEarningCredits($job), 0.001, 'ไรเดอร์ได้ 80% เท่าเดิม');
        $this->assertSame(0.40, $this->tripIncome($this->ceo));
        $this->assertSame(0.80, $this->tripIncome($this->keyman));
        $this->assertSame(0.32, $this->tripIncome($leader->user));
        $this->assertSame(0.22, $this->tripIncome($top->user));
        $this->assertSame(0.0, $this->tripIncome($consumer->user), 'ผู้บริโภคไม่ได้ส่วนของค่าเที่ยว');
        $this->assertSame(0.0, $this->tripIncome($buyer), 'ผู้ซื้อไม่ได้ส่วนแบ่งจากออเดอร์ตัวเอง');
        $this->assertSame(0.0, $this->tripIncome($rider->user));

        $rows = RiderFeeSplitPayout::where('source_type', RiderFeeSplitPayout::SOURCE_TRIP)->where('source_id', $job->id)->get();
        $this->assertEqualsWithDelta(4.0, $rows->sum(fn ($r) => (float) $r->amount), 0.0001, 'ทุกก้อนรวมกัน = ครึ่งหนึ่งของที่ระบบหัก');
        $this->assertEqualsWithDelta(2.0, $rows->whereIn('role', [GpSplitPayout::ROLE_MANAGEMENT, GpSplitPayout::ROLE_CENTRAL])->sum(fn ($r) => (float) $r->amount), 0.0001);
        $this->assertSame($order->order_number, $rows->first()->order_number);

        // เงินในกระเป๋า fee ของงานนี้เหลือ 4.80 (12% ของค่าเที่ยว) · ชั้นที่ไม่มีคนเข้ากระเป๋ากลาง
        $paidOut = (float) PlatformTransaction::where('source_type', GpSplitService::REF_RIDER_FEE)->where('type', PlatformTransaction::TYPE_EXPENSE)->sum('amount');
        $this->assertEqualsWithDelta(8.0 - 4.80, $paidOut, 0.0001);
        $this->assertSame(1.46, $this->tripCentral());

        $description = (string) WalletTransaction::where('user_id', $this->keyman->id)->where('reference_type', GpSplitService::REF_RIDER_FEE)->value('description');
        $this->assertStringContainsString('ค่าเที่ยวไรเดอร์', $description);
    }

    public function test_the_same_trip_is_never_split_twice(): void
    {
        [$order, $buyer] = $this->orderInZone();
        [$job] = $this->finishTrip($order, $buyer);
        $rows = RiderFeeSplitPayout::count();
        $this->assertGreaterThan(0, $rows);

        app(RiderEarningService::class)->settle($job->fresh());
        $again = app(GpSplitService::class)->splitRiderFee(RiderFeeSplitPayout::SOURCE_TRIP, $job->id);
        $this->artisan('gp:split-rider-fees')->assertSuccessful();

        $this->assertSame('already_split', $again['reason'] ?? null);
        $this->assertSame($rows, RiderFeeSplitPayout::count());
        $this->assertSame(0.40, $this->tripIncome($this->ceo));
        $this->assertSame(1, DB::table('rider_fee_splits')->count());
    }

    public function test_shares_without_a_receiver_go_to_the_central_wallet(): void
    {
        // ร้านอยู่นอกเขตที่มีผู้ดูแล · ผู้ซื้อไม่มีสาย → คีย์แมน 0.80 + 20 ชั้น 2.00 เข้ากระเป๋ากลาง
        [$order, $buyer] = $this->orderInZone('หางดง');

        $this->finishTrip($order, $buyer);

        $this->assertSame(0.0, $this->tripIncome($this->keyman));
        $this->assertSame(0.40, $this->tripIncome($this->ceo));
        $this->assertSame(2.80, $this->tripCentral());
        $this->assertDatabaseHas('rider_fee_splits', ['zone_amp_code' => '5015', 'zone_user_id' => null]);
    }

    public function test_trips_before_the_start_or_while_the_split_is_off_stay_whole(): void
    {
        Setting::set(GpSplitService::KEY_RIDER_FEE_SINCE, now()->addHour()->toDateTimeString(), 'string', 'gp_split');
        [$order, $buyer] = $this->orderInZone();
        [$job, $rider] = $this->finishTrip($order, $buyer);
        $this->assertSame(0, DB::table('rider_fee_splits')->count());
        $this->assertEqualsWithDelta(32.0, $this->riderEarningCredits($job), 0.001);
        $this->artisan('gp:split-rider-fees')->assertSuccessful();
        $this->assertSame(0, DB::table('rider_fee_splits')->count());

        // ปิดการแบ่งไว้ = ค้างไว้ · เปิดเมื่อไร cron ตามแบ่งงานที่ค้าง
        Setting::set(GpSplitService::KEY_RIDER_FEE_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'gp_split');
        Setting::set(GpSplitService::KEY_ENABLED, '0', 'boolean', 'gp_split');
        $this->artisan('gp:split-rider-fees')->assertSuccessful();
        $this->assertSame(0, DB::table('rider_fee_splits')->count());

        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        $this->artisan('gp:split-rider-fees')->assertSuccessful();
        $this->assertSame(1, DB::table('rider_fee_splits')->count());
        $this->assertSame(0.40, $this->tripIncome($this->ceo));
        $this->assertSame(0.0, $this->tripIncome($rider->user));
    }

    public function test_a_broken_split_never_blocks_the_rider_pay_and_cron_finishes_it(): void
    {
        [$order, $buyer] = $this->orderInZone();
        $this->app->bind(GpSplitService::class, fn () => throw new \RuntimeException('แบ่งไม่ได้'));
        [$job] = $this->finishTrip($order, $buyer);
        $this->assertEqualsWithDelta(32.0, $this->riderEarningCredits($job), 0.001);
        $this->assertSame('completed', $job->fresh()->status);
        $this->assertSame(0, DB::table('rider_fee_splits')->count());

        $this->app->offsetUnset(GpSplitService::class);
        $this->artisan('gp:split-rider-fees')->assertSuccessful();
        $this->assertSame(0.80, $this->tripIncome($this->keyman));
    }

    public function test_a_job_that_booked_no_platform_fee_has_nothing_to_split(): void
    {
        [$order] = $this->orderInZone();
        $job = $this->makeHandoverJob($order, $this->makeRider(), 'failed', ['failed_at' => now()]);

        $result = app(GpSplitService::class)->splitRiderFee(RiderFeeSplitPayout::SOURCE_TRIP, $job->id);

        $this->assertSame('no_fee', $result['reason'] ?? null);
        $this->artisan('gp:split-rider-fees')->assertSuccessful();
        $this->assertSame(0, RiderFeeSplitPayout::count());
    }

    public function test_odd_satang_and_other_rider_shares_still_add_up(): void
    {
        [$order] = $this->orderInZone();
        $rider = $this->makeRider();
        foreach ([[37.77, 7.55], [23.0, 6.9], [0.05, 0.01], [61.33, 12.27]] as [$fee, $kept]) {
            $job = $this->makeHandoverJob($order, $rider, 'completed', ['total_fee' => $fee, 'rider_earnings' => $fee - $kept, 'platform_fee' => $kept, 'tracking_token' => null]);
            PlatformWallet::getFeeWallet()->addFunds($kept, RiderEarningService::PLATFORM_SUB_TYPE, RiderEarningService::REF_EARNING, $job->id);
            $before = $this->feeBalance() + $this->central();

            $result = app(GpSplitService::class)->splitRiderFee(RiderFeeSplitPayout::SOURCE_TRIP, $job->id);

            $pool = intdiv((int) round($kept * 100) * 50, 100) / 100;
            if ($pool <= 0) {
                $this->assertSame('no_fee', $result['reason'] ?? null);

                continue;
            }
            $rows = RiderFeeSplitPayout::where('source_id', $job->id)->get();
            $this->assertEqualsWithDelta($pool, $rows->sum(fn ($r) => (float) $r->amount), 0.0001);
            $people = $rows->whereIn('role', [GpSplitPayout::ROLE_CEO, GpSplitPayout::ROLE_KEYMAN])->sum(fn ($r) => (float) $r->amount);
            $this->assertEqualsWithDelta($people, $before - $this->feeBalance() - $this->central(), 0.0001, 'เงินที่ออกจากแพลตฟอร์ม = เงินที่คนได้');
        }
    }

    public function test_trip_shares_show_in_the_member_page_admin_pages_csv_and_district_report(): void
    {
        [$order, $buyer] = $this->orderInZone();
        $leader = $this->member('หัวหน้าสายค่าเที่ยว', null, 'business');
        $this->member('', $leader, 'consumer', $buyer);
        [$job] = $this->finishTrip($order, $buyer);

        $payouts = app(ManagementTreeService::class)->summaryFor($leader->fresh())['payouts'];
        // ออเดอร์เดียวกัน: GP 10 บาท (ชั้น 1 ได้ 0.80) + ค่าเที่ยว 40 บาท (ชั้น 1 ได้ 0.32)
        $this->assertSame(1.12, $payouts['this_month']);
        $latest = collect($payouts['latest'])->pluck('order_number', 'source')->all();
        $this->assertEquals(['shop' => $order->order_number, 'trip' => $order->order_number], $latest);
        $this->actingAs($leader->user->fresh())->get(route('user.mlm.management'))->assertOk()
            ->assertSee($order->order_number)->assertSee('ค่าเที่ยวไรเดอร์');

        $report = app(KeymanZoneReport::class)->forMonth(now());
        $row = $report['rows'][0];
        $this->assertSame([$this->keyman->id, 1, 10.0, 1, 4.0, 2.8], [$row['user_id'], $row['orders'], $row['gp'], $row['jobs'], $row['job_pool'], $row['amount']]);
        $this->assertSame([2.8, 2.8, 0.0], [$report['pool'], $report['paid'], $report['central']]);
        $this->actingAs($this->keyman->fresh())->get(route('user.zone-map.index'))->assertOk();

        $admin = $this->makeUser('แอดมิน ทดสอบ');
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin->fresh());
        $this->get(route('admin.pricing.gp-split'))->assertOk()->assertSee($order->order_number);
        $shopRows = GpSplitPayout::where('order_id', $order->id)->count();
        foreach ([[['source' => 'trip'], 0], [['order' => $order->order_number], $shopRows]] as [$filter, $more]) {
            $this->assertSame(
                RiderFeeSplitPayout::count() + $more,
                $this->get(route('admin.pricing.gp-split.payouts', $filter))->assertOk()->assertSee($order->order_number)->viewData('payouts')->total()
            );
        }
        $this->assertSame(0, $this->get(route('admin.pricing.gp-split.payouts', ['source' => 'errand']))->assertOk()->viewData('payouts')->total());
        $csv = $this->get(route('admin.pricing.gp-split.payouts', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($order->order_number, $csv);
        $this->assertStringContainsString('ค่าเที่ยวไรเดอร์', $csv);
        $this->assertSame(2, (int) GpPayoutLedger::query()->selectRaw(GpPayoutLedger::DISTINCT_ORDER_SQL.' as n')->value('n'));

        foreach (['admin.mlm.reports.dashboard', 'admin.mlm.calculator', 'admin.riders.settings', 'admin.pricing.settings', 'admin.mlm.genealogy.management'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('admin.rider-jobs.show', $job))->assertOk()->assertSee('ระบบหัก');
        $this->get(route('admin.mlm.members.show', $leader))->assertOk();
    }

    // ---------------------------------------------------------------------

    /** @return array{0: Order, 1: User} ออเดอร์ค่าส่ง 40 ของร้านใน อ.สารภี จ.เชียงใหม่ (หรืออำเภออื่น) */
    private function orderInZone(string $district = 'สารภี'): array
    {
        [$order, $buyer, $seller] = $this->makeDeferredShopOrder(shipping: 40);
        $store = VendorStore::where('user_id', $seller->id)->first() ?? new VendorStore(['user_id' => $seller->id, 'store_name' => 'ร้านในเขต', 'status' => 'active']);
        $store->forceFill(['store_city' => $district, 'store_state' => 'เชียงใหม่', 'is_active' => true])->save();
        Order::whereKey($order->id)->update(['store_id' => $store->id]);

        return [$order->fresh(), $buyer];
    }

    /** @return array{0: RiderJob, 1: Rider} */
    private function finishTrip(Order $order, User $buyer): array
    {
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider);
        $this->completeByScans($buyer, $order, $rider, $job);

        return [$job->fresh(), $rider];
    }

    private function member(string $name, ?MlmMember $sponsor, string $type, ?User $user = null): MlmMember
    {
        $this->plan ??= MlmPlan::create(['name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-trip-fee', 'type' => 'hybrid', 'is_active' => true, 'is_default' => true]);
        $user ??= $this->makeUser($name);

        return MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $this->plan->id, 'member_code' => 'TRIP'.$user->id,
            'original_sponsor_id' => $sponsor?->id, 'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? $sponsor->unilevel_level + 1 : 1,
            'unilevel_path' => $sponsor ? $sponsor->unilevel_path.'/'.$sponsor->id : '',
            'management_sponsor_id' => $type === 'business' ? $this->nearestBusinessId($sponsor) : null,
            'member_type' => $type, 'business_since' => $type === 'business' ? now() : null,
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
    }

    /** แม่ในผังผู้บริหาร = นักธุรกิจคนแรกบนสายผู้แนะนำ (เหมือนตอนอัปเกรดจริง) */
    private function nearestBusinessId(?MlmMember $from): ?int
    {
        while ($from && ! $from->isBusiness()) {
            $from = MlmMember::find($from->original_sponsor_id);
        }

        return $from?->id;
    }

    /** ยอดของค่าเที่ยวที่เข้ากระเป๋ากลาง (ไม่รวม GP ของออเดอร์เดียวกัน) */
    private function tripCentral(): float
    {
        return round((float) RiderFeeSplitPayout::where('role', GpSplitPayout::ROLE_CENTRAL)->sum('amount'), 2);
    }

    private function tripIncome(User $user): float
    {
        return round((float) WalletTransaction::where('user_id', $user->id)->where('reference_type', GpSplitService::REF_RIDER_FEE)->sum('amount'), 2);
    }

    private function central(): float
    {
        return (float) GpSplitService::centralWallet()->fresh()->balance;
    }

    private function feeBalance(): float
    {
        return (float) PlatformWallet::getFeeWallet()->fresh()->balance;
    }
}
