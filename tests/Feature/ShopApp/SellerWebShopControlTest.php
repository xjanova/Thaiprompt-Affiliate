<?php

namespace Tests\Feature\ShopApp;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\VoiceAlerts\OrderVoiceAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\RiderR2\HandoverTestCase;

/**
 * 🏪 ร้านคุมร้านและได้ยินเสียงออเดอร์จากหน้าเว็บ (2026-12-23) — ต้องใช้ MySQL
 *
 * พักร้าน/เวลาเปิด-ปิด/ค่าส่งว่าง (seller-4, seller-5, seller-12) · หลายร้านใช้ร้านล่าสุด (seller-17)
 * รูปและเวลาเปิดร้านอาหาร (seller-9) · เสียงเตือนบนเว็บ (sound-8)
 */
class SellerWebShopControlTest extends HandoverTestCase
{
    use RefreshDatabase;

    // =====================================================
    // ตั้งค่าร้านค้า
    // =====================================================

    public function test_settings_save_pause_message_and_weekly_hours(): void
    {
        [$seller, $store] = $this->shop();
        $this->withoutVite()->actingAs($seller)->get(route('seller.store.settings'))
            ->assertOk()->assertSee('name="accepting_orders"', false)->assertSee('name="opening_mode"', false)->assertDontSee('ปลายทาง (COD)');

        $this->save($store, [
            'accepting_orders' => '0', 'closed_message' => '  หยุดสงกรานต์  ', 'opening_mode' => 'custom',
            'opening_hours' => ['mon' => ['open' => '1', 'from' => '08:00', 'to' => '17:30'], 'tue' => ['open' => '0']],
        ])->assertSessionHasNoErrors();

        $store->refresh();
        $this->assertFalse($store->accepting_orders);
        $this->assertSame('หยุดสงกรานต์', $store->closed_message);
        $this->assertEquals(['open' => true, 'from' => '08:00', 'to' => '17:30'], $store->opening_hours['mon']);
        $this->assertFalse($store->opening_hours['sun']['open']);
        $this->assertSame('หยุดสงกรานต์', $store->orderBlockReason());
        $this->get(route('seller.store.settings'))->assertOk()->assertSee('17:30')->assertSee('พักร้านอยู่');

        // แดชบอร์ดบอกว่าหยุดรับออเดอร์ และกดเปิดได้ทันที
        $this->get(route('seller.dashboard'))->assertOk()->assertSee('หยุดรับออเดอร์ชั่วคราว')->assertSee('หยุดสงกรานต์');
        $this->post(route('seller.store.accepting-orders'), ['accepting_orders' => '1'])->assertRedirect();
        $this->assertTrue($store->refresh()->accepting_orders);
        $this->assertNotNull($store->opening_hours, 'กดเปิดจากแดชบอร์ดต้องไม่ล้างเวลาเปิดร้าน');
        $this->get(route('seller.dashboard'))->assertOk()->assertDontSee('หยุดรับออเดอร์ชั่วคราว');
        $this->post(route('seller.store.accepting-orders'), ['accepting_orders' => 'x'])->assertSessionHasErrors('accepting_orders');

        // กลับไปเปิดตลอด · ฟอร์มเก่าที่ไม่ส่งช่องพวกนี้ไม่ทำให้ค่าเปลี่ยน
        $this->save($store, [])->assertSessionHasNoErrors();
        $this->assertNotNull($store->refresh()->opening_hours);
        $this->save($store, ['opening_mode' => 'always'])->assertSessionHasNoErrors();
        $this->assertNull($store->refresh()->opening_hours);
    }

