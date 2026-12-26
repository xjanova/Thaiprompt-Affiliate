<?php

namespace Tests\Feature\Moderation;

use App\Models\PartyBan;
use App\Models\PartyBlock;
use App\Models\PartyReport;
use App\Models\Setting;
use App\Models\User;
use App\Services\Moderation\ModerationException;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyModerationService;
use App\Services\Moderation\PartyReputationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\TestCase;

/**
 * ระบบบล็อก / รายงาน / แบน ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์) — ต้องใช้ MySQL
 *
 * - รายงานได้เฉพาะคนที่อยู่ในธุรกรรมเดียวกัน · 1 รายงานต่อ ผู้รายงาน+เป้าหมาย+ธุรกรรม
 * - คะแนน: open หักครึ่ง · upheld หักเต็ม · voided (ปลดคะแนน) ไม่หัก
 * - บล็อก idempotent และมีผลสองทาง · excludedRiderUserIds รวมไรเดอร์ที่บล็อก/ถูกบล็อก/ถูกแบน
 * - แบนไรเดอร์ = ระงับบัญชีไรเดอร์ · ปลดแบน = ยกเลิกระงับ (เฉพาะที่ระงับจากระบบนี้)
 */
#[Group('moderation')]
class PartyModerationTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Cache::flush();
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
    }

    public function test_buyer_reports_rider_of_shared_order_once_and_score_counts_open_at_half(): void
    {
        $buyer = User::factory()->create();
        $rider = $this->makeRider();
        $order = $this->makeShopOrder($buyer);
        $this->makeJobFor($order, $rider, $buyer);

        Sanctum::actingAs($buyer);

        $payload = [
            'target_user_id' => $rider->user_id,
            'target_role' => 'rider',
            'category' => 'extra_money',
            'detail' => '<b>ขอเงินเพิ่ม 50 บาท</b>',
            'source_type' => 'shop',
            'source_id' => $order->id,
        ];

        $this->postJson('/api/v1/moderation/reports', $payload)
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.my_role', 'buyer');

        $report = PartyReport::firstOrFail();
        $this->assertSame('ขอเงินเพิ่ม 50 บาท', $report->detail, 'ตัด tag HTML ออก');
        $this->assertSame(20, $report->penalty_points);

        // ส่งซ้ำ → 409 ไม่สร้างแถวใหม่
        $this->postJson('/api/v1/moderation/reports', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_REPORTED');
        $this->assertSame(1, PartyReport::count());

        // open หักครึ่ง (20 → 10)
        $this->getJson("/api/v1/moderation/reputation/rider/{$rider->user_id}")
            ->assertOk()
            ->assertJsonPath('data.score', 90)
            ->assertJsonPath('data.reports_total', 1)
            ->assertJsonPath('data.level', 'good')
            ->assertJsonPath('data.by_category.ขอเงินเพิ่ม', 1);
    }

    public function test_stranger_cannot_report_and_category_must_match_target_role(): void
    {
        $buyer = User::factory()->create();
        $stranger = User::factory()->create();
        $rider = $this->makeRider();
        $order = $this->makeShopOrder($buyer);
        $this->makeJobFor($order, $rider, $buyer);

        Sanctum::actingAs($stranger);
        $this->postJson('/api/v1/moderation/reports', [
            'target_user_id' => $rider->user_id,
            'target_role' => 'rider',
            'category' => 'rude',
            'source_type' => 'shop',
            'source_id' => $order->id,
        ])->assertStatus(403)->assertJsonPath('code', 'NOT_A_PARTY');

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/moderation/reports', [
            'target_user_id' => $rider->user_id,
            'target_role' => 'rider',
            'category' => 'not_as_described', // หมวดของร้าน ไม่ใช่ไรเดอร์
            'source_type' => 'shop',
            'source_id' => $order->id,
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_CATEGORY');

        $this->assertSame(0, PartyReport::count());
    }

    public function test_admin_uphold_deducts_full_points_and_void_restores_score(): void
    {
        $buyer = User::factory()->create();
        $admin = User::factory()->create();
        $rider = $this->makeRider();
        $order = $this->makeShopOrder($buyer);
        $this->makeJobFor($order, $rider, $buyer);

        $moderation = app(PartyModerationService::class);
        $reputation = app(PartyReputationService::class);

        $report = $moderation->report($buyer, 'buyer', (int) $rider->user_id, 'rider', 'rude', null, 'shop', (int) $order->id);

        $moderation->adminResolve($report, $admin, 'upheld', 30, 'ยืนยันจากแชท');
        $this->assertSame(70, $reputation->summaryFor((int) $rider->user_id, 'rider')['score']);
        $this->assertSame('watch', $reputation->summaryFor((int) $rider->user_id, 'rider')['level']);

        // ปลดคะแนน
        $moderation->adminResolve($report->fresh(), $admin, 'voided', null, 'ร้องเรียนไม่เป็นธรรม');
        $summary = $reputation->summaryFor((int) $rider->user_id, 'rider');
        $this->assertSame(100, $summary['score']);
        $this->assertSame(0, $summary['reports_total']);
        $this->assertSame('voided', $report->fresh()->status);
    }

    public function test_block_is_idempotent_two_way_and_feeds_rider_exclusions(): void
    {
        $buyer = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        $storeUserId = (int) $order->seller->user_id;
        $store = User::findOrFail($storeUserId);
        $blockedRider = $this->makeRider();
        $blockingRider = $this->makeRider();
        $bannedRider = $this->makeRider();
        $freeRider = $this->makeRider();

        $blocks = app(PartyBlockService::class);

        // ร้านบล็อกไรเดอร์ (ไม่ต้องมีธุรกรรมร่วม) — ซ้ำได้แถวเดิม
        $first = $blocks->block($store, 'store', (int) $blockedRider->user_id, 'rider', 'มาช้าประจำ');
        $again = $blocks->block($store, 'store', (int) $blockedRider->user_id, 'rider');
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, PartyBlock::count());

        // ไรเดอร์บล็อกผู้ซื้อ
        $blocks->block(User::findOrFail($blockingRider->user_id), 'rider', (int) $buyer->id, 'buyer');

        // แบนไรเดอร์ทั้งแพลตฟอร์ม
        PartyBan::create(['user_id' => $bannedRider->user_id, 'role' => 'rider', 'reason' => 'ทดสอบ']);

        $this->assertTrue($blocks->isBlockedEitherWay((int) $blockedRider->user_id, 'rider', $storeUserId, 'store'));
        $this->assertFalse($blocks->isBlockedEitherWay((int) $blockedRider->user_id, 'rider', $storeUserId, 'buyer'), 'บทบาทต่างกัน = คนละฝ่าย');

        $excluded = $blocks->excludedRiderUserIds([
            ['user_id' => (int) $buyer->id, 'role' => 'buyer'],
            ['user_id' => $storeUserId, 'role' => 'store'],
        ]);
        sort($excluded);
        $expected = [(int) $blockedRider->user_id, (int) $blockingRider->user_id, (int) $bannedRider->user_id];
        sort($expected);
        $this->assertSame($expected, $excluded);
        $this->assertNotContains((int) $freeRider->user_id, $excluded);

        $this->assertTrue($blocks->unblock($store, 'store', (int) $blockedRider->user_id, 'rider'));
        $this->assertFalse($blocks->unblock($store, 'store', (int) $blockedRider->user_id, 'rider'));
    }

    public function test_block_with_source_requires_both_parties(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        $blocks = app(PartyBlockService::class);

        $this->expectException(ModerationException::class);
        $blocks->block($other, 'buyer', (int) $order->seller->user_id, 'store', null, $order);
    }

    public function test_ban_rider_suspends_account_and_unban_restores_it(): void
    {
        $admin = User::factory()->create();
        $rider = $this->makeRider(['availability' => 'offline']);
        $moderation = app(PartyModerationService::class);

        $moderation->ban((int) $rider->user_id, 'rider', $admin, 'ขอเงินเพิ่มซ้ำหลายครั้ง', now()->addDays(7));

        $rider->refresh();
        $this->assertTrue($moderation->isPlatformBanned((int) $rider->user_id, 'rider'));
        $this->assertSame('suspended', $rider->status);
        $this->assertNotNull($rider->suspended_at);
        $this->assertStringStartsWith(PartyModerationService::RIDER_SUSPEND_PREFIX, (string) $rider->suspension_reason);
        $this->assertSame('risk', app(PartyReputationService::class)->summaryFor((int) $rider->user_id, 'rider')['level']);

        $this->assertTrue($moderation->unban((int) $rider->user_id, 'rider', $admin));
        $rider->refresh();
        $this->assertFalse($moderation->isPlatformBanned((int) $rider->user_id, 'rider'));
        $this->assertSame('approved', $rider->status);
        $this->assertNull($rider->suspended_at);
    }

    public function test_expired_ban_is_lifted_by_command(): void
    {
        $user = User::factory()->create();
        PartyBan::create(['user_id' => $user->id, 'role' => 'buyer', 'reason' => 'ทดสอบ', 'banned_until' => now()->subMinute()]);

        $moderation = app(PartyModerationService::class);
        $this->assertFalse($moderation->isPlatformBanned((int) $user->id, 'buyer'), 'หมดเวลาแล้ว = ไม่มีผล');

        $this->artisan('moderation:lift-expired-bans')->assertSuccessful();
        $this->assertNotNull(PartyBan::first()->lifted_at);
    }

    public function test_order_block_reason_covers_banned_buyer_banned_store_and_blocks(): void
    {
        $buyer = User::factory()->create();
        $admin = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        $storeUserId = (int) $order->seller->user_id;
        $moderation = app(PartyModerationService::class);

        $this->assertNull($moderation->orderBlockReason((int) $buyer->id, $storeUserId));

        app(PartyBlockService::class)->block(User::findOrFail($storeUserId), 'store', (int) $buyer->id, 'buyer');
        $this->assertNotNull($moderation->orderBlockReason((int) $buyer->id, $storeUserId));
        PartyBlock::query()->delete();

        $moderation->ban($storeUserId, 'store', $admin, 'ของไม่ตรงปกซ้ำ');
        $this->assertSame('ร้านนี้ถูกระงับการขายชั่วคราว', $moderation->orderBlockReason((int) $buyer->id, $storeUserId));
        $moderation->unban($storeUserId, 'store', $admin);

        $moderation->ban((int) $buyer->id, 'buyer', $admin, 'สั่งแกล้ง');
        $this->assertStringContainsString('ผู้ซื้อ', (string) $moderation->orderBlockReason((int) $buyer->id, $storeUserId));
    }

    public function test_parties_endpoint_lists_other_parties_for_rider_job(): void
    {
        $buyer = User::factory()->create();
        $rider = $this->makeRider();
        $order = $this->makeFreshMarketOrder($buyer);
        $job = $this->makeJobFor($order, $rider, $buyer);

        Sanctum::actingAs(User::findOrFail($rider->user_id));

        $response = $this->getJson("/api/v1/moderation/parties/rider-job/{$job->id}")
            ->assertOk()
            ->assertJsonPath('data.my_roles', ['rider']);

        $roles = collect($response->json('data.parties'))->pluck('role')->sort()->values()->all();
        $this->assertSame(['buyer', 'store'], $roles);

        // บล็อกผ่าน API → parties แสดง blocked_by_me · ปลดบล็อกผ่าน DELETE
        $this->postJson('/api/v1/moderation/blocks', [
            'target_user_id' => $buyer->id,
            'target_role' => 'buyer',
            'source_type' => 'rider-job',
            'source_id' => $job->id,
        ])->assertOk()->assertJsonPath('data.my_role', 'rider');

        $buyerRow = collect($this->getJson("/api/v1/moderation/parties/rider-job/{$job->id}")->json('data.parties'))->firstWhere('role', 'buyer');
        $this->assertTrue($buyerRow['blocked_by_me']);

        $this->getJson('/api/v1/moderation/blocks')->assertOk()->assertJsonCount(1, 'data.blocks');

        $this->deleteJson('/api/v1/moderation/blocks', ['target_user_id' => $buyer->id, 'target_role' => 'buyer'])
            ->assertOk()->assertJsonPath('data.removed', true);
        $this->assertSame(0, PartyBlock::count());

        // คนนอกดู parties ไม่ได้
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/moderation/parties/rider-job/{$job->id}")->assertStatus(403);
    }

    public function test_web_pages_and_admin_screens_render_and_resolve(): void
    {
        $buyer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $rider = $this->makeRider();
        $riderUser = User::findOrFail($rider->user_id);
        $order = $this->makeShopOrder($buyer);
        $job = $this->makeJobFor($order, $rider, $buyer);

        // ไรเดอร์เปิดหน้างานบนเว็บ → เห็นกล่องคะแนน/รายงานของผู้ซื้อ
        $html = $this->actingAs($riderUser)->get(route('user.rider.jobs.show', $job))->assertOk()->getContent();
        $this->assertStringContainsString('tpPartyActions', $html);
        $this->assertStringContainsString('ความน่าไว้ใจ', $html);

        // ผู้ซื้อเปิดหน้าออเดอร์ → เห็นกล่องคะแนน/รายงานของไรเดอร์
        $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()->assertSee('tpPartyActions', false);

        // รายงานผ่าน JSON ของเว็บ (session)
        $this->actingAs($riderUser)->postJson(route('user.moderation.reports.store'), [
            'target_user_id' => $buyer->id,
            'target_role' => 'buyer',
            'category' => 'no_receive',
            'source_type' => 'rider-job',
            'source_id' => $job->id,
            'also_block' => true,
        ])->assertStatus(201)->assertJsonPath('data.my_role', 'rider');
        $this->assertSame(1, PartyBlock::where('blocker_user_id', $riderUser->id)->where('blocked_role', 'buyer')->count());

        $this->actingAs($riderUser)->get(route('user.moderation.index'))->assertOk()->assertSee('รายชื่อที่บล็อก');

        $report = PartyReport::firstOrFail();

        $this->actingAs($admin)->get(route('admin.moderation.reports.index'))->assertOk()->assertSee('ไม่รับของ/ติดต่อไม่ได้');
        $this->actingAs($admin)->get(route('admin.moderation.reports.show', $report))->assertOk();
        $this->actingAs($admin)->get(route('admin.moderation.blocks.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.moderation.party', ['buyer', $buyer->id]))->assertOk();

        $this->actingAs($admin)->post(route('admin.moderation.reports.resolve', $report), ['status' => 'upheld', 'penalty_points' => 12])
            ->assertRedirect(route('admin.moderation.reports.show', $report));
        $this->assertSame('upheld', $report->fresh()->status);
        $this->assertSame(88, app(PartyReputationService::class)->summaryFor((int) $buyer->id, 'buyer')['score']);

        $this->actingAs($admin)->post(route('admin.moderation.bans.store'), ['user_id' => $rider->user_id, 'role' => 'rider', 'reason' => 'ทดสอบแบน', 'days' => 3])
            ->assertSessionHas('success');
        $this->assertSame('suspended', $rider->fresh()->status);
        $this->actingAs($admin)->get(route('admin.moderation.bans.index'))->assertOk()->assertSee('ทดสอบแบน');
        $this->actingAs($admin)->post(route('admin.moderation.bans.lift'), ['user_id' => $rider->user_id, 'role' => 'rider'])
            ->assertSessionHas('success');
        $this->assertSame('approved', $rider->fresh()->status);
    }

    public function test_summaries_for_is_batched(): void
    {
        $buyer = User::factory()->create();
        $riders = [$this->makeRider(), $this->makeRider(), $this->makeRider()];
        $moderation = app(PartyModerationService::class);

        foreach ($riders as $i => $rider) {
            $order = $this->makeShopOrder($buyer);
            $this->makeJobFor($order, $rider, $buyer);
            if ($i > 0) {
                $moderation->report($buyer, 'buyer', (int) $rider->user_id, 'rider', 'late_no_show', null, 'shop', (int) $order->id);
            }
        }

        $ids = array_map(fn ($r) => (int) $r->user_id, $riders);

        \DB::enableQueryLog();
        $summaries = app(PartyReputationService::class)->summariesFor($ids, 'rider');
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertSame(2, $queries, 'สรุปคะแนนหลายคน = 2 query');
        $this->assertSame(100, $summaries[$ids[0]]['score']);
        $this->assertSame(95, $summaries[$ids[1]]['score']);
        $this->assertSame(1, $summaries[$ids[2]]['reports_total']);

        $this->getJson('/api/v1/moderation/categories/rider')->assertUnauthorized();
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/moderation/categories/rider')->assertOk()->assertJsonPath('data.categories.0.key', 'late_no_show');
    }
}
