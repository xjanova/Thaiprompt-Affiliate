<?php

namespace Tests\Feature\OrderChat;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\OrderCall;
use App\Models\OrderConversationMessage;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Moderation\PartyBlockService;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\OrderChat\TurnCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\TestCase;

/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์) — ต้องใช้ MySQL
 *
 * - เข้าห้องได้เฉพาะผู้ร่วมห้อง (คนอื่น/ไรเดอร์ที่คืนงาน = 404) · ออเดอร์พัสดุของร้านค้าไม่มีห้อง
 * - ห้องอ่านอย่างเดียวหลังออเดอร์จบเกิน N ชั่วโมง
 * - ไฟล์: ตรวจชนิดจากเนื้อไฟล์ · เสียงต้องมีความยาว · ลิงก์เปิดไฟล์ต้องลงชื่อ
 * - สาย: ringing → accepted → ended (+ บันทึกในแชท) · ห้องละสายเดียว · ไม่รับ = missed · คู่ที่บล็อกกันโทรไม่ได้ (แต่ยังแชทได้)
 * - ICE: รีเลย์ของเรามาก่อน Cloudflare เสมอ · ทางไหนล่มอีกทางยังใช้ได้ · ไม่ตั้งเลย = STUN อย่างเดียว
 */
#[Group('order-chat')]
class OrderChatTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use RefreshDatabase;

    private const SDP = "v=0\r\no=- 46117317 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\n";

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Cache::flush();
        Storage::fake('local');
        config([
            'order_chat.media.driver' => 'local',
            'order_chat.calls.cloudflare_turn.key_id' => null,
            'order_chat.calls.cloudflare_turn.api_token' => null,
            'order_chat.calls.own_turn.urls' => [],
            'order_chat.calls.own_turn.secret' => null,
        ]);
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        app(OrderChatSettings::class)->forget();
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * ออเดอร์ตลาดไทยพร้อมที่กำลังส่ง + ไรเดอร์ที่รับงานแล้ว
     *
     * @return array{order: FreshMarketOrder, buyer: User, store: User, rider: User, riderModel: Rider}
     */
    private function activeFreshOrder(string $status = 'delivering'): array
    {
        $buyer = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        $order->forceFill(['order_status' => $status])->save();
        $riderModel = $this->makeRider();
        $this->makeJobFor($order, $riderModel, $buyer, 'picked_up');

        return [
            'order' => $order->fresh(),
            'buyer' => $buyer,
            'store' => User::findOrFail(FreshMarketSeller::findOrFail($order->seller_id)->user_id),
            'rider' => User::findOrFail($riderModel->user_id),
            'riderModel' => $riderModel,
        ];
    }

    private function url(FreshMarketOrder $order, string $suffix = ''): string
    {
        return '/api/v1/order-chat/fresh-market/'.$order->id.$suffix;
    }

    private function sendText(User $user, FreshMarketOrder $order, string $body, ?string $uuid = null)
    {
        Sanctum::actingAs($user);

        return $this->postJson($this->url($order, '/messages'), array_filter([
            'type' => 'text',
            'body' => $body,
            'client_uuid' => $uuid,
        ]));
    }

    private function startCall(User $caller, User $callee, FreshMarketOrder $order)
    {
        Sanctum::actingAs($caller);

        return $this->postJson($this->url($order, '/calls'), [
            'callee_user_id' => $callee->id,
            'offer_sdp' => self::SDP,
        ]);
    }

    // =====================================================
    // สิทธิ์เข้าห้อง
    // =====================================================

    public function test_only_buyer_store_and_assigned_rider_can_open_the_room(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'store' => $store, 'rider' => $rider] = $this->activeFreshOrder();

        foreach (['buyer' => $buyer, 'store' => $store, 'rider' => $rider] as $role => $user) {
            Sanctum::actingAs($user);
            $this->getJson($this->url($order))
                ->assertOk()
                ->assertJsonPath('data.me.role', $role)
                ->assertJsonCount(3, 'data.participants');
        }

        // คนนอก = 404 (ไม่บอกว่ามีออเดอร์นี้) · ป้ายบอกแค่ available=false
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->url($order))->assertNotFound()->assertJsonPath('code', 'ORDER_CHAT_NOT_FOUND');
        $this->postJson($this->url($order, '/messages'), ['type' => 'text', 'body' => 'สวัสดี'])->assertNotFound();
        $this->getJson($this->url($order, '/badge'))->assertOk()->assertJsonPath('data.available', false);
    }

    public function test_rider_who_returned_the_job_leaves_the_room_immediately(): void
    {
        ['order' => $order, 'rider' => $rider] = $this->activeFreshOrder();

        DB::table('rider_jobs')->where('source_id', $order->id)->update(['rider_id' => null, 'status' => 'pending']);

        Sanctum::actingAs($rider);
        $this->getJson($this->url($order))->assertNotFound();
    }

    public function test_parcel_shop_order_has_no_room_but_rider_shop_order_does(): void
    {
        $buyer = User::factory()->create();
        $sellerUser = User::factory()->create();
        $parcel = $this->makeShopOrder($buyer, ['status' => 'processing', 'delivery_method' => 'parcel']);
        $rider = $this->makeShopOrder($buyer, ['status' => 'processing', 'delivery_method' => 'rider']);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ([$parcel, $rider] as $order) {
            DB::table('order_items')->insert([
                'order_id' => $order->id, 'product_id' => 999999, 'seller_id' => $sellerUser->id,
                'product_name' => 'ข้าวสาร', 'product_sku' => 'SKU-1', 'quantity' => 1, 'unit_price' => 100,
                'subtotal' => 100, 'total' => 100, 'commission_rate' => 0, 'commission_amount' => 0, 'seller_earning' => 100,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/order-chat/shop/'.$parcel->id)->assertNotFound();
        $this->getJson('/api/v1/order-chat/shop/'.$rider->id)->assertOk()->assertJsonPath('data.me.role', 'buyer');

        Sanctum::actingAs($sellerUser);
        $this->getJson('/api/v1/order-chat/shop/'.$rider->id)->assertOk()->assertJsonPath('data.me.role', 'store');
    }

    // =====================================================
    // ข้อความ
    // =====================================================

    public function test_send_poll_unread_and_read_receipts(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();

        $first = $this->sendText($rider, $order, '<b>ถึงแล้ว</b>นะครับ', 'abc-123-xyz')->assertStatus(201);
        $this->assertSame('ถึงแล้วนะครับ', $first->json('data.body'), 'ตัด tag HTML');

        // ส่งซ้ำด้วย client_uuid เดิม = ข้อความเดิม ไม่สร้างใหม่
        $this->sendText($rider, $order, 'ถึงแล้วนะครับ', 'abc-123-xyz')->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
        $this->assertSame(1, OrderConversationMessage::count());

        Sanctum::actingAs($buyer);
        $this->getJson($this->url($order, '/badge'))->assertJsonPath('data.unread', 1);

        $poll = $this->getJson($this->url($order, '/poll?after_id=0'))->assertOk();
        $this->assertCount(1, $poll->json('data.messages'));
        $this->assertFalse($poll->json('data.messages.0.is_mine'));

        // ไม่มีอะไรเปลี่ยน → 304
        $etag = $poll->headers->get('ETag');
        $this->getJson($this->url($order, '/poll?after_id=0'), ['If-None-Match' => $etag])->assertStatus(304);

        $this->postJson($this->url($order, '/read'), ['last_message_id' => $first->json('data.id')])
            ->assertOk()->assertJsonPath('data.unread', 0);

        // ฝั่งไรเดอร์เห็นว่าอ่านแล้ว
        Sanctum::actingAs($rider);
        $this->getJson($this->url($order))->assertJsonPath('data.messages.0.read', true);
    }

    public function test_room_becomes_read_only_hours_after_order_ends(): void
    {
        ['order' => $order, 'buyer' => $buyer] = $this->activeFreshOrder();
        Setting::set('order_chat.read_only_after_hours', '6', 'integer', 'order_chat');
        app(OrderChatSettings::class)->forget();

        // ส่งถึงเมื่อ 2 ชม.ก่อน = ยังคุยได้
        $order->forceFill(['order_status' => 'delivered', 'delivered_at' => now()->subHours(2)])->save();
        $this->sendText($buyer, $order, 'ได้รับของแล้วค่ะ')->assertStatus(201);

        // เกิน 6 ชม. = อ่านอย่างเดียว (ยังเปิดดูได้)
        $order->forceFill(['delivered_at' => now()->subHours(7)])->save();
        $this->sendText($buyer, $order, 'ขอบคุณค่ะ')->assertStatus(409)->assertJsonPath('code', 'ORDER_CHAT_READ_ONLY');
        $this->getJson($this->url($order))->assertOk()->assertJsonPath('data.writable', false)->assertJsonPath('data.calls_enabled', false);
    }

    /**
     * เจ้าของ (2026-12-21): โทรหากันได้เฉพาะตอนออเดอร์เปิดอยู่ — ส่งถึง/ยกเลิกแล้วโทรไม่ได้ แม้แชทยังพิมพ์ได้
     */
    public function test_calls_only_while_order_is_open(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();

        // ออเดอร์ยังเปิด = โทรได้
        Sanctum::actingAs($buyer);
        $this->getJson($this->url($order))->assertOk()->assertJsonPath('data.calls_enabled', true);
        $callId = $this->startCall($buyer, $rider, $order)->assertStatus(201)->json('data.id');
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/hangup')->assertOk();

        // ส่งถึงแล้ว (เพิ่ง 1 ชม.) = แชทยังพิมพ์ได้ แต่ปุ่มโทรปิด + server ไม่ให้โทร
        $order->forceFill(['order_status' => 'delivered', 'delivered_at' => now()->subHour()])->save();
        $this->sendText($buyer, $order, 'ได้รับของแล้วค่ะ')->assertStatus(201);
        $this->getJson($this->url($order))->assertOk()
            ->assertJsonPath('data.writable', true)
            ->assertJsonPath('data.calls_enabled', false);
        $this->startCall($rider, $buyer, $order)->assertStatus(409)->assertJsonPath('code', 'CALL_ORDER_CLOSED');

        $this->getJson($this->url($order))->assertOk()
            ->assertJsonPath('data.participants.0.can_call', false)
            ->assertJsonPath('data.participants.1.can_call', false)
            ->assertJsonPath('data.participants.2.can_call', false);

        // ยกเลิกแล้วก็โทรไม่ได้เช่นกัน
        $order->forceFill(['order_status' => 'cancelled', 'cancelled_at' => now()])->save();
        $this->startCall($buyer, $rider, $order)->assertStatus(409)->assertJsonPath('code', 'CALL_ORDER_CLOSED');
        $this->assertSame(1, OrderCall::query()->count());
    }

    /**
     * ออเดอร์จบระหว่างสายเรียกเข้า/คุยอยู่ = วางสายให้ทันที (รับสายไม่ได้ · คุยต่อไม่ได้)
     */
    public function test_order_closing_ends_ringing_and_connected_calls(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();

        // ไรเดอร์โทรหาผู้ซื้อ (กำลังเรียก) → ไรเดอร์กดส่งถึง → ผู้ซื้อกดรับไม่ได้ และจอสายเข้าหาย
        $ringing = $this->startCall($rider, $buyer, $order)->assertStatus(201)->json('data.id');
        $order->forceFill(['order_status' => 'delivered', 'delivered_at' => now()])->save();
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/order-chat/calls/'.$ringing.'/accept', ['answer_sdp' => self::SDP])
            ->assertStatus(409)->assertJsonPath('code', 'CALL_ORDER_CLOSED');
        $this->assertSame('cancelled', OrderCall::query()->whereKey($ringing)->value('status'));
        $this->assertSame('order_closed', OrderCall::query()->whereKey($ringing)->value('end_reason'));
        $this->getJson('/api/v1/order-chat/calls/incoming')->assertOk()->assertJsonPath('data', null);

        // สายที่รับแล้วกำลังคุย → ออเดอร์ถูกยกเลิก → ถามสถานะครั้งถัดไปได้ "วางสายแล้ว"
        $order->forceFill(['order_status' => 'delivering', 'delivered_at' => null])->save();
        $connected = $this->startCall($rider, $buyer, $order)->assertStatus(201)->json('data.id');
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/order-chat/calls/'.$connected.'/accept', ['answer_sdp' => self::SDP])
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $order->forceFill(['order_status' => 'cancelled', 'cancelled_at' => now()])->save();
        Sanctum::actingAs($rider);
        $this->getJson('/api/v1/order-chat/calls/'.$connected)->assertOk()
            ->assertJsonPath('data.status', 'ended')
            ->assertJsonPath('data.end_reason', 'order_closed');
    }

    public function test_quick_reply_location_and_rate_limit(): void
    {
        ['order' => $order, 'rider' => $rider] = $this->activeFreshOrder();
        Sanctum::actingAs($rider);

        $this->postJson($this->url($order, '/messages'), ['type' => 'quick', 'body' => 'อยู่หน้าบ้านแล้ว'])->assertStatus(201);
        $this->postJson($this->url($order, '/messages'), ['type' => 'location', 'latitude' => 13.7291, 'longitude' => 100.521])
            ->assertStatus(201)->assertJsonPath('data.location.latitude', 13.7291);
        $this->postJson($this->url($order, '/messages'), ['type' => 'location', 'latitude' => 0, 'longitude' => 0])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_MESSAGE');
        $this->postJson($this->url($order, '/messages'), ['type' => 'system', 'body' => 'ปลอมข้อความระบบ'])
            ->assertStatus(422);

        config(['order_chat.limits.messages_per_minute' => 3]);
        $this->postJson($this->url($order, '/messages'), ['type' => 'text', 'body' => 'ข้อความที่ 3'])->assertStatus(201);
        $this->postJson($this->url($order, '/messages'), ['type' => 'text', 'body' => 'ถี่เกิน'])->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');
    }

    public function test_report_message_goes_to_party_moderation(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();
        $msg = $this->sendText($rider, $order, 'ขอเงินเพิ่ม 50 บาทนะ')->json('data.id');

        Sanctum::actingAs($buyer);
        $this->postJson($this->url($order, '/messages/'.$msg.'/report'), ['category' => 'extra_money', 'detail' => 'ขอเงินเพิ่มในแชท'])
            ->assertStatus(201)->assertJsonPath('data.status', 'open');

        $report = \App\Models\PartyReport::firstOrFail();
        $this->assertSame((int) $rider->id, (int) $report->target_user_id);
        $this->assertSame('rider', $report->target_role);

        // รายงานข้อความตัวเองไม่ได้
        Sanctum::actingAs($rider);
        $this->postJson($this->url($order, '/messages/'.$msg.'/report'), ['category' => 'rude'])->assertStatus(422);
    }

    // =====================================================
    // ไฟล์
    // =====================================================

    public function test_image_upload_validation_and_signed_media_url(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'store' => $store] = $this->activeFreshOrder();
        Sanctum::actingAs($buyer);

        $ok = $this->post($this->url($order, '/messages'), [
            'type' => 'image',
            'body' => 'หน้าบ้านสีฟ้า',
            'file' => UploadedFile::fake()->image('door.jpg', 640, 480),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $message = OrderConversationMessage::findOrFail($ok->json('data.id'));
        $this->assertSame('local', $message->media_disk);
        Storage::disk('local')->assertExists($message->media_path);
        $this->assertStringNotContainsString($message->media_path, (string) $ok->getContent(), 'ไม่เปิดเผย path ภายใน');

        // ไฟล์ข้อความปลอมนามสกุล .jpg = ปฏิเสธ (ตรวจจากเนื้อไฟล์)
        $this->post($this->url($order, '/messages'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'INVALID_MEDIA');

        // ไม่มีไฟล์
        $this->postJson($this->url($order, '/messages'), ['type' => 'image'])->assertStatus(422)->assertJsonPath('code', 'INVALID_MEDIA');

        // ลิงก์ไฟล์: ไม่ลงชื่อ = 403 · ลงชื่อ = ได้ไฟล์ · ลงชื่อหมดอายุ = 403
        $this->get('/order-chat/media/'.$message->id)->assertForbidden();
        $signed = $ok->json('data.media.url');
        $this->assertNotEmpty($signed);
        $this->get($signed)->assertOk();
        $expired = URL::temporarySignedRoute('order-chat.media', now()->subMinute(), ['message' => $message->id]);
        $this->get($expired)->assertForbidden();

        // ร้าน (ผู้ร่วมห้อง) เห็นลิงก์ใหม่ใน poll
        Sanctum::actingAs($store);
        $this->assertNotEmpty($this->getJson($this->url($order, '/poll'))->json('data.messages.0.media.url'));
    }

    public function test_voice_note_requires_audio_and_sane_duration_and_purge_removes_old_files(): void
    {
        ['order' => $order, 'rider' => $rider] = $this->activeFreshOrder();
        Sanctum::actingAs($rider);

        // webm หัวไฟล์จริง (EBML + DocType "webm" แบบที่ MediaRecorder ของเบราว์เซอร์เขียน) — ตรวจชนิดจากเนื้อไฟล์ด้วย finfo
        $webm = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08"
            ."\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02".str_repeat("\x00", 512);

        $this->post($this->url($order, '/messages'), [
            'type' => 'voice',
            'duration_ms' => 120000,
            'file' => UploadedFile::fake()->createWithContent('v.webm', $webm),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'INVALID_MEDIA');

        $this->post($this->url($order, '/messages'), [
            'type' => 'voice',
            'duration_ms' => 4200,
            'file' => UploadedFile::fake()->image('not-audio.png'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'INVALID_MEDIA');

        $ok = $this->post($this->url($order, '/messages'), [
            'type' => 'voice',
            'duration_ms' => 4200,
            'file' => UploadedFile::fake()->createWithContent('v.webm', $webm),
        ], ['Accept' => 'application/json'])->assertStatus(201)->assertJsonPath('data.media.duration_ms', 4200);

        $message = OrderConversationMessage::findOrFail($ok->json('data.id'));
        Storage::disk('local')->assertExists($message->media_path);
        $path = $message->media_path;

        // เก่ากว่าวันเก็บไฟล์ → ลบไฟล์ ข้อความยังอยู่
        $message->forceFill(['created_at' => now()->subDays(31)])->save();
        $this->artisan('order-chat:purge-media')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $message->refresh();
        $this->assertNull($message->media_path);
        $this->assertNotNull($message->media_deleted_at);

        $this->getJson($this->url($order))->assertJsonPath('data.messages.0.media.expired', true)->assertJsonPath('data.messages.0.media.url', null);
    }

    // =====================================================
    // โทร
    // =====================================================

    public function test_call_signaling_state_machine_and_call_log(): void
    {
        // หยุดนาฬิกาที่ต้นวินาที: DB เก็บเวลาแค่ระดับวินาที ถ้ารันคร่อมวินาทีพอดี ระยะโทรจะเพี้ยนเป็น 205
        $this->freezeSecond();

        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider, 'store' => $store] = $this->activeFreshOrder();

        $start = $this->startCall($rider, $buyer, $order)->assertStatus(201)->assertJsonPath('data.status', 'ringing');
        $callId = $start->json('data.id');
        $this->assertNull($start->json('data.offer_sdp'), 'ผู้โทรไม่ได้ offer ของตัวเองกลับ');

        // ห้องละสายเดียว
        $this->startCall($store, $buyer, $order)->assertStatus(409)->assertJsonPath('code', 'CALL_BUSY');

        // คนที่ไม่ใช่คู่สาย (แม้อยู่ในห้อง) ดูสายไม่ได้
        Sanctum::actingAs($store);
        $this->getJson('/api/v1/order-chat/calls/'.$callId)->assertNotFound();

        // ผู้รับเห็นสายเข้า + offer
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/order-chat/calls/incoming')->assertOk()
            ->assertJsonPath('data.id', $callId)
            ->assertJsonPath('data.offer_sdp', self::SDP)
            ->assertJsonPath('data.peer.role', 'rider');
        $this->getJson($this->url($order, '/badge'))->assertJsonPath('data.incoming_call.id', $callId);

        // ผู้โทรรับสายตัวเองไม่ได้
        Sanctum::actingAs($rider);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/accept', ['answer_sdp' => self::SDP])->assertStatus(403);

        // ผู้รับรับสาย + แลก ICE
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/accept', ['answer_sdp' => 'not-an-sdp'])->assertStatus(422);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/accept', ['answer_sdp' => self::SDP])
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/candidates', ['candidates' => [
            ['candidate' => 'candidate:1 1 udp 2122260223 192.168.1.5 54400 typ host', 'sdpMid' => '0', 'sdpMLineIndex' => 0],
            ['candidate' => 'javascript:alert(1)'],
        ]])->assertOk()->assertJsonPath('data.added', 1);

        Sanctum::actingAs($rider);
        $view = $this->getJson('/api/v1/order-chat/calls/'.$callId)->assertOk()
            ->assertJsonPath('data.answer_sdp', self::SDP)
            ->assertJsonCount(1, 'data.candidates');
        $this->assertSame('0', $view->json('data.candidates.0.candidate.sdpMid'));

        // คุย 3 นาที 24 วินาที แล้ววาง
        $this->travel(204)->seconds();
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/order-chat/calls/'.$callId)->assertOk(); // heartbeat ฝั่งผู้รับ
        Sanctum::actingAs($rider);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/hangup')->assertOk()
            ->assertJsonPath('data.status', 'ended')
            ->assertJsonPath('data.duration_seconds', 204);
        // วางซ้ำ = ไม่พัง
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/hangup')->assertOk()->assertJsonPath('data.status', 'ended');
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/candidates', ['candidates' => []])->assertStatus(409);

        $log = OrderConversationMessage::where('type', 'call')->sole();
        $this->assertSame('โทร 3:24 นาที', $log->body);
        $this->assertSame((int) $callId, (int) $log->meta['call_id']);
    }

    public function test_unanswered_call_becomes_missed_with_log_and_sweep(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();

        $callId = $this->startCall($buyer, $rider, $order)->assertStatus(201)->json('data.id');

        $this->travel(46)->seconds();
        $this->artisan('order-chat:sweep-calls')->assertSuccessful();

        $call = OrderCall::findOrFail($callId);
        $this->assertSame('missed', $call->status);
        $this->assertSame('โทรไม่ได้รับ', OrderConversationMessage::where('type', 'call')->sole()->body);
        $this->assertDatabaseHas('notifications', ['user_id' => $rider->id, 'type' => 'order_call_missed']);

        // ผู้รับกดรับช้าไป = 409
        Sanctum::actingAs($rider);
        $this->postJson('/api/v1/order-chat/calls/'.$callId.'/accept', ['answer_sdp' => self::SDP])->assertStatus(409);

        // สายเดิมจบแล้ว เริ่มสายใหม่ได้
        $this->startCall($rider, $buyer, $order)->assertStatus(201);
    }

    public function test_decline_and_caller_cancel(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'store' => $store] = $this->activeFreshOrder();

        $first = $this->startCall($store, $buyer, $order)->json('data.id');
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/order-chat/calls/'.$first.'/decline')->assertOk()->assertJsonPath('data.status', 'declined');

        $second = $this->startCall($store, $buyer, $order)->json('data.id');
        $this->postJson('/api/v1/order-chat/calls/'.$second.'/hangup')->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(['ปฏิเสธสาย', 'ยกเลิกการโทร'], OrderConversationMessage::where('type', 'call')->orderBy('id')->pluck('body')->all());
    }

    public function test_blocked_pair_can_still_message_but_cannot_call(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();
        app(PartyBlockService::class)->block($buyer, 'buyer', (int) $rider->id, 'rider', 'พูดจาไม่ดี');

        // ติดต่อเรื่องส่งของยังต้องไม่ขาด
        $this->sendText($rider, $order, 'ถึงหน้าบ้านแล้วครับ')->assertStatus(201);

        $this->startCall($rider, $buyer, $order)->assertStatus(403)->assertJsonPath('code', 'CALL_BLOCKED');
        $show = $this->getJson($this->url($order))->assertOk();
        $buyerRow = collect($show->json('data.participants'))->firstWhere('user_id', $buyer->id);
        $this->assertFalse($buyerRow['can_call']);
    }

    public function test_admin_switches_disable_calls_and_chat(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'rider' => $rider] = $this->activeFreshOrder();

        app(OrderChatSettings::class)->save(['calls_enabled' => false]);
        $this->startCall($rider, $buyer, $order)->assertStatus(503)->assertJsonPath('code', 'CALLS_DISABLED');
        $this->sendText($rider, $order, 'ยังแชทได้')->assertStatus(201);

        app(OrderChatSettings::class)->save(['enabled' => false]);
        $this->sendText($rider, $order, 'ปิดแชทแล้ว')->assertStatus(503)->assertJsonPath('code', 'ORDER_CHAT_DISABLED');
        $this->getJson($this->url($order, '/badge'))->assertOk()->assertJsonPath('data.available', false);
    }

    // =====================================================
    // ICE / TURN
    // =====================================================

    public function test_ice_servers_fall_back_to_stun_without_turn_or_when_cloudflare_fails(): void
    {
        ['order' => $order, 'buyer' => $buyer] = $this->activeFreshOrder();
        Sanctum::actingAs($buyer);

        // ไม่ตั้งค่า TURN = STUN อย่างเดียว
        $this->getJson($this->url($order, '/ice-servers'))->assertOk()
            ->assertJsonPath('data.turn', false)
            ->assertJsonPath('data.ice_servers.0.urls.0', 'stun:stun.cloudflare.com:3478');

        config([
            'order_chat.calls.cloudflare_turn.key_id' => 'key123',
            'order_chat.calls.cloudflare_turn.api_token' => 'secret-token',
        ]);

        // Cloudflare ล่ม = STUN อย่างเดียว (และไม่จำค่าว่างไว้)
        // stub ของ Http::fake() ทำงานตามลำดับที่ลงทะเบียน — เปลี่ยนเป็น factory ใหม่ก่อนตั้ง stub ของกรณีนี้
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['rtc.live.cloudflare.com/*' => Http::response(['error' => 'x'], 500)]);
        $this->assertFalse(app(TurnCredentialService::class)->iceServersFor((int) $buyer->id)['turn']);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['rtc.live.cloudflare.com/*' => Http::response(['iceServers' => [
            ['urls' => ['stun:stun.cloudflare.com:3478', 'turn:turn.cloudflare.com:3478?transport=udp', 'turn:turn.cloudflare.com:53?transport=udp', 'turns:turn.cloudflare.com:443?transport=tcp'],
                'username' => 'u-abc', 'credential' => 'c-xyz'],
        ]], 201)]);
        $result = app(TurnCredentialService::class)->iceServersFor((int) $buyer->id);
        $this->assertTrue($result['turn']);
        $this->assertSame('u-abc', $result['ice_servers'][0]['username']);
        $this->assertNotContains('turn:turn.cloudflare.com:53?transport=udp', $result['ice_servers'][0]['urls'], 'ตัดพอร์ต 53 ที่เบราว์เซอร์บล็อก');

        Http::assertSent(fn ($request) => $request->url() === 'https://rtc.live.cloudflare.com/v1/turn/keys/key123/credentials/generate-ice-servers'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && is_int($request['ttl']));
    }

    public function test_own_relay_comes_first_with_short_lived_signed_credential(): void
    {
        ['order' => $order, 'buyer' => $buyer] = $this->activeFreshOrder();
        Sanctum::actingAs($buyer);
        $this->useOwnRelay();
        Http::fake();

        $before = now()->getTimestamp();
        $response = $this->getJson($this->url($order, '/ice-servers'))->assertOk()->assertJsonPath('data.turn', true);
        $servers = $response->json('data.ice_servers');

        $this->assertSame(['turn:relay.example.com:3478?transport=udp', 'turn:relay.example.com:3478?transport=tcp'], $servers[0]['urls']);
        [$expires, $who] = explode(':', $servers[0]['username']);
        $this->assertSame('u'.$buyer->id, $who);
        // อายุต้องยาวกว่าสายที่นานที่สุด แต่ไม่ใช่บัตรผ่านถาวร
        $maxCall = app(OrderChatSettings::class)->maxCallMinutes() * 60;
        $this->assertGreaterThan($before + $maxCall, (int) $expires);
        $this->assertLessThanOrEqual(now()->getTimestamp() + max(600, $maxCall + 900), (int) $expires);
        // ลายเซ็นต้องตรงกับที่ coturn คำนวณ (use-auth-secret)
        $this->assertSame(base64_encode(hash_hmac('sha1', $servers[0]['username'], 'relay-secret', true)), $servers[0]['credential']);
        // ความลับร่วมต้องไม่หลุดไปกับคำตอบ และไม่ต้องเรียกใครข้างนอก
        $this->assertStringNotContainsString('relay-secret', $response->getContent());
        Http::assertNothingSent();
        // STUN ยังอยู่ท้ายรายการ
        $this->assertSame('stun:stun.cloudflare.com:3478', end($servers)['urls'][0]);
    }

    public function test_cloudflare_stays_behind_own_relay_as_backup(): void
    {
        ['buyer' => $buyer] = $this->activeFreshOrder();
        $this->useOwnRelay();
        config([
            'order_chat.calls.cloudflare_turn.key_id' => 'key123',
            'order_chat.calls.cloudflare_turn.api_token' => 'secret-token',
        ]);

        // Cloudflare ล่ม = ยังมีรีเลย์ของเรา
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['rtc.live.cloudflare.com/*' => Http::response(['error' => 'x'], 500)]);
        $result = app(TurnCredentialService::class)->iceServersFor((int) $buyer->id);
        $this->assertTrue($result['turn']);
        $this->assertStringStartsWith('turn:relay.example.com', $result['ice_servers'][0]['urls'][0]);
        $this->assertStringStartsWith('stun:', $result['ice_servers'][1]['urls'][0]);

        // ทั้งสองทางใช้ได้ = ของเราก่อน แล้วตามด้วย Cloudflare
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['rtc.live.cloudflare.com/*' => Http::response(['iceServers' => [
            ['urls' => ['stun:stun.cloudflare.com:3478']],
            ['urls' => ['turn:turn.cloudflare.com:3478?transport=udp', 'turn:turn.cloudflare.com:3478?transport=tcp', 'turns:turn.cloudflare.com:443?transport=tcp'],
                'username' => 'u-abc', 'credential' => 'c-xyz'],
        ]], 201)]);
        $servers = app(TurnCredentialService::class)->iceServersFor((int) $buyer->id)['ice_servers'];
        $this->assertStringStartsWith('turn:relay.example.com', $servers[0]['urls'][0]);
        $this->assertSame(['stun:stun.cloudflare.com:3478'], $servers[1]['urls']);
        $this->assertSame('u-abc', $servers[2]['username']);
        // ทาง UDP ของ Cloudflare มี IPv6 เบราว์เซอร์จะเลือกก่อนรีเลย์เรา จึงเสนอแค่ทาง TLS
        $this->assertSame(['turns:turn.cloudflare.com:443?transport=tcp'], $servers[2]['urls']);
        $this->assertCount(4, $servers);

        // ปิดรีเลย์เรา = Cloudflare กลับมาครบทุกทาง (ค่าที่จำไว้ต้องไม่ถูกตัดติดไปด้วย)
        config(['order_chat.calls.own_turn.secret' => null]);
        $servers = app(TurnCredentialService::class)->iceServersFor((int) $buyer->id)['ice_servers'];
        $this->assertCount(3, $servers[1]['urls']);
    }

    public function test_own_relay_is_skipped_when_half_configured_or_url_is_malformed(): void
    {
        ['buyer' => $buyer] = $this->activeFreshOrder();
        $service = app(TurnCredentialService::class);

        // มีที่อยู่แต่ไม่มีความลับ = ห้ามแจกบัตรผ่านที่เซ็นด้วยค่าว่าง
        config(['order_chat.calls.own_turn.urls' => ['turn:relay.example.com:3478'], 'order_chat.calls.own_turn.secret' => '']);
        $this->assertFalse($service->ownRelayConfigured());
        $this->assertFalse($service->iceServersFor((int) $buyer->id)['turn']);

        // ที่อยู่ผิดรูปแบบตัวเดียวทำให้เบราว์เซอร์สร้างสายไม่ได้ จึงต้องถูกตัดทิ้ง
        config([
            'order_chat.calls.own_turn.urls' => ['https://relay.example.com', 'relay.example.com:3478', 'turn:relay.example.com:3478?transport=udp'],
            'order_chat.calls.own_turn.secret' => 'relay-secret',
        ]);
        $this->assertSame(['turn:relay.example.com:3478?transport=udp'], $service->iceServersFor((int) $buyer->id)['ice_servers'][0]['urls']);
    }

    public function test_admin_page_says_which_relays_are_ready(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $cloudflare = ['order_chat.calls.cloudflare_turn.key_id' => 'key123', 'order_chat.calls.cloudflare_turn.api_token' => 'secret-token'];

        $this->get(route('admin.order-chat.settings'))->assertOk()->assertSee('ตัวช่วยต่อสาย: STUN อย่างเดียว');

        config($cloudflare);
        $this->get(route('admin.order-chat.settings'))->assertOk()->assertSee('ตัวช่วยต่อสาย: Cloudflare TURN');

        $this->useOwnRelay();
        $this->get(route('admin.order-chat.settings'))->assertOk()->assertSee('ตัวช่วยต่อสาย: รีเลย์ของเรา + Cloudflare สำรอง')
            ->assertDontSee('relay-secret')->assertDontSee('secret-token');

        config(array_fill_keys(array_keys($cloudflare), null));
        $this->get(route('admin.order-chat.settings'))->assertOk()->assertSee('ตัวช่วยต่อสาย: รีเลย์ของเรา (ยังไม่มีสำรอง)');
    }

    private function useOwnRelay(): void
    {
        config([
            'order_chat.calls.own_turn.urls' => ['turn:relay.example.com:3478?transport=udp', 'turn:relay.example.com:3478?transport=tcp'],
            'order_chat.calls.own_turn.secret' => 'relay-secret',
        ]);
    }
}
