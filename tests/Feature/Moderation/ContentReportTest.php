<?php

namespace Tests\Feature\Moderation;

use App\Models\LiveComment;
use App\Models\LiveSession;
use App\Models\PartyBlock;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\Live\LiveSettings;
use App\Services\Moderation\ContentReportService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * แจ้งเนื้อหาไม่เหมาะสมจากแอป (POST /api/v1/moderation/content-reports)
 *
 * - เปิดตั๋วให้ทีมงานครั้งเดียวต่อเนื้อหา · เจ้าของเนื้อหาหาเองที่ server
 * - บล็อกพร้อมกันได้: ไลฟ์ของคนนั้นหายจากรายการ และแชทเขตส่งหากันไม่ได้ทั้งสองทาง
 */
class ContentReportTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/moderation/content-reports';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        Notification::fake();
        Cache::flush();
    }

    public function test_requires_login(): void
    {
        $this->postJson(self::URL, ['content_type' => 'product', 'content_id' => 1, 'reason' => 'spam'])->assertUnauthorized();
    }

    public function test_reasons_are_listed_for_the_app(): void
    {
        Sanctum::actingAs($this->makeBuyer());

        $res = $this->getJson(self::URL.'/reasons')->assertOk();
        $this->assertSame(array_keys(ContentReportService::REASONS), array_column($res->json('data.reasons'), 'code'));
    }

    public function test_reporting_a_product_opens_one_ticket_even_when_sent_twice(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store);
        $buyer = $this->makeBuyer();
        Sanctum::actingAs($buyer);

        $body = ['content_type' => 'product', 'content_id' => $product->id, 'reason' => 'illegal', 'detail' => '<b>ของปลอม</b>'];
        $this->postJson(self::URL, $body)->assertCreated()
            ->assertJsonPath('data.blocked', false)
            ->assertJsonPath('data.owner_user_id', $seller->id);
        $this->postJson(self::URL, $body)->assertCreated();

        $tickets = Ticket::where('user_id', $buyer->id)->get();
        $this->assertCount(1, $tickets);
        $this->assertSame('high', $tickets[0]->priority);
        $this->assertStringContainsString('#'.$product->id, $tickets[0]->description);
        $this->assertStringContainsString('ของปลอม', $tickets[0]->description);
        $this->assertStringNotContainsString('<b>', $tickets[0]->description);
    }

    public function test_unknown_content_own_content_and_bad_reason_are_refused(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store);
        Sanctum::actingAs($seller);

        $this->postJson(self::URL, ['content_type' => 'product', 'content_id' => 999999, 'reason' => 'spam'])
            ->assertNotFound()->assertJsonPath('code', 'CONTENT_NOT_FOUND');
        $this->postJson(self::URL, ['content_type' => 'product', 'content_id' => $product->id, 'reason' => 'spam'])
            ->assertUnprocessable();
        $this->postJson(self::URL, ['content_type' => 'product', 'content_id' => $product->id, 'reason' => 'ไม่มีจริง'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->assertSame(0, Ticket::where('user_id', $seller->id)->count());
    }

    public function test_blocking_from_a_live_hides_that_hosts_lives(): void
    {
        $settings = app(LiveSettings::class);
        $settings->set('live.enabled', true);
        $settings->flush();

        [$seller, $store] = $this->makeSellerWithStore();
        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์ทดสอบ', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(['status' => LiveSession::STATUS_LIVE, 'started_at' => now()->subMinutes(5)])->save();

        Sanctum::actingAs($this->makeBuyer());
        $this->assertCount(1, $this->getJson('/api/v1/live')->assertOk()->json('data.live'));

        $this->postJson(self::URL, ['content_type' => 'live', 'content_id' => $live->id, 'reason' => 'sexual', 'also_block' => true])
            ->assertCreated()->assertJsonPath('data.blocked', true);
        $this->assertCount(0, $this->getJson('/api/v1/live')->assertOk()->json('data.live'));

        // คนอื่นยังเห็นตามเดิม
        Sanctum::actingAs($this->makeBuyer());
        $this->assertCount(1, $this->getJson('/api/v1/live')->assertOk()->json('data.live'));
    }

    public function test_reporting_a_live_comment_finds_its_writer(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์ทดสอบ', 'status' => LiveSession::STATUS_SCHEDULED]);
        $writer = $this->makeBuyer();
        $comment = LiveComment::create(['live_session_id' => $live->id, 'user_id' => $writer->id, 'body' => 'ข้อความไม่ดี', 'is_seller' => false]);

        $reader = $this->makeBuyer();
        Sanctum::actingAs($reader);
        $this->postJson(self::URL, ['content_type' => 'live_comment', 'content_id' => $comment->id, 'reason' => 'harassment', 'also_block' => true])
            ->assertCreated()->assertJsonPath('data.owner_user_id', $writer->id);

        $this->assertTrue(PartyBlock::where('blocker_user_id', $reader->id)->where('blocked_user_id', $writer->id)->exists());
        $this->assertStringContainsString('ข้อความไม่ดี', Ticket::where('user_id', $reader->id)->value('description'));
    }

    public function test_zone_chat_can_only_be_reported_by_the_person_who_got_a_message_and_block_stops_both_ways(): void
    {
        $manager = User::factory()->create(['role' => 'user']);
        $member = User::factory()->create(['role' => 'user']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$manager->id]), 'json', 'zone_map');
        ZoneManagerProfile::create(['user_id' => $manager->id, 'display_name' => 'ผู้จัดการทดสอบ', 'color' => '#A855F7']);
        ZoneMessage::create(['sender_id' => $member->id, 'recipient_id' => $manager->id, 'body' => 'ข้อความรบกวน']);

        // ผู้จัดการยังไม่เคยส่งข้อความหาสมาชิก → สมาชิกแจ้งไม่ได้
        Sanctum::actingAs($member);
        $this->postJson(self::URL, ['content_type' => 'zone_chat', 'content_id' => $manager->id, 'reason' => 'spam'])->assertNotFound();

        Sanctum::actingAs($manager);
        $this->postJson(self::URL, ['content_type' => 'zone_chat', 'content_id' => $member->id, 'reason' => 'harassment', 'also_block' => true])
            ->assertCreated()->assertJsonPath('data.blocked', true);

        $zones = app(ZoneMapService::class);
        $this->assertNotNull($zones->chatDeniedReason($manager, $member->id));
        $this->assertNotNull($zones->chatDeniedReason($member, $manager->id));
    }
}
