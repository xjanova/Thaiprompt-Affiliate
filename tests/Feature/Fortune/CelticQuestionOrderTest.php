<?php

namespace Tests\Feature\Fortune;

use App\Jobs\ProcessBufferedCelticMessageJob;
use App\Models\AiApiKey;
use App\Models\FortuneCelticQuestion;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Services\CelticCrossService;
use App\Services\Fortune\MessageBuffer;
use App\Services\FortuneChannelManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * FortuneReading::celticQuestions() เรียง sequence น้อย→มากมาในตัว — สั่ง orderByDesc() ต่อท้ายไม่มีผล
 *
 * เคยพลาด 3 จุด:
 *   - บริบทหัวข้อของคำถามถัดไปได้ 3 คำถามแรก แทน 3 คำถามล่าสุด
 *   - ส่งข้อความชวนถามต่อ (ไม่ใช่คำตอบ) แล้วคำตอบข้อแรกถูกหมายว่า "ส่งแล้ว" ทั้งที่ยังไม่ถึงลูกค้า
 *   - แม่หมอตอบคุยเล่น (TYPE B/C/D) แล้วคำตอบข้อก่อนหน้าถูกหมายว่า "ส่งแล้ว" + กล่องคำถามแนะนำของข้อนั้นถูกล้าง
 */
class CelticQuestionOrderTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    private const UIDS = [
        'facebook' => '61550000000077',
        'line' => 'U1234567890abcdef1234567890abcdef',
    ];

    /** ข้อความดิบที่ AI ตอบ (รวม token [TYPE:X]) — ปลอมที่ปลายทาง HTTP เท่านั้น โค้ดทำนายเดินของจริงทั้งเส้น */
    private string $aiReply = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        FortuneTellingSetting::clearSettingsCache();

        $settings = FortuneTellingSetting::getSettings();
        $settings->is_enabled = true;
        $settings->facebook_page_token = 'EAAtestPageToken';
        $settings->line_enabled = true;
        $settings->line_channel_access_token = 'line-test-token';
        $settings->line_channel_secret = 'line-test-secret';
        $settings->save();
        FortuneTellingSetting::clearSettingsCache();

        Http::fake(fn (Request $r) => str_contains($r->url(), 'api.openai.com')
            ? Http::response(['output_text' => $this->aiReply, 'usage' => ['input_tokens' => 10, 'output_tokens' => 20]])
            : Http::response(['message_id' => 'm_1', 'recipient_id' => self::UIDS['facebook']]));
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminAppWorld();

        parent::tearDown();
    }

    /** บิล Celtic ที่จ่ายแล้ว และแม่หมอตอบไปแล้ว $answered ข้อ (ยังไม่มีข้อไหนถูกหมายว่าส่งแล้ว) */
    private function celticReading(string $platform, int $answered): FortuneReading
    {
        $reading = $this->makeReading([
            'platform' => $platform,
            'platform_user_id' => self::UIDS[$platform],
            'facebook_user_id' => self::UIDS[$platform],
            'reading_type' => FortuneReading::READING_TYPE_CELTIC_CROSS,
            'conversation_status' => FortuneReading::STATUS_CELTIC_AWAITING_QUESTION,
            'is_paid' => true,
            'amount_paid' => 99,
            'paid_at' => now()->subMinutes(30),
        ]);

        for ($i = 1; $i <= $answered; $i++) {
            FortuneCelticQuestion::create([
                'fortune_reading_id' => $reading->id,
                'sequence' => $i,
                'question' => "คำถามที่ {$i}",
                'response' => "คำตอบของแม่หมอข้อที่ {$i}",
                'answered_at' => now()->subMinutes(20 - $i),
                'delivery_attempts' => 0,
            ]);
        }

        return $reading;
    }

    private function topicContext(FortuneReading $reading, string $question): string
    {
        return (new ReflectionMethod(CelticCrossService::class, 'celticTopicContext'))
            ->invoke(new CelticCrossService(FortuneTellingSetting::getSettings()), $reading, $question);
    }

    /** @return array<int, int> ลำดับข้อที่หมายว่าส่งถึงลูกค้าแล้ว */
    private function deliveredSequences(FortuneReading $reading): array
    {
        return FortuneCelticQuestion::where('fortune_reading_id', $reading->id)
            ->whereNotNull('delivered_at')->orderBy('sequence')->pluck('sequence')->all();
    }

    /**
     * บิลที่คุยค้างอยู่: ข้อ 1 ถึงลูกค้าแล้ว · ข้อ 2 ตอบแล้วแต่ส่งไม่ถึง (มีกล่องคำถามแนะนำของตัวเองรอส่งคืน)
     */
    private function readingWithAnUnsentSecondAnswer(string $platform): FortuneReading
    {
        AiApiKey::create([
            'name' => 'เทสทำนาย', 'provider' => 'openai', 'model' => 'gpt-6-luna',
            'api_key' => 'sk-'.str_repeat('t1', 20), 'is_active' => true, 'priority' => 50,
            'purpose' => 'prediction', 'last_test_passed_at' => now(),
        ]);

        $reading = $this->celticReading($platform, 2);
        $reading->forceFill(['celtic_questions_used' => 2, 'celtic_first_answered_at' => now()->subMinutes(3)])->save();
        for ($i = 1; $i <= 10; $i++) {
            $reading->addCelticCard($i, $i, "ไพ่ {$i}", "Card {$i}", false, "ความหมาย {$i}");
        }

        $reading->celticQuestions()->where('sequence', 1)->first()->markDelivered();
        $reading->celticQuestions()->where('sequence', 2)->first()->update([
            'suggestion_box' => 'กล่องแนะนำของข้อ 2',
            'suggestion_quick_replies' => [['label' => '1', 'text' => '1']],
        ]);

        return $reading->fresh();
    }

    /** ลูกค้าพิมพ์ $text แล้วเงียบครบหน้าต่าง → job ตัวจริงรวมข้อความ ถาม AI แล้วส่งคำตอบ */
    private function customerSays(FortuneReading $reading, string $text): void
    {
        $uid = self::UIDS[$reading->platform];
        app(MessageBuffer::class)->append('celtic_q', $uid, $text);

        (new ProcessBufferedCelticMessageJob($reading->id, $reading->platform, $uid, 0))->handle();
    }

    /** ข้อความทั้งหมดที่ยิงออกไปหาลูกค้า ต่อกันเป็นก้อนเดียว */
    private function sentText(): string
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/me/messages')
            || str_contains($r->url(), 'api.line.me/v2/bot/message/'))
            ->map(fn (array $pair) => json_encode($pair[0]->data(), JSON_UNESCAPED_UNICODE))
            ->implode("\n");
    }

    public function test_topic_context_uses_the_three_latest_questions(): void
    {
        $reading = $this->celticReading('facebook', 5);
        // ข้อที่กำลังถามอยู่ (ยังไม่ตอบ) ไม่นับเป็นคำถามก่อนหน้า
        FortuneCelticQuestion::create(['fortune_reading_id' => $reading->id, 'sequence' => 6, 'question' => 'คำถามที่ 6']);

        $context = $this->topicContext($reading, 'แล้วแก้ยังไง');

        $this->assertSame('แล้วแก้ยังไง คำถามที่ 5 คำถามที่ 4 คำถามที่ 3', $context);

        // บิลชั่วคราวของเว็บถือคำถามไว้ในหน่วยความจำ — ต้องได้บริบทเดียวกับบิลจริง
        $held = (new FortuneReading)->setRelation('celticQuestions', $reading->celticQuestions()->get());
        $this->assertSame($context, $this->topicContext($held, 'แล้วแก้ยังไง'));
    }

    /** @return array<string, array{string, string}> */
    public static function promptsWithoutAnAnswer(): array
    {
        return [
            'facebook ขอคุยต่อ' => ['facebook', 'celtic_continue'],
            'facebook กลับมาคุยต่อ' => ['facebook', 'celtic_qa_prompt_resume'],
            'line ขอคุยต่อ' => ['line', 'celtic_continue'],
            'line กลับมาคุยต่อ' => ['line', 'celtic_qa_prompt_resume'],
        ];
    }

    #[DataProvider('promptsWithoutAnAnswer')]
    public function test_a_prompt_never_marks_an_unsent_answer_as_delivered(string $platform, string $action): void
    {
        $reading = $this->celticReading($platform, 2);

        $sent = (new FortuneChannelManager(FortuneTellingSetting::getSettings()))->sendResponse(
            $platform,
            self::UIDS[$platform],
            ['action' => $action, 'message' => 'พิมพ์คำถามต่อมาได้เลยนะคะ', 'reading' => $reading],
            ['reply_token' => 'reply-token-1'],
        );

        $this->assertTrue($sent);
        $this->assertSame([], $this->deliveredSequences($reading), 'ข้อความชวนถามต่อไม่ใช่คำตอบ ห้ามหมายข้อไหนว่าส่งแล้ว');

        // ตัวตามส่งยังเห็นของค้างครบ ลูกค้าได้คำตอบที่จ่ายเงินแล้วทั้งสองข้อ
        $this->artisan('fortune:celtic-redeliver')->assertExitCode(0);

        $this->assertStringContainsString('คำตอบของแม่หมอข้อที่ 1', $this->sentText());
        $this->assertStringContainsString('คำตอบของแม่หมอข้อที่ 2', $this->sentText());
        $this->assertSame([1, 2], $this->deliveredSequences($reading));
    }

    #[DataProvider('platforms')]
    public function test_a_sent_answer_is_marked_and_not_sent_again(string $platform): void
    {
        $reading = $this->celticReading($platform, 2);
        FortuneCelticQuestion::where('fortune_reading_id', $reading->id)->where('sequence', 1)->update(['delivered_at' => now()]);

        $sent = (new FortuneChannelManager(FortuneTellingSetting::getSettings()))->sendResponse(
            $platform,
            self::UIDS[$platform],
            ['action' => 'celtic_question_answered', 'message' => 'คำตอบของแม่หมอข้อที่ 2', 'reading' => $reading, 'sequence' => 2],
            ['reply_token' => 'reply-token-1'],
        );

        $this->assertTrue($sent);
        $this->assertSame([1, 2], $this->deliveredSequences($reading));

        $this->artisan('fortune:celtic-redeliver')->assertExitCode(0);

        $this->assertSame(1, substr_count($this->sentText(), 'คำตอบของแม่หมอข้อที่ 2'), 'ลูกค้าต้องได้คำตอบครั้งเดียว');
    }

    #[DataProvider('smallTalkReplies')]
    public function test_a_small_talk_reply_leaves_the_unsent_answer_alone(string $platform, string $type): void
    {
        $reading = $this->readingWithAnUnsentSecondAnswer($platform);
        $this->aiReply = "[TYPE:{$type}] แม่หมออยู่ตรงนี้เสมอนะลูก ค่อย ๆ เล่าให้ฟังได้เลย ไม่ต้องรีบ";

        $this->customerSays($reading, 'ขอบคุณนะคะแม่หมอ ใจชื้นขึ้นเยอะเลย');

        $this->assertStringContainsString('แม่หมออยู่ตรงนี้เสมอนะลูก', $this->sentText(), 'คำตอบคุยเล่นต้องถึงลูกค้า');
        $this->assertSame([1], $this->deliveredSequences($reading), 'คุยเล่นไม่ใช่คำตอบข้อ 2 ห้ามหมายว่าส่งแล้ว');

        $unsent = $reading->celticQuestions()->where('sequence', 2)->first();
        $this->assertSame('กล่องแนะนำของข้อ 2', $unsent->suggestion_box, 'ห้ามเขียนทับกล่องแนะนำของข้ออื่น');
        $this->assertEquals([['label' => '1', 'text' => '1']], $unsent->suggestion_quick_replies);

        // คุยเล่นไม่กินสิทธิ์ ไม่ทิ้งแถว และลูกค้าถามต่อได้
        $this->assertSame(2, $reading->celticQuestions()->count());
        $this->assertSame(2, $reading->fresh()->celtic_questions_used);
        $this->assertSame(FortuneReading::STATUS_CELTIC_AWAITING_QUESTION, $reading->fresh()->conversation_status);

        // ตัวตามส่งยังเห็นข้อ 2 → ลูกค้าได้คำตอบที่จ่ายเงินแล้ว
        $this->assertStringNotContainsString('คำตอบของแม่หมอข้อที่ 2', $this->sentText());
        $this->artisan('fortune:celtic-redeliver')->assertExitCode(0);

        $this->assertSame(1, substr_count($this->sentText(), 'คำตอบของแม่หมอข้อที่ 2'));
        $this->assertSame([1, 2], $this->deliveredSequences($reading));
    }

    /** @return array<string, array{string, string}> */
    public static function smallTalkReplies(): array
    {
        return [
            'facebook ปลอบใจ' => ['facebook', 'B'],
            'facebook คุยสั้น' => ['facebook', 'C'],
            'line คุยสั้น' => ['line', 'C'],
            'line เล่าเรื่อง' => ['line', 'D'],
        ];
    }

    #[DataProvider('platforms')]
    public function test_a_real_answer_marks_only_its_own_row(string $platform): void
    {
        $reading = $this->readingWithAnUnsentSecondAnswer($platform);
        $this->aiReply = '[TYPE:A] คำทำนายข้อที่ 3 ของจริง '.str_repeat('ไพ่บอกว่างานใหม่กำลังเปิดทางให้ลูก ', 10)
            .'[NEXTQ]งานใหม่จะมาเดือนไหน|เจ้านายใหม่เป็นคนแบบไหน[/NEXTQ]';

        $this->customerSays($reading, 'งานใหม่จะได้ไหมคะ');

        $this->assertSame([1, 3], $this->deliveredSequences($reading), 'ส่งข้อ 3 สำเร็จ = หมายข้อ 3 เท่านั้น');
        $this->assertSame(3, $reading->fresh()->celtic_questions_used);
        $this->assertStringContainsString('เจ้านายใหม่เป็นคนแบบไหน', (string) $reading->celticQuestions()->where('sequence', 3)->value('suggestion_box'));
        $this->assertSame('กล่องแนะนำของข้อ 2', $reading->celticQuestions()->where('sequence', 2)->value('suggestion_box'));

        // พ้นอายุขั้นต่ำของ cron แล้ว ข้อ 3 ต้องไม่ถูกส่งซ้ำ · ข้อ 2 ถูกตามส่ง
        $this->travel(2)->minutes();
        $this->artisan('fortune:celtic-redeliver')->assertExitCode(0);

        $this->assertSame(1, substr_count($this->sentText(), 'คำทำนายข้อที่ 3 ของจริง'), 'ลูกค้าต้องได้คำตอบครั้งเดียว');
        $this->assertSame(1, substr_count($this->sentText(), 'คำตอบของแม่หมอข้อที่ 2'));
        $this->assertSame([1, 2, 3], $this->deliveredSequences($reading));
    }

    /** @return array<string, array{string}> */
    public static function platforms(): array
    {
        return ['facebook' => ['facebook'], 'line' => ['line']];
    }
}
