<?php

namespace Tests\Feature\Shop;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\ShopOrderCase;
use App\Models\StoreRating;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\AdminWorkQueueService;
use App\Services\Shop\ShopOrderCaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsDeclineWorld;
use Tests\TestCase;

/**
 * ⚖️ แอดมินพิจารณาเหตุผลที่ร้านปฏิเสธออเดอร์ (2026-12-23) — ต้องใช้ MySQL
 *
 * - เหตุผลสมควร / ตักเตือน / ลดดาว / ยกเลิกผล ทั้งหน้าเว็บและแอปแอดมิน
 * - ลดดาว = นับเป็นรีวิว N ดาว 1 รายการ → ค่าเฉลี่ย + จำนวนตรงกันทุกคอลัมน์ · ยกเลิกผล = กลับมาเท่าเดิมพอดี
 * - กดซ้ำไม่ลดซ้ำ · ผู้ใช้ทั่วไป/ร้านเข้าไม่ได้
 */
#[Group('shop')]
class ShopOrderCaseAdminTest extends TestCase
{
    use BuildsDeclineWorld;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->declineWorld();
        $this->admin = $this->admin();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function shopKinds(): array
    {
        return ['ร้าน e-commerce' => ['shop'], 'ตลาดไทยพร้อม' => ['fresh']];
    }

    /**
     * ร้าน + รีวิวตามดาวที่กำหนด
     *
     * @param  array<int, int>  $stars
     */
    private function ratedShop(string $kind, array $stars): VendorStore|FreshMarketSeller
    {
        if ($kind === 'shop') {
            [, $store] = $this->onlineShop();
            foreach ($stars as $star) {
                StoreRating::rateStore($store, User::factory()->create(), ['rating' => $star, 'service_rating' => 4]);
            }

            return $store->fresh();
        }

        $shop = $this->freshShop();
        foreach ($stars as $star) {
            FreshMarketOrder::create([
                'buyer_id' => User::factory()->create()->id, 'seller_id' => $shop->id, 'quantity' => 1, 'unit_price' => 100, 'total_amount' => 100,
                'platform_fee' => 0, 'seller_earning' => 100, 'delivery_type' => 'pickup', 'delivery_fee' => 0, 'payment_method' => 'wallet',
                'payment_status' => 'paid', 'order_status' => 'completed', 'buyer_rating' => $star,
            ]);
        }
        $shop->updateRating();

        return $shop->fresh();
    }

    /**
     * @return array{0: float, 1: int}
     */
    private function rating(VendorStore|FreshMarketSeller $shop): array
    {
        $shop = $shop->fresh();
        if ($shop instanceof VendorStore) {
            $this->assertSame((int) $shop->rating_count, (int) $shop->store_rating_count, 'สองคอลัมน์ต้องเท่ากัน');
            $stats = StoreRating::getStoreStats((int) $shop->id);
            $this->assertSame((int) $shop->rating_count, (int) $stats['total'], 'หน้าร้านกับคอลัมน์ต้องตรงกัน');
        }

        return [round((float) $shop->rating_average, 2), (int) $shop->rating_count];
    }

