<?php

namespace Tests\Feature\Eve;

use App\Models\ClassroomCourse;
use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Classroom\ClassroomCertifier;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EveMemberBrain;
use App\Services\Eve\EveTourCatalog;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🎓 น้อง Eve บอกร้านใหม่และไรเดอร์ใหม่ว่าต้องสอบผ่านคอร์สก่อน — ตามด่านจริง (TrainingGate) ไม่ใช่ข้อความตายตัว
 */
class EveTrainingRuleTest extends TestCase
{
    use BuildsClassroomFixtures;
    use BuildsEveMembers;
    use RefreshDatabase;

    private string $prompt = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['classroom.gate.enabled' => true]);
        $this->resetClassroom();
    }

    private function openCourse(string $role, array $overrides = []): ClassroomCourse
    {
        $course = $this->makeCourse($role, $overrides);
        $this->makeLesson($course);
        $this->makeLesson($course);
        $this->makeQuestions($course, 4);

        return $course;
    }

    private function knows(string $message): string
    {
        return app(EveKnowledge::class)->buildBlockFor($message);
    }

    private function account(User $user, string $message): string
    {
        Cache::flush();

        return app(EveMemberBrain::class)->buildBlockFor($this->eveActor($user), $message);
    }

    /** @return array<string, mixed> */
    private function chat(?User $user, string $message, array $history = [], string $modelReply = 'ได้ค่ะ'): array
    {
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($modelReply) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function (...$args) use ($modelReply) {
                $this->prompt = array_values($args)[0];

                return ['response' => $modelReply];
            });
        });
        if ($user) {
            $this->actingAs($user);
        }

        return $this->postJson('/eve/chat', array_filter(['message' => $message, 'history' => $history]))
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }

    private function rider(User $user, string $status = 'approved', bool $required = true): Rider
    {
        $rider = new Rider;
        $rider->forceFill([
            'user_id' => $user->id, 'full_name' => 'ทดสอบ', 'phone' => '0800000000', 'status' => $status,
            'rider_type' => 'delivery', 'vehicle_type' => 'motorcycle', 'training_required' => $required,
        ])->save();

        return $rider;
    }

    public function test_sign_up_and_exam_questions_carry_the_real_course_and_pass_mark(): void
    {
        $this->openCourse('rider', ['title' => 'คอร์สไรเดอร์ของจริง']);
        $this->openCourse('seller', ['title' => 'คอร์สผู้ขายของจริง']);

        $this->assertStringContainsString('ต้องเรียนและสอบผ่านคอร์ส "คอร์สไรเดอร์ของจริง"', $this->knows('สมัครไรเดอร์ยังไง'));
        $this->assertStringContainsString('ต้องเรียนและสอบผ่านคอร์ส "คอร์สผู้ขายของจริง"', $this->knows('อยากเปิดร้าน'));

        $rider = $this->knows('ไรเดอร์ต้องสอบอะไรก่อน');
        $this->assertStringContainsString('2 บท ข้อสอบ 4 ข้อ ต้องถูกอย่างน้อย 3 ข้อ', $rider);
        $this->assertStringContainsString('เว้นระหว่างครั้ง 10 นาที ไม่ผ่านซ้ำจะเว้นนานขึ้น', $rider);
        $this->assertStringContainsString('มีเวลาทำ 10 นาที', $rider);
        $this->assertStringNotContainsString('คอร์สผู้ขายของจริง', $rider);
        $this->assertSame(1, substr_count($rider, 'คอร์สไรเดอร์ของจริง'), 'กติกาเต็มแทนบรรทัดย่อ ไม่ส่งซ้ำ');

        // ไม่บอกบทบาท = ตอบได้ทั้งสองแบบ และยังสั้น
        $both = $this->knows('ต้องสอบก่อนไหมถึงจะเริ่มงานได้');
        $this->assertStringContainsString('คอร์สไรเดอร์ของจริง', $both);
        $this->assertStringContainsString('คอร์สผู้ขายของจริง', $both);
        $this->assertLessThan(1400, mb_strlen($both));

        foreach (['ขอสอบถามหน่อยค่ะ', 'ตรวจสอบออเดอร์ให้หน่อย', 'หาหนังสือเตรียมสอบ ก.พ.'] as $other) {
            $this->assertStringNotContainsString('คอร์สไรเดอร์ของจริง', $this->knows($other), $other);
        }
    }

    public function test_answers_follow_what_the_admin_sets(): void
    {
        $course = $this->openCourse('rider');
        $course->update(['pass_score' => 2, 'retry_cooldown_seconds' => 0]);
        $block = $this->knows('ไรเดอร์ต้องสอบไหม');
        $this->assertStringContainsString('ต้องถูกอย่างน้อย 2 ข้อ', $block);
        $this->assertStringNotContainsString('เว้นระหว่างครั้ง', $block);

        // ปิดคอร์ส = ด่านไม่บังคับ → ต้องไม่บอกให้ไปสอบ
        $course->update(['is_active' => false]);
        Cache::flush();
        $this->assertStringContainsString('ตอนนี้ไม่บังคับสอบ', $this->knows('ไรเดอร์ต้องสอบไหม'));
        $this->assertStringNotContainsString('สอบผ่าน', $this->knows('สมัครไรเดอร์ยังไง'));

        $course->update(['is_active' => true]);
        config(['classroom.gate.enabled' => false]);
        Cache::flush();
        $this->assertStringContainsString('ตอนนี้ไม่บังคับสอบ', $this->knows('ไรเดอร์ต้องสอบไหม'));
    }

    public function test_a_visitor_gets_the_rule_and_a_button_to_the_right_course(): void
    {
        $rider = $this->openCourse('rider');
        $seller = $this->openCourse('seller');

        foreach ([['สมัครไรเดอร์ยังไง', $rider], ['ไรเดอร์สอบไม่ผ่านทำยังไง', $rider], ['เปิดร้านต้องสอบไหม', $seller]] as [$message, $course]) {
            $data = $this->chat(null, $message);
            $this->assertStringContainsString($course->title, $this->prompt, $message);
            $this->assertContains(route('user.classroom.course', $course->id), array_column($data['actions'], 'url'), $message);
        }

        // เพิ่งคุยเรื่องไรเดอร์อยู่ "ต้องสอบไหม" จึงหมายถึงไรเดอร์
        $data = $this->chat(null, 'ต้องสอบไหม', [['role' => 'user', 'content' => 'สมัครไรเดอร์ยังไง'], ['role' => 'assistant', 'content' => 'กรอกใบสมัครค่ะ']]);
        $this->assertContains(route('user.classroom.course', $rider->id), array_column($data['actions'], 'url'));
        $this->assertStringNotContainsString($seller->title, $this->prompt);
    }

    public function test_answers_about_starting_never_leave_out_the_exam(): void
    {
        $this->openCourse('seller', ['title' => 'คอร์สผู้ขายของจริง']);
        $course = $this->openCourse('rider', ['title' => 'คอร์สไรเดอร์ของจริง']);
        $shop = 'ร้านใหม่ต้องเรียนและสอบผ่านคอร์ส "คอร์สผู้ขายของจริง" ในห้องเรียนก่อน จึงจะเปิดร้านได้ค่ะ';
        $rider = 'ไรเดอร์ใหม่ต้องเรียนและสอบผ่านคอร์ส "คอร์สไรเดอร์ของจริง" ในห้องเรียนก่อน จึงจะเปิดรับงานได้ค่ะ';

        $this->assertStringContainsString('ร้านตลาดไทยพร้อม: สมัครและลงเมนูได้เลย แต่กดเปิดร้านไม่ได้จนกว่าจะสอบผ่าน', $this->knows('อยากเปิดร้าน'));
        foreach (['เปิดร้านตลาดไทยพร้อมกดตรงไหน' => $shop, 'เปิดร้าน e-commerce ยังไง' => $shop, 'สมัครไรเดอร์ยังไง' => $rider] as $question => $sentence) {
            $this->assertStringContainsString($sentence, $this->chat(null, $question, [], 'สมัครได้เลย ไม่ต้องรออนุมัติค่ะ')['reply'], $question);
        }

        // บอกอยู่แล้ว หรือถามเรื่องอื่น → ไม่เติม ("ตรวจสอบ" ไม่ใช่การบอกเรื่องสอบ)
        $this->assertStringNotContainsString($shop, $this->chat(null, 'เปิดร้านตลาดไทยพร้อมกดตรงไหน', [], 'สมัครแล้วสอบให้ผ่านก่อนค่ะ')['reply']);
        $this->assertStringContainsString($shop, $this->chat(null, 'เปิดร้านตลาดไทยพร้อมกดตรงไหน', [], 'กรอกแล้วตรวจสอบข้อมูลค่ะ')['reply']);
        foreach (['เปิดร้านเสียตังไหม', 'ถอนเงินยังไง'] as $other) {
            $this->assertStringNotContainsString('สอบผ่านคอร์ส', $this->chat(null, $other, [], 'ได้เลยค่ะ')['reply'], $other);
        }

        // สอบผ่านแล้วไม่ต้องได้ยินอีก
        $user = $this->eveUser();
        app(ClassroomCertifier::class)->certify($user, $course);
        $this->assertStringNotContainsString($rider, $this->chat($user, 'สมัครไรเดอร์ยังไง', [], 'กรอกใบสมัครค่ะ')['reply']);

        // ปิดคอร์ส = ไม่บังคับ
        $course->update(['is_active' => false]);
        Cache::flush();
        $this->assertStringNotContainsString($rider, $this->chat($this->eveUser(), 'สมัครไรเดอร์ยังไง', [], 'กรอกใบสมัครค่ะ')['reply']);
    }

    public function test_a_new_rider_hears_what_is_left_and_an_exempt_one_is_left_alone(): void
    {
        $course = $this->openCourse('rider');
        $user = $this->eveUser();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        $this->rider($user);

        $this->completeLesson($user, $course->activeLessons()->first());
        $this->assertStringContainsString('เรียนแล้ว 1 จาก 2 บท', $this->account($user, 'สมัครไรเดอร์ผ่านยัง'));
        $this->assertStringContainsString('เรียนแล้ว 1 จาก 2 บท', $this->account($user, 'ฉันสอบผ่านหรือยัง'));

        app(ClassroomCertifier::class)->certify($user, $course);
        $this->assertStringContainsString('สอบผ่านแล้ว', $this->account($user, 'ฉันสอบผ่านหรือยัง'));
        $this->assertStringNotContainsString('จาก 2 บท', $this->account($user, 'สมัครไรเดอร์ผ่านยัง'));

        $old = $this->eveUser();
        $this->rider($old, 'approved', false);
        $this->assertStringNotContainsString('จาก 2 บท', $this->account($old, 'สมัครไรเดอร์ผ่านยัง'));
        $data = $this->chat($old, 'เริ่มวิ่งงานไรเดอร์ยังไง');
        $this->assertNotContains(route('user.classroom.course', $course->id), array_column($data['actions'], 'url'), 'คนเดิมไม่ต้องสอบ ไม่ชวนไปคอร์สบังคับ');
    }

    public function test_pending_rider_is_not_told_that_only_the_team_is_left(): void
    {
        $this->openCourse('rider');
        $user = $this->eveUser();
        $this->rider($user, 'pending');

        $block = $this->account($user, 'ใบสมัครไรเดอร์ถึงไหนแล้ว');
        $this->assertStringContainsString('คอร์สที่ต้องสอบผ่านก่อนเปิดรับงาน', $block);
        $this->assertStringNotContainsString('รอทีมงานตรวจอย่างเดียว', $block);
    }

    public function test_new_shops_hear_that_the_exam_is_what_holds_them(): void
    {
        $course = $this->openCourse('seller');
        $user = $this->eveUser();
        FreshMarketSeller::create([
            'user_id' => $user->id, 'shop_name' => 'ร้านผักสด', 'phone' => '0800000000', 'address' => 'x',
            'latitude' => 13.7, 'longitude' => 100.5, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        VendorStore::create([
            'user_id' => $user->id, 'store_name' => 'ร้านพัสดุ', 'store_slug' => 'eve-exam-'.$user->id,
            'business_type' => 'individual', 'status' => 'pending', 'is_active' => false,
        ]);

        $block = $this->account($user, 'ร้านฉันอนุมัติยัง');
        $this->assertStringContainsString('ร้าน e-commerce "ร้านพัสดุ": ส่งคำขอเปิดร้านแล้ว แต่ยังอนุมัติไม่ได้จนกว่าเจ้าของร้านจะสอบผ่าน', $block);
        $this->assertStringContainsString('ร้านตลาดไทยพร้อม "ร้านผักสด": ลงเมนูเตรียมไว้ได้ แต่ยังกดเปิดร้านไม่ได้', $block);
        $this->assertSame(1, substr_count($block, 'เรียนแล้ว 0 จาก 2 บท'), 'คอร์สเดียวใช้ทั้งสองร้าน ไม่ส่งซ้ำ');

        app(ClassroomCertifier::class)->certify($user, $course);
        $this->assertStringContainsString('ร้านตลาดไทยพร้อม "ร้านผักสด": เปิดใช้งานได้ปกติ', $this->account($user->fresh(), 'ร้านฉันอนุมัติยัง'));
    }

    public function test_sign_up_lessons_mention_the_exam_only_while_it_is_required(): void
    {
        $body = function (string $tour, string $step, string $platform = 'web'): string {
            Cache::flush();
            $found = collect((new EveTourCatalog)->forPlatform($platform))->firstWhere('id', $tour);

            return collect($found['steps'])->firstWhere('id', $step)['body'];
        };
        $lessons = [
            ['signup.seller-apply', 'how', 'web'], ['signup.seller-apply', 'how', 'app'], ['signup.rider-apply', 'steps', 'web'],
            ['signup.register', 'role', 'web'], ['market-shop.landing', 'steps', 'web'], ['learn.classroom', 'intro', 'web'],
        ];

        foreach ($lessons as [$tour, $step, $platform]) {
            $this->assertStringNotContainsString('สอบ', str_replace('ตรวจสอบ', '', $body($tour, $step, $platform)), "{$tour}: ยังไม่มีคอร์สให้สอบ");
        }

        $this->openCourse('rider');
        $this->openCourse('seller');
        foreach ($lessons as [$tour, $step, $platform]) {
            $this->assertStringContainsString('สอบ', str_replace('ตรวจสอบ', '', $body($tour, $step, $platform)), $tour);
        }
        $this->assertStringNotContainsString('ทันทีที่ส่ง', $body('signup.seller-apply', 'intro'));

        $this->assertContains('step a: bad training', EveTourCatalog::problems([
            'id' => 'x', 'group' => 'signup', 'title' => 't', 'pages' => ['web' => ['register']],
            'steps' => [['id' => 'a', 'title' => 't', 'body' => 'b', 'training' => ['role' => 'buyer', 'body' => 'c']]],
        ]));
    }
}
