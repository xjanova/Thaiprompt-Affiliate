<?php

namespace Tests\Feature;

use App\Jobs\GenerateJuntraFinaleJob;
use App\Models\FortuneReading;
use App\Models\JuntraFinale;
use App\Services\CelticCrossService;
use App\Services\Fortune\JuntraFinaleService;
use App\Services\FortuneAIService;
use App\Support\CelticFinaleMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Mockery;
use Tests\Concerns\BuildsJuntraFinaleSchema;
use Tests\TestCase;

/**
 * 🌟 /api/v1/juntra/server/fortune/finale — บทสรุปสุดท้าย (Grand Finale) ของห้องดูดวงเว็บจันทรา
 *
 * บอสอนุมัติ (2026-11-30): เว็บใช้ prompt ชุดเดียวกับบอท FB เท่านั้น เริ่มจาก Celtic 10 ใบ
 * เทสต์ชุดนี้หมุดไว้ 3 อย่าง: สัญญากับเว็บ · prompt เว็บ = prompt บอท · ข้อความ/การเรียก AI ของบอทไม่เปลี่ยน
 */
class JuntraFinaleApiTest extends TestCase
{
    use BuildsJuntraFinaleSchema;

    private const URL = '/api/v1/juntra/server/fortune/finale';

    /** @var array<int,array<int,mixed>> */
    private array $aiCalls = [];

    /** @var array<int,int|null> reading id ที่ forReading ได้รับ */
    private array $forReadingIds = [];

    /** คำตอบของ AI ปลอม — string หรือ Throwable */
    private string|\Throwable $aiReply = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildJuntraFinaleSchema();
        config(['services.juntra.server_client_ids' => []]);
        Cache::flush();
        Carbon::setTestNow('2026-11-30 10:00:00');

        $this->actAsClient('Juntra Chantra SSO');

        $this->aiReply = str_repeat('แม่หมอฟันธงว่าเรื่องนี้จบดี ', 20).'[END_SESSION]';

        $ai = Mockery::mock(FortuneAIService::class);
        $ai->shouldReceive('forReading')->andReturnUsing(function (FortuneReading $r) use ($ai) {
            $this->forReadingIds[] = $r->id;

            return $ai;
        });
        $ai->shouldReceive('generateWithRetryAndFallback')->andReturnUsing(function (...$args) {
            $this->aiCalls[] = $args;
            if ($this->aiReply instanceof \Throwable) {
                throw $this->aiReply;
            }

            return ['response' => $this->aiReply, 'tokens_used' => 1234, 'provider' => 'openai', 'model' => 'gpt-test'];
        });