    #[DataProvider('shopKinds')]
    public function test_penalty_lowers_the_stars_once_and_void_restores_them_exactly(string $kind): void
    {
        $shop = $this->ratedShop($kind, [5, 5, 4]);
        $this->assertSame([4.67, 3], $this->rating($shop));
        $case = $this->makeCase($shop);
        Sanctum::actingAs($this->admin, ['admin']);
        $url = "/api/admin/approvals/shop-order-cases/{$case->id}";

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.rating.count', 3)
            ->assertJsonPath('data.rating.penalty_options.0', ['stars' => 1, 'average_after' => 3.75])
            ->assertJsonPath('data.actions', ['can_decide' => true, 'can_void' => false]);

        $body = ['decision' => 'penalize', 'penalty_stars' => 1, 'admin_note' => 'ของยังมีแต่ไม่ขาย'];
        $this->postJson("{$url}/decide", $body)->assertOk()->assertJsonPath('data.status', 'penalized')->assertJsonPath('data.already_decided', false);
        $this->assertSame([3.75, 4], $this->rating($shop));

        // กดซ้ำ = สำเร็จ แต่ไม่ลดซ้ำ/ไม่แจ้งร้านซ้ำ · เปลี่ยนผลทันทีไม่ได้
        $this->postJson("{$url}/decide", $body)->assertOk()->assertJsonPath('data.already_decided', true);
        $this->postJson("{$url}/decide", ['decision' => 'accept'])->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_DECIDED');
        $this->assertSame([3.75, 4], $this->rating($shop));
        $this->assertSame(1, $this->noticeCount($shop->user_id, 'shop_order_case'));
        $notice = $this->lastNotice($shop->user_id, 'shop_order_case');
        $this->assertSame('ดาวของร้านลดลง', $notice->title);
        $this->assertStringContainsString('อันดับร้าน', $notice->message);
        $this->assertStringContainsString('ของยังมีแต่ไม่ขาย', $notice->message);

        // รีวิวใหม่หลังถูกลดดาว → ดาวที่ลดยังนับอยู่
        if ($shop instanceof VendorStore) {
            StoreRating::updateStoreAverages($shop); // ตัวแปรเก่าในมือ
        } else {
            $shop->updateRating();
        }
        $this->assertSame([3.75, 4], $this->rating($shop));

        $this->postJson("{$url}/void", ['admin_note' => 'ตรวจใหม่แล้ว ร้านพูดจริง'])->assertOk()->assertJsonPath('data.status', 'voided');
        $this->assertSame([4.67, 3], $this->rating($shop));
        $this->postJson("{$url}/void")->assertOk()->assertJsonPath('data.already_decided', true);
        $this->assertStringContainsString('คืนให้ร้านแล้ว', $this->lastNotice($shop->user_id, 'shop_order_case')->message);

        $history = $this->getJson($url)->assertOk()->json('data.history');
        $this->assertSame(['voided', 'penalized'], array_column($history, 'status'));
        $this->assertSame([(int) $this->admin->id, null], [(int) $case->fresh()->admin_id, $case->fresh()->penalty_stars]);
    }

