<?php

namespace Tests\Feature\OrderChat;

use App\Jobs\SendOrderCallPush;
use App\Models\FreshMarketSeller;
use App\Models\MobileDevice;
use App\Models\Notification;
use App\Models\OrderCall;
use App\Models\ShopInquiry;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\ExpoPushService;
use App\Services\Moderation\PartyBlockService;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\OrderChat\ShopCallReach;
use App\Services\VoiceAlerts\OrderPushPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * 📞 ลูกค้าโทรสอบถามร้านตอนร้านเปิด โดยยังไม่มีออเดอร์ (เจ้าของ 2026-12-30) — ต้องใช้ MySQL
 *
 * - เซิร์ฟเวอร์ตรวจเวลาเปิดร้านเอง · ร้านไม่มีแอป/หน้าเว็บที่รับได้ = โทรไม่ได้พร้อมเหตุผล
 * - รับได้เครื่องเดียว เครื่องอื่นเลิกดัง · ไม่รับ = มีในรายการสายและแจ้งเตือน · ไม่มีเบอร์โทรในคำตอบ
 * - กันก่อกวน: ต้องล็อกอิน จำกัดจำนวนครั้ง ร้านบล็อกได้ (ลูกค้าไม่รู้ว่าถูกบล็อก)
 */
#[Group('order-chat')]
class ShopInquiryCallTest extends TestCase
{
    use RefreshDatabase;

    private const SDP = "v=0\r\no=- 46117317 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\n";

    private const PHONE = '0812345678';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Cache::flush();
        config([
            'order_chat.calls.cloudflare_turn.key_id' => null,
            'order_chat.calls.own_turn.urls' => [],
            'order_chat.shop_calls.min_app_version' => '3.412.0',
        ]);
        app(OrderChatSettings::class)->forget();
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    private function freshShop(array $overrides = []): FreshMarketSeller
    {
        $seller = new FreshMarketSeller;
        $seller->forceFill($overrides + [
            'user_id' => User::factory()->create()->id,
            'shop_name' => 'ร้านป้าแดง',
            'phone' => self::PHONE,
            'address' => 'ตลาดทดสอบ',
            'latitude' => 18.79,
            'longitude' => 98.98,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'is_open' => true,
            'subscription_type' => 'free',
        ])->save();

        return $seller->fresh();
    }

    private function vendorStore(array $overrides = []): VendorStore
    {
        $store = new VendorStore;
        $store->forceFill($overrides + [
            'user_id' => User::factory()->create()->id,
            'store_name' => 'ร้านผ้าไหม',
            'store_slug' => 's-'.Str::lower(Str::random(8)),
            'store_phone' => self::PHONE,
            'subscription_status' => 'active',
            'status' => 'active',
            'is_active' => true,
        ])->save();

        return $store->fresh();
    }

    private function url(FreshMarketSeller|VendorStore $shop, string $suffix = ''): string
    {
        return '/api/v1/order-chat/shop-calls/'.ShopInquiry::typeOf($shop).'/'.$shop->id.$suffix;
    }

    /** ร้านเปิดหน้าเว็บค้างไว้ (รับสายได้) */
    private function openShopPage(FreshMarketSeller|VendorStore $shop): void
    {
        app(ShopCallReach::class)->markWebOpen((int) $shop->user_id);
    }

    private function device(int $userId, string $version, array $overrides = []): MobileDevice
    {
        return MobileDevice::create($overrides + [
            'device_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'platform' => 'android',
            'device_model' => 'Test',
            'device_brand' => 'Test',
            'os_version' => '14',
            'app_version' => $version,
            'push_token' => 'ExponentPushToken['.Str::random(22).']',
            'is_active' => true,
            'last_active_at' => now(),
        ]);
    }

    private function ring(User $caller, FreshMarketSeller|VendorStore $shop)
    {
        Sanctum::actingAs($caller);

        return $this->postJson($this->url($shop, '/calls'), ['offer_sdp' => self::SDP]);
    }

