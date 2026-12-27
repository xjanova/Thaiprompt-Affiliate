<?php

namespace App\Services;

use App\Exceptions\AccountAccessException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminPermissionCatalog;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🔑 บทบาทและสิทธิ์รายคนจากแอปแอดมิน — กติกาเดียวกับหน้าเว็บ Admin\UserController (update / updatePermissions)
 *
 * ⚠️ ผู้เรียกต้องตรวจ UserPolicy (changeRole / changePermissions = super admin เท่านั้น) ก่อนเสมอ
 *
 * ต่างจากเว็บตรงที่หน้าจอมือถือแก้ได้เฉพาะสิทธิ์ที่มีผลจริง (AdminPermissionCatalog::ENFORCED)
 * สิทธิ์อื่นที่บัญชีหรือบทบาทถืออยู่จึงต้องคงไว้ครบ ห้ามเขียนทับทั้งชุด
 */
class AccountAccessService
{
    /**
     * บทบาทที่กำหนดให้คนนี้ได้: ไม่รวม super_admin (สิทธิ์สูงสุดจริงมาจากธงในบัญชี)
     * และไม่รวมบทบาทรุ่นเก่า ยกเว้นบทบาทที่เขาถืออยู่แล้ว
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(User $target): Collection
    {
        return Role::with('permissions:id,name')->orderBy('id')->get()
            ->reject(fn (Role $role) => $role->name !== $target->role && ($role->name === 'super_admin' || $role->isLegacy()))
            ->values();
    }

    /**
     * ทำไมแก้บัญชีนี้จากแอปไม่ได้ (null = แก้ได้)
     */
    public function lockReason(User $actor, User $target): ?string
    {
        return match (true) {
            (int) $actor->id === (int) $target->id => 'แก้บทบาทหรือสิทธิ์ของตัวเองไม่ได้',
            (bool) $target->is_super_admin => 'บัญชีนี้เป็น Super Admin ทำได้ทุกอย่างอยู่แล้ว',
            default => null,
        };
    }

    /** ชุดข้อมูลที่แอดมินเห็นตอนเปิดหน้า — เปลี่ยนไปก่อนกดบันทึก = ไม่บันทึกทับ */
    public function fingerprint(User $user): string
    {
        $permissions = array_values(array_filter($user->permissions ?? [], 'is_string'));
        sort($permissions);

        return hash('sha256', json_encode([$user->role, $user->role_id, (bool) $user->is_super_admin, $permissions]));
    }

    public function roleFingerprint(Role $role): string
    {
        return hash('sha256', json_encode([$role->name, $role->permissions()->orderBy('name')->pluck('name')->all()]));
    }

    /** ใช้สิทธิ์ของบทบาทอยู่หรือไม่ (User::hasPermission อ่านจาก role_id เท่านั้น) */
    public function followsRole(User $user, ?Role $role): bool
    {
        return $role !== null && (int) $user->role_id === (int) $role->id;
    }

    public function changeRole(User $actor, User $target, string $roleName, string $fingerprint): User
    {
        return $this->change($actor, $target, $fingerprint, function (User $locked) use ($roleName) {
            $role = $this->assignableRoles($locked)->firstWhere('name', $roleName);
            if (! $role) {
                throw new AccountAccessException('เลือกบทบาทนี้ไม่ได้');
            }
            // บทบาทเดิมที่ยังไม่ผูก role_id: กดซ้ำต้องไม่แถมสิทธิ์ของบทบาทให้เงียบ ๆ (เปิดได้ที่ use_role_permissions)
            if ($role->name === $locked->role && in_array($locked->role_id, [null, $role->id])) {
                throw new AccountAccessException('บัญชีนี้ใช้บทบาทนี้อยู่แล้ว');
            }

            // role/role_id อยู่ใน $guarded → กำหนดตรง · บทบาทเดิมที่สองช่องไม่ตรงกันก็ถูกผูกใหม่ให้ตรง
            $locked->role = $role->name;
            $locked->role_id = $role->id;
        });
    }

