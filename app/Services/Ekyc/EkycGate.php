<?php

namespace App\Services\Ekyc;

use App\Http\Middleware\EnsureEkycVerified;
use App\Models\Setting;

/**
 * 🪪 ตัวช่วยกลางของการยืนยันตัวตน (AI eKYC) — ตัดสินฝั่งเซิร์ฟเวอร์ ไม่ขึ้นกับช่องทาง (แอป / เว็บ / LINE)
 *
 * กฎเจ้าของระบบ (2026-12-23 "ผู้ซื้อและตลาดไทยพร้อม ไม่ต้อง eKYC ยกเว้นการถอน"):
 *   - ผู้ซื้อทุกช่องทาง และร้านตลาดไทยพร้อม: ไม่ต้องยืนยันตัวตน (เลิกด่านเดิมของ 2026-10-13 แล้ว ห้ามใส่กลับ)
 *   - ถอนเงินออกจากกระเป๋า: ทุกบทบาทต้องยืนยันตัวตนก่อน — ตรวจ User::isKycVerified() ที่เส้นถอนเงินโดยตรง ไม่ขึ้นกับสวิตช์นี้
 *   - ไรเดอร์ / สมัครร้าน e-commerce / ผู้ให้บริการ: ต้องยืนยันตัวตนก่อนเหมือนเดิม (middleware `ekyc.verified`, Rider, SellerPanelGate)
 *
 * สวิตช์รวมของด่านไรเดอร์ / ร้าน e-commerce / ผู้ให้บริการ: config('ekyc.enforce') (ปิดเป็นทางออกฉุกเฉินตอนบริการ AI ล่ม)
 *
 * สวิตช์ AI eKYC ในแอป (2026-12-25 เจ้าของสั่ง "ช่วงนี้ให้ skip ก่อน ให้ KYC ผ่านก็ทำทุกอย่างได้ แม้ถอนเงิน"):
 *   aiEnabled() อ่านจากหน้าแอดมิน การยืนยันตัวตน (KYC) — ไม่เคยตั้ง = ปิด
 *   ปิดอยู่ = ทุกคนส่งรูปบัตร + เซลฟี่ให้ทีมงานตรวจ ผ่านแล้วใช้ได้ทุกอย่าง (User::isKycVerified() ไม่สนว่าผ่านด้วยวิธีไหน)
 *   แอปรุ่นที่ติดตั้งแล้วพาไปหน้าส่งรูปแบบเดิมเองเมื่อ GET /ekyc/status ตอบ 404
 */
final class EkycGate
{
    /** คีย์ตั้งค่าในตาราง settings (กลุ่ม ekyc) */
    public const AI_SETTING = 'ekyc.ai_enabled';

    /** ข้อความตอนปิด AI eKYC (ชุดเดียวทั้งแอปและเว็บ) */
    public const MANUAL_MESSAGE = 'กรุณายืนยันตัวตนก่อนใช้งานส่วนนี้ ส่งรูปบัตรประชาชนกับเซลฟี่ให้ทีมงานตรวจ';

    /**
     * เปิดให้ยืนยันตัวตนด้วย AI ในแอปอยู่ไหม (แอดมินเปิดปิดได้ที่หน้า KYC · ไม่เคยตั้ง = ปิด)
     */
    public static function aiEnabled(): bool
    {
        return (bool) Setting::get(self::AI_SETTING, false);
    }

    /**
     * แอดมินเปิดหรือปิด AI eKYC
     */
    public static function setAiEnabled(bool $enabled): void
    {
        Setting::set(self::AI_SETTING, $enabled ? '1' : '0', 'boolean', 'ekyc');
    }

    /**
     * ข้อความชวนยืนยันตัวตนให้ตรงกับวิธีที่ใช้ได้ตอนนี้
     */
    public static function requiredMessage(): string
    {
        return self::aiEnabled() ? EnsureEkycVerified::MESSAGE : self::MANUAL_MESSAGE;
    }

    /**
     * เปิดบังคับยืนยันตัวตนอยู่ไหม (config/ekyc.php → enforce)
     */
    public static function enforced(): bool
    {
        return filter_var(config('ekyc.enforce', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * ลิงก์ดาวน์โหลดแอป Thai Prompt APP (หน้า /app/download)
     */
    public static function downloadUrl(): string
    {
        try {
            return route('app.download');
        } catch (\Throwable $e) {
            return url('/app/download');
        }
    }

    /**
     * ลิงก์ยืนยันตัวตนบนเว็บ (ส่งรูปบัตร + รูปคู่บัตร → แอดมินตรวจ) — ทางเลือกของคนที่ไม่มีแอป เช่น ผู้ใช้ iPhone
     *
     * ผลเท่ากับยืนยันในแอป (users.kyc_status = approved) ต่างกันที่ต้องรอแอดมินตรวจ
     */
    public static function webVerifyUrl(): string
    {
        return route('user.kyc.index');
    }

    /**
     * เปิดหน้าเว็บจาก iPhone/iPad ไหม (แอปมีเฉพาะ Android → ไม่ชวนโหลด APK ที่ติดตั้งไม่ได้)
     */
    public static function isIosBrowser(?string $userAgent): bool
    {
        return $userAgent !== null && preg_match('/iPhone|iPad|iPod/i', $userAgent) === 1;
    }
}
