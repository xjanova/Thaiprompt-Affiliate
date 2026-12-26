<?php

namespace Tests\Feature;

use App\Exports\UnifiedReportExport;
use App\Models\LineOaSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้า LINE OA ต้องไม่พิมพ์รหัสลับลง HTML และไฟล์ส่งออกต้องไม่ถูกตีความเป็นสูตร
 */
class AdminSecretsAndExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    public function test_line_oa_secret_is_hidden_and_kept_when_left_blank(): void
    {
        $base = ['messaging_channel_id' => '1234567890', 'is_active' => 1];
        $this->actingAs($this->admin());
        LineOaSetting::query()->delete();
        LineOaSetting::create($base + ['channel_secret' => 'FAKE-SECRET-1', 'channel_access_token' => 'FAKE-TOKEN-1']);

        $this->get(route('admin.line-oa.index'))->assertOk()->assertDontSee('FAKE-SECRET-1')->assertDontSee('FAKE-TOKEN-1');

        $this->put(route('admin.line-oa.update'), $base + ['channel_secret' => '', 'channel_access_token' => 'FAKE-TOKEN-2'])->assertSessionHasNoErrors();
        $row = LineOaSetting::first();
        $this->assertSame('FAKE-SECRET-1', $row->channel_secret);
        $this->assertSame('FAKE-TOKEN-2', $row->channel_access_token);

        $this->put(route('admin.line-oa.update'), $base + ['clear_channel_secret' => 1])->assertSessionHasNoErrors();
        $this->assertEmpty(LineOaSetting::first()->channel_secret);
    }

    public function test_export_cells_cannot_start_a_formula(): void
    {
        $this->assertSame("'=HYPERLINK(1)", UnifiedReportExport::safeCell('=HYPERLINK(1)'));
        $this->assertSame("'@cmd", UnifiedReportExport::safeCell('@cmd'));
        foreach (['-', '-12.50', '+66812345678', 'สมชาย', 5, null] as $safe) {
            $this->assertSame($safe, UnifiedReportExport::safeCell($safe));
        }
    }
}
