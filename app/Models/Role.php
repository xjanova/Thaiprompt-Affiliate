<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'display_name',
        'description',
        'is_system_role',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_system_role' => 'boolean',
    ];

    /**
     * Get the permissions for the role.
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')
            ->withTimestamps();
    }

    /**
     * ผู้ใช้ที่ถือบทบาทนี้
     *
     * เทียบจากคอลัมน์ users.role เพราะด่านเข้าระบบทุกด่าน (CheckRole, AdminMiddleware) ใช้คอลัมน์นี้
     * ส่วน role_id ว่างอยู่เกือบทุกบัญชี (สมัครผ่านแอป LINE และบอทไม่เคยตั้ง) นับจาก role_id จึงได้ 0
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'name');
    }

    /** บทบาทรุ่นเก่าที่ยังมีบัญชีถืออยู่ แต่ไม่ให้กำหนดเพิ่ม */
    public const LEGACY = ['affiliate', 'provider', 'manager', 'instructor'];

    public function isLegacy(): bool
    {
        return in_array($this->name, self::LEGACY, true);
    }

    /** บทบาทนี้เข้าหลังบ้าน (/admin) ได้หรือไม่ — ตรงกับ role:admin,super_admin ใน routes/web.php */
    public function opensBackOffice(): bool
    {
        return in_array($this->name, ['admin', 'super_admin'], true);
    }

    /**
     * บทบาทนี้เข้าใช้งานส่วนไหนได้ (ข้อความให้แอดมินอ่าน)
     */
    public function accessSummary(): string
    {
        return match (true) {
            $this->name === 'super_admin' => 'หลังบ้านทุกส่วน รวมบทบาท สิทธิ์ และค่าความปลอดภัย',
            $this->name === 'admin' => 'หลังบ้านทั่วไป ส่วนเรื่องเงินและคีย์ระบบขึ้นกับสิทธิ์',
            $this->name === 'seller' => 'พื้นที่สมาชิก และหลังร้าน e-commerce',
            default => 'พื้นที่สมาชิกเท่านั้น เข้าหลังบ้านไม่ได้',
        };
    }

    /**
     * Check if the role has a specific permission.
     */
    public function hasPermission(string|Permission $permission): bool
    {
        if ($permission instanceof Permission) {
            $permission = $permission->name;
        }

        return $this->permissions()->where('name', $permission)->exists();
    }

    /**
     * Check if the role has any of the given permissions.
     */
    public function hasAnyPermission(array $permissions): bool
    {
        return $this->permissions()->whereIn('name', $permissions)->exists();
    }

    /**
     * Check if the role has all of the given permissions.
     */
    public function hasAllPermissions(array $permissions): bool
    {
        $count = $this->permissions()->whereIn('name', $permissions)->count();

        return $count === count($permissions);
    }

    /**
     * Grant a permission to the role.
     */
    public function grantPermission(string|Permission $permission): void
    {
        if (is_string($permission)) {
            $permission = Permission::where('name', $permission)->firstOrFail();
        }

        if (! $this->hasPermission($permission)) {
            $this->permissions()->attach($permission->id);
        }
    }

    /**
     * Revoke a permission from the role.
     */
    public function revokePermission(string|Permission $permission): void
    {
        if (is_string($permission)) {
            $permission = Permission::where('name', $permission)->first();
            if (! $permission) {
                return;
            }
        }

        $this->permissions()->detach($permission->id);
    }

    /**
     * Sync permissions for the role.
     *
     * @param  array  $permissions  Array of permission names or IDs
     */
    public function syncPermissions(array $permissions): void
    {
        // If permissions are names, convert to IDs
        if (! empty($permissions) && is_string($permissions[0])) {
            $permissionModels = Permission::whereIn('name', $permissions)->get();
            $permissions = $permissionModels->pluck('id')->toArray();
        }

        $this->permissions()->sync($permissions);
    }

    /**
     * Get all permission names for this role.
     */
    public function getPermissionNames(): array
    {
        return $this->permissions()->pluck('name')->toArray();
    }

    /**
     * Check if this role can be deleted (not a system role).
     */
    public function canDelete(): bool
    {
        return ! $this->is_system_role;
    }
}
