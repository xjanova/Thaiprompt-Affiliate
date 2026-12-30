<?php

namespace App\Services\Analytics;

use App\Support\Analytics\Period;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ร้านค้าออนไลน์ทั้งแพลตฟอร์ม มองลงไปถึงสินค้า หมวดหมู่ และลูกค้า
 *
 * ยอดขายรวมอยู่ที่ SalesBySource ('shop') ซึ่งรวมค่าส่ง · ที่นี่คิดเฉพาะค่าสินค้าหลังหักส่วนที่คืน ของออเดอร์ที่จ่ายแล้ว ลงวันที่ตามเวลาที่จ่าย
 */
class EcommerceAnalytics
{
    private const REFUNDED = "(CASE WHEN o.payment_status = 'refunded' THEN i.total ELSE LEAST(COALESCE(i.refunded_amount, 0), i.total) END)";

    private const SOLD = "(CASE WHEN o.payment_status = 'refunded' THEN 0 ELSE GREATEST(CAST(i.quantity AS SIGNED) - CAST(COALESCE(i.refunded_quantity, 0) AS SIGNED), 0) END)";

    /** @return Collection<int, object{product_id: int|null, name: string, quantity: int, net: float}> */
    public function topProducts(Period $period, int $limit = 10): Collection
    {
        return $this->items($period)->selectRaw('i.product_id, MAX(i.product_name) as name, SUM('.self::SOLD.') as quantity, SUM(i.total - '.self::REFUNDED.') as net')
            ->groupBy('i.product_id')->having('quantity', '>', 0)->orderByDesc('quantity')->orderByDesc('net')->limit($limit)->get()
            ->map(fn ($r) => (object) ['product_id' => $r->product_id, 'name' => (string) $r->name, 'quantity' => (int) $r->quantity, 'net' => round((float) $r->net, 2)]);
    }

    /** @return Collection<int, object{name: string, quantity: int, net: float, share: float}> */
    public function byCategory(Period $period): Collection
    {
        $rows = $this->items($period)->leftJoin('products as p', 'p.id', '=', 'i.product_id')->leftJoin('product_categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw("COALESCE(c.id, 0) as category, MAX(COALESCE(c.name, 'ไม่ระบุหมวด')) as name, SUM(".self::SOLD.') as quantity, SUM(i.total - '.self::REFUNDED.') as net')
            ->groupBy('category')->having('net', '>', 0)->orderByDesc('net')->get();
        $all = max(0.01, (float) $rows->sum('net'));

        return $rows->map(fn ($r) => (object) ['name' => (string) $r->name, 'quantity' => (int) $r->quantity, 'net' => round((float) $r->net, 2), 'share' => round((float) $r->net / $all * 100, 1)]);
    }

    /** จำนวนชิ้นที่ขายได้จริง */
    public function itemsSold(Period $period, bool $previous = false): int
    {
        return (int) $this->items($period, $previous)->selectRaw('COALESCE(SUM('.self::SOLD.'), 0) as sold')->value('sold');
    }

    /**
     * ลูกค้าที่จ่ายเงินในช่วงนี้ · ลูกค้าเก่า = เคยจ่ายเงินมาก่อนช่วงนี้
     *
     * @return array{all: int, new: int, returning: int, twice: int, returning_rate: float|null}
     */
    public function customers(Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $row = DB::query()->fromSub($this->kept()->selectRaw('user_id, MIN(COALESCE(paid_at, created_at)) as first, SUM(COALESCE(paid_at, created_at) >= ?) as orders', [$from])
            ->whereRaw('COALESCE(paid_at, created_at) <= ?', [$to])->groupBy('user_id'), 'b')->where('orders', '>', 0)
            ->selectRaw('COUNT(*) as buyers, COALESCE(SUM(first >= ?), 0) as fresh, COALESCE(SUM(orders > 1), 0) as twice', [$from])->first();
        $all = (int) $row->buyers;

        return [
            'all' => $all, 'new' => (int) $row->fresh, 'returning' => $all - (int) $row->fresh, 'twice' => (int) $row->twice,
            'returning_rate' => $all > 0 ? round(($all - (int) $row->fresh) / $all * 100, 1) : null,
        ];
    }

    /**
     * ออเดอร์ที่สั่งเข้ามาในช่วงนี้ แยกตามสถานะตอนนี้ (นับตามวันที่สั่ง รวมที่ยังไม่จ่าย)
     *
     * @return array<string, int>
     */
    public function placed(Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];

        return DB::table('orders')->whereNull('deleted_at')->whereBetween('created_at', [$from, $to])->selectRaw('status, COUNT(*) as orders')
            ->groupBy('status')->orderByDesc('orders')->pluck('orders', 'status')->map(fn ($n) => (int) $n)->all();
    }

    private function items(Period $period, bool $previous = false): Builder
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];

        return DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->whereNull('o.deleted_at')->whereIn('o.payment_status', ['paid', 'refunded'])
            ->whereRaw('COALESCE(o.paid_at, o.created_at) BETWEEN ? AND ?', [$from, $to]);
    }

    /** ออเดอร์ที่จ่ายแล้วและไม่ได้คืนเต็มจำนวน */
    private function kept(): Builder
    {
        return DB::table('orders')->whereNull('deleted_at')->where('payment_status', 'paid')->whereColumn('total_amount', '>', DB::raw('COALESCE(refunded_amount, 0)'));
    }
}
