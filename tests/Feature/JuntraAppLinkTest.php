<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 🔗 ล็อกอินแอพจันทราด้วยแอพ Thaiprompt — อนุญาตในแอพ (approve) แล้วเว็บจันทรามารับ code (claim)
 *
 * สิ่งที่ล็อกไว้:
 *   - เก็บแค่ sha256 ของตั๋ว · ตั๋วเดียวอนุญาตได้ครั้งเดียว (คนที่สองทับเจ้าของไม่ได้)
 *   - claim ได้ครั้งเดียว ภายใน 5 นาที · ยังไม่อนุญาต = pending · บัญชีถูกระงับ = ไม่ออก code
 *   - code ที่ได้แลก token ที่ /oauth/token ของจริงได้ (ต้องใช้ client_secret + redirect ที่ลงทะเบียน)
 *   - redirect_uri ที่ไม่ได้ลงทะเบียน = ไม่ออก code
 *
 * @example php vendor/bin/phpunit tests/Feature/JuntraAppLinkTest.php
 */
class JuntraAppLinkTest extends TestCase
{
    private const CALLBACK = 'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback';

    private const TICKET = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const CLAIM = '/api/v1/juntra/server/app-link/claim';

    private const APPROVE = '/api/v1/juntra-link/approve';

    private static ?array $keys = null;

