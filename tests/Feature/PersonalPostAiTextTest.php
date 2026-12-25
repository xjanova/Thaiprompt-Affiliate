<?php

namespace Tests\Feature;

use App\Models\AiApiKey;
use App\Models\PersonalPostDraft;
use App\Models\Setting;
use App\Services\PersonalPost\PersonalPostPrepService;
use App\Services\PersonalPost\TrendSourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ขั้นตอนข้อความของโพสต์ส่วนตัว (เลือกหัวข้อ · บทความ · prompt ภาพ) ตรวจที่ระดับคำขอ HTTP จริง
 *
 * 🚨 เดิมทุกคำสั่งวิ่งผ่านบทแม่หมอจันทรา AI จึงปฏิเสธงานเขียนทุกงาน (prod 2026-11-12 ถึง 2026-12-25)
 *    ตัวปลอมด้านล่างตอบแบบเดียวกับ prod: เจอบทแม่หมอในคำขอเมื่อไหร่ = ปฏิเสธ
 */
class PersonalPostAiTextTest extends TestCase
{
    use RefreshDatabase;

    /** คำตอบจริงจาก prod (draft 176 และ log 2026-12-25 05:30:21) */
    private const REFUSAL_CAPTION = "แม่หมอช่วยเขียนโพสต์ข่าวให้ไม่ได้ แต่ถ้าคุณอยากดูแนวโน้มเรื่องงาน เงิน หรือความรัก บอกคำถามมาได้เลยนะ\n\nบอกวันเดือนปีเกิดให้หมอจันทราหน่อยได้ไหม จะได้ทำนายแม่นขึ้น 🎂";

    private const REFUSAL_IMAGE = 'แม่หมอช่วยเขียน image prompt ให้ไม่ได้ แต่ถ้าคุณอยากดูดวงเรื่องงานหรือการเงิน บอกวันเดือนปีเกิดกับคำถามมาได้เลย 🔮';

    private const GOOD_CAPTION = "⚽ เบซิคตัสกลับมาเป็นที่พูดถึงอีกแล้ว!\n\nเราเห็นคนไทยค้นหาชื่อนี้กันเยอะ เพราะทีมดังจากตุรกีมีแมตช์ใหญ่ในถ้วยยุโรปคืนนี้ แฟนบอลเลยตามข่าวกันคึกคัก\n\nใครเชียร์ทีมไหน คอมเมนต์บอกกันหน่อย\n\n#ฟุตบอล #เบซิคตัส #Besiktas #บอลยุโรป";

    private const SCENE = 'Packed Istanbul football stadium at night, players in black and white striped kits sprinting toward the goal, bright floodlights, waving scarves';

    /** @var array<int, Request> */
    private array $textRequests = [];

