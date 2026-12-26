<?php

namespace App\Support;

/**
 * 🧭 "อยากใช้ Thaiprompt ทำอะไร" ที่ผู้สมัครเลือกในหน้าสมัคร (2026-12-20)
 *
 * - user  = ผู้ใช้ทั่วไป (ซื้อของ สั่งอาหาร) → เข้าแดชบอร์ดตามเดิม
 * - shop  = ร้านค้า → สมัครเสร็จพาไปหน้ายื่นขอเปิดร้าน (user.seller-apply.index)
 * - rider = ไรเดอร์ → สมัครเสร็จพาไปหน้าใบสมัครไรเดอร์ (user.rider.register)
 *
 * ไม่ได้เก็บลงฐานข้อมูล — แค่บอกว่าหลังสมัครต้องพาไปหน้าไหนต่อ
 * (ร้านค้า/ไรเดอร์ยังต้องยื่นเอกสารและรอแอดมินอนุมัติตามระบบเดิมทุกอย่าง)
 * ฟอร์มสมัครส่งมาเป็นช่อง signup_intent · ปุ่ม LINE/Google/Facebook ส่งเป็น ?redirect= ที่ได้จาก nextStepPath()
 */
final class SignupIntent
{
    public const USER = 'user';

    public const SHOP = 'shop';

    public const RIDER = 'rider';

    public const ALL = [self::USER, self::SHOP, self::RIDER];

    /**
     * ค่าที่ใช้ได้ หรือ null ถ้าไม่ใช่ค่าที่รู้จัก (กันค่าขยะจาก query string)
     */
    public static function normalize(mixed $intent): ?string
    {
        return is_string($intent) && in_array($intent, self::ALL, true) ? $intent : null;
    }

    /**
     * path ภายในเว็บของขั้นต่อไปหลังสมัคร (ผู้ใช้ทั่วไป = null → ไปหน้าเริ่มต้นตามเดิม)
     */
    public static function nextStepPath(mixed $intent): ?string
    {
        return match (self::normalize($intent)) {
            self::SHOP => route('user.seller-apply.index', [], false),
            self::RIDER => route('user.rider.register', [], false),
            default => null,
        };
    }

    /**
     * ข้อความต้อนรับที่บอกขั้นต่อไปให้ชัด (แสดงเป็น flash success)
     */
    public static function welcomeMessage(mixed $intent): ?string
    {
        return match (self::normalize($intent)) {
            self::SHOP => 'สมัครสมาชิกสำเร็จ! ขั้นต่อไป: กรอกข้อมูลร้านค้า แล้วรอแอดมินอนุมัติ ก็เริ่มขายได้เลย',
            self::RIDER => 'สมัครสมาชิกสำเร็จ! ขั้นต่อไป: กรอกใบสมัครไรเดอร์และแนบเอกสาร แล้วรอทีมงานตรวจ',
            default => null,
        };
    }

    /**
     * path ของขั้นต่อไปทุกบทบาท — ให้หน้าสมัครใช้แนบไปกับปุ่ม LINE/Google (?redirect=)
     *
     * @return array<string, string>
     */
    public static function nextStepPaths(): array
    {
        $paths = [];
        foreach (self::ALL as $intent) {
            if ($path = self::nextStepPath($intent)) {
                $paths[$intent] = $path;
            }
        }

        return $paths;
    }
}
