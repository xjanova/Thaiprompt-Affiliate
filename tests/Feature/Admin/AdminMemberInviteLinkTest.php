<?php

namespace Tests\Feature\Admin;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\ReferralShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ลิงก์ชวนของสมาชิกในหน้ารายละเอียดสมาชิกของแอดมิน (เจ้าของสั่ง 2026-12-18)
 * แอดมินคัดลอกลิงก์ / ข้อความชวน / รหัส · ส่งทาง LINE · บันทึก QR แทนสมาชิกได้
 */
class AdminMemberInviteLinkTest extends TestCase
{
    use RefreshDatabase;

    protected ?MlmPlan $plan = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['email' => 'admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    protected function member(array $attrs = []): MlmMember
    {
        $this->plan ??= MlmPlan::create([
            'name' => 'Test Plan',
            'name_th' => 'แผนทดสอบ',
            'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel',
            'is_active' => true,
            'is_default' => true,
        ]);
        $user = User::factory()->create(['email' => 'm-'.Str::random(8).'@test.local', 'name' => 'สมาชิกทดสอบ']);

        return MlmMember::create(array_merge([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => 'MLM'.Str::upper(Str::random(8)),
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now(),
        ], $attrs));
    }

    public function test_admin_sees_the_members_invite_link_with_copy_line_and_qr(): void
    {
        $member = $this->member();
        $url = route('line.registration.register', ['ref' => $member->member_code]);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.show', $member))
            ->assertOk()
            ->assertSee('ลิงก์ชวนของสมาชิกคนนี้')
            ->assertSee('value="'.e($url).'"', false)
            ->assertSee('คัดลอกลิงก์')
            ->assertSee('คัดลอกข้อความชวน')
            ->assertSee('บันทึกรูป QR')
            ->assertSee('https://line.me/R/msg/text/?'.rawurlencode("มาร่วมเป็นส่วนหนึ่งกับเรา!\n".$url), false)
            ->getContent();

        // QR วาดในเซิร์ฟเวอร์ ฝังเป็น SVG ในหน้า — ไม่เรียกเว็บภายนอกวาดให้
        $this->assertMatchesRegularExpression('#<div class="mld-invite__qr"[^>]*><svg#', $html);
        $this->assertStringNotContainsString('api.qrserver.com', $html);
        $this->assertStringContainsString('function mldInviteLink(', $html);
    }

    public function test_consumer_member_gets_the_note_that_the_link_only_joins_the_consumer_tree(): void
    {
        $consumer = $this->member(['member_type' => MlmMember::TYPE_CONSUMER]);
        $business = $this->member(['member_type' => MlmMember::TYPE_BUSINESS]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.mlm.members.show', $consumer))
            ->assertOk()->assertSee('คนนี้เป็นผู้บริโภค — คนที่สมัครผ่านลิงก์จะต่อในผังผู้บริโภคเท่านั้น');
        $this->actingAs($admin)->get(route('admin.mlm.members.show', $business))
            ->assertOk()->assertSee('ลิงก์ชวนของสมาชิกคนนี้')
            ->assertDontSee('คนนี้เป็นผู้บริโภค — คนที่สมัครผ่านลิงก์จะต่อในผังผู้บริโภคเท่านั้น');
    }

    public function test_member_without_a_code_shows_no_invite_box(): void
    {
        $member = $this->member(['member_code' => '']);

        $this->actingAs($this->admin())
            ->get(route('admin.mlm.members.show', $member))
            ->assertOk()
            ->assertDontSee('ลิงก์ชวนของสมาชิกคนนี้');
    }

    public function test_the_copied_link_opens_the_signup_page_for_a_new_visitor(): void
    {
        $member = $this->member();
        $url = route('line.registration.register', ['ref' => $member->member_code]);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36')
            ->get($url)
            ->assertOk();
    }

    public function test_qr_svg_is_inline_svg_without_the_xml_header(): void
    {
        $svg = ReferralShareService::qrSvg('https://example.test/line/registration?ref=MLMABC12345');

        $this->assertNotNull($svg);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
    }
}
