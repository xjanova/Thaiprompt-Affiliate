<?php

namespace Tests\Feature\OrderChat;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderChat\OrderChatSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsRiderSocialFixtures;
use Tests\TestCase;

/**
 * 💬📞 แชทออเดอร์ฝั่งหน้าเว็บ — ปุ่มบนหน้าออเดอร์ · JSON ผ่าน session · ลิงก์จากแจ้งเตือน · หน้าเครื่องโทรของแอป
 */
#[Group('order-chat')]
class OrderChatWebTest extends TestCase
{
    use BuildsRiderSocialFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Cache::flush();
        config(['order_chat.media.driver' => 'local']);
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        app(OrderChatSettings::class)->forget();
    }

    /**
     * @return array{order: FreshMarketOrder, buyer: User, store: User, rider: User, job: \App\Models\RiderJob}
     */
    private function activeFreshOrder(): array
    {
        $buyer = User::factory()->create();
        $order = $this->makeFreshMarketOrder($buyer);
        $order->forceFill(['order_status' => 'delivering'])->save();
        $riderModel = $this->makeRider();
        $job = $this->makeJobFor($order, $riderModel, $buyer, 'picked_up');

        return [
            'order' => $order->fresh(),
            'buyer' => $buyer,
            'store' => User::findOrFail(FreshMarketSeller::findOrFail($order->seller_id)->user_id),
            'rider' => User::findOrFail($riderModel->user_id),
            'job' => $job,
        ];
    }

    public function test_widget_renders_only_for_participants(): void
    {
        ['order' => $order, 'buyer' => $buyer] = $this->activeFreshOrder();
        $outsider = User::factory()->create();

        $html = view('order-chat._widget', ['chatType' => 'fresh-market', 'chatOrderId' => $order->id]);

        $this->actingAs($buyer);
        $rendered = $html->render();
        $this->assertStringContainsString('orderChatWidget(', $rendered);
        // @js() หนี / เป็น \\\/ — ตัด backslash ออกก่อนเทียบ
        $this->assertStringContainsString('order-chat/fresh-market/'.$order->id, str_replace('\\', '', $rendered));

        $this->actingAs($outsider);
        $this->assertStringNotContainsString('orderChatWidget(', view('order-chat._widget', ['chatType' => 'fresh-market', 'chatOrderId' => $order->id])->render());

        // ปิดระบบแชท = ไม่แสดงปุ่ม
        $this->actingAs($buyer);
        app(OrderChatSettings::class)->save(['enabled' => false]);
        $this->assertStringNotContainsString('orderChatWidget(', view('order-chat._widget', ['chatType' => 'fresh-market', 'chatOrderId' => $order->id])->render());
    }

    public function test_web_session_endpoints_and_notification_link(): void
    {
        ['order' => $order, 'buyer' => $buyer, 'store' => $store, 'rider' => $rider, 'job' => $job] = $this->activeFreshOrder();

        // ยังไม่ล็อกอิน = ไปหน้าล็อกอิน / 401
        $this->get('/order-chat/fresh-market/'.$order->id.'/open')->assertRedirect();
        $this->getJson('/order-chat/fresh-market/'.$order->id)->assertUnauthorized();

        // ส่งข้อความผ่านเว็บ (session) แล้วอีกฝั่งอ่านผ่านแอป (Sanctum) ได้ห้องเดียวกัน
        $this->actingAs($buyer)
            ->postJson('/order-chat/fresh-market/'.$order->id.'/messages', ['type' => 'text', 'body' => 'ฝากไว้หน้าบ้านนะคะ'])
            ->assertStatus(201);

        \Laravel\Sanctum\Sanctum::actingAs($rider);
        $this->getJson('/api/v1/order-chat/fresh-market/'.$order->id)
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'ฝากไว้หน้าบ้านนะคะ');

        // ลิงก์จากแจ้งเตือนพาไปหน้าของบทบาทตัวเอง + เปิดแชท
        $this->actingAs($buyer)->get('/order-chat/fresh-market/'.$order->id.'/open')
            ->assertRedirect('/taladsod/orders/'.$order->id.'?chat=1');
        $this->actingAs($store)->get('/order-chat/fresh-market/'.$order->id.'/open')
            ->assertRedirect('/taladsod/seller/orders/'.$order->id.'?chat=1');
        $this->actingAs($rider)->get('/order-chat/fresh-market/'.$order->id.'/open')
            ->assertRedirect('/user/rider/jobs/'.$job->id.'?chat=1');

        // คนนอก = กลับหน้าแรก ไม่บอกว่ามีออเดอร์
        $this->actingAs(User::factory()->create())->get('/order-chat/fresh-market/'.$order->id.'/open')->assertRedirect('/');

    }

    public function test_rider_job_detail_points_the_app_to_the_order_chat_room(): void
    {
        ['order' => $order, 'rider' => $rider, 'job' => $job] = $this->activeFreshOrder();

        \Laravel\Sanctum\Sanctum::actingAs($rider);
        $this->getJson('/api/v1/rider/jobs/'.$job->id)
            ->assertOk()
            ->assertJsonPath('data.job.order_chat.type', 'fresh-market')
            ->assertJsonPath('data.job.order_chat.order_id', $order->id);

        $this->assertSame(['type' => 'fresh-market', 'order_id' => (int) $order->id], $job->fresh()->orderChatRef());
    }

    public function test_call_engine_page_is_public_and_reports_capabilities(): void
    {
        $this->get('/order-chat/call-engine')
            ->assertOk()
            ->assertSee('window.__ocCmd', false)
            ->assertSee('OrderChatPeer', false)
            ->assertDontSee('csrf-token', false);
    }
}
