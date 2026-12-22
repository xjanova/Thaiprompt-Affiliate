<?php

namespace Tests\Feature\Mlm;

use App\Http\Controllers\Api\V1\MobileLineAuthController;
use App\Http\Middleware\VerifyCloudfareTurnstile;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\FortuneAffiliateService;
use App\Services\LineFortuneService;
use App\Services\MlmBinaryService;
use App\Services\ReferralShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🧱 (2026-12-16) ต่อสายสมาชิกผ่านแกนกลาง (แอป, LINE ในแอป, Google, Facebook, LINE OA, จันทรา) ต้องสำเร็จทั้งชุดหรือย้อนกลับทั้งชุด
 *
 * ปัญหาเดิมที่เทสต์นี้กันไว้:
 * 1. FortuneAffiliateService::enrollUserUnderSponsor สร้างแถวสมาชิกก่อน แล้วค่อยนับผู้แนะนำ/วางผังไบนารี/สร้างกระเป๋า
 *    ล้มกลางทาง → เหลือสมาชิกครึ่งๆ กลางๆ และเรียกซ้ำก็ไม่ซ่อม (เจอแถวเดิมแล้วคืนเลย)
 * 2. ต่อสายล้มแล้วผู้ชวนหาย → รอบซ่อม (หน้า "ชวนเพื่อน") ต่อสายใต้ผู้แนะนำตั้งต้นแทนคนที่ชวนจริง
 * 3. หน้าเว็บเคารพสวิตช์ "จัดวางใน Binary Tree อัตโนมัติเมื่อสมัครสมาชิก" แต่ช่องทางอื่นวางเสมอ
 */
class SignupEnrollAtomicityTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    private function makeMember(string $code, ?MlmMember $sponsor = null): MlmMember
    {
        $user = User::factory()->create();

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'original_sponsor_id' => $sponsor?->id,
            'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? $sponsor->unilevel_level + 1 : 1,
            'unilevel_path' => $sponsor ? $sponsor->unilevel_path.'/'.$sponsor->id : '',
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function setMlm(string $key, ?string $value, string $type = 'boolean'): void
    {
        MlmGlobalSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'group' => 'placement']);
        Cache::flush();
    }

    /** ผังไบนารีพังกลางทาง (เช่น DB ล่ม/deadlock) หลังแถวสมาชิกถูกสร้างแล้ว */
    private function breakBinaryPlacement(): void
    {
        $this->app->instance(MlmBinaryService::class, new class extends MlmBinaryService
        {
            public function placeNewMember(MlmMember $member, MlmMember $sponsor, ?string $preferredLeg = null): ?array
            {
                throw new \RuntimeException('simulated binary placement failure');
            }
        });
    }

    public function test_enrol_failure_after_the_member_row_rolls_back_the_whole_enrolment(): void
    {
        $sponsor = $this->makeMember('MLMATOM0001');
        $this->breakBinaryPlacement();

        $user = User::factory()->create(['sponsor_id' => null]);
        $member = app(FortuneAffiliateService::class)->enrollUserUnderSponsor($user, $sponsor->fresh());

        $this->assertNull($member);
        $this->assertDatabaseMissing('mlm_members', ['user_id' => $user->id]);
        $this->assertSame(0, (int) $sponsor->fresh()->total_direct_referrals, 'ผู้แนะนำต้องไม่ถูกนับเกินจากการสมัครที่ย้อนกลับ');
        $this->assertDatabaseMissing('wallets', ['user_id' => $user->id]);

        // ผู้ชวนยังถูกจดไว้ — รอบซ่อมต้องต่อสายใต้คนนี้
        $this->assertSame((int) $sponsor->user_id, (int) $user->fresh()->sponsor_id);
    }

    public function test_repair_after_a_rolled_back_enrolment_places_under_the_real_inviter(): void
    {
        $sponsor = $this->makeMember('MLMATOM0002');
        $this->makeMember('MLMDEFAULT01'); // อีกคนในระบบ — ต้องไม่ใช่คนที่ได้สมาชิกนี้ไป

        $user = User::factory()->create(['sponsor_id' => null]);

        $this->breakBinaryPlacement();
        $this->assertNull(app(ReferralShareService::class)->enroll($user, $sponsor->fresh()));

        // ระบบกลับมาปกติ → เปิดหน้า "ชวนเพื่อน" (ensureCodeFor) ต่อสายใหม่
        $this->app->forgetInstance(MlmBinaryService::class);
        $this->app->forgetInstance(FortuneAffiliateService::class);
        $this->app->forgetInstance(ReferralShareService::class);
        Cache::flush();

        $code = app(ReferralShareService::class)->ensureCodeFor($user->fresh());

        $member = MlmMember::where('user_id', $user->id)->firstOrFail();
        // (2026-12-18) รหัสที่แอปได้ตัดคำนำหน้า "MLM" ออก (ReferralShareService::displayCode)
        $this->assertSame(ReferralShareService::displayCode($member->member_code), $code);
        $this->assertSame($sponsor->id, (int) $member->original_sponsor_id);
        $this->assertSame(1, (int) $sponsor->fresh()->total_direct_referrals);
        $this->assertNotNull($member->binary_parent_id, 'รอบซ่อมวางผังไบนารีครบ');
    }

    public function test_enrol_respects_the_binary_auto_place_switch_like_the_web_form(): void
    {
        $this->setMlm('binary_auto_place_on_register', '0');
        $sponsor = $this->makeMember('MLMATOM0003');

        // หน้าเว็บ
        $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', [
            'name' => 'สมาชิกเว็บ',
            'email' => 'web-nobinary@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'referral_code' => 'MLMATOM0003',
        ])->assertSessionHasNoErrors();
        $web = MlmMember::where('user_id', User::where('email', 'web-nobinary@example.com')->value('id'))->firstOrFail();

        // แอป / LINE / Google / Facebook
        $app = app(ReferralShareService::class)->enroll(User::factory()->create(), $sponsor->fresh());

        foreach ([$web, $app] as $placed) {
            $this->assertNotNull($placed);
            $this->assertSame($sponsor->id, (int) $placed->original_sponsor_id);
            $this->assertNull($placed->fresh()->binary_parent_id, 'ปิดสวิตช์แล้วต้องไม่วางผังไบนารี ทุกช่องทางเหมือนกัน');
        }
    }

    public function test_enrol_still_places_in_the_binary_tree_when_the_switch_is_on(): void
    {
        $this->setMlm('binary_auto_place_on_register', '1');
        $sponsor = $this->makeMember('MLMATOM0004');

        $member = app(ReferralShareService::class)->enroll(User::factory()->create(), $sponsor->fresh());

        $this->assertNotNull($member);
        $this->assertSame($sponsor->id, (int) $member->fresh()->binary_parent_id);
        $this->assertDatabaseHas('wallets', ['user_id' => $member->user_id]);
    }

    public function test_native_line_signup_keeps_the_inviter_when_enrolment_fails(): void
    {
        $sponsor = $this->makeMember('MLMATOM0005');
        $this->breakBinaryPlacement();

        $user = User::factory()->create(['sponsor_id' => null]);

        $controller = app(MobileLineAuthController::class);
        $method = new \ReflectionMethod($controller, 'createMlmMember');
        $method->setAccessible(true);
        $method->invoke($controller, $user, 'MLMATOM0005');

        $this->assertDatabaseMissing('mlm_members', ['user_id' => $user->id]);
        $this->assertSame((int) $sponsor->user_id, (int) $user->fresh()->sponsor_id);
    }

    /**
     * 📨 (2026-12-22) รับ SMS โอนเงินแล้วฐานข้อมูลชนล็อก = ทั้งก้อนเริ่มใหม่ → ข้อความต้อนรับต้องไม่ออกจากรอบที่ถูกย้อน
     */
    public function test_line_join_messages_are_sent_once_with_the_saved_member_code(): void
    {
        FortuneTellingSetting::getSettings()->forceFill(['fortune_affiliate_enabled' => true])->save();
        FortuneTellingSetting::clearSettingsCache();
        $this->makeMember('MLMJOIN0001');
        Setting::set('default_sponsor_member_code', 'MLMJOIN0001');

        $lineId = 'U'.str_repeat('ab12cd34', 4);
        $reading = FortuneReading::create([
            'facebook_user_id' => $lineId, 'facebook_user_name' => 'ลูกค้า', 'platform' => 'line', 'platform_user_id' => $lineId,
            'questions' => [], 'reading_type' => FortuneReading::READING_TYPE_DEEP, 'conversation_status' => FortuneReading::STATUS_COMPLETED,
            'response_type' => 'private_message', 'ai_response' => 'x', 'ai_provider' => 'x', 'is_paid' => true, 'amount_paid' => 39,
        ]);

        $sent = [];
        $line = \Mockery::mock(LineFortuneService::class);
        $line->shouldReceive('getUserProfile')->andReturn(['displayName' => 'ลูกค้า']);
        $line->shouldReceive('sendRichMessage')->andReturnUsing(function (string $to, array $message) use (&$sent) {
            $sent[] = json_encode($message, JSON_UNESCAPED_UNICODE);

            return true;
        });

        $register = function (bool $rollBack) use ($reading, $lineId, $line, &$sent) {
            DB::transaction(function () use ($rollBack, $reading, $lineId, $line, &$sent) {
                (new FortuneAffiliateService(FortuneTellingSetting::getSettings()))->autoRegisterFromFortune($reading->fresh(), $lineId, $line, 'line');
                $this->assertDatabaseHas('users', ['line_user_id' => $lineId]);
                $this->assertSame([], $sent, 'ยังไม่บันทึกจริง ห้ามส่ง');
                throw_if($rollBack, new \RuntimeException('จำลองฐานข้อมูลชนล็อก'));
            });
        };

        try {
            $register(true);
        } catch (\RuntimeException) {
            // รอบแรกถูกย้อน
        }
        $register(false);

        $code = MlmMember::where('user_id', User::where('line_user_id', $lineId)->value('id'))->value('member_code');
        $this->assertCount(2, $sent, 'ต้อนรับ + ชวนเพื่อน อย่างละครั้งเดียว');
        $this->assertStringContainsString((string) $code, $sent[0]);
    }
}
