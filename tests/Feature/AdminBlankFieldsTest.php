<?php

namespace Tests\Feature;

use App\Models\SeoMeta;
use App\Models\User;
use App\Support\BlankFields;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * เว้นว่างช่องที่คอลัมน์บังคับมีค่า → คงค่าเดิม ไม่ล้ม
 */
class AdminBlankFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_required_column_keeps_old_value_and_nullable_column_is_cleared(): void
    {
        $user = User::factory()->create(['name' => 'ชื่อเดิม', 'phone' => '0800000001']);

        $user->fill(['name' => null, 'phone' => null]);
        BlankFields::keepRequired($user);
        $user->save();

        $this->assertSame('ชื่อเดิม', $user->fresh()->name);
        $this->assertNull($user->fresh()->phone);
    }

    public function test_admin_form_survives_a_blank_required_column(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();
        $seo = SeoMeta::forceCreate(['page_type' => 'home', 'language' => 'th', 'meta_title' => 'หัวข้อ', 'og_type' => 'website']);

        $this->actingAs($admin)
            ->put(route('admin.seo.update', $seo), ['page_type' => 'home', 'language' => 'th', 'meta_title' => '', 'og_type' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([null, 'website'], [$seo->fresh()->meta_title, $seo->fresh()->og_type]);
    }

    public function test_requests_outside_admin_still_fail_loudly(): void
    {
        $user = User::factory()->create();
        $this->expectException(QueryException::class);
        $user->update(['name' => null]);
    }
}
