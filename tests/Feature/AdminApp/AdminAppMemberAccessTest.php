<?php

namespace Tests\Feature\AdminApp;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 👥 แอปแอดมิน: รายชื่อตามประเภทจริง + บทบาทและสิทธิ์ (แก้ได้เฉพาะ super admin)
 */
class AdminAppMemberAccessTest extends TestCase
{
    use BuildsAdminAppWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['user' => 'ผู้ใช้ทั่วไป', 'seller' => 'ผู้ขาย', 'admin' => 'ผู้ดูแลระบบ', 'super_admin' => 'ผู้ดูแลระบบสูงสุด', 'manager' => 'ผู้จัดการ'] as $name => $label) {
            Role::firstOrCreate(['name' => $name], ['display_name' => $label]);
        }
    }

    private function role(string $name, array $permissions = []): Role
    {
        $role = Role::where('name', $name)->sole();
        $role->permissions()->sync(collect($permissions)->map(fn (string $p) => Permission::firstOrCreate(['name' => $p], ['display_name' => $p])->id));

        return $role;
    }

    private function access(User $user): array
    {
        return $this->getJson("/api/admin/users/{$user->id}/access")->assertOk()->json('data');
    }

    /** @return array<int, string> */
    private function directlyGranted(array $access): array
    {
        return array_column(array_filter($access['permissions'], fn (array $p) => $p['direct']), 'name');
    }

    public function test_directory_tabs_types_and_issues(): void
    {
        $this->actAs($this->makeAdmin());
        $seller = $this->makeMember(['role' => 'seller', 'name' => 'ขายแต่ไม่มีร้าน']);
        $blocked = $this->makeMember(['name' => 'ถูกระงับ']);
        $blocked->forceFill(['blocked_at' => now()])->save();

        $data = $this->getJson('/api/admin/users/directory?view=review')->assertOk()->json('data');
        $row = collect($data['data'])->firstWhere('id', $seller->id);
        $this->assertSame('บทบาทเป็นผู้ขาย แต่ไม่มีร้าน e-commerce', $row['issues'][0]['title']);
        $this->assertSame('ผู้ขาย', $row['role_label']);
        $this->assertSame(['all', 'self', 'bot', 'staff', 'suspended', 'review'], array_column($data['views'], 'key'));

        $this->assertSame([$blocked->id], array_column($this->getJson('/api/admin/users/directory?view=suspended')->json('data.data'), 'id'));
        $this->assertContains($seller->id, array_column($this->getJson('/api/admin/users/directory?type=no_network')->json('data.data'), 'id'));
        $this->getJson('/api/admin/users/directory?view=nope')->assertStatus(422);
    }

    public function test_detail_keeps_old_fields_and_hides_wallets_without_permission(): void
    {
        $member = $this->makeMember(['name' => 'กานดา']);
        Wallet::where('user_id', $member->id)->delete();
        Wallet::factory()->create(['user_id' => $member->id, 'type' => 'personal', 'balance' => 10]);
        Wallet::factory()->create(['user_id' => $member->id, 'type' => 'shop', 'balance' => 90]);

        $this->actAs($this->makeAdmin());
        $data = $this->getJson('/api/admin/users/'.$member->id)->assertOk()->json('data');
        $this->assertSame(['กานดา', 'user'], [$data['name'], $data['role']]);
        $this->assertNull($data['wallets']);
        $this->assertArrayNotHasKey('wallet', $data);
        $this->assertArrayNotHasKey('wallet', $this->getJson('/api/admin/users?search='.urlencode('กานดา'))->assertOk()->json('data.data.0'));
        $this->assertNull($data['staff']);
        $this->assertSame(['open_wallet' => false, 'change_access' => false], $data['can']);

        $staff = $this->makeAdmin(['permissions' => ['view_all_wallets']]);
        $this->actAs($staff);
        $this->getJson('/api/admin/users/'.$member->id)->assertOk()
            ->assertJsonPath('data.wallet.balance', 10)
            ->assertJsonPath('data.wallets.total', 100)
            ->assertJsonPath('data.wallets.items.1.type', 'shop');
        $granted = collect($this->getJson('/api/admin/users/'.$staff->id)->assertOk()->json('data.staff.permissions'))->where('has', true)->pluck('name')->all();
        $this->assertSame(['view_all_wallets'], $granted);
    }

    public function test_only_super_admin_reads_or_changes_access(): void
    {
        $target = $this->makeAdmin();
        $this->actAs($this->makeAdmin(['permissions' => ['manage_permissions', 'manage_users']]));

        $this->getJson("/api/admin/users/{$target->id}/access")->assertForbidden();
        $this->putJson("/api/admin/users/{$target->id}/access/role", ['role' => 'user', 'fingerprint' => str_repeat('a', 64)])->assertForbidden();
        $this->putJson("/api/admin/users/{$target->id}/access/permissions", ['permissions' => [], 'use_role_permissions' => false, 'fingerprint' => str_repeat('a', 64)])->assertForbidden();
        $this->putJson('/api/admin/roles/'.$this->role('admin')->id.'/permissions', ['permissions' => [], 'fingerprint' => str_repeat('a', 64)])->assertForbidden();
        $this->getJson('/api/admin/roles')->assertOk()->assertJsonPath('data.can_edit', false);
        $this->assertSame('admin', $target->fresh()->role);
    }

    public function test_role_change_follows_web_rules(): void
    {
        $super = $this->actAs($this->makeSuperAdmin());
        $member = $this->makeMember();
        $access = $this->access($member);
        $this->assertSame(['user', 'seller', 'admin'], array_column($access['roles'], 'name'));

        $change = fn (User $user, string $role, string $fingerprint) => $this->putJson("/api/admin/users/{$user->id}/access/role", compact('role', 'fingerprint'));
        foreach (['super_admin', 'manager', 'nope'] as $role) {
            $change($member, $role, $access['fingerprint'])->assertStatus(409)->assertJsonPath('error_code', 'NOT_ALLOWED');
        }
        $change($member, 'admin', $access['fingerprint'])->assertOk()->assertJsonPath('data.opens_back_office', true);
        $this->assertSame(['admin', $this->role('admin')->id], [$member->fresh()->role, (int) $member->fresh()->role_id]);

        // กดบทบาทเดิมซ้ำ = ไม่มีอะไรเปลี่ยน และไม่แถมสิทธิ์ของบทบาทให้บัญชีเก่าที่ยังไม่ผูก role_id
        $old = $this->makeAdmin();
        $change($old, 'admin', $this->access($old)['fingerprint'])->assertStatus(409);
        $this->assertNull($old->fresh()->role_id);

        // บทบาทสองช่องไม่ตรงกัน: ส่งบทบาทเดิมซ้ำ = ผูกให้ตรง
        $mixed = $this->makeAdmin(['role_id' => $this->role('user')->id]);
        $data = $this->access($mixed);
        $this->assertTrue($data['needs_relink']);
        $change($mixed, 'admin', $data['fingerprint'])->assertOk()->assertJsonPath('data.needs_relink', false);

        // หน้าจอเก่า (ข้อมูลเปลี่ยนไปแล้ว) บันทึกทับไม่ได้
        $change($member, 'seller', $access['fingerprint'])->assertStatus(409)->assertJsonPath('error_code', 'STALE');

        // ตัวเองและ super admin คนอื่นแก้ไม่ได้
        foreach ([$super, $this->makeSuperAdmin()] as $locked) {
            $data = $this->access($locked);
            $this->assertNotNull($data['locked_reason']);
            $change($locked, 'user', $data['fingerprint'])->assertStatus(409);
            $this->assertSame('admin', $locked->fresh()->role);
        }
    }

    public function test_saving_permissions_keeps_the_ones_the_app_does_not_show(): void
    {
        $this->actAs($this->makeSuperAdmin());
        $this->role('admin', ['approve_withdrawals']);
        $staff = $this->makeAdmin(['permissions' => ['view_reports', 'manage_wallets']]);
        $access = $this->access($staff);
        $this->assertSame(['manage_wallets'], $this->directlyGranted($access));
        $this->assertFalse($access['follows_role']);
        $save = fn (array $body) => $this->putJson("/api/admin/users/{$staff->id}/access/permissions", $body);

        $save(['permissions' => ['view_reports'], 'use_role_permissions' => false, 'fingerprint' => $access['fingerprint']])->assertStatus(422);
        $save(['use_role_permissions' => false, 'fingerprint' => $access['fingerprint']])->assertStatus(422);

        $saved = $save(['permissions' => ['view_all_wallets'], 'use_role_permissions' => true, 'fingerprint' => $access['fingerprint']])->assertOk()->json('data');
        $this->assertSame(['view_all_wallets'], $this->directlyGranted($saved));
        $this->assertTrue($saved['follows_role']);
        $fresh = $staff->fresh();
        $this->assertSame(['view_reports', 'view_all_wallets'], $fresh->permissions);
        $this->assertTrue($fresh->hasPermission('approve_withdrawals'));
        $this->assertFalse($fresh->hasPermission('manage_wallets'));

        $save(['permissions' => [], 'use_role_permissions' => false, 'fingerprint' => $saved['fingerprint']])->assertOk();
        $this->assertSame(['view_reports'], $staff->fresh()->permissions);
        $this->assertFalse($staff->fresh()->hasPermission('approve_withdrawals'));
    }

    public function test_role_permissions_reach_staff_who_follow_the_role(): void
    {
        $this->actAs($this->makeSuperAdmin());
        $role = $this->role('admin', ['view_reports', 'approve_withdrawals']);
        $follower = $this->makeAdmin(['role_id' => $role->id]);

        $list = $this->getJson('/api/admin/roles')->assertOk()->json('data');
        $row = collect($list['roles'])->firstWhere('name', 'admin');
        $this->assertSame([['approve_withdrawals'], true], [$row['gives'], $row['editable']]);
        // บทบาทรุ่นเก่าต่อท้ายเสมอ และเลือกให้ใครใหม่ไม่ได้
        $legacy = array_column($list['roles'], 'is_legacy', 'name');
        $this->assertTrue($legacy['manager']);
        $this->assertSame($legacy, array_filter($legacy, fn (bool $old) => ! $old) + $legacy);
        $this->assertCount(8, $list['permissions']);

        $path = '/api/admin/roles/'.$role->id.'/permissions';
        // สิทธิ์ที่ไม่มีในตาราง: ต้องบอกว่าไม่ได้บันทึก ไม่ใช่ข้ามไปเงียบ ๆ
        Permission::where('name', 'view_all_wallets')->delete();
        $this->putJson($path, ['permissions' => ['view_all_wallets'], 'fingerprint' => $row['fingerprint']])->assertStatus(409);
        $this->assertEqualsCanonicalizing(['view_reports', 'approve_withdrawals'], $role->fresh()->getPermissionNames());
        Permission::create(['name' => 'view_all_wallets', 'display_name' => 'ดูกระเป๋าเงินทุกคน']);
        $this->putJson($path, ['permissions' => ['view_all_wallets'], 'fingerprint' => $row['fingerprint']])
            ->assertOk()->assertJsonPath('data.gives', ['view_all_wallets']);
        $this->assertEqualsCanonicalizing(['view_reports', 'view_all_wallets'], $role->fresh()->getPermissionNames());
        $this->assertTrue($follower->fresh()->hasPermission('view_all_wallets'));
        $this->putJson($path, ['permissions' => [], 'fingerprint' => $row['fingerprint']])->assertStatus(409)->assertJsonPath('error_code', 'STALE');

        $user = collect($list['roles'])->firstWhere('name', 'user');
        $this->putJson('/api/admin/roles/'.$user['id'].'/permissions', ['permissions' => ['approve_withdrawals'], 'fingerprint' => $user['fingerprint']])->assertStatus(409);
    }
}
