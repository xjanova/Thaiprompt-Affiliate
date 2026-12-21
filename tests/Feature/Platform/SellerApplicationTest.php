<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * สมัครเปิดร้านค้าจากสมาชิกทั่วไป → แอดมินอนุมัติ (SELLER-07)
 *
 * เดิมไม่มีทางไหนให้สมาชิกได้ role seller นอกจากแอดมินแก้มือ และ seller เข้า /user/kyc ไม่ได้ (วนลูป)
 *
 * ใช้ DB (MySQL บน CI)
 */
class SellerApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_member_can_apply_and_admin_can_approve(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member, 'web')->get(route('user.seller-apply.index'))
            ->assertOk()
            ->assertSee('เปิดร้านค้าบนไทยพร๊อมท์');

        $this->actingAs($member, 'web')
            ->post(route('user.seller-apply.store'), $this->form())
            ->assertRedirect(route('user.seller-apply.index'))
            ->assertSessionHas('success');

        $store = VendorStore::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('pending', $store->status);
        $this->assertFalse((bool) $store->is_active);

        // ยื่นซ้ำระหว่างรอไม่ได้ (ไม่สร้างร้านซ้อน)
        $this->actingAs($member, 'web')->post(route('user.seller-apply.store'), $this->form());
        $this->assertSame(1, VendorStore::where('user_id', $member->id)->count());

        // อนุมัติแล้วใช้แพ็กเกจฟรี — ไม่มีแพ็กเกจฟรีในระบบ = ไม่ตั้ง subscription active (SellerApprovalKeepsAdminSettingsAuditTest)
        \App\Models\VendorPackage::create([
            'package_name' => 'Free', 'package_slug' => 'free', 'display_name' => 'ฟรี', 'price' => 0, 'setup_fee' => 0,
            'currency' => 'THB', 'commission_rate' => 15, 'trial_days' => 0, 'sort_order' => 1, 'is_active' => true, 'features' => ['x'],
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')->get(route('admin.seller-applications.index'))
            ->assertOk()
            ->assertSee('ร้านผักป้าแดง');

        $this->actingAs($admin, 'web')
            ->from(route('admin.seller-applications.index'))
            ->post(route('admin.seller-applications.approve', $store))
            ->assertRedirect(route('admin.seller-applications.index'))
            ->assertSessionHas('success');

        $store->refresh();
        $this->assertSame('active', $store->status);
        $this->assertTrue((bool) $store->is_active);
        $this->assertSame('active', $store->subscription_status);
        $this->assertSame('seller', $member->fresh()->role);

        // ผู้ขายยังเข้าพื้นที่สมาชิก (KYC) ได้ — เดิมโดนเด้งวนลูป
        $this->actingAs($member->fresh(), 'web')->get(route('user.seller-apply.index'))
            ->assertOk()
            ->assertSee('คุณเป็นผู้ขายแล้ว');
    }

    public function test_rejected_application_can_be_resubmitted(): void
    {
        $member = User::factory()->create(['role' => 'affiliate']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($member, 'web')->post(route('user.seller-apply.store'), $this->form());
        $store = VendorStore::where('user_id', $member->id)->firstOrFail();

        $this->actingAs($admin, 'web')
            ->from(route('admin.seller-applications.index'))
            ->post(route('admin.seller-applications.reject', $store), ['reason' => 'ที่อยู่ไม่ครบ'])
            ->assertSessionHas('success');

        $store->refresh();
        $this->assertSame('closed', $store->status);
        $this->assertSame('ที่อยู่ไม่ครบ', $store->suspension_reason);
        $this->assertSame('affiliate', $member->fresh()->role);

        $this->actingAs($member, 'web')->get(route('user.seller-apply.index'))
            ->assertOk()
            ->assertSee('ที่อยู่ไม่ครบ');

        $this->actingAs($member, 'web')
            ->post(route('user.seller-apply.store'), $this->form(['store_address' => '99/1 หมู่ 2 ต.ในเมือง']))
            ->assertSessionHas('success');

        $this->assertSame('pending', $store->fresh()->status);
        $this->assertSame(1, VendorStore::where('user_id', $member->id)->count());
    }

    public function test_default_mode_waits_for_admin_and_notifies_admin_bell(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($member, 'web')->post(route('user.seller-apply.store'), $this->form())
            ->assertSessionHas('success');

        // ค่าเริ่มต้น = รอแอดมิน: ร้านยัง pending, บทบาทไม่เปลี่ยน
        $store = VendorStore::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('pending', $store->status);
        $this->assertSame('user', $member->fresh()->role);

        // แอดมินเห็นคำขอที่กระดิ่ง (ยังไม่อ่าน + สำคัญ)
        $this->actingAs($admin, 'web')->getJson(route('admin.notifications.unread'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.type', 'seller_application')
            ->assertJsonPath('notifications.0.title', 'มีคำขอเปิดร้านค้าใหม่')
            ->assertJsonPath('notifications.0.icon', '🏪');
    }

    public function test_auto_approve_mode_opens_shop_immediately(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        // แอดมินสลับเป็นอนุมัติอัตโนมัติจากหน้าคำขอเปิดร้าน
        $this->actingAs($admin, 'web')
            ->from(route('admin.seller-applications.index'))
            ->post(route('admin.seller-applications.settings'), ['auto_approve' => '1'])
            ->assertRedirect(route('admin.seller-applications.index'))
            ->assertSessionHas('success');

        $this->actingAs($member, 'web')->post(route('user.seller-apply.store'), $this->form())
            ->assertRedirect(route('user.seller-apply.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'เปิดร้านเรียบร้อยแล้ว'));

        $store = VendorStore::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('active', $store->status);
        $this->assertTrue((bool) $store->is_active);
        $this->assertSame('seller', $member->fresh()->role);

        // แอดมินยังได้แจ้งเตือนที่กระดิ่ง (แจ้งให้ทราบ ไม่ใช่ขอให้อนุมัติ)
        $this->actingAs($admin, 'web')->getJson(route('admin.notifications.unread'))
            ->assertOk()
            ->assertJsonPath('notifications.0.title', 'เปิดร้านค้าใหม่ (อนุมัติอัตโนมัติ)');

        // สลับกลับเป็นรอแอดมิน → ผู้สมัครคนถัดไปเข้าคิวตามเดิม
        $this->actingAs($admin, 'web')
            ->post(route('admin.seller-applications.settings'), ['auto_approve' => '0'])
            ->assertSessionHas('success');

        $second = User::factory()->create(['role' => 'affiliate']);
        $this->actingAs($second, 'web')->post(route('user.seller-apply.store'), $this->form(['store_name' => 'ร้านที่สอง']));
        $this->assertSame('pending', VendorStore::where('user_id', $second->id)->firstOrFail()->status);
        $this->assertSame('affiliate', $second->fresh()->role);
    }

    public function test_auto_approve_leaves_pending_when_owner_role_not_convertible(): void
    {
        // อนุมัติอัตโนมัติต้องไม่ทับบทบาทที่มีพื้นที่ทำงานของตัวเอง — คำขอยังเป็น pending ให้แอดมินตัดสิน
        $manager = User::factory()->create(['role' => 'user']);
        app(\App\Services\Seller\SellerApplicationService::class)->setAutoApprove(true);

        $store = VendorStore::create([
            'user_id' => $manager->id,
            'store_name' => 'ร้านทดสอบ',
            'store_slug' => 'test-'.$manager->id,
            'business_type' => 'individual',
            'status' => 'pending',
            'is_active' => false,
        ]);
        $manager->forceFill(['role' => 'provider'])->save();

        $result = app(\App\Services\Seller\SellerApplicationService::class)->approve($store);

        $this->assertFalse($result['ok']);
        $this->assertSame('ROLE_NOT_CONVERTIBLE', $result['code']);
        $this->assertSame('pending', $store->fresh()->status);
        $this->assertSame('provider', $manager->fresh()->role);
    }

    public function test_only_admin_can_change_approval_mode(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member, 'web')
            ->post(route('admin.seller-applications.settings'), ['auto_approve' => '1'])
            ->assertRedirect();

        $this->assertFalse(app(\App\Services\Seller\SellerApplicationService::class)->autoApproveEnabled());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')
            ->post(route('admin.seller-applications.settings'), ['auto_approve' => 'banana'])
            ->assertSessionHasErrors('auto_approve');
    }

    public function test_admin_topbar_has_notification_bell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'web')->get(route('admin.seller-applications.index'))
            ->assertOk()
            // config ของกระดิ่งถูกส่งผ่าน @js (JSON ที่ escape หลายชั้น) → ตรวจโครงสร้างแทนการเทียบ URL ตรงๆ
            ->assertSee('x-data="tpBell(', false)
            ->assertSee('unreadUrl', false)
            ->assertSee('readAllUrl', false)
            ->assertSee('fa-bell', false)
            ->assertSee('อนุมัติอัตโนมัติ');

        // และ URL ที่กระดิ่งเรียกต้องใช้งานได้จริงสำหรับแอดมิน
        $this->actingAs($admin, 'web')->getJson(route('admin.notifications.unread'))->assertOk();
    }

    public function test_validation_messages_are_thai(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member, 'web')
            ->from(route('user.seller-apply.index'))
            ->post(route('user.seller-apply.store'), ['business_type' => 'company'])
            ->assertSessionHasErrors(['store_name', 'store_phone', 'company_name', 'tax_id', 'accept_terms']);

        $this->assertSame(0, VendorStore::where('user_id', $member->id)->count());
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'store_name' => 'ร้านผักป้าแดง',
            'business_type' => 'individual',
            'store_phone' => '0812345678',
            'store_description' => 'ผักสดจากสวน',
            'store_address' => '12/3 ถ.มิตรภาพ',
            'store_city' => 'เมืองขอนแก่น',
            'store_state' => 'ขอนแก่น',
            'store_postal_code' => '40000',
            'accept_terms' => '1',
        ], $overrides);
    }
}
