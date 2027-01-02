<?php

namespace Tests\Feature;

use App\Jobs\NotifyHiveAccountDeleted;
use App\Models\OAuthUser;
use App\Models\User;
use App\Support\HiveLink;
use App\Support\WebSessionRedirect;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use RuntimeException;
use Tests\TestCase;

/**
 * 🐝 (2027-01-02) ล็อกอินชุมชนรังไทยพร้อมด้วยบัญชีไทยพร้อม + แจ้งลบบัญชี
 *
 * ห้ามหลุด: นามสกุลเต็ม เบอร์ อีเมล ต้องไม่ติดไปกับคำตอบ · token ของแอปอื่นอ่านเส้นนี้ไม่ได้ · ลายเซ็นตรงกับที่ปลายทางตรวจ
 *
 * sqlite :memory: แบบเดียวกับ OAuthKycStatusTest — ห้ามแตะ MySQL ในเครื่อง
 */
class HiveSignInTest extends TestCase
{
    private static ?array $passportKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$passportKeys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$passportKeys = [$private, openssl_pkey_get_details($key)['key']];
        }

        config([
            'passport.private_key' => self::$passportKeys[0],
            'passport.public_key' => self::$passportKeys[1],
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'services.hive.url' => 'https://hive.test',
            'services.hive.webhook_secret' => str_repeat('s', 40),
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('profile_picture')->nullable();
            $table->string('line_picture_url')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('line_user_id')->nullable();
            $table->string('kyc_status')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('pdpa_deleted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function user(array $attrs = []): OAuthUser
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'สมชาย ใจดี',
            'email' => 'somchai@example.com',
            'phone' => '0812345678',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));

        return OAuthUser::query()->findOrFail($id);
    }

    public function test_it_answers_only_what_the_community_needs(): void
    {
        $user = $this->user(['phone_verified_at' => now()]);
        Passport::actingAs($user, ['hive'], 'api-oauth');

        $this->getJson('/api/oauth/hive')->assertOk()->assertExactJson([
            'sub' => (string) $user->id,
            'verified' => true,
            'is_staff' => false,
            'active' => true,
            'name' => 'สมชาย จ.',
            'picture' => null,
        ]);

        Passport::actingAs($this->user(['line_picture_url' => 'https://profile.line-scdn.net/x']), ['hive'], 'api-oauth');
        $this->getJson('/api/oauth/hive')->assertOk()->assertJson(['picture' => 'https://profile.line-scdn.net/x']);
    }

    public function test_the_entry_link_marks_the_member_who_pressed_it(): void
    {
        $this->assertSame('https://hive.test/login?next=/', HiveLink::enterUrl());

        $user = (new User)->forceFill(['id' => 71]);
        $this->assertSame(
            'https://hive.test/login?next=/&who='.substr(hash_hmac('sha256', 'who.71', str_repeat('s', 40)), 0, 32),
            HiveLink::enterUrl($user)
        );
        $this->assertSame('/hive', WebSessionRedirect::sanitizePath('/hive'));
    }

    public function test_staff_and_suspended_accounts_are_reported(): void
    {
        Passport::actingAs($this->user(['is_super_admin' => true, 'blocked_at' => now()]), ['hive'], 'api-oauth');

        $this->getJson('/api/oauth/hive')->assertOk()
            ->assertJson(['verified' => false, 'is_staff' => true, 'active' => false]);
    }

    public function test_line_or_kyc_also_counts_as_verified(): void
    {
        foreach ([['line_user_id' => 'U1'], ['kyc_status' => 'approved']] as $proof) {
            Passport::actingAs($this->user($proof), ['hive'], 'api-oauth');
            $this->getJson('/api/oauth/hive')->assertOk()->assertJson(['verified' => true]);
        }
        Passport::actingAs($this->user(['kyc_status' => 'pending', 'line_user_id' => '']), ['hive'], 'api-oauth');
        $this->getJson('/api/oauth/hive')->assertOk()->assertJson(['verified' => false]);
    }

    public function test_a_token_of_another_app_or_a_guest_cannot_read_it(): void
    {
        $this->getJson('/api/oauth/hive')->assertUnauthorized();

        Passport::actingAs($this->user(), ['read', 'profile', 'email'], 'api-oauth');
        $this->getJson('/api/oauth/hive')->assertForbidden();
    }

    public function test_a_deletion_is_signed_and_carries_only_the_id(): void
    {
        Http::fake(['https://hive.test/*' => Http::response(['ok' => true])]);

        (new NotifyHiveAccountDeleted(77))->handle();

        Http::assertSent(function (HttpRequest $r) {
            $time = $r->header('X-TP-Time')[0];

            return $r->url() === 'https://hive.test/internal/tp/account-deleted'
                && $r->body() === '{"sub":"77"}'
                && $r->header('X-TP-Signature')[0] === hash_hmac('sha256', $time.'.{"sub":"77"}', str_repeat('s', 40));
        });
    }

    public function test_a_failed_deletion_is_retried_and_no_secret_means_off(): void
    {
        Http::fake(['https://hive.test/*' => Http::response('', 404)]);

        try {
            (new NotifyHiveAccountDeleted(77))->handle();
            $this->fail('ต้องโยนข้อผิดพลาดเพื่อให้คิวลองใหม่');
        } catch (RuntimeException) {
            Http::assertSentCount(1);
        }

        config(['services.hive.webhook_secret' => null]);
        (new NotifyHiveAccountDeleted(77))->handle();
        Http::assertSentCount(1);
    }

    public function test_the_provision_command_accepts_only_our_own_domain(): void
    {
        foreach ([
            '2016_06_01_000004_create_oauth_clients_table.php',
            '2026_07_17_000000_add_skip_authorization_to_oauth_clients.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $this->artisan('oauth:provision-hive-client', ['--redirect' => 'https://thaiprompt.online.evil.example/auth/callback'])->assertFailed();
        $this->assertSame(0, Client::query()->count());

        $before = glob(storage_path('app/private/hive-oauth-*.json')) ?: [];
        $this->artisan('oauth:provision-hive-client')->assertSuccessful();
        $client = Client::query()->firstOrFail();
        $this->assertTrue((bool) $client->skip_authorization);
        $this->assertSame('https://tphive.thaiprompt.online/auth/callback', $client->redirect);

        foreach (array_diff(glob(storage_path('app/private/hive-oauth-*.json')) ?: [], $before) as $file) {
            File::delete($file);
        }
    }
}
