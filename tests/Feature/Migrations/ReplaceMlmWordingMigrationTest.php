<?php

namespace Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * migration 2026_12_18_220000: ข้อความเก่าในฐานที่มีคำว่า MLM ต้องถูกเปลี่ยน (seeder ไม่รันซ้ำบนเครื่องจริง)
 */
class ReplaceMlmWordingMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_display_text_is_reworded_and_codes_are_kept(): void
    {
        DB::table('permissions')->insert([
            'name' => 'test_view_mlm_wording',
            'display_name' => 'ดู MLM',
            'description' => 'เข้าถึง MLM Dashboard',
            'category' => 'mlm',
        ]);
        DB::table('seo_meta')->updateOrInsert(
            ['page_type' => 'test-mlm-wording', 'language' => 'th'],
            ['meta_title' => 'ระบบ Affiliate Marketing MLM - สร้างรายได้แบบพาสซีฟ', 'meta_keywords' => 'MLMAB12CD34, MLM dashboard']
        );

        $migration = require base_path('database/migrations/2026_12_18_220000_replace_mlm_wording_in_stored_display_text.php');
        $migration->up();
        $migration->up(); // รันซ้ำต้องไม่พัง/ไม่เปลี่ยนซ้ำ

        $permission = DB::table('permissions')->where('name', 'test_view_mlm_wording')->first();
        $this->assertSame('ดูสายงาน', $permission->display_name);
        $this->assertSame('เข้าถึงแดชบอร์ดสายงาน', $permission->description);
        $this->assertSame('mlm', $permission->category);

        $seo = DB::table('seo_meta')->where('page_type', 'test-mlm-wording')->first();
        $this->assertSame('ระบบ Affiliate Marketing และสายงาน - สร้างรายได้แบบพาสซีฟ', $seo->meta_title);
        $this->assertSame('MLMAB12CD34, Network dashboard', $seo->meta_keywords);
    }
}
