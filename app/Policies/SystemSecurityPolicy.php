<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * System Security Policy (ไม่ผูกกับ model — ใช้ผ่าน Gate ใน AuthServiceProvider)
 *
 * 🔒 สิทธิ์ของค่าระบบส่วนกลางที่สงวนไว้ให้ Super Admin
 *    แอดมินธรรมดายังเปิดดูหน้าตั้งค่าและใช้ปุ่มทดสอบได้ตามเดิม
 */
class SystemSecurityPolicy
{
    public const LOGIN_SECURITY_DENIED_MESSAGE = 'การตั้งค่าการเข้าสู่ระบบและการส่งรหัสยืนยัน แก้ไขได้เฉพาะ Super Admin เท่านั้น';

    public const SYSTEM_LOG_DENIED_MESSAGE = 'บันทึกระบบ (log) ดูได้เฉพาะ Super Admin เท่านั้น';

    /**
     * แก้ช่องทางล็อกอิน (LINE/Facebook/Google) 2FA ผู้ส่ง OTP และผู้ให้บริการอีเมล
     */
    public function manageLoginSecurity(User $user): Response
    {
        return $user->is_super_admin
            ? Response::allow()
            : Response::deny(self::LOGIN_SECURITY_DENIED_MESSAGE);
    }

    /**
     * อ่านไฟล์ log ของระบบผ่านหน้าเว็บ
     */
    public function viewSystemLog(User $user): Response
    {
        return $user->is_super_admin
            ? Response::allow()
            : Response::deny(self::SYSTEM_LOG_DENIED_MESSAGE);
    }
}