    /** บันทึกรีวิวก่อนแล้วค่อยขอล็อกร้าน = ลูกค้าสองคนให้ดาวพร้อมกันชนล็อก รีวิวหายหนึ่งใบ */
    public function test_a_store_review_locks_the_store_before_it_touches_the_reviews(): void
    {
        [, $store] = $this->onlineShop();
        $buyer = User::factory()->create();
        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            $sql[] = strtolower($query->sql);
        });

        StoreRating::rateStore($store, $buyer, ['rating' => 4]);

        $this->assertStringContainsString('from `vendor_stores`', $sql[0]);
        $this->assertStringContainsString('for update', $sql[0]);
        $this->assertSame([4.0, 1], $this->rating($store));
    }

    #[DataProvider('shopKinds')]
    public function test_shop_without_any_rating_can_be_penalized_and_goes_back_to_zero(string $kind): void
    {
        $shop = $this->ratedShop($kind, []);
        $case = $this->makeCase($shop);
        $service = app(ShopOrderCaseService::class);

        $service->decide((int) $case->id, $this->admin, 'penalize', 2, 'ไม่มีเหตุผล');
        $this->assertSame([2.0, 1], $this->rating($shop));

        $service->void((int) $case->id, $this->admin);
        $this->assertSame([0.0, 0], $this->rating($shop));
    }

    public function test_accept_and_warn_leave_the_stars_alone_and_tell_the_shop(): void
    {
        $shop = $this->ratedShop('shop', [5]);
        Sanctum::actingAs($this->admin, ['admin']);

        $accept = $this->makeCase($shop);
        $this->postJson("/api/admin/approvals/shop-order-cases/{$accept->id}/decide", ['decision' => 'accept'])->assertOk()->assertJsonPath('data.status', 'accepted_reason');
        $this->assertSame('เหตุผลของร้านสมควร', $this->lastNotice($shop->user_id, 'shop_order_case')->title);

        $warn = $this->makeCase($shop);
        $this->postJson("/api/admin/approvals/shop-order-cases/{$warn->id}/decide", ['decision' => 'warn'])->assertStatus(422);
        $this->postJson("/api/admin/approvals/shop-order-cases/{$warn->id}/decide", ['decision' => 'warn', 'admin_note' => 'รับออเดอร์ให้เร็วขึ้น'])->assertOk();
        $this->assertStringContainsString('รับออเดอร์ให้เร็วขึ้น', $this->lastNotice($shop->user_id, 'shop_order_case')->message);

        $this->assertSame([5.0, 1], $this->rating($shop));
    }

    public function test_bad_input_and_cases_still_waiting_for_the_shop_are_refused(): void
    {
        $shop = $this->ratedShop('fresh', [2, 2]);
        $case = $this->makeCase($shop);
        Sanctum::actingAs($this->admin, ['admin']);
        $url = "/api/admin/approvals/shop-order-cases/{$case->id}/decide";

        foreach ([[], ['decision' => 'ban'], ['decision' => 'penalize', 'admin_note' => 'x'], ['decision' => 'penalize', 'penalty_stars' => 5, 'admin_note' => 'x'], ['decision' => 'penalize', 'penalty_stars' => 1]] as $body) {
            $this->postJson($url, $body)->assertStatus(422);
        }
        // คะแนนร้าน 2.00 — เลือก 3 ดาวจะกลายเป็นเพิ่มคะแนนให้ร้าน
        $this->postJson($url, ['decision' => 'penalize', 'penalty_stars' => 3, 'admin_note' => 'x'])->assertStatus(422)->assertJsonPath('error_code', 'STARS_TOO_HIGH');
        $this->assertSame([2.0, 2], $this->rating($shop));
        $this->postJson("/api/admin/approvals/shop-order-cases/{$case->id}/void")->assertStatus(409)->assertJsonPath('error_code', 'NOT_DECIDED');

        $waiting = $this->makeCase($shop, ['status' => ShopOrderCase::STATUS_WAITING_REASON, 'kind' => ShopOrderCase::KIND_NOT_ACCEPTED, 'reason_code' => null, 'reason_given_at' => null, 'opened_at' => null]);
        $this->postJson("/api/admin/approvals/shop-order-cases/{$waiting->id}/decide", ['decision' => 'accept'])->assertStatus(409)->assertJsonPath('error_code', 'WAITING_REASON');
        $this->postJson('/api/admin/approvals/shop-order-cases/999999999/decide', ['decision' => 'accept'])->assertStatus(404);
    }

    public function test_web_pages_list_filter_decide_and_void(): void
    {
        $shop = $this->ratedShop('shop', [5, 5]);
        $fresh = $this->ratedShop('fresh', [4]);
        $this->actingAs($this->admin);
        $this->get(route('admin.shop-order-cases.index', ['status' => 'penalized']))->assertOk()->assertSee('tr-card', false);

        $open = $this->makeCase($shop, ['reason_code' => 'other', 'reason_text' => '<img src=x onerror=alert(1)> ไม่ว่าง']);
        $other = $this->makeCase($fresh, ['order_no' => 'FM-OTHER']);
        $list = $this->get(route('admin.shop-order-cases.index'))->assertOk()
            ->assertSee($open->order_no)->assertSee('FM-OTHER')->assertSee($shop->store_name)
            ->assertDontSee('<img src=x', false);
        $this->assertStringContainsString('ไม่ว่าง', (string) $list->getContent());
        $this->get(route('admin.shop-order-cases.index', ['shop_type' => 'order']))->assertOk()->assertSee($open->order_no)->assertDontSee('FM-OTHER');
        $this->get(route('admin.shop-order-cases.index', ['q' => 'FM-OTHER']))->assertOk()->assertDontSee('#'.$open->order_no);
        $this->get(route('admin.shop-order-cases.index', ['status' => ['x'], 'kind' => ['y'], 'q' => ['z']]))->assertOk();

        $show = route('admin.shop-order-cases.show', $open);
        $this->get($show)->assertOk()->assertSee('value="penalize"', false)->assertSee('คะแนนร้านจะเป็น 3.67')->assertDontSee('<img src=x', false);

        $this->from($show)->post(route('admin.shop-order-cases.decide', $open), ['decision' => 'penalize', 'penalty_stars' => 1])
            ->assertRedirect($show)->assertSessionHasErrors('admin_note');
        $this->from($show)->post(route('admin.shop-order-cases.decide', $open), ['decision' => 'penalize', 'penalty_stars' => 1, 'admin_note' => 'ไม่สมควร'])
            ->assertRedirect($show)->assertSessionHas('success');
        $this->assertSame([3.67, 3], $this->rating($shop));
        $this->get($show)->assertOk()->assertSee('ยกเลิกผลพิจารณา')->assertSee('ไม่สมควร');

        $this->post(route('admin.shop-order-cases.void', $open))->assertRedirect($show)->assertSessionHas('success');
        $this->assertSame([5.0, 2], $this->rating($shop));
        // ยกเลิกผลแล้วพิจารณาใหม่ได้
        $this->get($show)->assertOk()->assertSee('บันทึกผล');
    }

    public function test_deleted_shop_can_be_warned_but_not_penalized(): void
    {
        $shop = $this->ratedShop('fresh', [5]);
        $soft = $this->makeCase($shop);
        $gone = $this->makeCase($shop, ['fresh_market_seller_id' => null]);
        $shop->delete();
        $this->actingAs($this->admin);

        $this->get(route('admin.shop-order-cases.index'))->assertOk();
        $this->get(route('admin.shop-order-cases.show', $gone))->assertOk()->assertSee('ร้านถูกลบไปแล้ว')->assertDontSee('value="penalize"', false);
        $this->post(route('admin.shop-order-cases.decide', $gone), ['decision' => 'penalize', 'penalty_stars' => 1, 'admin_note' => 'x'])->assertSessionHas('error');
        $this->assertSame(ShopOrderCase::STATUS_OPEN, $gone->fresh()->status);
        $this->post(route('admin.shop-order-cases.decide', $gone), ['decision' => 'warn', 'admin_note' => 'x'])->assertSessionHas('success');
        $this->get(route('admin.shop-order-cases.show', $soft))->assertOk();
    }

    public function test_order_pages_dashboard_menu_and_summary_point_to_the_queue(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $shop = $this->freshShop();
        $freshOrder = $this->freshOrder($shop);
        $case = $this->makeCase($store, ['source_id' => $order->id, 'order_no' => $order->order_number]);
        $freshCase = $this->makeCase($shop, ['source_id' => $freshOrder->id, 'order_no' => $freshOrder->order_number]);
        $this->makeCase($shop, ['status' => ShopOrderCase::STATUS_WAITING_REASON, 'reason_code' => null, 'opened_at' => null]);
        Cache::flush();

        $this->actingAs($this->admin);
        $this->get(route('admin.ecommerce.orders.show', $order))->assertOk()->assertSee(route('admin.shop-order-cases.show', $case), false);
        $this->get(route('admin.fresh-market.orders.show', $freshOrder))->assertOk()->assertSee(route('admin.shop-order-cases.show', $freshCase), false);
        $this->get(route('admin.fresh-market.sellers.show', $shop))->assertOk()->assertSee('ปฏิเสธออเดอร์');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('ร้านปฏิเสธออเดอร์')->assertSee(route('admin.shop-order-cases.index'), false);

        $this->assertSame(2, app(AdminWorkQueueService::class)->counts()['shop_order_cases'] ?? null, 'นับเฉพาะเรื่องที่รอแอดมิน');
        Sanctum::actingAs($this->admin, ['admin']);
        $this->getJson('/api/admin/approvals/summary')->assertOk()->assertJsonPath('data.queues.shop_order_cases.count', 2);
        $this->getJson('/api/admin/approvals/shop-order-cases')->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.data.0.status', 'open');
    }

    public function test_members_and_sellers_cannot_reach_the_admin_side(): void
    {
        [$seller, $store] = $this->onlineShop();
        $case = $this->makeCase($store);
        $member = $this->verified(User::factory()->create());

        foreach ([$member, $seller] as $user) {
            $this->actingAs($user);
            $this->assertContains($this->get(route('admin.shop-order-cases.index'))->status(), [302, 403]);
            $this->assertContains($this->get(route('admin.shop-order-cases.show', $case))->status(), [302, 403]);
            $this->assertContains($this->post(route('admin.shop-order-cases.decide', $case), ['decision' => 'accept'])->status(), [302, 403]);
            $this->app['auth']->forgetGuards();

            Sanctum::actingAs($user, ['admin']);
            $this->getJson('/api/admin/approvals/shop-order-cases')->assertStatus(403);
            $this->postJson("/api/admin/approvals/shop-order-cases/{$case->id}/decide", ['decision' => 'accept'])->assertStatus(403);
            $this->postJson("/api/admin/approvals/shop-order-cases/{$case->id}/void")->assertStatus(403);
            $this->app['auth']->forgetGuards();
        }

        $this->assertSame(ShopOrderCase::STATUS_OPEN, $case->fresh()->status);
        $this->assertNull($case->fresh()->admin_id);
    }
}
