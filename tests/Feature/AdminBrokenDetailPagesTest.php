<?php

namespace Tests\Feature;

use App\Models\DeveloperProfile;
use App\Models\SeoMeta;
use App\Models\TPIXToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้ารายละเอียดหลังบ้านที่เคยตอบ 500 ทันทีที่มีข้อมูลจริงแถวแรก
 */
class AdminBrokenDetailPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_pages_open_when_a_row_exists(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin);

        $developer = DeveloperProfile::forceCreate(['user_id' => $admin->id, 'display_name' => 'ผู้พัฒนาทดสอบ', 'email' => 'dev@example.test']);
        $this->get(route('admin.developers.show', $developer))->assertOk()->assertSee('ผู้พัฒนาทดสอบ');

        $seo = SeoMeta::forceCreate(['page_type' => 'home', 'language' => 'th', 'meta_title' => 'หัวข้อทดสอบ']);
        $this->get(route('admin.seo.edit', $seo))->assertOk()->assertSee('หัวข้อทดสอบ');

        $token = TPIXToken::forceCreate(['creator_id' => $admin->id, 'name' => 'Demo', 'symbol' => 'DMO', 'total_supply' => '1000', 'is_featured' => true]);
        $this->get(route('admin.tokens.show', $token))->assertOk();
        $this->get(route('admin.tokens.edit', $token))->assertOk();
        $this->put(route('admin.tokens.update', $token), ['name' => 'Demo 2', 'symbol' => 'DMO', 'status' => 'paused', 'is_featured' => 0])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.tokens.show', $token->id));
        $token->refresh();
        $this->assertSame(['Demo 2', 'paused', false], [$token->name, $token->status, (bool) $token->is_featured]);
    }
}
