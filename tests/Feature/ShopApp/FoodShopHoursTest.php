<?php

namespace Tests\Feature\ShopApp;

use App\Exceptions\FreshMarketException;
use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Notification;
use App\Models\User;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketService;
use App\Services\FreshMarketShopPresenceService;
use App\Services\RiderJobService;
use App\Support\Shop\StoreHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 🕘 ร้านอาหาร/ตลาดไทยพร้อม: เวลาเปิด-ปิดรายวัน + ร้านใหม่เริ่มแบบปิด (sound-6, seller-6) และแจ้งเตือนไรเดอร์ไม่ซ้ำ (sound-12)
 *
 * - ร้านเดิมที่ไม่ได้ตั้งเวลา = เปิดตามสวิตช์เหมือนเดิม · ตั้งแล้วทุกช่องทาง (ตะกร้า/สั่งซื้อ/ใกล้ฉัน/แอป) ใช้เงื่อนไขเดียวกัน
 * - สมัครร้านใหม่จากแอป/เว็บ/LINE = ปิดไว้จนกว่าเจ้าของกดเปิด พร้อมข้อความบอก
 */
#[Group('rider-r2')]
class FoodShopHoursTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    /** พุธ 2027-01-06 เวลาไทย */
    private const DAY = '2027-01-06';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->freshMarketWorld();
    }

    public function test_sql_condition_and_open_since_match_the_php_rule(): void
    {
        [$seller] = $this->makeFreshShop();
        $closed = ['open' => false];
        $sets = [
            'ไม่ตั้ง' => null,
            'กลางวัน' => $this->week(['open' => true, 'from' => '08:00', 'to' => '20:00']),
            'ข้ามคืน' => $this->week(['open' => true, 'from' => '18:00', 'to' => '02:00']),
            'ทั้งวัน' => $this->week(['open' => true]),
            'ปิดตลอด' => $this->week($closed),
            'เฉพาะพุธข้ามคืน' => ['wed' => ['open' => true, 'from' => '20:00', 'to' => '03:00']] + $this->week($closed),
        ];
        $times = ['00:00', '01:59', '02:00', '07:59', '08:00', '12:00', '19:59', '20:00', '23:59'];

        foreach ($sets as $name => $hours) {
            $seller->fresh()->update(['opening_hours' => $hours]);
            $stored = $seller->fresh()->opening_hours;
            foreach (['2027-01-06', '2027-01-07'] as $date) {
                foreach ($times as $time) {
                    $at = Carbon::parse("{$date} {$time}", 'Asia/Bangkok');
                    $php = StoreHours::isOpenAt($stored, $at);
                    $sql = FreshMarketSeller::whereKey($seller->id)->whereRaw(StoreHours::openNowSql('opening_hours', $at))->exists();
                    $this->assertSame($php, $sql, "{$name} {$date} {$time}");

                    $since = StoreHours::openSince($stored, $at);
                    $this->assertSame($php && $stored !== null, $since !== null, "openSince {$name} {$date} {$time}");
                    if ($since) {
                        $this->assertTrue($since->lessThanOrEqualTo($at));
                        $this->assertTrue(StoreHours::isOpenAt($stored, $since), "จุดเริ่มต้องอยู่ในช่วงเปิด {$name} {$date} {$time}");
                    }
                }
            }
        }

        $since = StoreHours::openSince($sets['ข้ามคืน'], Carbon::parse('2027-01-07 01:30', 'Asia/Bangkok'));
        $this->assertSame('2027-01-06 18:00', $since->format('Y-m-d H:i'), 'หลังเที่ยงคืนยังเป็นรอบเปิดของเมื่อวาน');
    }

    public function test_outside_hours_blocks_orders_cart_quote_and_nearby_the_same_way(): void
    {
        $this->travelTo(Carbon::parse(self::DAY.' 21:00', 'Asia/Bangkok'));
        [$seller, , $listing] = $this->makeFreshShop();
        $buyer = $this->makeUser('ผู้ซื้อกลางคืน', 1000);
        $presence = app(FreshMarketShopPresenceService::class);

        // ร้านเดิม ไม่ได้ตั้งเวลา = สั่งได้เหมือนเดิม
        $this->assertTrue($seller->fresh()->isOpenNow());
        $this->assertCount(1, $presence->nearbyShops(13.7291, 100.5210));
        $this->placeFreshRiderOrder($buyer, $listing);

        $seller->fresh()->update(['opening_hours' => $this->week(['open' => true, 'from' => '08:00', 'to' => '20:00'])]);
        $this->assertFalse($seller->fresh()->isOpenNow());
        $this->assertCount(0, $presence->nearbyShops(13.7291, 100.5210));
        $this->assertSame(0, (int) FreshMarketListing::query()->nearby(13.7291, 100.5210)->firstOrFail()->shop_is_open);

        $orders = FreshMarketOrder::count();
        $balance = (float) $buyer->fresh()->wallet->balance;
        try {
            $this->placeFreshRiderOrder($buyer, $listing);
            $this->fail('นอกเวลาเปิดต้องสั่งไม่ได้');
        } catch (FreshMarketException $e) {
            $this->assertStringContainsString('เปิดอีกครั้ง พรุ่งนี้ 08:00 น.', $e->getMessage());
        }
        $this->assertSame($orders, FreshMarketOrder::count());
        $this->assertSame($balance, (float) $buyer->fresh()->wallet->balance, 'ไม่หักเงิน');

        // ถึงเวลาเปิดวันรุ่งขึ้น = สั่งได้เองโดยไม่ต้องกดเปิดใหม่
        $this->travelTo(Carbon::parse('2027-01-07 08:00', 'Asia/Bangkok'));
        $this->assertTrue($seller->fresh()->isOpenNow());
        $this->assertCount(1, $presence->nearbyShops(13.7291, 100.5210));
        $this->assertSame(1, (int) FreshMarketListing::query()->nearby(13.7291, 100.5210)->firstOrFail()->shop_is_open);
        $this->placeFreshRiderOrder($buyer, $listing);
    }

    public function test_new_shop_from_the_app_starts_closed_and_says_so(): void
    {
        $user = $this->makeUser('เจ้าของร้านใหม่');
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/fresh-market/seller/register', [
            'shop_name' => 'ร้านใหม่', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7291, 'longitude' => 100.5210, 'agree_terms' => true,
        ])->assertCreated()->assertJsonPath('data.is_open', false)->assertJsonPath('data.opening_hours', null);
        $this->assertStringContainsString(FreshMarketSeller::START_CLOSED_MESSAGE, $response->json('message'));
        $this->assertSame(FreshMarketSeller::START_CLOSED_MESSAGE, $response->json('data.presence.owner_message'));

        $this->postJson('/api/v1/fresh-market/seller/open', [])->assertOk();
        $this->assertTrue(FreshMarketSeller::where('user_id', $user->id)->firstOrFail()->isOpenNow());
    }

    public function test_new_shop_from_the_web_starts_closed_and_says_so(): void
    {
        $user = $this->makeUser('เจ้าของร้านเว็บ');
        $this->actingAs($user)->post(route('taladsod.register-seller.store'), [
            'shop_name' => 'ร้านเว็บใหม่', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7291, 'longitude' => 100.5210, 'agree_terms' => '1',
        ])->assertRedirect(route('taladsod.seller.dashboard'))
            ->assertSessionHas('success', fn (string $m) => str_contains($m, FreshMarketSeller::START_CLOSED_MESSAGE));
        $this->assertFalse(FreshMarketSeller::where('user_id', $user->id)->firstOrFail()->isOpenNow());
    }

    public function test_reopened_registration_and_mode_switch_never_open_the_shop_by_themselves(): void
    {
        [$seller, $user] = $this->makeFreshShop();
        $this->assertTrue($seller->fresh()->isOpenNow(), 'ร้านที่มีอยู่แล้วไม่ถูกแตะ');
        $seller->delete();
        $again = (new FreshMarketService)->registerSeller($user, ['shop_name' => 'กลับมาใหม่', 'phone' => '0812345678', 'address' => 'ก', 'latitude' => 13.7291, 'longitude' => 100.5210]);
        $this->assertFalse($again->isOpenNow());

        $presence = app(FreshMarketShopPresenceService::class);
        $back = $presence->setMobile($presence->setMobile($again, true), false);
        $this->assertFalse($back->isOpenNow(), 'สลับเป็นรถเข็นแล้วกลับมา ต้องยังปิดอยู่');
    }

    public function test_line_seller_sees_the_closed_notice_and_can_open_by_reply(): void
    {
        [$seller, $user] = $this->makeFreshShop();
        $seller->update(['is_open' => false, 'line_user_id' => 'Uline'.$user->id]);
        $conversation = FreshMarketConversation::create(['line_user_id' => 'Uline'.$user->id, 'user_id' => $user->id, 'seller_id' => $seller->id, 'role' => 'seller']);
        $manager = app(FreshMarketChannelManager::class);
        $call = fn (string $method) => (new \ReflectionMethod($manager, $method))->invoke($manager, $conversation);

        $reply = $call('buildSellerOrdersReply');
        $this->assertStringContainsString(FreshMarketSeller::START_CLOSED_MESSAGE, $reply['text']);
        $this->assertContains('action=shop_open', array_column($reply['quick_replies'], 'postback'));

        $reply = $call('handleShopOpenPostback');
        $this->assertStringContainsString('เปิดร้านแล้วครับ ลูกค้าสั่งได้เลย', $reply['text']);
        $this->assertNotContains('action=shop_open', array_column($reply['quick_replies'], 'postback'));
        $this->assertTrue($seller->fresh()->isOpenNow());
    }

    public function test_profile_api_reads_and_writes_opening_hours(): void
    {
        [$seller, $user] = $this->makeFreshShop();
        [$other] = $this->makeFreshShop();
        Sanctum::actingAs($user);
        $url = '/api/v1/fresh-market/seller/profile';

        $this->putJson($url, ['opening_hours' => ['mon' => ['open' => true, 'from' => '08:00', 'to' => '20:00']]])
            ->assertOk()
            ->assertJsonPath('data.opening_hours.mon.open', true)
            ->assertJsonPath('data.opening_hours.mon.from', '08:00')
            ->assertJsonPath('data.opening_hours.mon.to', '20:00')
            ->assertJsonPath('data.opening_hours.tue.open', false);
        $this->getJson($url)->assertOk()->assertJsonPath('data.opening_hours.mon.from', '08:00');
        $this->assertNull($other->fresh()->opening_hours, 'ร้านอื่นไม่ถูกแตะ');

        // แอปรุ่นเก่าไม่ส่งฟิลด์นี้ → ค่าเดิมยังอยู่
        $this->putJson($url, ['shop_name' => 'ชื่อใหม่'])->assertOk()->assertJsonPath('data.opening_hours.mon.to', '20:00');

        $this->putJson($url, ['opening_hours' => ['mon' => ['open' => true, 'from' => '25:00', 'to' => '20:00']]])->assertStatus(422);
        $this->putJson($url, ['opening_hours' => 'ทุกวัน'])->assertStatus(422);
        $this->assertSame('08:00', $seller->fresh()->opening_hours['mon']['from']);

        $this->putJson($url, ['opening_hours' => null])->assertOk()->assertJsonPath('data.opening_hours', null);
    }

    public function test_pressing_open_outside_hours_tells_the_owner_and_keeps_followers_quiet(): void
    {
        $this->travelTo(Carbon::parse(self::DAY.' 21:00', 'Asia/Bangkok'));
        [$seller, $user] = $this->makeFreshShop();
        $seller->update(['is_open' => false, 'opening_hours' => $this->week(['open' => true, 'from' => '08:00', 'to' => '20:00'])]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/fresh-market/seller/open', [])->assertOk()->assertJsonPath('data.just_opened', false);
        $this->assertStringContainsString('นอกเวลาเปิด', $response->json('message'));
        $this->assertTrue($seller->fresh()->isSwitchedOpen());
        $this->assertFalse($seller->fresh()->isOpenNow());
    }

    public function test_silent_live_shop_is_judged_from_opening_time_not_from_before_it(): void
    {
        // รถเข็นตั้งเวลา 10:00-20:00 กดเปิดร้าน + ส่งตำแหน่งสด ตั้งแต่ 08:45 (แอปยังไม่ส่งตำแหน่งก่อนเวลาเปิด)
        [$seller, $user, $listing] = $this->liveCartOpenedAt('08:45');
        $presence = app(FreshMarketShopPresenceService::class);

        $this->at('09:50');
        $this->assertSame(0, $presence->closeStaleShops(), 'ยังไม่ถึงเวลาเปิด เงียบได้ ไม่ถูกปิด');
        $this->assertTrue($seller->fresh()->isSwitchedOpen());
        $this->assertTrue($seller->fresh()->presencePayload(true)['outside_hours']);

        // เปิดตามเวลา = ลูกค้าสั่งได้ทันที และมีเวลา 30 นาทีให้เครื่องร้านส่งตำแหน่งครั้งแรก
        foreach (['10:00', '10:29'] as $time) {
            $this->at($time);
            $this->assertSame(0, $presence->closeStaleShops(), $time);
            $this->assertTrue($seller->fresh()->isOpenNow(), $time);
        }
        $this->placeFreshRiderOrder($this->makeUser('ผู้ซื้อตอนเปิดร้าน', 1000), $listing);

        // ส่งตำแหน่งแล้ว = อยู่ต่อ · เงียบเกิน 30 นาทีระหว่างเปิด = ปิดให้เหมือนเดิม
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/fresh-market/seller/location', ['latitude' => 13.7291, 'longitude' => 100.5210])->assertOk();
        $this->at('10:55');
        $this->assertSame(0, $presence->closeStaleShops());
        $this->at('11:01');
        $this->assertFalse($seller->fresh()->isOpenNow());
        $this->assertSame(1, $presence->closeStaleShops());
        $this->assertFalse((bool) $seller->fresh()->is_open);
    }

    public function test_live_shop_that_never_sends_a_position_after_opening_is_still_closed(): void
    {
        [$seller] = $this->liveCartOpenedAt('08:45');
        $presence = app(FreshMarketShopPresenceService::class);

        $this->at('10:31');
        $this->assertFalse($seller->fresh()->isOpenNow());
        $this->assertSame(1, $presence->closeStaleShops());
        $this->assertFalse((bool) $seller->fresh()->live_location_sharing);
    }

    public function test_only_the_device_the_shop_chose_last_sends_its_position(): void
    {
        [$seller, $user] = $this->liveCartOpenedAt('11:00');
        $this->actingAs($user, 'web');
        $send = fn (float $lat, array $o = []) => $this->postJson(route('taladsod.seller.location'), ['latitude' => $lat, 'longitude' => 100.5210, ...$o]);
        $at = fn () => round((float) $seller->fresh()->current_latitude, 2);

        // คอมที่บ้านเคยเลือกไว้ → มือถือที่ตลาดเลือกทีหลัง
        $this->postJson(route('taladsod.seller.open'), ['latitude' => 13.70, 'longitude' => 100.5210, 'live_location_sharing' => 1, 'sharer' => 'home-pc'])->assertOk();
        $send(13.70, ['sharer' => 'home-pc'])->assertOk();
        $send(13.80, ['sharer' => 'phone', 'claim' => 1])->assertOk();

        $send(13.70, ['sharer' => 'home-pc'])->assertStatus(409)->assertJsonPath('code', 'NOT_SHARING_DEVICE');
        $this->assertSame(13.80, $at());
        $send(13.81, ['sharer' => 'phone'])->assertOk();

        $this->travel(2)->minutes();
        // แอปส่งตำแหน่ง → เบราว์เซอร์หยุด · กดย้ายร้านเองยังทำได้ · แก้เวลาปิดจากเครื่องอื่นไม่แย่งสิทธิ์
        $this->postJson('/api/v1/fresh-market/seller/location', ['latitude' => 13.82, 'longitude' => 100.5210])->assertOk();
        $send(13.81, ['sharer' => 'phone'])->assertStatus(409);
        $this->assertSame(13.82, $at());
        $send(13.90)->assertOk();
        $send(13.80, ['sharer' => 'phone', 'claim' => 1])->assertOk();
        $this->postJson(route('taladsod.seller.open'), ['closes_at' => '19:00', 'live_location_sharing' => 1, 'latitude' => 13.80, 'longitude' => 100.5210])->assertOk();
        $send(13.80, ['sharer' => 'phone'])->assertOk();

        // แคชถูกล้างตอนอัปเดตระบบ → เครื่องที่ส่งอยู่ส่งต่อได้
        \Illuminate\Support\Facades\Cache::flush();
        $send(13.80, ['sharer' => 'phone'])->assertOk();
        $send(13.70, ['sharer' => 'home-pc'])->assertStatus(409);
    }

    public function test_closing_time_the_owner_set_still_closes_a_shop_outside_its_hours(): void
    {
        [$seller] = $this->liveCartOpenedAt('08:45');
        $seller->fresh()->forceFill(['closes_at' => Carbon::parse(self::DAY.' 09:30', 'Asia/Bangkok')])->save();

        $this->at('09:35');
        $this->assertSame(1, app(FreshMarketShopPresenceService::class)->closeStaleShops());
        $this->assertFalse((bool) $seller->fresh()->is_open);
    }

    public function test_shops_waiting_for_opening_time_do_not_use_up_the_sweep_limit(): void
    {
        [$waiting] = $this->liveCartOpenedAt('08:45');
        [$silent] = $this->liveCartOpenedAt('08:45');
        $silent->fresh()->update(['opening_hours' => null]);

        $this->at('09:50');
        $this->assertSame(1, app(FreshMarketShopPresenceService::class)->closeStaleShops(1));
        $this->assertTrue((bool) $waiting->fresh()->is_open);
        $this->assertFalse((bool) $silent->fresh()->is_open, 'ร้านที่ไม่ตั้งเวลา เงียบเกิน 30 นาที = ปิดเหมือนเดิม');
    }

    public function test_owner_sees_the_stored_live_choice_while_waiting_but_the_public_does_not(): void
    {
        [$seller, $user] = $this->liveCartOpenedAt('08:45');
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/fresh-market/seller/presence')->assertOk()
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.outside_hours', true)
            ->assertJsonPath('data.live_location_sharing', true);

        $public = $seller->fresh()->presencePayload();
        $this->assertFalse($public['live_location_sharing']);
        $this->assertNull($public['location'], 'ก่อนเวลาเปิดไม่บอกตำแหน่งกับลูกค้า');
        $this->assertArrayNotHasKey('switched_open', $public);

        // เจ้าของดูหน้าร้านแบบลูกค้า = ไม่ขึ้นป้ายตำแหน่งสด
        $this->actingAs($user)->get(route('taladsod.seller', $seller->id))->assertOk()
            ->assertSee('\u0022live\u0022:false', false)->assertDontSee('\u0022live\u0022:true', false);

        $this->postJson('/api/v1/fresh-market/seller/close')->assertOk()->assertJsonPath('data.live_location_sharing', false);
    }

    public function test_web_card_says_the_shop_is_waiting_for_its_opening_time(): void
    {
        [$seller, $user] = $this->liveCartOpenedAt('08:45');

        $html = $this->actingAs($user)->get(route('taladsod.seller.dashboard'))->assertOk()
            ->assertSee('ยังไม่ถึงเวลาเปิด')
            ->assertSee('ลูกค้ายังสั่งไม่ได้')
            ->assertSee($seller->fresh()->ownerClosedMessage())
            ->assertSee('ระบบจะเริ่มส่งตำแหน่งสดจากเครื่องที่กดเปิดร้านเมื่อถึงเวลาเปิด')
            ->getContent();

        $this->assertMatchesRegularExpression('/<div[^>]*data-presence="waiting"(?![^>]*x-cloak)[^>]*>/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*data-presence="closed"[^>]*x-cloak[^>]*>/', $html, 'ร้านที่กดเปิดไว้แล้วต้องไม่ขึ้นฟอร์มเปิดร้านอีก');
        $this->assertMatchesRegularExpression('/data-presence="waiting".*?'.preg_quote(route('taladsod.seller.profile'), '/').'.*?แก้เวลาเปิด-ปิด.*?confirmClose = true.*?data-presence="open"/s', $html);

        // ปิดร้านเอง = กลับเป็นฟอร์มเปิดร้าน
        app(FreshMarketShopPresenceService::class)->close($seller->fresh());
        $html = $this->get(route('taladsod.seller.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div[^>]*data-presence="waiting"[^>]*x-cloak[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<div[^>]*data-presence="closed"[^>]*x-cloak[^>]*>/', $html);
    }

    public function test_each_rider_event_of_a_food_order_makes_one_notification_per_person(): void
    {
        [$seller, $sellerUser, $listing] = $this->makeFreshShop();
        $buyer = $this->makeUser('ผู้ซื้ออาหาร', 1000);
        $order = $this->placeFreshRiderOrder($buyer, $listing);
        $market = new FreshMarketService;
        $market->applyAction($order, 'accept', 'seller', $sellerUser);
        $market->applyAction($order->fresh(), 'ready', 'seller', $sellerUser);
        $job = $order->fresh()->riderJob;
        $this->assertNotNull($job);
        $rider = $this->onlineRider();
        $jobs = app(RiderJobService::class);

        $steps = [
            'รับงาน' => fn () => $jobs->accept($job->fresh(), $rider),
            'รับของ' => fn () => $jobs->markPickedUpVerified($job->fresh(), $rider, 'qr'),
            'ออกไปส่ง' => fn () => $jobs->markDelivering($job->fresh(), $rider),
        ];
        foreach ($steps as $name => $step) {
            $before = [$this->noteCount($buyer), $this->noteCount($sellerUser)];
            $step();
            $this->assertSame(1, $this->noteCount($buyer) - $before[0], "ผู้ซื้อต้องได้ 1 แจ้งเตือนตอน{$name}");
            $this->assertSame(1, $this->noteCount($sellerUser) - $before[1], "ร้านต้องได้ 1 แจ้งเตือนตอน{$name}");
        }
        $this->assertGreaterThan(0, Notification::where('user_id', $buyer->id)->where('data->voice', 'buyer_rider_assigned')->count(), 'ยังได้แจ้งเตือนพร้อมเสียง');
    }

    /**
     * รถเข็นที่ตั้งเวลา 10:00-20:00 แล้วกดเปิดร้าน (ส่งตำแหน่งสด) ผ่านแอปตอนเวลาที่กำหนด
     *
     * @return array{0: FreshMarketSeller, 1: User, 2: FreshMarketListing}
     */
    private function liveCartOpenedAt(string $time): array
    {
        $this->at($time);
        [$seller, $user, $listing] = $this->makeFreshShop();
        $seller->update(['is_mobile' => true, 'is_open' => false, 'opening_hours' => $this->week(['open' => true, 'from' => '10:00', 'to' => '20:00'])]);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/fresh-market/seller/open', ['latitude' => 13.7291, 'longitude' => 100.5210, 'live_location_sharing' => true])->assertOk();

        return [$seller->fresh(), $user, $listing];
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse(self::DAY.' '.$time, 'Asia/Bangkok'));
    }

    private function noteCount(User $user): int
    {
        return Notification::where('user_id', $user->id)->count();
    }

    /** @return array<string, array<string, mixed>> */
    private function week(array $day): array
    {
        return array_fill_keys(StoreHours::DAYS, $day);
    }
}
