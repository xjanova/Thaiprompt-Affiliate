<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use App\Services\FreshMarketChannelManager;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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

    private FreshMarketListing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        FreshMarketSetting::create([
            'brand_name' => 'ตลาดสดทดสอบ', 'ai_provider' => 'groq', 'ai_model' => 'x', 'platform_fee_percentage' => 0, 'fee_mode' => 'percentage',
            'escrow_enabled' => true, 'cod_enabled' => false, 'rider_enabled' => false, 'cashback_enabled' => false, 'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();
        Setting::set('pricing.fresh_market_gp_rate', '0', 'float', 'pricing');

        $owner = User::factory()->create();
        $shop = FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => 'ร้านลุง', 'phone' => '0812345678', 'address' => 'ตลาด', 'latitude' => 13.75, 'longitude' => 100.5,
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $this->listing = FreshMarketListing::create([
            'seller_id' => $shop->id, 'title' => 'ข้าวผัด', 'price' => 50, 'unit' => 'จาน', 'quantity_available' => 10,
            'latitude' => 13.75, 'longitude' => 100.5, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ])->fresh();

        $this->buyer = User::factory()->create();
        $this->buyer->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now(), 'line_user_id' => self::LINE_ID])->save();
        app(WalletService::class)->getOrCreateWallet($this->buyer)->forceFill(['balance' => 500, 'status' => 'active'])->save();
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
}
