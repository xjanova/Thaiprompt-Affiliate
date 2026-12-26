<?php

namespace Tests\Feature\Gifts;

use App\Exceptions\GiftException;
use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\LiveSession;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\UserCosmetic;
use App\Models\Wallet;
use App\Services\Gifts\CosmeticService;
use App\Services\Gifts\GiftService;
use App\Services\Gifts\GiftSettings;
use App\Services\Live\LiveSettings;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🏅 ของแต่งเกียรติยศ + 🔐 PIN ก่อนส่งของขวัญ (ต้องใช้ MySQL)
 *
 * - ของแต่งซื้อให้ตัวเองไม่ได้ · ได้ของในตู้ผู้รับ (สวมให้อัตโนมัติถ้าช่องว่าง) · เงินเข้าแพลตฟอร์มตามค่าตั้ง (เริ่มต้น 0% ให้ผู้รับ)
 * - หมดอายุ = ไม่แสดง/สวมไม่ได้ · ถาวรอยู่ตลอด · สวมสีชื่อ/กรอบได้ 1 · ป้ายได้ไม่เกิน max_badges
 * - PIN: ไม่มี PIN = PIN_NOT_SET · ไม่ใส่ = PIN_REQUIRED · ผิด = INVALID_PIN (นับครั้ง ครบ 5 ล็อก) · ผิดแล้วไม่มีเงินขยับ
 *
 * CI โหลดฐานจาก schema dump → ใส่แคตตาล็อกเองใน setUp (ตารางว่างตอนเริ่ม)
 */
