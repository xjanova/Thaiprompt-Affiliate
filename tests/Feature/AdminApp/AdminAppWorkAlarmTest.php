<?php

namespace Tests\Feature\AdminApp;

use App\Models\AdminPushToken;
use App\Models\AdminWorkAlert;
use App\Models\FortuneReading;
use App\Models\FortuneTakeoverLog;
use App\Models\User;
use App\Services\AdminApp\WorkAlerts\WorkAlertCatalog;
use App\Services\AdminApp\WorkAlerts\WorkAlertEngine;
use App\Services\Fcm\FcmHttpV1Client;
use App\Services\Fcm\FcmSendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 🚨 เสียงเตือนงานด่วนของแอปแอดมิน — ดังเมื่อไร ดังซ้ำกี่ครั้ง ใครได้ และหยุดเมื่อไร
 */
#[Group('admin-app')]
class AdminAppWorkAlarmTest extends TestCase
{
    use BuildsAdminAppWorld;
    use RefreshDatabase;

    private \ArrayObject $sends;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sends = $sends = new \ArrayObject;
        $fcm = Mockery::mock(FcmHttpV1Client::class);
        $fcm->shouldReceive('isConfigured')->andReturn(true);
        $fcm->shouldReceive('send')->andReturnUsing(function ($token, $data, $notification, $android, $extra) use ($sends) {
            $sends[] = compact('token', 'data', 'notification', 'android', 'extra');

            return new FcmSendResult(true, false, null, 200);
        });
        $this->app->instance(FcmHttpV1Client::class, $fcm);
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminAppWorld();
        parent::tearDown();
    }

    public function test_every_work_type_reads_its_real_queue(): void
    {
        $catalog = app(WorkAlertCatalog::class);

        foreach (WorkAlertCatalog::TYPES as $type => $def) {
            $this->assertSame(['items' => [], 'count' => 0], array_slice($catalog->read($type, now()), 0, 2), $type);
            $message = WorkAlertCatalog::message($type, ['items' => ['i1' => '1', 'i2' => '2'], 'count' => 2, 'amount' => 10.0], ['i2']);
            $this->assertStringContainsString('2', $message['body'], $type);
            $this->assertStringNotContainsString('มีงานรอ', $message['body'], $type.' ต้องมีข้อความของตัวเอง');
            $this->assertStringStartsWith('/', $def['legacy_route']);
        }
    }

    public function test_urgent_work_rings_new_apps_and_repeats_until_the_limit(): void
    {
        $admin = $this->makeAdmin();
        $this->device($admin, 'new-phone');
        $this->device($admin, 'old-phone', alarmVersion: 0);

        $this->makeBill(39.11); // ค้างอยู่ก่อนเปิดใช้
        $this->tick();
        $this->assertCount(0, $this->sends, 'รอบแรกจำของเดิมไว้เฉย ๆ');

        $this->makeBill(39.12);
        $this->tick();
        $this->assertCount(2, $this->sends);

        $new = $this->sentTo('new-phone')[0];
        $this->assertNull($new['notification'], 'data ล้วน — โค้ดในแอปเป็นคนส่งเสียง');
        $this->assertSame(['alert', 'alarm', 'bills_awaiting', '1', '2', '/work?tab=bills'], [
            $new['data']['kind'], $new['data']['level'], $new['data']['type'], $new['data']['ring'], $new['data']['count'], $new['data']['route'],
        ]);
        $this->assertSame('600s', $new['extra']['android']['ttl'], 'เครื่องปิดอยู่นาน ๆ ไม่ดังย้อนหลัง');

        $old = $this->sentTo('old-phone')[0];
        $this->assertSame(['type' => 'bills_awaiting', 'route' => '/work?tab=bills', 'count' => '2'], $old['data']);
        $this->assertStringContainsString('2 บิล', $old['notification']['body']);
        $this->assertSame('admin_ops_alerts', $old['android']['channel_id']);

        // ยังไม่มีใครกดจัดการ → ดังซ้ำเฉพาะแอปรุ่นใหม่ จนครบ 3 ครั้งแล้วเงียบ
        for ($i = 0; $i < 15; $i++) {
            $this->travel(2)->minutes();
            $this->tick();
        }
        $this->assertSame(['1', '2', '3'], array_map(fn ($s) => $s['data']['ring'], $this->sentTo('new-phone')));
        $this->assertCount(1, $this->sentTo('old-phone'));
        $this->assertCount(1, array_unique(array_map(fn ($s) => $s['data']['alert_id'], $this->sentTo('new-phone'))), 'รอบเดียวกัน');
    }

    public function test_claiming_silences_every_other_phone_and_stops_the_repeats(): void
    {
        [$mai, $nok] = [$this->makeAdmin(['name' => 'แอดมินหนึ่ง']), $this->makeAdmin(['name' => 'แอดมินสอง'])];
        $maiToken = $this->device($mai, 'mai-phone');
        $this->device($nok, 'nok-phone');
        $this->tick();
        $this->makeBill(39.21);
        $this->tick();
        $uid = $this->sentTo('mai-phone')[0]['data']['alert_id'];

        $this->withToken($maiToken)->postJson('/api/admin/ops/alerts/bills_awaiting/claim', ['alert_id' => $uid])
            ->assertOk()->assertJsonPath('data.state', 'claimed');

        $this->assertCount(1, $this->sentTo('mai-phone'), 'เครื่องที่กดหยุดเองแล้ว');
        $stop = $this->sentTo('nok-phone')[1]['data'];
        $this->assertSame(['stop', 'claimed', 'แอดมินหนึ่ง', $uid], [$stop['kind'], $stop['reason'], $stop['by'], $stop['alert_id']]);

        // อีกคนกดทีหลัง = บอกว่ามีคนรับแล้ว ไม่ส่งซ้ำ
        $this->actAs($nok);
        $this->postJson('/api/admin/ops/alerts/bills_awaiting/claim', ['alert_id' => $uid])
            ->assertOk()->assertJsonPath('data.state', 'already')->assertJsonPath('data.claimed_by', 'แอดมินหนึ่ง');
        $this->postJson('/api/admin/ops/alerts/bills_awaiting/claim', ['alert_id' => 'old-round'])->assertOk()->assertJsonPath('data.state', 'gone');
        $this->postJson('/api/admin/ops/alerts/nothing/claim')->assertStatus(404);

        $before = count($this->sends);
        $this->travel(10)->minutes();
        $this->tick();
        $this->assertCount($before, $this->sends, 'รับแล้วไม่ดังซ้ำ');

        // รับไว้แต่ไม่ทำ → สะกิดแบบแจ้งธรรมดาครั้งเดียว
        $this->travel(6)->minutes();
        $this->tick();
        $this->travel(10)->minutes();
        $this->tick();
        $reminders = array_slice($this->sends->getArrayCopy(), $before);
        $this->assertCount(2, $reminders, 'เครื่องละครั้งเดียว');
        $this->assertSame(['notice', 'reminder'], [$reminders[0]['data']['level'], $reminders[0]['data']['ring']]);
        $this->assertStringContainsString('แอดมินหนึ่ง', $reminders[0]['data']['body']);
    }

    public function test_finishing_the_work_anywhere_stops_the_alarm_at_once(): void
    {
        $admin = $this->makeAdmin();
        $this->device($admin, 'phone');
        $this->tick();
        $bill = $this->makeBill(39.31);
        $this->tick();
        $this->actAs($admin);

        // ทำรายการอื่นที่ไม่เกี่ยว → ยังเตือนอยู่
        $this->deleteJson('/api/admin/devices/push-token', ['token' => 'nothing'])->assertOk();
        $this->assertCount(1, $this->sends);

        // งานหมดจากคิวพร้อมกับที่แอดมินทำรายการ → สั่งหยุดทันที ไม่รอรอบ 2 นาที
        $bill->forceFill(['slip_received_at' => null])->save();
        $this->deleteJson('/api/admin/devices/push-token', ['token' => 'nothing'])->assertOk();
        $this->assertCount(2, $this->sends);
        $this->assertSame(['stop', 'handled'], [$this->sends[1]['data']['kind'], $this->sends[1]['data']['reason']]);
        $this->assertNotNull(AdminWorkAlert::query()->where('type', 'bills_awaiting')->value('closed_at'));

        // ระบบเคลียร์งานเอง (ไม่มีแอดมินทำ) → รอบถัดไปของคำสั่งสั่งหยุดให้
        $this->travel(5)->minutes();
        $auto = $this->makeBill(39.32);
        $this->tick();
        $auto->forceFill(['slip_received_at' => null])->save();
        $this->travel(2)->minutes();
        $this->tick();
        $this->assertSame(['alert', 'stop'], array_map(fn ($s) => $s['data']['kind'], array_slice($this->sends->getArrayCopy(), 2)));
    }

    public function test_new_work_while_the_first_alarm_is_unanswered_joins_one_alarm(): void
    {
        $this->device($this->makeAdmin(), 'phone');
        $this->tick();
        $first = $this->makeBill(39.41);
        $this->tick();
        $this->travel(2)->minutes();
        $this->makeBill(39.42);
        $this->tick();
        $this->assertCount(1, $this->sends, 'เพิ่งดังไป 2 นาที ยังไม่มีคนรับ → รอรอบดังซ้ำ');

        $this->travel(4)->minutes();
        $this->tick();
        $this->assertCount(2, $this->sends);
        $this->assertSame(['1', '2'], [$this->sends[1]['data']['ring'], $this->sends[1]['data']['count']]);

        // ใบแรกเสร็จแล้วแต่ใบสองยังอยู่ → ยังไม่ถือว่าจบ
        $first->forceFill(['slip_received_at' => null])->save();
        $this->travel(2)->minutes();
        $this->tick();
        $this->assertNull(AdminWorkAlert::query()->where('type', 'bills_awaiting')->value('closed_at'));
    }

    public function test_a_customer_who_asks_again_after_an_answer_rings_again(): void
    {
        $admin = $this->makeAdmin();
        $this->device($admin, 'phone');
        $this->tick();
        $reading = $this->makeReading();
        $this->customerAsks($reading);
        $this->tick();
        $this->assertSame('/chat/'.$reading->id, $this->sends[0]['data']['route'], 'คำขอเดียว → เปิดห้องแชทนั้นเลย');

        // พิมพ์ย้ำระหว่างรอ = เรื่องเดิม
        $this->customerAsks($reading);
        $this->travel(2)->minutes();
        $this->tick();
        $this->assertCount(1, $this->sends);

        // แอดมินตอบแล้ว ลูกค้าขออีก = เรื่องใหม่
        FortuneTakeoverLog::query()->create(['fortune_reading_id' => $reading->id, 'user_id' => $admin->id,
            'action' => FortuneTakeoverLog::ACTION_MESSAGE, 'message' => 'ตอบแล้วค่ะ']);
        $this->travel(2)->minutes();
        $this->tick();
        $this->customerAsks($reading);
        $this->travel(2)->minutes();
        $this->tick();
        $this->assertSame(['alert', 'stop', 'alert'], array_map(fn ($s) => $s['data']['kind'], $this->sends->getArrayCopy()));
    }

    public function test_money_work_only_reaches_admins_who_may_approve_it(): void
    {
        $boss = $this->makeSuperAdmin();
        $staff = $this->makeAdmin();
        $this->device($boss, 'boss-phone');
        $this->device($staff, 'staff-phone');
        $this->tick();

        DB::table('payment_transactions')->insert($this->slipBillRow($boss));
        $this->tick();
        $this->assertCount(1, $this->sentTo('boss-phone'));
        $this->assertSame(['topup_slips', 'alarm'], [$this->sentTo('boss-phone')[0]['data']['type'], $this->sentTo('boss-phone')[0]['data']['level']]);
        $this->assertCount(0, $this->sentTo('staff-phone'));

        $this->actAs($staff);
        $types = collect($this->getJson('/api/admin/ops/alerts')->assertOk()->json('data.types'))->pluck('level', 'type');
        $this->assertFalse($types->has('topup_slips'));
        $this->assertSame('notice', $types['withdrawals_pending']);
        $this->getJson('/api/admin/ops/alerts')->assertJsonPath('data.active', []);
        $this->postJson('/api/admin/ops/alerts/topup_slips/claim')->assertStatus(404);

        $this->actAs($boss);
        $this->getJson('/api/admin/ops/alerts')->assertOk()
            ->assertJsonPath('data.active.0.type', 'topup_slips')
            ->assertJsonPath('data.active.0.should_ring', true)
            ->assertJsonPath('data.active.0.route', '/finance/topup-slips');
        $this->travel(WorkAlertEngine::FRESH_MINUTES + 1)->minutes();
        $this->getJson('/api/admin/ops/alerts')->assertJsonPath('data.active.0.should_ring', false);
    }

    public function test_test_alarm_goes_through_fcm_to_the_calling_phone_only(): void
    {
        Sleep::fake();
        $admin = $this->makeAdmin();
        $token = $this->device($admin, 'my-phone');
        $this->device($admin, 'other-phone');

        $this->withToken($token)->postJson('/api/admin/devices/test-alarm', ['delay_seconds' => 10])
            ->assertOk()->assertJsonPath('data.delay_seconds', 10);
        Sleep::assertSleptTimes(1);
        $this->assertSame(['my-phone'], array_map(fn ($s) => rtrim(substr($s['token'], 0, 8), '_'), $this->sends->getArrayCopy()));
        $this->assertSame(['test', 'alarm'], [$this->sends[0]['data']['type'], $this->sends[0]['data']['level']]);
        $this->assertSame(0, AdminWorkAlert::query()->count(), 'ไม่แตะงานจริง');

        // เครื่องที่ยังไม่ลงทะเบียน / แอปรุ่นเก่า → บอกตรง ๆ
        AdminPushToken::query()->update(['alarm_version' => 0]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/admin/devices/test-alarm')->assertStatus(409)
            ->assertJsonPath('error_code', 'DEVICE_NOT_REGISTERED');
    }

    public function test_the_app_reports_that_it_can_ring(): void
    {
        $this->actAs($this->makeAdmin());
        $body = ['token' => str_repeat('t', 40), 'platform' => 'android'];

        $this->postJson('/api/admin/devices/push-token', $body + ['alarm_version' => 1])->assertOk()->assertJsonPath('data.alarm_version', 1);
        $this->postJson('/api/admin/devices/push-token', $body)->assertOk()->assertJsonPath('data.alarm_version', 0);
        $this->postJson('/api/admin/devices/push-token', $body + ['alarm_version' => 'x'])->assertStatus(422);
    }

    // ────────────────────────────────────────────────────────────

    private function tick(): void
    {
        $this->artisan('admin-app:push-alerts')->assertSuccessful();
    }

    private function makeBill(float $amount): FortuneReading
    {
        static $n = 3000;
        $id = '6155000000'.(++$n);

        return $this->makeReading(['facebook_user_id' => $id, 'platform_user_id' => $id,
            'conversation_status' => FortuneReading::STATUS_PENDING_PAYMENT, 'amount_paid' => $amount, 'slip_received_at' => now()]);
    }

    private function customerAsks(FortuneReading $reading): void
    {
        FortuneTakeoverLog::query()->create(['fortune_reading_id' => $reading->id, 'user_id' => null,
            'action' => FortuneTakeoverLog::ACTION_MESSAGE, 'reason' => FortuneReading::TAKEOVER_REASON_CUSTOMER_REQUEST,
            'message' => '🙋 ลูกค้าขอคุยกับคน: ขอคุยกับแอดมิน']);
    }

    /** ลงทะเบียนเครื่อง — คืน Sanctum token ของเครื่องนั้น */
    private function device(User $admin, string $name, int $alarmVersion = 1): string
    {
        $sanctum = $admin->createToken($name, ['admin']);
        AdminPushToken::query()->create(['user_id' => $admin->id, 'access_token_id' => $sanctum->accessToken->id,
            'token' => str_pad($name, 40, '_'), 'platform' => 'android', 'alarm_version' => $alarmVersion]);

        return $sanctum->plainTextToken;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sentTo(string $name): array
    {
        return array_values(array_filter($this->sends->getArrayCopy(), fn ($s) => $s['token'] === str_pad($name, 40, '_')));
    }

    /**
     * @return array<string, mixed>
     */
    private function slipBillRow(User $user): array
    {
        return ['transaction_id' => 'TXN-ALARM-1', 'user_id' => $user->id, 'type' => 'wallet_topup',
            'payment_method' => \App\Services\PaymentGatewayService::BANK_SLIP_METHOD, 'status' => 'pending',
            'amount' => 100.07, 'metadata' => json_encode(['original_amount' => 100]), 'created_at' => now(), 'updated_at' => now()];
    }
}
