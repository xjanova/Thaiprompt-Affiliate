<?php

namespace Tests\Feature\FreshMarket;

use App\Models\FreshMarketConversation;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\ShopOrderCase;
use App\Models\User;
use App\Services\FreshMarketChannelManager;
use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsDeclineWorld;
use Tests\TestCase;

/**
 * 💬 ร้านตลาดไทยพร้อมปฏิเสธออเดอร์ใน LINE ต้องบอกเหตุผลก่อน (2026-12-23) — ต้องใช้ MySQL
 *
 * ขั้นที่ 1 กด "ปฏิเสธ" = ถามเหตุผล (ยังไม่ยกเลิกอะไร) → ขั้นที่ 2 เลือก/พิมพ์เหตุผล = ปฏิเสธจริง
 * ทุกอย่างเป็นคำตอบ (reply) — ไม่เรียก LINE push
 */
class FreshMarketLineDeclineTest extends TestCase
{
    use BuildsDeclineWorld;
    use RefreshDatabase;

    private const LINE_ID = 'Ucccccccccccccccccccccccccccccccc';

    private FreshMarketSeller $shop;

    private User $buyer;

    private FreshMarketOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->declineWorld();

        $this->shop = $this->freshShop(['line_user_id' => self::LINE_ID]);
        $this->shop->user->forceFill(['line_user_id' => self::LINE_ID])->save();
        $this->buyer = $this->verified($this->makeBuyer(500));
        $this->order = $this->freshOrder($this->shop, $this->buyer);
        FreshMarketConversation::create([
            'line_user_id' => self::LINE_ID, 'user_id' => $this->shop->user_id, 'seller_id' => $this->shop->id,
            'conversation_state' => 'idle', 'context' => [], 'last_message_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function say(string $text): array
    {
        return app(FreshMarketChannelManager::class)->processMessage(self::LINE_ID, $text);
    }

    /**
     * @return array<string, mixed>
     */
    private function tapDecline(string $extra = ''): array
    {
        $bot = new class extends FreshMarketChannelManager
        {
            /** @var array<string, mixed> */
            public array $last = [];

            protected function sendReply(string $replyToken, array $result): void
            {
                $this->last = $result;
            }
        };
        $bot->handlePostback(self::LINE_ID, "action=seller_order&op=cancel&order_id={$this->order->id}{$extra}", ['reply_token' => 'r']);

        return $bot->last;
    }

    private function assertStillWaiting(string $why = ''): void
    {
        $order = $this->order->fresh();
        $this->assertSame([FreshMarketOrder::STATUS_PENDING, 'paid', 0], [$order->order_status, $order->payment_status, ShopOrderCase::count()], $why);
    }

    private function assertDeclined(string $code, string $display): void
    {
        $order = $this->order->fresh();
        $this->assertSame([FreshMarketOrder::STATUS_CANCELLED, 'refunded', $display], [$order->order_status, $order->payment_status, $order->cancel_reason]);
        $this->assertSame(500.0, $this->balanceOf($this->buyer));
        $case = $this->caseOf($this->order);
        $this->assertSame(['line', $code, ShopOrderCase::STATUS_OPEN], [$case->channel, $case->reason_code, $case->status]);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'message/push'));
    }

    public function test_first_tap_only_asks_and_the_buttons_fit_line_limits(): void
    {
        $reply = $this->tapDecline();

        $this->assertStillWaiting('กดครั้งแรกยังไม่ปฏิเสธ');
        $this->assertStringContainsString(ShopDeclineReasons::PAID_WARNING, $reply['text']);
        $this->assertCount(count(ShopDeclineReasons::codes()) + 1, $reply['quick_replies']);
        $this->assertLessThanOrEqual(13, count($reply['quick_replies']));
        foreach ($reply['quick_replies'] as $button) {
            $this->assertLessThanOrEqual(20, mb_strlen($button['label']), $button['label']);
        }
    }

    public function test_choosing_a_reason_declines_and_a_second_tap_changes_nothing(): void
    {
        $this->tapDecline();
        $reply = $this->tapDecline('&reason=out_of_stock');

        $this->assertStringContainsString('ปฏิเสธออเดอร์', $reply['text']);
        $this->assertDeclined('out_of_stock', 'สินค้าหมด');

        $again = $this->tapDecline('&reason=out_of_stock');
        $this->assertStringContainsString('ปฏิเสธไม่ได้แล้ว', $again['text']);
        $this->assertSame([1, 500.0], [ShopOrderCase::count(), $this->balanceOf($this->buyer)]);
    }

    public function test_typing_the_button_label_works_like_tapping_it(): void
    {
        // LINE บนคอมไม่มีปุ่มลัด — ทุกป้ายที่ส่งไปต้องพิมพ์ตอบได้
        $this->tapDecline();
        $this->say(ShopDeclineReasons::lineLabel('closing_soon'));
        $this->assertDeclined('closing_soon', 'ร้านปิดหรือใกล้ปิดแล้ว');
    }

    public function test_own_words_need_the_typing_step_and_labels_are_never_stored_as_a_reason(): void
    {
        $this->tapDecline();

        $reply = $this->say('แก๊สหมดกลางทาง');
        $this->assertStringContainsString('ยังไม่ได้ปฏิเสธออเดอร์', $reply['text']);
        $this->assertStillWaiting('ข้อความลอยๆ ไม่ใช่คำสั่งปฏิเสธ');

        $this->assertStringContainsString('พิมพ์เหตุผลที่ปฏิเสธ', $this->say('พิมพ์เหตุผลเอง')['text']);
        $this->assertStillWaiting('ป้ายปุ่มไม่ใช่เหตุผล');
        $this->assertStringContainsString('เพราะอะไรครับ', $this->say('📋 เลือกจากรายการ')['text']);
        $this->assertStillWaiting('ขอดูรายการอีกครั้ง');
        $this->say('พิมพ์เหตุผลเอง');
        $this->assertStringContainsString('อย่างน้อย 5 ตัวอักษร', $this->say('งด')['text']);
        $this->assertStillWaiting('สั้นไป');

        $this->say('แก๊สหมดกลางทาง ทำต่อไม่ได้');
        $this->assertDeclined('other', 'แก๊สหมดกลางทาง ทำต่อไม่ได้');
    }

    public function test_backing_out_other_commands_and_late_answers_leave_the_order_waiting(): void
    {
        foreach (['ไม่ปฏิเสธ', 'ยกเลิก', 'ออเดอร์ร้าน'] as $answer) {
            $this->tapDecline('&reason=other');
            $this->say($answer);
            $this->assertStillWaiting($answer);
            $this->say('สินค้าหมด');
            $this->assertStillWaiting($answer.' แล้วพิมพ์ลอยๆ');
        }

        $this->tapDecline('&reason=other');
        $this->travel(16)->minutes();
        $this->say('สินค้าหมด');
        $this->assertStillWaiting('ตอบช้าเกิน 15 นาที');
    }

    public function test_another_shop_cannot_decline_through_line(): void
    {
        $this->shop->forceFill(['line_user_id' => null])->save();
        $other = $this->freshShop(['line_user_id' => 'Udddddddddddddddddddddddddddddddd']);
        FreshMarketConversation::query()->update(['seller_id' => $other->id, 'user_id' => $other->user_id]);

        $this->tapDecline('&reason=out_of_stock');
        $this->assertStillWaiting();
    }
}
