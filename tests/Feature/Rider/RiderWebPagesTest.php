<?php

namespace Tests\Feature\Rider;

use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\MenuService;
use App\Services\RiderDispatchService;
use App\Services\RiderJobService;
use App\Services\WalletService;
use App\Support\RiderWebUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Rider\Fixtures\FakeDeliverableSource;
use Tests\TestCase;

/**
 * หน้าเว็บไรเดอร์ (ธีมโนวาเต็ม) (/rider/*) — ทุกหน้าเปิดได้จริงตามสถานะไรเดอร์ (ต้องใช้ MySQL รันบน CI)
 *
 * ครอบคลุม gap จาก audit 2026-09-25:
 *   - RIDER-07 / GAP-01 หน้าเว็บไรเดอร์ขาด view 6 หน้า (เปิดแล้ว 500) + ไม่มีเมนู
 *   - ยังไม่สมัคร / รอตรวจ / ถูกปฏิเสธ / อนุมัติแล้ว / ถูกระงับ → แต่ละหน้าได้ 200 หรือพาไปหน้าที่ถูก
 *   - สมัครจากเว็บต้องยินยอม PDPA และบันทึกเวลาไว้
 *   - เมนูผู้ใช้มี ไรเดอร์ / คำสั่งซื้อของฉัน / ที่อยู่จัดส่ง / ตลาดไทยพร้อม / สมัครเปิดร้าน
 */
