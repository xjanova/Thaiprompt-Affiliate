<?php

namespace Tests\Feature;

use App\Models\MarketplaceAccount;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ฟอร์มเพิ่มข้อมูลหลังบ้านที่เคยล้มด้วย 500 เพราะค่าไม่ตรงกับตาราง
 */
class AdminCreateFormsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    public function test_admin_can_add_a_service_provider_once(): void
    {
        $member = User::factory()->create();
        $data = ['user_id' => $member->id, 'name' => 'ช่างเอก', 'phone' => '0800000001'];
        $this->actingAs($this->admin())->post(route('admin.service-providers.store'), $data)
            ->assertRedirect(route('admin.service-providers.index'));

        $provider = ServiceProvider::where('user_id', $member->id)->sole();
        $this->assertSame($member->id, (int) $provider->owner_id);

        // คนเดิมซ้ำอีกครั้ง ต้องเตือน ไม่สร้างแถวที่สอง
        $this->post(route('admin.service-providers.store'), $data)->assertSessionHasErrors('user_id');
        $this->assertSame(1, ServiceProvider::where('user_id', $member->id)->count());
    }

    public function test_marketplace_account_uses_states_the_table_accepts(): void
    {
        $platform = DB::table('marketplace_platforms')->value('id') ?? DB::table('marketplace_platforms')->insertGetId([
            'name' => 'Lazada', 'slug' => 'lazada', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $data = ['platform_id' => $platform, 'account_name' => 'ร้านทดสอบ', 'app_key' => 'k', 'app_secret' => 's'];
        $this->actingAs($this->admin())->post(route('admin.marketplace.accounts.store'), $data)->assertSessionHasNoErrors();
        $account = MarketplaceAccount::where('account_name', 'ร้านทดสอบ')->sole();
        $this->assertSame('inactive', $account->status);

        foreach (array_keys(MarketplaceAccount::STATES) as $state) {
            $this->put(route('admin.marketplace.accounts.update', $account), ['account_name' => 'ร้านทดสอบ', 'status' => $state])->assertSessionHasNoErrors();
            $this->assertSame($state, $account->fresh()->status);
            $this->get(route('admin.marketplace.accounts.edit', $account))->assertOk();
            $this->get(route('admin.marketplace.accounts.show', $account))->assertOk()->assertSee(MarketplaceAccount::STATES[$state][0]);
        }
    }

    public function test_tpix_wizard_first_step_opens_without_redis(): void
    {
        $admin = $this->admin();
        $config = app(\App\Services\TPIX\TpixDeploymentService::class)->createConfiguration($admin, 'เหรียญทดสอบ');

        $this->actingAs($admin)->get(route('admin.tpix.deployment.step1', $config->slug))->assertOk();
    }

    public function test_thai_and_duplicate_names_get_their_own_link(): void
    {
        $this->actingAs($this->admin());
        foreach ([1, 2] as $ignored) {
            $this->post(route('admin.ecommerce.categories.store'), ['name' => 'หมวดทดสอบ', 'is_active' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
            $this->post(route('admin.ecommerce.categories.store'), ['name' => 'Fresh Food', 'is_active' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        }

        $slugs = \App\Models\ProductCategory::whereIn('name', ['หมวดทดสอบ', 'Fresh Food'])->orderBy('id')->pluck('slug')->all();
        $this->assertSame(['product-category-1', 'fresh-food', 'product-category-2', 'fresh-food-2'], $slugs);
    }
}
