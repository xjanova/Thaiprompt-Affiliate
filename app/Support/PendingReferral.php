<?php

namespace App\Support;

use App\Services\Auth\MobileAppLogin;
use Illuminate\Support\Facades\Session;

/**
 * รหัสผู้ชวนจากลิงก์เชิญที่ผู้สมัครเปิดล่าสุด — เก็บไว้ใน session จนกว่าจะสมัครเสร็จ
 *
 * ทำไมต้องมี (prod 2026-12-18): ผู้สมัครเปิดลิงก์ชวนในแอป LINE → กดล็อกอิน LINE ผ่านแล้ว
 * แต่กดปุ่ม LINE อีกรอบจากปุ่มที่ไม่มี ?ref (เช่น หน้าเข้าสู่ระบบ) → ปุ่มล็อกอินล้างรหัสทิ้ง
 * → ฟอร์มสมัครส่งรหัสว่าง → ไปอยู่ใต้ผู้แนะนำตั้งต้นแทนคนที่ชวนจริง
 *
 * กติกา:
 * - เปิดลิงก์ที่มี ?ref ทุกครั้ง → จำรหัสนั้น (ลิงก์ใหม่ทับลิงก์เก่า)
 * - ปุ่มสมัคร/ล็อกอินที่ไม่มี ?ref → ใช้รหัสที่จำไว้ ถ้ายังไม่หมดอายุ
 * - ลืมเมื่อ: เข้าสู่ระบบ/สมัครสำเร็จ (event Login), ออกจากระบบ (session ถูกล้าง), หรือเกิน TTL (30 นาที)
 *   กันรหัสค้างไปติดคนถัดไปที่ใช้เครื่องเดียวกัน (เหตุผลเดียวกับ fix 2026-12-16)
 */
class PendingReferral
{
    public const SESSION_KEY = 'pending_referral';

    /**
     * อายุรหัสที่จำไว้ (วินาที) — พอให้ล็อกอินซ้ำ/กรอกฟอร์มได้ (เคสจริง prod เปิดลิงก์ถึงสมัครเสร็จ 8 นาที)
     * แต่สั้นพอที่คนถัดไปบนเครื่องเดียวกันจะไม่ได้รหัสของคนที่เปิดลิงก์แล้วทิ้งไว้
     */
    public const TTL_SECONDS = 1800;

    /**
     * จำรหัสจากลิงก์เชิญ — รับเฉพาะรูปแบบรหัสที่ถูกต้อง ค่าอื่นไม่แตะของเดิม
     */
    public static function remember(mixed $code): void
    {
        $code = MobileAppLogin::referralCode($code);
        if ($code === null) {
            return;
        }

        Session::put(self::SESSION_KEY, ['code' => $code, 'at' => now()->timestamp]);
    }

    /**
     * รหัสที่จำไว้ (null = ไม่มี/หมดอายุ)
     */
    public static function get(): ?string
    {
        $data = Session::get(self::SESSION_KEY);
        if (! is_array($data) || ! is_string($data['code'] ?? null) || ! is_int($data['at'] ?? null)) {
            return null;
        }

        if (now()->timestamp - $data['at'] > self::TTL_SECONDS) {
            Session::forget(self::SESSION_KEY);

            return null;
        }

        return MobileAppLogin::referralCode($data['code']);
    }

    /**
     * รหัสจาก ?ref ของคำขอนี้ (และจำไว้) — ไม่มีก็ใช้รหัสที่จำไว้จากลิงก์ก่อนหน้า
     */
    public static function resolve(mixed $queryRef): ?string
    {
        $code = MobileAppLogin::referralCode($queryRef);
        if ($code !== null) {
            self::remember($code);

            return $code;
        }

        return self::get();
    }

    /**
     * ลืมรหัส (สมัคร/เข้าสู่ระบบสำเร็จ)
     */
    public static function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
