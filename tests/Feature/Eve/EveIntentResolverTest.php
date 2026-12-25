<?php

namespace Tests\Feature\Eve;

use App\Models\User;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveIntent;
use App\Services\Eve\EveIntentResolver;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EveMemberBrain;
use App\Services\Eve\EvePageContext;
use App\Services\MenuService;
use Tests\TestCase;

/**
 * 🎯 น้อง Eve อ่านเจตนาถูกไหม — วัดกับข้อความไทยจริงจังในไฟล์ชุดทดสอบ (ไม่เรียกโมเดล ไม่ใช้ฐานข้อมูล)
 *
 * tests/Fixtures/eve/intent-cases.json
 *   set dev     = ชุดที่ใช้ตอนเขียนกติกา
 *   set blind-* = ชุดที่คนเขียนไม่เห็นกติกา (ใช้วัดว่ากติกาใช้กับข้อความที่ไม่เคยเห็นได้จริง)
 *
 * เจอข้อความจริงที่อ่านผิด → เพิ่มเคสในไฟล์นั้นก่อน แล้วค่อยแก้ EveIntentResolver (ห้ามใส่ข้อมูลส่วนตัวของลูกค้า)
 */
class EveIntentResolverTest extends TestCase
{
    /** เคสที่ยอมรับว่ายังอ่านไม่ออก (คืน chat ให้โมเดลตัดสินเอง ไม่ได้ทำให้ตอบผิดเรื่อง) */
    private const KNOWN_GAPS = ['k021'];

    private function resolver(bool $isRider): EveIntentResolver
    {
        $pages = new class(app(MenuService::class), $isRider) extends EvePageContext
        {
            public function __construct(MenuService $menus, private readonly bool $rider)
            {
                parent::__construct($menus);
            }

            public function isRider(EveActor $actor): bool
            {
                return $this->rider;
            }
        };

        return new EveIntentResolver(app(EveMemberBrain::class), app(EveKnowledge::class), $pages);
    }

    private function actor(string $role): EveActor
    {
        if ($role === 'guest') {
            return new EveActor(EveActor::TIER_GUEST);
        }

        return new EveActor($role === 'seller' ? EveActor::TIER_SELLER : EveActor::TIER_CUSTOMER, (new User)->forceFill(['id' => 1, 'name' => 'ทดสอบ ระบบ']));
    }

    private function read(string $role, string $message, array $history = [], ?string $page = null): EveIntent
    {
        return $this->resolver($role === 'rider')->resolve($message, $history, $this->actor($role), $page);
    }

