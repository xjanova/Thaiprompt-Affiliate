<?php

namespace Tests\Feature\Eve;

use App\Models\EveMemberMemory;
use App\Models\User;
use App\Services\Eve\EveActor;
use App\Services\Eve\EvePageContext;
use App\Services\Eve\EveReplyButtons;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * 🔘 น้อง Eve พูดถึงได้เฉพาะปุ่มที่ขึ้นใต้คำตอบจริง ทั้งก่อนและหลังล็อกอิน
 *
 * เจอจริงบนเว็บ 2026-12-27: ผู้เยี่ยมชมถูกบอกให้กด "เปิดร้าน e-commerce" แต่เห็นแค่ "เข้าสู่ระบบ"
 */
class EveReplyButtonsTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    private string $prompt = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function chat(?User $user, string $message, string $modelReply = 'ได้ค่ะ', ?string $page = null): array
    {
        Cache::flush();   // ถามหลายข้อในเทสต์เดียว ต้องไม่ติดเพดานต่อนาที/ต่อวัน
        $this->prompt = '';
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($modelReply) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function (...$args) use ($modelReply) {
                $this->prompt = array_values($args)[0];

                return ['response' => $modelReply];
            });
        });
        if ($user) {
            $this->actingAs($user);
        }

        return $this->postJson('/eve/chat', array_filter(['message' => $message, 'page' => $page]))
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }

    /** @return array<int,string>|null ชื่อปุ่มที่ prompt บอกโมเดล (null = บอกว่าไม่มีปุ่มของเรื่องนี้) */
    private function promised(): ?array
    {
        if (str_contains($this->prompt, '[ใต้คำตอบนี้ไม่มีปุ่มของเรื่องนี้')) {
            return null;
        }
        $this->assertSame(1, preg_match('/\[ปุ่มใต้คำตอบนี้มีแค่ (.+?)\] ชวนกด/u', $this->prompt, $m), 'prompt ต้องบอกเรื่องปุ่มทุกครั้ง');
        preg_match_all('/"([^"]+)"/u', $m[1], $names);

        return $names[1];
    }

    public function test_every_button_the_model_is_told_about_is_really_shown(): void
    {
        $this->seedClassroomLessons();
        $questions = [
            'อยากเปิดร้านขายของออนไลน์ต้องทำยังไง', 'สมัครไรเดอร์ยังไง', 'ถอนเงินยังไง', 'ต้องสอบก่อนไหมถึงจะเริ่มงานได้',
            'ผังผู้บริหารคืออะไร', 'อยากเป็นนักธุรกิจดีไหม', 'แจ้งปัญหา เงินไม่เข้า', 'คุยกับแอดมินได้ไหม', 'ยศทำงานยังไง',
            'มีเมนูอะไรบ้าง', 'อยากกินส้มตำ', 'ฝากtpix ยังไง', 'วันนี้ฝนตกหนักมากเลย',
        ];
        $seller = $this->eveUser(['role' => 'seller', 'kyc_status' => 'approved']);
        $named = 0;
        foreach ([null, $this->eveUser(), $seller] as $user) {
            foreach ($questions as $question) {
                // ตอบได้ปกติ และตอบว่าไม่รู้ (ระบบเติมปุ่มทีมงาน/ห้องเรียนทีหลัง)
                foreach (['ได้ค่ะ', 'เรื่องนี้ไม่ทราบค่ะ'] as $modelReply) {
                    $labels = array_column($this->chat($user, $question, $modelReply)['actions'], 'label');
                    if ($this->prompt === '') {
                        continue;   // ตอบได้เองโดยไม่ถามโมเดล
                    }
                    $promised = $this->promised() ?? [];
                    $this->assertLessThanOrEqual(EvePageContext::MAX_ACTIONS, count($labels));
                    if ($modelReply === 'ได้ค่ะ') {
                        $this->assertSame([], array_diff($promised, $labels), ($user->role ?? 'guest').': '.$question);
                        $named += count($promised);
                    }
                    $this->assertStringNotContainsString('ปุ่มให้กดใต้ข้อความ', $this->prompt, 'ห้ามอ้างว่ามีปุ่มแบบเหมารวมอีก');
                }
            }
        }
        $this->assertGreaterThan(20, $named);
    }

    public function test_guest_is_sent_to_sign_in_instead_of_a_button_that_is_not_there(): void
    {
        $this->seedClassroomLessons();   // ไม่ใส่เอง ผลจะต่างกันตามเครื่อง: ฐานบน CI ไม่มีบทเรียน เครื่อง dev มี
        $data = $this->chat(null, 'เปิดร้าน e-commerce ยังไง', 'กดปุ่ม "เปิดร้าน e-commerce" ด้านล่างเพื่อสมัครได้เลยค่ะ');

        // หน้าสมาชิกถูกแทนด้วยปุ่มเข้าสู่ระบบ ส่วนบทเรียนที่ตรงเรื่องยังชวนได้ เพราะระบบจำบทนั้นไว้พาไปต่อหลังล็อกอิน
        $this->assertCount(2, $data['actions']);
        [$login, $lesson] = $data['actions'];
        $this->assertSame('เข้าสู่ระบบ', $login['label']);
        $this->assertStringStartsWith('เรียน: ', $lesson['label']);
        $this->assertSame([$login['label'], $lesson['label']], $this->promised());
        $this->get($lesson['url'])->assertRedirect(route('login'))->assertSessionHas('url.intended', $lesson['url']);
        $this->assertSame('กดปุ่ม "เข้าสู่ระบบ" ด้านล่างก่อน แล้วเปิดหน้า "เปิดร้าน e-commerce" เพื่อสมัครได้เลยค่ะ', $data['reply']);

        $data = $this->chat(null, 'สมัครไรเดอร์ยังไง', 'เข้าสู่ระบบก่อน แล้วกดปุ่มสมัครเป็นไรเดอร์ได้เลยค่ะ');
        $this->assertSame('เข้าสู่ระบบก่อน แล้วเปิดหน้า "สมัครเป็นไรเดอร์" ได้เลยค่ะ', $data['reply']);
    }

    public function test_guest_always_hears_to_sign_in_first_when_every_matching_page_needs_it(): void
    {
        $tail = 'กดปุ่ม "เข้าสู่ระบบ" ด้านล่าง แล้วถามอีกครั้ง Eve จะพาไปต่อ';
        foreach (['เปิดร้าน e-commerce ยังไง', 'สมัครไรเดอร์ยังไง', 'ถอนเงินยังไง'] as $question) {
            $data = $this->chat(null, $question, 'กรอกข้อมูลให้ครบแล้วส่งได้เลยค่ะ');
            $this->assertStringEndsWith($tail, $data['reply'], $question);
            $this->assertContains('เข้าสู่ระบบ', array_column($data['actions'], 'label'), $question);
        }

        // บอกอยู่แล้ว มีหน้าที่เปิดได้เลย คุยทั่วไป หรือล็อกอินแล้ว → ไม่เติม
        $this->assertStringNotContainsString($tail, $this->chat(null, 'ถอนเงินยังไง', 'เข้าสู่ระบบก่อน แล้วเปิดหน้าถอนเงินค่ะ')['reply']);
        $this->assertStringNotContainsString($tail, $this->chat(null, 'เปิดร้านตลาดไทยพร้อมกดตรงไหน', 'เปิดหน้าแนะนำได้เลยค่ะ')['reply']);
        $this->assertSame('ร่มพกพาช่วยได้ค่ะ', $this->chat(null, 'วันนี้ฝนตกหนักมากเลย', 'ร่มพกพาช่วยได้ค่ะ')['reply']);
        $this->assertSame('กรอกยอดแล้วยืนยันค่ะ', $this->chat($this->eveUser(), 'ถอนเงินยังไง', 'กรอกยอดแล้วยืนยันค่ะ')['reply']);
    }

    public function test_signed_in_answer_keeps_real_buttons_and_loses_missing_ones(): void
    {
        $user = $this->eveUser();
        $reply = 'กดปุ่ม "เปิดร้าน e-commerce" ด้านล่างได้เลยค่ะ';
        $data = $this->chat($user, 'เปิดร้าน e-commerce ยังไง', $reply);
        $this->assertContains('เปิดร้าน e-commerce', array_column($data['actions'], 'label'));
        $this->assertSame($reply, $data['reply']);

        $data = $this->chat($user, 'ถอนเงินยังไง', 'กดปุ่ม "ถอนเงิน" ด้านล่าง หรือกดปุ่ม "สมัครเป็นไรเดอร์" ด้านล่างค่ะ');
        $this->assertSame('กดปุ่ม "ถอนเงิน" ด้านล่าง หรือเปิดหน้า "สมัครเป็นไรเดอร์" ค่ะ', $data['reply']);
        $turns = EveMemberMemory::where('user_id', $user->id)->first()->turns;
        $this->assertSame($data['reply'], end($turns)['content'], 'ความจำต้องเก็บคำตอบที่แก้แล้ว');
    }

    public function test_page_the_member_is_already_on_is_not_promised_as_a_button(): void
    {
        $data = $this->chat($this->eveUser(), 'ถอนเงินยังไง', 'กรอกยอดแล้วกดปุ่ม "ถอนเงิน" ด้านล่างค่ะ', 'user.wallet.withdraw');

        $this->assertNotContains('ถอนเงิน', $this->promised() ?? []);
        $this->assertNotContains(route('user.wallet.withdraw'), array_column($data['actions'], 'url'));
        $this->assertSame('กรอกยอดแล้วกดปุ่ม "ถอนเงิน" ด้านล่างค่ะ', $data['reply'], 'ปุ่มบนหน้าที่เปิดอยู่ ห้ามแก้');
    }

    public function test_buttons_on_the_page_itself_are_left_alone(): void
    {
        $actor = new EveActor(EveActor::TIER_GUEST);
        $menus = app(EvePageContext::class)->match($actor, 'ถอนเงินยังไง');
        $login = [['label' => 'เข้าสู่ระบบ', 'url' => route('login')]];
        $buttons = app(EveReplyButtons::class);

        foreach ([
            'กดปุ่ม ถอนเงินทั้งหมด แล้วกดปุ่ม บันทึก ด้านล่าง',
            'เข้าสู่ระบบแล้วกดปุ่ม "ถอนเงิน" ในหน้ากระเป๋าเงินค่ะ',
            'กดปุ่ม "เข้าสู่ระบบ" ด้านล่าง แล้วไปหน้าถอนเงินค่ะ',
        ] as $reply) {
            $this->assertSame($reply, $buttons->reconcile($reply, $login, $menus, $actor));
        }
    }

    public function test_upgrade_offer_never_pushes_out_the_ticket_button_the_answer_names(): void
    {
        $me = $this->eveMember('ฉันเอง ทดสอบ', 'MLMABAB0009');
        $data = $this->chat($me->user, 'ผังผู้บริหารกับผังผู้บริโภคและทีมของฉันต่างกันยังไง', 'เรื่องนี้ไม่ทราบค่ะ');

        $this->assertStringContainsString('"แจ้งทีมงาน (Ticket)"', $data['reply']);
        $this->assertContains('แจ้งทีมงาน (Ticket)', array_column($data['actions'], 'label'));
    }
}
