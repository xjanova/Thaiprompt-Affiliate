<?php

namespace Tests\Feature\Admin;

use App\Models\BrandErrand;
use App\Models\ShopBrand;
use App\Models\ShopBrandBranch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * หน้ารายการฝากซื้อร้านแบรนด์ในหลังบ้าน
 */
class BrandErrandAdminPageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ทุกสถานะเปิดดูได้ และมีปุ่มตามสถานะเท่านั้น
     */
    public function test_page_shows_every_status_with_only_its_own_actions(): void
    {
        $this->withoutVite();
        $brand = ShopBrand::forceCreate(['slug' => 'brand-test', 'name' => 'แบรนด์ทดสอบ']);
        $branch = ShopBrandBranch::forceCreate(['shop_brand_id' => $brand->id, 'source_ref' => 'node/1', 'label' => 'สาขากลาง', 'latitude' => 13.75, 'longitude' => 100.5]);
        $buyer = User::factory()->create();

        $errands = [];
        foreach (array_keys(BrandErrand::STATUS_TEXT) as $i => $status) {
            $errands[$status] = BrandErrand::forceCreate([
                'order_number' => 'BE-TEST-'.$i, 'quote_ref' => 'q-'.$i, 'buyer_id' => $buyer->id,
                'shop_brand_id' => $brand->id, 'shop_brand_branch_id' => $branch->id, 'status' => $status,
                'items' => [['name' => 'ไก่ทอด', 'qty' => 2]], 'delivery_address' => 'ที่อยู่ทดสอบ',
                'delivery_latitude' => 13.76, 'delivery_longitude' => 100.51, 'budget_amount' => 200,
                'trip_km' => 2, 'trip_fee' => 40, 'delivery_fee' => 40, 'paid_amount' => 240,
            ]);
        }

        $page = $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]))
            ->get(route('admin.brand-errands.index'))->assertOk()
            ->assertSee('แบรนด์ทดสอบ สาขากลาง')->assertSee('รอลูกค้ายืนยันราคา')->assertDontSee('รอคุณยืนยันราคา');

        foreach ($errands as $status => $errand) {
            $page->assertSee('#'.$errand->order_number);
            $status === BrandErrand::STATUS_REVIEW
                ? $page->assertSee(route('admin.brand-errands.resolve', $errand))
                : $page->assertDontSee(route('admin.brand-errands.resolve', $errand));
            in_array($status, BrandErrand::BEFORE_PICKUP_STATUSES, true)
                ? $page->assertSee(route('admin.brand-errands.cancel', $errand))
                : $page->assertDontSee(route('admin.brand-errands.cancel', $errand));
        }
    }

    /**
     * แอดมินเอาแบรนด์ออกและเปิดกลับได้ · คนที่ไม่ใช่แอดมินทำไม่ได้
     */
    public function test_admin_can_remove_and_restore_a_brand(): void
    {
        $this->withoutVite();
        $brand = ShopBrand::forceCreate(['slug' => 'brand-test', 'name' => 'แบรนด์ทดสอบ', 'is_active' => true]);
        $url = route('admin.brand-errands.brand', $brand);

        $this->actingAs(User::factory()->create())->post($url, ['is_active' => 0]);
        $this->assertTrue((bool) $brand->fresh()->is_active);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]));
        $this->post($url)->assertSessionHasErrors('is_active');
        $this->post($url, ['is_active' => 0])->assertSessionHas('success');
        $this->assertFalse((bool) $brand->fresh()->is_active);
        $this->get(route('admin.brand-errands.index'))->assertOk()->assertSee('เอาออกแล้ว')->assertSee($url);
        $this->post($url, ['is_active' => 1])->assertSessionHas('success');
        $this->assertTrue((bool) $brand->fresh()->is_active);
    }

    /**
     * แอดมินแก้เมนูหลักและราคาประมาณได้ · บรรทัดที่ผิดไม่ทับของเดิม
     */
    public function test_admin_can_edit_the_brand_menu(): void
    {
        $this->withoutVite();
        $brand = ShopBrand::forceCreate(['slug' => 'brand-test', 'name' => 'แบรนด์ทดสอบ', 'is_active' => true]);
        $url = route('admin.brand-errands.brand-menu', $brand);

        $this->actingAs(User::factory()->create())->post($url, ['menu' => 'ข้าวเปล่า']);
        $this->assertNull($brand->fresh()->menu_items);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]));
        $this->post($url, ['menu' => "ไก่ทอด 1 ชิ้น | 45\r\n\r\nข้าวเปล่า\r\nชุดใหญ่ | 1,299.50 บาท", 'official_url' => 'https://example.com/menu'])->assertSessionHas('success');
        $saved = [['name' => 'ไก่ทอด 1 ชิ้น', 'price' => 45], ['name' => 'ข้าวเปล่า', 'price' => null], ['name' => 'ชุดใหญ่', 'price' => 1299.5]];
        $this->assertEquals($saved, $brand->fresh()->menu_items);
        $this->get(route('admin.brand-errands.index'))->assertOk()->assertSee('ไก่ทอด 1 ชิ้น | 45')->assertSee('ชุดใหญ่ | 1299.5');

        foreach (['ไก่ทอด | ฟรี', 'ไก่ทอด | 0', '| 45', 'เบียร์ 1 กระป๋อง', str_repeat('ก', 121)] as $bad) {
            $this->post($url, ['menu' => $bad])->assertSessionHasErrors('menu');
        }
        $this->post($url, ['menu' => 'ข้าวเปล่า', 'official_url' => 'javascript:alert(1)'])->assertSessionHasErrors('official_url');
        $this->assertEquals($saved, $brand->fresh()->menu_items);

        $this->from(route('admin.brand-errands.index'))->followingRedirects()
            ->post($url, ['brand_id' => $brand->id, 'menu' => 'ไก่ทอด | ฟรี'])->assertOk()->assertSee('บรรทัดที่ 1: ราคาต้องเป็นตัวเลข 1 ถึง 10,000');

        $this->post($url, ['menu' => ''])->assertSessionHas('success');
        $this->assertSame([], $brand->fresh()->menu_items);
    }

    /**
     * หน้าหลังบ้านต้องไม่เรียก layout หรือชิ้นส่วนที่ถูกลบไปแล้ว
     */
    public function test_admin_views_only_reference_views_that_exist(): void
    {
        $missing = [];
        foreach (File::allFiles(resource_path('views/admin')) as $file) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
            preg_match_all('/@(?:include|extends)\(\s*[\'"]([\w.\-:\/]+)[\'"]\s*[,)]/', $source, $found);
            foreach ($found[1] as $name) {
                if (! View::exists($name)) {
                    $missing[] = $file->getRelativePathname().' → '.$name;
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