    private function cases(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/eve/intent-cases.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_message_goes_to_the_right_subject_and_only_shoppers_get_a_product_search(): void
    {
        $wrong = [];
        foreach ($this->cases() as $case) {
            if (in_array($case['id'], self::KNOWN_GAPS, true)) {
                continue;
            }
            $intent = $this->read($case['role'], $case['message'], $case['history']);
            $searchRight = $intent->is(EveIntent::PRODUCT) === ($case['intent'] === EveIntent::PRODUCT);
            // คำกำกวม: จับเรื่องไว้ล่วงหน้าได้ ไม่ถือว่าผิด
            $topicRight = $case['intent'] === EveIntent::UNCLEAR || $case['topics'] === [] || array_intersect($case['topics'], $intent->topics) !== [];
            if (! $searchRight || ! $topicRight) {
                $wrong[] = sprintf('%s "%s" → %s [%s]', $case['id'], $case['message'], $intent->kind, implode(',', $intent->topics));
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_intent_label_accuracy_does_not_drop(): void
    {
        $score = [];
        foreach ($this->cases() as $case) {
            $kind = $this->read($case['role'], $case['message'], $case['history'])->kind;
            $score[$case['set']][] = $kind === $case['intent'] ? 1 : 0;
        }

        foreach (['dev' => 0.95, 'blind-1' => 0.92, 'blind-2' => 0.92] as $set => $floor) {
            $this->assertGreaterThanOrEqual($floor, array_sum($score[$set]) / count($score[$set]), $set);
        }
    }

    public function test_every_choice_offered_leads_to_a_clear_answer(): void
    {
        $words = ['สวัสดี', 'เงิน', 'สมัคร', 'ร้าน', 'งาน', 'ยอด', 'ลิงก์', 'รหัส', 'บัตร', 'โอน', 'ยกเลิก', 'บัญชี', 'สถานะ', 'เปลี่ยน', 'เอกสาร', 'ของ', 'ช่วยหน่อย'];
        foreach (['guest', 'customer', 'seller', 'rider'] as $role) {
            foreach ($words as $word) {
                $intent = $this->read($role, $word);
                $this->assertNotEmpty($intent->choices, "{$role}: {$word}");
                foreach ($intent->choices as $choice) {
                    $next = $this->read($role, $choice['text']);
                    $this->assertFalse($next->is(EveIntent::UNCLEAR, EveIntent::CHAT, EveIntent::SMALLTALK, EveIntent::PRODUCT), "{$role}: กด \"{$choice['label']}\" แล้วได้ {$next->kind}");
                }
            }
        }
    }

    public function test_a_follow_up_keeps_the_subject_and_a_new_subject_replaces_it(): void
    {
        $history = [
            ['role' => 'user', 'content' => 'ถอนเงินยังไง'],
            ['role' => 'assistant', 'content' => 'เข้าหน้ากระเป๋าเงิน แล้วกดถอนเงินค่ะ'],
        ];

        $follow = $this->read('customer', 'แล้วขั้นต่ำเท่าไหร่', $history);
        $this->assertTrue($follow->followUp);
        $this->assertContains('withdraw', $follow->topics);

        $new = $this->read('customer', 'แล้วถ้าจะเปิดร้านล่ะ', $history);
        $this->assertContains('shop', $new->topics);
        $this->assertNotContains('withdraw', $new->topics);

        // คุยไว้เมื่อวาน = คนละบทสนทนา
        $old = array_map(fn ($t) => $t + ['ts' => time() - 86400], $history);
        $this->assertNotContains('withdraw', $this->read('customer', 'แล้วขั้นต่ำเท่าไหร่', $old)->topics);
    }

    public function test_yes_after_a_question_is_an_answer_not_small_talk(): void
    {
        $asked = [['role' => 'user', 'content' => 'เงิน'], ['role' => 'assistant', 'content' => 'อยากถอนเงินออกใช่ไหมคะ']];
        $told = [['role' => 'user', 'content' => 'kyc ใช้เวลากี่วัน'], ['role' => 'assistant', 'content' => 'ตรวจภายใน 1-3 วันทำการค่ะ']];

        $this->assertContains('withdraw', $this->read('customer', 'ใช่ค่ะ', $asked)->topics);
        $this->assertTrue($this->read('customer', 'โอเคค่ะ', $told)->is(EveIntent::SMALLTALK));
    }

    public function test_eve_never_asks_which_subject_twice_in_a_row(): void
    {
        $first = $this->read('customer', 'ช่วยหน่อย');
        $this->assertTrue($first->is(EveIntent::UNCLEAR));

        $second = $this->read('customer', 'อันนั้น', [['role' => 'user', 'content' => 'ช่วยหน่อย'], ['role' => 'assistant', 'content' => $first->reply]]);
        $this->assertFalse($second->answersItself());
    }

    public function test_asking_for_help_mid_chat_opens_a_new_subject(): void
    {
        $told = [['role' => 'user', 'content' => 'สมัครไรเดอร์ยังไง'], ['role' => 'assistant', 'content' => 'กรอกใบสมัครที่หน้าสมัครเป็นไรเดอร์ค่ะ']];
        $this->assertNotEmpty($this->read('customer', 'ช่วยหน่อย', $told)->choices);

        // เพิ่งบอกปัญหามา → "ช่วยหน่อย" คือปัญหานั้น
        $stuck = [['role' => 'user', 'content' => 'ถอนเงินไม่ได้'], ['role' => 'assistant', 'content' => 'ลองตรวจสถานะยืนยันตัวตนก่อนค่ะ']];
        $this->assertContains('withdraw', $this->read('customer', 'ช่วยหน่อย', $stuck)->topics);
    }

    public function test_vague_question_on_a_known_page_is_about_that_page(): void
    {
        $intent = $this->read('customer', 'ทำยังไง', [], 'user.wallet.withdraw');

        $this->assertTrue($intent->is(EveIntent::HOWTO));
        $this->assertContains('withdraw', $intent->topics);
    }

    public function test_ready_made_replies_have_no_emoji(): void
    {
        foreach (['guest', 'customer', 'seller', 'rider'] as $role) {
            foreach (['สวัสดีค่ะ', 'ขอบคุณค่ะ', 'บาย', 'โอเค', 'เงิน', 'ช่วยหน่อย'] as $message) {
                $reply = $this->read($role, $message)->reply;
                $this->assertNotNull($reply, $message);
                $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $reply);
            }
        }
    }
}
