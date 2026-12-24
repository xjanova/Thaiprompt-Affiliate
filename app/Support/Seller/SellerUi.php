<?php

namespace App\Support\Seller;

use App\Models\EarningsLedger;

/**
 * ตัวช่วยแสดงผลของหน้าผู้ขายธีม V4 (สีสถานะ / ป้ายภาษาไทย)
 *
 * สีทั้งหมดเป็น CSS variable พร้อมค่า fallback — ธีม V4 เปลี่ยนสีได้จากที่เดียว
 * ห้ามใส่สี hex ตรงๆ ในหน้า view ให้เรียกผ่านคลาสนี้แทน
 */
final class SellerUi
{
    public const OK = 'var(--tp-ok, #5aa07e)';

    public const BAD = 'var(--tp-bad, #d9534f)';

    public const WARN = 'var(--tp-warn, #e0a52e)';

    public const INFO = 'var(--tp-info, #5689b8)';

    public const VIOLET = 'var(--tp-violet, #8b6bb8)';

    public const MUTED = 'var(--ink2)';

    public const GOLD = 'var(--deep1)';

    /** สีเริ่มต้นของหน้าร้าน (ค่าในช่อง input type=color ต้องเป็น hex จริง — เก็บไว้ที่นี่ที่เดียว) */
    public const STORE_PRIMARY_DEFAULT = '#6366f1';

    public const STORE_SECONDARY_DEFAULT = '#8b5cf6';

    /**
     * ค่าสีหน้าร้านที่ปลอดภัยสำหรับ input type=color (#rrggbb เท่านั้น ไม่งั้นใช้ค่าเริ่มต้น)
     */
    public static function colorOr(?string $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $default;
    }

    /**
     * สีตามสถานะออเดอร์/รายการสินค้า
     */
    public static function orderStatusColor(?string $status): string
    {
        return match ($status) {
            'pending' => self::WARN,
            'paid' => self::INFO,
            'processing' => self::INFO,
            'shipped' => self::VIOLET,
            'delivered', 'completed' => self::OK,
            'cancelled', 'refunded' => self::BAD,
            default => self::MUTED,
        };
    }

    /**
     * โทนชิปสถานะออเดอร์สำหรับธีมโนวา (คลาส nvm-chip--{tone}) — คู่กับ orderStatusColor() ของธีม V4
     *
     * @return string ok|warn|bad|info|gold|muted
     */
    public static function orderTone(?string $status): string
    {
        return match ($status) {
            'pending' => 'warn',
            'paid', 'processing' => 'info',
            'shipped' => 'gold',
            'delivered', 'completed' => 'ok',
            'cancelled', 'refunded' => 'bad',
            default => 'muted',
        };
    }

    /**
     * ป้ายสถานะของรายการสินค้าในออเดอร์ (order_items.status)
     */
    public static function itemStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'รอดำเนินการ',
            'processing' => 'กำลังเตรียมสินค้า',
            'shipped' => 'จัดส่งแล้ว',
            'delivered' => 'ส่งถึงแล้ว',
            'completed' => 'สำเร็จ',
            'cancelled' => 'ยกเลิก',
            'refunded' => 'คืนเงิน',
            default => (string) $status,
        };
    }

    /**
     * สีตามสถานะรายได้ (earnings_ledger.status)
     */
    public static function earningStatusColor(?string $status): string
    {
        return match ($status) {
            'pending' => self::WARN,
            'available', 'processing' => self::INFO,
            'paid' => self::OK,
            'held' => self::VIOLET,
            'cancelled' => self::BAD,
            default => self::MUTED,
        };
    }

    /**
     * สีตามสถานะงานไรเดอร์ (rider_jobs.status)
     */
    public static function riderStatusColor(?string $status): string
    {
        return match ($status) {
            'not_requested', 'pending', 'awaiting_release' => self::WARN,
            'accepted', 'picking_up', 'picked_up', 'delivering' => self::INFO,
            'delivered', 'completed' => self::OK,
            'cancelled', 'failed' => self::BAD,
            default => self::MUTED,
        };
    }

    /**
     * ส่วนที่หักจากแถวรายได้ (ยอดขาย − total = ร้านได้สุทธิ เสมอ)
     *
     * other = ทุกอย่างที่ไม่ใช่ GP/VAT/ค่าแนะนำ (โบนัสไรเดอร์ ค่าส่งที่ร้านออก คูปองของร้าน หนี้ที่หัก) — เดิมไม่แสดงที่ไหนเลยในหน้าร้าน
     *
     * @return array{other: float, other_label: string, total: float}
     */
    public static function earningDeductions(EarningsLedger $row): array
    {
        $breakdown = is_array($row->breakdown) ? $row->breakdown : [];
        $rider = is_array($breakdown['rider_costs'] ?? null) ? $breakdown['rider_costs'] : [];
        $calc = is_array($breakdown['calculations'] ?? null) ? $breakdown['calculations'] : [];
        $other = round((float) $row->other_deductions + (float) $row->debt_deduction, 2);

        $parts = $other <= 0 ? [] : array_keys(array_filter([
            'โบนัสไรเดอร์' => (float) ($rider['rider_bonus'] ?? 0) > 0,
            'ค่าส่งที่ร้านออก' => (float) ($rider['delivery_subsidy'] ?? 0) > 0,
            'คูปองร้าน' => (float) ($rider['store_shipping_discount'] ?? 0) > 0 || (float) ($calc['store_discount_deduction'] ?? 0) > 0,
            'หักหนี้' => (float) $row->debt_deduction > 0,
        ]));

        return [
            'other' => $other,
            'other_label' => implode(' · ', $parts),
            'total' => round((float) $row->platform_fee + (float) $row->vat_amount + (float) $row->mlm_commission + $other, 2),
        ];
    }

    /**
     * สไตล์ inline ของ pill สีตามสถานะ (ข้อความสี + พื้นอ่อน)
     */
    public static function pill(string $color): string
    {
        return 'color:'.$color.'; background:color-mix(in srgb, '.$color.' 16%, transparent);';
    }
}
