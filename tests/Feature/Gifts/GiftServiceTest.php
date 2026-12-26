<?php

namespace Tests\Feature\Gifts;

use App\Exceptions\GiftException;
use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\LiveComment;
use App\Models\LiveSession;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Gifts\GiftService;
use App\Services\Gifts\GiftSettings;
use App\Services\Live\LiveSettings;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🎁 ทิป / สติ๊กเกอร์ของขวัญ — เส้นทางเงินของ GiftService (ต้องใช้ MySQL)
 *
 * - เงิน: ผู้ส่ง −ยอดเต็ม · ผู้รับ +ยอดหลังหักค่าธรรมเนียม · กระเป๋า fee +ค่าธรรมเนียม (รวมกันเท่ายอดเต็มทุกสตางค์)
 * - สติ๊กเกอร์คิดค่าธรรมเนียม gifts.platform_fee_percent (20%) · ทิปเงินเปล่า gifts.tip_fee_percent (0%)
 * - idempotency_key: ส่งซ้ำ = รายการเดิม ไม่ตัดเงินซ้ำ · คีย์ผูกกับผู้ส่ง
 * - สิทธิ์: เฉพาะผู้ซื้อของงาน/ออเดอร์ · งานยกเลิก/เลยเวลา/ให้ตัวเอง = ไม่ได้ · ไลฟ์ต้องกำลังออกอากาศ
 * - ยอดไม่พอ / เพดานต่อวัน → ไม่มีเงินขยับ ไม่มีแถว
 */
