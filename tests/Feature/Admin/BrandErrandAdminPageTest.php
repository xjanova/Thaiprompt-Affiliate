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