    /**
     * @param  array<int, string>  $granted  สิทธิ์ที่มีผลจริงที่ติ๊กไว้ (ส่งมาเฉพาะที่อยู่ใน ENFORCED)
     */
    public function savePermissions(User $actor, User $target, array $granted, bool $followRole, string $fingerprint): User
    {
        return $this->change($actor, $target, $fingerprint, function (User $locked) use ($granted, $followRole) {
            $locked->permissions = $this->merge(array_filter($locked->permissions ?? [], 'is_string'), $granted);

            $roleId = $followRole ? Role::where('name', $locked->role)->value('id') : null;
            if ($followRole && $roleId === null) {
                throw new AccountAccessException('บทบาทของบัญชีนี้ไม่มีในรายการบทบาท ให้เลือกบทบาทก่อน');
            }
            $locked->role_id = $roleId;
        });
    }

    /**
     * สิทธิ์ของบทบาท — มีผลกับทีมงานทุกคนที่ใช้สิทธิ์ตามบทบาทนี้
     *
     * @param  array<int, string>  $granted
     */
    public function saveRolePermissions(User $actor, Role $role, array $granted, string $fingerprint): Role
    {
        if (! $role->opensBackOffice() || $role->name === 'super_admin') {
            throw new AccountAccessException('บทบาทนี้ไม่ใช้สิทธิ์ในหลังบ้าน');
        }

        return DB::transaction(function () use ($actor, $role, $granted, $fingerprint) {
            $locked = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            if (! hash_equals($this->roleFingerprint($locked), $fingerprint)) {
                throw new AccountAccessException(AccountAccessException::CHANGED);
            }

            $before = $locked->getPermissionNames();
            $names = $this->merge($before, $granted);
            // syncPermissions ข้ามชื่อที่ไม่มีในตารางไปเงียบ ๆ → แอดมินจะเข้าใจว่าให้สิทธิ์ไปแล้ว
            if (Permission::whereIn('name', $names)->count() !== count($names)) {
                throw new AccountAccessException('ระบบยังไม่มีสิทธิ์บางข้อที่เลือก จึงยังไม่ได้บันทึก');
            }
            $locked->syncPermissions($names);
            $this->log('role_permissions', $actor, ['role' => $locked->name], $before, $locked->getPermissionNames());

            return $locked;
        });
    }

    /**
     * @param  Closure(User): void  $apply
     */
    private function change(User $actor, User $target, string $fingerprint, Closure $apply): User
    {
        return DB::transaction(function () use ($actor, $target, $fingerprint, $apply) {
            $locked = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($reason = $this->lockReason($actor, $locked)) {
                throw new AccountAccessException($reason);
            }
            if (! hash_equals($this->fingerprint($locked), $fingerprint)) {
                throw new AccountAccessException(AccountAccessException::CHANGED);
            }

            $before = $this->snapshot($locked);
            $apply($locked);
            $locked->save();
            $locked->unsetRelation('roleModel');
            $this->log('account', $actor, ['user_id' => (int) $locked->id], $before, $this->snapshot($locked));

            return $locked;
        });
    }

    /**
     * สิทธิ์นอกกลุ่มที่มีผลจริงคงไว้ตามเดิม + กลุ่มที่มีผลจริงตามที่ติ๊ก
     *
     * @param  array<int, string>  $held
     * @param  array<int, string>  $granted
     * @return array<int, string>
     */
    private function merge(array $held, array $granted): array
    {
        $others = array_filter($held, fn (string $name) => ! AdminPermissionCatalog::isEnforced($name));

        return array_values(array_unique([...$others, ...array_filter($granted, [AdminPermissionCatalog::class, 'isEnforced'])]));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        return ['role' => $user->role, 'role_id' => $user->role_id, 'permissions' => array_values($user->permissions ?? [])];
    }

    /**
     * ใครเปลี่ยนสิทธิ์ใคร จากอะไรเป็นอะไร (ไม่มีชื่อหรืออีเมล)
     *
     * @param  array<string, mixed>  $subject
     */
    private function log(string $what, User $actor, array $subject, mixed $before, mixed $after): void
    {
        Log::info('Access changed: '.$what, $subject + ['admin_id' => (int) $actor->id, 'via' => 'admin_app', 'before' => $before, 'after' => $after]);
    }
}
