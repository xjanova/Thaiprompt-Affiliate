<?php

namespace Tests\Feature\FreshMarket;

use App\Exceptions\FreshMarketException;
use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\FreshMarketCartService;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesShopWallet;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🪪 กติกายืนยันตัวตนของตลาดไทยพร้อม (เปิด ekyc.enforce ไว้ตลอด) — ต้องใช้ MySQL (RefreshDatabase)
 *
 * เจ้าของสั่ง 2026-12-23: "ผู้ซื้อและตลาดไทยพร้อม ไม่ต้อง eKYC ยกเว้นการถอน" (เลิกด่านเดิมของ 2026-10-13)
 * 1. ผู้ซื้อที่ยังไม่ยืนยันตัวตนสั่งได้ทุกช่องทาง: เว็บ / ตะกร้าเว็บ / API / LINE / ร้าน e-commerce
 * 2. ร้านตลาดไทยพร้อมสมัครแล้วขายได้เลย (เปิดอนุมัติอัตโนมัติ) · ปิดอนุมัติอัตโนมัติ = รอแอดมินเหมือนเดิม
 * 3. ร้านที่ถูกระงับ: รับ/จัดการออเดอร์ + แก้สินค้าไม่ได้ · ผู้ซื้อยืนยันรับของ/ระบบปิดเอง = ไม่โอนเงินให้ร้าน (รอแอดมิน)
 */
class FreshMarketEkycLaunchGateTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;
    use UsesShopWallet;

    protected FreshMarketService $service;

    /** ผู้ซื้อที่ยังไม่ยืนยันตัวตน */
    protected User $buyer;

    /** ผู้ซื้อที่ยืนยันตัวตนแล้ว */
    protected User $verifiedBuyer;

    protected User $sellerUser;

    protected FreshMarketSeller $seller;

    protected FreshMarketListing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();
        FreshMarketSetting::clearCache();

        config([
            'ekyc.enforce' => true,
            'ekyc.min_build' => 44,
            'profile_photo.required' => false,
            'turnstile.enabled' => false,
        ]);

        FreshMarketSetting::create([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => true,
            'rider_enabled' => false,
            'cashback_enabled' => false,
            'mlm_commission_enabled' => false,
        ]);
        FreshMarketSetting::clearCache();

        Setting::set('pricing.fresh_market_gp_rate', '10', 'float', 'pricing');
        Setting::set('pricing.gp_free', '0', 'boolean', 'pricing');
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        Setting::set('fresh_market.auto_complete_hours', '24', 'integer', 'fresh_market');

        $this->buyer = User::factory()->create(['name' => 'ผู้ซื้อยังไม่ยืนยัน']);
        $this->verifiedBuyer = $this->kycApproved(User::factory()->create(['name' => 'ผู้ซื้อยืนยันแล้ว']));
        $this->sellerUser = $this->kycApproved(User::factory()->create(['name' => 'เจ้าของร้าน']));

        foreach ([$this->buyer, $this->verifiedBuyer] as $user) {
            Wallet::create(['user_id' => $user->id, 'balance' => 1000, 'currency' => 'THB', 'status' => 'active']);
        }
        Wallet::create(['user_id' => $this->sellerUser->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        $this->seller = FreshMarketSeller::create([
            'user_id' => $this->sellerUser->id,
            'shop_name' => 'ร้านผักยืนยันแล้ว',
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ]);

        $this->listing = $this->makeListing($this->seller, 'ผักบุ้งจีน');

        $this->service = new FreshMarketService;
    }

    // =====================================================
    // 1. ผู้ซื้อ: ไม่ต้องยืนยันตัวตนทุกช่องทาง (เจ้าของสั่ง 2026-12-23)
    // =====================================================

    public function test_web_fresh_market_order_needs_no_buyer_ekyc(): void
    {
        $this->actingAs($this->buyer)
            ->from(route('taladsod.listing', $this->listing->slug))
            ->post(route('taladsod.order.store'), [
                'listing_id' => $this->listing->id,
                'quantity' => 1,
                'delivery_type' => 'pickup',
                'payment_method' => 'wallet',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $order = FreshMarketOrder::where('buyer_id', $this->buyer->id)->sole();
        $this->assertSame(1000.0 - (float) $order->grand_total, $this->balanceOf($this->buyer), 'หักเงินจากกระเป๋าตามยอดจริง');
    }

    public function test_web_cart_checkout_needs_no_buyer_ekyc(): void
    {
        app(FreshMarketCartService::class)->addItem($this->buyer, $this->listing->id, 1);

        // หน้าชำระเงินไม่มีแถบเตือนให้ยืนยันตัวตนแล้ว
        $this->actingAs($this->buyer)
            ->get(route('taladsod.checkout', $this->seller->id))
            ->assertOk()
            ->assertDontSee('ยืนยันตัวตนก่อนสั่งซื้อ');

        $this->actingAs($this->buyer)
            ->postJson(route('taladsod.checkout.store'), [
                'seller_id' => $this->seller->id,
                'delivery_type' => 'pickup',
                'payment_method' => 'wallet',
            ])
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $this->assertSame(1, FreshMarketOrder::where('buyer_id', $this->buyer->id)->count());
    }

    public function test_api_orders_need_no_ekyc_on_any_app_build(): void
    {
        Sanctum::actingAs($this->buyer);
        $body = [
            'listing_id' => $this->listing->id,
            'quantity' => 1,
            'delivery_type' => 'pickup',
            'payment_method' => 'wallet',
        ];

        // เว็บ/สคริปต์ (ไม่ส่ง header) · แอปรุ่นเก่า · แอปรุ่นใหม่ → สั่งได้เหมือนกัน
        foreach ([[], ['X-App-Build' => '43'], ['X-App-Build' => '60']] as $headers) {
            $this->postJson('/api/v1/fresh-market/orders', $body, $headers)
                ->assertCreated()
                ->assertJsonPath('success', true);
        }
        $this->assertSame(3, FreshMarketOrder::where('buyer_id', $this->buyer->id)->count());

        // ร้าน e-commerce: ไม่ติดด่านยืนยันตัวตน (ตะกร้าว่างจึงไปเจอข้อความอื่น)
        $this->assertNotSame('KYC_REQUIRED', $this->postJson('/api/v1/cart/checkout', ['payment_method' => 'wallet'])->json('code'));
    }

    public function test_shop_checkout_creates_the_order_for_a_buyer_without_ekyc(): void
    {
        [$shopSeller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($shopSeller, $store, ['price' => 100, 'stock_quantity' => 5]);
        $address = $this->makeAddress($this->buyer);

        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->postJson('/api/v1/cart/checkout', [
            'shipping_address_id' => $address->id,
            'delivery_method' => 'parcel',
            'payment_method' => 'wallet',
        ])
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $this->assertSame(1, \App\Models\Order::where('user_id', $this->buyer->id)->count());
    }

    public function test_line_order_path_works_for_a_buyer_without_ekyc(): void
    {
        $lineUserId = 'U'.str_repeat('a', 32);
        $this->buyer->forceFill(['line_user_id' => $lineUserId])->save();

        $conversation = FreshMarketConversation::getOrCreate($lineUserId);
        $conversation->update(['user_id' => $this->buyer->id]);
        $manager = new FreshMarketChannelManager;

        // เลือกสินค้า → เข้าขั้นใส่จำนวนเลย ไม่ถูกส่งไปยืนยันตัวตน
        $reply = $this->invoke($manager, 'handleOrderSelectPostback', [$lineUserId, ['listing_id' => $this->listing->id], $conversation]);
        $this->assertStringNotContainsString('ยืนยันตัวตน', $reply['text']);
        $this->assertSame(FreshMarketConversation::STATE_ORDER_QUANTITY, $conversation->fresh()->conversation_state);

        $this->putInOrderReview($conversation);
        $reply = $this->invoke($manager, 'createOrderFromContext', [$conversation->fresh()]);
        $this->assertStringContainsString('สั่งซื้อสำเร็จ', $reply['text']);
        $this->assertSame(1, FreshMarketOrder::where('buyer_id', $this->buyer->id)->count());
    }

    public function test_pos_cashier_checkout_is_not_gated_by_buyer_ekyc(): void
    {
        [$posSeller, $store] = $this->makeSellerWithStore();
        $this->assertFalse($posSeller->isKycVerified());

        $product = $this->makeProduct($posSeller, $store, ['price' => 100, 'stock_quantity' => 5]);
        $device = PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true, 'is_online' => true,
        ]);
        $session = PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $posSeller->id, 'status' => 'open',
            'opened_at' => now()->subHour(), 'opening_cash' => 500,
        ]);

        $this->actingAs($posSeller)->postJson(route('pos.checkout'), [
            'device_id' => $device->id,
            'session_id' => $session->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 100]],
            'payment_method' => 'cash',
            'amount_paid' => 100,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, PosTransaction::where('pos_device_id', $device->id)->count());
    }

    // =====================================================
    // 2. ร้านตลาดไทยพร้อม: สมัครแล้วขายได้เลย ไม่ต้องยืนยันตัวตน
    // =====================================================

    public function test_seller_without_ekyc_sells_right_after_registering_on_web(): void
    {
        $owner = User::factory()->create(['name' => 'แม่ค้าใหม่']);

        $this->actingAs($owner)->post(route('taladsod.register-seller.store'), [
            'shop_name' => 'ร้านแม่ค้าใหม่',
            'phone' => '0898765432',
            'address' => 'ตลาดนัด',
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'agree_terms' => '1',
        ])->assertRedirect(route('taladsod.seller.dashboard'));

        $shop = FreshMarketSeller::where('user_id', $owner->id)->firstOrFail();
        $this->assertFalse($owner->fresh()->isKycVerified());
        $this->assertTrue((bool) $shop->is_verified);
        $this->assertTrue($shop->isVisibleToBuyers());
        $this->assertNull($shop->sellingStatusMessage());
        $this->assertStringNotContainsString('ยืนยันตัวตน', (string) session('success'));
        $this->actingAs($owner)->get(route('taladsod.seller.dashboard'))
            ->assertOk()->assertDontSee('ลูกค้ายังไม่เห็นร้านของคุณ')->assertDontSee('ยืนยันบนเว็บ');

        // ลงสินค้าแล้วผู้ซื้อที่ไม่ได้ยืนยันตัวตนก็สั่งได้
        $listing = $this->service->createListing($shop, [
            'title' => 'มะม่วงน้ำดอกไม้', 'price' => 80, 'unit' => 'กก.', 'quantity_available' => 5,
        ]);
        $this->assertNotNull(FreshMarketListing::visibleToBuyers()->find($listing->id));

        // (2026-12-23) ร้านใหม่เริ่มแบบปิด → เห็นร้านแล้วแต่ยังสั่งไม่ได้จนกว่าเจ้าของกดเปิดเอง
        try {
            $this->service->createOrder($this->buyer, $listing->fresh(), ['quantity' => 1, 'delivery_type' => 'pickup', 'payment_method' => 'wallet']);
            $this->fail('ร้านใหม่ที่เจ้าของยังไม่กดเปิดต้องรับออเดอร์ไม่ได้');
        } catch (FreshMarketException $e) {
            $this->assertSame('SHOP_CLOSED', $e->errorCode());
        }
        app(\App\Services\FreshMarketShopPresenceService::class)->open($shop, []);

        $order = $this->service->createOrder($this->buyer, $listing->fresh(), ['quantity' => 1, 'delivery_type' => 'pickup', 'payment_method' => 'wallet']);
        $this->assertSame((int) $shop->id, (int) $order->seller_id);
    }

    public function test_api_seller_registration_opens_the_shop_unless_admin_approval_is_on(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/fresh-market/seller/register', [
            'shop_name' => 'ร้านจากแอป',
            'phone' => '0811111111',
            'address' => 'ตลาด',
            'latitude' => 13.75,
            'longitude' => 100.50,
            'agree_terms' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_verified', true)
            ->assertJsonPath('data.is_visible_to_buyers', true)
            // คีย์เดิมยังอยู่ให้แอปรุ่นที่ปล่อยไปแล้วอ่าน (false เสมอ)
            ->assertJsonPath('data.kyc_required', false)
            ->assertJsonPath('data.status_message', null);

        // ปิดอนุมัติอัตโนมัติ → รอแอดมินยืนยันร้าน และยืนยันตัวตนผ่านก็ไม่ข้ามแอดมิน
        Setting::set('fresh_market.auto_approve_sellers', '0', 'boolean', 'fresh_market');
        Cache::flush();
        $other = User::factory()->create();
        $pending = $this->service->registerSeller($other, ['shop_name' => 'ร้านรอแอดมิน']);
        $this->assertFalse((bool) $pending->is_verified);
        $this->assertStringContainsString('รอแอดมินยืนยัน', (string) $pending->sellingStatusMessage());
        $this->kycApproved($other);
        $this->assertFalse((bool) $pending->fresh()->is_verified);
    }

    public function test_migration_opens_only_shops_that_waited_for_ekyc(): void
    {
        $waiting = $this->unverifiedShop('ร้านรอยืนยันตัวตน', User::factory()->create());
        $rejected = $this->unverifiedShop('ร้านเอกสารไม่ผ่าน', User::factory()->create()->forceFill(['kyc_status' => 'rejected']));
        // เจ้าของยืนยันตัวตนแล้วแต่ร้านยังไม่เปิด = ค้างด้วยเหตุอื่น (แอดมินดูแล) → ไม่แตะ
        $heldByAdmin = $this->unverifiedShop('ร้านแอดมินพักไว้', $this->kycApproved(User::factory()->create()));

        $openedByOwner = $this->unverifiedShop('ร้านที่เจ้าของเคยกดเปิด', User::factory()->create());
        $openedByOwner->update(['is_open' => true, 'opened_at' => now()->subHour()]);

        Setting::set('fresh_market.auto_approve_sellers', '0', 'boolean', 'fresh_market');
        Cache::flush();
        $this->runEkycShopMigration();
        $this->assertFalse((bool) $waiting->fresh()->is_verified, 'ปิดอนุมัติอัตโนมัติ = รอแอดมิน ไม่เปิดให้เอง');

        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        Cache::flush();
        $this->runEkycShopMigration();
        $this->runEkycShopMigration();

        $this->assertTrue($waiting->fresh()->isVisibleToBuyers());
        $this->assertTrue((bool) $rejected->fresh()->is_verified);

        // เจ้าของยังไม่เคยกดเปิดร้าน → ลูกค้าสั่งไม่ได้จนกว่าจะกดเอง · เคยกดเปิดเองแล้ว → เปิดตามที่ตั้งไว้
        $this->assertFalse($waiting->fresh()->acceptsOrders());
        $this->assertTrue($openedByOwner->fresh()->acceptsOrders());

        // แจ้งในแอปร้านละครั้งเดียว (รันซ้ำไม่แจ้งซ้ำ) และบอกตรงกับสถานะร้าน
        foreach ([[$waiting, 'กด "เปิดร้าน"'], [$openedByOwner, 'สั่งซื้อได้แล้ว']] as [$shop, $text]) {
            $notices = \App\Models\Notification::where('user_id', $shop->user_id)->where('title', 'ร้านของคุณเริ่มขายได้แล้ว')->get();
            $this->assertCount(1, $notices);
            $this->assertStringContainsString($text, $notices->first()->message);
        }
        $this->assertFalse((bool) $heldByAdmin->fresh()->is_verified);
    }

    // =====================================================
    // 3. ร้านถูกระงับ
    // =====================================================

    public function test_suspended_seller_cannot_act_and_settlement_is_held_for_admin(): void
    {
        // ออเดอร์ A: ส่งมอบแล้ว (ก่อนถูกระงับ) · ออเดอร์ B: ยังรอร้านรับ
        $delivered = $this->placeOrder();
        $this->service->applyAction($delivered, 'accept', 'seller', $this->sellerUser);
        $this->service->applyAction($delivered->fresh(), 'ready', 'seller', $this->sellerUser);
        $this->service->applyAction($delivered->fresh(), 'handover', 'seller', $this->sellerUser);
        $pending = $this->placeOrder();

        // แอดมินระงับร้าน → ไม่ยกเลิกออเดอร์ค้างอัตโนมัติ แต่บอกแอดมินว่ามีค้างกี่รายการ
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.fresh-market.sellers.suspend', $this->seller), ['reason' => 'ตรวจสอบการโกง'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '2 รายการ'));
        $this->assertTrue((bool) $this->seller->fresh()->is_suspended);
        $this->assertSame(FreshMarketOrder::STATUS_PENDING, $pending->fresh()->order_status);

        // ร้านกดรับ/ยกเลิกออเดอร์ไม่ได้ ทุกช่องทาง
        foreach (['accept', 'cancel'] as $action) {
            try {
                $this->service->applyAction($pending->fresh(), $action, 'seller', $this->sellerUser, ['reason' => 'ไม่สะดวก']);
                $this->fail("ร้านถูกระงับต้อง {$action} ไม่ได้");
            } catch (FreshMarketException $e) {
                $this->assertSame('SELLER_SUSPENDED', $e->errorCode());
            }
        }

        Sanctum::actingAs($this->sellerUser);
        $this->postJson("/api/v1/fresh-market/seller/orders/{$pending->id}/action", ['action' => 'accept'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'SELLER_SUSPENDED');
        $this->putJson("/api/v1/fresh-market/listings/{$this->listing->id}", ['price' => 1])
            ->assertStatus(403)
            ->assertJsonPath('code', 'SELLER_SUSPENDED');
        $this->assertSame(50.0, (float) $this->listing->fresh()->price);

        $this->actingAs($this->sellerUser)
            ->put(route('taladsod.seller.orders.status', $pending), ['action' => 'accept'])
            ->assertSessionHas('error', FreshMarketSeller::SUSPENDED_ACTION_MESSAGE);
        $this->assertSame(FreshMarketOrder::STATUS_PENDING, $pending->fresh()->order_status);

        // ผู้ซื้อสั่งใหม่ไม่ได้
        try {
            $this->placeOrder();
            $this->fail('ผู้ซื้อต้องสั่งร้านที่ถูกระงับไม่ได้');
        } catch (FreshMarketException $e) {
            $this->assertSame('LISTING_UNAVAILABLE', $e->errorCode());
        }

        // ผู้ซื้อยืนยันรับของ → ไม่ปิดออเดอร์/ไม่โอนเงินให้ร้าน (เงินยังพัก) แต่บันทึกว่าได้รับของแล้ว
        try {
            $this->service->completeOrder($delivered->fresh(), 'buyer', $this->verifiedBuyer);
            $this->fail('ร้านถูกระงับต้องไม่ปล่อยเงิน');
        } catch (FreshMarketException $e) {
            $this->assertSame('SETTLEMENT_ON_HOLD', $e->errorCode());
        }

        $held = $delivered->fresh();
        $this->assertSame(FreshMarketOrder::STATUS_DELIVERED, $held->order_status);
        $this->assertSame('held', $held->escrow_status);
        $this->assertNotNull($held->buyer_confirmed_at);
        $this->assertSame('settlement_held', collect($held->status_history)->last()['action'] ?? null);
        $this->assertSame(0.0, $this->marketBalance($this->sellerUser));
        $this->assertSame(0, WalletTransaction::where('reference_type', FreshMarketService::REF_PAYOUT)->count());

        // ตัวกวาดปิดออเดอร์อัตโนมัติข้ามร้านที่ถูกระงับ (ไม่จ่าย และไม่ลองซ้ำทุกรอบ)
        FreshMarketOrder::whereKey($held->id)->update(['delivered_at' => now()->subDays(3)]);
        $this->assertSame(0, $this->service->autoCompleteDeliveredOrders());
        $this->assertSame(FreshMarketOrder::STATUS_DELIVERED, $held->fresh()->order_status);
        $this->assertSame(0.0, $this->marketBalance($this->sellerUser));

        // แอดมินตัดสิน: ปิดออเดอร์ = จ่ายร้าน (ครั้งเดียว)
        $completed = $this->service->completeOrder($held->fresh(), 'admin', $admin);
        $this->assertSame(FreshMarketOrder::STATUS_COMPLETED, $completed->order_status);
        $this->assertSame('released', $completed->escrow_status);
        // รับเองที่ร้าน = ราคาร้าน ไม่มี GP (2026-12-19) → ร้านได้ 50 เต็ม
        $this->assertSame(50.0, $this->marketBalance($this->sellerUser));

        // แอดมินตัดสินอีกออเดอร์: ยกเลิก = คืนเงินผู้ซื้อ
        $cancelled = $this->service->cancelOrder($pending->fresh(), 'ร้านถูกระงับ', 'admin', $admin);
        $this->assertSame(FreshMarketOrder::STATUS_CANCELLED, $cancelled->order_status);
        $this->assertSame(50.0, (float) $cancelled->refunded_amount);
    }

    public function test_active_seller_settlement_is_unchanged(): void
    {
        $order = $this->placeOrder();
        $this->service->applyAction($order, 'accept', 'seller', $this->sellerUser);
        $this->service->applyAction($order->fresh(), 'ready', 'seller', $this->sellerUser);
        $this->service->applyAction($order->fresh(), 'handover', 'seller', $this->sellerUser);

        $completed = $this->service->completeOrder($order->fresh(), 'buyer', $this->verifiedBuyer);

        $this->assertSame(FreshMarketOrder::STATUS_COMPLETED, $completed->order_status);
        // รับเองที่ร้าน = ราคาร้าน ไม่มี GP (2026-12-19) → ร้านได้ 50 เต็ม
        $this->assertSame(50.0, $this->marketBalance($this->sellerUser));
    }

    // =====================================================
    // Helpers
    // =====================================================

    protected function unverifiedShop(string $name, User $owner): FreshMarketSeller
    {
        $owner->save();

        return FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => $name, 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'is_active' => true, 'is_suspended' => false, 'is_verified' => false, 'subscription_type' => 'free',
        ]);
    }

    protected function runEkycShopMigration(): void
    {
        (require database_path('migrations/2026_12_23_191000_open_fresh_market_shops_waiting_for_ekyc.php'))->up();
    }

    protected function kycApproved(User $user): User
    {
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        return $user->fresh();
    }

    protected function makeListing(FreshMarketSeller $seller, string $title): FreshMarketListing
    {
        return FreshMarketListing::create([
            'seller_id' => $seller->id,
            'title' => $title,
            'price' => 50,
            'unit' => 'กำ',
            'quantity_available' => 10,
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'status' => 'active',
            'is_available' => true,
            'created_via' => 'web',
        ]);
    }

    protected function placeOrder(): FreshMarketOrder
    {
        return $this->service->createOrder($this->verifiedBuyer, $this->listing->fresh(), [
            'quantity' => 1,
            'delivery_type' => 'pickup',
            'payment_method' => 'wallet',
        ]);
    }

    protected function balanceOf(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->value('balance'), 2);
    }

    /**
     * ตั้งบทสนทนา LINE ให้อยู่ขั้นยืนยันคำสั่งซื้อ (ข้ามขั้นจำนวน/ที่อยู่)
     */
    protected function putInOrderReview(FreshMarketConversation $conversation): void
    {
        // อ่านค่าล่าสุดก่อน (handler รีเซ็ตบทสนทนาผ่านอีก instance — ค่าเดิมเหมือนกันจะไม่ถูกบันทึกซ้ำ)
        $conversation->refresh()->forceFill([
            'conversation_state' => FreshMarketConversation::STATE_ORDER_REVIEW,
            'state_updated_at' => now(),
            'context' => ['order' => ['listing_id' => $this->listing->id, 'quantity' => 1, 'delivery_type' => 'pickup', 'total_amount' => (float) $this->listing->price, 'review_token' => 'review-1']],
        ])->save();
    }

    /**
     * เรียกเมธอด protected ของ handler LINE (เทสต์ระดับ handler — ไม่ผ่าน webhook)
     */
    protected function invoke(object $target, string $method, array $args): mixed
    {
        $ref = new \ReflectionMethod($target, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($target, $args);
    }
}
