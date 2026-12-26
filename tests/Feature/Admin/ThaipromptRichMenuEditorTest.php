<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🎨 (2026-12-19) หน้าแก้เมนู LINE หลัก มีปุ่มใช้ค่าเริ่มต้น (ค่าที่บันทึกไว้อาจเป็นชุดเก่า)
 */
class ThaipromptRichMenuEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_editor_offers_reset_to_default(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['email' => 'rm-admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        $this->actingAs($admin->fresh())
            ->get(route('admin.line-bot.rich-menu.thaiprompt'))
            ->assertOk()
            ->assertSee('ใช้ข้อความและสีค่าเริ่มต้น')
            ->assertSee('resetToDefault()', false);
    }
}