    private $client;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-16 12:00:00');
        $this->withoutMiddleware([\App\Http\Middleware\SetLocale::class]);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('j', 32)),
            'services.juntra.server_client_ids' => [],
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        Cache::flush();
        if (self::$keys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$keys = [$private, openssl_pkey_get_details($key)['key']];
        }
        config(['passport.private_key' => self::$keys[0], 'passport.public_key' => self::$keys[1]]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        foreach ([
            '2016_06_01_000001_create_oauth_auth_codes_table.php',
            '2016_06_01_000002_create_oauth_access_tokens_table.php',
            '2016_06_01_000003_create_oauth_refresh_tokens_table.php',
            '2016_06_01_000004_create_oauth_clients_table.php',
            '2026_07_17_000000_add_skip_authorization_to_oauth_clients.php',
            '2026_11_12_000001_add_social_binding_to_oauth_auth_codes.php',
            '2026_11_16_120000_create_juntra_app_links_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        $this->client = app(ClientRepository::class)->create(null, 'Juntra Chantra SSO', self::CALLBACK, 'oauth_users');
        $this->secret = $this->client->plainSecret;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId($extra + ['name' => 'ลูกค้า', 'email' => uniqid().'@example.com']);

        return User::withTrashed()->findOrFail($id);
    }

    private function approve(User $user, string $ticket = self::TICKET)
    {
        Sanctum::actingAs($user);

        return $this->postJson(self::APPROVE, ['ticket' => $ticket]);
    }

    /** token client_credentials ของเว็บจันทราจริง ๆ — ผ่านด่าน juntra.server ของจริง ไม่ใช้ mock */
    private function serverToken(): string
    {
        return $this->serverToken ??= $this->postJson('/oauth/token', [
            'grant_type' => 'client_credentials', 'client_id' => (string) $this->client->id,
            'client_secret' => $this->secret,
        ])->assertOk()->json('access_token');
    }

    private ?string $serverToken = null;

    private function claim(string $ticket = self::TICKET, string $redirect = self::CALLBACK)
    {
        return $this->withToken($this->serverToken())->postJson(self::CLAIM, [
            'ticket_hash' => hash('sha256', $ticket), 'redirect_uri' => $redirect,
        ]);
    }

    public function test_approved_ticket_gives_a_code_that_exchanges_for_the_users_token(): void
    {
        $user = $this->user();
        $this->approve($user)->assertOk()->assertJsonPath('data.expires_in', 300);
        // เก็บแค่แฮช ไม่เก็บตั๋วจริง
        $this->assertSame(hash('sha256', self::TICKET), DB::table('juntra_app_links')->value('ticket_hash'));
        $this->assertDatabaseMissing('juntra_app_links', ['ticket_hash' => self::TICKET]);

        $code = $this->claim()->assertOk()->assertJsonPath('data.status', 'authorized')->json('data.code');
        $this->assertNotEmpty($code);

        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => (string) $this->client->id,
            'client_secret' => $this->secret, 'redirect_uri' => self::CALLBACK, 'code' => $code,
        ])->assertOk();
        $this->assertNotEmpty($token->json('access_token'));
        $this->assertNotEmpty($token->json('refresh_token'));
        // แถวแรกเป็น token client_credentials ของเซิร์ฟเวอร์จันทรา (ไม่มี user_id) — ดูเฉพาะ token ของผู้ใช้
        $this->assertSame([(string) $user->id], DB::table('oauth_access_tokens')->whereNotNull('user_id')
            ->pluck('user_id')->map(fn ($id) => (string) $id)->all());
    }

    public function test_claim_before_approval_is_pending_and_after_claim_is_spent(): void
    {
        $this->claim()->assertOk()->assertJsonPath('data.status', 'pending');

        $this->approve($this->user())->assertOk();
        $this->claim()->assertOk()->assertJsonPath('data.status', 'authorized');
        $this->claim()->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonMissingPath('data.code');
    }

    public function test_a_ticket_cannot_be_approved_twice_or_by_someone_else(): void
    {
        $owner = $this->user();
        $this->approve($owner)->assertOk();
        $this->approve($this->user())->assertStatus(409);

        $this->assertSame(1, DB::table('juntra_app_links')->count());
        $this->assertSame($owner->id, (int) DB::table('juntra_app_links')->value('user_id'));
    }

    public function test_approval_expires_after_five_minutes(): void
    {
        $this->approve($this->user())->assertOk();
        Carbon::setTestNow(now()->addSeconds(301));

        $this->claim()->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_blocked_or_deleted_accounts_never_get_a_code(): void
    {
        $this->approve($this->user(['blocked_at' => now()]))->assertStatus(403);

        $user = $this->user();
        $this->approve($user)->assertOk();
        // ลบแบบ soft delete ตรง ๆ — event ของโมเดลแตะตารางอื่นที่เทสต์นี้ไม่ได้สร้าง
        DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()]);
        $this->claim()->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_unregistered_redirect_uri_gets_no_code(): void
    {
        $this->approve($this->user())->assertOk();

        $this->claim(self::TICKET, 'https://evil.example/callback')->assertStatus(422)->assertJsonMissingPath('data.code');
    }

    public function test_bad_input_is_rejected(): void
    {
        $this->approve($this->user(), 'not-a-ticket')->assertStatus(422);
        $this->approve($this->user(), strtoupper(self::TICKET))->assertStatus(422);

        $this->withToken($this->serverToken())->postJson(self::CLAIM, ['ticket_hash' => 'x', 'redirect_uri' => self::CALLBACK])->assertStatus(422);
        $this->assertSame(0, DB::table('juntra_app_links')->count());
    }

    public function test_claim_needs_the_juntra_server_token(): void
    {
        $user = $this->user();
        $this->approve($user)->assertOk();
        // token ของผู้ใช้ (ไม่ใช่ของเซิร์ฟเวอร์จันทรา) = 403 · ไม่มี token = 401
        $userToken = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => (string) $this->client->id,
            'client_secret' => $this->secret, 'redirect_uri' => self::CALLBACK,
            'code' => $this->claim()->json('data.code'),
        ])->json('access_token');
        $this->withToken($userToken)->postJson(self::CLAIM, ['ticket_hash' => hash('sha256', self::TICKET), 'redirect_uri' => self::CALLBACK])
            ->assertStatus(403);
        $this->flushHeaders();
        $this->postJson(self::CLAIM, ['ticket_hash' => hash('sha256', self::TICKET), 'redirect_uri' => self::CALLBACK])
            ->assertStatus(401);
    }
}