    public function test_settings_reject_wrong_hours_and_oversized_amounts_without_saving(): void
    {
        [$seller, $store] = $this->shop();
        $this->withoutVite()->actingAs($seller);

        $this->save($store, ['opening_mode' => 'custom', 'opening_hours' => ['mon' => ['open' => '0']]])->assertSessionHasErrors('opening_hours');
        $this->save($store, ['opening_mode' => 'custom', 'opening_hours' => ['mon' => ['open' => '1', 'from' => '25:99', 'to' => '17:00']]])->assertSessionHasErrors('opening_hours.mon.from');
        $this->get(route('seller.store.settings'))->assertOk()->assertSee('เวลาเปิด');
        $this->save($store, ['shipping_fee' => '99999999999'])->assertSessionHasErrors(['shipping_fee' => 'ค่าจัดส่งสูงเกินไป']);
        $this->save($store, ['minimum_order_amount' => '99999999999'])->assertSessionHasErrors('minimum_order_amount');
        $this->assertNull($store->refresh()->opening_hours);
    }

    public function test_blank_fee_and_minimum_become_zero_instead_of_a_server_error(): void
    {
        [$seller, $store] = $this->shop(['shipping_fee' => 40, 'minimum_order_amount' => 100]);

        $this->withoutVite()->actingAs($seller);
        $this->save($store, ['shipping_fee' => '', 'minimum_order_amount' => '', 'free_shipping_threshold' => ''])->assertSessionHasNoErrors()->assertRedirect(route('seller.store.settings'));

        $store->refresh();
        $this->assertSame(0.0, (float) $store->shipping_fee);
        $this->assertSame(0.0, (float) $store->minimum_order_amount);
        $this->assertNull($store->free_shipping_threshold);
    }

    public function test_seller_with_two_stores_always_works_on_the_newest_one(): void
    {
        [$seller, $old] = $this->shop(['store_name' => 'ร้านเก่า']);
        $new = VendorStore::create(['user_id' => $seller->id, 'store_name' => 'ร้านใหม่ล่าสุด', 'store_slug' => 'new-'.$seller->id, 'status' => 'active', 'is_active' => true, 'subscription_status' => 'active']);

        $this->withoutVite()->actingAs($seller);
        foreach (['seller.dashboard', 'seller.analytics.index', 'seller.packages'] as $name) {
            $this->get(route($name))->assertOk()->assertViewHas('store', fn ($store) => $store->id === $new->id);
        }
        $this->assertSame($new->id, $this->makeProduct($seller, 10)->resolveStore()->id);

        $this->post(route('seller.store.accepting-orders'), ['accepting_orders' => '0']);
        $this->assertFalse($new->refresh()->accepting_orders);
        $this->assertNotFalse($old->refresh()->accepting_orders);
    }

    // =====================================================
    // ร้านอาหาร
    // =====================================================

