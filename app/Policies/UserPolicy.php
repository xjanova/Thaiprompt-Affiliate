<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * User Authorization Policy
 *
 * ตรวจสอบสิทธิ์การจัดการผู้ใช้
 *
 * 🔒 กฎบัญชีทีมงาน: แอดมินธรรมดาแก้ไข/ลบ/กู้คืนบัญชีของแอดมินคนอื่น ผู้ดูแล หรือ super admin ไม่ได้
 *    ทุกหน้าที่เขียนข้อมูลบัญชีของ "คนอื่น" ต้องผ่าน policy นี้
 */
class UserPolicy
{
    public const STAFF_DENIED_MESSAGE = 'บัญชีทีมงาน (แอดมิน/ผู้ดูแล) จัดการได้เฉพาะ Super Admin เท่านั้น';

    /**
     * ตรวจสอบก่อนการ authorize ทุกครั้ง
     *
     * Super Admin มีสิทธิ์ทุกอย่าง
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->is_super_admin) {
            return true;
        }

        return null;
    }

    /**
     * ตรวจสอบสิทธิ์ในการดูรายการผู้ใช้
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin' || $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการดูข้อมูลผู้ใช้
     */
    public function view(User $user, User $model): bool
    {
        // Admin ดูได้ทั้งหมด
        if ($user->role === 'admin' || $user->is_super_admin) {
            return true;
        }

        // User ดูได้เฉพาะข้อมูลตัวเอง
        return $user->id === $model->id;
    }

    /**
     * ตรวจสอบสิทธิ์ในการสร้างผู้ใช้
     */
    public function create(User $user): bool
    {
        return $user->role === 'admin' || $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการแก้ไขผู้ใช้ (ชื่อ อีเมล รหัสผ่าน สถานะ ช่องทางล็อกอิน)
     */
    public function update(User $user, User $model): Response
    {
        // ทุกคนแก้ไขข้อมูลตัวเองได้
        if ($user->id === $model->id) {
            return Response::allow();
        }

        return $this->manageOther($user, $model);
    }

    /**
     * ตรวจสอบสิทธิ์ในการลบผู้ใช้
     *
     * ⚠️ CRITICAL: ลบผู้ใช้เป็นการกระทำที่ไม่อาจย้อนกลับได้
     */
    public function delete(User $user, User $model): Response
    {
        // ห้ามลบตัวเอง
        if ($user->id === $model->id) {
            return Response::deny('ไม่สามารถลบบัญชีของตัวเองได้');
        }

        return $this->manageOther($user, $model);
    }

    /**
     * ตรวจสอบสิทธิ์ในการ restore ผู้ใช้
     */
    public function restore(User $user, User $model): Response
    {
        return $this->manageOther($user, $model);
    }

    /**
     * ตรวจสอบสิทธิ์ในการลบถาวร
     */
    public function forceDelete(User $user, User $model): bool
    {
        return (bool) $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการเปลี่ยน role
     *
     * ⚠️ CRITICAL: การเปลี่ยน role เป็น privilege escalation
     */
    public function changeRole(User $user, User $model): bool
    {
        // ห้ามเปลี่ยน role ตัวเอง
        if ($user->id === $model->id) {
            return false;
        }

        // เฉพาะ Super Admin เท่านั้น
        return (bool) $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการ block/unblock ผู้ใช้
     *
     * บัญชีทีมงานถูกกันต่อที่ UserSuspensionService (ผู้เรียกทุกทางต้องระงับผ่าน service นั้น)
     * เพราะแอปแอดมินใช้ error_code เฉพาะจากที่นั่น เช่น STAFF_REQUIRES_SUPER_ADMIN
     */
    public function block(User $user, User $model): bool
    {
        // ห้าม block ตัวเอง
        if ($user->id === $model->id) {
            return false;
        }

        // Admin/Super Admin เท่านั้น
        return $user->role === 'admin' || $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการอนุมัติ KYC
     */
    public function approveKyc(User $user, User $model): bool
    {
        return $user->role === 'admin' || $user->is_super_admin;
    }

    /**
     * ตรวจสอบสิทธิ์ในการเปลี่ยน permissions
     */
    public function changePermissions(User $user, User $model): bool
    {
        // เฉพาะ Super Admin เท่านั้น
        return (bool) $user->is_super_admin;
    }

    /**
     * แอดมินธรรมดาจัดการบัญชีคนอื่นได้เฉพาะที่ไม่ใช่ทีมงาน (super admin ผ่าน before() ไปแล้ว)
     */
    private function manageOther(User $user, User $model): Response
    {
        if ($user->role !== 'admin') {
            return Response::deny('ไม่มีสิทธิ์จัดการบัญชีนี้');
        }

        return $model->isStaffAccount()
            ? Response::deny(self::STAFF_DENIED_MESSAGE)
            : Response::allow();
    }
}
