<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ระบบขายซอฟต์แวร์ถูกตัดออกทั้งหมด (เจ้าของสั่ง 2026-12-23)
 *
 * รวมใบเสนอราคา ไลเซนส์/ดาวน์โหลด แผนผ่อนชำระ และทะเบียนนักพัฒนา ซึ่งใช้กับระบบนี้เท่านั้น
 */
class SoftwareSalesRemovedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function removedUrls(): array
    {
        return [
            'หน้าขายซอฟต์แวร์' => ['/software-products'],
            'ใบเสนอราคาของฉัน' => ['/my-quotations'],
            'แผนผ่อนของฉัน' => ['/my-installments'],
            'สมัครนักพัฒนา' => ['/developer/register'],
            'หลังบ้าน สินค้าซอฟต์แวร์' => ['/admin/software-products'],
            'หลังบ้าน หมวดหมู่ซอฟต์แวร์' => ['/admin/software-categories'],
            'หลังบ้าน ใบเสนอราคา' => ['/admin/software-quotations'],
            'หลังบ้าน แผนผ่อน' => ['/admin/installment-plans'],
            'หลังบ้าน นักพัฒนา' => ['/admin/developers'],
        ];
    }

    #[DataProvider('removedUrls')]
    public function test_removed_pages_return_not_found(string $url): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        $this->actingAs($admin)->get($url)->assertNotFound();
    }

    public function test_admin_menu_has_no_software_sales_entries(): void
    {
        $menus = json_encode(config('menus'), JSON_UNESCAPED_UNICODE);

        foreach (['ขายซอฟต์แวร์', 'ใบเสนอราคา', 'แผนผ่อนชำระ', 'อนุมัตินักพัฒนา'] as $label) {
            $this->assertStringNotContainsString($label, $menus);
        }
    }

    /**
     * หน้านี้เป็นเอกสารรับประกันของแพลตฟอร์มเอง ไม่ใช่ของระบบขายซอฟต์แวร์ จึงต้องยังเปิดได้
     */
    public function test_platform_warranty_page_and_wiki_still_open(): void
    {
        $this->assertTrue(Route::has('software-warranty'));
        $this->get('/software-warranty')->assertOk();
        config(['classroom.user_manual_enabled' => true]);
        $this->get('/wiki')->assertOk()->assertDontSee('Software Sales');
    }
}