#[Group('gifts')]
class GiftCosmeticsAndPinTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        CosmeticService::flushMemo();

        \Database\Seeders\GiftItemSeeder::seedDefaults();
        // ค่าเริ่มต้นของ prod: ต้องใส่ PIN ทุกการส่ง — เทสต์ของแต่งปิดไว้ เทสต์ PIN เปิดเอง
        app(GiftSettings::class)->set('gifts.pin_required', false);
    }

    private function gifts(): GiftService
    {
        return app(GiftService::class);
    }

    private function cosmetics(): CosmeticService
    {
        return app(CosmeticService::class);
    }

    private function key(): string
    {
        return 'k'.Str::random(20);
    }

    /**
     * @return array{0: User, 1: RiderJob}
     */
    private function riderJobFor(User $buyer): array
    {
        $riderUser = User::factory()->create();
        app(WalletService::class)->getOrCreateWallet($riderUser);

        $rider = Rider::create([
            'user_id' => $riderUser->id,
            'full_name' => 'ไรเดอร์ '.$riderUser->id,
            'phone' => '08'.str_pad((string) $riderUser->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'online',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'approved_at' => now(),
        ]);

        $job = new RiderJob;
        $job->forceFill([
            'job_number' => 'GC'.Str::upper(Str::random(10)),
            'rider_id' => $rider->id,
            'customer_id' => $buyer->id,
            'job_type' => 'delivery',
            'title' => 'ส่งของทดสอบ',
            'pickup_address' => 'ร้าน',
            'pickup_latitude' => 13.7,
            'pickup_longitude' => 100.5,
            'delivery_address' => 'บ้าน',
            'delivery_latitude' => 13.71,
            'delivery_longitude' => 100.51,
            'status' => 'delivering',
            'accepted_at' => now()->subMinutes(20),
        ])->saveQuietly();

        return [$riderUser->fresh(), $job->fresh()];
    }

    /**
     * @return array<string, mixed>
     */
    private function cosmeticPayload(RiderJob $job, string $code, array $extra = []): array
    {
        return array_merge([
            'recipient_role' => 'rider',
            'context_type' => 'rider_job',
            'context_id' => $job->id,
            'gift_code' => $code,
            'idempotency_key' => $this->key(),
        ], $extra);
    }

    private function expectGiftError(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail('ควรถูกปฏิเสธด้วย '.$code);
        } catch (GiftException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());
        }
    }

    private function feeWalletBalance(): float
    {
        return round((float) (PlatformWallet::where('slug', 'fee')->value('balance') ?? 0), 2);
    }

    // =====================================================================
    // ของแต่ง
    // =====================================================================

    public function test_catalog_keeps_stickers_and_cosmetics_apart(): void
    {
        $catalog = $this->gifts()->catalog($this->makeBuyer(10));

        $this->assertNotContains('nc_gold', array_column($catalog['items'], 'code'));
        $kinds = array_count_values(array_column($catalog['cosmetics'], 'kind'));
        $this->assertGreaterThanOrEqual(6, $kinds['name_color'] ?? 0);
        $this->assertGreaterThanOrEqual(6, $kinds['badge'] ?? 0);
        $this->assertGreaterThanOrEqual(6, $kinds['frame'] ?? 0);
        $this->assertSame(0.0, $catalog['fee']['cosmetic_recipient_percent']);
        $this->assertSame(['required' => false, 'min_amount' => 0.0, 'has_pin' => false, 'wait_note' => null, 'wallet_locked' => false], $catalog['pin']);
    }

    public function test_cosmetic_gift_goes_to_receiver_wardrobe_and_platform_keeps_money(): void
    {
        $buyer = $this->makeBuyer(1000);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $feeBefore = $this->feeWalletBalance();
        $payload = $this->cosmeticPayload($job, 'nc_gold'); // ฿59 · 30 วัน

        $send = $this->gifts()->send($buyer, $payload);
        // กดซ้ำคีย์เดิม = รายการเดิม ไม่ได้ของซ้ำ ไม่ตัดเงินซ้ำ
        $again = $this->gifts()->send($buyer, $payload);

        $this->assertSame($send->id, $again->id);
        $this->assertSame('59.00', (string) $send->amount_total);
        $this->assertSame('59.00', (string) $send->platform_fee);
        $this->assertSame('0.00', (string) $send->recipient_amount);
        $this->assertNull($send->recipient_wallet_transaction_id);
        $this->assertSame(941.00, $this->walletBalance($buyer));
        $this->assertSame(0.00, $this->walletBalance($riderUser));
        $this->assertSame(round($feeBefore + 59, 2), $this->feeWalletBalance());

        $owned = UserCosmetic::where('user_id', $riderUser->id)->get();
        $this->assertCount(1, $owned);
        $this->assertTrue($owned[0]->is_equipped); // ช่องว่าง → สวมให้เลย
        $this->assertSame((int) $buyer->id, (int) $owned[0]->giver_user_id);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $owned[0]->expires_at->getTimestamp(), 5);

        $shown = $this->cosmetics()->forUser((int) $riderUser->id);
        $this->assertSame('nc_gold', $shown['name_color']['code']);
        $this->assertSame(mb_substr($buyer->name, 0, 30), $shown['name_color']['given_by']);
        $this->assertSame([], $shown['badges']);

        // การ์ดไรเดอร์ (ตัวเลือกไรเดอร์ของร้าน/แผนที่) มีของแต่งด้วย
        $card = app(\App\Services\Rider\RiderSocialService::class)->personCard(Rider::where('user_id', $riderUser->id)->first(), $buyer);
        $this->assertSame('nc_gold', $card['cosmetics']['name_color']['code']);
    }

    public function test_receiver_share_follows_admin_setting(): void
    {
        app(GiftSettings::class)->set('gifts.cosmetic_recipient_percent', 30);
        $buyer = $this->makeBuyer(100);
        [$riderUser, $job] = $this->riderJobFor($buyer);

        $send = $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'nc_gold'));

        $this->assertSame('17.70', (string) $send->recipient_amount);
        $this->assertSame('41.30', (string) $send->platform_fee);
        $this->assertSame(17.70, $this->walletBalance($riderUser));
    }

    public function test_cosmetic_cannot_be_bought_for_yourself_or_in_bulk(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        app(WalletService::class)->getOrCreateWallet($seller)->forceFill(['balance' => 1000])->save();
        app(LiveSettings::class)->set('live.enabled', true);
        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(['status' => LiveSession::STATUS_LIVE, 'started_at' => now()->subMinute()])->save();

        // ผู้ไลฟ์ซื้อกรอบให้ตัวเองในไลฟ์ของตัวเอง → SELF_PURCHASE
        $this->expectGiftError('SELF_PURCHASE', fn () => $this->gifts()->send($seller, [
            'recipient_role' => 'host', 'context_type' => 'live_session', 'context_id' => $live->id,
            'gift_code' => 'fr_gold', 'idempotency_key' => $this->key(),
        ]));

        $buyer = $this->makeBuyer(1000);
        [, $job] = $this->riderJobFor($buyer);
        $this->expectGiftError('VALIDATION_ERROR', fn () => $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'bd_star', ['quantity' => 2])));

        $this->assertSame(0, GiftSend::count());
        $this->assertSame(0, UserCosmetic::count());
        $this->assertSame(1000.00, $this->walletBalance($seller->fresh()));
        $this->assertSame(1000.00, $this->walletBalance($buyer));
    }

    public function test_expired_cosmetics_disappear_and_permanent_ones_stay(): void
    {
        $buyer = $this->makeBuyer(2000);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'bd_star'));        // 7 วัน
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'fr_diamond'));     // ถาวร
        $this->assertCount(1, $this->cosmetics()->forUser((int) $riderUser->id)['badges']);

        $this->travel(8)->days();
        CosmeticService::flushMemo();

        // แคชยังไม่ถูกล้าง แต่ของหมดอายุต้องไม่แสดง
        $shown = $this->cosmetics()->forUser((int) $riderUser->id);
        $this->assertSame([], $shown['badges']);
        $this->assertSame('fr_diamond', $shown['frame']['code']);

        $star = UserCosmetic::where('user_id', $riderUser->id)->where('kind', 'badge')->first();
        $this->expectGiftError('COSMETIC_EXPIRED', fn () => $this->cosmetics()->equip($riderUser, $star->id));

        // งานตั้งเวลาเก็บกวาดสถานะ
        $this->artisan('gifts:expire-cosmetics')->assertSuccessful();
        $this->assertFalse($star->fresh()->is_equipped);
        $this->assertTrue(UserCosmetic::where('kind', 'frame')->first()->is_equipped);

        $inventory = $this->cosmetics()->inventory($riderUser);
        $byCode = collect($inventory['items'])->keyBy('code');
        $this->assertTrue($byCode['bd_star']['expired']);
        $this->assertTrue($byCode['fr_diamond']['permanent']);
    }

    public function test_equip_rules_one_colour_one_frame_limited_badges(): void
    {
        $buyer = $this->makeBuyer(5000);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        foreach (['nc_gold', 'nc_rainbow', 'bd_star', 'bd_heart', 'bd_fire'] as $code) {
            $this->gifts()->send($buyer, $this->cosmeticPayload($job, $code));
        }
        $owned = UserCosmetic::where('user_id', $riderUser->id)->get()->keyBy(fn ($c) => $c->snapshot['code']);

        // สีชื่อแรกสวมอัตโนมัติ สีที่สองอยู่ในตู้ · ป้าย 2 อันแรกสวม อันที่ 3 อยู่ในตู้
        $this->assertTrue($owned['nc_gold']->is_equipped);
        $this->assertFalse($owned['nc_rainbow']->is_equipped);
        $this->assertFalse($owned['bd_fire']->is_equipped);

        // สวมสีใหม่ = แทนสีเดิม
        $this->cosmetics()->equip($riderUser, $owned['nc_rainbow']->id);
        $this->assertFalse($owned['nc_gold']->fresh()->is_equipped);
        $this->assertSame('nc_rainbow', $this->cosmetics()->forUser((int) $riderUser->id)['name_color']['code']);

        // ป้ายเต็ม 2 → สวมอันที่ 3 ไม่ได้ จนกว่าจะถอด
        $this->expectGiftError('LIMIT_EXCEEDED', fn () => $this->cosmetics()->equip($riderUser, $owned['bd_fire']->id));
        $this->cosmetics()->unequip($riderUser, $owned['bd_star']->id);
        $this->cosmetics()->equip($riderUser, $owned['bd_fire']->id);
        $this->assertEqualsCanonicalizing(['bd_heart', 'bd_fire'], array_column($this->cosmetics()->forUser((int) $riderUser->id)['badges'], 'code'));

        // ของคนอื่นสวมไม่ได้
        $this->expectGiftError('NOT_FOUND', fn () => $this->cosmetics()->equip($buyer, $owned['bd_star']->id));

        // แอดมินเพิกถอน → หายจากข้างชื่อ + สวมไม่ได้
        $admin = User::factory()->create(['role' => 'admin']);
        $this->cosmetics()->revoke($owned['nc_rainbow'], $admin, 'ทดสอบ');
        $this->assertNull($this->cosmetics()->forUser((int) $riderUser->id)['name_color']);
        $this->expectGiftError('NOT_ELIGIBLE', fn () => $this->cosmetics()->equip($riderUser, $owned['nc_rainbow']->id));

        // API ตู้ของแต่งของแอป
        Sanctum::actingAs($riderUser);
        $this->getJson('/api/v1/gifts/cosmetics')->assertOk()->assertJsonPath('data.limits.max_badges', 2);
        $this->postJson('/api/v1/gifts/cosmetics/'.$owned['nc_gold']->id.'/equip')->assertOk()
            ->assertJsonPath('data.equipped.name_color.code', 'nc_gold');
        $this->postJson('/api/v1/gifts/cosmetics/'.$owned['nc_gold']->id.'/unequip')->assertOk()
            ->assertJsonPath('data.equipped.name_color', null);
    }

    public function test_cosmetics_share_the_daily_cap_with_stickers(): void
    {
        app(GiftSettings::class)->set('gifts.max_per_send', 100);
        app(GiftSettings::class)->set('gifts.max_per_day', 100);
        $buyer = $this->makeBuyer(1000);
        [, $job] = $this->riderJobFor($buyer);

        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'nc_gold'));      // 59
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'flower'));       // 20 → 79
        $this->expectGiftError('LIMIT_EXCEEDED', fn () => $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'bd_star'))); // +29 = 108

        $this->assertSame(2, GiftSend::count());
        $this->assertSame(921.00, $this->walletBalance($buyer));
    }

    public function test_live_comments_carry_commenter_cosmetics(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        app(WalletService::class)->getOrCreateWallet($seller);
        $viewer = $this->makeBuyer(1000);
        app(LiveSettings::class)->set('live.enabled', true);
        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(['status' => LiveSession::STATUS_LIVE, 'started_at' => now()->subMinute()])->save();

        // ผู้ชมมอบป้ายให้ผู้ไลฟ์ → ผู้ไลฟ์คอมเมนต์ → คอมเมนต์มีป้ายติดชื่อ
        $this->gifts()->send($viewer, [
            'recipient_role' => 'host', 'context_type' => 'live_session', 'context_id' => $live->id,
            'gift_code' => 'bd_crown', 'idempotency_key' => $this->key(),
        ]);
        app(\App\Services\Live\LiveCommentService::class)->post($live->fresh(), $seller, 'ขอบคุณค่ะ');

        $res = $this->getJson(route('live.state', $live->id))->assertOk();
        $hostComment = collect($res->json('data.comments'))->firstWhere('user_id', $seller->id);
        $this->assertSame('bd_crown', $hostComment['cosmetics']['badges'][0]['code']);

        // บรรทัดของขวัญบอกว่าเป็นของแต่ง (หน้าดูเขียน "มอบ" ไม่ใช่ "ส่ง xN")
        $giftLine = collect($res->json('data.comments'))->first(fn ($c) => ! empty($c['gift']));
        $this->assertSame('badge', $giftLine['gift']['cosmetic_kind']);

        // แอป: หน้าไลฟ์ได้ของแต่งของผู้ไลฟ์ (หัวห้อง)
        Sanctum::actingAs($viewer);
        $this->getJson('/api/v1/live/'.$live->id)->assertOk()
            ->assertJsonPath('data.host.user_id', $seller->id)
            ->assertJsonPath('data.host.cosmetics.badges.0.code', 'bd_crown');

        $this->actingAs($viewer)->get(route('live.show', $live->id))->assertOk()->assertSee('tp-cos-badge', false);
    }

    // =====================================================================
    // PIN
    // =====================================================================

    public function test_pin_is_required_wrong_pin_counts_and_locks_without_moving_money(): void
    {
        app(GiftSettings::class)->set('gifts.pin_required', true);
        $buyer = $this->makeBuyer(500);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $sticker = fn (array $extra = []) => $this->cosmeticPayload($job, 'heart', $extra);

        // ยังไม่มี PIN → พาไปตั้ง
        $this->expectGiftError('PIN_NOT_SET', fn () => $this->gifts()->send($buyer, $sticker()));

        // ตั้ง PIN ผ่านเว็บ (ครั้งแรกเท่านั้น · PIN ง่ายเกินไม่รับ)
        $this->actingAs($buyer)->postJson(route('gifts.pin'), ['pin' => '111111', 'pin_confirmation' => '111111'])
            ->assertStatus(422)->assertJsonPath('code', 'PIN_TOO_WEAK');
        $this->actingAs($buyer)->postJson(route('gifts.pin'), ['pin' => '482916', 'pin_confirmation' => '482916'])->assertOk()
            ->assertJsonPath('data.has_pin', true)->assertJsonStructure(['data' => ['wait_note']]);
        $this->actingAs($buyer)->postJson(route('gifts.pin'), ['pin' => '777123', 'pin_confirmation' => '777123'])
            ->assertStatus(409)->assertJsonPath('code', 'PIN_ALREADY_SET');

        // PIN แรกที่ตั้งบนเว็บยังส่งของขวัญไม่ได้ จนกว่าครบเวลาหรือเจ้าของยืนยันตัว
        $this->expectGiftError('PIN_WAITING', fn () => $this->gifts()->send($buyer, $sticker(['pin' => '482916'])));
        $this->assertNotNull($this->gifts()->pinStatus($buyer)['wait_note']);
        app(PosCurrentStaffService::class)->confirmWebPin(Wallet::where('user_id', $buyer->id)->firstOrFail());

        $this->expectGiftError('PIN_REQUIRED', fn () => $this->gifts()->send($buyer, $sticker()));

        try {
            $this->gifts()->send($buyer, $sticker(['pin' => '000000']));
            $this->fail('PIN ผิดต้องไม่ผ่าน');
        } catch (GiftException $e) {
            $this->assertSame('INVALID_PIN', $e->errorCode);
            $this->assertSame(4, $e->context['attempts_remaining']);
        }
        $this->assertSame(0, GiftSend::count());
        $this->assertSame(500.00, $this->walletBalance($buyer));

        // PIN ถูก → ส่งได้ + ตัวนับกลับเป็น 0
        $this->gifts()->send($buyer, $sticker(['pin' => '482916']));
        $this->assertSame(490.00, $this->walletBalance($buyer));
        $this->assertSame(0, (int) Wallet::where('user_id', $buyer->id)->value('failed_attempts'));

        // ผ่าน API: ผิดครบ 5 → กระเป๋าล็อก
        Sanctum::actingAs($buyer);
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/v1/gifts/send', $sticker(['pin' => '999999']))->assertStatus(403)->assertJsonPath('code', 'INVALID_PIN');
        }
        $this->postJson('/api/v1/gifts/send', $sticker(['pin' => '999999']))->assertStatus(403)->assertJsonPath('code', 'WALLET_LOCKED');
        $this->postJson('/api/v1/gifts/send', $sticker(['pin' => '482916']))->assertStatus(403)->assertJsonPath('code', 'WALLET_LOCKED');
        $this->assertSame(1, GiftSend::count());
        $this->assertSame(8.00, $this->walletBalance($riderUser)); // ได้แค่ครั้งที่ PIN ถูก (หัวใจ ฿10 หัก 20%)
    }

    /**
     * กันกับดัก "self-test ≠ ความพยายามจริง": แค่ถาม PIN (ไม่ได้ใส่) ไม่นับเป็นกรอกผิด
     * และ PIN ผิดไม่กินโควตาความถี่การส่ง — คนที่พิมพ์ผิดแล้วใส่ถูกยังส่งได้ทันที
     */
    public function test_pin_prompts_do_not_count_as_wrong_attempts_or_send_quota(): void
    {
        app(GiftSettings::class)->set('gifts.pin_required', true);
        app(GiftSettings::class)->set('gifts.rate_per_minute', 2);
        $buyer = $this->makeBuyer(500);
        [, $job] = $this->riderJobFor($buyer);
        $wallet = app(WalletService::class)->getOrCreateWallet($buyer);
        $wallet->setPIN('482916');

        for ($i = 0; $i < 3; $i++) {
            $this->expectGiftError('PIN_REQUIRED', fn () => $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'heart')));
        }
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);

        for ($i = 0; $i < 2; $i++) {
            $this->expectGiftError('INVALID_PIN', fn () => $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'heart', ['pin' => '000000'])));
        }
        $this->assertSame(2, (int) $wallet->fresh()->failed_attempts);

        // โควตา 2 ครั้ง/นาที ยังเต็ม — PIN ถูก 2 ครั้งผ่านทั้งคู่ + ตัวนับกรอกผิดกลับเป็น 0
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'heart', ['pin' => '482916']));
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'heart', ['pin' => '482916']));
        $this->assertSame(2, GiftSend::count());
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);
    }

    public function test_pin_threshold_lets_small_gifts_through(): void
    {
        app(GiftSettings::class)->set('gifts.pin_required', true);
        app(GiftSettings::class)->set('gifts.pin_min_amount', 50);
        $buyer = $this->makeBuyer(500);
        [, $job] = $this->riderJobFor($buyer);

        // ฿10 ≤ ฿50 → ไม่ต้องใส่ PIN (แม้ยังไม่ได้ตั้ง)
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'heart'));
        // ฿59 > ฿50 → ต้องมี PIN
        $this->expectGiftError('PIN_NOT_SET', fn () => $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'nc_gold')));

        $this->assertSame(1, GiftSend::count());
    }

    // =====================================================================
    // หน้าเว็บ / แอดมิน
    // =====================================================================

    public function test_wardrobe_page_and_admin_cosmetics_page(): void
    {
        $buyer = $this->makeBuyer(500);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $this->gifts()->send($buyer, $this->cosmeticPayload($job, 'fr_gold'));

        $this->actingAs($riderUser)->get(route('gifts.wardrobe'))->assertOk()
            ->assertSee('ตู้ของขวัญ / ของแต่ง')->assertSee('fr_gold', false);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.gifts.cosmetics.index'))->assertOk()->assertSee('แคตตาล็อกของแต่ง');

        // สีผิดรูปแบบไม่รับ · ถูกต้องบันทึกได้ (เอฟเฟกต์ที่ไม่เข้ากับชนิด → ค่าเริ่มต้นของชนิด)
        $base = ['code' => 'nc_test', 'kind' => 'name_color', 'name_th' => 'สีทดสอบ', 'emoji' => '🎨', 'effect' => 'spin', 'price_thb' => 25, 'duration_days' => 14, 'is_active' => 1];
        $this->actingAs($admin)->post(route('admin.gifts.cosmetics.store'), $base + ['colors' => 'red; background:url(x)'])->assertSessionHasErrors('colors');
        $this->actingAs($admin)->post(route('admin.gifts.cosmetics.store'), $base + ['colors' => '#ff0000, #00ff00'])->assertSessionHasNoErrors();
        $item = GiftItem::where('code', 'nc_test')->firstOrFail();
        $this->assertSame(['colors' => ['#FF0000', '#00FF00'], 'effect' => 'none'], $item->style);
        $this->assertSame(14, $item->duration_days);

        $owned = UserCosmetic::where('user_id', $riderUser->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.gifts.cosmetics.revoke', $owned), ['reason' => 'ทดสอบ'])->assertRedirect();
        $this->assertNotNull($owned->fresh()->revoked_at);
        $this->assertNull($this->cosmetics()->forUser((int) $riderUser->id));

        $this->actingAs($buyer)->get(route('admin.gifts.cosmetics.index'))->assertRedirect();
    }
}
