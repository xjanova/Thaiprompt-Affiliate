<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 📱 (2026-12-18) เว็บติดตั้งเป็นแอปได้ครบ + เครื่องที่ล็อกอินแล้วไม่เห็นหน้าสมัคร
 *
 * - แอปสมาชิก /manifest.json (start_url เดิม ห้ามเปลี่ยน) + แอปหลังบ้าน /manifest-admin.json
 * - ไอคอน maskable สำหรับ Android
 * - หน้าแรก / เข้าสู่ระบบ / สมัคร / หลังบ้าน ผูก manifest + แถบชวนติดตั้ง
 * - ล็อกอินอยู่แล้ว → หน้าสมัคร / ลิงก์ชวน / หน้าเข้าสู่ระบบ พาไปแดชบอร์ด (เจ้าของสั่ง)
 * - service worker ไม่เก็บหน้าหลังบ้าน/หน้าล็อกอินลงเครื่อง
 */
class PwaInstallAndGuestPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);

        // มี super admin = ติดตั้งระบบเสร็จแล้ว (ไม่งั้นหน้าแรกเด้งไป /setup)
        $this->superAdmin = $this->admin();
    }

    private User $superAdmin;

    /** UA จริงของเบราว์เซอร์ในแอป LINE บน Android (จาก log prod 2026-12-18) */
    private const LINE_UA = 'Mozilla/5.0 (Linux; Android 13; RMX2103 Build/TP1A.220905.001; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.6778.135 Mobile Safari/537.36 Line/14.21.0/IAB';

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'แอดมินทดสอบ']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    public function test_member_manifest_keeps_its_identity_and_adds_maskable_icons(): void
    {
        $json = $this->get('/manifest.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->json();

        // เครื่องที่ติดตั้งไปแล้วใช้ start_url เป็นตัวระบุแอป — เปลี่ยนแล้วจะกลายเป็นอีกแอป
        $this->assertSame('/user/dashboard?standalone=true', $json['start_url']);
        $this->assertSame('/', $json['scope']);

        $maskable = array_values(array_filter($json['icons'], fn ($i) => $i['purpose'] === 'maskable'));
        $this->assertCount(2, $maskable);
        foreach ($maskable as $icon) {
            $this->assertFileExists(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        }
    }

    public function test_admin_manifest_is_a_separate_app_scoped_to_admin(): void
    {
        $json = $this->get('/manifest-admin.json')->assertOk()->json();

        $this->assertSame('/admin', $json['id']);
        $this->assertSame('/admin', $json['scope']);
        $this->assertStringStartsWith('/admin', $json['start_url']);
        $this->assertContains('maskable', array_column($json['icons'], 'purpose'));
    }

    public function test_public_and_auth_pages_link_the_member_app_and_show_the_installer(): void
    {
        foreach (['/', route('login'), route('register'), route('line.registration.register')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('rel="manifest" href="'.route('manifest.json').'"', false)
                ->assertSee('id="tp-pwa-install"', false)
                ->assertSee('/service-worker.js', false);
        }

        // หน้าสำหรับคนยังไม่ล็อกอินมีตัวกันปุ่มย้อนกลับ
        $this->get(route('register'))->assertSee('e.persisted', false);
    }

    public function test_admin_pages_link_the_admin_app(): void
    {
        $this->actingAs($this->superAdmin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('rel="manifest" href="'.route('manifest.admin').'"', false)
            ->assertSee('ติดตั้งแอปหลังบ้าน');
    }

    public function test_logged_in_user_never_sees_signup_or_login_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('register'))->assertRedirect(route('user.dashboard'));
        $this->actingAs($user)->get(route('login'))->assertRedirect(route('user.dashboard'));
        // ลิงก์ชวนเพื่อน — เดิมเปิดได้แม้ล็อกอินอยู่
        $this->actingAs($user)->get(route('line.registration.register', ['ref' => 'MLMANY0001']))
            ->assertRedirect(route('user.dashboard'));
    }

    public function test_logged_in_admin_goes_to_the_admin_dashboard(): void
    {
        $this->actingAs($this->superAdmin)->get(route('line.registration.register'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_line_in_app_browser_is_sent_to_the_phone_browser_with_the_invite_code(): void
    {
        $line = ['User-Agent' => self::LINE_UA];

        $this->get(route('line.registration.register', ['ref' => 'MLMCC6E2673']), $line)
            ->assertRedirect(route('line.registration.register', ['ref' => 'MLMCC6E2673', 'openExternalBrowser' => 1]));

        foreach (['login', 'register', 'line.login'] as $name) {
            $this->get(route($name), $line)->assertRedirect(route($name, ['openExternalBrowser' => 1]));
        }

        // มีพารามิเตอร์แล้ว (LINE รุ่นเก่าที่ไม่รู้จัก) → ไม่วนซ้ำ แสดงหน้าได้
        $this->get(route('login', ['openExternalBrowser' => 1]), $line)->assertOk();
    }

    public function test_external_browser_bounce_leaves_other_cases_alone(): void
    {
        $line = ['User-Agent' => self::LINE_UA];

        // Chrome ปกติ — ไม่เด้ง
        $this->get(route('login'), ['User-Agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/131.0 Mobile Safari/537.36'])->assertOk();
        // ส่งฟอร์มจาก LINE — ห้ามเด้ง (ข้อมูลหาย) · ได้ผลตามปกติของฟอร์ม (validation error) ไม่ใช่ redirect ไป openExternalBrowser
        $res = $this->post(route('login'), ['email' => '', 'password' => ''], $line);
        $this->assertStringNotContainsString('openExternalBrowser', (string) $res->headers->get('Location'));
        // หน้าที่ตั้งใจให้เปิดใน LINE (หน้าแรก) — ไม่เด้ง
        $this->get('/', $line)->assertOk();
    }

    public function test_service_worker_does_not_cache_private_pages(): void
    {
        $sw = file_get_contents(public_path('service-worker.js'));

        $this->assertStringContainsString("const CACHE_VERSION = 'v6'", $sw, 'ต้องเปลี่ยนเวอร์ชันเพื่อล้างหน้าที่เคยถูก cache');
        $this->assertMatchesRegularExpression("#PRIVATE_PAGE_PREFIXES = \\[[^\\]]*'/user/marketing/library'#", $sw, 'เอกสารเฉพาะกลุ่มต้องไม่ค้างในเครื่อง');
        $this->assertStringContainsString("includes('no-store')", $sw);
        $this->assertMatchesRegularExpression("#PRIVATE_PAGE_PREFIXES = \\[[^\\]]*'/admin'[^\\]]*'/login'[^\\]]*'/register'#", $sw);
        $this->assertStringContainsString('response.ok && !isPrivate', $sw);
    }
}
