<?php

namespace Tests\Feature;

use App\Models\FortuneReading;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Concerns\BuildsJuntraServerSchema;
use Tests\TestCase;

/**
 * 🎂 /api/v1/juntra/server/fortune/birth-profile — ข้อมูลเกิดที่ลูกค้าเคยให้ไว้ ให้เว็บจันทราเติมในช่องกรอกวันเกิด
 *
 * สิ่งที่ล็อกไว้ (เจ้าของสั่ง 2026-11-15 "ถ้าไทยพร้อมมีข้อมูล … ก็ดึงมาแสดง ให้ลูกค้าได้เปลี่ยน"):
 *   - ว/ด/ป: บิลจ่ายเงินชนะบิลฟรี/ดวงรายวัน · ไม่มีในแชทเลย = วันเกิดในบัญชี · ไม่รู้ = null
 *   - เวลาเกิด: เฉพาะที่ลูกค้าบอกจริง — 12:00 ที่ระบบเติม (ป้าย default) ห้ามหลุดออกไป
 *   - จังหวัดเกิด: เฉพาะชื่อจังหวัดมาตรฐาน
 *   - ตัวตน: JuntraAccount เป็นหลัก · ค่าที่เว็บอ้างมาโดยไม่มี PSID / ทีมงาน = ไม่ให้ข้อมูล · ลูกค้าคนอื่นไม่ปน
 *   - must_confirm = true เสมอ (เว็บต้องให้ลูกค้ากดยืนยันเอง)
 *
 * วันที่ตรึงด้วย Carbon::setTestNow — ไม่ขึ้นกับวันที่รันเทสต์
 */
class JuntraServerBirthProfileApiTest extends TestCase
{
    use BuildsJuntraServerSchema;

    private const URL = '/api/v1/juntra/server/fortune/birth-profile';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 12:00:00');

        $this->buildJuntraServerSchema();
        $this->buildBirthSchema();
        config(['services.juntra.server_client_ids' => []]);
        Cache::flush();