#[Group('gifts')]
class GiftServiceTest extends TestCase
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

        // CI โหลดฐานจาก schema dump (มีแต่โครงตาราง ไม่มีแถวที่ migration ใส่ไว้) → ใส่สติ๊กเกอร์ชุดเริ่มต้นเอง
        \Database\Seeders\GiftItemSeeder::seedDefaults();

        // เทสต์ชุดนี้ดูเส้นทางเงิน — PIN ทดสอบแยกใน GiftCosmeticsAndPinTest (prod ค่าเริ่มต้นเปิด PIN)
        app(GiftSettings::class)->set('gifts.pin_required', false);
        \App\Services\Gifts\CosmeticService::flushMemo();
    }

    private function gifts(): GiftService
    {
        return app(GiftService::class);
    }

    private function key(): string
    {
        return 'k'.Str::random(20);
    }

    /**
     * ไรเดอร์ + งานส่งของของผู้ซื้อ
     *
     * @return array{0: User, 1: RiderJob}
     */
    private function riderJobFor(User $buyer, array $jobOverrides = []): array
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
        $job->forceFill(array_merge([
            'job_number' => 'GJ'.Str::upper(Str::random(10)),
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
        ], $jobOverrides))->saveQuietly();

        return [$riderUser->fresh(), $job->fresh()];
    }

    private function feeWalletBalance(): float
    {
        return round((float) (PlatformWallet::where('slug', 'fee')->value('balance') ?? 0), 2);
    }

    public function test_sticker_splits_money_between_rider_and_platform(): void
    {
        $buyer = $this->makeBuyer(1000);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $feeBefore = $this->feeWalletBalance();

        $send = $this->gifts()->send($buyer, [
            'recipient_role' => 'rider',
            'context_type' => 'rider_job',
            'context_id' => $job->id,
            'gift_code' => 'bouquet', // ฿99
            'quantity' => 2,
            'message' => '<b>ขอบคุณ</b>มากครับ',
            'idempotency_key' => $this->key(),
            // ราคาจากเครื่องลูกข่ายต้องถูกเมิน
            'unit_price' => 1,
            'amount_total' => 1,
        ]);

        $this->assertSame('198.00', (string) $send->amount_total);
        $this->assertSame('39.60', (string) $send->platform_fee); // 20%
        $this->assertSame('158.40', (string) $send->recipient_amount);
        $this->assertSame('ขอบคุณมากครับ', $send->message);
        $this->assertSame((int) $riderUser->id, (int) $send->recipient_user_id);

        $this->assertSame(802.00, $this->walletBalance($buyer));
        $this->assertSame(158.40, $this->walletBalance($riderUser));
        $this->assertSame(round($feeBefore + 39.60, 2), $this->feeWalletBalance());

        $out = WalletTransaction::find($send->sender_wallet_transaction_id);
        $in = WalletTransaction::find($send->recipient_wallet_transaction_id);
        $this->assertSame('transfer_out', $out->type);
        $this->assertSame('transfer_in', $in->type);
        $this->assertSame(GiftService::REFERENCE_TYPE, $out->reference_type);
        $this->assertSame((int) $send->id, (int) $in->reference_id);
    }

    public function test_plain_tip_goes_to_rider_in_full_by_default(): void
    {
        $buyer = $this->makeBuyer(100);
        [$riderUser, $job] = $this->riderJobFor($buyer);

        $send = $this->gifts()->send($buyer, [
            'recipient_role' => 'rider',
            'context_type' => 'rider_job',
            'context_id' => $job->id,
            'tip_amount' => '25.555', // ปัดเป็น 25.56
            'idempotency_key' => $this->key(),
        ]);

        $this->assertNull($send->gift_item_id);
        $this->assertSame('25.56', (string) $send->amount_total);
        $this->assertSame('0.00', (string) $send->platform_fee);
        $this->assertSame(74.44, $this->walletBalance($buyer));
        $this->assertSame(25.56, $this->walletBalance($riderUser));
    }

    public function test_same_idempotency_key_never_charges_twice(): void
    {
        $buyer = $this->makeBuyer(500);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $payload = [
            'recipient_role' => 'rider',
            'context_type' => 'rider_job',
            'context_id' => $job->id,
            'gift_code' => 'heart',
            'idempotency_key' => $this->key(),
        ];

        $first = $this->gifts()->send($buyer, $payload);
        $second = $this->gifts()->send($buyer, $payload);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, GiftSend::count());
        $this->assertSame(490.00, $this->walletBalance($buyer));
        $this->assertSame(8.00, $this->walletBalance($riderUser));
    }

    public function test_api_send_is_idempotent_and_hides_split_from_sender(): void
    {
        $buyer = $this->makeBuyer(500);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        Sanctum::actingAs($buyer);

        $payload = [
            'recipient_role' => 'rider',
            'context_type' => 'rider_job',
            'context_id' => $job->id,
            'gift_code' => 'flower',
            'quantity' => 3,
            'idempotency_key' => $this->key(),
        ];

        $first = $this->postJson('/api/v1/gifts/send', $payload)->assertStatus(201)
            ->assertJsonPath('data.gift.amount_total', 60)
            ->assertJsonPath('data.gift.recipient_amount', null)
            ->assertJsonPath('data.wallet_balance', 440);
        $this->postJson('/api/v1/gifts/send', $payload)->assertStatus(200)
            ->assertJsonPath('data.gift.id', $first->json('data.gift.id'));
        $this->assertSame(440.00, $this->walletBalance($buyer));

        $this->getJson('/api/v1/gifts/targets?context_type=rider_job&context_id='.$job->id)
            ->assertOk()->assertJsonPath('data.targets.0.recipient_role', 'rider');

        // ฝั่งไรเดอร์เห็นยอดที่ได้จริง
        Sanctum::actingAs($riderUser);
        $this->getJson('/api/v1/gifts/received')->assertOk()
            ->assertJsonPath('data.totals.amount', 48)
            ->assertJsonPath('data.items.0.recipient_amount', 48)
            ->assertJsonPath('data.items.0.gift.code', 'flower');

        // คีย์ผิดรูปแบบ → VALIDATION_ERROR ภาษาไทย
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/gifts/send', array_merge($payload, ['idempotency_key' => 'x']))
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_only_the_buyer_of_an_active_job_can_tip(): void
    {
        $buyer = $this->makeBuyer(500);
        $stranger = $this->makeBuyer(500);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        [, $cancelled] = $this->riderJobFor($buyer, ['status' => 'cancelled']);
        [, $old] = $this->riderJobFor($buyer, ['status' => 'completed', 'completed_at' => now()->subDays(30)]);

        $cases = [
            [$stranger, $job->id, 'NOT_ELIGIBLE'],
            [$buyer, $cancelled->id, 'NOT_ELIGIBLE'],
            [$buyer, $old->id, 'NOT_ELIGIBLE'],
        ];
        foreach ($cases as [$sender, $jobId, $code]) {
            try {
                $this->gifts()->send($sender, [
                    'recipient_role' => 'rider', 'context_type' => 'rider_job', 'context_id' => $jobId,
                    'gift_code' => 'heart', 'idempotency_key' => $this->key(),
                ]);
                $this->fail('ควรส่งไม่ได้');
            } catch (GiftException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }

        // ระบุผู้รับไม่ตรงกับงาน (เช่น ยิง API เอง) → ปฏิเสธ
        try {
            $this->gifts()->send($buyer, [
                'recipient_role' => 'rider', 'context_type' => 'rider_job', 'context_id' => $job->id,
                'recipient_user_id' => $stranger->id, 'gift_code' => 'heart', 'idempotency_key' => $this->key(),
            ]);
            $this->fail('ควรส่งไม่ได้');
        } catch (GiftException $e) {
            $this->assertSame('NOT_ELIGIBLE', $e->errorCode);
        }

        // ไรเดอร์ทิปงานตัวเองไม่ได้ (ไม่ใช่ผู้ซื้อ)
        $this->assertSame([], $this->gifts()->targets($riderUser, 'rider_job', $job->id));

        $this->assertSame(0, GiftSend::count());
        $this->assertSame(500.00, $this->walletBalance($buyer));
        $this->assertSame(0.00, $this->walletBalance($riderUser));
    }

    public function test_insufficient_balance_and_limits_move_no_money(): void
    {
        $buyer = $this->makeBuyer(50);
        [$riderUser, $job] = $this->riderJobFor($buyer);
        $base = ['recipient_role' => 'rider', 'context_type' => 'rider_job', 'context_id' => $job->id];

        $expect = function (array $payload, string $code) use ($buyer) {
            try {
                $this->gifts()->send($buyer, $payload + ['idempotency_key' => $this->key()]);
                $this->fail('ควรส่งไม่ได้');
            } catch (GiftException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        };

        $expect($base + ['gift_code' => 'whale'], 'INSUFFICIENT_BALANCE');
        $expect($base + ['tip_amount' => 9.99], 'VALIDATION_ERROR'); // ขั้นต่ำ ฿10
        $expect($base + ['tip_amount' => -100], 'VALIDATION_ERROR');
        $expect($base + ['gift_code' => 'heart', 'quantity' => 0], 'VALIDATION_ERROR');
        $expect($base + ['gift_code' => 'heart', 'quantity' => 1.5], 'VALIDATION_ERROR');
        $expect($base + ['gift_code' => 'no-such-gift'], 'VALIDATION_ERROR');

        // เพดานต่อวัน ฿20 — ส่งครั้งแรก ฿20 ได้ ครั้งที่สองเกิน
        app(GiftSettings::class)->set('gifts.max_per_send', 20);
        app(GiftSettings::class)->set('gifts.max_per_day', 20);
        $this->gifts()->send($buyer, $base + ['gift_code' => 'flower', 'idempotency_key' => $this->key()]);
        $expect($base + ['gift_code' => 'heart'], 'LIMIT_EXCEEDED');
        $expect($base + ['gift_code' => 'coffee'], 'LIMIT_EXCEEDED'); // ฿39 เกินต่อครั้ง

        $this->assertSame(1, GiftSend::count());
        $this->assertSame(30.00, $this->walletBalance($buyer));
        $this->assertSame(16.00, $this->walletBalance($riderUser));
    }

    public function test_store_tip_on_paid_order_credits_store_owner(): void
    {
        $buyer = $this->makeBuyer(300);
        [$seller, $store] = $this->makeSellerWithStore();
        app(WalletService::class)->getOrCreateWallet($seller);
        $product = $this->makeProduct($seller, $store);
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['store_id' => $store->id, 'status' => 'paid', 'payment_status' => 'paid']);
        $unpaid = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['store_id' => $store->id]);

        $targets = $this->gifts()->targets($buyer, 'order', $order->id);
        $this->assertSame(['store'], array_column($targets, 'recipient_role'));
        $this->assertSame([], $this->gifts()->targets($buyer, 'order', $unpaid->id));

        $this->gifts()->send($buyer, [
            'recipient_role' => 'store', 'context_type' => 'order', 'context_id' => $order->id,
            'tip_amount' => 40, 'idempotency_key' => $this->key(),
        ]);

        $this->assertSame(260.00, $this->walletBalance($buyer));
        $this->assertSame(40.00, $this->walletBalance($seller));
    }

    public function test_live_gift_pays_host_and_shows_for_every_viewer(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        app(WalletService::class)->getOrCreateWallet($seller);
        $viewer = $this->makeBuyer(5000);
        app(LiveSettings::class)->set('live.enabled', true);

        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์ทดสอบ', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(['status' => LiveSession::STATUS_LIVE, 'started_at' => now()->subMinutes(3)])->save();

        $send = $this->gifts()->send($viewer, [
            'recipient_role' => 'host', 'context_type' => 'live_session', 'context_id' => $live->id,
            'gift_code' => 'whale', 'message' => 'สู้ๆ', 'idempotency_key' => $this->key(),
        ]);

        $this->assertSame('399.80', (string) $send->platform_fee); // 20% ของ 1,999
        $this->assertSame(3001.00, $this->walletBalance($viewer));
        $this->assertSame(1599.20, $this->walletBalance($seller));

        $comment = LiveComment::where('gift_send_id', $send->id)->firstOrFail();
        $this->assertSame('whale', $comment->gift['animation']);
        $this->assertStringContainsString('ปลาวาฬ', $comment->body);

        // หน้าดูของคนอื่น (polling เดิม) ได้บรรทัดของขวัญ
        $this->getJson(route('live.state', $live->id))->assertOk()
            ->assertJsonPath('data.comments.0.gift.code', 'whale')
            ->assertJsonPath('data.comments.0.gift.send_id', $send->id);

        // ผู้ไลฟ์ส่งให้ตัวเองไม่ได้ · ไลฟ์จบแล้วส่งไม่ได้
        foreach ([[$seller, $live], [$viewer, null]] as [$who, $session]) {
            if ($session === null) {
                $live->forceFill(['status' => LiveSession::STATUS_ENDED, 'ended_at' => now()])->save();
            }
            try {
                $this->gifts()->send($who, [
                    'recipient_role' => 'host', 'context_type' => 'live_session', 'context_id' => $live->id,
                    'gift_code' => 'heart', 'idempotency_key' => $this->key(),
                ]);
                $this->fail('ควรส่งไม่ได้');
            } catch (GiftException $e) {
                $this->assertSame('NOT_ELIGIBLE', $e->errorCode);
            }
        }

        $this->assertSame(1, GiftSend::count());
    }

    public function test_catalog_comes_from_migration_with_ten_baht_minimum(): void
    {
        $this->assertGreaterThanOrEqual(7, GiftItem::where('is_active', true)->count());
        $this->assertSame(0, GiftItem::where('price_thb', '<', 10)->count());

        $catalog = $this->gifts()->catalog($this->makeBuyer(77));
        $this->assertSame(77.0, $catalog['wallet_balance']);
        $this->assertSame(20.0, $catalog['fee']['sticker_percent']);
        $this->assertSame(0.0, $catalog['fee']['tip_percent']);
        $this->assertSame(10.0, $catalog['tip']['min']);
    }

    public function test_rate_limit_blocks_rapid_sends(): void
    {
        $buyer = $this->makeBuyer(1000);
        [, $job] = $this->riderJobFor($buyer);
        app(GiftSettings::class)->set('gifts.rate_per_minute', 2);
        RateLimiter::clear('gift-send:'.$buyer->id);

        $payload = ['recipient_role' => 'rider', 'context_type' => 'rider_job', 'context_id' => $job->id, 'gift_code' => 'heart'];
        $this->gifts()->send($buyer, $payload + ['idempotency_key' => $this->key()]);
        $this->gifts()->send($buyer, $payload + ['idempotency_key' => $this->key()]);

        $this->expectException(GiftException::class);
        $this->gifts()->send($buyer, $payload + ['idempotency_key' => $this->key()]);
    }

    public function test_pages_render_gift_ui_and_admin_can_manage_catalog(): void
    {
        // หน้าออเดอร์ของผู้ซื้อ: การ์ดทิปร้าน + แผ่นส่งของขวัญ
        $buyer = $this->makeBuyer(300);
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store);
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], ['store_id' => $store->id, 'status' => 'paid', 'payment_status' => 'paid']);
        $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()
            ->assertSee('ให้ทิป / ส่งสติ๊กเกอร์ขอบคุณ')
            ->assertSee('giftSheet(', false)
            ->assertSee('giftOverlay()', false);

        // หน้าไลฟ์ของผู้ชมที่ล็อกอิน: ปุ่มของขวัญ
        app(LiveSettings::class)->set('live.enabled', true);
        $live = LiveSession::create(['store_id' => $store->id, 'user_id' => $seller->id, 'title' => 'ไลฟ์ทดสอบ', 'status' => LiveSession::STATUS_SCHEDULED]);
        $live->forceFill(['status' => LiveSession::STATUS_LIVE, 'started_at' => now()->subMinutes(3)])->save();
        $this->actingAs($buyer)->get(route('live.show', $live->id))->assertOk()->assertSee('ส่งของขวัญให้ผู้ไลฟ์');

        // แอดมิน: หน้าเปิดได้ · แก้ค่าตั้ง · เพิ่ม/ลบสติ๊กเกอร์ (ราคาต่ำกว่า ฿10 ไม่ได้)
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.gifts.index'))->assertOk()->assertSee('แคตตาล็อกสติ๊กเกอร์');
        $this->actingAs($admin)->post(route('admin.gifts.settings.update'), [
            'enabled' => 1, 'platform_fee_percent' => 15, 'tip_fee_percent' => 0, 'tip_min' => 10,
            'max_per_send' => 5000, 'max_per_day' => 10000, 'max_quantity' => 50, 'tip_window_days' => 5, 'rate_per_minute' => 10,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(15.0, app(GiftSettings::class)->stickerFeePercent());

        $this->actingAs($admin)->post(route('admin.gifts.items.store'), [
            'code' => 'cheap', 'name_th' => 'ถูกเกิน', 'emoji' => '🍬', 'animation' => 'burst', 'price_thb' => 5, 'tier' => 'small',
        ])->assertSessionHasErrors('price_thb');
        $this->actingAs($admin)->post(route('admin.gifts.items.store'), [
            'code' => 'candy', 'name_th' => 'ลูกอม', 'emoji' => '🍬', 'animation' => 'burst', 'price_thb' => 15, 'tier' => 'small', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $candy = GiftItem::where('code', 'candy')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.gifts.items.destroy', $candy))->assertRedirect();
        $this->assertNull(GiftItem::find($candy->id));

        // ผู้ใช้ทั่วไปเข้าหน้าแอดมินไม่ได้ (ถูกพาออก)
        $this->actingAs($buyer)->get(route('admin.gifts.index'))->assertRedirect();
    }
}
