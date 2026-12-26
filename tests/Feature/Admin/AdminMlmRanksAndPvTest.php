<?php

namespace Tests\Feature\Admin;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmProductPv;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Rank;
use App\Models\RankPromotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * หลังบ้านแอดมิน MLM: อนุมัติเลื่อนยศ, ปิดสวิตช์ในฟอร์มแก้ไข, หน้ารายการ PV
 */
class AdminMlmRanksAndPvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Queue::fake();
        Cache::flush();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['email' => 'admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    protected function rank(int $level, string $name): Rank
    {
        return Rank::create([
            'name' => $name,
            'level' => $level,
            'color' => '#999999',
            'stars' => 1,
            'commission_rate' => 0,
            'bonus_multiplier' => 1,
            'min_points' => 0,
            'min_referrals' => 0,
            'min_sales' => 0,
            'is_active' => true,
        ]);
    }

    protected function plan(): MlmPlan
    {
        return MlmPlan::create([
            'name' => 'Test Plan',
            'name_th' => 'แผนทดสอบ',
            'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    /** สมาชิกที่เป็น MLM ด้วย — เดิมอนุมัติแล้ว SQL error เพราะเขียน mlm_members.rank_id ที่ไม่มีอยู่ */
    protected function memberWithRank(?Rank $rank): User
    {
        $user = User::factory()->create(['email' => 'm-'.Str::random(6).'@test.local']);
        $user->forceFill(['current_rank_id' => $rank?->id])->save();
        MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan()->id,
            'member_code' => 'RK'.Str::upper(Str::random(6)),
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now(),
        ]);

        return $user->fresh();
    }

    public function test_approving_promotion_of_mlm_member_sets_rank_and_cannot_be_repeated(): void
    {
        $bronze = $this->rank(1, 'Bronze');
        $silver = $this->rank(2, 'Silver');
        $user = $this->memberWithRank($bronze);
        $promotion = RankPromotion::create([
            'user_id' => $user->id, 'from_rank_id' => $bronze->id, 'to_rank_id' => $silver->id,
            'promotion_type' => 'manual', 'status' => 'pending',
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $promotion))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $promotion->fresh()->status);
        $this->assertSame($silver->id, (int) $user->fresh()->current_rank_id);

        // กดซ้ำ = ไม่มีผล และแจ้งเตือน
        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $promotion))
            ->assertSessionHas('error');

        // ปฏิเสธแถวที่อนุมัติแล้วไม่ได้
        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.reject', $promotion), ['reason' => 'x'])
            ->assertSessionHas('error');
        $this->assertSame('approved', $promotion->fresh()->status);
        $this->assertSame($silver->id, (int) $user->fresh()->current_rank_id);
    }

    public function test_stale_or_rejected_promotion_cannot_move_rank(): void
    {
        $bronze = $this->rank(1, 'Bronze');
        $silver = $this->rank(2, 'Silver');
        $gold = $this->rank(3, 'Gold');
        $user = $this->memberWithRank($gold);
        $admin = $this->admin();

        // คำขอเก่าจาก Bronze → Silver ขณะที่ตอนนี้เป็น Gold แล้ว: ห้ามดึงยศลง
        $stale = RankPromotion::create([
            'user_id' => $user->id, 'from_rank_id' => $bronze->id, 'to_rank_id' => $silver->id,
            'promotion_type' => 'manual', 'status' => 'pending',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $stale))
            ->assertSessionHas('error');
        $this->assertSame('pending', $stale->fresh()->status);
        $this->assertSame($gold->id, (int) $user->fresh()->current_rank_id);

        $rejected = RankPromotion::create([
            'user_id' => $user->id, 'from_rank_id' => $gold->id, 'to_rank_id' => $silver->id,
            'promotion_type' => 'manual', 'status' => 'rejected',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.ranks.promotions.approve', $rejected))
            ->assertSessionHas('error');
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame($gold->id, (int) $user->fresh()->current_rank_id);
    }

    public function test_promotions_page_counts_whole_table(): void
    {
        $bronze = $this->rank(1, 'Bronze');
        $silver = $this->rank(2, 'Silver');
        $user = $this->memberWithRank($bronze);
        for ($i = 0; $i < 23; $i++) {
            RankPromotion::create([
                'user_id' => $user->id, 'from_rank_id' => $bronze->id, 'to_rank_id' => $silver->id,
                'promotion_type' => 'manual', 'status' => 'rejected',
            ]);
        }

        $this->actingAs($this->admin())
            ->get(route('admin.ranks.promotions.index'))
            ->assertOk()
            ->assertViewHas('statusCounts', fn ($counts) => (int) ($counts['rejected'] ?? 0) === 23);
    }

    public function test_rank_can_be_switched_off_from_edit_form(): void
    {
        $rank = $this->rank(1, 'Bronze');

        $this->actingAs($this->admin())
            ->put(route('admin.ranks.update', $rank), [
                'name' => 'Bronze', 'level' => 1, 'color' => '#999999', 'stars' => 1,
                'commission_rate' => 0, 'bonus_multiplier' => 1,
                'min_points' => 0, 'min_referrals' => 0, 'min_sales' => 0,
                // ฟอร์มส่ง hidden 0 เมื่อไม่ติ๊ก
                'is_active' => '0',
            ])
            ->assertRedirect(route('admin.ranks.index'));

        $this->assertFalse((bool) $rank->fresh()->is_active);
    }

    public function test_product_pv_custom_rate_can_be_turned_on_and_list_survives_zero_price(): void
    {
        $seller = User::factory()->create(['email' => 's-'.Str::random(6).'@test.local']);
        $category = ProductCategory::create(['name' => 'หมวดทดสอบ', 'slug' => 'cat-'.Str::random(6), 'is_active' => true]);
        $product = Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id, 'name' => 'สินค้าแจก',
            'price' => 0, 'stock_quantity' => 10, 'is_active' => true, 'is_virtual' => false,
        ]);
        $pv = MlmProductPv::create([
            'product_id' => $product->id, 'mlm_plan_id' => $this->plan()->id, 'pv_value' => 5,
            'use_global_rate' => true, 'show_pv_on_product_page' => true, 'show_commission_preview' => true,
        ]);
        $admin = $this->admin();

        // ราคา 0 เดิมหารด้วยศูนย์ทั้งหน้า
        $this->actingAs($admin)->get(route('admin.mlm.product-pv.index'))->assertOk()->assertSee('สินค้าแจก');
        // ตัวกรอง "ทั้งหมด" (plan_id ว่าง) ต้องไม่ทำให้รายการหาย
        $this->actingAs($admin)->get(route('admin.mlm.product-pv.index', ['plan_id' => '', 'search' => '']))
            ->assertOk()->assertSee('สินค้าแจก');

        $this->actingAs($admin)
            ->put(route('admin.mlm.product-pv.update', $pv), [
                'pv_value' => 5,
                'use_global_rate' => '0',
                'custom_commission_per_pv' => 2,
                'show_pv_on_product_page' => '0',
                'show_commission_preview' => '0',
            ])
            ->assertRedirect(route('admin.mlm.product-pv.index'));

        $pv->refresh();
        $this->assertFalse($pv->use_global_rate);
        $this->assertFalse($pv->show_pv_on_product_page);
        $this->assertFalse($pv->show_commission_preview);
        $this->assertSame('2.00', (string) $pv->custom_commission_per_pv);
    }
}