        $client = app(ClientRepository::class)->create(
            null,
            'Juntra Chantra SSO',
            'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback',
            'oauth_users'
        );
        Passport::actingAsClient($client, [], 'api-oauth');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buildBirthSchema(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('facebook_psid')->nullable();
            $table->string('line_user_id')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('role')->default('user');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->boolean('is_hotel_admin')->default(false);
            $table->timestamp('blocked_at')->nullable();
            $table->softDeletes();
        });

        Schema::table('fortune_readings', function (Blueprint $table) {
            $table->string('facebook_user_id')->nullable();
            $table->string('platform_user_id')->nullable();
            $table->string('platform')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('birth_date')->nullable();
            $table->time('birth_time')->nullable();
            $table->string('birth_time_source')->nullable();
            $table->string('birth_province')->nullable();
            $table->timestamp('paid_at')->nullable();
        });

        Schema::create('fortune_user_credits', function (Blueprint $table) {
            $table->id();
            $table->string('facebook_user_id');
            $table->string('platform')->default('facebook');
            $table->date('birth_date')->nullable();
            $table->timestamp('birth_date_at')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_09_21_100000_create_juntra_accounts_table.php'))->up();
    }

    private function customer(int $juntraUserId, ?string $psid, array $extra = []): int
    {
        $userId = DB::table('users')->insertGetId(array_merge([
            'name' => 'ลูกค้า '.$juntraUserId,
            'email' => 'u'.$juntraUserId.'@example.test',
            'facebook_psid' => $psid,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));
        DB::table('juntra_accounts')->insert([
            'juntra_user_id' => $juntraUserId, 'user_id' => $userId, 'linked_via' => 'sso',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $userId;
    }

    private function reading(string $chatId, array $extra = []): int
    {
        return DB::table('fortune_readings')->insertGetId(array_merge([
            'reading_type' => 'deep',
            'conversation_status' => 'completed',
            'is_paid' => true,
            'facebook_user_id' => $chatId,
            'platform_user_id' => $chatId,
            'platform' => 'facebook',
            'birth_time' => '12:00:00',
            'birth_time_source' => FortuneReading::BIRTH_TIME_SOURCE_DEFAULT,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ], $extra));
    }

    private function ask(string $ref, ?int $claimed = null)
    {
        return $this->withToken('server-token')->postJson(self::URL, array_filter([
            'user_ref' => $ref,
            'thaiprompt_user_id' => $claimed,
        ], fn ($v) => $v !== null));
    }

    public function test_a_paid_bill_gives_date_stated_time_and_province(): void
    {
        $this->customer(50, '1234567890');
        $this->reading('1234567890', [
            'birth_date' => '1987-11-06', 'birth_time' => '06:35:00', 'birth_time_source' => 'birthdate_answer',
            'birth_province' => 'เชียงใหม่',
        ]);

        $this->ask('50')->assertOk()->assertExactJson([
            'success' => true,
            'data' => [
                'birth_date' => '1987-11-06',
                'birth_time' => '06:35',
                'birth_province' => 'เชียงใหม่',
                'birth_date_source' => 'paid_reading',
                'must_confirm' => true,
            ],
        ]);
    }

    public function test_the_noon_the_system_filled_in_is_never_sent_as_a_birth_time(): void
    {
        $this->customer(50, '1234567890');
        // ลูกค้าไม่ทราบเวลาเกิด — ระบบเติม 12:00 + ป้าย default ให้ทุกบิล
        $this->reading('1234567890', ['birth_date' => '1987-11-06']);

        $this->ask('50')->assertOk()
            ->assertJsonPath('data.birth_date', '1987-11-06')
            ->assertJsonPath('data.birth_time', null)
            ->assertJsonPath('data.birth_province', null);
    }

    public function test_a_paid_bill_beats_a_newer_free_bill_and_the_daily_dm_date(): void
    {
        $this->customer(50, '1234567890');
        $this->reading('1234567890', ['birth_date' => '1987-11-06', 'created_at' => now()->subDays(30)]);
        $this->reading('1234567890', ['birth_date' => '1987-06-11', 'is_paid' => false, 'created_at' => now()->subDay()]);
        DB::table('fortune_user_credits')->insert([
            'facebook_user_id' => '1234567890', 'platform' => 'facebook', 'birth_date' => '1990-01-01',
            'birth_date_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->ask('50')->assertOk()
            ->assertJsonPath('data.birth_date', '1987-11-06')
            ->assertJsonPath('data.birth_date_source', 'paid_reading');
    }

    public function test_a_date_typed_for_the_free_daily_horoscope_is_offered_when_no_bill_has_one(): void
    {
        $this->customer(50, '1234567890');
        DB::table('fortune_user_credits')->insert([
            'facebook_user_id' => '1234567890', 'platform' => 'facebook', 'birth_date' => '1990-04-20',
            'birth_date_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->ask('50')->assertOk()
            ->assertJsonPath('data.birth_date', '1990-04-20')
            ->assertJsonPath('data.birth_date_source', 'daily_dm')
            ->assertJsonPath('data.must_confirm', true);
    }

    public function test_a_line_customer_is_found_by_the_line_id(): void
    {
        $line = 'U'.str_repeat('a1', 16);
        $this->customer(51, null, ['line_user_id' => $line]);
        $this->reading($line, [
            'platform' => 'line', 'facebook_user_id' => null, 'birth_date' => '1975-02-28',
            'birth_time' => '23:10:00', 'birth_time_source' => 'admin_form', 'birth_province' => 'สงขลา',
        ]);

        $this->ask('51')->assertOk()
            ->assertJsonPath('data.birth_date', '1975-02-28')
            ->assertJsonPath('data.birth_time', '23:10')
            ->assertJsonPath('data.birth_province', 'สงขลา');
    }

    public function test_the_account_birth_date_is_the_last_resort_and_bad_values_are_dropped(): void
    {
        $this->customer(50, '1234567890', ['date_of_birth' => '1980-12-31']);
        // จังหวัดที่ไม่มีจริง + เวลาที่ไม่มีป้ายที่มา = ไม่ส่ง
        $this->reading('1234567890', ['birth_province' => 'ดาวอังคาร', 'birth_time' => '08:00:00', 'birth_time_source' => null]);

        $this->ask('50')->assertOk()
            ->assertJsonPath('data.birth_date', '1980-12-31')
            ->assertJsonPath('data.birth_date_source', 'account')
            ->assertJsonPath('data.birth_time', null)
            ->assertJsonPath('data.birth_province', null);

        // วันเกิดในบัญชีที่เป็นวันนี้/อนาคต = ไม่ใช่วันเกิดจริง
        DB::table('users')->where('facebook_psid', '1234567890')->update(['date_of_birth' => '2026-11-15']);
        $this->ask('50')->assertOk()->assertJsonPath('data.birth_date', null)->assertJsonPath('data.birth_date_source', null);
    }

    public function test_unknown_customers_staff_and_unbacked_claims_get_nothing(): void
    {
        $empty = ['birth_date' => null, 'birth_time' => null, 'birth_province' => null, 'birth_date_source' => null, 'must_confirm' => true];

        // ลูกค้าเว็บที่ไม่เคยผูกกับเรา
        $this->ask('999')->assertOk()->assertExactJson(['success' => true, 'data' => $empty]);

        // เว็บอ้าง users.id มา แต่ไม่มี JuntraAccount และ user นั้นไม่มี PSID = ไม่เชื่อ
        $plain = DB::table('users')->insertGetId([
            'name' => 'ไม่มี PSID', 'email' => 'plain@example.test', 'date_of_birth' => '1980-12-31',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ask('998', $plain)->assertOk()->assertExactJson(['success' => true, 'data' => $empty]);

        // ทีมงาน — ไม่มีข้อมูลลูกค้าให้
        $this->customer(60, '5555555555', ['role' => 'admin', 'date_of_birth' => '1980-12-31']);
        $this->reading('5555555555', ['birth_date' => '1987-11-06']);
        $this->ask('60')->assertOk()->assertExactJson(['success' => true, 'data' => $empty]);
    }

    public function test_one_customer_never_gets_another_customers_birth_data(): void
    {
        $this->customer(50, '1234567890');
        $this->customer(52, '9876543210');
        $this->reading('9876543210', [
            'birth_date' => '1987-11-06', 'birth_time' => '06:35:00', 'birth_time_source' => 'birthdate_answer', 'birth_province' => 'เชียงใหม่',
        ]);

        $this->ask('50')->assertOk()
            ->assertJsonPath('data.birth_date', null)
            ->assertJsonPath('data.birth_time', null)
            ->assertJsonPath('data.birth_province', null);
        // อ้าง users.id ของอีกคนก็ไม่ได้ — JuntraAccount ของ user_ref ชนะ
        $other = (int) DB::table('juntra_accounts')->where('juntra_user_id', 52)->value('user_id');
        $this->ask('50', $other)->assertOk()->assertJsonPath('data.birth_date', null);
    }

    public function test_input_is_validated(): void
    {
        $this->withToken('server-token')->postJson(self::URL, [])->assertStatus(422);
        $this->withToken('server-token')->postJson(self::URL, ['user_ref' => 'a b'])->assertStatus(422);
        $this->withToken('server-token')->postJson(self::URL, ['user_ref' => '50', 'thaiprompt_user_id' => 'x'])->assertStatus(422);
    }
}
