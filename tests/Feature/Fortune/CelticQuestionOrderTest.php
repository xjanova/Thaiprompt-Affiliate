<?php

namespace Tests\Feature\Fortune;

use App\Models\FortuneCelticQuestion;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Services\CelticCrossService;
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
 * เคยพลาด 2 จุด:
 *   - บริบทหัวข้อของคำถามถัดไปได้ 3 คำถามแรก แทน 3 คำถามล่าสุด
 *   - ส่งข้อความชวนถามต่อ (ไม่ใช่คำตอบ) แล้วคำตอบข้อแรกถูกหมายว่า "ส่งแล้ว" ทั้งที่ยังไม่ถึงลูกค้า
 */
class CelticQuestionOrderTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    private const UIDS = [
        'facebook' => '61550000000077',
        'line' => 'U1234567890abcdef1234567890abcdef',
    ];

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

        Http::fake(['*' => Http::response(['message_id' => 'm_1', 'recipient_id' => self::UIDS['facebook']], 200)]);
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

    /** @return array<string, array{string}> */
    public static function platforms(): array
    {
        return ['facebook' => ['facebook'], 'line' => ['line']];
    }
}
