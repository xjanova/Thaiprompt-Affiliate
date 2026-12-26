<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * 🔑 ตั้งรหัสผ่านครั้งแรกของบัญชีที่สมัครผ่าน LINE (2026-12-25)
 *
 * ระบบสุ่มรหัสผ่านให้ตอนสมัคร เจ้าของไม่เคยรู้ จึงตั้งใหม่ได้โดยไม่ต้องกรอกรหัสเดิม (users.password_is_random)
 *
 * 🔒 รหัสผ่านใหม่ = ทางเข้าบัญชีเพิ่มอีกทาง ใช้กติกาเดียวกับการเพิ่มอีเมลแรก:
 *    บัญชีที่สมัครมาเกิน 24 ชั่วโมงและมีหลักฐานให้ตรวจ ต้องยืนยันตัวเจ้าของก่อน 1 ครั้ง
 *    (เครื่องหน้าร้านมักล็อกอินบัญชีเจ้าของค้างไว้ — OwnerConfirmationService)
 */
class AccountPassword
{
    public const APP_MESSAGE = 'บัญชีนี้สมัครผ่าน LINE ยังไม่เคยตั้งรหัสผ่าน ตั้งได้ที่เว็บไทยพร้อม เมนูโปรไฟล์ โดยไม่ต้องใช้รหัสผ่านเดิม';

    public function __construct(
        private readonly OwnerConfirmationService $owner,
        private readonly AccountSecurityNotice $notice,
    ) {}

    /** เจ้าของยังไม่เคยตั้งรหัสผ่านเอง (รหัสปัจจุบันเป็นค่าที่ระบบสุ่มให้) */
    public function neverSet(User $user): bool
    {
        return (bool) $user->password_is_random;
    }

    /** ต้องไปยืนยันตัวเจ้าของก่อนไหม (ยืนยันแล้ว = ไม่ต้อง จนกว่าจะบันทึกหรือหมดเวลา) */
    public function needsOwnerConfirm(User $user): bool
    {
        return $this->owner->needed($user, OwnerConfirmationService::PASSWORD_SET)
            && ! $this->owner->hasGrant($user, OwnerConfirmationService::PASSWORD_SET);
    }

    /** ลิงก์ไปหน้ายืนยันตัว ทำเสร็จแล้วกลับมาที่ช่องตั้งรหัสผ่าน */
    public function confirmUrl(): string
    {
        return route('account.confirm', [
            'purpose' => OwnerConfirmationService::PASSWORD_SET,
            'back' => route('user.profile', [], false).'#nvm-pf-pw',
        ]);
    }

    /** ตั้งรหัสผ่านแรก แล้วแจ้งเจ้าของ — เรียกหลังตรวจ needsOwnerConfirm() แล้วเท่านั้น */
    public function setFirst(User $user, #[\SensitiveParameter] string $password): void
    {
        $this->owner->takeGrant($user, OwnerConfirmationService::PASSWORD_SET);

        $user->forceFill(['password' => Hash::make($password), 'password_is_random' => false])->save();

        $this->notice->send($user, 'ตั้งรหัสผ่านของบัญชีแล้ว', 'มีการตั้งรหัสผ่านให้บัญชีของคุณเป็นครั้งแรก');
    }
}
