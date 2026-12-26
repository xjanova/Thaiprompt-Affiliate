<?php

namespace App\Services\Refunds;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * กติกาว่าใครคืนเงินได้เมื่อไร (ค่าตั้งใน settings — แอดมินปรับได้ ไม่ต้อง deploy)
 *
 * - แอดมิน: คืนได้ทุกช่วง (รวมคืนค่าส่งที่แพลตฟอร์มรับภาระ)
 * - ร้าน: คืนเองได้ "ก่อนปล่อยเงินให้ร้าน" เสมอ · หลังปล่อยเงิน = ได้ภายใน refunds.seller_direct_window_hours ชั่วโมง
 *         (ค่าเริ่มต้น 0 = ไม่ได้ → ระบบสร้างคำขอให้แอดมินอนุมัติแทน)
 * - ผู้ซื้อ: ยื่นคำขอได้ภายใน refunds.buyer_request_days วันหลังได้รับของ/ออเดอร์เสร็จ (ค่าเริ่มต้น 7) — อนุมัติเองไม่ได้
 */
class RefundPolicy
{
    public const SETTING_SELLER_WINDOW_HOURS = 'refunds.seller_direct_window_hours';

    public const SETTING_BUYER_REQUEST_DAYS = 'refunds.buyer_request_days';

    public function sellerWindowHours(): int
    {
        try {
            return max(0, (int) Setting::get(self::SETTING_SELLER_WINDOW_HOURS, 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function buyerRequestDays(): int
    {
        try {
            return max(1, (int) Setting::get(self::SETTING_BUYER_REQUEST_DAYS, 7));
        } catch (\Throwable $e) {
            return 7;
        }
    }

    /**
     * ร้านคืนเงินเองได้ไหมหลังปล่อยเงินแล้ว (นับจากเวลาปล่อยเงิน)
     */
    public function sellerMayRefundAfterRelease(?CarbonInterface $releasedAt): bool
    {
        $hours = $this->sellerWindowHours();

        if ($hours <= 0 || $releasedAt === null) {
            return false;
        }

        return now()->lessThanOrEqualTo($releasedAt->copy()->addHours($hours));
    }

    /**
     * ผู้ซื้อยังยื่นคำขอคืนเงินได้ไหม (นับจากเวลาได้รับของ/ออเดอร์เสร็จ — ยังไม่ได้รับของ = ได้)
     */
    public function buyerMayRequest(?CarbonInterface $deliveredAt): bool
    {
        if ($deliveredAt === null) {
            return true;
        }

        return now()->lessThanOrEqualTo($deliveredAt->copy()->addDays($this->buyerRequestDays()));
    }
}
