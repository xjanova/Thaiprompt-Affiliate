<?php

namespace App\Support;

use App\Models\VendorPackage;
use Throwable;

/**
 * 🏦 รับชำระเงินตรง (ลูกค้าโอนเข้าบัญชีร้านเอง) — เจ้าของสั่งยังไม่เปิดและให้ซ่อนไว้ก่อน 2026-12-29
 *
 * สวิตช์มีที่เดียว คือสิทธิ์ allow_direct_payment ของแพ็กเกจร้าน (vendor_packages)
 * ยังไม่มีแพ็กเกจไหนเปิด = เมนูร้าน หน้าชวนอัปเกรด บทเรียนในห้องเรียน และน้อง Eve ไม่พูดถึงเรื่องนี้
 * เปิดสิทธิ์ให้แพ็กเกจเมื่อไร ทุกจุดกลับมาเอง ไม่ต้องแก้โค้ด
 */
final class DirectPayment
{
    public const CLOSED_MESSAGE = 'ระบบรับชำระเงินตรงยังไม่เปิดให้ใช้งาน';

    /** หน้าเว็บของเรื่องนี้ (ชื่อ route) — ในแอปไม่มีจอของเรื่องนี้ */
    private const PAGES = ['seller.sms-gateway.index', 'seller.sms-gateway.devices', 'seller.sms-gateway.bank-accounts'];

    /** มีแพ็กเกจร้านที่ให้สิทธิ์นี้แล้วหรือยัง */
    public static function offered(): bool
    {
        try {
            return VendorPackage::where('allow_direct_payment', true)->exists();
        } catch (Throwable $e) {
            report($e);   // ฐานข้อมูลสะดุด = ไม่ชวนไปหน้าที่อาจใช้ไม่ได้

            return false;
        }
    }

    /**
     * หน้าที่ต้องซ่อนอยู่ตอนนี้ (ว่าง = เปิดแล้ว)
     *
     * @return array<int,string>
     */
    public static function hiddenPages(): array
    {
        return self::offered() ? [] : self::PAGES;
    }
}