#[Group('rider')]
class RiderWebPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PICKUP_LAT = 13.7291;

    private const PICKUP_LNG = 100.5210;

    protected function setUp(): void
    {
        parent::setUp();

        // ไรเดอร์รอบ 2: เปิดระบบสแกนส่งมอบไว้เหมือน prod — คำขอในชุดนี้ไม่มี X-App-Build ≥ 43 จึงยังเป็นงานแบบเดิม
        // (ปุ่ม "ส่งสำเร็จ") ตามด่านตอนรับงาน · งานที่ต้องสแกนส่งมอบทดสอบใน tests/Feature/RiderR2
        \App\Models\Setting::set('rider.handover_enabled', '1', 'boolean', 'rider');

        Http::fake();
        Storage::fake('public');
        Storage::fake('local');
        Cache::flush();
        FakeDeliverableSource::reset();

        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        // ชุดนี้ใช้ปุ่ม "รับของแล้ว" แบบเดิม → ปิดบังคับสแกนรับของที่ร้าน (2026-12-17)
        Setting::set('rider.pickup_scan_required', '0', 'boolean', 'rider');
        Setting::set('rider.dispatch_mode', 'broadcast', 'string', 'rider');
    }

    // =====================================================
    // ยังไม่สมัคร
    // =====================================================

    public function test_user_without_rider_sees_register_form_and_other_pages_redirect_there(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        // (2026-11-02) หน้าไรเดอร์ย้ายเข้าธีมโนวาเต็มแล้ว (layouts.user-nova) — ไม่ใช่โหมดสะพาน nvm-v4
        $this->actingAs($user)->get(route('user.rider.register'))
            ->assertOk()
            ->assertSee('nvm-body', false)
            ->assertSee('nvm-card', false)
            ->assertSee('name="pdpa_consent"', false)
            ->assertSee('name="id_card_number"', false)
            ->assertSee(route('user.rider.register.submit'), false);

        foreach (['dashboard', 'status', 'documents', 'jobs', 'earnings', 'settings'] as $page) {
            $this->actingAs($user)->get(route('user.rider.'.$page))
                ->assertRedirect(route('user.rider.register'));
        }
    }

    public function test_web_registration_requires_pdpa_consent_and_records_it(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->from(route('user.rider.register'))
            ->post(route('user.rider.register.submit'), $this->registration(['pdpa_consent' => null]))
            ->assertRedirect(route('user.rider.register'))
            ->assertSessionHasErrors('pdpa_consent');
        $this->assertFalse(Rider::where('user_id', $user->id)->exists());

        $this->actingAs($user)
            ->post(route('user.rider.register.submit'), $this->registration())
            ->assertRedirect(route('user.rider.documents'));

        $rider = Rider::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $rider->status);
        $this->assertNotNull($rider->getAttribute('pdpa_consent_at'));
    }

    // =====================================================
    // รอตรวจ / ถูกปฏิเสธ
    // =====================================================

    public function test_pending_rider_pages(): void
    {
        $rider = $this->makeRider(['status' => 'pending', 'availability' => 'offline', 'approved_at' => null, 'share_location_consent_at' => null]);
        $user = $rider->user;

        $this->actingAs($user)->get(route('user.rider.dashboard'))->assertRedirect(route('user.rider.status'));
        $this->actingAs($user)->get(route('user.rider.jobs'))->assertRedirect(route('user.rider.status'));
        $this->actingAs($user)->get(route('user.rider.earnings'))->assertRedirect(route('user.rider.status'));

        $this->actingAs($user)->get(route('user.rider.status'))
            ->assertOk()->assertSee('nvm-card', false)->assertSee('รอตรวจสอบ')->assertSee(route('user.rider.documents'), false);

        $this->actingAs($user)->get(route('user.rider.documents'))
            ->assertOk()->assertSee('nvm-card', false)->assertSee('เอกสารไรเดอร์')
            ->assertSee('name="document_type"', false)->assertSee(route('user.rider.documents.upload'), false);

        $this->actingAs($user)->get(route('user.rider.register'))
            ->assertOk()->assertSee('nvm-card', false)->assertSee('แก้ไขใบสมัคร');

        $this->actingAs($user)->get(route('user.rider.settings'))
            ->assertOk()->assertSee('nvm-card', false)->assertSee(route('user.rider.settings.update'), false);
    }

    /** ผู้สมัครที่ยังไม่ยืนยันตัวตน แอดมินอนุมัติไม่ได้ → หน้าสถานะต้องบอกให้ยืนยัน ไม่ใช่บอกแค่ "ทีมงานกำลังตรวจ" */
    public function test_pending_rider_without_kyc_is_told_to_verify_on_status_page(): void
    {
        $rider = $this->makeRider(array_merge($this->pendingWithDocuments(), ['pdpa_consent_at' => now()]));
        $rider->user->forceFill(['kyc_status' => 'not_submitted', 'kyc_verified_at' => null])->save();

        $this->actingAs($rider->user->fresh())->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee('ยืนยันตัวตนก่อน ทีมงานจึงจะอนุมัติได้')
            ->assertSee(route('user.kyc.index'), false)
            ->assertSee('ยืนยันบนเว็บ')
            ->assertDontSee('ยืนยันในแอป (Android)')
            ->assertDontSee('ทีมงานกำลังตรวจสอบใบสมัครและเอกสารของคุณ')
            ->assertDontSee('ใบสมัครนี้ยังไม่มีความยินยอม PDPA');

        // แอดมินเปิด AI eKYC → มีปุ่มทำในแอปเพิ่มมา
        \App\Services\Ekyc\EkycGate::setAiEnabled(true);
        $this->actingAs($rider->user->fresh())->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee(url('/app/download'), false)
            ->assertSee('ยืนยันในแอป (Android)');

        // iPhone: แอปมีเฉพาะ Android → เหลือปุ่มยืนยันบนเว็บในกล่องนี้
        $this->actingAs($rider->user->fresh())
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)')
            ->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee('ยืนยันบนเว็บ')
            ->assertDontSee('ยืนยันในแอป (Android)');
    }

    public function test_pending_rider_waiting_for_kyc_review_sees_waiting_state(): void
    {
        $rider = $this->makeRider(array_merge($this->pendingWithDocuments(), ['pdpa_consent_at' => now()]));
        $rider->user->forceFill(['kyc_status' => 'pending', 'kyc_verified_at' => null])->save();

        $this->actingAs($rider->user->fresh())->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee('กำลังตรวจการยืนยันตัวตน')
            ->assertDontSee('ยืนยันตัวตนก่อน ทีมงานจึงจะอนุมัติได้');
    }

    public function test_pending_rider_without_pdpa_consent_is_told_to_resubmit(): void
    {
        $rider = $this->makeRider(array_merge($this->pendingWithDocuments(), ['pdpa_consent_at' => null]));

        $this->actingAs($rider->user)->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee('ใบสมัครนี้ยังไม่มีความยินยอม PDPA')
            ->assertSee(route('user.rider.register'), false)
            ->assertDontSee('ยืนยันตัวตนก่อน ทีมงานจึงจะอนุมัติได้');
    }

    /** ทำครบแล้ว → ข้อความเดิม "ทีมงานกำลังตรวจ" และ API ไม่มีสิ่งค้าง */
    public function test_pending_rider_with_everything_done_sees_team_is_reviewing(): void
    {
        $rider = $this->makeRider(array_merge($this->pendingWithDocuments(), ['pdpa_consent_at' => now()]));

        $this->actingAs($rider->user)->get(route('user.rider.status'))
            ->assertOk()
            ->assertSee('ทีมงานกำลังตรวจสอบใบสมัครและเอกสารของคุณ')
            ->assertDontSee('ยืนยันตัวตนก่อน ทีมงานจึงจะอนุมัติได้');

        $accounts = app(\App\Services\RiderAccountService::class);
        $this->assertSame([], $accounts->statusPayload($rider)['approval_blockers']);

        $rider->user->forceFill(['kyc_status' => 'not_submitted', 'kyc_verified_at' => null])->save();
        $this->assertSame(['KYC_REQUIRED'], $accounts->statusPayload($rider->fresh())['approval_blockers']);
    }

    public function test_rejected_rider_sees_reason_and_can_reapply(): void
    {
        $rider = $this->makeRider([
            'status' => 'rejected',
            'availability' => 'offline',
            'approved_at' => null,
            'rejection_reason' => 'รูปบัตรไม่ชัด',
        ]);

        $this->actingAs($rider->user)->get(route('user.rider.status'))
            ->assertOk()->assertSee('รูปบัตรไม่ชัด')->assertSee(route('user.rider.register'), false);

        $this->actingAs($rider->user)->get(route('user.rider.register'))
            ->assertOk()->assertSee('ส่งใบสมัครใหม่')->assertSee('รูปบัตรไม่ชัด');
    }

    // =====================================================
    // อนุมัติแล้ว
    // =====================================================

    public function test_approved_rider_pages_render_with_available_jobs(): void
    {
        $rider = $this->makeRider();
        $job = $this->createJob();
        $user = $rider->user;

        $this->actingAs($user)->get(route('user.rider.register'))->assertRedirect(route('user.rider.dashboard'));
        $this->actingAs($user)->get(route('user.rider.status'))->assertRedirect(route('user.rider.dashboard'));

        // (2026-10-13) รับงานในแอปเท่านั้น — เว็บเห็นงาน (อ่านอย่างเดียว) + แบนเนอร์ดาวน์โหลดแอป ไม่มีปุ่มรับงาน/สวิตช์เปิดรับงาน
        $this->actingAs($user)->get(route('user.rider.dashboard'))
            ->assertOk()
            ->assertSee('nvm-body', false)
            ->assertSee('theme-nova/member/rider.css', false)
            ->assertSee('รายได้วันนี้')
            ->assertSee((string) $job->job_number)
            ->assertSee('รับงานและทำงานส่งได้ผ่านแอป Thai Prompt APP เท่านั้น')
            ->assertSee(url('/app/download'), false)
            ->assertSee('ดาวน์โหลดแอป')
            ->assertDontSee('รับงานนี้')
            ->assertDontSee('/jobs/'.$job->id.'/accept', false)
            ->assertSee('แตะเพื่อปิดรับงาน') // online อยู่ → ปิดรับงานบนเว็บได้
            ->assertDontSee('แตะเพื่อเปิดรับงาน')
            ->assertSee(route('user.rider.jobs.show', $job), false)
            ->assertDontSee('ยินยอมให้ลูกค้าเห็นตำแหน่งของคุณระหว่างส่งงาน');

        foreach (['available', 'current', 'history'] as $tab) {
            $this->actingAs($user)->get(route('user.rider.jobs', ['tab' => $tab]))->assertOk()->assertSee('nvm-card', false);
        }
        $this->actingAs($user)->get(route('user.rider.jobs', ['tab' => 'available']))->assertSee((string) $job->job_number);

        foreach (['today', 'week', 'month', 'all'] as $period) {
            $this->actingAs($user)->get(route('user.rider.earnings', ['period' => $period]))->assertOk()->assertSee('รายได้ของคุณ');
        }

        $this->actingAs($user)->get(route('user.rider.documents'))->assertOk()->assertSee('nvm-card', false);
        $this->actingAs($user)->get(route('user.rider.settings'))
            ->assertOk()->assertSee('name="preferred_job_types[]"', false)->assertSee('ยินยอมแล้ว');

        // งานที่ยังเปิดรับ → อ่านรายละเอียดได้ (ไม่เห็นชื่อ/เบอร์ลูกค้า) แต่ไม่มีปุ่มรับงาน — ให้รับในแอป
        $this->actingAs($user)->get(route('user.rider.jobs.show', $job))
            ->assertOk()
            ->assertSee('ดาวน์โหลดแอป')
            ->assertSee('กดรับงานจากรายการงานใกล้คุณ')
            ->assertDontSee('รับงานนี้')
            ->assertDontSee(route('user.rider.jobs.accept', $job), false)
            ->assertDontSee('0822222222');

        // ปิดรับงานบนเว็บได้ · เปิดรับงานบนเว็บไม่ได้ (APP_ONLY)
        $this->actingAs($user)->postJson(route('user.rider.availability'), ['availability' => 'offline'])
            ->assertOk()->assertJsonPath('data.availability', 'offline');
        $this->actingAs($user)->postJson(route('user.rider.availability'), ['availability' => 'online'])
            ->assertStatus(403)->assertJsonPath('code', 'APP_ONLY');
        $this->assertSame('offline', $rider->fresh()->availability);
    }

    public function test_approved_rider_without_consent_sees_consent_card(): void
    {
        $rider = $this->makeRider(['share_location_consent_at' => null]);

        $this->actingAs($rider->user)->get(route('user.rider.dashboard'))
            ->assertOk()
            ->assertSee('ยินยอมให้ลูกค้าเห็นตำแหน่งของคุณระหว่างส่งงาน')
            ->assertSee('giveConsent()', false);
    }

    public function test_job_detail_follows_the_job_through_delivery(): void
    {
        // ชุดนี้ดูหน้าเว็บตามสถานะงาน — ปิดระบบสแกนส่งมอบ เพื่อปิดงานด้วยปุ่มส่งของแบบเดิม (ทางที่เหลือเมื่อแอดมินปิดระบบ)
        Setting::set('rider.handover_enabled', '0', 'boolean', 'rider');

        $rider = $this->makeRider();
        $job = $this->createJob();
        $user = $rider->user;
        $service = app(RiderJobService::class);

        $service->accept($job, $rider->fresh());

        // งานที่กำลังส่ง: เห็นข้อมูลลูกค้า แต่ไม่มีปุ่มทำงาน/หน้าทำงานบนเว็บ — อัปเดตสถานะในแอป
        $this->actingAs($user)->get(route('user.rider.jobs.show', $job))
            ->assertOk()
            ->assertSee('0822222222')
            ->assertSee('ดาวน์โหลดแอป')
            ->assertDontSee('เริ่มเดินทางไปรับของ')
            ->assertDontSee('ยืนยันรับของแล้ว')
            ->assertDontSee('ยืนยันส่งสำเร็จ')
            ->assertDontSee(route('taladsod.rider.active-job', $job), false);

        $this->actingAs($user)->get(route('user.rider.dashboard'))
            ->assertOk()->assertSee('งานที่กำลังทำ')->assertSee('อัปเดตสถานะงานในแอป')
            ->assertDontSee(route('taladsod.rider.active-job', $job), false);
        $this->actingAs($user)->get(route('user.rider.jobs', ['tab' => 'current']))
            ->assertOk()->assertSee((string) $job->job_number);

        $service->markPickedUp($job->fresh(), $rider->fresh());

        $this->actingAs($user)->get(route('user.rider.jobs.show', $job))
            ->assertOk()
            ->assertDontSee('ยืนยันส่งสำเร็จ')
            ->assertDontSee('name="reason_code"', false);

        $service->deliver($job->fresh(), $rider->fresh(), UploadedFile::fake()->create('d.jpg', 80, 'image/jpeg'), null, null, false);

        $done = $job->fresh();
        $this->assertSame('completed', $done->status);

        $this->actingAs($user)->get(route('user.rider.jobs.show', $job))
            ->assertOk()
            ->assertSee('ส่งสำเร็จ!')
            ->assertSee('+฿'.RiderWebUi::money($done->rider_earnings))
            ->assertDontSee('ยืนยันส่งสำเร็จ');

        $this->actingAs($user)->get(route('user.rider.earnings', ['period' => 'today']))
            ->assertOk()->assertSee((string) $job->job_number);
        $this->actingAs($user)->get(route('user.rider.jobs', ['tab' => 'history']))
            ->assertOk()->assertSee((string) $job->job_number);
    }

    public function test_suspended_rider_dashboard_shows_banner(): void
    {
        $rider = $this->makeRider(['status' => 'suspended', 'availability' => 'offline', 'suspension_reason' => 'ส่งของช้าหลายครั้ง', 'suspended_at' => now()]);

        $this->actingAs($rider->user)->get(route('user.rider.dashboard'))
            ->assertOk()->assertSee('ถูกระงับ')->assertSee('ส่งของช้าหลายครั้ง');

        $this->actingAs($rider->user)->get(route('user.rider.jobs'))->assertOk()->assertSee('บัญชียังรับงานไม่ได้');
    }

    // =====================================================
    // เมนู
    // =====================================================

    public function test_user_menu_has_rider_orders_address_market_and_shop_entries(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $menus = collect(app(MenuService::class)->getMenuForRole('user', $user))->keyBy('id');

        foreach (['rider' => '/rider', 'shipping-addresses' => '/shipping-addresses', 'taladsod' => '/taladsod', 'seller-apply' => '/user/seller-apply'] as $id => $path) {
            $this->assertTrue($menus->has($id), "missing user menu {$id}");
            $this->assertStringEndsWith($path, (string) $menus[$id]['url']);
        }

        $orders = collect($menus['my-orders']['submenu'] ?? [])->pluck('url')->all();
        $this->assertContains(route('orders.index'), $orders);
        $this->assertContains(route('taladsod.orders'), $orders);
    }

    // =====================================================
    // ตัวช่วยแสดงผล (ไม่แตะ DB)
    // =====================================================

    public function test_thai_date_helper_does_not_corrupt_day_matching_year_digits(): void
    {
        // วันที่ 26 ปี 2026 เวลา 14:26 — macro thaidate() เดิมแทน "26" ทั้งหมดเป็น "69"
        $this->assertSame('26 ก.ย. 2569 14:26', RiderWebUi::date('2026-09-26T14:26:00+07:00'));
        $this->assertSame('—', RiderWebUi::date(null));
        $this->assertSame('1,250', RiderWebUi::money(1250));
        $this->assertSame('42.50', RiderWebUi::money(42.5));
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        return array_filter(array_merge([
            'full_name' => 'สมหญิง ขยันส่ง',
            'phone' => '0898765432',
            'id_card_number' => '3100200345676',
            'birth_date' => now()->subYears(30)->toDateString(),
            'address' => '12/3 ถ.เจริญกรุง เขตบางรัก กรุงเทพมหานคร 10500',
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '2กค 5678',
            'pdpa_consent' => '1',
        ], $overrides), fn ($v) => $v !== null);
    }

    private function createJob(): RiderJob
    {
        $holder = User::factory()->create();
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        FakeDeliverableSource::configure((int) $holder->id, [
            'pickup' => [
                'name' => 'ร้านป้าแดง',
                'address' => 'ตลาดบางรัก เขตบางรัก กรุงเทพมหานคร',
                'latitude' => self::PICKUP_LAT,
                'longitude' => self::PICKUP_LNG,
                'phone' => '0811111111',
                'notes' => null,
            ],
            'dropoff' => [
                'name' => 'คุณลูกค้า',
                'address' => '88/8 ซ.เจริญกรุง 30 เขตบางรัก กรุงเทพมหานคร 10500',
                'latitude' => 13.7400,
                'longitude' => 100.5300,
                'phone' => '0822222222',
                'notes' => null,
            ],
            'cod' => 0,
            'party' => [(int) $buyer->id, (int) $seller->id],
            'customer_id' => (int) $buyer->id,
        ]);

        $source = FakeDeliverableSource::findOrFail($holder->id);

        return app(RiderDispatchService::class)->createJobForSource($source, 'fresh_market')->fresh();
    }

    /**
     * ใบสมัครรอตรวจที่เอกสารครบ (มอเตอร์ไซค์: บัตร + รูปหน้า + ใบขับขี่ + ทะเบียนรถ)
     *
     * @return array<string, mixed>
     */
    private function pendingWithDocuments(): array
    {
        $columns = collect(\App\Services\RiderAccountService::DOCUMENT_TYPES)
            ->mapWithKeys(fn (array $meta, string $type) => [$meta['column'] => "riders/test/{$type}.jpg"])
            ->all();

        return array_merge($columns, ['status' => 'pending', 'availability' => 'offline', 'approved_at' => null]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeRider(array $overrides = [], float $walletBalance = 0): Rider
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save(); // ไรเดอร์ต้องผ่าน eKYC ก่อนเปิดรับงาน/รับงาน (2026-10-13)

        $rider = new Rider;
        $rider->forceFill(array_merge([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'online',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '1กข 1234',
            'gps_permission_granted' => true,
            'last_latitude' => self::PICKUP_LAT + 0.001,
            'last_longitude' => self::PICKUP_LNG + 0.001,
            'last_location_update' => now(),
            'share_location_consent_at' => now(),
            'approved_at' => now(),
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ], $overrides))->save();

        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $walletBalance])->save();

        return $rider->fresh();
    }
}
