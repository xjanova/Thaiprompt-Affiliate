<?php

namespace App\Services\Ekyc;

/**
 * 🪪 ตัวช่วยกลางของการยืนยันตัวตน (AI eKYC) — ตัดสินฝั่งเซิร์ฟเวอร์ ไม่ขึ้นกับช่องทาง (แอป / เว็บ / LINE)
 *
 * กฎเจ้าของระบบ (2026-12-23 "ผู้ซื้อและตลาดสด ไม่ต้อง eKYC ยกเว้นการถอน"):
 *   - ผู้ซื้อทุกช่องทาง และร้านตลาดสด: ไม่ต้องยืนยันตัวตน (เลิกด่านเดิมของ 2026-10-13 แล้ว ห้ามใส่กลับ)
 *   - ถอนเงินออกจากกระเป๋า: ทุกบทบาทต้องยืนยันตัวตนก่อน — ตรวจ User::isKycVerified() ที่เส้นถอนเงินโดยตรง ไม่ขึ้นกับสวิตช์นี้
 *   - ไรเดอร์ / สมัครร้านออนไลน์ / ผู้ให้บริการ: ต้องยืนยันตัวตนก่อนเหมือนเดิม (middleware `ekyc.verified`, Rider, SellerPanelGate)
 *
 * สวิตช์รวมของด่านไรเดอร์ / ร้านออนไลน์ / ผู้ให้บริการ: config('ekyc.enforce') (ปิดเป็นทางออกฉุกเฉินตอนบริการ AI ล่ม)
 */
final class EkycGate
{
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
