<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerProfile;
use App\Services\GpSplitService;
use App\Services\MenuService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * หนังสือแต่งตั้งผู้จัดการเขต + ใบประกาศ (เจ้าของสั่ง 2026-12-18)
 *
 * - เมนู/หน้า/การออกหนังสือ: เฉพาะไอดี CEO และซูเปอร์แอดมิน (แอดมินทั่วไปและสมาชิก = 403 และไม่เห็นเมนู)
 * - ผู้รับต้องเป็นคีย์แมนที่ลงทะเบียน + จองอำเภอบนแผนที่แล้ว เขตในหนังสือมาจากอำเภอที่จองไว้
 * - ลิงก์ใบประกาศออนไลน์เปิดได้โดยไม่ล็อกอิน และแสดงสถานะเพิกถอนทันที
 */
class ZoneAppointmentTest extends TestCase
{
    use RefreshDatabase;

    /** ชื่อตามทะเบียนนิติบุคคล */
    private const COMPANY = 'บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด';

    private User $ceo;

    private User $keyman;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // ชุดนี้ไม่ได้ทดสอบเกณฑ์คุณสมบัติผู้จัดการเขต
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map');

        $this->ceo = User::factory()->create(['role' => 'user', 'name' => 'ดร.ซีอีโอ ทดสอบ']);
        $this->keyman = User::factory()->create(['role' => 'user', 'name' => 'นายผู้จัดการ เขตทดสอบ']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมาชิกทั่วไป']);

        Setting::set(GpSplitService::KEY_CEO_USER_ID, (string) $this->ceo->id, 'integer', 'gp_split');
        // (2026-12-19 ข้อ 5) ผู้จัดการเขตใช้รายชื่อของตัวเอง แยกจากคีย์แมน GP
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->keyman->id]), 'json', 'zone_map');

        ZoneManagerProfile::create(['user_id' => $this->keyman->id, 'display_name' => 'ผจก.เขตพระนคร', 'color' => '#A855F7']);
        // พระนคร + ดุสิต (กรุงเทพฯ) และ เมืองขอนแก่น
        foreach ([['1001', '10'], ['1002', '10'], ['4001', '40']] as [$amp, $pro]) {
            ZoneClaim::create(['user_id' => $this->keyman->id, 'amp_code' => $amp, 'pro_code' => $pro]);
        }
    }

    private function issuePayload(array $over = []): array
    {
        return array_merge([
            'user_id' => $this->keyman->id,
            'appointee_name' => 'นายผู้จัดการ เขตทดสอบ',
            'position_title' => 'ผู้จัดการเขต',
            'effective_date' => '2026-12-18',
            'responsibilities' => "1. ดูแลร้านค้าในเขต\nรายงานผลทุกเดือน\n\n",
        ], $over);
    }

    public function test_only_ceo_and_super_admin_can_open_the_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $super = User::factory()->create(['role' => 'admin']);
        $super->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($this->ceo)->get(route('user.zone-appointments.index'))->assertOk()->assertSee('แต่งตั้งผู้จัดการเขต');
        $this->actingAs($super)->get(route('user.zone-appointments.index'))->assertOk();
        $this->actingAs($this->member)->get(route('user.zone-appointments.index'))->assertForbidden();
        $this->actingAs($this->keyman)->post(route('user.zone-appointments.store'), $this->issuePayload())->assertForbidden();
        $this->actingAs($admin)->get(route('user.zone-appointments.index'))->assertForbidden();

        $this->assertSame(0, ZoneManagerAppointment::count());
    }

    public function test_menu_is_shown_to_ceo_but_hidden_from_members_and_plain_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $menus = app(MenuService::class);
        $has = fn (User $u) => collect($menus->getMenuForRole('user', $u))->contains(fn ($m) => ($m['id'] ?? null) === 'zone-appointments');

        $this->assertTrue($has($this->ceo));
        $this->assertFalse($has($this->member));
        $this->assertFalse($has($admin));
    }

    public function test_ceo_issues_appointment_with_territory_from_zone_map(): void
    {
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.signer'), [
            'signer_name' => 'ดร.ซีอีโอ ทดสอบ',
            'signer_title' => 'ประธานเจ้าหน้าที่บริหาร (CEO) Thaiprompt Platform',
        ])->assertRedirect();

        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload())
            ->assertRedirect(route('user.zone-appointments.index'));

        $a = ZoneManagerAppointment::firstOrFail();
        $this->assertSame('ZM-2569/0001', $a->appointment_no);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $a->verify_code);
        $this->assertSame(3, $a->amphoe_count);
        $this->assertSame(['กรุงเทพมหานคร', 'ขอนแก่น'], $a->provinceNames());
        $this->assertSame(['พระนคร', 'ดุสิต'], $a->territory[0]['amphoes']);
        // เลขข้อที่พิมพ์มาถูกตัด บรรทัดว่างถูกทิ้ง
        $this->assertSame(['ดูแลร้านค้าในเขต', 'รายงานผลทุกเดือน'], $a->responsibilities);
        $this->assertSame('ดร.ซีอีโอ ทดสอบ', $a->signer_name);
        $this->assertSame($this->ceo->id, $a->issued_by);

        // ฉบับที่สองในปีเดียวกันได้เลขถัดไป
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload());
        $this->assertSame('ZM-2569/0002', ZoneManagerAppointment::latest('id')->value('appointment_no'));
    }

    public function test_cannot_appoint_non_keyman_or_keyman_without_claims(): void
    {
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload(['user_id' => $this->member->id]))
            ->assertSessionHas('error');

        ZoneClaim::where('user_id', $this->keyman->id)->delete();
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload())
            ->assertSessionHas('error');

        $this->assertSame(0, ZoneManagerAppointment::count());
    }

    public function test_signature_drawn_on_screen_is_copied_into_the_appointment(): void
    {
        $png = 'data:image/png;base64,'.base64_encode($this->tinyPng());

        $this->actingAs($this->ceo)->post(route('user.zone-appointments.signer'), [
            'signer_name' => 'ดร.ซีอีโอ ทดสอบ',
            'signer_title' => 'CEO',
            'signature_data' => $png,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload());
        $a = ZoneManagerAppointment::firstOrFail();

        $this->assertNotNull($a->signature_path);
        Storage::disk('local')->assertExists($a->signature_path);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $a->signatureDataUri());

        // ข้อมูลลายเซ็นปลอม (ไม่ใช่ PNG data URI) ถูกปฏิเสธ
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.signer'), [
            'signer_name' => 'x', 'signer_title' => 'y', 'signature_data' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('signature_data');
    }

    public function test_print_pages_and_public_certificate(): void
    {
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.signer'), ['signer_name' => 'ดร.ซีอีโอ ทดสอบ', 'signer_title' => 'CEO']);
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload());
        $a = ZoneManagerAppointment::firstOrFail();

        $this->actingAs($this->ceo)->get(route('user.zone-appointments.letter', $a))
            ->assertOk()->assertSee('แต่งตั้งผู้จัดการเขต')->assertSee('พระนคร')->assertSee($a->verify_code)
            ->assertSee(self::COMPANY)
            // กฎค่าตอบแทนปัจจุบัน: ระบบจ่ายเองจากร้าน งานไรเดอร์ และงานบริการในเขต นับเมื่ออนุมัติแล้ว ไม่รับประกันรายได้
            ->assertSee('ระบบจ่ายค่าตอบแทนให้ผู้จัดการเขตที่ดูแลอำเภอนั้นโดยอัตโนมัติ')->assertSee('งานที่ไรเดอร์ไปรับของในเขต')
            ->assertSee('งานบริการในเขตที่ลูกค้าจ่ายค่างานผ่านแพลตฟอร์ม')
            ->assertSee('เริ่มนับเมื่อบริษัทอนุมัติให้เป็นผู้จัดการเขตแล้ว')->assertSee('บริษัทไม่รับประกันรายได้')
            ->assertDontSee('กองทุนบริหารการตลาด')->assertDontSee('อัตราที่ CEO กำหนด');
        $this->actingAs($this->ceo)->get(route('user.zone-appointments.certificate', $a))
            ->assertOk()->assertSee('ใบประกาศแต่งตั้ง')->assertSee(self::COMPANY)->assertSee('<svg', false);
        $this->actingAs($this->member)->get(route('user.zone-appointments.letter', $a))->assertForbidden();

        // ลิงก์ออนไลน์: ไม่ต้องล็อกอิน · รหัสตัวพิมพ์เล็กก็เปิดได้ · รหัสผิดรูปแบบ = 404
        auth()->logout();
        // คนนอกอ่านหนังสือได้ จึงต้องไม่บอกชื่อก้อนหรืออัตราส่วนแบ่งของผู้จัดการเขต (เจ้าของสั่ง 2026-12-26)
        $public = $this->get($a->publicUrl())->assertOk()->assertSee('ตรวจสอบแล้ว')->assertSee('นายผู้จัดการ เขตทดสอบ')
            ->assertSee('ออกโดย Thaiprompt Platform · '.self::COMPANY)
            ->assertDontSee('ส่วนแบ่ง')->assertDontSee('ค่าเที่ยว')->assertDontSee('ค่าส่ง');
        // รหัสใบรับรองและ token ในแท็กเป็นตัวสุ่ม อาจมีตัวอักษร GP ติดกันพอดี จึงตรวจเฉพาะข้อความที่คนอ่าน
        $this->assertStringNotContainsString('GP', str_replace($a->verify_code, '', strip_tags($public->getContent())));
        $this->get(route('zone-certificate.show', ['code' => strtolower($a->verify_code)]))->assertOk();
        $this->get(route('zone-certificate.print', ['code' => $a->verify_code, 'type' => 'letter']))->assertOk();
        $this->get('/certificates/zone-manager/ABCD-EFGH-JKMN')->assertNotFound();
        $this->get('/certificates/zone-manager/not-a-code')->assertNotFound();
    }

    public function test_revoked_certificate_shows_revoked_status_publicly(): void
    {
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.signer'), ['signer_name' => 'ดร.ซีอีโอ ทดสอบ', 'signer_title' => 'CEO']);
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.store'), $this->issuePayload());
        $a = ZoneManagerAppointment::firstOrFail();

        $this->actingAs($this->member)->post(route('user.zone-appointments.revoke', $a), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->ceo)->post(route('user.zone-appointments.revoke', $a), ['reason' => 'ย้ายพื้นที่'])->assertRedirect();

        $a->refresh();
        $this->assertSame('revoked', $a->displayStatus());
        $this->assertSame('ย้ายพื้นที่', $a->revoke_reason);

        auth()->logout();
        $this->get($a->publicUrl())->assertOk()->assertSee('ถูกเพิกถอนแล้ว')->assertDontSee('ย้ายพื้นที่');
    }

    /**
     * PNG 2×2 จริง (สร้างด้วย GD)
     */
    private function tinyPng(): string
    {
        $im = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
