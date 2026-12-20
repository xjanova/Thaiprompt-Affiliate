<?php

namespace Tests\Feature;

use App\Models\LineOaSetting;
use App\Models\LineRegistrationSession;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 🔗 (2026-12-16) ลิงก์ชวนเพื่อน /line/registration ต้องสมัครได้จนจบ และผู้แนะนำต้องไม่ผิดคน
 *
 * ปัญหาเดิม:
 * 1. หน้า /line/registration ให้แค่เพิ่มเพื่อน LINE OA แล้วรอ แต่ไม่มีโค้ดไหนสร้างบัญชีให้ → ค้าง ผู้แนะนำหาย
 * 2. follow event ของ LINE OA ผูกคนที่กดเพิ่มเพื่อนกับ session pending ล่าสุด "ของใครก็ได้"
 * 3. หน้า /register ตอนบังคับสมัครผ่าน LINE แสดงแต่ปุ่ม LINE แม้เพิ่งล็อกอิน LINE มาแล้ว → วนไม่จบ
 */
class LineRegistrationInviteFlowTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL_SECRET = 'webhook-test-secret';

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();

        // กันไม่ให้เรียก LINE จริง
        Http::fake(['*' => Http::response([], 200)]);

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => self::CHANNEL_SECRET,
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'welcome_message' => 'ยินดีต้อนรับ',
            // ปิดการส่งข้อความ — เทสต์นี้ไม่ต้องการ push (โควต้าจริงมีจำกัด)
            'enable_line_messaging' => false,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    /** สร้างสมาชิก MLM ที่ active พร้อม user */
    private function makeMember(string $code, string $name, array $userAttrs = []): MlmMember
    {
        $user = User::factory()->create(array_merge(['name' => $name], $userAttrs));

        return MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $this->plan->id, 'member_code' => $code,
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
        ]);
    }

    /** ส่ง follow event เข้า webhook พร้อมลายเซ็นที่ถูกต้อง */
    private function sendFollowEvent(string $lineUserId): TestResponse
    {
        $body = json_encode([
            'destination' => 'Uxxxxxxxx',
            'events' => [[
                'type' => 'follow',
                'timestamp' => now()->getTimestampMs(),
                'source' => ['type' => 'user', 'userId' => $lineUserId],
                'replyToken' => 'reply-token-test',
            ]],
        ]);
        $signature = base64_encode(hash_hmac('sha256', $body, self::CHANNEL_SECRET, true));

        return $this->call('POST', '/api/webhook/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_follow_event_does_not_attach_to_someone_elses_pending_session(): void
    {
        $this->makeMember('ADMIN-0001', 'ผู้ดูแลระบบ', ['email' => 'superadmin@thaiprompt.com']);
        $this->makeMember('MLMSPON0001', 'ผู้แนะนำ ก');

        // ผู้สมัคร A เปิดหน้าชวนเพื่อนค้างไว้
        $this->get('/line/registration?ref=MLMSPON0001')->assertOk();
        $session = LineRegistrationSession::latest('id')->first();
        $this->assertSame(LineRegistrationSession::STATUS_PENDING, $session->status);

        // คนอื่น (B) กดเพิ่มเพื่อน OA จากที่อื่น
        $this->sendFollowEvent('U-stranger-b')->assertOk();

        // session ของ A ต้องไม่ถูกผูกกับ B
        $session->refresh();
        $this->assertNull($session->line_user_id);
        $this->assertSame(LineRegistrationSession::STATUS_PENDING, $session->status);
    }

    public function test_registration_page_links_to_line_login_with_sponsor_code(): void
    {
        $this->makeMember('ADMIN-0001', 'ผู้ดูแลระบบ', ['email' => 'superadmin@thaiprompt.com']);
        $this->makeMember('MLMSPON0001', 'ผู้แนะนำ ก');

        $response = $this->get('/line/registration?ref=MLMSPON0001');

        $response->assertOk();
        $response->assertSee('สมัครด้วย LINE');
        $response->assertSee(route('line.login', ['ref' => 'MLMSPON0001']), false);
        // (2026-12-20) เลขขั้นตอนต้องตรงกัน: มีปุ่มสมัครด้วย LINE = ปุ่มคือขั้นที่ 1, QR เป็นทางสำรองของขั้นที่ 2
        $response->assertSee('อีกทาง (ขั้นที่ 2): สแกนเพิ่มเพื่อน LINE OA');
        $response->assertDontSee('ขั้นตอนที่ 1: เพิ่มเพื่อน LINE OA');
    }

    public function test_unknown_ref_links_to_line_login_without_ref(): void
    {
        $this->makeMember('ADMIN-0001', 'ผู้ดูแลระบบ', ['email' => 'superadmin@thaiprompt.com']);

        $response = $this->get('/line/registration?ref=NOPE-9999');

        $response->assertOk();
        // รหัสผิดต้องไม่ถูกส่งต่อ (หน้า /register จะปฏิเสธรหัสที่ไม่มีอยู่จริง)
        $response->assertDontSee(route('line.login', ['ref' => 'NOPE-9999']), false);
        $response->assertSee('href="'.route('line.login').'"', false);
    }

    public function test_register_page_shows_form_after_line_login_when_line_is_required(): void
    {
        LineOaSetting::query()->update(['require_line_registration' => true]);
        Cache::forget('line_oa_settings');

        // ยังไม่ได้ล็อกอิน LINE → เห็นแค่ปุ่ม LINE ไม่เห็นฟอร์ม
        $this->get('/register?ref=MLMSPON0001')
            ->assertOk()
            ->assertDontSee('id="registerForm"', false);

        // ล็อกอิน LINE มาแล้ว (มี line_temp_profile) → ต้องเห็นฟอร์มสมัคร ไม่วนกลับไปหน้า LINE
        $this->withSession(['line_temp_profile' => [
            'line_user_id' => 'U-new-member',
            'line_display_name' => 'สมาชิกใหม่',
            'line_picture_url' => null,
            'line_access_token' => 'token',
        ]])->get('/register?ref=MLMSPON0001')
            ->assertOk()
            ->assertSee('id="registerForm"', false);
    }
}
