<?php

namespace Tests\Feature\Eve;

use App\Models\ClassroomLesson;
use App\Models\User;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveClassroomGuide;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EvePageContext;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * น้อง Eve พาไปห้องเรียน: หาบทที่ตรงคำถาม ใช้เนื้อหาบทช่วยตอบ และไม่มีข้อมูลเมื่อไรต้องชวนไปเรียน
 */
class EveClassroomGuideTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    private string $prompt = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seedClassroomLessons();
    }

    public function test_finds_the_lesson_that_answers_the_question(): void
    {
        $actor = new EveActor(EveActor::TIER_CUSTOMER, $this->eveUser());
        $expected = [
            'วิธีทำ QR ติดหน้าร้าน' => 'สร้าง QR และบาร์โค้ดเอง ไม่ต้องพึ่งเว็บอื่น',
            'บัตรแนะนำตัวทำยังไง' => 'บัตรแนะนำตัว: ออกแบบ ส่งในแชท หรือพิมพ์จริง',
            'ถอนเงินยังไง' => 'ถอนเงินครั้งแรกโดยไม่ติดขัด',
            'GP คืออะไร' => 'ค่า GP คืออะไร และใครได้ส่วนแบ่งบ้าง',
            'ยศทำงานยังไง' => 'ยศทำงานอย่างไร และควรไล่ยศไหม',
            'เส้นทางเศรษฐีคืออะไร' => 'เส้นทางเศรษฐี: หัวใจธุรกิจไทยพร้อม',
            'แพลตฟอร์มนี้ทำเงินให้ฉันได้ยังไง' => 'เส้นทางเศรษฐี: หัวใจธุรกิจไทยพร้อม',
        ];
        foreach ($expected as $question => $title) {
            $this->assertSame($title, $this->find($actor, $question)['title'] ?? null, $question);
        }

        // ถามถึงป้ายไวนิลตรงๆ ต้องได้บทป้าย (คำถาม QR ทั่วไปด้านบนยังต้องได้บทสร้าง QR)
        $this->assertStringContainsString('ป้าย', $this->find($actor, 'ป้ายไวนิลหน้าร้านทำยังไง')['title'] ?? '');

        // เรื่องอยู่แค่ในเนื้อบท ไม่ได้อยู่ในชื่อบทหรือหัวข้อ
        $this->assertStringContainsString('รหัสกู้คืน', $this->find($actor, 'รหัสกู้คืนคืออะไร')['excerpt'] ?? '');

        // เรื่องที่ห้องเรียนไม่มีสอน ต้องไม่เดาบทมั่วๆ
        foreach (['อากาศวันนี้เป็นยังไง', 'สำนักงานเปิดวันหยุดไหม', 'หาหูฟังบลูทูธ งบ 500', 'แฟนงอนทำยังไงดี', '', '???'] as $question) {
            $this->assertNull($this->find($actor, $question), $question);
        }
    }

    public function test_how_to_question_is_answered_from_the_lesson_with_live_numbers(): void
    {
        $data = $this->chat($this->eveUser(), 'ถอนเงินต้องทำยังไงบ้าง', 'ตรวจอีเมลและ KYC ก่อนค่ะ');
        $lesson = ClassroomLesson::query()->where('title', 'ถอนเงินครั้งแรกโดยไม่ติดขัด')->firstOrFail();

        $this->assertStringContainsString('[🎓 บทเรียนในห้องเรียนที่ตรงกับคำถามนี้', $this->prompt);
        $block = substr($this->prompt, strpos($this->prompt, '[🎓'));
        $this->assertStringContainsString('[ขั้นตอนจริงบนหน้าจอ', $this->prompt);
        $teaching = substr($this->prompt, strpos($this->prompt, '[ขั้นตอนจริงบนหน้าจอ'));
        $this->assertLessThan(1800, mb_strlen($teaching), 'เนื้อหาสอนทั้งสองแหล่งใช้เพดานรวมเดียวกัน (1,200 + ข้อความกำกับ)');
        $this->assertStringNotContainsString('[[', $block, 'ตัวเลขต้องเติมค่าจริงแล้ว');
        $this->assertStringNotContainsString('http', $block, 'ห้ามส่ง URL ให้โมเดลพิมพ์เอง');
        $this->assertSame('ตรวจอีเมลและ KYC ก่อนค่ะ', $data['reply'], 'ตอบได้แล้ว ไม่ต้องต่อท้ายประโยค');
        $this->assertSame(route('user.wallet.withdraw'), $data['actions'][0]['url'], 'หน้าที่ถามถึงยังมาก่อน');
        $this->assertContains(['label' => 'เรียน: ถอนเงินครั้งแรกโดยไม่ติดขัด', 'url' => route('user.classroom.lesson', $lesson->id)], $data['actions']);
        $this->assertNotContains(route('user.tickets.create'), array_column($data['actions'], 'url'));
    }

    public function test_unknown_answer_brings_people_to_the_lesson_first(): void
    {
        $data = $this->chat($this->eveUser(), 'ยศทำงานยังไง', 'เรื่องนี้ไม่ทราบค่ะ');

        $this->assertStringContainsString('มีสอนในห้องเรียน เรื่อง "ยศทำงานอย่างไร และควรไล่ยศไหม"', $data['reply']);
        $this->assertStringStartsWith('เรียน: ยศทำงานอย่างไร', $data['actions'][0]['label']);
        $this->assertContains(route('user.tickets.create'), array_column($data['actions'], 'url'), 'ยังไม่พอ ต้องถามทีมงานต่อได้');
        $this->assertLessThanOrEqual(EvePageContext::MAX_ACTIONS, count($data['actions']));

        // โมเดลชี้ไปตั๋วเองแล้ว ก็ยังต้องชวนไปบทเรียน
        $data = $this->chat($this->eveUser(), 'ยศทำงานยังไง', 'ไม่ทราบค่ะ เปิดตั๋วช่วยเหลือถามทีมงานได้เลยค่ะ');
        $this->assertStringContainsString('มีสอนในห้องเรียน', $data['reply']);
        $this->assertSame(1, substr_count($data['reply'], 'ตั๋ว'));
    }

    public function test_unknown_without_a_matching_lesson_still_offers_the_classroom(): void
    {
        $data = $this->chat($this->eveUser(), 'สำนักงานเปิดวันหยุดไหม', 'ไม่ทราบค่ะ');

        $this->assertStringContainsString('ห้องเรียน', $data['reply']);
        $this->assertContains(['label' => 'เข้าห้องเรียนเศรษฐี', 'url' => route('user.classroom.index')], $data['actions']);
        $this->assertContains(route('user.tickets.create'), array_column($data['actions'], 'url'));
    }

    public function test_chat_and_shopping_are_left_alone(): void
    {
        foreach ([['ขอบคุณนะ', 'ยินดีค่ะ'], ['หาหูฟังบลูทูธ งบ 500', 'หาให้ค่ะ [FIND: หูฟังบลูทูธ | 500]'], ['ยอดเงินฉันเหลือเท่าไร', 'เหลือ 0 บาทค่ะ']] as [$message, $reply]) {
            $data = $this->chat($this->eveUser(), $message, $reply);
            foreach ($data['actions'] as $action) {
                $this->assertStringNotContainsString('/classroom/lessons/', $action['url'], $message);
            }
        }
    }

    public function test_closed_lesson_is_never_offered_and_broken_classroom_never_breaks_chat(): void
    {
        $actor = new EveActor(EveActor::TIER_CUSTOMER, $this->eveUser());
        $title = $this->find($actor, 'ยศทำงานยังไง')['title'];
        ClassroomLesson::query()->where('title', $title)->update(['is_active' => false]);   // ปิดบทหลังดัชนีถูกจำไว้แล้ว
        $this->assertNotSame($title, $this->find($actor, 'ยศทำงานยังไง')['title'] ?? null);

        Cache::put('eve:classroom-index', ['พัง']);
        $data = $this->chat($this->eveUser(), 'ยศทำงานยังไง', 'ไม่ทราบค่ะ');
        $this->assertContains(route('user.tickets.create'), array_column($data['actions'], 'url'));
    }

    public function test_product_sharing_page_explains_the_real_plan(): void
    {
        $user = $this->eveUser();
        $page = $this->actingAs($user)->get(route('user.marketplace.products', ['sort_by' => 'pv_high']))->assertOk();
        foreach (['ค่าคอมมิชชั่นทันที', 'รายได้ 10,000', 'คอมมิชชั่นที่คุณจะได้รับ'] as $promise) {
            $page->assertDontSee($promise);
        }
        $page->assertSee('ลิงก์สินค้าอย่างเดียวไม่จ่ายค่าคอม')->assertSee(route('user.mlm.referral'), false);

        $knowledge = app(EveKnowledge::class)->buildBlockFor('ค่าคอมได้จากอะไร');
        $this->assertStringNotContainsString('แชร์สินค้ารับค่าคอม', $knowledge);
        $this->assertStringContainsString('ลิงก์สินค้าอย่างเดียวไม่ได้ค่าคอม', $knowledge);
    }

    private function find(EveActor $actor, string $question): ?array
    {
        $topics = app(EveKnowledge::class)->detectTopics($question);
        $routes = array_column(app(EvePageContext::class)->match($actor, $question, $topics), 'route');

        return app(EveClassroomGuide::class)->find($actor, $question, $topics, $routes);
    }

    private function chat(User $user, string $message, string $modelReply): array
    {
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($modelReply) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function (...$args) use ($modelReply) {
                $this->prompt = array_values($args)[0];

                return ['response' => $modelReply];
            });
        });

        return $this->actingAs($user)->postJson('/eve/chat', ['message' => $message])
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }
}
