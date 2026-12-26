<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketListingOption;
use App\Models\FreshMarketListingOptionGroup;
use App\Models\FreshMarketMessage;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 💬 (2026-12-22) สั่งอาหารผ่าน LINE ตั้งแต่กดปุ่ม "สั่งซื้อ" จนได้ออเดอร์จริง (ต้องใช้ MySQL)
 *
 * เดิมปุ่มสั่งซื้อถามจำนวนกลับมา แต่ไม่ได้จำสินค้าไว้ → ข้อความถัดไปถูกตีเป็นคำค้นหา ไม่มีใครสั่งสำเร็จ
 */
class FreshMarketLineOrderTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_ID = 'Ubbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private User $buyer;

    private User $owner;

    private FreshMarketListing $listing;

    private FreshMarketListing $other;

    /** คำตอบล่าสุดของบอทจากการกดปุ่ม */
    private array $reply = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 0, 'fee_mode' => 'percentage',
            'escrow_enabled' => true, 'cod_enabled' => false, 'rider_enabled' => true, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        Setting::set('pricing.fresh_market_gp_rate', '0', 'float', 'pricing');
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');

        $this->owner = User::factory()->create();
        $shop = FreshMarketSeller::create([
            'user_id' => $this->owner->id, 'shop_name' => 'ร้านลุง', 'phone' => '0812345678', 'address' => 'ตลาด', 'latitude' => 13.75, 'longitude' => 100.5,
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $listing = fn (string $title, float $price) => FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => $title, 'price' => $price, 'unit' => 'จาน', 'quantity_available' => 10,
            'latitude' => 13.75, 'longitude' => 100.5, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ])->fresh();
        $this->listing = $listing('ข้าวผัด', 50);
        $this->other = $listing('ปลาทอด', 300);

        $this->buyer = User::factory()->create();
        $this->buyer->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now(), 'line_user_id' => self::LINE_ID])->save();
        app(WalletService::class)->getOrCreateWallet($this->buyer)->forceFill(['balance' => 500, 'status' => 'active'])->save();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function conversation(string $state, array $context = []): FreshMarketConversation
    {
        FreshMarketConversation::query()->delete();

        return FreshMarketConversation::create([
            'line_user_id' => self::LINE_ID, 'user_id' => $this->buyer->id, 'conversation_state' => $state, 'context' => $context, 'last_message_at' => now(),
        ]);
    }

    private function say(string $text): string
    {
        return (string) (app(FreshMarketChannelManager::class)->processMessage(self::LINE_ID, $text)['text'] ?? '');
    }

    private function pressOrder(): void
    {
        app(FreshMarketChannelManager::class)->handlePostback(self::LINE_ID, 'action=order&listing_id='.$this->listing->id);
    }

    public function test_order_button_leads_to_a_real_paid_order_from_any_step(): void
    {
        $orders = 0;
        foreach (['search_browsing', 'idle', 'order_review', 'order_tracking', 'search_location'] as $state) {
            $conversation = $this->conversation($state, ['search' => ['result_listing_ids' => [$this->listing->id]]]);

            $this->pressOrder();
            $conversation->refresh();
            $this->assertSame('order_quantity', $conversation->conversation_state, $state);
            $this->assertSame($this->listing->id, $conversation->context['order']['listing_id'] ?? null, $state);

            $this->say('2 นัดรับ');
            $this->assertSame('order_review', $conversation->fresh()->conversation_state, $state);
            $this->say('ยืนยัน');

            $this->assertSame(++$orders, FreshMarketOrder::count(), $state);
        }

        $order = FreshMarketOrder::latest('id')->firstOrFail();
        $this->assertSame('paid', $order->payment_status);
        $this->assertEqualsWithDelta(100.0, (float) $order->total_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $this->buyer->wallet()->value('balance'), 0.001, '5 ออเดอร์ × 100');
    }

    public function test_an_order_in_progress_is_replaced_by_the_newly_chosen_item(): void
    {
        $conversation = $this->conversation('order_review', ['order' => ['listing_id' => 999999, 'quantity' => 9, 'delivery_type' => 'pickup']]);

        $this->pressOrder();

        $order = $conversation->fresh()->context['order'];
        $this->assertSame($this->listing->id, $order['listing_id']);
        $this->assertArrayNotHasKey('quantity', $order, 'จำนวนของรายการเก่าต้องไม่ติดมา');
    }

    // =====================================================
    // ใบสรุปคำสั่งซื้อ (ปุ่มยืนยัน/ยกเลิกบนการ์ด)
    // =====================================================

    /** กดปุ่มบนการ์ด (postback) แล้วคืนข้อความที่บอทตอบ */
    private function press(string $data): string
    {
        $bot = new class extends FreshMarketChannelManager
        {
            public array $last = [];

            protected function sendReply(string $replyToken, array $result): void
            {
                $this->last = $result;
            }
        };
        $bot->handlePostback(self::LINE_ID, $data, ['reply_token' => 'r']);
        $this->reply = $bot->last;

        return (string) ($this->reply['text'] ?? '');
    }

    /** พิมพ์ข้อความ แล้วคืนปุ่ม [ยืนยัน, ยกเลิก] ที่อยู่บนการ์ดสรุป */
    private function review(string $text): array
    {
        $result = app(FreshMarketChannelManager::class)->processMessage(self::LINE_ID, $text);
        $this->reply = $result;

        return array_map(fn (array $b) => $b['action']['data'], $result['flex']['footer']['contents'] ?? []);
    }

    private function pick(FreshMarketListing $listing): void
    {
        $this->press('action=order&listing_id='.$listing->id);
    }

    private function balance(): float
    {
        return (float) $this->buyer->wallet()->value('balance');
    }

    private function sendPin(float $lat, float $lng): string
    {
        return (string) (app(FreshMarketChannelManager::class)->processLocation(self::LINE_ID, $lat, $lng)['text'] ?? '');
    }

    public function test_an_old_review_card_cannot_buy_the_item_chosen_after_it(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        [$oldConfirm, $oldCancel] = $this->review('2 นัดรับ');
        $this->pick($this->other);

        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($oldConfirm));
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press('action=confirm_order&order_id=0'), 'การ์ดไม่มีรหัส');
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($oldCancel));
        $this->assertSame(0, FreshMarketOrder::count());
        $this->assertSame(500.0, $this->balance());

        // การ์ดเก่าไม่ล้มสิ่งที่กำลังเลือกอยู่ และใบใหม่สั่งได้ครั้งเดียว
        [$confirm] = $this->review('1 นัดรับ');
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->press($confirm));
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($confirm));
        $this->assertSame([$this->other->id], FreshMarketOrder::pluck('listing_id')->all());
        $this->assertSame(200.0, $this->balance());
    }

    public function test_two_confirms_handled_at_the_same_time_make_one_order(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('2 นัดรับ');

        // สองคำขออ่านบทสนทนาตอนยัง "รอยืนยัน" ทั้งคู่
        $bot = new class extends FreshMarketChannelManager
        {
            public function confirm(FreshMarketConversation $conversation): string
            {
                return (string) $this->createOrderFromContext($conversation)['text'];
            }
        };
        [$first, $second] = [FreshMarketConversation::firstOrFail(), FreshMarketConversation::firstOrFail()];

        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $bot->confirm($first));
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $bot->confirm($second));
        $this->assertSame(1, FreshMarketOrder::count());
        $this->assertSame(400.0, $this->balance());
        $this->assertSame('order_tracking', FreshMarketConversation::value('conversation_state'));
    }

    public function test_a_price_raised_after_the_review_is_shown_again_before_charging(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('2 นัดรับ');
        FreshMarketListing::whereKey($this->listing->id)->update(['price' => 90]);

        [$confirm] = $this->review('ยืนยัน');

        $this->assertStringContainsString('ยังไม่หักเงิน', (string) $this->reply['text']);
        $this->assertStringContainsString('180', (string) $this->reply['text']);
        $this->assertSame(0, FreshMarketOrder::count());
        $this->assertSame(500.0, $this->balance());

        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->press($confirm));
        $this->assertSame(320.0, $this->balance());
    }

    public function test_a_review_card_expires_like_a_typed_answer(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        [$confirm] = $this->review('2 นัดรับ');
        $this->travel(26)->hours();

        $this->assertStringContainsString('หมดเวลา', $this->press($confirm));
        $this->assertSame(0, FreshMarketOrder::count());
    }

    public function test_cancel_after_paying_really_cancels_and_refunds(): void
    {
        foreach (['พิมพ์', 'การ์ด'] as $i => $how) {
            $this->conversation('idle');
            $this->pick($this->listing);
            [$confirm, $cancel] = $this->review('2 นัดรับ');
            $this->press($confirm);
            $order = FreshMarketOrder::latest('id')->firstOrFail();
            $this->assertSame(400.0, $this->balance());

            $text = $how === 'พิมพ์' ? $this->say('ยกเลิก') : $this->press($cancel);
            $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์ #'.$order->order_number, $text, $how);
            $this->assertSame('pending', $order->fresh()->order_status, 'ถามก่อน ยังไม่ยกเลิก');

            $this->press("action=buyer_cancel_order&order_id={$order->id}&confirm=1");
            $this->assertSame('cancelled', $order->fresh()->order_status);
            $this->assertSame(500.0, $this->balance(), 'เงินกลับครบ');
            $this->assertSame($i + 1, FreshMarketOrder::count());
        }

        // ร้านรับออเดอร์แล้ว = บอกว่ายกเลิกไม่ได้ ห้ามตอบว่ายกเลิกแล้ว
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        app(FreshMarketService::class)->applyAction(FreshMarketOrder::latest('id')->firstOrFail(), 'accept', 'seller', $this->owner);
        $this->assertStringContainsString('ยกเลิกไม่ได้', $this->say('ยกเลิก'));
    }

    /** การ์ดของสินค้าที่ไม่ได้สั่ง กด "ยกเลิก" แล้วต้องไม่ชวนยกเลิกออเดอร์อื่นที่จ่ายเงินไปแล้ว */
    public function test_cancel_on_an_unused_card_never_offers_to_cancel_another_paid_order(): void
    {
        $this->conversation('idle');
        $this->pick($this->other);
        [, $unusedCancel] = $this->review('1 นัดรับ');
        $this->pick($this->listing);
        [$confirm, $usedCancel] = $this->review('1 นัดรับ');
        $this->press($confirm);
        $order = FreshMarketOrder::firstOrFail();

        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($unusedCancel));
        $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์ #'.$order->order_number, $this->press($usedCancel));
        $this->assertSame('pending', $order->fresh()->order_status);
    }

    /** ตอบคำถามยกเลิกด้วยการพิมพ์: ยกเลิกออเดอร์ที่ถามถึง ไม่ใช่ไปยืนยันซื้อของอีกอย่างที่ค้างในแชท */
    public function test_a_typed_yes_answers_the_cancel_question_not_the_open_review(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        $first = FreshMarketOrder::firstOrFail();
        $this->pick($this->other);
        $this->review('1 นัดรับ');

        $this->assertStringContainsString('#'.$first->order_number, $this->say('สถานะ'), 'ถามสถานะระหว่างสั่งของชิ้นใหม่ได้');
        $this->press("action=buyer_cancel_order&order_id={$first->id}");
        $this->assertStringContainsString('#'.$first->order_number.' เรียบร้อย', $this->say('ยืนยัน'));
        $this->assertSame('cancelled', $first->fresh()->order_status);
        $this->assertSame(1, FreshMarketOrder::count());
        $this->assertSame(500.0, $this->balance());

        // ใบที่ค้างอยู่ยังสั่งได้ตามปกติ และคำถามเดิมตอบซ้ำไม่ได้
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->say('ยืนยัน'));
        $second = FreshMarketOrder::latest('id')->firstOrFail();
        $this->assertSame($this->other->id, $second->listing_id);

        // กดปุ่มอื่น หรือทิ้งไว้นาน แล้วค่อยพิมพ์ "ยืนยัน" = ยังไม่ยกเลิก
        $this->press("action=buyer_cancel_order&order_id={$second->id}");
        $this->press("action=track_order&order_id={$second->id}");
        $this->say('ยืนยัน');
        $this->press("action=buyer_cancel_order&order_id={$second->id}");
        $this->travel(6)->minutes();
        $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์', $this->say('ยืนยัน'), 'ถามซ้ำก่อน');
        $this->assertSame('pending', $second->fresh()->order_status);
        $this->say('ยืนยันยกเลิก');
        $this->assertSame('cancelled', $second->fresh()->order_status);
    }

    public function test_cancel_before_confirming_only_drops_the_review(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        [$confirm, $cancel] = $this->review('2 นัดรับ');

        $this->assertStringContainsString('ยกเลิกคำสั่งซื้อเรียบร้อย', $this->press($cancel));
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($confirm));

        $this->pick($this->listing);
        $this->review('2 นัดรับ');
        $this->assertStringContainsString('ยกเลิกแล้ว', $this->say('ยกเลิก'));
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));
        $this->assertSame(0, FreshMarketOrder::count());
    }

    public function test_a_delivery_pin_sent_before_the_quantity_is_kept(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->assertStringContainsString('กี่ จาน', $this->sendPin(13.76, 100.51));

        [$confirm] = $this->review('2');
        $this->assertStringContainsString('ให้ส่ง', (string) $this->reply['text']);
        $this->assertStringContainsString('13.76,100.51', (string) $this->reply['text'], 'ต้องเห็นจุดส่งก่อนจ่าย');
        $this->assertStringNotContainsString('13.76,100.51', (string) FreshMarketMessage::latest('id')->value('content'), 'ประวัติแชทที่ส่งให้ AI ไม่มีพิกัดบ้าน');
        $this->press($confirm);

        $order = FreshMarketOrder::firstOrFail();
        $this->assertSame('rider', $order->delivery_type);
        $this->assertEqualsWithDelta(13.76, (float) $order->buyer_latitude, 0.00001);
        $this->assertGreaterThan(0, (float) $order->delivery_fee);
        // สั่งส่ง = ราคาออนไลน์ (ราคาร้าน 50 + GP ตลาดไทยพร้อม 10%) × 2
        $this->assertEqualsWithDelta(500 - 110 - (float) $order->delivery_fee, $this->balance(), 0.001);
    }

    public function test_an_old_search_pin_is_never_used_as_the_delivery_address(): void
    {
        $this->conversation('search_location');
        $this->sendPin(13.76, 100.51);
        $this->pick($this->listing);
        $this->review('1 ส่ง');
        $this->assertStringContainsString('13.76,100.51', (string) $this->reply['text'], 'เพิ่งส่งพิกัดมาค้นหา = ใช้ส่งของได้');

        $this->travel(2)->hours();
        $this->pick($this->listing);
        $this->assertStringContainsString('ส่งที่ไหน', $this->say('1 ส่ง'));

        $this->sendPin(13.77, 100.52);
        $this->say('ยืนยัน');
        $this->assertEqualsWithDelta(13.77, (float) FreshMarketOrder::firstOrFail()->buyer_latitude, 0.00001);
    }

    public function test_asking_for_status_later_shows_the_order_not_an_expiry_message(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        $order = FreshMarketOrder::firstOrFail();
        app(FreshMarketService::class)->applyAction($order, 'accept', 'seller', $this->owner);

        $this->travel(62)->minutes();
        foreach (['ครั้งแรก', 'ครั้งที่สอง'] as $time) {
            $text = $this->say('สถานะ');
            $this->assertStringContainsString('#'.$order->order_number, $text, $time);
            $this->assertStringNotContainsString('หมดเวลา', $text, $time);
        }
    }

    /** จ่ายค่าข้าวผัดไปแล้ว ปลาทอดอยู่ในใบสรุป แล้วกดยกเลิกออเดอร์ข้าวผัด (บอทถามยืนยันค้างไว้) */
    private function askToCancelWhileReviewingAnother(string $review = '1 นัดรับ'): FreshMarketOrder
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        $paid = FreshMarketOrder::firstOrFail();
        $this->pick($this->other);
        $this->review($review);
        $this->assertStringContainsString('ไม่ยกเลิก', $this->press("action=buyer_cancel_order&order_id={$paid->id}"));

        return $paid;
    }

    /** ไม่ตอบคำถามยกเลิก แต่ส่งหมุด/รูปต่อ → "ยืนยัน" คือสั่งของใหม่ ห้ามไปยกเลิกออเดอร์ที่จ่ายแล้ว */
    public function test_yes_after_a_pin_or_photo_orders_the_new_item_instead_of_cancelling_the_paid_one(): void
    {
        $photo = fn () => (string) app(FreshMarketChannelManager::class)->processImage(self::LINE_ID, 'img-1')['text'];
        $cases = [
            'รอหมุดจุดส่งอยู่' => ['1 ส่ง', fn () => $this->sendPin(13.76, 100.51)],
            'นัดรับเอง ส่งหมุดมา' => ['1 นัดรับ', fn () => $this->sendPin(13.76, 100.51)],
            'ส่งรูปมา' => ['1 นัดรับ', $photo],
        ];
        foreach ($cases as $case => [$review, $next]) {
            FreshMarketOrder::query()->delete();
            $this->buyer->wallet()->update(['balance' => 1000]);
            $paid = $this->askToCancelWhileReviewingAnother($review);
            $next();
            $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->say('ยืนยัน'), $case);
            $this->assertSame('pending', $paid->fresh()->order_status, $case);
            $this->assertSame($this->other->id, FreshMarketOrder::latest('id')->value('listing_id'), $case);
        }

        // ใบเดิมมีหมุดแล้ว ส่งหมุดใหม่ = ใบสรุปใหม่ของจุดใหม่
        FreshMarketOrder::query()->delete();
        $this->buyer->wallet()->update(['balance' => 1000]);
        $paid = $this->askToCancelWhileReviewingAnother('1 ส่ง');
        $this->sendPin(13.76, 100.51);
        $this->press("action=buyer_cancel_order&order_id={$paid->id}");
        $this->assertStringContainsString('ได้รับจุดส่งใหม่', $this->sendPin(13.77, 100.52));
        $this->say('ยืนยัน');
        $this->assertSame('pending', $paid->fresh()->order_status);
        $this->assertSame(2, FreshMarketOrder::count());
    }

    public static function politeCancelAnswers(): array
    {
        return array_map(fn (string $w) => [$w], [
            'ยืนยันยกเลิกค่ะ', 'ยืนยัน ยกเลิก ครับ', 'ใช่ค่ะ', 'ใช่ๆ', 'ยืนยันครับ', 'ตกลงจ้า', 'โอเคนะคะ', 'Yes',
            'ยืนยันยกเลิกคำสั่งซื้อค่ะ', 'ยืนยันการยกเลิกออเดอร์',
        ]);
    }

    #[DataProvider('politeCancelAnswers')]
    public function test_a_polite_yes_cancels_the_asked_order_and_says_what_is_still_open(string $answer): void
    {
        $paid = $this->askToCancelWhileReviewingAnother();
        $text = $this->say($answer);

        $this->assertSame('cancelled', $paid->fresh()->order_status);
        $this->assertStringContainsString('คืนเงิน ฿50.00', $text);
        $this->assertStringContainsString('ใบสรุป ปลาทอด ยังรออยู่', $text, '"ยืนยัน" คำถัดไปคือสั่งปลาทอด ต้องบอกก่อน');
        $this->assertSame(1, FreshMarketOrder::count());
    }

    public static function unclearCancelAnswers(): array
    {
        return array_map(fn (string $w) => [$w], [
            'ยกเลิกเลย', 'ยกเลิก', 'ยกเลิกปลาทอดด้วย', 'ไม่เอาแล้วค่ะ', 'ยืนยันแล้วไง',
            'ค่ะ', 'ครับ', 'ได้ค่ะ', 'แน่ใจค่ะ', 'ขอยกเลิกค่ะ', 'ต้องการยกเลิกครับ', 'ยกเลิกคำสั่งซื้อ', 'ไม่ต้องการแล้วค่ะ', 'คืนเงินด้วยค่ะ',
            // ถามกลับ = ยังไม่ได้ตอบ · พูดเรื่องอื่นตอนมีใบสรุปรออยู่ = ถามให้ชัดก่อน
            'ยืนยันยกเลิก?', 'ใช่?', 'โอเค ?', 'เงินจะกลับมาเมื่อไหร่',
        ]);
    }

    #[DataProvider('unclearCancelAnswers')]
    public function test_an_unclear_answer_asks_again_and_never_buys_the_open_review(string $answer): void
    {
        $paid = $this->askToCancelWhileReviewingAnother();
        $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์ #'.$paid->order_number, $this->say($answer));
        $this->assertSame('pending', $paid->fresh()->order_status);

        $this->say('ยืนยัน');
        $this->assertSame('cancelled', $paid->fresh()->order_status);
        $this->assertSame(1, FreshMarketOrder::count(), 'ปลาทอดยังไม่ถูกสั่ง');
    }

    /** ไม่มีใบสรุปอื่นรออยู่: คำตอบกำกวมก็ต้องถามซ้ำ แต่คุยเรื่องอื่น/บอกจำนวนได้ตามปกติ */
    public function test_an_unclear_answer_without_an_open_review(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        $paid = FreshMarketOrder::firstOrFail();
        $ask = fn () => $this->press("action=buyer_cancel_order&order_id={$paid->id}");

        $ask();
        $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์', $this->say('ขอยกเลิกค่ะ'));
        $this->assertStringContainsString('ยืนยันยกเลิกออเดอร์', $this->say('ค่ะ'));
        $this->assertStringNotContainsString('ยืนยันยกเลิกออเดอร์', $this->say('ร้านอยู่ตรงไหน'));

        // กำลังบอกจำนวนของชิ้นใหม่ ไม่ใช่ตอบเรื่องยกเลิก
        $this->pick($this->other);
        $ask();
        $this->review('โอเค 1 นัดรับ');
        $this->assertStringContainsString('ปลาทอด', (string) $this->reply['text']);
        $this->assertSame('order_review', FreshMarketConversation::value('conversation_state'));
        $this->assertSame('pending', $paid->fresh()->order_status);
    }

    /** ลงท้ายด้วยเครื่องหมายคำถาม = ถาม ห้ามสั่งซื้อ ห้ามล้างงานที่ทำค้างไว้ */
    public function test_a_question_is_never_taken_as_a_command(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        foreach (['ยืนยัน?', 'ok?', 'โอเค？', 'ใช่ ? 🤔', 'สั่งซื้อ?', 'ยกเลิก?'] as $question) {
            $this->assertStringContainsString('กรุณาพิมพ์', $this->say($question), $question);
        }
        $this->assertSame(0, FreshMarketOrder::count());
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->say('ยืนยันเลยค่ะ!'));

        foreach (['ยกเลิก?', 'หยุด?', 'เริ่มใหม่?'] as $question) {
            $listing = $this->conversation('listing_details', ['listing' => ['images' => ['a'], 'image_count' => 1, 'title' => 'มะม่วง']]);
            $this->say($question);
            $this->assertSame('listing_details', $listing->fresh()->conversation_state, $question);
        }
        $this->say('ยกเลิกครับ');
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));
    }

    /** พิมพ์จำนวนของชิ้นแรก แล้วกดสั่งอีกชิ้น/ยกเลิกระหว่างที่ระบบกำลังคิดราคา → ห้ามได้ใบสรุปที่ชื่อกับราคาคนละชิ้น */
    public function test_a_review_never_mixes_two_items(): void
    {
        $duringPricing = function (callable $tap, string $text): string {
            $armed = true;
            FreshMarketListing::retrieved(function () use (&$armed, $tap) {
                if ($armed) {
                    $armed = false;
                    $tap();
                }
            });
            $reply = $this->say($text);
            $this->assertFalse($armed);

            return $reply;
        };

        foreach ([[$this->other, $this->listing], [$this->listing, $this->other]] as [$first, $second]) {
            $this->conversation('idle');
            $this->pick($first);
            $text = $duringPricing(fn () => $this->pick($second), '1 นัดรับ');
            $this->assertStringContainsString('ตอนนี้เลือก '.$second->title, $text);

            $this->review('1 นัดรับ');
            $this->assertStringContainsString($second->title, (string) $this->reply['text']);
            $this->assertStringContainsString('หักจาก Wallet ฿'.(int) $second->price, (string) $this->reply['text']);
        }

        $this->conversation('idle');
        $this->pick($this->listing);
        $this->assertStringContainsString('ยังไม่ได้สั่งซื้อ', $duringPricing(fn () => $this->say('ยกเลิก'), '1 นัดรับ'));
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));
        $this->assertSame(0, FreshMarketOrder::count());
    }

    public function test_no_keeps_the_order_and_the_open_review(): void
    {
        foreach (['ไม่ค่ะ', 'ไม่ยกเลิกครับ', 'ไม่ต้อง'] as $answer) {
            FreshMarketOrder::query()->delete();
            $this->buyer->wallet()->update(['balance' => 1000]);
            $paid = $this->askToCancelWhileReviewingAnother();
            $text = $this->say($answer);
            $this->assertStringContainsString('#'.$paid->order_number, $text, $answer);
            $this->assertStringContainsString('ใบสรุป ปลาทอด ยังรออยู่', $text, $answer);
            $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->say('ยืนยันค่ะ'), $answer);
            $this->assertSame('pending', $paid->fresh()->order_status, $answer);
        }

        // พูดถึงการสั่งซื้อชัด ๆ = ใบสรุป ไม่ใช่คำตอบเรื่องยกเลิก
        FreshMarketOrder::query()->delete();
        $paid = $this->askToCancelWhileReviewingAnother();
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->say('ยืนยันสั่งซื้อค่ะ'));
        $this->assertSame('pending', $paid->fresh()->order_status);
    }

    /** กดยืนยันสองทีติดกันขณะมีคำถามยกเลิกค้าง: คำขอที่สองโหลดแชทไว้ก่อนคำขอแรกใช้ใบสรุป → ห้ามคืนสิทธิ์ใบสรุปนั้น */
    public function test_a_double_tap_buys_once_even_with_an_open_cancel_question(): void
    {
        $this->buyer->wallet()->update(['balance' => 1000]);
        $paid = $this->askToCancelWhileReviewingAnother();
        $token = FreshMarketConversation::firstOrFail()->getFlowContext('order')['review_token'];
        $confirm = "action=confirm_order&r={$token}";

        $first = new class extends FreshMarketChannelManager
        {
            protected function claimReview(FreshMarketConversation $conversation, ?string $token = null): ?array
            {
                $ctx = parent::claimReview($conversation, $token);
                \Fiber::suspend();

                return $ctx;
            }
        };
        $request = new \Fiber(fn () => $first->handlePostback(self::LINE_ID, $confirm, []));
        $started = false;
        FreshMarketConversation::retrieved(function () use (&$started, $request) {
            if (! $started) {
                $started = true;
                $request->start();
            }
        });

        $second = $this->press($confirm);
        $request->resume();

        $this->assertTrue($request->isTerminated());
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $second);
        $this->assertSame(1, FreshMarketOrder::where('listing_id', $this->other->id)->count());
        $this->assertSame(650.0, $this->balance());
        $this->assertSame('pending', $paid->fresh()->order_status);
    }

    public function test_delivery_stays_delivery_after_topping_up_the_wallet(): void
    {
        $this->buyer->wallet()->update(['balance' => 10]);
        // จุดส่งมาจากตอนค้นหาของใกล้บ้าน (ไม่ได้ส่งซ้ำในขั้นสั่งซื้อ)
        $this->conversation('search_location');
        $this->sendPin(13.76, 100.51);
        $this->pick($this->listing);
        $this->assertStringContainsString('Wallet คงเหลือ', $this->say('2 ส่ง'));

        $this->buyer->wallet()->update(['balance' => 500]);
        $this->review('2');
        $this->assertStringContainsString('ให้ส่ง', (string) $this->reply['text']);
        $this->say('ยืนยัน');
        $this->assertSame('rider', FreshMarketOrder::firstOrFail()->delivery_type);
    }

    public function test_status_tells_about_an_order_the_system_cancelled_and_refunded(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->say('ยืนยัน');
        $order = FreshMarketOrder::firstOrFail();
        app(FreshMarketService::class)->cancelOrder($order, 'ร้านเตรียมสินค้าไม่ทัน', 'system');

        foreach (['แชทยังจำออเดอร์', 'แชทเริ่มใหม่แล้ว'] as $when) {
            $text = $this->say('สถานะ');
            $this->assertStringContainsString('#'.$order->order_number, $text, $when);
            $this->assertStringContainsString('ร้านเตรียมสินค้าไม่ทัน', $text, $when);
            $this->assertStringContainsString('คืนเงิน ฿50.00 เข้า Wallet แล้ว', $text, $when);
            FreshMarketConversation::firstOrFail()->resetToIdle();
        }

        // แชทจำใบที่จบแล้ว แต่มีใบใหม่กว่า (สั่งจากแอป) ที่ยังไม่จบ → ตอบใบที่ยังไม่จบ
        $this->conversation('order_tracking', ['order' => ['order_id' => $order->id]]);
        $newer = app(FreshMarketService::class)->createOrder($this->buyer->fresh(), $this->other->fresh(), ['quantity' => 1, 'delivery_type' => 'pickup', 'payment_method' => 'wallet']);
        $this->assertStringContainsString('#'.$newer->order_number, $this->say('สถานะ'));
        $this->assertStringContainsString('#'.$newer->order_number, $this->say('ของถึงไหนแล้ว'));

        // เกิน 7 วันและแชทไม่ได้จำไว้ = ไม่ขุดของเก่ามาตอบ
        app(FreshMarketService::class)->cancelOrder($newer, '', 'buyer', $this->buyer);
        $this->conversation('idle');
        $this->travel(8)->days();
        $this->assertStringContainsString('ไม่พบข้อมูลออเดอร์', $this->say('สถานะ'));
    }

    public function test_the_chat_never_gets_stuck_on_a_review_that_cannot_be_confirmed(): void
    {
        // สินค้าถูกลบระหว่างรอยืนยัน
        $this->conversation('idle');
        $this->pick($this->other);
        $this->review('1 นัดรับ');
        $this->other->delete();
        $this->assertStringContainsString('ไม่พบสินค้า', $this->say('ยืนยัน'));
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));

        // ใบสรุปที่ออกก่อนมีระบบรหัส (ค้างข้ามการอัปเดตเว็บ)
        $legacy = ['order' => ['listing_id' => $this->listing->id, 'quantity' => 1, 'delivery_type' => 'pickup', 'total_amount' => 50]];
        $this->conversation('order_review', $legacy);
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->say('ยืนยัน'));
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));
        $this->conversation('order_review', $legacy);
        $this->assertStringContainsString('ยกเลิกแล้ว', $this->say('ยกเลิก'));
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));

        // ใบที่เพิ่งกดยืนยันและกำลังสร้างออเดอร์อยู่ ห้ามล้างบทสนทนาทิ้ง
        $this->conversation('order_review', ['order' => $legacy['order'] + ['review_token' => null, 'review_claimed_at' => now()->toIso8601String()]]);
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->say('ยืนยัน'));
        $this->assertSame('order_review', FreshMarketConversation::value('conversation_state'));
        $this->assertSame(0, FreshMarketOrder::count());
    }

    public function test_the_order_gets_the_option_shown_in_the_review(): void
    {
        $group = FreshMarketListingOptionGroup::create(['listing_id' => $this->listing->id, 'name' => 'เนื้อสัตว์', 'selection_type' => 'single', 'is_required' => true, 'sort_order' => 0]);
        $option = fn (string $name, float $delta) => FreshMarketListingOption::create([
            'group_id' => $group->id, 'listing_id' => $this->listing->id, 'name' => $name, 'price_delta' => $delta, 'is_available' => true, 'sort_order' => 1,
        ]);
        $chicken = $option('ไก่', 10);
        $bought = fn () => collect(FreshMarketOrder::latest('id')->firstOrFail()->items()->firstOrFail()->selected_options)->pluck('name')->all();

        // ร้านเพิ่มตัวเลือกที่ถูกกว่าหลังใบสรุป → ยังได้ตัวที่เห็นในใบ
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        $this->assertStringContainsString('ไก่', (string) $this->reply['text']);
        $option('เต้าหู้', 0);
        $this->say('ยืนยัน');
        $this->assertSame(['ไก่'], $bought());

        // ตัวเลือกในใบหมดก่อนยืนยัน → ไม่สั่งตัวอื่นให้เงียบ ๆ แสดงใบใหม่ก่อน
        $this->pick($this->listing);
        $this->review('1 นัดรับ');
        FreshMarketListingOption::where('name', 'เต้าหู้')->update(['is_available' => false]);
        $this->review('ยืนยัน');
        $this->assertStringContainsString('ตัวเลือกของสินค้านี้เปลี่ยน', (string) $this->reply['text']);
        $this->assertStringContainsString('ไก่', (string) $this->reply['text']);
        $this->assertSame(1, FreshMarketOrder::count());
        $this->say('ยืนยัน');
        $this->assertSame(['ไก่'], $bought());
        $this->assertSame(2, FreshMarketOrder::count());
        $this->assertSame($chicken->id, $chicken->fresh()->id);
    }

    public function test_a_new_pin_during_the_review_replaces_the_whole_drop_off(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        app(FreshMarketChannelManager::class)->processLocation(self::LINE_ID, 13.76, 100.51, ['address' => '99 ซอยเก่า']);
        [$oldConfirm] = $this->review('1');
        $this->assertStringContainsString('99 ซอยเก่า', (string) $this->reply['text']);

        $text = $this->sendPin(13.77, 100.52);
        $this->assertStringContainsString('13.77,100.52', $text);
        $this->assertStringNotContainsString('99 ซอยเก่า', $text, 'หมุดใหม่ห้ามคู่กับที่อยู่เดิม');
        $this->assertStringContainsString('ใช้ไม่ได้แล้ว', $this->press($oldConfirm));

        $this->say('ยืนยัน');
        $order = FreshMarketOrder::firstOrFail();
        $this->assertEqualsWithDelta(13.77, (float) $order->buyer_latitude, 0.00001);
        $this->assertStringNotContainsString('ซอยเก่า', (string) $order->delivery_address);

        // ใบนัดรับเอง ส่งตำแหน่งมา = ใบเดิมยังอยู่
        $this->pick($this->listing);
        [$confirm] = $this->review('1 นัดรับ');
        $this->assertStringContainsString('นัดรับเอง', $this->sendPin(13.77, 100.52));
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $this->press($confirm));
    }

    public function test_a_closed_shop_is_said_to_be_closed_before_any_review(): void
    {
        $this->conversation('idle');
        $this->pick($this->listing);
        $this->listing->seller->update(['is_open' => false]);

        $text = $this->say('1 ส่ง');
        $this->assertStringContainsString('ปิดอยู่', $text);
        $this->assertStringNotContainsString('นัดรับ', $text, 'ร้านปิด ห้ามแนะนำให้ไปรับเอง');
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));

        $this->pick($this->listing);
        $this->assertStringContainsString('ปิดอยู่', (string) $this->reply['text']);
        $this->assertSame('idle', FreshMarketConversation::value('conversation_state'));
    }

    public function test_the_review_shows_the_exact_amount_that_is_charged(): void
    {
        FreshMarketListing::whereKey($this->listing->id)->update(['price' => 49.5]);
        $this->conversation('idle');
        $this->pick($this->listing);
        [$confirm] = $this->review('1 นัดรับ');

        $this->assertStringContainsString('หักจาก Wallet ฿49.50', (string) $this->reply['text']);
        $this->assertStringContainsString('฿49.50', json_encode($this->reply['flex'], JSON_UNESCAPED_UNICODE));
        $this->press($confirm);
        $this->assertSame(450.5, $this->balance());
    }

    public function test_the_cancel_and_ai_chat_buttons_do_what_they_say(): void
    {
        $bot = new class extends FreshMarketChannelManager
        {
            public function wrongInput(FreshMarketConversation $conversation): array
            {
                return $this->buildQuickReplyItems($this->handleWrongInputType($conversation, 'image')['quick_replies']);
            }
        };
        foreach (['order_quantity', 'listing_review', 'rider_register'] as $state) {
            $buttons = $bot->wrongInput($this->conversation($state));
            $this->assertSame(['type' => 'message', 'label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'], end($buttons)['action'], $state);
            $this->say('ยกเลิก');
            $this->assertSame('idle', FreshMarketConversation::value('conversation_state'), $state);
        }

        // กด "คุยกับ AI" ระหว่างติดตามออเดอร์ = ออกจากหน้าติดตามจริง และ "กลับเมนู" = ออกจากโหมด AI จริง
        $conversation = $this->conversation('order_tracking', ['order' => ['order_id' => 1]]);
        $this->press('action=menu&choice=chat_ai');
        $this->assertSame('idle', $conversation->fresh()->conversation_state);
        $this->assertTrue($conversation->fresh()->context['ai_chat']['active']);
        $this->press('action=menu&choice=back_to_menu');
        $this->assertSame([], $conversation->fresh()->getFlowContext('ai_chat'));
    }
}
