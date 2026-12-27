<?php

namespace Tests\Feature\AdminApp;

use App\Services\AdminApp\Release\AdminAppReleaseStore;
use App\Services\AdminApp\Release\GithubActionsIdentity;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;
use ZipArchive;

/**
 * 📲 รุ่นของแอปแอดมิน: GitHub Actions บอกลิงก์ → เว็บดึงไฟล์มาเก็บ → แอปเช็กรุ่น → หน้าโหลดในหลังบ้าน
 */
#[Group('admin-app')]
class AdminAppReleaseTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    private const KID = 'test-key';

    private const FILES = 'https://release-assets.githubusercontent.com/github-production-release-asset/1226199914/';

    private static ?OpenSSLAsymmetricKey $key = null;

    /** @var array<int, string> */
    private array $tmp = [];

    /** @var array<string, string> ไฟล์ที่อยู่ใน GitHub Release (ลิงก์ => เนื้อไฟล์) */
    private array $github = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            GithubActionsIdentity::ISSUER.'/*' => fn () => Http::response(['keys' => [$this->jwk(self::githubKey())]]),
            self::FILES.'*' => fn ($request) => isset($this->github[$request->url()]) ? Http::response($this->github[$request->url()]) : Http::response('expired', 403),
        ]);
    }

    protected function tearDown(): void
    {
        array_map(fn ($f) => @unlink($f), $this->tmp);
        $this->tearDownAdminAppWorld();

        parent::tearDown();
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        // Windows หา openssl.cnf เองไม่เจอ — ชี้ไฟล์เปล่าให้
        $conf = (string) tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $conf]);
        @unlink($conf);

        return $key ?: throw new \RuntimeException((string) openssl_error_string());
    }

    private static function githubKey(): OpenSSLAsymmetricKey
    {
        return self::$key ??= self::newKey();
    }

    /** @return array<string, string> */
    private function jwk(OpenSSLAsymmetricKey $key, string $kid = self::KID): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $kid, 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])];
    }

    /** ใบรับรองแบบที่ GitHub ออกให้ job ของ release.yml จาก tag */
    private function token(array $override = [], ?OpenSSLAsymmetricKey $key = null, string $kid = self::KID): string
    {
        return JWT::encode(array_merge([
            'iss' => GithubActionsIdentity::ISSUER,
            'aud' => 'thaiprompt-admin-app-release',
            'repository' => 'xjanova/thaipromptadminapp',
            'repository_id' => '1226199914',
            'ref' => 'refs/tags/v0.5.1+9',
            'job_workflow_ref' => 'xjanova/thaipromptadminapp/.github/workflows/release.yml@refs/tags/v0.5.1+9',
            'run_id' => '1',
            'nbf' => time() - 60,
            'iat' => time(),
            'exp' => time() + 300,
        ], $override), $key ?? self::githubKey(), 'RS256', $kid);
    }

    private function apk(string $abi = 'arm64-v8a', int $bytes = 1_100_000): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'apk');
        $this->tmp[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', 'x');
        $zip->addFromString("lib/$abi/libapp.so", random_bytes($bytes));
        $zip->close();

        return (string) file_get_contents($path);
    }

    /** ไฟล์อยู่ใน GitHub Release แล้วสั่งให้เว็บไปดึง */
    private function send(int $build, string $body, string $abi = 'arm64-v8a', ?string $token = null, ?string $sha = null): TestResponse
    {
        $url = self::FILES.md5($body).'?sig=secret';
        $this->github[$url] = $body;

        return $this->fetch($build, $url, $sha ?? hash('sha256', $body), $abi, $token);
    }

    private function fetch(int $build, string $url, string $sha, string $abi = 'arm64-v8a', ?string $token = null): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.($token ?? $this->token()))
            ->postJson("/api/admin/app/releases/$build/files/$abi", ['url' => $url, 'sha256' => $sha]);
    }

    /** @param array<string, string> $bodies */
    private function publish(int $build, string $version, array $bodies, array $notes = [], ?string $token = null): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.($token ?? $this->token()))
            ->postJson("/api/admin/app/releases/$build/publish", ['version' => $version, 'files' => array_map(fn ($b) => hash('sha256', $b), $bodies), 'notes' => $notes]);
    }

    private function release(int $build, string $version, array $notes = []): void
    {
        $body = $this->apk();
        $this->send($build, $body)->assertOk();
        $this->publish($build, $version, ['arm64-v8a' => $body], $notes)->assertOk();
    }

    private function latest(): TestResponse
    {
        $this->actAs($this->makeAdmin());

        return $this->getJson('/api/admin/app/update');
    }

    public function test_a_release_from_github_reaches_the_app_and_the_download_page(): void
    {
        $arm64 = $this->apk();
        $arm32 = $this->apk('armeabi-v7a');
        $this->send(9, $arm64)->assertOk()->assertJsonPath('data.size', strlen($arm64));
        $this->send(9, $arm32, 'armeabi-v7a')->assertOk();

        // ส่งไฟล์ครบแล้วแต่ยังไม่เปิดรุ่น = ยังไม่มีใครเห็น
        $this->latest()->assertOk()->assertJsonPath('data.latest', null);

        $res = $this->publish(9, '0.5.1', ['arm64-v8a' => $arm64, 'armeabi-v7a' => $arm32], ['อัปเดตในแอปได้แล้ว'])->assertOk();
        $this->assertStringNotContainsString('storage', (string) $res->getContent(), 'log ของ workflow ต้องไม่มีลิงก์โหลด');

        $latest = $this->latest()->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.latest.version', '0.5.1')->assertJsonPath('data.latest.build', 9)
            ->assertJsonPath('data.latest.notes', ['อัปเดตในแอปได้แล้ว'])
            ->assertJsonPath('data.latest.files.0.abi', 'arm64-v8a')
            ->assertJsonPath('data.latest.files.0.sha256', hash('sha256', $arm64))
            ->json('data.latest');
        $url = $latest['files'][0]['url'];
        $this->assertMatchesRegularExpression('#/storage/admin-app/[a-z0-9]{40}/thaipromptadmin-0\.5\.1-9-arm64-v8a\.apk$#', $url);
        $path = substr($url, strpos($url, '/storage/') + 9);
        $this->assertSame($arm64, Storage::disk('public')->get($path));

        $this->actingAs($this->makeAdmin())->get('/admin/mobile-pair')->assertOk()
            ->assertSee('id="app-download"', false)->assertSee($url, false)->assertSee('อัปเดตในแอปได้แล้ว')->assertSee('มือถือรุ่นเก่า 32 บิต');
    }

    public function test_only_admins_see_the_download_link(): void
    {
        $this->release(9, '0.5.1');

        $this->getJson('/api/admin/app/update')->assertStatus(401);
        $this->actAs($this->makeMember());
        $this->getJson('/api/admin/app/update')->assertStatus(403);
    }

    public function test_the_pairing_page_works_before_any_release(): void
    {
        $this->actingAs($this->makeAdmin())->get('/admin/mobile-pair')->assertOk()->assertDontSee('id="app-download"', false);
    }

    public function test_forged_or_foreign_identities_are_refused(): void
    {
        $body = $this->apk();
        $wf = 'xjanova/thaipromptadminapp/.github/workflows/';
        $bad = [
            'ไม่มีใบรับรอง' => '',
            'ไม่ใช่ JWT' => 'abc',
            'เซ็นด้วยกุญแจอื่น' => $this->token([], self::newKey()),
            'กุญแจที่ GitHub ไม่รู้จัก' => $this->token([], self::newKey(), 'other'),
            'เซ็นแบบ HS256 ด้วยกุญแจสาธารณะ' => JWT::encode(['iss' => GithubActionsIdentity::ISSUER], openssl_pkey_get_details(self::githubKey())['key'], 'HS256', self::KID),
            'หมดอายุ' => $this->token(['exp' => time() - 5]),
            'ไม่มีวันหมดอายุ' => $this->token(['exp' => null]),
            'repo อื่น' => $this->token(['repository' => 'someone/thaipromptadminapp']),
            'repo ชื่อเดิมแต่คนละตัว' => $this->token(['repository_id' => '999']),
            'ออกให้ปลายทางอื่น' => $this->token(['aud' => 'https://github.com/xjanova']),
            'ผู้ออกอื่น' => $this->token(['iss' => 'https://evil.example']),
            'workflow อื่น' => $this->token(['job_workflow_ref' => $wf.'ci.yml@refs/heads/main']),
            'workflow จาก repo อื่น' => $this->token(['job_workflow_ref' => 'evil/x/.github/workflows/release.yml@refs/heads/main']),
            'สาขาอื่น' => $this->token(['ref' => 'refs/heads/try', 'job_workflow_ref' => $wf.'release.yml@refs/heads/try']),
            'จาก pull request' => $this->token(['ref' => 'refs/pull/7/merge']),
        ];
        foreach ($bad as $why => $token) {
            $this->send(9, $body, token: $token)->assertStatus(401)->assertJsonPath('error_code', 'IDENTITY_REJECTED');
            $this->travel(2)->minutes(); // ไม่ให้ชนเพดานจำนวนครั้งและได้ลองดึงกุญแจใหม่
            $this->assertSame([], Storage::disk('local')->allFiles(), $why);
        }
        $this->publish(9, '0.5.1', ['arm64-v8a' => $body], [], $this->token(['repository_id' => '999']))->assertStatus(401);

        // token แอดมินก็ส่งไฟล์ไม่ได้
        $admin = $this->makeAdmin()->createToken('admin-mobile-x', ['admin'])->plainTextToken;
        $this->send(9, $body, token: $admin)->assertStatus(401);
    }

    public function test_a_new_github_key_is_picked_up(): void
    {
        Cache::put('github_actions_jwks', ['keys' => [$this->jwk(self::newKey(), 'old')]], 3600);

        $this->send(9, $this->apk())->assertOk();
    }

    public function test_the_retry_workflow_on_main_may_publish(): void
    {
        $token = $this->token(['ref' => 'refs/heads/main', 'job_workflow_ref' => 'xjanova/thaipromptadminapp/.github/workflows/publish-website.yml@refs/heads/main']);

        $this->send(9, $this->apk(), token: $token)->assertOk();
    }

    public function test_broken_or_swapped_files_are_refused(): void
    {
        $arm64 = $this->apk();

        $this->send(9, $arm64, sha: str_repeat('0', 64))->assertStatus(422);
        $this->send(9, $arm64, sha: 'zz')->assertStatus(422);
        $this->send(9, substr($arm64, 0, 900_000))->assertStatus(422);
        $this->send(9, random_bytes(1_100_000))->assertStatus(422)->assertJsonPath('message', 'ไฟล์นี้ไม่ใช่ APK');
        $this->send(9, $arm64, 'x86_64')->assertStatus(422);
        $this->send(9, $arm64, 'mips')->assertStatus(404);
        $this->postJson('/api/admin/app/releases/99999999999999999999/files/arm64-v8a')->assertStatus(404);
        $this->postJson('/api/admin/app/releases/0/files/arm64-v8a')->assertStatus(404);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // เปิดรุ่นโดยไฟล์ไม่ครบ / ไม่มี arm64 / hash คนละตัว
        $this->send(9, $arm64)->assertOk();
        $this->publish(9, '0.5.1', ['arm64-v8a' => $arm64, 'x86_64' => 'ยังไม่ส่ง'])->assertStatus(422);
        $this->publish(9, '0.5.1', ['x86_64' => $arm64])->assertStatus(422);
        $this->publish(9, '0.5.1', ['arm64-v8a' => 'อื่น'])->assertStatus(422);
        $this->publish(9, '../x', ['arm64-v8a' => $arm64])->assertStatus(422);
        $this->latest()->assertJsonPath('data.latest', null);

        // ของเดิมที่พักไว้ยังอยู่ — ส่งให้ถูกแล้วเปิดได้
        $this->publish(9, '0.5.1', ['arm64-v8a' => $arm64])->assertOk();
    }

    public function test_files_are_only_pulled_from_github_releases(): void
    {
        $body = $this->apk();
        $sha = hash('sha256', $body);
        foreach ([
            'https://example.com/a.apk',
            'http://release-assets.githubusercontent.com/a.apk',
            'https://release-assets.githubusercontent.com.evil.example/a.apk',
            'https://release-assets.githubusercontent.com@127.0.0.1/a.apk',
            'https://release-assets.githubusercontent.com:8443/a.apk',
            'https://release-assets.githubusercontent.com\\@127.0.0.1/a.apk',
            "https://release-assets.githubusercontent.com/a.apk\n",
            'https://release-assets.githubusercontent.com/a b',
            'http://169.254.169.254/latest/meta-data',
            'file:///etc/passwd',
        ] as $url) {
            $this->fetch(9, $url, $sha)->assertStatus(422);
        }
        // ไม่ยิงออกไปไหนเลยนอกจากไปเอากุญแจของ GitHub
        Http::assertSentCount(1);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_failed_download_is_reported_without_leaking_the_signed_link(): void
    {
        $sha = str_repeat('a', 64);
        $expired = $this->fetch(9, self::FILES.'gone?sig=secret', $sha)->assertStatus(422)->assertJsonPath('message', 'GitHub ไม่ให้ไฟล์ (HTTP 403)');
        $this->assertStringNotContainsString('sig=', (string) $expired->getContent());

        Http::swap(new Factory);
        Http::fake([
            GithubActionsIdentity::ISSUER.'/*' => fn () => Http::response(['keys' => [$this->jwk(self::githubKey())]]),
            self::FILES.'*' => fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url()),
        ]);
        $down = $this->fetch(9, self::FILES.'slow?sig=secret', $sha)->assertStatus(422)->assertJsonPath('message', 'โหลดไฟล์จาก GitHub ไม่สำเร็จ (cURL error 28)');
        $this->assertStringNotContainsString('sig=', (string) $down->getContent());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_newer_wins_older_is_refused_and_old_files_are_cleaned(): void
    {
        foreach ([9 => '0.5.1', 10 => '0.5.2', 11 => '0.6.0'] as $build => $version) {
            $this->release($build, $version);
            $this->travel(1)->minutes();
        }
        $this->send(10, $this->apk())->assertStatus(422);
        $this->latest()->assertJsonPath('data.latest.build', 11);

        $dirs = fn () => count(Storage::disk('public')->directories(AdminAppReleaseStore::DIR));
        $this->assertSame(2, $dirs(), 'เหลือรุ่นล่าสุดกับรุ่นก่อนหน้า');

        // build เดิมส่งซ้ำ (รัน workflow ใหม่) = ใช้ไฟล์ที่ส่งหลังสุด
        $before = $this->latest()->json('data.latest.files.0.url');
        $this->release(11, '0.6.0', ['ส่งใหม่']);
        $this->latest()->assertJsonPath('data.latest.notes', ['ส่งใหม่']);
        $this->assertNotSame($before, $this->latest()->json('data.latest.files.0.url'));
        $this->assertSame(2, $dirs());
    }

    public function test_an_unfinished_release_folder_is_never_offered(): void
    {
        $this->release(9, '0.5.1');
        Storage::disk('public')->put(AdminAppReleaseStore::DIR.'/half/thaipromptadmin-0.9.0-20-arm64-v8a.apk', 'x');
        Storage::disk('public')->put(AdminAppReleaseStore::DIR.'/gone/release.json', json_encode(['version' => '0.9.1', 'build' => 21, 'published_at' => 'x', 'files' => [['abi' => 'arm64-v8a', 'name' => 'none.apk']]]));

        $this->latest()->assertJsonPath('data.latest.build', 9);
    }

    public function test_the_pairing_page_survives_a_missing_main_file(): void
    {
        $dir = AdminAppReleaseStore::DIR.'/odd/';
        Storage::disk('public')->put($dir.'a.apk', 'x');
        Storage::disk('public')->put($dir.'release.json', json_encode(['version' => '0.5.1', 'build' => 9, 'published_at' => 'x', 'files' => [['abi' => 'x86_64', 'name' => 'a.apk', 'size' => 1, 'sha256' => 'x']]]));

        $this->actingAs($this->makeAdmin())->get('/admin/mobile-pair')->assertOk()->assertDontSee('id="app-download"', false);
    }
}
