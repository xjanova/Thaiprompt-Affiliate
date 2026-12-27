<?php

namespace Tests\Feature\Admin;

use App\Models\Hotel;
use App\Models\HotelFacility;
use App\Models\HotelSpecialOffer;
use App\Models\OtpSetting;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ส่งฟอร์มจริงของหน้าหลังบ้านที่เคยบันทึกไม่ลง หรือบันทึกแล้วค่าอื่นหาย
 */
class AdminPageFormFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
    }

    private function role(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name], ['display_name' => $name]);
    }

    private function hotel(): Hotel
    {
        return Hotel::forceCreate(['name' => 'โรงแรมทดสอบ', 'slug' => 'test-hotel', 'address' => 'ที่อยู่', 'city' => 'กรุงเทพ']);
    }

    public function test_saving_only_the_app_name_keeps_turnstile_on(): void
    {
        Setting::set('turnstile_enabled', true, 'boolean', 'security');
        Setting::set('page_loader_enabled', true, 'boolean', 'appearance');
        $env = base_path('.env');
        $before = is_file($env) ? file_get_contents($env) : null;

        $this->actingAs($this->super)->putJson(route('admin.settings.update'), ['app_name' => 'ชื่อใหม่'])->assertOk();

        Cache::flush();
        $this->assertSame('ชื่อใหม่', Setting::get('app_name'));
        $this->assertTrue((bool) Setting::get('turnstile_enabled'));
        $this->assertTrue((bool) Setting::get('page_loader_enabled'));
        $this->assertSame($before, is_file($env) ? file_get_contents($env) : null);
    }

    public function test_user_create_and_edit_forms_save_the_role(): void
    {
        $user = $this->role('user');
        $admin = $this->role('admin');

        $created = $this->actingAs($this->super)->post(route('admin.users.store'), [
            'name' => 'สมาชิกใหม่', 'email' => 'new-member@mailbox-check.co', 'role_id' => $user->id,
            'password' => 'Str0ng!Pass99', 'password_confirmation' => 'Str0ng!Pass99',
        ])->assertSessionHasNoErrors();

        $member = User::where('email', 'new-member@mailbox-check.co')->firstOrFail();
        $created->assertRedirect(route('admin.users.show', $member));
        $this->assertSame([$user->id, 'user'], [(int) $member->role_id, $member->role]);

        $this->put(route('admin.users.update', $member), ['name' => 'ชื่อแก้แล้ว', 'email' => $member->email, 'role_id' => $admin->id])
            ->assertSessionHasNoErrors();
        $member->refresh();
        $this->assertSame(['ชื่อแก้แล้ว', $admin->id, 'admin'], [$member->name, (int) $member->role_id, $member->role]);
    }

    public function test_plain_admin_cannot_touch_super_admin_or_hand_out_admin_role(): void
    {
        $plain = User::factory()->create(['role' => 'admin']);
        $adminRole = $this->role('admin');
        $hash = $this->super->password;

        $this->actingAs($plain)->put(route('admin.users.update', $this->super), [
            'name' => 'ยึดบัญชี', 'email' => $this->super->email, 'password' => 'Str0ng!Pass99', 'password_confirmation' => 'Str0ng!Pass99',
        ])->assertForbidden();
        $this->assertSame($hash, $this->super->fresh()->password);

        $this->post(route('admin.users.store'), [
            'name' => 'แอดมินเถื่อน', 'email' => 'rogue@mailbox-check.co', 'role_id' => $adminRole->id,
            'password' => 'Str0ng!Pass99', 'password_confirmation' => 'Str0ng!Pass99',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'rogue@mailbox-check.co']);
    }

    public function test_permission_page_lists_every_permission(): void
    {
        $target = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($this->super)->get(route('admin.users.permissions', $target))->assertOk()->getContent();

        // สิทธิ์ที่ไม่แสดงจะหายไปเมื่อกดบันทึก
        foreach (User::availablePermissions() as $permission) {
            $this->assertStringContainsString($permission, $html);
        }
    }

    public function test_otp_form_keeps_secret_when_left_blank_and_never_prints_it(): void
    {
        $base = ['otp_length' => 6, 'otp_expiry_minutes' => 5, 'max_attempts' => 3, 'rate_limit_per_phone' => 5,
            'rate_limit_window' => 60, 'message_template' => 'รหัส {code}'];
        OtpSetting::query()->delete();
        OtpSetting::create($base + ['provider' => 'twilio', 'enabled' => true, 'twilio_sid' => 'SID', 'twilio_token' => 'keep-this-value', 'twilio_from' => '+660']);

        $this->actingAs($this->super)->get(route('admin.otp.settings'))->assertOk()->assertDontSee('keep-this-value', false);
        $this->put(route('admin.otp.settings.update'), $base + ['provider' => 'twilio', 'enabled' => 1, 'twilio_sid' => 'SID2', 'twilio_token' => '', 'twilio_from' => '+660'])
            ->assertSessionHasNoErrors();

        $saved = OtpSetting::first();
        $this->assertSame(['SID2', 'keep-this-value'], [$saved->twilio_sid, $saved->twilio_token]);
    }

    public function test_hotel_forms_save_what_the_pages_send(): void
    {
        $hotel = $this->hotel();
        $this->actingAs($this->super);

        $this->post(route('admin.hotels.special-offers.store'), [
            'hotel_id' => $hotel->id, 'name' => 'พักฟรี', 'code' => 'FREE1', 'discount_type' => 'free_night', 'discount_value' => '',
            'free_nights' => 1, 'valid_from' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'is_active' => 1,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('free_night', HotelSpecialOffer::where('code', 'FREE1')->firstOrFail()->discount_type);

        // แก้ชื่อสิ่งอำนวยความสะดวกต้องไม่ปิดใช้งานเอง
        $this->post(route('admin.hotels.facilities.store'), ['name' => 'สระว่ายน้ำ', 'category' => 'general'])->assertSessionMissing('error');
        $facility = HotelFacility::where('name', 'สระว่ายน้ำ')->firstOrFail();
        $this->put(route('admin.hotels.facilities.update', $facility->id), ['name' => 'สระใหญ่', 'category' => 'general']);
        $this->assertSame(['สระใหญ่', true], [$facility->fresh()->name, (bool) $facility->fresh()->is_active]);

        $this->post(route('admin.hotel-owners.store'), [
            'name' => 'เจ้าของโรงแรม', 'email' => 'owner@mailbox-check.co', 'password' => 'Str0ng!Pass99',
            'password_confirmation' => 'Str0ng!Pass99', 'managed_hotel_id' => $hotel->id,
        ])->assertSessionHasNoErrors();
        $owner = User::where('email', 'owner@mailbox-check.co')->firstOrFail();
        $this->assertTrue((bool) $owner->is_hotel_admin);
        $this->assertTrue(Hash::check('Str0ng!Pass99', $owner->password));
        $this->assertSame($owner->id, (int) $hotel->fresh()->owner_id);
    }
}