    public function test_food_shop_page_saves_photo_and_hours(): void
    {
        [$owner, $food] = $this->foodShop();
        $this->withoutVite()->actingAs($owner)->get(route('taladsod.seller.profile'))
            ->assertOk()->assertSee('name="shop_image"', false)->assertSee('multipart/form-data', false)
            ->assertSee('name="opening_mode"', false)->assertSee('เปิดรับออเดอร์อยู่');

        $this->saveFood($food, [
            'shop_image' => UploadedFile::fake()->image('shop.jpg', 300, 300),
            'opening_mode' => 'custom', 'opening_hours' => ['fri' => ['open' => '1', 'from' => '18:00', 'to' => '02:00']],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $food->refresh();
        $this->assertStringStartsWith('/storage/', (string) $food->shop_image);
        Storage::disk('public')->assertExists(substr($food->shop_image, strlen('/storage/')));
        $this->assertEquals(['open' => true, 'from' => '18:00', 'to' => '02:00'], $food->opening_hours['fri']);

        // นอกเวลา (วันพุธเที่ยง) → หน้าตั้งค่าบอกว่าปิดอยู่
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-23 12:00', 'Asia/Bangkok'));
        $this->get(route('taladsod.seller.profile'))->assertOk()->assertSee('ปิดอยู่ตอนนี้')->assertSee('ร้านปิดอยู่ตอนนี้');

        // ไฟล์ผิดชนิด / ไม่เลือกวัน = ไม่บันทึก รูปเดิมอยู่ครบ
        $image = $food->shop_image;
        $this->saveFood($food, ['shop_image' => UploadedFile::fake()->create('shop.pdf', 10, 'application/pdf')])->assertSessionHasErrors('shop_image');
        $this->saveFood($food, ['shop_name' => 'ชื่อที่ต้องไม่ถูกบันทึก', 'opening_mode' => 'custom'])->assertSessionHasErrors('opening_hours');
        $this->saveFood($food, [])->assertSessionHasNoErrors();
        $food->refresh();
        $this->assertSame([$image, 'ร้านข้าวทดสอบ', true], [$food->shop_image, $food->shop_name, $food->opening_hours['fri']['open']]);
        $this->saveFood($food, ['opening_mode' => 'always'])->assertSessionHasNoErrors();
        $this->assertNull($food->refresh()->opening_hours);
    }

    public function test_suspended_food_shop_cannot_change_the_photo(): void
    {
        [$owner, $food] = $this->foodShop();
        $food->forceFill(['is_suspended' => true])->save();

        $this->withoutVite()->actingAs($owner);
        $this->saveFood($food, ['shop_image' => UploadedFile::fake()->image('shop.jpg', 300, 300)])->assertSessionHas('error');
        $this->assertNull($food->refresh()->shop_image);
    }

    // =====================================================
    // เสียงเตือนบนเว็บ
    // =====================================================

    public function test_web_alert_lists_only_the_callers_unaccepted_paid_orders_while_open(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        [$other, , $otherSeller] = $this->makeDeferredShopOrder();
        $this->ready($seller);
        $this->ready($otherSeller);

        $this->getJson(route('taladsod.seller.order-alerts'))->assertStatus(401);

        $this->actingAs($seller)->getJson(route('taladsod.seller.order-alerts'))
            ->assertOk()
            ->assertJsonCount(1, 'data.alerts')
            ->assertJsonPath('data.alerts.0.key', 'shop:new_order:'.$order->id)
            ->assertJsonPath('data.alerts.0.order_number', $order->order_number)
            ->assertJsonMissing(['order_number' => $other->order_number]);

        // ยังไม่จ่ายเงิน = ไม่ดัง
        $order->forceFill(['payment_status' => 'pending'])->save();
        $this->assertSame([], $this->alerts($seller));
        $order->forceFill(['payment_status' => 'paid'])->save();

        // พักร้าน = เงียบ
        VendorStore::where('user_id', $seller->id)->update(['accepting_orders' => false]);
        $this->assertSame([], $this->alerts($seller));
        VendorStore::where('user_id', $seller->id)->update(['accepting_orders' => true]);
        $this->assertSame(['shop:new_order:'.$order->id], $this->alerts($seller));

        // รับออเดอร์แล้ว = หยุด
        $order->items()->update(['status' => 'processing']);
        $order->forceFill(['status' => 'processing'])->save();
        $this->assertSame([], $this->alerts($seller));

        // ลูกค้าธรรมดาไม่มีร้าน = รายการว่าง ไม่ error
        $this->assertSame([], $this->alerts($this->makeUser('ลูกค้า')));
    }

    public function test_web_alert_follows_the_rider_near_and_arrived_steps(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $this->ready($seller);
        $order->items()->update(['status' => 'processing']);
        $job = $this->makeHandoverJob($order, $this->makeRider(), 'accepted', ['picked_up_at' => null]);
        Order::whereKey($order->id)->update(['status' => 'processing']);
        $voice = app(OrderVoiceAlertService::class);

        $this->assertSame([], $this->alerts($seller), 'ไรเดอร์ยังอยู่ไกล');
        $voice->riderMoved($job, 13.7291 + 0.004, 100.5210); // ~445 ม.
        $this->assertSame(['shop:rider_near:'.$job->id], $this->alerts($seller));
        $voice->riderMoved($job, 13.7291, 100.5210);
        $this->assertSame(['shop:rider_arrived:'.$job->id], $this->alerts($seller));

        // รับของไปแล้ว = หยุด
        $job->forceFill(['status' => 'picked_up'])->save();
        $this->assertSame([], $this->alerts($seller));
    }

    public function test_web_alert_covers_food_orders_and_stays_silent_when_the_food_shop_is_closed(): void
    {
        [$owner, $food] = $this->foodShop();
        $order = FreshMarketOrder::forceCreate([
            'order_number' => 'FM-ALERT-'.$food->id, 'buyer_id' => $this->makeUser('ผู้ซื้อ')->id, 'seller_id' => $food->id, 'quantity' => 1, 'unit_price' => 50, 'total_amount' => 50,
            'order_status' => FreshMarketOrder::STATUS_PENDING, 'payment_status' => 'paid', 'payment_method' => 'wallet',
        ]);

        $this->assertSame(['food:new_order:'.$order->id], $this->alerts($owner));
        $food->forceFill(['is_open' => false])->save();
        $this->assertSame([], $this->alerts($owner));
    }

    public function test_alert_component_is_on_every_seller_page_with_real_sound_files(): void
    {
        [$order, , $seller] = $this->makeDeferredShopOrder();
        $this->ready($seller);
        [$owner] = $this->foodShop();

        $this->withoutVite()->actingAs($seller);
        foreach (['seller.dashboard', 'seller.orders.index', 'seller.wallet.index', 'seller.store.settings', 'seller.riders.index'] as $name) {
            $html = $this->get(route($name))->assertOk()->assertSee('เปิดเสียงแจ้งเตือน')->getContent();
            $this->assertSame(1, substr_count($html, 'data-seller-order-alert'), $name);
        }
        $this->actingAs($owner);
        foreach (['dashboard', 'orders', 'listings', 'earnings', 'profile', 'riders'] as $page) {
            $html = $this->get(route('taladsod.seller.'.$page))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-seller-order-alert'), $page);
        }
        foreach (['create-listing', 'edit-listing'] as $form) {
            $this->assertStringContainsString('<x-seller.order-alert />', file_get_contents(resource_path("views/taladsod/{$form}.blade.php")));
        }
        foreach (['new_order', 'rider_near', 'rider_arrived'] as $clip) {
            $this->assertFileEquals(base_path("thaiprompt/assets/sounds/np_seller_{$clip}.wav"), public_path("sounds/np_seller_{$clip}.wav"));
        }

        // หน้าสมาชิกทั่วไปไม่มีกล่องนี้
        $this->actingAs($this->makeUser('ลูกค้า'))->get(route('user.home'))->assertDontSee('data-seller-order-alert', false);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /** @return array{0: User, 1: VendorStore} */
    private function shop(array $overrides = []): array
    {
        $seller = $this->makeSeller(10.0);
        $store = VendorStore::currentFor($seller);
        $store->forceFill($overrides)->save();

        return [$this->ready($seller), $store->fresh()];
    }

    private function ready(User $seller): User
    {
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        VendorStore::where('user_id', $seller->id)->update(['subscription_status' => 'active']);

        return $seller->fresh();
    }

    private function save(VendorStore $store, array $fields)
    {
        return $this->from(route('seller.store.settings'))->put(route('seller.store.update'), $fields + ['store_name' => $store->store_name, 'business_type' => 'individual']);
    }

    private function saveFood(FreshMarketSeller $food, array $fields)
    {
        return $this->from(route('taladsod.seller.profile'))->put(route('taladsod.seller.profile.update'), $fields + [
            'shop_name' => 'ร้านข้าวทดสอบ', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ', 'latitude' => 13.75, 'longitude' => 100.5,
        ]);
    }

    /** @return array{0: User, 1: FreshMarketSeller} */
    private function foodShop(): array
    {
        $owner = User::factory()->create();
        $owner->forceFill(['kyc_status' => 'approved'])->save();
        Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $food = FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => 'ร้านข้าวทดสอบ', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ', 'latitude' => 13.75, 'longitude' => 100.5,
            'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'is_open' => true, 'subscription_type' => 'free',
        ]);

        return [$owner->fresh(), $food->fresh()];
    }

    /** @return array<int, string> */
    private function alerts(User $user): array
    {
        return array_column($this->actingAs($user)->getJson(route('taladsod.seller.order-alerts'))->assertOk()->json('data.alerts'), 'key');
    }
}