    /** @var array<int, string> prompt ที่ส่งไปสร้างภาพ (แต่ละใบเสียเงิน) */
    private array $imagePrompts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-25 05:30:00');
        Http::preventStrayRequests();
        Setting::set(PersonalPostPrepService::SETTING_TEXT_PROVIDER, 'openai');
    }

    protected function tearDown(): void
    {
        foreach (PersonalPostDraft::whereNotNull('image_path')->pluck('image_path') as $path) {
            @unlink(storage_path('app/public/'.$path));
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function key(string $provider, string $purpose, string $secret, int $priority = 10): AiApiKey
    {
        $key = AiApiKey::create([
            'name' => $secret, 'provider' => $provider, 'api_key' => $secret, 'is_active' => true,
            'priority' => $priority, 'purpose' => $purpose,
        ]);
        $key->forceFill(['last_test_passed_at' => now()])->save();

        return $key;
    }

    private function draft(array $attributes = []): PersonalPostDraft
    {
        return PersonalPostDraft::create($attributes + [
            'post_date' => now()->toDateString(), 'slot' => 4, 'source_type' => 'google_trend',
            'topic' => 'เบซิคตัส', 'source_title' => 'เบซิคตัส',
            'news_context' => [['title' => 'เบซิคตัส เปิดบ้านรับทีมดังจากอังกฤษ คืนนี้', 'source' => 'ข่าวกีฬา']],
            'status' => PersonalPostDraft::STATUS_DRAFT,
        ]);
    }

    /**
     * OpenAI ปลอม — ตอบตามบทบาทใน instructions เหมือนโมเดลจริง
     *
     * @param  array<string, string|int>  $override  คำตอบเฉพาะขั้น (pick|caption|image) — ตัวเลข = HTTP status ที่ล้ม
     */
    private function fakeOpenAi(array $override = []): void
    {
        Http::fake([
            'api.openai.com/v1/responses' => function (Request $request) use ($override) {
                $this->textRequests[] = $request;
                $prompt = (string) $request['input'];
                $step = match (true) {
                    str_contains($prompt, '{"picks":') => 'pick',
                    str_contains($prompt, 'image generation prompt') => 'image',
                    default => 'caption',
                };
                $asFortuneTeller = str_contains($request['instructions'].$prompt, 'แม่หมอ');
                $answer = $override[$step] ?? match (true) {
                    $asFortuneTeller => $step === 'image' ? self::REFUSAL_IMAGE : self::REFUSAL_CAPTION,
                    $step === 'pick' => '{"picks":[{"index":0,"topic":"เบซิคตัสลงสนามคืนนี้"},{"index":1,"topic":"สมุดจดรหัสผ่านขายดี"}]}',
                    $step === 'image' => self::SCENE,
                    default => self::GOOD_CAPTION,
                };

                return is_int($answer)
                    ? Http::response(['error' => ['message' => 'boom']], $answer)
                    : Http::response($this->openAiAnswer($answer));
            },
            'api.openai.com/v1/images/generations' => function (Request $request) {
                $this->imagePrompts[] = (string) $request['prompt'];

                return Http::response(['data' => [['b64_json' => base64_encode(str_repeat('P', 2048))]]]);
            },
        ]);
    }

    private function openAiAnswer(string $text): array
    {
        return [
            'status' => 'completed',
            'output' => [
                ['type' => 'reasoning', 'summary' => []],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]],
            ],
            'usage' => ['input_tokens' => 700, 'output_tokens' => 300],
        ];
    }

    public function test_thai_topics_get_picked_written_and_drawn_as_a_real_english_scene(): void
    {
        $key = $this->key('openai', 'prediction', 'sk-writer');
        $this->fakeOpenAi();
        $this->mock(TrendSourceService::class)->shouldReceive('candidates')->andReturn([
            ['source_type' => 'google_trend', 'title' => 'เบซิคตัส', 'url' => null, 'source_name' => 'ข่าวกีฬา', 'traffic' => '500+',
                'headlines' => [['title' => 'เบซิคตัส เปิดบ้านคืนนี้', 'source' => 'ข่าวกีฬา']]],
            ['source_type' => 'tech_news', 'title' => 'สมุดจด Password กำลังเป็นสินค้าขายดีในญี่ปุ่น', 'url' => null, 'source_name' => 'Blognone', 'traffic' => null,
                'headlines' => [['title' => 'สมุดจด Password กำลังเป็นสินค้าขายดีในญี่ปุ่น', 'source' => 'Blognone']]],
        ]);

        app(PersonalPostPrepService::class)->prepareDay(now());

        $first = PersonalPostDraft::where('slot', 1)->firstOrFail();
        // หัวข้อมาจาก JSON ของ AI ไม่ใช่ลำดับตายตัว (ลำดับตายตัวจะเอาข่าวเทคขึ้นก่อน)
        $this->assertSame('เบซิคตัสลงสนามคืนนี้', $first->topic);
        $this->assertSame(self::GOOD_CAPTION, $first->caption);
        $this->assertSame('openai', $first->text_provider);
        $this->assertSame(PersonalPostDraft::STATUS_READY, $first->status);
        $this->assertStringStartsWith(self::SCENE, $first->image_prompt);
        $this->assertStringStartsWith(self::SCENE, $this->imagePrompts[0]);

        $this->assertCount(5, $this->textRequests, 'เลือกหัวข้อ 1 + บทความ 2 + prompt ภาพ 2');
        foreach ($this->textRequests as $request) {
            $this->assertStringNotContainsString('แม่หมอ', $request->body().json_encode($request->data(), JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('ทำนาย', $request['instructions'].$request['input']);
        }
        $this->assertSame(5, $key->usageLogs()->where('is_success', true)->count(), 'ต้องลงยอดใช้คีย์ทุกครั้ง');
    }

    /**
     * @return array<string, array{0: string|int}>
     */
    public static function unusableImageAnswers(): array
    {
        return [
            'ปฏิเสธเป็นภาษาไทย' => [self::REFUSAL_IMAGE],
            'คีย์ล้มทุกตัว' => [500],
        ];
    }

    #[DataProvider('unusableImageAnswers')]
    public function test_fallback_image_prompt_keeps_the_thai_subject(string|int $answer): void
    {
        $this->key('openai', 'prediction', 'sk-writer');
        $this->fakeOpenAi(['image' => $answer]);
        $draft = $this->draft();

        $this->assertTrue(app(PersonalPostPrepService::class)->generate($draft));

        $this->assertCount(1, $this->imagePrompts);
        $this->assertStringContainsString('"เบซิคตัส"', $this->imagePrompts[0]);
        $this->assertStringContainsString('เบซิคตัส เปิดบ้านรับทีมดังจากอังกฤษ คืนนี้', $this->imagePrompts[0]);
        $this->assertStringNotContainsString('inspired by:', $this->imagePrompts[0]);
        $this->assertStringNotContainsString('แม่หมอ', $this->imagePrompts[0]);
        $this->assertSame($this->imagePrompts[0], $draft->fresh()->image_prompt);
    }

    public function test_image_prompt_skips_preamble_and_thai_lines(): void
    {
        $this->key('openai', 'prediction', 'sk-writer');
        $this->fakeOpenAi(['image' => "Here is the image generation prompt for your post:\nภาพสนามฟุตบอลตอนกลางคืนพร้อมแฟนบอล\n**Prompt:** \"".self::SCENE.'"']);
        $draft = $this->draft();

        app(PersonalPostPrepService::class)->generate($draft);

        $this->assertStringStartsWith(self::SCENE.' Square 1:1', $this->imagePrompts[0]);
    }

    public function test_refused_caption_fails_the_slot_and_buys_no_image(): void
    {
        $this->key('openai', 'prediction', 'sk-writer');
        $this->fakeOpenAi(['caption' => self::REFUSAL_CAPTION]);
        $draft = $this->draft();

        $this->assertFalse(app(PersonalPostPrepService::class)->generate($draft));

        $this->assertSame(PersonalPostDraft::STATUS_FAILED, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->caption);
        $this->assertSame([], $this->imagePrompts, 'บทความใช้ไม่ได้ต้องไม่เสียค่าภาพ');
    }

    public function test_slot_without_topic_asks_nothing(): void
    {
        $this->key('openai', 'prediction', 'sk-writer');
        $this->fakeOpenAi();
        $draft = $this->draft(['topic' => null, 'source_title' => null, 'news_context' => null]);

        $this->assertFalse(app(PersonalPostPrepService::class)->generate($draft));

        Http::assertNothingSent();
    }

    /**
     * คีย์สงวนของบอทดูดวงห้ามถูกหยิบ · คีย์ล้มข้ามไปค่ายสำรองโดยไม่ทำให้คีย์ที่บอทใช้ร่วมถูกพัก
     */
    public function test_reserved_keys_are_never_used_and_failures_do_not_bench_shared_keys(): void
    {
        foreach (['sensitive', 'prediction_celtic', 'prediction_deep', 'chat_paid', 'tts'] as $purpose) {
            $this->key('openai', $purpose, "sk-{$purpose}", 100);
        }
        $shared = $this->key('openai', 'prediction', 'sk-shared');
        $this->key('gemini', 'chat', 'gm-chat');

        $sent = [];
        Http::fake([
            'api.openai.com/*' => function (Request $request) use (&$sent) {
                $sent[] = $request->header('Authorization')[0];

                // ตัดจบกลางคัน = บทความขาดท่อน ต้องไม่ถูกใช้
                return Http::response(['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens'],
                    'output' => [['content' => [['type' => 'output_text', 'text' => 'บทความที่ขาดกลาง']]]]]);
            },
            'generativelanguage.googleapis.com/*' => function (Request $request) use (&$sent) {
                $sent[] = $request->header('x-goog-api-key')[0];

                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
                    ['text' => 'คิดก่อนตอบ', 'thought' => true], ['text' => self::GOOD_CAPTION],
                ]]]]]);
            },
        ]);
        $draft = $this->draft();

        app(PersonalPostPrepService::class)->generate($draft, image: false);

        $this->assertSame(['Bearer sk-shared', 'gm-chat'], array_slice($sent, 0, 2));
        $this->assertSame(self::GOOD_CAPTION, $draft->fresh()->caption);
        $this->assertSame('gemini', $draft->fresh()->text_provider);
        $this->assertNull($shared->fresh()->disabled_until);
        $this->assertSame(0, (int) $shared->fresh()->consecutive_errors);
    }
}
