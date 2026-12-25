<?php

namespace Tests\Feature\Ekyc;

use App\Models\KycVerification;
use App\Models\User;
use App\Services\Ekyc\EkycGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Ekyc\Concerns\BuildsEkycFixtures;
use Tests\TestCase;

/**
 * 🪪 สวิตช์ข้าม AI eKYC (เจ้าของสั่ง 2026-12-25) — ปิดอยู่ = KYC แบบส่งรูปผ่านแล้วทำได้ทุกอย่าง · แอดมินเปิดปิดได้
 */
#[Group('ekyc')]
class EkycSwitchTest extends TestCase
{
    use BuildsEkycFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        Cache::flush();
        $this->configureEkyc();
        EkycGate::setAiEnabled(false);
    }

    public function test_it_is_off_until_an_admin_turns_it_on(): void
    {
        \App\Models\Setting::where('key', EkycGate::AI_SETTING)->delete();
        $this->assertFalse(EkycGate::aiEnabled());
    }

    public function test_app_is_sent_to_the_document_upload_when_off(): void
    {
        $user = $this->ekycUser();

        // 404 = แอปทุกรุ่นแสดงปุ่มส่งเอกสารแบบเดิมเอง
        $this->getJson('/api/v1/ekyc/status')->assertNotFound()->assertJsonPath('success', false)->assertJsonPath('code', 'EKYC_DISABLED');
        $this->startSession()->assertStatus(409)->assertJsonPath('code', 'EKYC_DISABLED');
        $this->assertSame(0, KycVerification::where('user_id', $user->id)->count());

        // เคยไม่ผ่าน → ยังพาไปส่งใหม่ได้
        $user->forceFill(['kyc_status' => 'rejected'])->save();
        $this->getJson('/api/v1/ekyc/status')->assertNotFound();
    }

    public function test_waiting_and_verified_people_still_see_their_status(): void
    {
        $user = $this->ekycUser();

        $user->forceFill(['kyc_status' => 'pending'])->save();
        $this->getJson('/api/v1/ekyc/status')->assertOk()
            ->assertJsonPath('data.kyc_status', 'pending')->assertJsonPath('data.can_start', false)->assertJsonPath('data.can_retake', false);

        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        $this->getJson('/api/v1/ekyc/status')->assertOk()->assertJsonPath('data.verified', true);
        $this->startSession()->assertStatus(409)->assertJsonPath('code', 'EKYC_ALREADY_VERIFIED');
    }

    public function test_a_session_already_started_can_finish_after_the_switch_goes_off(): void
    {
        $this->fakeAi();
        EkycGate::setAiEnabled(true);
        $user = $this->ekycUser();
        $sessionId = $this->startSession()->assertCreated()->json('data.session_id');

        EkycGate::setAiEnabled(false);
        $this->post('/api/v1/ekyc/sessions/'.$sessionId.'/id-card', ['image' => $this->cardFile()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, KycVerification::where('user_id', $user->id)->count());
    }

    public function test_document_kyc_opens_every_gate_when_off(): void
    {
        $user = $this->ekycUser();
        $routes = ['/api/v1/rider/register', '/api/v1/seller/application', '/api/v1/provider/register'];

        foreach ($routes as $route) {
            $this->postJson($route, [], ['X-App-Build' => '43'])->assertStatus(422)
                ->assertJsonPath('code', 'KYC_REQUIRED')->assertJsonPath('message', EkycGate::MANUAL_MESSAGE);
        }

        // ทีมงานอนุมัติรูปบัตร + เซลฟี่ (method = manual) → ผ่านด่านทุกเส้น
        KycVerification::create(['user_id' => $user->id, 'method' => KycVerification::METHOD_MANUAL, 'status' => 'approved', 'reviewed_at' => now()]);
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        $this->assertTrue($user->fresh()->isKycVerified());
        Sanctum::actingAs($user->fresh());

        foreach ($routes as $route) {
            $this->assertNotSame('KYC_REQUIRED', $this->postJson($route, [], ['X-App-Build' => '57'])->json('code'), $route);
        }
    }

    public function test_admin_turns_it_on_and_off(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.kyc.index'))->assertOk()
            ->assertSee('ปิดอยู่')->assertSee('รวมถึงถอนเงิน')->assertSee(route('admin.kyc.ekyc-switch'), false);

        $this->put(route('admin.kyc.ekyc-switch'), ['enabled' => 1])->assertRedirect(route('admin.kyc.index'))->assertSessionHas('success');
        $this->assertTrue(EkycGate::aiEnabled());
        $this->put(route('admin.kyc.ekyc-switch'), ['enabled' => 1])->assertSessionHas('success'); // กดซ้ำได้ผลเดิม
        $this->assertTrue(EkycGate::aiEnabled());
        $this->get(route('admin.kyc.index'))->assertSee('เปิดใช้อยู่');

        $this->put(route('admin.kyc.ekyc-switch'), ['enabled' => 0]);
        $this->assertFalse(EkycGate::aiEnabled());

        $this->put(route('admin.kyc.ekyc-switch'), ['enabled' => 'maybe'])->assertSessionHasErrors('enabled');
        $this->assertFalse(EkycGate::aiEnabled());
    }

    public function test_members_cannot_touch_the_switch(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $res = $this->actingAs($member)->put(route('admin.kyc.ekyc-switch'), ['enabled' => 1]);
        $this->assertContains($res->status(), [302, 403, 404]);
        $this->assertFalse(EkycGate::aiEnabled());
    }
}
