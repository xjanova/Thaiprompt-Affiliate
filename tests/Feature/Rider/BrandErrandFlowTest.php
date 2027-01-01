<?php

namespace Tests\Feature\Rider;

use App\Exceptions\FreshMarketException;
use App\Models\BrandErrand;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\PlatformTransaction;
use App\Models\Rider;
use App\Models\RiderFeeSplitPayout;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\ShopBrand;
use App\Models\ShopBrandBranch;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\ZoneClaim;
use App\Services\BrandErrandService;
use App\Services\GpSplitService;
use App\Services\Rider\HandoverService;
use App\Services\RiderEarningService;
use App\Services\RiderJobService;
use App\Services\ThaiAmphoeLocator;
use App\Services\WalletService;
use App\Support\ErrandItemRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * ฝากไรเดอร์ซื้อครบเส้น: สั่ง → แจ้งราคาหน้าร้าน + ค่าหิ้ว → ยืนยัน → ซื้อ → ส่ง → จ่ายเงิน
 */
#[Group('rider')]
class BrandErrandFlowTest extends TestCase
{
    use RefreshDatabase;

    private ShopBrandBranch $branch;

    private User $buyer;

    private Rider $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        Storage::fake('public');
        Cache::flush();
        Setting::set('rider.handover_enabled', '0', 'boolean', 'rider');
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');
        Setting::set('rider.errand_enabled', '1', 'boolean', 'rider');

        $brand = ShopBrand::forceCreate(['slug' => 'brand-test', 'name' => 'แบรนด์ทดสอบ', 'icon' => 'fa-store', 'is_active' => true]);
        $this->branch = ShopBrandBranch::forceCreate(['shop_brand_id' => $brand->id, 'source_ref' => 'node/1', 'label' => 'สาขากลาง', 'latitude' => 13.7291, 'longitude' => 100.5210, 'is_active' => true]);
        $this->buyer = $this->user(1000);

