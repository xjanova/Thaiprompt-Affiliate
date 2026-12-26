<?php

namespace Tests\Feature;

use App\Jobs\NotifyTpixKycChanged;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 🪪 (2026-11-16) ผล KYC เปลี่ยน → แจ้ง TPIX TRADE ทันที (webhook ลายเซ็น HMAC).
 *
 * ห้ามหลุด:
 *   1. ข้อความมีแค่ sub — ไม่มีชื่อ เลขบัตร หรือผลอนุมัติ (TPIX ถามผลจริงด้วย token ของสมาชิกเอง)
 *   2. แจ้งเฉพาะสมาชิกที่เคยอนุญาตให้ client TPIX อ่านผล และยังไม่ถูกเพิกถอน
 *   3. ลายเซ็น = HMAC_SHA256(secret, "{timestamp}.{body}") ตรงกับที่ TPIX ตรวจ
 *   4. ไม่ได้ตั้ง secret = ไม่ส่งอะไรเลย
 *
 * sqlite :memory: แบบเดียวกับ OAuthKycStatusTest — ห้ามแตะ MySQL ในเครื่อง
 */
class TpixKycWebhookTest extends TestCase
{
    private const SECRET = 'tpix-webhook-secret';

    private const URL = 'https://tpix.test/api/v1/kyc/thaiprompt/webhook';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
            'services.tpix_kyc_webhook.url' => self::URL,
            'services.tpix_kyc_webhook.secret' => self::SECRET,
            'services.tpix_kyc_webhook.client_id' => '3',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('kyc_status')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach ([
            '2016_06_01_000002_create_oauth_access_tokens_table.php',
            '2016_06_01_000003_create_oauth_refresh_tokens_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    private function member(string $status = 'pending'): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'สมชาย ใจดี',
            'email' => 'somchai@example.com',
            'kyc_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function grantTpix(int $userId, string $clientId = '3', bool $revoked = false): void
    {
        DB::table('oauth_access_tokens')->insert([
            'id' => bin2hex(random_bytes(20)),
            'user_id' => $userId,
            'client_id' => $clientId,
            'name' => null,
            'scopes' => '["kyc"]',
            'revoked' => $revoked,
            'created_at' => now(),
            'updated_at' => now(),
            'expires_at' => now()->addDays(15),
        ]);
    }

    public function test_approving_kyc_queues_a_webhook(): void
    {
        Queue::fake();
        $id = $this->member();
        $this->grantTpix($id);

        User::query()->findOrFail($id)->forceFill(['kyc_status' => 'approved'])->save();

        Queue::assertPushed(NotifyTpixKycChanged::class, fn ($job) => $job->userId === $id);
    }

    public function test_the_webhook_is_sent_only_after_the_approval_commits(): void
    {
        // คิว sync จริง (ไม่ใช่ Queue::fake ที่ไม่สน afterCommit) — ส่งกลางทรานแซกชัน TPIX จะถามกลับมาเจอผลเก่า
        config(['queue.default' => 'sync']);
        Http::fake([self::URL => Http::response(['success' => true])]);
        $id = $this->member();
        $this->grantTpix($id);

        DB::transaction(function () use ($id) {
            User::query()->findOrFail($id)->forceFill(['kyc_status' => 'approved'])->save();
            Http::assertNothingSent();
        });

        Http::assertSentCount(1);
    }

    public function test_other_column_changes_do_not_notify(): void
    {
        Queue::fake();
        $id = $this->member();

        User::query()->findOrFail($id)->forceFill(['name' => 'ชื่อใหม่'])->save();

        Queue::assertNothingPushed();
    }

    public function test_the_webhook_carries_only_the_sub_and_a_valid_signature(): void
    {
        Http::fake([self::URL => Http::response(['success' => true])]);
        $id = $this->member('approved');
        $this->grantTpix($id);

        (new NotifyTpixKycChanged($id))->handle();

        Http::assertSent(function (HttpRequest $r) use ($id) {
            $body = $r->body();
            $ts = $r->header('X-Thaiprompt-Timestamp')[0] ?? '';
            $expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$body, self::SECRET);

            return $r->url() === self::URL
                && json_decode($body, true) === ['event' => 'kyc.status_changed', 'sub' => (string) $id]
                && hash_equals($expected, $r->header('X-Thaiprompt-Signature')[0] ?? '')
                && ! str_contains($body, 'สมชาย');
        });
    }

    public function test_members_who_never_linked_tpix_or_revoked_it_are_not_sent(): void
    {
        Http::fake();
        $never = $this->member('approved');
        $otherClient = $this->member('approved');
        $this->grantTpix($otherClient, clientId: '7');
        $revoked = $this->member('approved');
        $this->grantTpix($revoked, revoked: true);

        foreach ([$never, $otherClient, $revoked] as $id) {
            (new NotifyTpixKycChanged($id))->handle();
        }

        Http::assertNothingSent();
    }

    public function test_no_secret_means_nothing_is_queued_or_sent(): void
    {
        config(['services.tpix_kyc_webhook.secret' => null]);
        Queue::fake();
        Http::fake();
        $id = $this->member();
        $this->grantTpix($id);

        User::query()->findOrFail($id)->forceFill(['kyc_status' => 'approved'])->save();
        (new NotifyTpixKycChanged($id))->handle();

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_a_server_error_is_retried_but_a_rejected_signature_is_not(): void
    {
        $id = $this->member('approved');
        $this->grantTpix($id);

        Http::fake([self::URL => Http::sequence()->push([], 500)->push([], 401)]);

        try {
            (new NotifyTpixKycChanged($id))->handle();
            $this->fail('HTTP 500 must throw so the queue retries');
        } catch (\RuntimeException) {
            // คิวจะลองใหม่
        }

        // 401 = secret ไม่ตรง — ลองซ้ำก็ไม่ผ่าน จึงไม่โยน
        (new NotifyTpixKycChanged($id))->handle();
        Http::assertSentCount(2);
    }
}
