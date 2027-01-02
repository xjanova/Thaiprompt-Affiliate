<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\LineLoginController;
use App\Models\LineOaSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ✨ สมัครด้วย LINE กดครั้งเดียวเข้าระบบเลย (2026-12-18)
 *
 * เคสจริงบน prod: ล็อกอิน LINE ครั้งแรกถูกพาไปฟอร์มสมัคร (ชื่อ/อีเมล/รหัสผ่าน) — คนกรอกไม่จบ
 * แล้วล็อกอิน LINE รอบถัดไปก็วนกลับมาฟอร์มเดิม (ปวีณ์ชญาวน 3 รอบ, Bunsong ยังไม่ได้สมัคร)
 * เจ้าของสั่ง: ล็อกอิน LINE = สมัครเสร็จ เข้าระบบได้เลย ไม่ต้องกรอกอะไร — อีเมลจริง + KYC ไปบังคับตอนถอนเงิน
 */
class LineOneTapSignupTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_ID = 'U1111111111111111111111111111aaaa';

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => 'secret',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'enable_line_messaging' => false,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        Http::fake([
            'api.line.me/oauth2/v2.1/token' => Http::response(['access_token' => 'line-access-token', 'expires_in' => 2592000]),
            'api.line.me/v2/profile' => Http::response([
                'userId' => self::LINE_ID,
                'displayName' => 'สมชาย ไลน์',
                'pictureUrl' => 'https://profile.line-scdn.net/somchai',
            ]),
            '*' => Http::response([], 200),
        ]);
    }

    private function makeMember(string $code): MlmMember
    {
        $user = User::factory()->create();

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'unilevel_level' => 1,
            'unilevel_path' => '',
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    /** กดปุ่ม LINE (ไปหน้า LINE) แล้ว LINE ส่งกลับมาที่ callback */
    private function loginWithLine(string $query = ''): TestResponse
    {
        $this->get('/auth/line'.$query)->assertRedirect();

        return $this->get('/auth/line/callback?'.http_build_query([
            'code' => 'line-code',
            'state' => session('line_login_state'),
        ]));
    }

    public function test_first_line_login_creates_the_account_and_signs_in_without_a_form(): void
    {
        $sponsor = $this->makeMember('MLMSPON1001');

        $this->loginWithLine('?ref=MLMSPON1001')->assertRedirect(route('user.home'));

        $user = User::where('line_user_id', self::LINE_ID)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('สมชาย ไลน์', $user->name, 'ชื่อ = ชื่อ LINE');
        $this->assertSame(LineLoginController::signupEmail(self::LINE_ID), $user->email);
        $this->assertFalse(AccountEmail::isDeliverable($user->email), 'อีเมลแทนชั่วคราว — ต้องเพิ่มอีเมลจริงก่อนถอนเงิน');
        $this->assertSame('user', $user->fresh()->role);
        $this->assertSame('https://profile.line-scdn.net/somchai', $user->line_picture_url);

        $member = MlmMember::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($sponsor->id, (int) $member->original_sponsor_id, 'ต่อสายใต้ผู้ชวนจากลิงก์เชิญ');
        $this->assertSame($sponsor->user_id, (int) $user->fresh()->sponsor_id);

        $this->assertDatabaseHas('line_login_logs', ['line_user_id' => self::LINE_ID, 'action' => 'register', 'user_id' => $user->id]);
        $this->assertDatabaseMissing('line_login_logs', ['line_user_id' => self::LINE_ID, 'action' => 'register_required']);
        $this->assertNull(session('line_temp_profile'), 'ไม่ส่งไปฟอร์มสมัครอีกแล้ว');
    }

    public function test_next_line_login_goes_straight_in_with_the_same_account(): void
    {
        $this->loginWithLine()->assertRedirect(route('user.home'))
            ->assertCookie(Auth::guard('web')->getRecallerName());
        $userId = User::where('line_user_id', self::LINE_ID)->value('id');

        Auth::logout();
        $this->flushSession();

        $this->loginWithLine()->assertRedirect(route('user.home'))
            ->assertCookie(Auth::guard('web')->getRecallerName());

        $this->assertAuthenticatedAs(User::findOrFail($userId));
        $this->assertSame(1, User::where('line_user_id', self::LINE_ID)->count(), 'ไม่สร้างบัญชีซ้ำ');
        $this->assertSame(1, MlmMember::where('user_id', $userId)->count());
        $this->assertDatabaseHas('line_login_logs', ['line_user_id' => self::LINE_ID, 'action' => 'login', 'user_id' => $userId]);
    }

    public function test_unknown_referral_code_still_signs_up_under_the_default_sponsor(): void
    {
        $this->makeMember('MLMROOT0001');

        $this->loginWithLine('?ref=NOSUCHCODE')->assertRedirect(route('user.home'));

        $user = User::where('line_user_id', self::LINE_ID)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(MlmMember::where('user_id', $user->id)->first(), 'รหัสผิดไม่ทำให้สมัครไม่ได้');
    }

    public function test_safe_redirect_target_is_kept_after_signup(): void
    {
        $this->loginWithLine('?redirect='.urlencode('/user/wallet'))->assertRedirect('/user/wallet');

        Auth::logout();
        $this->flushSession();

        // ปลายทางนอกเว็บ → ไม่ตาม (กัน open redirect) กลับหน้า home แทน
        $this->loginWithLine('?redirect='.urlencode('https://evil.example/steal'))->assertRedirect(route('user.home'));
    }

    public function test_cancel_on_line_creates_nothing(): void
    {
        $this->get('/auth/line')->assertRedirect();

        $this->get('/auth/line/callback?'.http_build_query([
            'error' => 'access_denied',
            'state' => session('line_login_state'),
        ]))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(0, User::where('line_user_id', self::LINE_ID)->count());
    }
}
