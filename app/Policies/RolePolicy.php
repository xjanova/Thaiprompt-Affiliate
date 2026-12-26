<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Role Authorization Policy
 *
 * 🔒 สร้าง/แก้ไข/ลบบทบาท และกำหนดสิทธิ์ของบทบาท ทำได้เฉพาะ Super Admin
 *    แอดมินธรรมดาดูรายการและรายละเอียดได้ตามเดิม
 */
class RolePolicy
{
    public const DENIED_MESSAGE = 'สร้าง แก้ไข หรือลบบทบาทและสิทธิ์ได้เฉพาะ Super Admin เท่านั้น';

    /**
     * ตรวจสอบสิทธิ์ในการสร้างบทบาท
     */
    public function create(User $user): Response
    {
        return $this->superAdminOnly($user);
    }

    /**
     * ตรวจสอบสิทธิ์ในการแก้ไขบทบาท รวมถึงสิทธิ์ที่ผูกกับบทบาท
     */
    public function update(User $user, Role $role): Response
    {
        return $this->superAdminOnly($user);
    }

    /**
     * ตรวจสอบสิทธิ์ในการลบบทบาท
     */
    public function delete(User $user, Role $role): Response
    {
        return $this->superAdminOnly($user);
    }

    private function superAdminOnly(User $user): Response
    {
        return $user->is_super_admin
            ? Response::allow()
            : Response::deny(self::DENIED_MESSAGE);
    }
}