        $riderUser = $this->user(0);
        $this->rider = Rider::forceCreate([
            'user_id' => $riderUser->id, 'full_name' => 'ไรเดอร์ทดสอบ', 'phone' => '0812345678', 'status' => 'approved', 'availability' => 'online',
            'rider_type' => 'delivery', 'vehicle_type' => 'motorcycle', 'last_latitude' => 13.7301, 'last_longitude' => 100.5220,
            'last_location_update' => now(), 'share_location_consent_at' => now(), 'approved_at' => now(),
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ])->fresh();
    }

    public function test_goods_price_and_service_fee_stay_separate_from_quote_to_payout(): void
    {
        $errand = $this->order(300);
        $job = app(RiderJobService::class)->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);

        // รวมแล้วเกินงบ = ไม่รับ แม้ราคาของอย่างเดียวไม่เกิน
        $this->assertCode('INVALID_PRICE', fn () => $this->service()->proposePrice($this->rider, $job, 290, 20));
        $this->assertCode('INVALID_PRICE', fn () => $this->service()->proposePrice($this->rider, $job, 100, -5));

        $this->service()->proposePrice($this->rider, $job, 189, 30);
        $this->actingAs($this->buyer)->get(route('taladsod.errands.show', $errand))->assertOk()
            ->assertSee('ค่าสินค้าหน้าร้าน')->assertSee('฿189.00')->assertSee('ค่าหิ้วของไรเดอร์')->assertSee('฿30.00')->assertSee('฿219.00')
            ->assertDontSee('ราคาสินค้าจริง');

        // ไรเดอร์ขึ้นค่าหิ้วหลังลูกค้าเปิดหน้า → ยืนยันด้วยยอดเก่าไม่ได้
        $this->service()->proposePrice($this->rider, $job, 189, 50);
        $this->post(route('taladsod.errands.approve', $errand), ['price' => 189, 'service_fee' => 30])->assertSessionHas('error');
        $this->assertSame(BrandErrand::STATUS_PRICED, $errand->fresh()->status);

        $this->post(route('taladsod.errands.approve', $errand), ['price' => 189, 'service_fee' => 50])->assertSessionHas('success');
        $this->assertSame(BrandErrand::STATUS_BUYING, $errand->fresh()->status);

        // ถ่ายใบเสร็จตอนรับของ → ลูกค้าเปิดดูได้
        $photo = fn () => UploadedFile::fake()->create('receipt.jpg', 50, 'image/jpeg');
        $job = app(RiderJobService::class)->markPickedUp($job->fresh(), $this->rider, $photo());
        $this->get(route('taladsod.errands.show', $errand))->assertOk()->assertSee('ดูรูปใบเสร็จ')->assertSee($job->fresh()->pickup_proof_image);

        // แอดมินเปลี่ยนอัตราแบ่งหลังแจ้งราคา → งานนี้ยังใช้อัตราเดิม
        Setting::set('rider.rider_share_percent', '50', 'string', 'rider');

        // ส่งถึง: คืนค่าสินค้าเต็มจำนวน + ค่าหิ้ว 80% ให้ไรเดอร์ · 20% เข้าระบบ · ลูกค้าได้งบที่เหลือคืน · เรียกซ้ำไม่จ่ายซ้ำ
        app(RiderJobService::class)->deliver($job->fresh(), $this->rider, $photo(), 13.7350, 100.5250, false);
        $this->service()->settleCompleted($errand->id);
        $this->service()->settleCompleted($errand->id);
        $this->assertSame([189.0], $this->paid(BrandErrandService::REF_ITEM, $errand));
        $this->assertSame([40.0], $this->paid(BrandErrandService::REF_SERVICE_FEE, $errand));
        $this->assertSame([10.0], $this->platformGot($errand));
        $this->assertSame([61.0], $this->paid(BrandErrandService::REF_REFUND, $errand));
        $this->assertSame('released', $errand->fresh()->escrow_status);

        // สรุปเงินหลังรับของแยกค่าหิ้วออกจากค่าสินค้า และยอดรวมผู้รับ = ยอดที่จ่ายจริง
        $split = app(HandoverService::class)->settlementFor($errand->fresh(), $job->fresh());
        $lines = array_column($split['lines'], 'amount', 'key');
        $this->assertSame([189.0, 50.0], [$lines['items'], $lines['service_fee']]);
        $this->assertEqualsWithDelta($errand->paid_amount - 61, $split['total_paid'], 0.001);
        $this->assertEqualsWithDelta($split['total_paid'], $split['rider_amount'] + $split['platform_amount'], 0.001);

        // รายได้ไรเดอร์นับค่าหิ้วสุทธิ แต่ไม่นับค่าสินค้าที่ได้คืน
        $done = $job->fresh();
        $income = round((float) $done->rider_earnings + (float) $done->shop_bonus + 40, 2);
        $summary = app(RiderEarningService::class)->summary($this->rider->fresh(), 'today');
        $this->assertSame([$income, 40.0], [$summary['gross_earnings'], $summary['carry_fee_earnings']]);
        $this->assertEqualsWithDelta($income, (float) $this->rider->fresh()->total_earnings, 0.001);
        $this->assertEqualsWithDelta($income + 189, (float) app(WalletService::class)->getOrCreateRiderWallet($this->rider->user)->fresh()->balance, 0.001);
        $this->withHeader('X-App-Build', (string) config('rider.min_app_build'))->actingAs($this->rider->user, 'sanctum')
            ->getJson('/api/v1/rider/earnings?period=today')->assertOk()
            ->assertJsonPath('data.recent_jobs.0.carry_fee', 40)->assertJsonPath('data.recent_jobs.0.rider_total', fn ($v) => abs($v - $income) < 0.001);
    }

    public function test_admin_paying_the_rider_after_a_failed_delivery_includes_the_service_fee(): void
    {
        $errand = $this->order(300);
        app(RiderJobService::class)->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);
        DB::table('brand_errands')->where('id', $errand->id)->update(['status' => BrandErrand::STATUS_REVIEW, 'item_price' => 200, 'service_fee' => 25, 'service_fee_platform' => 5]);

        $done = $this->service()->resolveReview($errand->fresh(), 'pay_rider', User::factory()->create());

        $this->assertSame([200.0], $this->paid(BrandErrandService::REF_ITEM, $errand));
        $this->assertSame([20.0], $this->paid(BrandErrandService::REF_SERVICE_FEE, $errand));
        $this->assertSame([5.0], $this->platformGot($errand));
        $this->assertEqualsWithDelta($errand->paid_amount - 225, $done->refunded_amount, 0.001);
    }

    public function test_rider_api_returns_both_amounts_and_old_payload_means_no_fee(): void
    {
        $errand = $this->order(300);
        app(RiderJobService::class)->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);
        $this->withHeader('X-App-Build', (string) config('rider.min_app_build'));
        $this->actingAs($this->rider->user, 'sanctum');
        $url = '/api/v1/rider/jobs/'.$errand->rider_job_id.'/errand/price';

        $this->postJson($url, ['price' => 150, 'service_fee' => 20])->assertOk()
            ->assertJsonPath('data.job.errand.item_price', 150)->assertJsonPath('data.job.errand.service_fee', 20)
            ->assertJsonPath('data.job.errand.service_fee_net', 16)->assertJsonPath('data.job.errand.service_fee_share_percent', 80)
            ->assertJsonPath('data.job.earnings_breakdown.carry_fee', 0);

        // ลูกค้ายืนยันแล้ว ยอดที่ไรเดอร์ได้ของงานจึงรวมค่าหิ้วสุทธิ · ถ้างานหลุดกลับไปหาไรเดอร์ใหม่ ต้องล้าง
        $this->service()->approvePrice($this->buyer, $errand->fresh(), 150, 20);
        $job = RiderJob::findOrFail($errand->rider_job_id);
        $this->assertSame(16.0, (float) $job->carry_fee);
        $this->assertEqualsWithDelta($job->rider_earnings + $job->shop_bonus + 16, $job->toApiSummary()['earnings_breakdown']['rider_total'], 0.001);
    }

    public function test_dropping_the_job_clears_the_carry_fee(): void
    {
        $errand = $this->order(300);
        $jobs = app(RiderJobService::class);
        $job = $jobs->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);
        $this->service()->proposePrice($this->rider, $job, 150, 20);
        $this->service()->approvePrice($this->buyer, $errand->fresh(), 150, 20);
        $job = $job->fresh();
        $job->status = 'pending';
        $errand->fresh()->onRiderJobStatusChanged($job, 'accepted');

        $this->assertSame([0.0, 0.0], [(float) $job->fresh()->carry_fee, (float) $errand->fresh()->service_fee_platform]);
    }

    public function test_rider_price_without_a_fee_and_bad_fee(): void
    {
        $errand = $this->order(300);
        app(RiderJobService::class)->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);
        $this->withHeader('X-App-Build', (string) config('rider.min_app_build'));
        $this->actingAs($this->rider->user, 'sanctum');
        $url = '/api/v1/rider/jobs/'.$errand->rider_job_id.'/errand/price';
        $this->postJson($url, ['price' => 150])->assertOk()->assertJsonPath('data.job.errand.service_fee', 0);
        $this->postJson($url, ['price' => 150, 'service_fee' => 'x'])->assertStatus(422);
    }

    public function test_prohibited_items_are_rejected_before_money_moves(): void
    {
        foreach ([['items' => [['name' => 'เบียร์ช้าง', 'qty' => 1]]], ['items' => [['name' => 'ไก่ทอด', 'qty' => 1, 'note' => 'แถมบุหรี่ 1 ซอง']]], ['note' => 'แวะซื้อยาแก้ไอด้วย']] as $change) {
            $this->submit(300, $change)->assertStatus(422)->assertJsonPath('code', 'ITEM_PROHIBITED');
        }

        $this->assertSame(0, BrandErrand::count());
        $this->assertSame(1000.0, (float) app(WalletService::class)->getOrCreateWallet($this->buyer)->fresh()->balance);
    }

    public function test_pages_show_plain_name_and_disclaimer_next_to_the_order_button(): void
    {
        $this->importBrands();
        $notice = 'ไทยพร้อมเป็นแค่ระบบกลางที่ช่วยให้ลูกค้าฝากไรเดอร์ซื้อของได้สะดวก ไม่ใช่ผู้ขาย พันธมิตร หรือตัวแทนของ แบรนด์ทดสอบ';
        $this->get(route('taladsod.brands.show', 'brand-test'))->assertOk()->assertSee($notice)->assertSee(route('contact').'#brand-owner', false)->assertDontSee('stroke="#d9141e"', false);
        $this->get(route('contact'))->assertOk()->assertSee('id="brand-owner"', false)->assertSee('เจ้าของแบรนด์ที่อยู่ในระบบฝากซื้อ');
        $this->get(route('taladsod.brands.show', 'kfc'))->assertOk()->assertDontSee('stroke="#d9141e"', false);
        $this->actingAs($this->buyer)->get(route('taladsod.errands.create', $this->branch))->assertOk()
            ->assertSeeInOrder(['ไม่รับฝากซื้อเหล้า', $notice, 'จ่ายและเรียกไรเดอร์'])->assertDontSee('ซึ่งอาจสูงกว่าราคาหน้าร้าน');
        $this->order(300);
        $this->get(route('taladsod.errands.index'))->assertOk()->assertSee('แบรนด์ทดสอบ สาขากลาง');
    }

    public function test_kfc_core_menu_is_ready_to_tap_and_every_item_can_be_ordered(): void
    {
        $this->importBrands();
        $kfc = ShopBrand::where('slug', 'kfc')->firstOrFail();
        $this->assertContains('ไก่ทอด 1 ชิ้น', array_column($kfc->menu_items, 'name'));
        $this->assertSame([], array_filter(array_column($kfc->menu_items, 'name'), fn ($name) => ErrandItemRules::prohibitedKind($name) !== null));
        $this->assertEquals($kfc->menu_items, ShopBrand::parseMenu($kfc->menuText()));

        $this->actingAs($this->buyer)->get(route('taladsod.errands.create', $kfc->branches()->where('is_active', true)->firstOrFail()))->assertOk()
            ->assertSee('เมนูหลัก กดเพื่อเพิ่ม')->assertSee('https://www.kfc.co.th/menu', false);

        // แบรนด์ที่ยังไม่มีเมนู: พิมพ์เองได้เหมือนเดิม ไม่มีหัวข้อเมนูว่าง ๆ
        $this->get(route('taladsod.errands.create', $this->branch))->assertOk()->assertDontSee('เมนูหลัก กดเพื่อเพิ่ม')->assertSee('เพิ่มรายการ');
    }

    public function test_menu_migration_keeps_what_the_admin_edited(): void
    {
        $this->importBrands();
        $kfc = ShopBrand::where('slug', 'kfc')->firstOrFail();
        $kfc->update(['menu_items' => [], 'official_url' => 'https://example.com/']);
        (require database_path('migrations/2026_12_24_110000_add_menu_to_shop_brands.php'))->up();

        $this->assertSame([], $kfc->fresh()->menu_items);
        $this->assertSame('https://example.com/', $kfc->fresh()->official_url);
    }

    public function test_removed_brand_disappears_and_old_links_still_land_somewhere(): void
    {
        $this->importBrands();
        $running = $this->order(300);
        ShopBrand::where('slug', 'kfc')->update(['is_active' => false]);
        $this->get(route('taladsod.brands.show', 'no-such-brand'))->assertNotFound();
        $first = ShopBrand::where('is_active', true)->orderBy('sort_order')->value('slug');
        $this->get('/taladsod/brands/kfc')->assertRedirect(route('taladsod.brands.show', $first));
        $this->get(route('taladsod.brands.index'))->assertRedirect(route('taladsod.brands.show', $first));

        ShopBrand::query()->update(['is_active' => false]);
        $this->get('/taladsod/brands/kfc')->assertRedirect(route('taladsod.home'));
        $this->actingAs($this->buyer)->postJson(route('taladsod.errands.quote', $this->branch), ['lat' => 13.7350, 'lng' => 100.5250])->assertStatus(422);

        // งานที่จ่ายเงินไปแล้วทำต่อได้
        $job = app(RiderJobService::class)->accept(RiderJob::findOrFail($running->rider_job_id), $this->rider);
        $this->service()->proposePrice($this->rider, $job, 100, 0);
        $this->get(route('taladsod.errands.show', $running))->assertOk()->assertSee('฿100.00');
    }

    public function test_banner_migration_only_replaces_untouched_text(): void
    {
        $this->importBrands();
        $rows = fn () => DB::table('mobile_banners')->whereIn('campaign_key', ['brand-shops-2026-home', 'brand-shops-2026-market'])->orderBy('campaign_key');
        $this->assertSame(['หาร้านใกล้คุณบนแผนที่', 'หาร้านใกล้คุณบนแผนที่'], $rows()->pluck('title')->all());

        $rows()->update(['title' => 'KFC ใกล้คุณอยู่ตรงไหน?']);
        DB::table('mobile_banners')->where('campaign_key', 'brand-shops-2026-market')->update(['title' => 'แอดมินแก้เอง']);
        (require database_path('migrations/2026_12_24_100000_split_errand_service_fee_and_neutral_banner.php'))->up();

        $this->assertSame(['หาร้านใกล้คุณบนแผนที่', 'แอดมินแก้เอง'], $rows()->pluck('title')->all());
    }

    /** (เจ้าของสั่ง 2026-12-25) ค่าหิ้วแบ่งสูตรเดียวกับค่าเที่ยว: 50 บาท = ไรเดอร์ 40 · CEO 0.50 · คีย์แมน 1 · 20 ชั้น 2.50 · ที่เหลือแพลตฟอร์ม 6 */
    public function test_the_service_fee_is_shared_with_the_ceo_keyman_and_business_line_but_never_the_goods_or_tip(): void
    {
        [$ceo, $keyman, $leaderUser] = [$this->user(0), $this->user(0), $this->user(0)];
        // สาขาทดสอบอยู่ อ.บางรัก กทม. (1004)
        $amp = app(ThaiAmphoeLocator::class)->locate(13.7291, 100.5210);
        $this->assertNotNull($amp);
        $claim = new ZoneClaim(['user_id' => $keyman->id, 'amp_code' => $amp, 'pro_code' => substr($amp, 0, 2)]);
        $claim->forceFill(['created_at' => now()->subYear()])->save();
        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'], GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'], GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'], GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => [(string) $ceo->id, 'string'], GpSplitService::KEY_KEYMEN_USER_IDS => [json_encode([$keyman->id]), 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
            GpSplitService::KEY_RIDER_FEE_SINCE => [now()->subMinute()->toDateTimeString(), 'string'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }
        $plan = MlmPlan::create(['name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-errand-fee', 'type' => 'hybrid', 'is_active' => true, 'is_default' => true]);
        $member = fn (User $user, ?MlmMember $sponsor, string $type) => MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'ERR'.$user->id, 'original_sponsor_id' => $sponsor?->id, 'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? 2 : 1, 'unilevel_path' => $sponsor ? '/'.$sponsor->id : '', 'member_type' => $type,
            'business_since' => $type === 'business' ? now() : null, 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
        $member($this->buyer, $member($leaderUser, null, 'business'), 'consumer');

        $this->submit(300, ['tip' => 20])->assertOk();
        $errand = BrandErrand::latest('id')->firstOrFail();
        $job = app(RiderJobService::class)->accept(RiderJob::findOrFail($errand->rider_job_id), $this->rider);
        $this->service()->proposePrice($this->rider, $job, 189, 50);
        $this->actingAs($this->buyer)->post(route('taladsod.errands.approve', $errand), ['price' => 189, 'service_fee' => 50])->assertSessionHas('success');
        $photo = fn () => UploadedFile::fake()->create('receipt.jpg', 50, 'image/jpeg');
        $job = app(RiderJobService::class)->markPickedUp($job->fresh(), $this->rider, $photo());
        app(RiderJobService::class)->deliver($job->fresh(), $this->rider, $photo(), 13.7350, 100.5250, false);
        $this->service()->settleCompleted($errand->id);
        $this->artisan('gp:split-rider-fees')->assertSuccessful();

        $rows = RiderFeeSplitPayout::where('source_type', RiderFeeSplitPayout::SOURCE_ERRAND)->where('source_id', $errand->id)->get();
        $got = fn (User $user) => (float) $rows->where('user_id', $user->id)->sum(fn ($r) => (float) $r->amount);
        $this->assertSame([0.5, 1.0, 0.4, 0.0], [$got($ceo), $got($keyman), $got($leaderUser), $got($this->buyer)]);
        $this->assertEqualsWithDelta(5.0, $rows->sum(fn ($r) => (float) $r->amount), 0.0001);
        $this->assertSame($errand->order_number, $rows->first()->order_number);
        $this->assertSame([40.0], $this->paid(BrandErrandService::REF_SERVICE_FEE, $errand));
        $this->assertSame([189.0], $this->paid(BrandErrandService::REF_ITEM, $errand));

        // ค่าวิ่งของงานเดียวกันแบ่งแยกอีกก้อน จากค่าวิ่งล้วน ไม่รวมทิป
        $trip = RiderFeeSplitPayout::where('source_type', RiderFeeSplitPayout::SOURCE_TRIP)->where('source_id', $job->id)->get();
        $this->assertEqualsWithDelta(intdiv((int) round((float) $job->fresh()->platform_fee * 100), 2) / 100, $trip->sum(fn ($r) => (float) $r->amount), 0.0001);
        $this->assertSame(2, DB::table('rider_fee_splits')->count());
        $this->assertSame(2, DB::table('rider_fee_splits')->where('zone_user_id', $keyman->id)->count());
    }

    /**
     * ใส่แบรนด์ สาขา เมนู และแบนเนอร์ด้วย migration ตัวจริง
     *
     * CI โหลดฐานจาก schema dump ที่มีแต่โครงตาราง แถวที่ migration เคยใส่จึงไม่มี (รันซ้ำบนฐานที่มีแล้วก็ไม่เปลี่ยนอะไร)
     */
    private function importBrands(): void
    {
        foreach (['2026_12_22_170100_import_shop_brand_branches_and_banners', '2026_12_24_100000_split_errand_service_fee_and_neutral_banner', '2026_12_24_110000_add_menu_to_shop_brands'] as $name) {
            (require database_path("migrations/{$name}.php"))->up();
        }
    }

    private function service(): BrandErrandService
    {
        return app(BrandErrandService::class);
    }

    private function user(float $balance): User
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        app(WalletService::class)->getOrCreateWallet($user)->forceFill(['balance' => $balance])->save();

        return $user;
    }

    private function submit(float $budget, array $change = [])
    {
        $quote = $this->actingAs($this->buyer)->postJson(route('taladsod.errands.quote', $this->branch), ['lat' => 13.7350, 'lng' => 100.5250])->assertOk()->json('data');

        return $this->postJson(route('taladsod.errands.store'), array_merge([
            'quote_ref' => $quote['quote_ref'], 'budget' => $budget, 'tip' => 0, 'address' => 'บ้านเลขที่ 1 ถนนทดสอบ',
            'items' => [['name' => 'ไก่ทอด', 'qty' => 2, 'note' => 'ไม่เผ็ด']],
        ], $change));
    }

    private function order(float $budget): BrandErrand
    {
        $this->submit($budget)->assertOk();

        return BrandErrand::latest('id')->firstOrFail();
    }

    /**
     * @return array<int, float>
     */
    private function paid(string $ref, BrandErrand $errand): array
    {
        return WalletTransaction::where('reference_type', $ref)->where('reference_id', $errand->id)->pluck('amount')->map(fn ($a) => (float) $a)->all();
    }

    /**
     * @return array<int, float>
     */
    private function platformGot(BrandErrand $errand): array
    {
        return PlatformTransaction::where('source_type', BrandErrand::JOB_TYPE)->where('source_id', $errand->id)
            ->where('sub_type', BrandErrandService::PLATFORM_SUB_TYPE)->pluck('amount')->map(fn ($a) => (float) $a)->all();
    }

    private function assertCode(string $code, callable $do): void
    {
        try {
            $do();
            $this->fail("ต้องได้ {$code}");
        } catch (FreshMarketException $e) {
            $this->assertSame($code, $e->errorCode());
        }
    }
}
