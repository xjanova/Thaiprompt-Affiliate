<?php

namespace Tests\Feature\Shop;

use App\Models\AccountingActivityLog;
use App\Models\StoreVatRequest;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Kyc\KycDocumentStorage;
use App\Support\Tax\ThaiTaxId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🧾 ร้านเปิด VAT เองไม่ได้: ส่งคำขอ → แอดมินเทียบทะเบียน → ล็อก (เจ้าของสั่ง 2026-12-25)
 */
class StoreVatRequestTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const TAX_ID = '0105561234560';

    private User $seller;

    private VendorStore $store;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Queue::fake();
        Cache::flush();
        Storage::fake('public');
        Storage::fake(KycDocumentStorage::DISK);
        $this->withoutVite();

        [$this->seller, $this->store] = $this->approvedSeller();
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    /** @return array{0: User, 1: VendorStore} */
    private function approvedSeller(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return [$seller->fresh(), $store];
    }

    private function submit(User $seller, string $taxId = self::TAX_ID)
    {
        return $this->actingAs($seller)->post(route('seller.store.vat-request'), [
            'vat_tax_id' => $taxId,
            'vat_registered_name' => 'บริษัท ทดสอบ จำกัด',
            'vat_document' => UploadedFile::fake()->image('pp20.jpg', 600, 800),
        ]);
    }

    public function test_tax_id_checksum(): void
    {
        $this->assertTrue(ThaiTaxId::isValid('0-1055-61234-56-0'));
        $this->assertFalse(ThaiTaxId::isValid('0105561234567'));
        $this->assertFalse(ThaiTaxId::isValid('0000000000000'));
        $this->assertFalse(ThaiTaxId::isValid('123'));
    }

    public function test_seller_cannot_switch_vat_on_by_posting_the_flag(): void
    {
        $this->actingAs($this->seller)->put(route('seller.store.update'), [
            'store_name' => $this->store->store_name, 'business_type' => 'individual', 'vat_registered' => '1', 'tax_id' => self::TAX_ID,
        ])->assertSessionHasErrors('vat_registered');

        $this->assertFalse((bool) $this->store->fresh()->vat_registered);
    }

    public function test_request_is_reviewed_then_locked(): void
    {
        $this->submit($this->seller, '0105561234567')->assertSessionHasErrors('vat_tax_id');
        $this->submit($this->seller)->assertSessionHasNoErrors();
        $request = StoreVatRequest::firstOrFail();
        Storage::disk(KycDocumentStorage::DISK)->assertExists($request->document_path);
        $this->assertFalse((bool) $this->store->fresh()->vat_registered, 'ระหว่างรอยังเป็นร้านไม่จด VAT');

        // ส่งซ้ำระหว่างรอไม่ได้
        $this->submit($this->seller)->assertSessionHasErrors('vat_tax_id');
        $this->actingAs($this->seller)->get(route('seller.store.settings'))->assertOk()->assertSee('รอแอดมินตรวจ');

        // ร้านเปิดหน้าตรวจ/เอกสารไม่ได้ · แอดมินไม่มีสิทธิ์อนุมัติไม่ได้
        $this->actingAs($this->seller)->post(route('admin.store-vat-requests.approve', $request), ['registry_checked' => 1]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.store-vat-requests.approve', $request), ['registry_checked' => 1])->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);

        $this->actingAs($this->admin)->get(route('admin.store-vat-requests.index'))->assertOk()->assertSee(self::TAX_ID);
        $this->actingAs($this->admin)->get(route('admin.store-vat-requests.document', $request))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('คำขอ VAT ร้าน');
        $this->actingAs($this->admin)->post(route('admin.store-vat-requests.approve', $request))->assertSessionHasErrors('registry_checked');
        $this->actingAs($this->admin)->post(route('admin.store-vat-requests.approve', $request), ['registry_checked' => 1])->assertSessionHas('success');

        $store = $this->store->fresh();
        $this->assertTrue((bool) $store->vat_registered);
        $this->assertSame(self::TAX_ID, $store->tax_id);
        $this->assertSame(1, AccountingActivityLog::where('loggable_id', $store->id)->where('action', 'store.vat_registered_changed')->where('user_id', $this->admin->id)->count());

        // ล็อก: แก้เลขหรือปิดเองไม่ได้ แต่แก้ช่องอื่นได้
        $base = ['store_name' => 'ร้านชื่อใหม่', 'business_type' => 'individual'];
        $this->actingAs($this->seller)->put(route('seller.store.update'), $base + ['tax_id' => '0105555555554'])->assertSessionHasErrors('tax_id');
        $this->actingAs($this->seller)->put(route('seller.store.update'), $base + ['vat_registered' => '0'])->assertSessionHasErrors('vat_registered');
        $this->actingAs($this->seller)->put(route('seller.store.update'), $base)->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertTrue((bool) $store->vat_registered);
        $this->assertSame(self::TAX_ID, $store->tax_id);
        $this->assertSame('ร้านชื่อใหม่', $store->store_name);
        $this->actingAs($this->seller)->get(route('seller.store.settings'))->assertOk()->assertDontSee('name="vat_tax_id"', false);
    }

    public function test_same_tax_id_of_another_owner_is_refused_and_rejected_request_can_be_resent(): void
    {
        $this->submit($this->seller)->assertSessionHasNoErrors();
        $request = StoreVatRequest::firstOrFail();

        // ระหว่างรอ เลขนี้ถูกเปิด VAT ให้ร้านของคนอื่น (เก็บแบบมีขีด)
        [$other, $otherStore] = $this->approvedSeller();
        $otherStore->forceFill(['vat_registered' => true, 'tax_id' => '0-1055-61234-56-0'])->save();
        $this->actingAs($this->admin)->post(route('admin.store-vat-requests.approve', $request), ['registry_checked' => 1])->assertSessionHas('error');
        $this->assertFalse((bool) $this->store->fresh()->vat_registered);

        $this->actingAs($this->admin)->post(route('admin.store-vat-requests.reject', $request), ['reason' => 'เลขซ้ำกับร้านอื่น'])->assertSessionHas('success');
        $this->actingAs($this->seller)->get(route('seller.store.settings'))->assertOk()->assertSee('เลขซ้ำกับร้านอื่น');
        $this->submit($this->seller)->assertSessionHasErrors('vat_tax_id');
        $this->submit($this->seller, '0105555555554')->assertSessionHasNoErrors();
        $this->assertSame(2, StoreVatRequest::count());
    }
}