    private function owner(FreshMarketSeller|VendorStore $shop): User
    {
        return User::findOrFail($shop->user_id);
    }

    // =====================================================
    // โทรติด รับสาย วางสาย
    // =====================================================

    public function test_customer_calls_an_open_shop_and_the_shop_page_answers(): void
    {
        foreach ([$this->freshShop(), $this->vendorStore()] as $shop) {
            $buyer = User::factory()->create(['name' => 'สมชาย ใจดี', 'phone' => '0899999999']);
            $owner = $this->owner($shop);

            // หน้าเว็บร้านถามสายเข้า = บอกระบบว่ารับสายได้
            Sanctum::actingAs($owner);
            $this->getJson('/api/v1/order-chat/shop-calls/listen?web=1')->assertOk()->assertJsonPath('data', null);

            Sanctum::actingAs($buyer);
            $this->getJson($this->url($shop))->assertOk()->assertJsonPath('data.can_call', true)->assertJsonPath('data.reason', null);
            $this->getJson($this->url($shop, '/ice-servers'))->assertOk()->assertJsonStructure(['data' => ['ice_servers']]);

            $started = $this->ring($buyer, $shop)->assertCreated()
                ->assertJsonPath('data.status', 'ringing')
                ->assertJsonPath('data.order.type', 'inquiry')
                ->assertJsonPath('data.peer.name', ShopInquiry::nameOf($shop))
                ->assertJsonPath('data.peer.role_label', 'ร้าน');
            $this->assertStringNotContainsString(self::PHONE, $started->getContent());
            $callId = $started->json('data.id');

            Sanctum::actingAs($owner);
            $ringing = $this->getJson('/api/v1/order-chat/shop-calls/listen?web=1')->assertOk()
                ->assertJsonPath('data.id', $callId)
                ->assertJsonPath('data.peer.name', 'สมชาย ใ.')
                ->assertJsonPath('data.peer.role_label', 'ลูกค้า')
                ->assertJsonPath('data.order.number', ShopInquiry::nameOf($shop));
            $this->assertStringNotContainsString('0899999999', $ringing->getContent());
            // จอรับสายของหน้าออเดอร์ต้องไม่ขึ้นสายนี้ซ้อน
            $this->getJson('/api/v1/order-chat/calls/incoming')->assertOk()->assertJsonPath('data', null);
            $this->getJson("/api/v1/order-chat/calls/{$callId}/ice-servers")->assertOk();
            $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => self::SDP])->assertOk()->assertJsonPath('data.status', 'accepted');

            Sanctum::actingAs($buyer);
            $this->getJson("/api/v1/order-chat/calls/{$callId}")->assertOk()->assertJsonPath('data.answer_sdp', self::SDP);
            $this->postJson("/api/v1/order-chat/calls/{$callId}/hangup")->assertOk()->assertJsonPath('data.status', 'ended');

            Sanctum::actingAs($owner);
            $this->getJson('/api/v1/order-chat/shop-calls/recent')->assertOk()
                ->assertJsonCount(1, 'data.calls')
                ->assertJsonPath('data.calls.0.shop_name', ShopInquiry::nameOf($shop))
                ->assertJsonPath('data.calls.0.missed', false);

