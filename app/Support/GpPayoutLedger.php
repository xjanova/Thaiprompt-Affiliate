<?php

namespace App\Support;

use App\Models\GpSplitPayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ส่วนแบ่ง GP รวมสองแหล่ง — ออเดอร์ร้านค้า (gp_split_payouts) + ออเดอร์อาหาร/ตลาดไทยพร้อม (fresh_market_gp_split_payouts)
 *
 * (2026-12-23) เดิมหน้าสมาชิก แดชบอร์ดแอดมิน ประวัติ และ CSV อ่านแค่ gp_split_payouts → เงิน GP จากออเดอร์อาหาร
 * เข้ากระเป๋าแล้วแต่ไม่ขึ้นในรายงาน · หน้าอ่านยอดทุกหน้าต้องใช้คลาสนี้ ห้าม GpSplitPayout::query() ตรง ๆ
 * (ฝั่งจ่ายเงิน/ดึงคืนใน GpSplitService ยังเขียนตารางของตัวเองตามเดิม — คลาสนี้อ่านอย่างเดียว)
 *
 * แถวที่ได้เป็นโมเดล GpSplitPayout + คอลัมน์เพิ่ม:
 *   source         shop | food
 *   order_id       id ออเดอร์ร้านค้า (แถวอาหาร = null)
 *   food_order_id  id ออเดอร์อาหาร (แถวร้านค้า = null)
 * ⚠️ id ซ้ำข้ามแหล่งได้ — ห้ามใช้ id อย่างเดียวเป็นตัวชี้แถว
 */
final class GpPayoutLedger
{
    public const SOURCE_SHOP = 'shop';

    public const SOURCE_FOOD = 'food';

    /** นับออเดอร์ไม่ซ้ำข้ามสองแหล่ง (ออเดอร์ที่ถูกลบแล้ว id เป็น null = ไม่นับ เหมือนเดิม) */
    public const DISTINCT_ORDER_SQL = "COUNT(DISTINCT CONCAT(source, ':', COALESCE(order_id, food_order_id)))";

    private const COLUMNS = ['id', 'role', 'level', 'user_id', 'mlm_member_id', 'percentage', 'gp_amount', 'amount', 'status', 'note', 'created_at'];

    /**
     * @param  \Closure(\Illuminate\Database\Query\Builder, string): mixed|null  $scope  เงื่อนไขที่ใส่ในแต่ละตารางก่อนรวม (ใช้ index ของตารางได้)
     * @param  string|null  $only  shop | food = อ่านแหล่งเดียว
     */
    public static function query(?\Closure $scope = null, ?string $only = null): Builder
    {
        $shop = DB::table('gp_split_payouts')
            ->selectRaw("'shop' as source, order_id, NULL as food_order_id, reversed_at")
            ->addSelect(self::COLUMNS);
        $food = DB::table('fresh_market_gp_split_payouts')
            ->selectRaw("'food' as source, NULL as order_id, fresh_market_order_id as food_order_id, NULL as reversed_at")
            ->addSelect(self::COLUMNS);

        if ($scope) {
            $scope($shop, self::SOURCE_SHOP);
            $scope($food, self::SOURCE_FOOD);
        }

        $from = match ($only) {
            self::SOURCE_SHOP => $shop,
            self::SOURCE_FOOD => $food,
            default => $shop->unionAll($food),
        };

        return GpSplitPayout::query()->fromSub($from, 'gp_split_payouts');
    }

    /**
     * ชื่อแหล่งภาษาไทย (ตัวกรอง/ป้าย/CSV)
     *
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            self::SOURCE_SHOP => 'ร้านค้า',
            self::SOURCE_FOOD => 'อาหาร',
        ];
    }
}
