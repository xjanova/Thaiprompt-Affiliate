<?php

namespace App\Support\Seller;

use App\Models\VendorStore;
use App\Services\Classroom\ClassroomLiveText;
use Illuminate\Support\Str;

/**
 * 📜 ข้อตกลงผู้ขาย (ร้าน e-commerce) — ที่เดียวของทั้งหน้าเว็บ บทเรียนในห้องเรียน และการบันทึกการยอมรับ
 *
 * - เนื้อหาอยู่ที่ resources/legal/seller-agreement.md · ตัวเลขเป็น [[...]] เติมจากค่าที่ระบบใช้จริง (ClassroomLiveText)
 * - แก้ความหมายของข้อตกลงเมื่อไร ต้องเปลี่ยน VERSION ด้วย → ทุกร้านจะเห็นการ์ดให้อ่านและยอมรับฉบับใหม่
 */
class SellerAgreement
{
    /** ฉบับที่ใช้อยู่ (วันที่เริ่มใช้) */
    public const VERSION = '2026-12-27';

    /** เครื่องหมายในบทเรียนที่ถูกแทนด้วยเนื้อหาข้อตกลงทั้งฉบับ */
    public const TOKEN = '[[seller.agreement]]';

    /**
     * ข้อความต้นฉบับ (ยังไม่เติมค่าจริง)
     */
    public static function markdown(): string
    {
        return (string) file_get_contents(resource_path('legal/seller-agreement.md'));
    }

    /**
     * เนื้อหาพร้อมแสดงบนเว็บ
     */
    public static function html(): string
    {
        return (string) Str::markdown(app(ClassroomLiveText::class)->fill(self::markdown()), [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    public static function acceptedBy(?VendorStore $store): bool
    {
        return $store !== null && $store->seller_terms_version === self::VERSION;
    }

    /**
     * บันทึกว่าเจ้าของร้านยอมรับฉบับปัจจุบัน (กดซ้ำไม่เปลี่ยนเวลาที่ยอมรับครั้งแรก)
     *
     * เขียนผ่าน forceFill เพราะสองช่องนี้ไม่อยู่ใน $fillable โดยตั้งใจ — ห้ามแก้จากฟอร์มตั้งค่าร้าน
     */
    public static function recordAcceptance(VendorStore $store): void
    {
        if (self::acceptedBy($store)) {
            return;
        }

        $store->forceFill([
            'seller_terms_version' => self::VERSION,
            'seller_terms_accepted_at' => now(),
        ])->save();
    }
}
