<?php

namespace Tests\Feature\Admin;

use App\Models\EmailProvider;
use App\Models\FacebookOAuthSetting;
use App\Models\GoogleOAuthSetting;
use App\Models\Hotel;
use App\Models\LineOaSetting;
use App\Models\OtpSetting;
use App\Models\TwoFactorSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Policies\SystemSecurityPolicy;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 🔒 สิทธิ์หน้าตั้งค่าระบบ: แอดมินธรรมดาเทียบกับ super admin (SystemSecurityPolicy)
 *    log ระบบ · LINE/Facebook/Google Login · 2FA · OTP · ผู้ให้บริการอีเมล · ลบเจ้าของโรงแรม
 */
class AdminLoginSecuritySettingsTest extends TestCase
{
    use BuildsAdminAppWorld, RefreshDatabase;

    private const LOG_LINE = 'FortuneChart LOG-MARKER-7f31';

    private User $plain;

    private User $super;

    private ?string $storageDir = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->plain = $this->makeAdmin();
        $this->super = $this->makeSuperAdmin();
    }

    protected function tearDown(): void
    {
        if ($this->storageDir) {
            File::deleteDirectory($this->storageDir);
        }

        parent::tearDown();
    }

    /** ย้าย storage ไปโฟลเดอร์ชั่วคราว ไม่ให้เทสต์แตะ log จริงของเครื่อง */
    private function fakeSystemLog(): void
    {
        $this->storageDir = sys_get_temp_dir().'/tp-log-'.uniqid();
        File::ensureDirectoryExists($this->storageDir.'/logs');
        File::put($this->storageDir.'/logs/laravel.log', "first line\n".self::LOG_LINE."\n");
        $this->app->useStoragePath($this->storageDir);
    }

    private function lineSettings(): LineOaSetting
    {
        return LineOaSetting::create([
            'login_channel_id' => '1000000001',
            'channel_secret' => 'LINE-SECRET-OLD',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'mobile_login_channel_id' => '1000000002',
            'channel_access_token' => 'LINE-TOKEN-OLD',
            'welcome_message' => 'เดิม',
            'is_active' => true,
        ]);
    }

    private function emailProvider(array $attrs = []): EmailProvider
    {
        return EmailProvider::create(array_merge([
            'name' => 'smtp-main', 'display_name' => 'SMTP หลัก', 'type' => 'smtp',
            'configuration' => ['host' => 'smtp.example.test', 'password' => 'SMTP-PASS'],
            'is_active' => true, 'is_default' => false, 'priority' => 1,
        ], $attrs));
    }

    /** @return array<string, mixed> */
    private function twoFactorForm(array $over = []): array
    {
        return array_merge([
            'enabled' => 1, 'default_method' => 'sms', 'grace_period_minutes' => 15, 'remember_device_days' => 30,
        ], $over);
    }

    /** @return array<string, mixed> */
    private function otpForm(): array
    {
        return [
            'provider' => 'custom', 'enabled' => 1, 'custom_api_url' => 'https://sms.example.test/send',
            'otp_length' => 6, 'otp_expiry_minutes' => 5, 'max_attempts' => 3,
            'rate_limit_per_phone' => 3, 'rate_limit_window' => 60, 'message_template' => 'code {code}',
        ];
    }

    public function test_only_super_admin_reads_the_system_log(): void
    {
        $this->fakeSystemLog();
        $url = route('admin.fortune.debug-tools.logs');

        $this->actingAs($this->plain)->getJson($url)->assertForbidden()
            ->assertJsonPath('message', SystemSecurityPolicy::SYSTEM_LOG_DENIED_MESSAGE)
            ->assertDontSee('LOG-MARKER-7f31');

        $this->actingAs($this->super)->getJson($url)->assertOk()->assertSee('LOG-MARKER-7f31');
    }

    public function test_debug_tools_page_stays_open_but_hides_the_log_from_plain_admin(): void
    {
        $url = route('admin.fortune.debug-tools.index');

        $this->actingAs($this->plain)->get($url)->assertOk()
            ->assertSee(SystemSecurityPolicy::SYSTEM_LOG_DENIED_MESSAGE)
            ->assertSee('canViewLog: false', false)
            ->assertDontSee('Tail laravel.log</', false)
            ->assertSee('สลับแพ็กเกจบิล');
        $this->getJson(route('admin.fortune.debug-tools.bill-info', ['bill' => 'FTU-NONE']))->assertOk();

        $this->actingAs($this->super)->get($url)->assertOk()
            ->assertDontSee(SystemSecurityPolicy::SYSTEM_LOG_DENIED_MESSAGE)
            ->assertSee('canViewLog: true', false);
    }

    public function test_other_log_readers_follow_the_same_rule(): void
    {
        // หน้าทดสอบผังดวงแนบบรรทัด log เมื่อวาดภาพไม่สำเร็จ — แอดมินธรรมดาต้องไม่ได้เนื้อ log ไม่ว่าผลวาดเป็นอย่างไร
        $this->fakeSystemLog();
        $this->actingAs($this->plain)->getJson(route('admin.fortune.astrology.test-png-chart'))
            ->assertOk()->assertJsonMissingPath('recent_chart_logs')->assertDontSee('LOG-MARKER-7f31');

        // debug-engagement ลงทะเบียนเฉพาะตอน app.debug
        $route = app('router')->getRoutes()->getByName('admin.fortune.settings.debug-engagement');
        if ($route) {
            $this->assertContains('can:view-system-log', $route->gatherMiddleware());
        }
    }

    public function test_line_connection_values_need_super_admin(): void
    {
        $settings = $this->lineSettings();
        $before = $settings->fresh()->getAttributes();
        $this->actingAs($this->plain);

        foreach ([
            'login_channel_id' => '9999999999',
            'channel_secret' => 'NEW-VALUE',
            'clear_channel_secret' => 1,
            'redirect_uri' => 'https://other.test/callback',
            'mobile_login_channel_id' => '9999999999',
            'mobile_login_channel_secret' => 'NEW-VALUE',
            'clear_mobile_login_channel_secret' => 1,
            'messaging_channel_id' => '9999999999',
            'channel_access_token' => 'NEW-VALUE',
            'clear_channel_access_token' => 1,
        ] as $field => $value) {
            $this->assertSame(403, $this->put(route('admin.line-oa.update'), [$field => $value])->status(), $field);
            $this->assertSame($before, $settings->fresh()->getAttributes(), $field);
        }
    }

    public function test_plain_admin_still_edits_line_messages_without_losing_the_connection(): void
    {
        $settings = $this->lineSettings();

        $this->actingAs($this->plain)->put(route('admin.line-oa.update'), [
            'is_active' => 1, 'enable_line_messaging' => 1, 'require_line_registration' => 0,
            'welcome_message' => 'สวัสดีค่ะ',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.line-oa.index'));

        $fresh = $settings->fresh();
        $this->assertSame('สวัสดีค่ะ', $fresh->welcome_message);
        $this->assertSame(
            ['1000000001', 'LINE-SECRET-OLD', 'https://example.test/auth/line/callback', '1000000002', 'LINE-TOKEN-OLD'],
            [$fresh->login_channel_id, $fresh->channel_secret, $fresh->redirect_uri, $fresh->mobile_login_channel_id, $fresh->channel_access_token]
        );
    }

    public function test_super_admin_changes_line_connection_values(): void
    {
        $settings = $this->lineSettings();

        $this->actingAs($this->super)->put(route('admin.line-oa.update'), [
            'login_channel_id' => '2000000001', 'redirect_uri' => 'https://example.test/auth/line/callback',
            'channel_access_token' => 'LINE-TOKEN-NEW', 'is_active' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.line-oa.index'));

        $this->assertSame('2000000001', $settings->fresh()->login_channel_id);
        $this->assertSame('LINE-TOKEN-NEW', $settings->fresh()->channel_access_token);
    }

    public function test_line_page_locks_connection_fields_for_plain_admin(): void
    {
        $this->lineSettings();
        $url = route('admin.line-oa.index');

        $page = $this->actingAs($this->plain)->get($url)->assertOk()
            ->assertSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE)
            ->assertDontSee('name="channel_secret"', false)
            ->assertDontSee('name="mobile_login_channel_secret"', false)
            ->assertDontSee('name="channel_access_token"', false)
            ->assertSee('name="welcome_message"', false)
            ->getContent();

        // ช่องที่ยังโชว์ต้องถูกปิด ไม่งั้นฟอร์มส่งค่าไปแล้วแอดมินธรรมดาบันทึกข้อความต้อนรับไม่ได้ (403)
        foreach (['login_channel_id', 'redirect_uri', 'mobile_login_channel_id', 'messaging_channel_id'] as $field) {
            $this->assertMatchesRegularExpression('/<input[^>]*name="'.$field.'"[^>]*\sdisabled/', $page, $field);
        }

        $page = $this->actingAs($this->super)->get($url)->assertOk()
            ->assertDontSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE)
            ->assertSee('name="channel_secret"', false)
            ->getContent();
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="redirect_uri"[^>]*\sdisabled/', $page);
    }

    public function test_facebook_and_google_login_are_saved_by_super_admin_only(): void
    {
        $facebook = ['app_id' => '111', 'app_secret' => 'FB-SECRET', 'redirect_uri' => 'https://example.test/cb', 'is_enabled' => 1];
        $google = ['client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'G-SECRET', 'is_active' => 1];

        $this->actingAs($this->plain);
        $this->put(route('admin.auth.facebook-oauth.update'), $facebook)->assertForbidden();
        $this->put(route('admin.auth.google-oauth.update'), $google)->assertForbidden();
        $this->assertSame(0, FacebookOAuthSetting::count());
        $this->assertSame(0, GoogleOAuthSetting::count());

        $this->actingAs($this->super);
        $this->put(route('admin.auth.facebook-oauth.update'), $facebook)->assertSessionHasNoErrors()->assertRedirect(route('admin.auth.facebook-oauth.index'));
        $this->put(route('admin.auth.google-oauth.update'), $google)->assertSessionHasNoErrors()->assertRedirect(route('admin.auth.google-oauth.index'));
        $this->assertSame('111', FacebookOAuthSetting::first()->app_id);
        $this->assertSame('abc.apps.googleusercontent.com', GoogleOAuthSetting::first()->client_id);
    }

    public function test_two_factor_and_otp_rules_are_saved_by_super_admin_only(): void
    {
        $this->actingAs($this->plain);
        // เปิดหน้าดูได้ (สร้างค่าเริ่มต้นให้แถวแรกตามเดิม)
        $this->get(route('admin.two-factor.settings'))->assertOk();
        $this->get(route('admin.otp.settings'))->assertOk();

        $this->post(route('admin.two-factor.settings.update'), $this->twoFactorForm(['withdrawal_threshold' => 999999]))
            ->assertForbidden()->assertSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE);
        $this->put(route('admin.otp.settings.update'), $this->otpForm())->assertForbidden();
        $this->assertNull(TwoFactorSetting::first()->withdrawal_threshold);
        $this->assertSame('twilio', OtpSetting::first()->provider);

        $this->actingAs($this->super);
        $this->post(route('admin.two-factor.settings.update'), $this->twoFactorForm(['withdrawal_threshold' => 500]))->assertSessionHasNoErrors();
        $this->put(route('admin.otp.settings.update'), $this->otpForm())->assertSessionHasNoErrors();
        $this->assertTrue(TwoFactorSetting::first()->enabled);
        $this->assertEquals(500, TwoFactorSetting::first()->withdrawal_threshold);
        $this->assertSame('https://sms.example.test/send', OtpSetting::first()->custom_api_url);
    }

    public function test_setting_pages_open_for_plain_admin_without_a_save_button(): void
    {
        foreach (['admin.two-factor.settings', 'admin.otp.settings', 'admin.auth.facebook-oauth.index', 'admin.auth.google-oauth.index'] as $name) {
            $page = $this->actingAs($this->plain)->get(route($name))->assertOk()
                ->assertSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE)
                ->assertDontSee('บันทึกการตั้งค่า</button>', false)
                ->getContent();
            $this->assertMatchesRegularExpression('/<fieldset[^>]*\sdisabled/', $page, $name);

            $page = $this->actingAs($this->super)->get(route($name))->assertOk()
                ->assertDontSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE)
                ->assertSee('บันทึกการตั้งค่า</button>', false)
                ->getContent();
            $this->assertDoesNotMatchRegularExpression('/<fieldset[^>]*\sdisabled/', $page, $name);
        }
    }

    public function test_email_providers_are_managed_by_super_admin_only(): void
    {
        $provider = $this->emailProvider();
        $before = $provider->fresh()->getAttributes();
        $form = ['display_name' => 'ชื่อใหม่', 'priority' => 1, 'is_active' => 1, 'configuration' => ['host' => 'smtp.new.test', 'password' => '']];
        $new = ['name' => 'smtp-2', 'display_name' => 'ใหม่', 'type' => 'smtp', 'priority' => 1, 'configuration' => ['host' => 'smtp.new.test']];

        $this->actingAs($this->plain);
        $this->get(route('admin.email.providers.create'))->assertForbidden();
        $this->get(route('admin.email.providers.edit', $provider))->assertForbidden();
        $this->post(route('admin.email.providers.store'), $new)->assertForbidden();
        $this->put(route('admin.email.providers.update', $provider), $form)->assertForbidden();
        $this->post(route('admin.email.providers.set-default', $provider))->assertForbidden();
        $this->delete(route('admin.email.providers.destroy', $provider))->assertForbidden();
        $this->assertSame($before, $provider->fresh()->getAttributes());
        $this->assertSame(1, EmailProvider::count());

        $editUrl = route('admin.email.providers.edit', $provider);
        $this->get(route('admin.email.providers'))->assertOk()->assertSee(SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE)
            ->assertDontSee($editUrl, false)
            ->assertDontSee(route('admin.email.providers.create'), false)
            ->assertDontSee(route('admin.email.providers.set-default', $provider), false);
        $this->get(route('admin.email.index'))->assertOk()->assertDontSee($editUrl, false);

        $this->actingAs($this->super);
        $this->get(route('admin.email.providers'))->assertOk()->assertSee($editUrl, false);
        $this->get(route('admin.email.index'))->assertOk()->assertSee($editUrl, false);
        $this->get($editUrl)->assertOk();
        $this->put(route('admin.email.providers.update', $provider), $form)->assertRedirect(route('admin.email.providers'));
        $this->assertSame('ชื่อใหม่', $provider->fresh()->display_name);
        $this->delete(route('admin.email.providers.destroy', $provider))->assertRedirect(route('admin.email.providers'));
        $this->assertSame(0, EmailProvider::count());
    }

    private function hotelOwner(array $attrs = []): User
    {
        $owner = $this->makeMember(['name' => 'เจ้าของโรงแรม', 'phone' => '0812345678']);
        $owner->forceFill(array_merge(['is_hotel_admin' => true], $attrs))->save();

        return $owner->fresh();
    }

    public function test_deleting_a_hotel_owner_uses_the_account_deletion_service(): void
    {
        foreach ([$this->plain, $this->super] as $admin) {
            $owner = $this->hotelOwner();
            $owner->createToken('app');

            $this->actingAs($admin)->delete(route('admin.hotel-owners.destroy', $owner->id))
                ->assertRedirect(route('admin.hotel-owners.index'))->assertSessionHas('success');

            $row = User::withTrashed()->find($owner->id);
            $this->assertNotNull($row->deleted_at);
            $this->assertSame(AccountDeletionService::ANONYMIZED_NAME, $row->name);
            $this->assertNull($row->phone);
            $this->assertNotNull($row->pdpa_deletion_ref);
            $this->assertSame(0, $row->tokens()->count());
        }
    }

    public function test_hotel_owner_with_money_or_a_hotel_is_not_deleted(): void
    {
        $rich = $this->hotelOwner();
        Wallet::factory()->create(['user_id' => $rich->id, 'balance' => 150.50]);
        $hotel = Hotel::create(['name' => 'โรงแรมทดสอบ', 'slug' => 'hotel-test', 'address' => '-', 'city' => 'กรุงเทพ', 'country' => 'TH']);
        $managing = $this->hotelOwner(['managed_hotel_id' => $hotel->id]);

        $this->actingAs($this->super)->delete(route('admin.hotel-owners.destroy', $rich->id))->assertSessionHas('error');
        $this->assertStringContainsString('150.50', session('error'));
        $this->delete(route('admin.hotel-owners.destroy', $managing->id))->assertSessionHas('error');

        $this->assertNotSoftDeleted('users', ['id' => $rich->id, 'name' => 'เจ้าของโรงแรม']);
        $this->assertNotSoftDeleted('users', ['id' => $managing->id, 'name' => 'เจ้าของโรงแรม']);
    }

    public function test_plain_admin_cannot_delete_a_staff_hotel_owner(): void
    {
        $staff = $this->hotelOwner(['role' => 'admin']);

        $this->actingAs($this->plain)->delete(route('admin.hotel-owners.destroy', $staff->id))->assertForbidden();
        $this->assertNotSoftDeleted('users', ['id' => $staff->id]);
    }
}
