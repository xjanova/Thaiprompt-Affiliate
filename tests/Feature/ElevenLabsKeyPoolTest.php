<?php

namespace Tests\Feature;

use App\Models\AiApiKey;
use App\Models\AiApiKeySetting;
use App\Models\FortuneTellingSetting;
use App\Models\FortuneVoiceUsage;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiApiKeyPoolService;
use App\Services\ApiKeyCreditService;
use App\Services\Fortune\FortuneCharacterVoiceService;
use App\Services\Stt\ElevenLabsScribeProvider;
use App\Services\Tts\ElevenLabsKeyPool;
use App\Services\Tts\ElevenLabsTtsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 🔁 (2026-12-26) ElevenLabs หลายบัญชีหมุนผ่าน AI Key Pool — โหมดวน สลับบัญชี ไม่จ่ายซ้ำ เครดิต หน้าแอดมิน
 */
class ElevenLabsKeyPoolTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> คีย์ที่ถูกยิง TTS/STT ตามลำดับ */
    private array $used = [];

    /** @var array<string, callable|array> คำตอบเฉพาะคีย์: ['quota' | 'invalid' | ...] */
    private array $answers = [];

    /** @var array<string, int> เครดิตเหลือที่ค่ายตอบต่อคีย์ */
    private array $balance = [];

    /** @var array<string, string> คีย์ → บัญชี */
    private array $account = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
        FortuneTellingSetting::clearSettingsCache();
        AiApiKey::query()->forceDelete();

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $key = $request->header('xi-api-key')[0] ?? '';

            if (str_starts_with($path, '/v1/text-to-speech/') || $path === '/v1/speech-to-text') {
                $this->used[] = $key;
                $answer = $this->answers[$key] ?? null;
                if ($answer === 'timeout') {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }
                if (is_array($answer)) {
                    return Http::response(['detail' => ['status' => $answer[1], 'message' => $answer[2] ?? 'x '.$key]], $answer[0]);
                }

                return $path === '/v1/speech-to-text'
                    ? Http::response(['text' => 'สวัสดี', 'language_code' => 'th', 'words' => [['text' => 'สวัสดี', 'start' => 0, 'end' => 1.5, 'type' => 'word']]])
                    : Http::response(str_repeat("\xFF\xFB\x90\x00", 400), 200, ['Content-Type' => 'audio/mpeg']);
            }
            if (($this->answers[$key] ?? null) === 'dead') {
                return Http::response(['detail' => ['status' => 'invalid_api_key', 'message' => 'Invalid API key '.$key]], 401);
            }

            return match ($path) {
                '/v1/user/subscription' => Http::response(['tier' => 'creator', 'character_count' => 10000 - ($this->balance[$key] ?? 9000), 'character_limit' => 10000, 'next_character_count_reset_unix' => now()->addDays(9)->timestamp]),
                '/v1/user' => Http::response(['user_id' => $this->account[$key] ?? 'user-'.$key]),
                '/v1/voices' => Http::response(['voices' => array_merge(
                    [['voice_id' => 'SharedVoice000000001', 'name' => 'Shared', 'labels' => ['gender' => 'female']]],
                    $key === $this->secret('a') ? [['voice_id' => 'OnlyInA0000000000001', 'name' => 'OnlyA', 'labels' => ['gender' => 'female']]] : [],
                )]),
                '/api/v1/key' => Http::response(['data' => ['limit' => 10, 'limit_remaining' => 7.5]]),
                '/user/balance' => Http::response(['is_available' => true, 'balance_infos' => [['currency' => 'USD', 'total_balance' => '4.20']]]),
                default => Http::response('down', 503),
            };
        });
    }

    protected function tearDown(): void
    {
        FortuneTellingSetting::clearSettingsCache();
        parent::tearDown();
    }

    private function secret(string $id): string
    {
        return 'sk_'.str_repeat($id, 30);
    }

    private function key(string $id, array $extra = []): AiApiKey
    {
        return AiApiKey::create($extra + [
            'name' => 'บัญชี '.strtoupper($id), 'provider' => 'elevenlabs', 'api_key' => $this->secret($id),
            'is_active' => true, 'priority' => 50, 'last_test_passed_at' => now(),
        ]);
    }

    private function mode(string $mode): void
    {
        AiApiKeySetting::updateForProvider('elevenlabs', ['rotation_mode' => $mode]);
    }

    private function speak(string $text = 'สวัสดีค่ะ', string $voice = 'SharedVoice000000001'): array
    {
        $out = storage_path('app/tmp-voice/pool-'.uniqid().'.mp3');
        $result = (new ElevenLabsTtsProvider(FortuneTellingSetting::getGlobalSettings()))->synthesize($text, ['voice' => $voice, 'output_path' => $out]);
        @unlink($out);

        return $result;
    }

    /** ลำดับบัญชีที่ใช้ เช่น 'abca' */
    private function order(): string
    {
        return implode('', array_map(fn ($k) => $k[3], $this->used));
    }

    // ───────── โหมดวน ─────────

    public function test_round_robin_walks_every_account_in_turn(): void
    {
        $this->key('a');
        $this->key('b');
        $this->key('c');
        foreach (range(1, 5) as $_) {
            $this->assertTrue($this->speak()['success']);
        }
        $this->assertSame('abcab', $this->order());
    }

    public function test_failover_stays_on_the_main_account_but_priority_shares_equal_ones(): void
    {
        $this->key('a', ['priority' => 10]);
        $this->key('b', ['priority' => 90]);
        $this->key('c', ['priority' => 90]);

        $this->mode('failover');
        $this->speak();
        $this->speak();
        $this->assertSame('bb', $this->order());

        $this->used = [];
        $this->mode('priority');
        $this->travel(5)->seconds();
        $this->speak();
        $this->travel(5)->seconds();
        $this->speak();
        $this->assertSame('cb', $this->order(), 'ความสำคัญเท่ากันสลับตัวที่พักนานกว่า ไม่ลงไปใช้ตัวความสำคัญต่ำ');
    }

    public function test_least_used_picks_the_smallest_total_today_and_ignores_yesterday(): void
    {
        $this->mode('least_used');
        $this->key('a', ['tokens_used_today' => 500, 'tokens_reset_date' => now()->toDateString()]);
        $this->key('b', ['tokens_used_today' => 9999, 'tokens_reset_date' => now()->subDay()->toDateString()]);

        $this->speak();
        $this->assertSame('b', $this->order(), 'ยอดของเมื่อวานไม่นับ');
    }

    public function test_paused_disabled_or_over_limit_accounts_are_skipped(): void
    {
        $this->key('a', ['disabled_until' => now()->addHour()]);
        $this->key('b', ['is_active' => false]);
        $this->key('c', ['tokens_limit_daily' => 100, 'tokens_used_today' => 100, 'tokens_reset_date' => now()->toDateString()]);
        $this->key('d', ['last_test_passed_at' => null]);
        $this->key('e');

        $this->speak();
        $this->speak();
        $this->assertSame('ee', $this->order());
    }

    // ───────── สลับบัญชีกลางคำขอ ─────────

    public function test_out_of_credit_account_hands_over_in_the_same_request_and_goes_last_next_time(): void
    {
        $a = $this->key('a');
        $b = $this->key('b');
        $this->answers[$this->secret('a')] = [401, 'quota_exceeded', 'You have 0 credits remaining, while 9 credits are required'];

        $result = $this->speak();
        $this->assertTrue($result['success']);
        $this->assertSame($b->id, $result['key_id']);
        $this->assertSame('ab', $this->order());

        $a->refresh();
        $this->assertFalse($a->is_critical, 'เครดิตหมดไม่ใช่คีย์เสีย แม้ค่ายตอบ 401 เหมือนกัน');
        $this->assertSame(0, ApiKeyCreditService::stored($a)['balance']);

        $this->used = [];
        $this->speak();
        $this->speak();
        $this->assertSame('bb', $this->order(), 'ไม่เสียเวลาลองบัญชีที่รู้ว่าเครดิตหมด');
    }

    public function test_invalid_key_is_locked_and_the_next_account_serves(): void
    {
        $a = $this->key('a');
        $this->key('b');
        $this->answers[$this->secret('a')] = [401, 'invalid_api_key'];

        $this->assertTrue($this->speak()['success']);
        $a->refresh();
        $this->assertTrue($a->is_critical);
        $this->assertStringNotContainsString($this->secret('a'), $a->last_error.json_encode($a->usageLogs()->pluck('error_message')));
    }

    public function test_missing_voice_or_busy_account_is_passed_over_without_punishment(): void
    {
        $a = $this->key('a');
        $this->key('b');
        foreach ([[404, 'voice_not_found'], [429, 'too_many_concurrent_requests']] as $answer) {
            Cache::flush();
            $this->used = [];
            $this->answers[$this->secret('a')] = $answer;
            $this->assertTrue($this->speak()['success']);
            $this->assertSame('ab', $this->order());
            $this->speak();
            $this->assertSame('abb', $this->order());
            $this->assertTrue($a->fresh()->isAvailable());
        }
    }

    public function test_timeout_and_server_error_are_never_sent_to_a_second_account(): void
    {
        $this->key('a');
        $this->key('b');
        foreach (['timeout', [500, 'internal']] as $answer) {
            Cache::flush();
            $this->used = [];
            $this->answers[$this->secret('a')] = $answer;
            $this->assertFalse($this->speak()['success']);
            $this->assertSame('a', $this->order(), 'อาจคิดเงินไปแล้ว ห้ามสั่งซ้ำ');
        }
        $this->assertSame(0, app(AiApiKeyPoolService::class)->getKeyInflight('elevenlabs', AiApiKey::first()->id));
    }

    public function test_every_account_refused_returns_one_clear_error(): void
    {
        $this->key('a');
        $this->key('b');
        $this->answers = [$this->secret('a') => [401, 'quota_exceeded'], $this->secret('b') => [401, 'quota_exceeded']];

        $result = $this->speak();
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('โควต้า', $result['error']);
        $this->assertArrayNotHasKey('try_next', $result);
    }

    public function test_transcription_shares_the_pool_and_hands_over_too(): void
    {
        $this->key('a');
        $this->key('b');
        $this->answers[$this->secret('a')] = [401, 'missing_permissions'];
        $file = tempnam(sys_get_temp_dir(), 'stt');
        file_put_contents($file, 'audio');

        $provider = new ElevenLabsScribeProvider(FortuneTellingSetting::getGlobalSettings());
        $this->assertTrue($provider->isAvailable());
        $this->assertSame('สวัสดี', $provider->transcribe($file)['text']);
        $provider->transcribe($file);
        $this->assertSame('abb', $this->order());
        @unlink($file);
    }

    public function test_character_voice_records_which_account_was_used(): void
    {
        $key = $this->key('a');
        $result = (new FortuneCharacterVoiceService)->request('maemor', 'ทดสอบการบันทึกบัญชี', 'sample', 'SharedVoice000000001');

        $this->assertTrue($result['success'], (string) $result['error']);
        $this->assertSame($key->id, FortuneVoiceUsage::latest('id')->first()->meta['key_id']);
    }

    // ───────── ตัวนับ ─────────

    public function test_counters_add_up_within_a_day_and_reset_on_a_new_day_and_month(): void
    {
        $key = $this->key('a');
        $this->travelTo(now()->startOfMonth()->addDays(10));
        $key->recordUsage(100, 0);
        $key->recordUsage(50, 0);
        $key->refresh();
        $this->assertSame([150, 2, 150], [$key->tokens_used_today, $key->requests_today, $key->tokens_used_month]);

        $this->travel(1)->days();
        $key->recordUsage(10, 0);
        $key->refresh();
        $this->assertSame([10, 1, 160], [$key->tokens_used_today, $key->requests_today, $key->tokens_used_month]);

        $this->travel(40)->days();
        app(AiApiKeyPoolService::class)->resetStaleCounters();
        $key->refresh();
        $this->assertSame([0, 0, 0, 160], [$key->tokens_used_today, $key->requests_today, $key->tokens_used_month, $key->tokens_used_total]);
    }

    public function test_voice_key_never_answers_chat(): void
    {
        $key = $this->key('a', ['purpose' => 'chat', 'priority' => 100]);
        $this->assertSame('tts', $key->purpose);
        $this->assertNotSame('elevenlabs', FortuneTellingSetting::getGlobalSettings()->getActualAIProvider());
    }

    public function test_enabling_a_locked_key_really_puts_it_back(): void
    {
        $key = $this->key('a', ['is_active' => false, 'is_critical' => true]);
        app(AiApiKeyPoolService::class)->toggleKey($key->id);
        $this->speak();
        $this->assertSame('a', $this->order());
    }

    // ───────── เครดิต + พร้อมขาย ─────────

    public function test_ready_while_any_account_has_credit_and_sums_distinct_accounts(): void
    {
        $this->key('a');
        $this->key('b');
        $this->key('c');
        $this->balance = [$this->secret('a') => 0, $this->secret('b') => 3000, $this->secret('c') => 3000];
        $this->account = [$this->secret('b') => 'same', $this->secret('c') => 'same'];

        $this->assertSame(['ready' => true, 'reason' => null, 'account_chars_left' => 3000], (new FortuneCharacterVoiceService)->readiness());

        $this->balance = array_fill_keys(array_keys($this->balance), 0);
        $this->travel(6)->minutes();
        $this->assertSame('no_credits', (new FortuneCharacterVoiceService)->readiness()['reason']);

        AiApiKey::query()->update(['is_active' => false]);
        $this->assertSame('no_key', (new FortuneCharacterVoiceService)->readiness()['reason']);
    }

    public function test_success_beyond_the_plan_balance_proves_top_up_money_until_refused(): void
    {
        $key = $this->key('a');
        $this->balance[$this->secret('a')] = 0;
        $this->assertFalse((new FortuneCharacterVoiceService)->readiness()['ready']);

        $this->speak();
        $this->assertTrue((new FortuneCharacterVoiceService)->readiness()['ready'], 'สร้างเสียงได้จริงทั้งที่แพ็กเหลือ 0 = มียอดเติมเงิน');

        $this->answers[$this->secret('a')] = [401, 'quota_exceeded'];
        $this->speak();
        $this->assertFalse((new FortuneCharacterVoiceService)->readiness()['ready']);
        $this->assertSame(0, ApiKeyCreditService::stored($key->fresh())['balance']);
    }

    public function test_credit_endpoint_reports_each_vendor_and_says_so_when_it_cannot(): void
    {
        $this->withoutMiddleware();
        $make = fn ($provider) => AiApiKey::create(['name' => $provider, 'provider' => $provider, 'api_key' => 'key-'.$provider.'-123456', 'purpose' => 'chat', 'is_active' => true]);

        $this->postJson('/admin/ai-api-keys/'.$this->key('a')->id.'/credits')->assertOk()->assertJsonPath('data.text', '9,000 / 10,000 เครดิต')->assertJsonPath('data.percent', 90);
        $this->postJson('/admin/ai-api-keys/'.$make('openrouter')->id.'/credits')->assertJsonPath('data.text', '$7.50 / $10.00');
        $this->postJson('/admin/ai-api-keys/'.$make('deepseek')->id.'/credits')->assertJsonPath('data.text', '$4.20');
        $this->postJson('/admin/ai-api-keys/'.$make('openai')->id.'/credits')->assertJsonPath('success', false)->assertJsonPath('data.supported', false)->assertJsonPath('data.text', null);
    }

    // ───────── หน้าแอดมิน ─────────

    public function test_admin_adds_accounts_from_the_voice_page(): void
    {
        $this->withoutMiddleware();
        $url = '/admin/fortune/character-voices/keys';

        $this->post($url, ['name' => 'หลัก', 'elevenlabs_api_key' => $this->secret('a')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $key = AiApiKey::forProvider('elevenlabs')->sole();
        $this->assertSame([$this->secret('a'), 'tts', true], [$key->api_key, $key->purpose, $key->isAvailable()]);

        // ซ้ำ / คีย์ผิด / รูปแบบผิด = ไม่เพิ่ม และไม่พาคีย์กลับไปที่ session
        $this->answers[$this->secret('x')] = 'dead';
        foreach ([$this->secret('a'), $this->secret('x'), 'bad key!'] as $bad) {
            $this->post($url, ['name' => 'n', 'elevenlabs_api_key' => $bad])->assertSessionHasErrors('elevenlabs_api_key');
            $this->assertNull(session()->getOldInput('elevenlabs_api_key'));
            $this->assertStringNotContainsString($bad, json_encode(session('errors')->getMessages()));
        }
        $this->assertSame(1, AiApiKey::forProvider('elevenlabs')->count());

        // คนละคีย์แต่บัญชีเดียวกัน = เพิ่มได้ แต่บอกว่าเครดิตไม่ได้เพิ่ม
        $this->account = [$this->secret('b') => 'user-'.$this->secret('a')];
        $this->post($url, ['elevenlabs_api_key' => $this->secret('b')]);
        $this->assertStringContainsString('บัญชีเดียวกับ', session('success'));
    }

    public function test_replacing_a_key_with_a_rejected_one_keeps_the_old_key(): void
    {
        $this->withoutMiddleware();
        $key = $this->key('a');
        $this->answers[$this->secret('x')] = 'dead';

        $this->putJson('/admin/ai-api-keys/'.$key->id, ['name' => 'ใหม่', 'api_key' => $this->secret('x')])
            ->assertStatus(422)->assertJsonPath('api_key_rejected', true);
        $this->assertSame($this->secret('a'), $key->fresh()->api_key);
        $this->postJson('/admin/ai-api-keys/'.$key->id.'/test')->assertOk()->assertJsonPath('success', true);
    }

    public function test_pages_render_pool_credits_and_voice_gaps(): void
    {
        $a = $this->key('a');
        $this->key('b');
        app(ApiKeyCreditService::class)->refresh($a);
        (new FortuneCharacterVoiceService)->selectVoice('maemor', 'OnlyInA0000000000001');
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin'])->save();
        $this->withoutMiddleware()->actingAs($admin);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $layouts = sys_get_temp_dir().'/el-layout-'.getmypid();
        @mkdir($layouts.'/layouts', 0777, true);
        foreach (['admin-v4', 'admin-royal'] as $layout) {
            file_put_contents("$layouts/layouts/$layout.blade.php", "@yield('content')\n@stack('scripts')");
        }
        view()->getFinder()->prependLocation($layouts);
        view()->getFinder()->flush();

        $voice = $this->get('/admin/fortune/character-voices')->assertOk()
            ->assertSee('บัญชี A')->assertSee('คิวถัดไป')->assertSee('ไม่มีใน "บัญชี B"', false)->assertSee('elevenLabsPool()', false);
        $provider = $this->get('/admin/ai-api-keys/provider/elevenlabs')->assertOk()->assertSee('9,000 / 10,000 เครดิต')->assertSee('หน้าเสียงตัวละคร');
        $index = $this->get('/admin/ai-api-keys')->assertOk()->assertSee('9,000 / 10,000 เครดิต');
        $this->get('/admin/ai-api-keys/create/elevenlabs')->assertOk();
        foreach ([$voice, $provider, $index] as $page) {
            $page->assertDontSee($this->secret('a'));
        }
        if ($dir = getenv('EL_POOL_DUMP')) {
            file_put_contents("$dir/voice.html", $voice->getContent());
            file_put_contents("$dir/provider.html", $provider->getContent());
        }
    }

    // ───────── ย้ายคีย์เดิม ─────────

    public function test_migration_moves_the_old_key_once_and_can_go_back(): void
    {
        $settings = FortuneTellingSetting::getGlobalSettings();
        $settings->setElevenlabsApiKey($this->secret('a'));
        $this->speak();
        $this->assertSame('a', $this->order(), 'ก่อนย้าย คีย์เดิมยังใช้ได้');

        $migration = require database_path('migrations/2026_12_26_150000_move_elevenlabs_key_into_ai_key_pool.php');
        $migration->up();
        $migration->up();

        $this->assertSame($this->secret('a'), AiApiKey::forProvider('elevenlabs')->sole()->api_key);
        $this->assertFalse(Setting::where('key', FortuneTellingSetting::ELEVENLABS_KEY_SETTING)->exists());
        $this->assertTrue($this->speak()['success']);

        $migration->down();
        $this->assertSame($this->secret('a'), $settings->getElevenlabsApiKey());
    }

    public function test_turning_every_account_off_does_not_fall_back_to_the_old_key(): void
    {
        FortuneTellingSetting::getGlobalSettings()->setElevenlabsApiKey($this->secret('z'));
        $this->key('a', ['is_active' => false]);

        $this->assertFalse((new ElevenLabsTtsProvider(FortuneTellingSetting::getGlobalSettings()))->isAvailable());
        $this->assertFalse($this->speak()['success']);
        $this->assertSame([], $this->used);
        $this->assertTrue(app(ElevenLabsKeyPool::class)->inCharge());
    }
}