            // คนนอกแตะสายนี้ไม่ได้
            Sanctum::actingAs(User::factory()->create());
            $this->getJson("/api/v1/order-chat/calls/{$callId}")->assertNotFound();
            $this->getJson("/api/v1/order-chat/calls/{$callId}/ice-servers")->assertNotFound();
        }
    }

    public function test_only_the_first_device_gets_the_call(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $callId = $this->ring(User::factory()->create(), $shop)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->owner($shop));
        $first = str_replace('46117317', '11111111', self::SDP);
        $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => $first])->assertOk();
        // เครื่องเดิมส่งซ้ำ (เน็ตสะดุด) ยังผ่าน · อีกเครื่องถูกบอกว่ารับไปแล้ว และสายไม่หลุด
        $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => $first])->assertOk();
        $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => self::SDP])
            ->assertStatus(409)->assertJsonPath('code', 'CALL_TAKEN');

        $call = OrderCall::findOrFail($callId);
        $this->assertSame('accepted', $call->status);
        $this->assertSame($first, $call->answer_sdp);
        // เครื่องที่ยังดังอยู่ถามแล้วไม่มีสายเข้า = เลิกดัง
        $this->getJson('/api/v1/order-chat/shop-calls/listen?web=1')->assertOk()->assertJsonPath('data', null);
    }

    public function test_caller_candidates_wait_until_the_call_is_answered(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $callId = $this->ring(User::factory()->create(), $shop)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/order-chat/calls/{$callId}/candidates", ['candidates' => [
            ['candidate' => 'candidate:1 1 udp 2130706431 192.0.2.10 50000 typ host', 'sdpMid' => '0', 'sdpMLineIndex' => 0],
        ]])->assertOk();

        // เครื่องที่ยังดังอยู่เก็บ candidate ไม่ได้ (ยังไม่เปิดสาย) → ยังไม่ส่งให้ ไม่งั้นหายไปเลย
        Sanctum::actingAs($this->owner($shop));
        $this->getJson("/api/v1/order-chat/calls/{$callId}?candidate_after=0")->assertOk()->assertJsonCount(0, 'data.candidates');
        $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => self::SDP])->assertOk();
        $this->getJson("/api/v1/order-chat/calls/{$callId}?candidate_after=0")->assertOk()->assertJsonCount(1, 'data.candidates');
    }

    // =====================================================
    // ร้านปิด / รับสายไม่ได้
    // =====================================================

    public function test_server_refuses_calls_while_the_shop_is_closed(): void
    {
        $this->travelTo(now('Asia/Bangkok')->next('Monday')->setTime(22, 0));
        $hours = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $hours[$day] = ['open' => true, 'from' => '08:00', 'to' => '20:00'];
        }

        $outsideHours = [
            $this->freshShop(['opening_hours' => $hours]),
            $this->vendorStore(['opening_hours' => $hours]),
        ];
        foreach ($outsideHours as $shop) {
            $this->openShopPage($shop);
            $this->ring(User::factory()->create(), $shop)->assertStatus(409)
                ->assertJsonPath('code', 'SHOP_CLOSED')
                ->assertJsonPath('message', 'ร้านปิดอยู่ โทรได้ตอนร้านเปิด (เปิดอีกครั้ง พรุ่งนี้ 08:00 น.)');
            $this->getJson($this->url($shop))->assertOk()->assertJsonPath('data.can_call', false)->assertJsonPath('data.available', true);
            $this->getJson($this->url($shop, '/ice-servers'))->assertStatus(409);
        }

        foreach ([$this->freshShop(['is_open' => false]), $this->vendorStore(['accepting_orders' => false])] as $shop) {
            $this->openShopPage($shop);
            $this->ring(User::factory()->create(), $shop)->assertStatus(409)
                ->assertJsonPath('code', 'SHOP_CLOSED')
                ->assertJsonPath('message', 'ร้านปิดอยู่ โทรได้ตอนร้านเปิด');
        }
        $this->assertSame(0, OrderCall::count());
    }

    public function test_running_call_is_not_cut_when_the_shop_closes(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $buyer = User::factory()->create();
        $callId = $this->ring($buyer, $shop)->assertCreated()->json('data.id');
        Sanctum::actingAs($this->owner($shop));
        $this->postJson("/api/v1/order-chat/calls/{$callId}/accept", ['answer_sdp' => self::SDP])->assertOk();

        $shop->forceFill(['is_open' => false])->save();

        Sanctum::actingAs($buyer);
        $this->getJson("/api/v1/order-chat/calls/{$callId}")->assertOk()->assertJsonPath('data.status', 'accepted');
    }

    public function test_shop_needs_a_recent_enough_app_or_an_open_web_page(): void
    {
        $shop = $this->freshShop();
        $buyer = User::factory()->create();
        $ownerId = (int) $shop->user_id;

        $this->ring($buyer, $shop)->assertStatus(409)->assertJsonPath('code', 'SHOP_UNREACHABLE');

        $this->device($ownerId, '3.410.0');                                                // รุ่นเก่า
        $this->device($ownerId, '3.412.0', ['push_token' => null]);                        // ไม่มี token
        $this->device($ownerId, '3.412.0', ['is_active' => false]);                        // ออกจากระบบแล้ว
        $this->device($ownerId, '3.412.0', ['last_active_at' => now()->subDays(30)]);      // เลิกใช้ไปแล้ว
        $this->ring($buyer, $shop)->assertStatus(409)->assertJsonPath('code', 'SHOP_UNREACHABLE');

        $this->device($ownerId, '3.412.1');
        $this->getJson($this->url($shop))->assertJsonPath('data.can_call', true);

        // ปิดหน้าเว็บไปแล้ว (หมดอายุ) = รับไม่ได้
        $web = $this->freshShop();
        $this->openShopPage($web);
        $this->getJson($this->url($web))->assertJsonPath('data.can_call', true);
        $this->travel(2)->minutes();
        $this->getJson($this->url($web))->assertJsonPath('data.can_call', false);
    }

    public function test_push_goes_only_to_devices_that_can_show_the_call_screen(): void
    {
        $shop = $this->freshShop();
        $old = $this->device((int) $shop->user_id, '3.410.0');
        $new = $this->device((int) $shop->user_id, '3.412.0');
        $callId = $this->ring(User::factory()->create(), $shop)->assertCreated()->json('data.id');

        // เทสต์รันแบบ console = ส่งทันที
        Http::assertSent(function ($request) use ($new, $old, $callId) {
            $rows = $request->data();
            $this->assertSame([$new->push_token], array_column($rows, 'to'));
            $this->assertNotContains($old->push_token, array_column($rows, 'to'));
            $this->assertSame('incoming_call', $rows[0]['channelId']);
            $this->assertSame('incoming_call.wav', $rows[0]['sound']);
            $this->assertSame(45, $rows[0]['ttl']);
            $this->assertSame('inquiry', $rows[0]['data']['order_type']);
            $this->assertSame($callId, $rows[0]['data']['call_id']);
            $this->assertStringContainsString('ร้านป้าแดง', $rows[0]['body']);

            return true;
        });

        // สายจบแล้วไม่ต้องเด้ง
        OrderCall::whereKey($callId)->update(['status' => 'cancelled']);
        $this->mock(ExpoPushService::class)->shouldNotReceive('send');
        (new SendOrderCallPush($callId, (int) $shop->user_id, 't', 'b', [], true))->handle(app(ExpoPushService::class));
    }

    public function test_other_devices_stop_ringing_once_the_call_is_settled(): void
    {
        $shop = $this->freshShop();
        $token = str_repeat('a', 120);
        $this->device((int) $shop->user_id, '3.412.0', ['push_token' => $token]);

        $sent = [];
        $this->mock(ExpoPushService::class)->shouldReceive('send')
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data, ?array $clip, array $delivery) use (&$sent) {
                $sent[] = ['tokens' => $tokens, 'channel' => $clip['channel'], 'tag' => $delivery['tag'], 'event' => $data['event']];

                return ['success' => 1, 'failed' => 0, 'errors' => []];
            });

        foreach (['accept' => ['answer_sdp' => self::SDP], 'decline' => []] as $action => $body) {
            $sent = [];
            $callId = $this->ring(User::factory()->create(), $shop)->assertCreated()->json('data.id');
            Sanctum::actingAs($this->owner($shop));
            $this->postJson("/api/v1/order-chat/calls/{$callId}/{$action}", $body)->assertOk();

            // ป้ายเดียวกัน = แทนที่แจ้งเตือนที่กำลังดัง
            $this->assertSame([
                ['tokens' => [$token], 'channel' => 'incoming_call', 'tag' => "shop-call-{$callId}", 'event' => 'ringing'],
                ['tokens' => [$token], 'channel' => 'call_done', 'tag' => "shop-call-{$callId}", 'event' => 'settled'],
            ], $sent, $action);

            // วางสายหลังคุยแล้วไม่ต้องส่งอะไรอีก
            $this->postJson("/api/v1/order-chat/calls/{$callId}/hangup")->assertOk();
            $this->assertCount(2, $sent, $action);
        }
    }

    // =====================================================
    // ไม่ได้รับสาย
    // =====================================================

    public function test_customer_hanging_up_early_leaves_a_missed_call(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $callId = $this->ring($caller = User::factory()->create(), $shop)->assertCreated()->json('data.id');
        Sanctum::actingAs($caller);
        $this->postJson("/api/v1/order-chat/calls/{$callId}/hangup")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $notice = Notification::where('user_id', $shop->user_id)->where('type', 'order_call_missed')->sole();
        // แจ้งเตือนสายที่ไม่ได้รับแทนที่สายที่ยังดังอยู่บนเครื่อง
        $this->assertSame("shop-call-{$callId}", app(OrderPushPolicy::class)->decide((int) $shop->user_id, 'order_call_missed', $notice->data)['tag']);
    }

    public function test_unanswered_call_shows_in_the_list_and_notifies_the_shop(): void
    {
        foreach ([[$this->freshShop(), '/taladsod/seller/calls'], [$this->vendorStore(), '/seller/calls']] as [$shop, $path]) {
            $this->openShopPage($shop);
            $callId = $this->ring(User::factory()->create(['name' => 'สมหญิง ดีมาก']), $shop)->assertCreated()->json('data.id');

            $this->travel(60)->seconds();
            $this->artisan('order-chat:sweep-calls')->assertSuccessful();
            $this->assertSame('missed', OrderCall::findOrFail($callId)->status);

            $notice = Notification::where('user_id', $shop->user_id)->where('type', 'order_call_missed')->sole();
            $this->assertStringContainsString('ลูกค้า สมหญิง ด.', $notice->title);
            $this->assertStringEndsWith($path, (string) $notice->action_url);

            Sanctum::actingAs($this->owner($shop));
            $this->getJson('/api/v1/order-chat/shop-calls/recent')->assertOk()
                ->assertJsonPath('data.calls.0.missed', true)
                ->assertJsonPath('data.calls.0.status_text', 'ไม่ได้รับ')
                ->assertJsonPath('data.calls.0.caller_name', 'สมหญิง ด.');
        }
    }

    public function test_calls_page_renders_for_both_kinds_of_shop(): void
    {
        $fresh = $this->freshShop();
        $this->openShopPage($fresh);
        $this->ring(User::factory()->create(['name' => 'สมหญิง ดีมาก']), $fresh)->assertCreated();
        $this->actingAs($this->owner($fresh), 'web')->get('/taladsod/seller/calls')->assertOk()
            ->assertViewHas('calls', fn (array $calls) => $calls[0]['caller_name'] === 'สมหญิง ด.')
            ->assertDontSee(self::PHONE);

        $store = $this->vendorStore();
        $owner = $this->owner($store);
        $owner->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();
        $this->actingAs($owner, 'web')->get('/seller/calls')->assertOk()->assertViewHas('calls', []);

        // ยังไม่มีร้าน = ไปหน้าสมัคร
        $this->actingAs(User::factory()->create(), 'web')->get('/taladsod/seller/calls')->assertRedirect(route('taladsod.register-seller'));
    }

    // =====================================================
    // กันก่อกวน
    // =====================================================

    public function test_guests_cannot_call_and_repeat_callers_are_limited(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $this->postJson($this->url($shop, '/calls'), ['offer_sdp' => self::SDP])->assertUnauthorized();

        $buyer = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $id = $this->ring($buyer, $shop)->assertCreated()->json('data.id');
            $this->postJson("/api/v1/order-chat/calls/{$id}/hangup")->assertOk();
        }
        $this->ring($buyer, $shop)->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');

        // ลูกค้าคนอื่นยังโทรได้
        $this->ring(User::factory()->create(), $shop)->assertCreated();
    }

    public function test_hourly_limit_counts_every_shop_together(): void
    {
        config(['order_chat.limits.shop_calls_per_hour' => 2]);
        $buyer = User::factory()->create();
        foreach ([201, 201, 429] as $expected) {
            $shop = $this->freshShop();
            $this->openShopPage($shop);
            $id = $this->ring($buyer, $shop)->assertStatus($expected)->json('data.id');
            if ($expected === 201) {
                $this->postJson("/api/v1/order-chat/calls/{$id}/hangup")->assertOk();
            }
        }
    }

    public function test_busy_shop_does_not_use_up_the_callers_limit(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $first = $this->ring(User::factory()->create(), $shop)->assertCreated()->json('data.id');

        $buyer = User::factory()->create();
        for ($i = 0; $i < 4; $i++) {
            $this->ring($buyer, $shop)->assertStatus(409)->assertJsonPath('code', 'CALL_BUSY');
        }

        OrderCall::whereKey($first)->update(['status' => 'ended']);
        $this->ring($buyer, $shop)->assertCreated();
    }

    public function test_shop_blocks_a_prank_caller_without_telling_them(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $prankster = User::factory()->create();
        $callId = $this->ring($prankster, $shop)->assertCreated()->json('data.id');

        // คนอื่นบล็อกแทนร้านไม่ได้ (รวมทั้งตัวคนโทร)
        $this->postJson("/api/v1/order-chat/shop-calls/calls/{$callId}/block")->assertNotFound();

        Sanctum::actingAs($this->owner($shop));
        $this->postJson("/api/v1/order-chat/shop-calls/calls/{$callId}/block")->assertOk();
        $this->assertSame('declined', OrderCall::findOrFail($callId)->status);
        $this->getJson('/api/v1/order-chat/shop-calls/recent')->assertJsonPath('data.calls.0.blocked', true);

        $refused = $this->ring($prankster, $shop)->assertStatus(409)->assertJsonPath('code', 'SHOP_UNREACHABLE');
        $this->assertStringNotContainsString('บล็อก', (string) $refused->json('message'));

        app(PartyBlockService::class)->unblock($this->owner($shop), 'store', (int) $prankster->id, 'buyer');
        $this->ring($prankster, $shop)->assertCreated();
    }

    // =====================================================
    // ร้านที่ไม่มีปุ่มโทร / สวิตช์แอดมิน
    // =====================================================

    public function test_button_is_hidden_where_nobody_can_answer(): void
    {
        $shop = $this->freshShop();
        $shops = [
            $this->freshShop(['is_suspended' => true]),
            $this->freshShop(['is_verified' => false]),
            $this->vendorStore(['store_type' => VendorStore::STORE_TYPE_LAZADA]),
            $this->vendorStore(['status' => 'pending']),
        ];
        Sanctum::actingAs(User::factory()->create());
        foreach ($shops as $hidden) {
            $this->openShopPage($hidden);
            $this->getJson($this->url($hidden))->assertOk()->assertJsonPath('data.available', false);
            $this->postJson($this->url($hidden, '/calls'), ['offer_sdp' => self::SDP])->assertNotFound();
        }

        // ร้านของตัวเอง
        $this->openShopPage($shop);
        $this->ring($this->owner($shop), $shop)->assertNotFound();

        app(OrderChatSettings::class)->save(['shop_calls_enabled' => false]);
        $this->ring(User::factory()->create(), $shop)->assertNotFound()->assertJsonPath('code', 'SHOP_CALL_NOT_AVAILABLE');
    }

    public function test_inquiry_has_no_chat_room(): void
    {
        $shop = $this->freshShop();
        $this->openShopPage($shop);
        $this->ring(User::factory()->create(), $shop)->assertCreated();
        $id = ShopInquiry::sole()->id;

        $this->getJson("/api/v1/order-chat/inquiry/{$id}")->assertNotFound();
        $this->postJson("/api/v1/order-chat/inquiry/{$id}/messages", ['type' => 'text', 'body' => 'x'])->assertNotFound();
    }
}
