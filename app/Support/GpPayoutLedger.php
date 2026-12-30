<?php

namespace App\Support;

use App\Models\GpSplitPayout;
use App\Models\RiderFeeSplitPayout;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ส่วนแบ่งรวมทุกแหล่ง — ออเดอร์ร้านค้า (gp_split_payouts) + ออเดอร์อาหาร/ตลาดไทยพร้อม (fresh_market_gp_split_payouts)
 * + ค่าเที่ยวไรเดอร์ ค่าหิ้ว (เจ้าของสั่ง 2026-12-25) และ GP ค่างานบริการที่จ่ายผ่านระบบ (rider_fee_split_payouts)
 *
 * (2026-12-23) เดิมหน้าสมาชิก แดชบอร์ดแอดมิน ประวัติ และ CSV อ่านแค่ gp_split_payouts → เงิน GP จากออเดอร์อาหาร
 * เข้ากระเป๋าแล้วแต่ไม่ขึ้นในรายงาน · หน้าอ่านยอดทุกหน้าต้องใช้คลาสนี้ ห้าม GpSplitPayout::query() ตรง ๆ
 * (ฝั่งจ่ายเงิน/ดึงคืนใน GpSplitService ยังเขียนตารางของตัวเองตามเดิม — คลาสนี้อ่านอย่างเดียว)
 *
 * แถวที่ได้เป็นโมเดล GpSplitPayout + คอลัมน์เพิ่ม:
 *   source         shop | food | trip (ค่าเที่ยวไรเดอร์) | errand (ค่าหิ้ว) | service (GP ค่างานบริการ)
 *   order_id       id ออเดอร์ร้านค้า (แถวอื่น = null)
 *   food_order_id  id ออเดอร์อาหาร (แถวอื่น = null)
 *   fee_source_id  id งานไรเดอร์ (trip) ใบฝากซื้อ (errand) หรือ escrow_payments (service) · fee_order_number เลขที่จำไว้ตอนแบ่ง
 * gp_amount ของ trip/errand = ยอดที่นำมาแบ่ง (ครึ่งหนึ่งของส่วนที่ระบบหัก) ไม่ใช่ GP (service = GP เต็มก้อน)
 * ⚠️ id ซ้ำข้ามแหล่งได้ — ห้ามใช้ id อย่างเดียวเป็นตัวชี้แถว
 */
final class GpPayoutLedger
{
    public const SOURCE_SHOP = 'shop';

    public const SOURCE_FOOD = 'food';

    public const SOURCE_TRIP = RiderFeeSplitPayout::SOURCE_TRIP;

    public const SOURCE_ERRAND = RiderFeeSplitPayout::SOURCE_ERRAND;

    public const SOURCE_SERVICE = RiderFeeSplitPayout::SOURCE_SERVICE;

    /** นับรายการไม่ซ้ำข้ามแหล่ง (ออเดอร์ที่ถูกลบแล้ว id เป็น null = ไม่นับ) — ออเดอร์ที่ไรเดอร์ส่งนับ 2: ตัวออเดอร์ + ค่าเที่ยว */
    public const DISTINCT_ORDER_SQL = "COUNT(DISTINCT CONCAT(source, ':', COALESCE(order_id, food_order_id, fee_source_id)))";

    private const COLUMNS = ['id', 'role', 'level', 'user_id', 'mlm_member_id', 'percentage', 'gp_amount', 'amount', 'status', 'note', 'created_at'];

    /**
     * @param  \Closure(Builder, string): mixed|null  $scope  เงื่อนไขที่ใส่ในแต่ละตารางก่อนรวม (ใช้ index ของตารางได้)
     * @param  string|null  $only  หนึ่งใน sourceLabels() = อ่านแหล่งเดียว
     */
    public static function query(?\Closure $scope = null, ?string $only = null): EloquentBuilder
    {
        $from = null;
        foreach ($only !== null && isset(self::sourceLabels()[$only]) ? [$only] : array_keys(self::sourceLabels()) as $source) {
            $part = self::source($source)->addSelect(self::COLUMNS);
            if ($scope) {
                $scope($part, $source);
            }
            $from = $from ? $from->unionAll($part) : $part;
        }

        return GpSplitPayout::query()->fromSub($from, 'gp_split_payouts');
    }

    /**
     * ตารางของแหล่งหนึ่งพร้อมคอลัมน์ที่บอกว่าแถวมาจากไหน (ทุกแหล่งต้องมีคอลัมน์เท่ากันและเรียงเหมือนกัน เพราะเอาไป UNION)
     */
    private static function source(string $source): Builder
    {
        return match ($source) {
            self::SOURCE_SHOP => DB::table('gp_split_payouts')
                ->selectRaw("'shop' as source, order_id, NULL as food_order_id, NULL as fee_source_id, NULL as fee_order_number, reversed_at"),
            self::SOURCE_FOOD => DB::table('fresh_market_gp_split_payouts')
                ->selectRaw("'food' as source, NULL as order_id, fresh_market_order_id as food_order_id, NULL as fee_source_id, NULL as fee_order_number, NULL as reversed_at"),
            self::SOURCE_TRIP, self::SOURCE_ERRAND, self::SOURCE_SERVICE => DB::table('rider_fee_split_payouts')
                ->selectRaw("'{$source}' as source, NULL as order_id, NULL as food_order_id, source_id as fee_source_id, order_number as fee_order_number, NULL as reversed_at")
                ->where('source_type', $source),
        };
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
            self::SOURCE_TRIP => 'ค่าเที่ยวไรเดอร์',
            self::SOURCE_ERRAND => 'ค่าหิ้ว',
            self::SOURCE_SERVICE => 'งานบริการ',
        ];
    }
}
