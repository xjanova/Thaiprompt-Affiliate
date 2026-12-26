<?php

namespace App\Support;

/**
 * 📕 คู่มือการใช้งานแบบเก่า (/wiki และคู่มือผู้ขาย) — เจ้าของสั่งปิด 2026-12-26 เพราะมีห้องเรียนแล้ว
 *
 * เนื้อหายังอยู่ครบ เปิดคืนได้ด้วย USER_MANUAL_ENABLED=true (config classroom.user_manual_enabled)
 * ระหว่างที่ปิด: ลิงก์เก่าพาไปห้องเรียน (EnsureUserManualOpen) และน้อง Eve ไม่พูดถึงหน้าเหล่านี้
 *
 * คู่มือผู้ดูแลระบบ (admin.user-guide.index) ไม่อยู่ในสวิตช์นี้ เพราะห้องเรียนไม่มีบทเรียนของแอดมิน
 */
final class UserManual
{
    /** หน้าที่ปิดไปพร้อมกัน: เว็บ = ชื่อ route, แอป = ชื่อจอ */
    private const PAGES = [
        'web' => ['wiki.index', 'seller.user-guide.index'],
        'app' => ['wiki'],
    ];

    public static function enabled(): bool
    {
        return (bool) config('classroom.user_manual_enabled', false);
    }

    /** หน้านี้เป็นคู่มือที่ปิดอยู่หรือไม่ */
    public static function hides(string $page, string $platform = 'web'): bool
    {
        return ! self::enabled() && in_array($page, self::PAGES[$platform] ?? [], true);
    }
}
