<?php

namespace Tests\Feature\Mlm;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🎁 (2026-12-16) POST /api/v1/referral-codes/check — แอปตรวจรหัสชวนเพื่อนก่อนพาไปสมัครด้วย LINE / Facebook / Google
 *
 * ทางปุ่มเหล่านั้นรหัสที่ใช้ไม่ได้ถูกข้ามเงียบๆ (ไปใต้ผู้แนะนำตั้งต้น) แอปจึงต้องได้คำตอบเดียวกับฟอร์มสมัครด้วยอีเมล:
 * รหัสสมาชิก + รหัสเก่า = ใช้ได้ · สมาชิกถูกระงับ = ใช้ไม่ได้แล้ว · ไม่มีรหัสนี้ = ไม่พบ · ไม่บอกข้อมูลเจ้าของรหัส
 */
class ReferralCodeCheckApiTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    private MlmMember $root;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
        $this->root = $this->makeMember('ROOT0001', null, ['id' => 1]);
        Setting::set('default_sponsor_member_code', 'ROOT0001');
    }

    private function makeMember(string $code, ?MlmMember $sponsor = null, array $userAttrs = [], string $status = 'active'): MlmMember
    {
        $user = User::factory()->create($userAttrs);

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'original_sponsor_id' => $sponsor?->id,
            'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? $sponsor->unilevel_level + 1 : 1,
            'unilevel_path' => $sponsor ? $sponsor->unilevel_path.'/'.$sponsor->id : '',
            'status' => $status,
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function check(string $code)
    {
        return $this->postJson('/api/v1/referral-codes/check', ['code' => $code]);
    }

    public function test_active_and_inactive_member_codes_are_valid(): void
    {
        $this->makeMember('MLMACT0001', $this->root);
        $this->makeMember('MLMINA0001', $this->root, [], 'inactive');

        $this->check('MLMACT0001')->assertOk()->assertJsonPath('data.valid', true)->assertJsonPath('data.reason', null);
        // ช่องว่างที่ติดมาตอนวางไม่ทำให้รหัสใช้ไม่ได้
        $this->check('  MLMINA0001 ')->assertOk()->assertJsonPath('data.valid', true);
    }

    public function test_legacy_user_referral_code_is_valid(): void
    {
        User::factory()->create(['referral_code' => 'OLDCODE42']);

        $this->check('OLDCODE42')->assertOk()->assertJsonPath('data.valid', true);
    }

    public function test_suspended_member_code_is_blocked_with_the_same_message_as_the_sign_up_form(): void
    {
        $suspended = $this->makeMember('MLMSUSP0001', $this->root, [], 'suspended');
        $suspended->user->forceFill(['referral_code' => 'SUSPOLD01'])->save();

        foreach (['MLMSUSP0001', 'SUSPOLD01'] as $code) {
            $this->check($code)
                ->assertOk()
                ->assertJsonPath('data.valid', false)
                ->assertJsonPath('data.reason', 'blocked')
                ->assertJsonPath('data.message', 'รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ');
        }

        // ฟอร์มสมัครด้วยอีเมลในแอปตอบข้อความเดียวกัน
        $this->postJson('/api/v1/register', [
            'name' => 'สมาชิกใหม่',
            'email' => 'check-susp@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'referral_code' => 'MLMSUSP0001',
        ])->assertStatus(422)
            ->assertJsonPath('errors.referral_code.0', 'รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ');
    }

    public function test_unknown_code_is_not_found_and_reveals_nothing_about_owners(): void
    {
        $response = $this->check('NOPE9999')
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason', 'not_found')
            ->assertJsonPath('data.message', 'ไม่พบรหัสแนะนำนี้ ตรวจสอบอีกครั้งนะ');

        // ตอบแค่ใช้ได้หรือไม่ — ไม่มีชื่อ/รหัสสมาชิก/ข้อมูลอื่นของเจ้าของรหัส
        $this->assertSame(['valid', 'reason', 'message'], array_keys($response->json('data')));
        $this->assertSame(['valid', 'reason', 'message'], array_keys($this->check('ROOT0001')->json('data')));
    }

    public function test_empty_or_too_long_code_is_a_validation_error(): void
    {
        $this->postJson('/api/v1/referral-codes/check', [])->assertStatus(422);
        $this->check(str_repeat('A', 51))->assertStatus(422);
    }
}
