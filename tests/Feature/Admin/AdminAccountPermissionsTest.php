<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 🔒 สิทธิ์จัดการบัญชีและบทบาทของแอดมินธรรมดาเทียบกับ super admin (UserPolicy + RolePolicy)
 */
class AdminAccountPermissionsTest extends TestCase
{
    use BuildsAdminAppWorld, RefreshDatabase;

    private const NEW_PASSWORD = 'Str0ng!Pass99';

    private User $plain;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Cache::flush();

        $this->plain = $this->makeAdmin();
        $this->super = $this->makeSuperAdmin();
    }

    private function role(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name], ['display_name' => $name]);
    }

    /** บัญชีทีมงานทุกแบบที่แอดมินธรรมดาต้องแตะไม่ได้ */
    private function staffTargets(): array
    {
        // ผู้ใช้เก่าที่คอลัมน์ role ยังเป็น user แต่ผูก role_id ของแอดมิน — hasRole() นับเป็นแอดมิน
        $byRoleId = $this->makeMember();
        $byRoleId->forceFill(['role_id' => $this->role('admin')->id])->save();

        return [
            'super admin' => $this->super,
            'แอดมินคนอื่น' => $this->makeAdmin(),
            'บทบาท super_admin' => $this->makeAdmin(['role' => 'super_admin']),
            'ผู้ดูแล' => $this->makeAdmin(['role' => 'moderator']),
            'แอดมินจาก role_id' => $byRoleId->fresh(),
        ];
    }

    /** @return array<string, string> */
    private function accountForm(string $email = 'changed@mailbox-check.co'): array
    {
        return [
            'name' => 'ชื่อใหม่',
            'email' => $email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ];
    }

    private function assertUntouched(User $target, string $label): void
    {
        $fresh = $target->fresh();
        $this->assertNotNull($fresh, "{$label}: บัญชีถูกลบ");
        $this->assertSame(
            [$target->email, $target->password, $target->role, $target->blocked_at?->timestamp, $target->line_user_id],
            [$fresh->email, $fresh->password, $fresh->role, $fresh->blocked_at?->timestamp, $fresh->line_user_id],
            $label
        );
    }

    public function test_plain_admin_cannot_edit_or_delete_staff_accounts(): void
    {
        $this->actingAs($this->plain);

        foreach ($this->staffTargets() as $label => $target) {
            $target = $target->fresh();
            $this->assertSame(403, $this->get(route('admin.users.edit', $target))->status(), $label);
            $this->assertSame(403, $this->put(route('admin.users.update', $target), $this->accountForm())->status(), $label);
            $this->assertSame(403, $this->delete(route('admin.users.destroy', $target))->status(), $label);
            $this->assertSame(403, $this->put(route('admin.users.permissions.update', $target), ['permissions' => []])->status(), $label);
            $this->assertTrue($this->plain->cannot('restore', $target), $label);

            // ระงับ: หน้าเว็บตอบเป็นข้อความ error (กติกาอยู่ใน UserSuspensionService)
            $this->post(route('admin.users.suspend', $target), ['reason' => 'ทดสอบ'])->assertSessionHas('error');
            $this->assertUntouched($target, $label);
        }
    }

    public function test_denied_page_explains_in_thai(): void
    {
        $this->actingAs($this->plain)->get(route('admin.users.edit', $this->super))
            ->assertForbidden()->assertSee(UserPolicy::STAFF_DENIED_MESSAGE);
        $this->get(route('admin.roles.create'))
            ->assertForbidden()->assertSee(RolePolicy::DENIED_MESSAGE);
    }

    public function test_plain_admin_still_edits_self_and_members(): void
    {
        $member = $this->makeMember();
        $this->actingAs($this->plain);

        $this->get(route('admin.users.edit', $member))->assertOk();
        $this->put(route('admin.users.update', $member), $this->accountForm('member@mailbox-check.co'))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.users.show', $member));
        $this->assertSame('member@mailbox-check.co', $member->fresh()->email);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $member->fresh()->password));

        $this->get(route('admin.users.edit', $this->plain))->assertOk();
        $this->put(route('admin.users.update', $this->plain), $this->accountForm('me@mailbox-check.co'))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.users.show', $this->plain));
        $this->assertSame('me@mailbox-check.co', $this->plain->fresh()->email);
    }

    public function test_plain_admin_cannot_raise_own_role_or_permissions(): void
    {
        $higher = $this->role('super_admin');
        $this->actingAs($this->plain);

        $this->put(route('admin.users.update', $this->plain), [
            'name' => 'ฉันเอง', 'email' => $this->plain->email, 'role_id' => $higher->id,
        ])->assertForbidden();
        $this->put(route('admin.users.permissions.update', $this->plain), ['permissions' => User::availablePermissions()])
            ->assertForbidden();

        // ฟิลด์แถมที่ฟอร์มไม่มีต้องถูกทิ้ง
        $this->put(route('admin.users.update', $this->plain), [
            'name' => 'ฉันเอง', 'email' => $this->plain->email, 'role' => 'super_admin', 'is_super_admin' => 1, 'permissions' => ['*'],
        ])->assertSessionHasNoErrors();

        $me = $this->plain->fresh();
        $this->assertSame(['admin', false], [$me->role, (bool) $me->is_super_admin]);
        $this->assertEmpty($me->permissions);
    }

    public function test_super_admin_manages_staff_accounts(): void
    {
        $this->actingAs($this->super);
        $admin = $this->makeAdmin();

        $this->get(route('admin.users.edit', $admin))->assertOk();
        $this->put(route('admin.users.update', $admin), $this->accountForm('by-super@mailbox-check.co') + ['role_id' => $this->role('moderator')->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.users.show', $admin));

        $admin->refresh();
        $this->assertSame(['by-super@mailbox-check.co', 'moderator'], [$admin->email, $admin->role]);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $admin->password));

        $this->post(route('admin.users.suspend', $admin), ['reason' => 'ทดสอบ'])->assertSessionHas('success');
        $this->assertNotNull($admin->fresh()->blocked_at);
    }

    public function test_only_super_admin_changes_roles(): void
    {
        $role = $this->role('custom_team');
        $permission = Permission::firstOrCreate(['name' => 'test.sample'], ['display_name' => 'ทดสอบ', 'category' => 'test']);
        $form = ['name' => 'custom_team', 'display_name' => 'ชื่อใหม่', 'permissions' => [$permission->id]];

        $calls = fn () => [
            $this->get(route('admin.roles.create')),
            $this->get(route('admin.roles.edit', $role)),
            $this->get(route('admin.roles.permissions', $role)),
            $this->post(route('admin.roles.store'), ['name' => 'new_team', 'display_name' => 'ทีมใหม่']),
            $this->put(route('admin.roles.update', $role), $form),
            $this->put(route('admin.roles.permissions.update', $role), ['permissions' => [$permission->id]]),
            $this->delete(route('admin.roles.destroy', $role)),
        ];

        $this->actingAs($this->plain);
        foreach ($calls() as $i => $response) {
            $this->assertSame(403, $response->status(), "ลำดับที่ {$i}");
        }
        $this->assertDatabaseMissing('roles', ['name' => 'new_team']);
        $this->assertSame('custom_team', $role->fresh()->display_name);
        $this->assertSame(0, $role->permissions()->count());

        // ดูได้ตามเดิม แต่ไม่มีปุ่มจัดการ
        $this->get(route('admin.roles.index'))->assertOk()
            ->assertSee(RolePolicy::DENIED_MESSAGE)
            ->assertDontSee(route('admin.roles.create'), false)
            ->assertDontSee(route('admin.roles.edit', $role), false);
        $this->get(route('admin.roles.show', $role))->assertOk()
            ->assertSee(RolePolicy::DENIED_MESSAGE)
            ->assertDontSee(route('admin.roles.permissions', $role), false);

        $this->actingAs($this->super);
        $this->get(route('admin.roles.index'))->assertOk()
            ->assertSee(route('admin.roles.create'), false)
            ->assertSee(route('admin.roles.edit', $role), false);
        [$create, $edit, $permissions, $store, $update, $updatePermissions, $destroy] = $calls();
        $create->assertOk();
        $edit->assertOk();
        $permissions->assertOk();
        $store->assertSessionHasNoErrors()->assertRedirect(route('admin.roles.index'));
        $update->assertSessionHasNoErrors()->assertRedirect(route('admin.roles.index'));
        $this->assertTrue($updatePermissions->isRedirection());
        $destroy->assertRedirect(route('admin.roles.index'));
        $this->assertDatabaseHas('roles', ['name' => 'new_team']);
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_hotel_owner_pages_follow_the_same_rule(): void
    {
        $member = $this->makeMember();
        $member->forceFill(['is_hotel_admin' => true])->save();
        $this->actingAs($this->plain);

        foreach ($this->staffTargets() as $label => $target) {
            $target->forceFill(['is_hotel_admin' => true])->save();
            $target = $target->fresh();

            $this->assertSame(403, $this->get(route('admin.hotel-owners.edit', $target->id))->status(), $label);
            $this->assertSame(403, $this->put(route('admin.hotel-owners.update', $target->id), $this->accountForm())->status(), $label);
            $this->assertSame(403, $this->postJson(route('admin.hotel-owners.block', $target->id))->status(), $label);
            $this->assertSame(403, $this->postJson(route('admin.hotel-owners.unblock', $target->id))->status(), $label);
            $this->assertSame(403, $this->delete(route('admin.hotel-owners.destroy', $target->id))->status(), $label);
            $this->assertUntouched($target, $label);

            $this->get(route('admin.hotel-owners.show', $target->id))->assertOk()
                ->assertSee(UserPolicy::STAFF_DENIED_MESSAGE)
                ->assertDontSee(route('admin.hotel-owners.edit', $target->id), false);
        }

        $this->get(route('admin.hotel-owners.index'))->assertOk()
            ->assertSee(route('admin.hotel-owners.edit', $member->id), false)
            ->assertDontSee(route('admin.hotel-owners.edit', $this->super->id), false);
        $this->put(route('admin.hotel-owners.update', $member->id), $this->accountForm('hotel@mailbox-check.co') + ['managed_hotel_id' => ''])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.hotel-owners.index'));
        $this->assertSame('hotel@mailbox-check.co', $member->fresh()->email);
        $this->postJson(route('admin.hotel-owners.block', $member->id))->assertOk();
        $this->postJson(route('admin.hotel-owners.unblock', $member->id))->assertOk();

        // super admin แก้ได้ แต่ลบตัวเองจากหน้านี้ไม่ได้
        $this->actingAs($this->super->fresh());
        $this->put(route('admin.hotel-owners.update', $this->super->id), $this->accountForm('super@mailbox-check.co') + ['managed_hotel_id' => ''])
            ->assertSessionHasNoErrors();
        $this->delete(route('admin.hotel-owners.destroy', $this->super->id))->assertSessionHas('error');
        $this->assertSame('super@mailbox-check.co', $this->super->fresh()->email);
    }

    public function test_line_login_of_staff_is_disconnected_only_by_super_admin(): void
    {
        $member = $this->makeMember();
        $other = $this->makeAdmin();
        foreach ([$member, $other, $this->super] as $i => $user) {
            $user->forceFill(['line_user_id' => 'U'.str_repeat((string) $i, 32), 'line_linked_at' => now()])->save();
        }

        $this->actingAs($this->plain);
        $this->postJson(route('admin.line-connections.disconnect', $other))->assertForbidden();
        $this->postJson(route('admin.line-connections.bulk-disconnect'), ['user_ids' => [$member->id, $other->id, $this->super->id]])
            ->assertOk()->assertJson(['success_count' => 1, 'failed_count' => 2]);
        $this->assertNull($member->fresh()->line_user_id);
        $this->assertNotNull($other->fresh()->line_user_id);
        $this->assertNotNull($this->super->fresh()->line_user_id);

        $this->get(route('admin.line-connections.index'))->assertOk()
            ->assertSee(UserPolicy::STAFF_DENIED_MESSAGE)
            ->assertDontSee('confirmDisconnect('.$other->id.',', false);

        $this->actingAs($this->super);
        $this->get(route('admin.line-connections.index'))->assertOk()->assertSee('confirmDisconnect('.$other->id.',', false);
        $this->postJson(route('admin.line-connections.disconnect', $other))->assertOk();
        $this->assertNull($other->fresh()->line_user_id);
    }

    public function test_user_pages_hide_buttons_the_admin_cannot_use(): void
    {
        $member = $this->makeMember();
        $other = $this->makeAdmin();
        $adminRole = $this->role('admin');
        $this->role('user');

        // ลิงก์ระงับอยู่ใน @js(...) เครื่องหมาย / จึงถูก escape
        $suspend = fn (User $u) => '#users[\\\\/]+'.$u->id.'[\\\\/]+suspend#';
        $page = $this->actingAs($this->plain)->get(route('admin.users.index'))->assertOk();
        $this->assertMatchesRegularExpression($suspend($member), $page->getContent());
        $this->assertDoesNotMatchRegularExpression($suspend($other), $page->getContent());
        $page->assertSee(route('admin.users.edit', $member), false)
            ->assertDontSee(route('admin.users.edit', $other), false)
            ->assertDontSee(route('admin.users.permissions', $member), false)
            ->assertSee(UserPolicy::STAFF_DENIED_MESSAGE);
        $this->get(route('admin.users.show', $other))->assertOk()
            ->assertSee(UserPolicy::STAFF_DENIED_MESSAGE)
            ->assertDontSee(route('admin.users.edit', $other), false);
        $this->assertMatchesRegularExpression(
            '/<option value="'.$adminRole->id.'"[^>]*\bdisabled\b/',
            $this->get(route('admin.users.create'))->assertOk()->getContent()
        );

        $this->actingAs($this->super)->get(route('admin.users.index'))->assertOk()
            ->assertSee(route('admin.users.edit', $other), false)
            ->assertSee(route('admin.users.permissions', $other), false)
            ->assertDontSee(UserPolicy::STAFF_DENIED_MESSAGE);
        $this->assertDoesNotMatchRegularExpression(
            '/<option value="'.$adminRole->id.'"[^>]*\bdisabled\b/',
            $this->get(route('admin.users.create'))->assertOk()->getContent()
        );
    }

    /** คีย์ Turnstile ต้องเป็นค่าบรรทัดเดียว */
    public function test_turnstile_keys_must_be_single_line(): void
    {
        $this->actingAs($this->plain);

        foreach (['turnstile_site_key', 'turnstile_secret_key'] as $field) {
            $this->putJson(route('admin.settings.update'), [$field => "abc\ndef"])
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }
    }
}
