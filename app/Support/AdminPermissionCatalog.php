<?php

namespace App\Support;

use App\Models\User;

/**
 * รายการสิทธิ์ที่โค้ดตรวจจริงด้วย hasPermission()
 *
 * ตาราง permissions มีสิทธิ์กว่า 200 รายการ แต่มีเพียงกลุ่มนี้ที่ติ๊กแล้วเปลี่ยนสิ่งที่แอดมินทำได้
 * หน้าจัดการสิทธิ์จึงแยกให้เห็นชัด ไม่ให้เข้าใจผิดว่าติ๊กออกแล้วกันได้
 *
 * ⚠️ เพิ่มจุดตรวจสิทธิ์ใหม่ในโค้ด → เพิ่มชื่อสิทธิ์ที่นี่ด้วย
 */
final class AdminPermissionCatalog
{
    /** สิทธิ์ที่มีผลจริงกับแอดมินธรรมดา: ชื่อ => [ป้าย, ทำอะไรได้] */
    public const ENFORCED = [
        'approve_withdrawals' => ['อนุมัติเงินออก', 'อนุมัติหรือปฏิเสธคำขอถอนเงิน สลิปเติมเงิน บัญชีรับเงิน และคำขอ VAT ของร้าน'],
        'view_all_wallets' => ['ดูกระเป๋าเงินทุกคน', 'เปิดรายการกระเป๋า ธุรกรรม และบันทึกของผู้ใช้ทุกคน'],
        'manage_wallets' => ['จัดการกระเป๋าในแอปแอดมิน', 'เปิดหน้ากระเป๋าเงินของผู้ใช้จากแอปแอดมิน'],
        'manage_wallet_settings' => ['ตั้งค่ากระเป๋าเงิน', 'แก้ค่าธรรมเนียม ขั้นต่ำ และกติกาของกระเป๋าเงิน'],
        'manage_payment_gateways' => ['ตั้งค่าช่องทางชำระเงิน', 'แก้คีย์ช่องทางรับเงินและการโอนเงินผ่านธนาคาร'],
        'manage_ai_bots' => ['จัดการบอท AI', 'เปิด ปิด และแก้บอทจากแอปแอดมิน'],
        'manage_ai_providers' => ['จัดการผู้ให้บริการ AI', 'แก้ผู้ให้บริการ AI จากแอปแอดมิน'],
        'manage_api_keys' => ['จัดการคลังคีย์ AI', 'เพิ่ม แก้ และลบคีย์ AI ของระบบดูดวงจากแอปแอดมิน'],
    ];

    /** สิทธิ์ที่โค้ดตรวจ แต่ยอมให้แอดมินทุกคนผ่านอยู่แล้ว (ติ๊กหรือไม่ติ๊กผลเท่ากัน) */
    public const ALWAYS_ADMIN = ['view_kyc_verifications', 'approve_kyc', 'manage_kyc'];

    public static function isEnforced(string $name): bool
    {
        return isset(self::ENFORCED[$name]);
    }

    /**
     * สิทธิ์ที่มีผลจริงซึ่งผู้ใช้คนนี้มีอยู่ตอนนี้ (รวมจากบทบาทและที่ให้รายคน)
     *
     * @return array<int, string>
     */
    public static function effectiveFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::ENFORCED), fn (string $name) => $user->hasPermission($name)));
    }
}