        FinaleTestCelticCrossService::$fakeAi = $ai;
        $this->app->bind(CelticCrossService::class, fn () => new FinaleTestCelticCrossService);
    }

    protected function tearDown(): void
    {
        FinaleTestCelticCrossService::$fakeAi = null;
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ───────────────────────── สัญญากับเว็บ ─────────────────────────

    public function test_finale_is_queued_then_ready_with_the_summary_in_the_bot_frame(): void
    {
        Queue::fake();

        $res = $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'pending');

        $id = (string) $res->json('data.finale_id');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $id);
        Queue::assertPushedOn('tpix-default', GenerateJuntraFinaleJob::class);
        $this->assertCount(0, $this->aiCalls);

        $this->runQueuedFinale();

        $summary = trim(str_repeat('แม่หมอฟันธงว่าเรื่องนี้จบดี ', 20));
        $data = $this->withToken('server-token')->getJson(self::URL.'/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.summary', $summary)
            ->assertJsonPath('data.ai_provider', 'openai')
            ->assertJsonPath('data.ai_model', 'gpt-test')
            ->assertJsonPath('data.tokens_used', 1234)
            ->json('data');

        // กรอบเดียวกับบอท FB (ไม่มีบรรทัดชวนกลับมาดูใหม่ของ FB)
        $this->assertSame(rtrim(CelticFinaleMessage::wrap($summary, 'customer_said_done', 0, 0), "\n"), $data['message']);
        $this->assertStringStartsWith("💝 *เจ้าชะตาขอจบรอบนี้* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n🌟✨ *บทสรุปสุดท้ายจากแม่หมอจันทรา* ✨🌟", $data['message']);
        $this->assertStringEndsWith('💎 *ขอบคุณที่ไว้วางใจแม่หมอนะคะ*', $data['message']);

        $this->assertCount(1, $this->aiCalls);
        // ไม่สร้างบิล/คำถามของบอท (กันโผล่ในสถิติ แอดมิน cron ส่งซ้ำ)
        $this->assertSame(0, DB::table('fortune_readings')->count());
        $this->assertSame(0, DB::table('fortune_celtic_questions')->count());
        // ได้ผลแล้วไม่เก็บถาม-ตอบ/วันเกิดของลูกค้าไว้ต่อ
        $this->assertNull(JuntraFinale::query()->first()->payload);
    }

    public function test_time_expired_needs_the_room_minutes_and_shows_them(): void
    {
        $this->withToken('server-token')->postJson(self::URL, $this->payload(['reason' => 'time_expired']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('qa_minutes');

        $message = $this->withToken('server-token')
            ->postJson(self::URL, $this->payload(['reason' => 'time_expired', 'qa_minutes' => 20]))
            ->assertOk() // คิว sync ในเทสต์ = เสร็จในคำขอเดียว
            ->assertJsonPath('data.status', 'ready')
            ->json('data.message');

        $this->assertStringStartsWith("⏰ *ครบ 20 นาทีตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n", $message);
    }

    public function test_broken_requests_are_refused_before_any_ai_call(): void
    {
        $cards = $this->payload()['cards'];
        $dupPosition = $cards;
        $dupPosition[1]['position'] = 1;

        $cases = [
            'no user_ref' => ['user_ref' => null],
            'bad user_ref' => ['user_ref' => 'มีช่องว่าง ไทย'],
            'no reading_ref' => ['reading_ref' => null],
            'bad reason' => ['reason' => 'idle'],
            'nine cards' => ['cards' => array_slice($cards, 0, 9)],
            'duplicate position' => ['cards' => $dupPosition],
            'position out of range' => ['cards' => array_replace($cards, [9 => array_replace($cards[9], ['position' => 11])])],
            'no qa' => ['qa' => []],
            'qa without question' => ['qa' => [['q' => '', 'a' => 'x']]],
            'too many qa' => ['qa' => array_fill(0, 31, ['q' => 'ถาม', 'a' => 'ตอบ'])],
            'future birth date' => ['birth_date' => '2027-01-01'],
            'bad birth time' => ['birth_time' => '25:61'],
        ];

        foreach ($cases as $label => $override) {
            $this->withToken('server-token')->postJson(self::URL, $this->payload($override))
                ->assertStatus(422, $label);
        }

        $this->assertCount(0, $this->aiCalls);
        $this->assertSame(0, JuntraFinale::query()->count());
    }

    public function test_spreads_without_an_approved_finale_prompt_are_refused(): void
    {
        foreach (['year', 'love', 'kunsai', 'three'] as $spread) {
            $this->withToken('server-token')->postJson(self::URL, $this->payload([
                'spread_key' => $spread,
                'cards' => array_slice($this->payload()['cards'], 0, 3),
            ]))->assertStatus(422)->assertJsonPath('reason_code', 'finale_unsupported');
        }

        $this->assertCount(0, $this->aiCalls);
        $this->assertSame(0, JuntraFinale::query()->count());
    }

    public function test_a_repeated_request_gets_the_same_finale_without_calling_the_ai_again(): void
    {
        // ยังอยู่ในคิว → ยิงซ้ำได้ id เดิม ไม่ส่งงานเข้าคิวซ้ำ
        Queue::fake();
        $first = $this->withToken('server-token')->postJson(self::URL, $this->payload())->assertStatus(202)->json('data.finale_id');
        $again = $this->withToken('server-token')->postJson(self::URL, $this->payload())->assertStatus(202)->json('data.finale_id');
        $this->assertSame($first, $again);
        Queue::assertPushed(GenerateJuntraFinaleJob::class, 1);

        $this->runQueuedFinale();

        // เสร็จแล้ว → ยิงซ้ำได้ผลเดิมทันที (200) และ AI ถูกเรียกครั้งเดียว
        $this->withToken('server-token')->postJson(self::URL, $this->payload(['reason' => 'time_expired', 'qa_minutes' => 9]))
            ->assertOk()
            ->assertJsonPath('data.finale_id', $first)
            ->assertJsonPath('data.status', 'ready');
        $this->assertCount(1, $this->aiCalls);
        $this->assertSame(1, JuntraFinale::query()->count());

        // ห้องอื่นของลูกค้าคนเดิม = บทสรุปใหม่
        $other = $this->withToken('server-token')->postJson(self::URL, $this->payload(['reading_ref' => 'rd-556']))->json('data.finale_id');
        $this->assertNotSame($first, $other);
    }

    public function test_an_ai_failure_ends_failed_and_retries_are_capped(): void
    {
        $this->aiReply = new \RuntimeException('all keys exhausted sk-secret-123');

        $id = $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.summary', null)
            ->assertJsonPath('data.message', null)
            ->json('data.finale_id');

        // ข้อความ error ภายในไม่หลุดไปเว็บ
        $body = $this->withToken('server-token')->getJson(self::URL.'/'.$id)->assertOk()->getContent();
        $this->assertStringNotContainsString('sk-secret', $body);
        $this->assertSame('ai_failed', JuntraFinale::query()->first()->error_code);

        // ยิงซ้ำหลังล้ม = ลองใหม่ได้ จนครบ MAX_ATTEMPTS รอบ แล้วหยุดเรียก AI
        for ($i = 0; $i < JuntraFinale::MAX_ATTEMPTS + 2; $i++) {
            $this->withToken('server-token')->postJson(self::URL, $this->payload())->assertJsonPath('data.status', 'failed');
        }
        $this->assertCount(JuntraFinale::MAX_ATTEMPTS, $this->aiCalls);
        $this->assertSame(JuntraFinale::MAX_ATTEMPTS, JuntraFinale::query()->first()->attempts);
    }

    public function test_a_summary_shorter_than_the_bot_minimum_is_a_failure(): void
    {
        $this->aiReply = 'สั้นไป [END_SESSION]';

        $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');

        $this->assertSame('too_short', JuntraFinale::query()->first()->error_code);
    }

    public function test_a_finale_stuck_in_the_queue_turns_failed(): void
    {
        Queue::fake();
        $id = $this->withToken('server-token')->postJson(self::URL, $this->payload())->json('data.finale_id');

        Carbon::setTestNow(now()->addMinutes(JuntraFinale::STALE_AFTER_MINUTES + 1));
        $this->withToken('server-token')->getJson(self::URL.'/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');
        $this->assertSame('stale', JuntraFinale::query()->first()->error_code);
    }

    public function test_a_queue_outage_answers_503_so_the_web_retries_the_same_finale(): void
    {
        // คิวใช้ไม่ได้ (เช่น redis ล่ม) — Bus::dispatch โยน exception
        config(['queue.default' => 'broken', 'queue.connections.broken' => ['driver' => 'no-such-driver']]);

        // 503 (ไม่ใช่ 200 failed) — เว็บถือ 200 failed เป็นจบถาวรแล้วขอโทษลูกค้า แต่ 5xx = ยิงใหม่
        $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertStatus(503)
            ->assertJsonPath('reason_code', 'queue_unavailable')
            ->assertJsonMissingPath('data');
        $row = JuntraFinale::query()->sole();
        $this->assertSame(JuntraFinale::STATUS_FAILED, $row->status);
        $this->assertSame('queue_unavailable', $row->error_code);
        $this->assertSame(0, (int) $row->attempts);
        $id = $row->public_id;

        // ยิงซ้ำตอนคิวยังล่ม — ส่งเข้าคิวใหม่ไม่ได้อีก = 503 อีก (ไม่ใช่ 200 failed) · แถวเดิม attempts ยัง 0
        $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertStatus(503)
            ->assertJsonPath('reason_code', 'queue_unavailable');
        $row = JuntraFinale::query()->sole();
        $this->assertSame(JuntraFinale::STATUS_FAILED, $row->status);
        $this->assertSame('queue_unavailable', $row->error_code);
        $this->assertSame(0, (int) $row->attempts);

        // คิวกลับมา → ยิงซ้ำได้แถวเดิมเข้าคิวทันที (ไม่ต้องรอ stale 15 นาที)
        Queue::fake();
        $this->withToken('server-token')->postJson(self::URL, $this->payload())
            ->assertStatus(202)
            ->assertJsonPath('data.finale_id', $id)
            ->assertJsonPath('data.status', 'pending');
        Queue::assertPushedOn('tpix-default', GenerateJuntraFinaleJob::class);
        $this->assertSame(1, JuntraFinale::query()->count());
        $this->assertCount(0, $this->aiCalls);

        // งานในคิวเดินต่อจนได้ผลตามปกติ
        $this->runQueuedFinale();
        $this->withToken('server-token')->getJson(self::URL.'/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'ready');
        $this->assertSame(1, (int) JuntraFinale::query()->sole()->attempts);
    }

    public function test_another_client_cannot_read_the_finale(): void
    {
        Queue::fake();
        $id = $this->withToken('server-token')->postJson(self::URL, $this->payload())->json('data.finale_id');

        $this->actAsClient('Juntra staging');
        $this->withToken('server-token')->getJson(self::URL.'/'.$id)
            ->assertNotFound()
            ->assertJsonPath('reason_code', 'finale_not_found');

        // id ที่ไม่มีอยู่ / รูปแบบผิด
        $this->withToken('server-token')->getJson(self::URL.'/'.str_repeat('0', 32))->assertNotFound();
        $this->withToken('server-token')->getJson(self::URL.'/not-an-id')->assertNotFound();
    }

    public function test_the_lane_refuses_a_request_without_the_server_token(): void
    {
        $this->postJson(self::URL, [])->assertStatus(401);
        $this->getJson(self::URL.'/'.str_repeat('a', 32))->assertStatus(401);
    }

    public function test_card_names_must_match_the_bot_card_library(): void
    {
        $cards = $this->payload()['cards'];
        $cards[6]['name_en'] = 'The Unknown Card';
        $cards[6]['name_th'] = 'ไพ่ที่ไม่มีจริง';

        $this->withToken('server-token')->postJson(self::URL, $this->payload(['cards' => $cards]))
            ->assertStatus(422)
            ->assertJsonPath('reason_code', 'card_unknown')
            ->assertJsonPath('positions', [7]);

        $this->assertCount(0, $this->aiCalls);
    }

    public function test_all_bot_card_names_resolve_including_case_and_thai_fallback(): void
    {
        $cards = $this->payload()['cards'];
        $cards[0]['name_en'] = '  the fool ';      // ตัวพิมพ์/ช่องว่างต่างกัน
        $cards[1]['name_en'] = null;                 // ไม่มีชื่ออังกฤษ → จับด้วยชื่อไทย
        $cards[1]['card_name_th'] = 'นักมายากล';
        unset($cards[1]['name_th']);

        $resolved = app(JuntraFinaleService::class)->resolveCelticCards($cards);

        $this->assertSame([], $resolved['unknown']);
        $this->assertSame(range(1, 10), array_keys($resolved['cards']));
        $this->assertSame('The Fool', $resolved['cards'][1]['card_name_en']);
        $this->assertSame('The Magician', $resolved['cards'][2]['card_name_en']);
    }

    public function test_web_card_numbers_are_mapped_to_the_bot_positions_by_role(): void
    {
        // เว็บ: 3 รากฐาน · 4 อดีต · 5 เป้าหมาย — บอท: 3 เป้าหมาย · 4 รากฐาน · 5 อดีต
        $resolved = app(JuntraFinaleService::class)->resolveCelticCards($this->payload()['cards']);
        $byName = collect($resolved['cards'])->mapWithKeys(fn ($c, $pos) => [$c['card_name_en'] => [$pos, $c['position_name']]]);

        $this->assertSame([1, 'หัวใจของเรื่อง'], $byName['The Fool']);            // เว็บ 1 สถานการณ์ปัจจุบัน
        $this->assertSame([2, 'อุปสรรค'], $byName['The Magician']);              // เว็บ 2 สิ่งที่ขวางกั้น
        $this->assertSame([4, 'จิตใต้สำนึก / รากฐาน'], $byName['The High Priestess']); // เว็บ 3 รากฐานของเรื่อง
        $this->assertSame([5, 'อดีต'], $byName['The Empress']);                 // เว็บ 4 อดีตที่ผ่านมา
        $this->assertSame([3, 'จิตสำนึก / เป้าหมาย'], $byName['The Emperor']);   // เว็บ 5 เป้าหมาย / สิ่งที่อาจเกิด
        $this->assertSame([6, 'อนาคตอันใกล้'], $byName['The Lovers']);
        $this->assertSame([7, 'ตัวเจ้าชะตา'], $byName['The Chariot']);
        $this->assertSame([8, 'อิทธิพลภายนอก'], $byName['Strength']);
        $this->assertSame([9, 'ความหวัง & ความกลัว'], $byName['The Hermit']);
        $this->assertSame([10, 'ผลลัพธ์'], $byName['The Sun']);

        // ความหมายจากคลังของบอท ตามทิศที่เปิด (ใบเว็บ 3 กลับหัว)
        $this->assertTrue($resolved['cards'][4]['is_reversed']);
        $this->assertSame('ความหมายกลับหัวของนักบวชหญิง', $resolved['cards'][4]['meaning']);

        // และ prompt ที่ส่งจริงติดป้ายตำแหน่งตามบทบาท
        $this->withToken('server-token')->postJson(self::URL, $this->payload())->assertOk();
        $prompt = $this->aiCalls[0][0][0];
        $this->assertStringContainsString("ตำแหน่ง 4 [จิตใต้สำนึก / รากฐาน] — รากของเรื่อง สิ่งที่ฝังลึกในใจ\n  ไพ่: นักบวชหญิง (กลับหัว) (The High Priestess)", $prompt);
        $this->assertStringContainsString('ตำแหน่ง 10 [ผลลัพธ์]', $prompt);
    }

    // ───────────────────────── หมุด: prompt เว็บ = prompt บอท ─────────────────────────

    public function test_the_web_finale_sends_exactly_the_bot_prompt_and_ai_lane(): void
    {
        $payload = $this->payload();

        // บิลบอทจริง (บันทึก DB) ที่มีไพ่ + ถาม-ตอบ + วันเกิดชุดเดียวกับที่เว็บส่ง
        $cards = app(JuntraFinaleService::class)->resolveCelticCards($payload['cards'])['cards'];
        $bot = new FortuneReading([
            'bill_reference' => 'FTU-PARITY',
            'reading_type' => FortuneReading::READING_TYPE_CELTIC_CROSS,
            'platform' => 'facebook',
            'facebook_user_name' => $payload['customer_name'],
            'birth_date' => $payload['birth_date'],
            'conversation_state' => ['celtic_cards' => $cards],
        ]);
        $bot->save();
        foreach ($payload['qa'] as $i => $pair) {
            DB::table('fortune_celtic_questions')->insert([
                'fortune_reading_id' => $bot->id,
                'sequence' => $i + 1,
                'question' => $pair['q'],
                'response' => $pair['a'],
                'answered_at' => $pair['a'] === null ? null : now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->assertTrue(app(CelticCrossService::class)->generateGrandFinaleSummary($bot)['success']);
        $this->withToken('server-token')->postJson(self::URL, $payload)->assertOk()->assertJsonPath('data.status', 'ready');

        $this->assertCount(2, $this->aiCalls);
        [$botCall, $webCall] = $this->aiCalls;

        // prompt ทั้งก้อน (ไพ่ ถาม-ตอบ ข้อค้าง ผังดวงจากวันเกิด คลังความรู้ กฎ) ต้องตรงกันทุกตัวอักษร
        $this->assertSame($botCall[0], $webCall[0]);
        $this->assertStringContainsString('⏳ *คำถามที่เจ้าชะตาถามทิ้งไว้แต่ยังไม่ได้รับคำตอบ*', $webCall[0][0]);
        $this->assertStringContainsString('🌟 ผังดวงของเจ้าชะตา', $webCall[0][0]);

        // เลน AI เดียวกัน — ต่างกันแค่ป้ายงานใน log
        $this->assertSame(array_replace($botCall, [6 => null]), array_replace($webCall, [6 => null]));
        $this->assertSame("celtic_finale:{$bot->id}", $botCall[6]);
        $this->assertSame('jw_finale:celtic', $webCall[6]);
    }

    /**
     * เคส FTU-260904-S9843: ลูกค้าเรียกน้องหมาว่า "น้อง" — คำถามเรื่องหมาอยู่ข้อแรก แล้วคุยต่ออีก 3 ข้อ
     * บอทถึงบทสรุปพร้อมธงสัตว์เลี้ยง sticky ที่ปักไว้ระหว่างถามตอบ → บทสรุปมีบล็อก 🐾
     * เว็บไม่มีบิล/ตาราง แต่ prompt ต้องได้บล็อกเดียวกัน (ตรงกันทุกตัวอักษร) ไม่งั้น AI อ่านน้องหมาเป็นคน
     */
    public function test_the_web_finale_keeps_the_pet_subject_the_bot_locked_during_the_session(): void
    {
        $qa = [
            ['q' => 'น้องหมาหายออกจากบ้าน 3 วัน จะกลับมาไหม', 'a' => "คำทำนายเต็มของเว็บ\n\nน้องยังปลอดภัยดี"],
            ['q' => 'น้องจะปลอดภัยไหม', 'a' => 'ปลอดภัยค่ะ'],
            ['q' => 'ควรตามหาทางทิศไหน', 'a' => 'ทิศตะวันออกค่ะ'],
            ['q' => 'ต้องรออีกกี่วัน', 'a' => 'ราวเจ็ดวันค่ะ'],
            ['q' => 'น้องจะกลับมาเองไหม', 'a' => null],
        ];
        $payload = $this->payload(['qa' => $qa]);

        $cards = app(JuntraFinaleService::class)->resolveCelticCards($payload['cards'])['cards'];
        $bot = new FortuneReading([
            'bill_reference' => 'FTU-PET',
            'reading_type' => FortuneReading::READING_TYPE_CELTIC_CROSS,
            'platform' => 'facebook',
            'facebook_user_name' => $payload['customer_name'],
            'birth_date' => $payload['birth_date'],
            'conversation_state' => ['celtic_cards' => $cards],
        ]);
        $bot->save();

        // ระหว่างถามตอบ: บอทประกอบพรอมต์ของแต่ละข้อ (ปักธงลงบิลด้วยโค้ดจริง) แล้วค่อยบันทึกคำตอบ
        foreach ($qa as $i => $pair) {
            if ($pair['a'] !== null) {
                (new FinaleTestCelticCrossService)->botTurnSubjectBlock($bot->fresh(), $pair['q']);
            }
            DB::table('fortune_celtic_questions')->insert([
                'fortune_reading_id' => $bot->id,
                'sequence' => $i + 1,
                'question' => $pair['q'],
                'response' => $pair['a'],
                'answered_at' => $pair['a'] === null ? null : now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->assertSame('pet', $bot->fresh()->getConversationState('subject_kind'));

        $this->assertTrue(app(CelticCrossService::class)->generateGrandFinaleSummary($bot->fresh())['success']);
        $this->withToken('server-token')->postJson(self::URL, $payload)->assertOk()->assertJsonPath('data.status', 'ready');

        $this->assertCount(2, $this->aiCalls);
        [$botCall, $webCall] = $this->aiCalls;
        $this->assertStringContainsString('🐾 ตัวละครในคำถามนี้คือ *', $botCall[0][0]);
        $this->assertSame($botCall[0], $webCall[0]);
    }

    // ───────────────────────── หมุด: บอท FB/LINE ไม่เปลี่ยน ─────────────────────────

    /**
     * ค่าที่คาดหวังสร้างด้วยโค้ดเดิมของ CelticCrossConversationTrait::endCelticSession ก่อนแยก helper
     * (ยกมาทั้งก้อน — ถ้า helper เพี้ยนแม้ไบต์เดียว ข้อความที่ลูกค้า FB เห็นจะเปลี่ยน)
     */
    public function test_the_bot_closing_frame_is_byte_identical_to_before_the_refactor(): void
    {
        $grandFinale = "พาดหัวฟันธง\n\nย่อหน้าที่สอง";
        $maxQ = 5;
        $qaWindow = 15;

        foreach (['max_questions_reached', 'time_expired', 'customer_said_done', 'idle', 'ai_signal'] as $reason) {
            $reasonNotice = match ($reason) {
                'max_questions_reached' => '✅ *ครบ '.max(1, $maxQ)." คำถามตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
                'time_expired' => "⏰ *ครบ {$qaWindow} นาทีตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
                'customer_said_done' => "💝 *เจ้าชะตาขอจบรอบนี้* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
                default => '',
            };
            $before = $reasonNotice
                ."🌟✨ *บทสรุปสุดท้ายจากแม่หมอจันทรา* ✨🌟\n"
                ."👑 *VIP Master Reading*\n\n"
                .str_repeat('━', 17)."\n\n"
                .$grandFinale."\n\n"
                .str_repeat('━', 17)."\n\n"
                ."💎 *ขอบคุณที่ไว้วางใจแม่หมอนะคะ*\n";

            $this->assertSame($before, CelticFinaleMessage::wrap($grandFinale, $reason, $maxQ, $qaWindow), $reason);
        }

        // ตัวเลขเพดานคำถาม 0 (prod ไม่จำกัด) ยังแสดงเป็น 1 ตามเดิม
        $this->assertStringStartsWith('✅ *ครบ 1 คำถามตามกติกาแล้ว*', CelticFinaleMessage::wrap('x', 'max_questions_reached', 0, 15));
        $this->assertSame(
            "⏰ *ครบ 15 นาทีตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n🌟✨ *บทสรุปสุดท้ายจากแม่หมอจันทรา* ✨🌟\n👑 *VIP Master Reading*\n\n━━━━━━━━━━━━━━━━━\n\nบท\n\n━━━━━━━━━━━━━━━━━\n\n💎 *ขอบคุณที่ไว้วางใจแม่หมอนะคะ*\n",
            CelticFinaleMessage::wrap('บท', 'time_expired', 0, 15)
        );
    }

    /**
     * สิ่งที่บอทส่งให้ AI และเก็บลงบิล — ค่าที่คาดหวังจับจากโค้ดก่อน refactor (fixture ก่อน-หลังตรงกันทุกไบต์)
     */
    public function test_the_bot_grand_finale_call_and_bookkeeping_are_unchanged(): void
    {
        $cards = app(JuntraFinaleService::class)->resolveCelticCards($this->payload()['cards'])['cards'];
        $bot = new FortuneReading([
            'bill_reference' => 'FTU-PIN',
            'reading_type' => FortuneReading::READING_TYPE_CELTIC_CROSS,
            'conversation_state' => ['celtic_cards' => $cards],
            'tokens_used' => 100,
        ]);
        $bot->save();
        DB::table('fortune_celtic_questions')->insert([
            'fortune_reading_id' => $bot->id, 'sequence' => 1, 'question' => 'งานจะดีไหม',
            'response' => 'ดีค่ะ', 'answered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $result = app(CelticCrossService::class)->generateGrandFinaleSummary($bot);

        $summary = trim(str_repeat('แม่หมอฟันธงว่าเรื่องนี้จบดี ', 20));
        $this->assertSame(['success' => true, 'summary' => $summary, 'has_deep_link' => false, 'tokens_used' => 1234], $result);
        $this->assertSame([$bot->id], $this->forReadingIds);

        $call = $this->aiCalls[0];
        $this->assertCount(1, $call[0]);
        $this->assertNull($call[1]);                       // userProfile
        $this->assertNull($call[2]);                       // userPosts
        $this->assertSame('{questions}', $call[3]);        // promptTemplate (ไม่มีบิล 39 ลิงก์)
        $this->assertSame('deep', $call[4]);               // readingType
        $this->assertNull($call[5]);                       // birthDate
        $this->assertSame("celtic_finale:{$bot->id}", $call[6]);
        $this->assertSame('prediction', $call[7]);         // purpose (ค่าเริ่มต้น)
        $this->assertNull($call[8]);                       // modelOverrides (ไม่ใช่โหมดคุณไสย์)

        $fresh = FortuneReading::query()->find($bot->id);
        $this->assertSame(1334, $fresh->tokens_used);
        $this->assertSame($summary, $fresh->getConversationState('celtic_grand_finale_summary'));
        $this->assertSame('2026-11-30T10:00:00+07:00', $fresh->getConversationState('celtic_grand_finale_at'));

        // ตอบสั้นกว่า 200 ตัว = ล้มแบบเดิม (reason ai_failed) ไม่บันทึกอะไร
        $this->aiReply = 'สั้นไป';
        $failed = app(CelticCrossService::class)->generateGrandFinaleSummary($fresh);
        $this->assertFalse($failed['success']);
        $this->assertSame('ai_failed', $failed['reason']);
        $this->assertSame('AI Grand Finale ตอบสั้นเกินไป (6 chars)', $failed['error']);
        $this->assertSame(1334, FortuneReading::query()->find($bot->id)->tokens_used);
    }

    // ───────────────────────── ตัวช่วย ─────────────────────────

    private function actAsClient(string $name): void
    {
        $client = app(ClientRepository::class)->create(
            null,
            $name,
            'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback',
            'oauth_users'
        );
        Passport::actingAsClient($client, [], 'api-oauth');
    }

    /** รันงานที่ Queue::fake() เก็บไว้ (แทน worker) */
    private function runQueuedFinale(): void
    {
        Queue::pushed(GenerateJuntraFinaleJob::class)->each(
            fn (GenerateJuntraFinaleJob $job) => $job->handle(app(JuntraFinaleService::class))
        );
    }

    /**
     * คำขอแบบที่เว็บส่ง — ไพ่เลขใบของเว็บ 1-10 · qa ข้อแรก = คำถามตอนซื้อ + คำทำนายเต็มของเว็บ · ข้อท้ายยังไม่ได้คำตอบ
     *
     * @param  array<string,mixed>  $override
     * @return array<string,mixed>
     */
    private function payload(array $override = []): array
    {
        $cards = [];
        foreach ($this->finaleDeck as $i => [$en, $th]) {
            $cards[] = ['position' => $i + 1, 'name_en' => $en, 'name_th' => $th, 'reversed' => $i === 2 || $i === 7];
        }

        $base = [
            'user_ref' => 'u_1001',
            'reading_ref' => 'rd-555',
            'spread_key' => 'celtic',
            'reason' => 'customer_said_done',
            'persona' => 'maemor',
            'cards' => $cards,
            'qa' => [
                ['q' => 'ความรักกับแฟนคนนี้จะไปต่อไหม', 'a' => "คำทำนายเต็มของเว็บ ย่อหน้าแรก\n\nย่อหน้าที่สอง ไพ่บอกว่าจะไปต่อได้"],
                ['q' => 'เขาจะขอแต่งงานเมื่อไหร่', 'a' => 'ราวกลางปีหน้าค่ะ'],
                ['q' => "งานใหม่ที่สมัครไว้\nจะได้ไหม", 'a' => null],
            ],
            'birth_date' => '1990-05-14',
            'customer_name' => 'สมใจ',
        ];

        foreach ($override as $key => $value) {
            if ($value === null) {
                unset($base[$key]);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}

/**
 * CelticCrossService ที่ใช้ AI ปลอม — สลับผ่าน makeFinaleAiService() จุดเดียว (ตัวสร้าง prompt เป็นของจริงทั้งหมด)
 */
class FinaleTestCelticCrossService extends CelticCrossService
{
    public static ?FortuneAIService $fakeAi = null;

    protected function makeFinaleAiService(): FortuneAIService
    {
        return self::$fakeAi ?? parent::makeFinaleAiService();
    }

    /** สิ่งที่บอททำกับบิลตอนประกอบพรอมต์ของแต่ละข้อ (ปักธงสัตว์เลี้ยง sticky ลงบิลจริง) */
    public function botTurnSubjectBlock(FortuneReading $reading, string $question): string
    {
        return $this->buildSubjectSpeciesDirective($reading, $question);
    }
}
