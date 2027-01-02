<?php

namespace App\Services\Leadership;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\VendorStore;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * บิลที่ลูกค้าจ่ายแล้ว (ร้าน e-commerce + ตลาดไทยพร้อม) รายวัน รายอำเภอ และรายร้าน
 *
 * ยอดขายจริงของเขต นับทุกวิธีรับของ (คะแนนผู้จัดการเขตนับเฉพาะที่ไรเดอร์ส่งเสร็จ ดู ZoneManagerQualification): ลูกค้าจ่ายแล้ว ไม่ถูกยกเลิกหรือคืนเงิน · นับตามวันที่สั่ง
 * ยอดเงิน = ยอดของออเดอร์ตามที่แต่ละระบบเก็บ (ตลาดไทยพร้อมไม่รวมค่าส่ง)
 */
class ZoneSales
{
    /** ตารางออเดอร์ → [ช่องร้าน, ช่องสถานะ, สถานะจ่ายแล้ว, สถานะที่ไม่นับ] */
    private const TABLES = [
        'orders' => ['store_id', 'status', ['paid'], ['cancelled', 'refunded']],
        'fresh_market_orders' => ['seller_id', 'order_status', ['paid', 'released'], [FreshMarketOrder::STATUS_CANCELLED, FreshMarketOrder::STATUS_DELIVERY_FAILED]],
    ];

    /**
     * @param  array<int, string>|null  $codes  null = ทั้งประเทศ (รวมออเดอร์ที่ไม่รู้เขต)
     */
    private function paid(string $table, CarbonInterface $from, ?CarbonInterface $until = null, ?array $codes = null): Builder
    {
        [, $status, $paid, $dead] = self::TABLES[$table];

        return DB::table($table)->whereNull('deleted_at')
            ->whereIn('payment_status', $paid)->whereNotIn($status, $dead)
            ->where('created_at', '>=', $from)
            ->when($until, fn ($q) => $q->where('created_at', '<', $until))
            ->when($codes !== null, fn ($q) => $q->whereIn('zone_amp_code', $codes));
    }

    /**
     * รายวันย้อนหลัง วันที่ไม่มีบิลเป็นศูนย์ (วันนี้อยู่ท้าย)
     *
     * @param  array<int, string>|null  $codes
     * @return array<int, array{date: CarbonImmutable, bills: int, amount: float}>
     */
    public function daily(int $days, ?array $codes = null): array
    {
        $from = CarbonImmutable::today()->subDays($days - 1);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[$from->addDays($i)->toDateString()] = ['date' => $from->addDays($i), 'bills' => 0, 'amount' => 0.0];
        }
        if ($codes === []) {
            return array_values($out);
        }

        foreach (array_keys(self::TABLES) as $table) {
            $rows = $this->paid($table, $from, null, $codes)
                ->selectRaw('DATE(created_at) as d, COUNT(*) as n, SUM(total_amount) as amount')->groupBy('d')->get();
            foreach ($rows as $r) {
                if (isset($out[$r->d])) {
                    $out[$r->d]['bills'] += (int) $r->n;
                    $out[$r->d]['amount'] = round($out[$r->d]['amount'] + (float) $r->amount, 2);
                }
            }
        }

        return array_values($out);
    }

    /**
     * รวมช่วงล่าสุดเทียบช่วงก่อนหน้าที่ยาวเท่ากัน
     *
     * @param  array<int, string>|null  $codes
     * @return array{series: array<int, array{date: CarbonImmutable, bills: int, amount: float}>, bills: int, amount: float, prev_bills: int, prev_amount: float, today: array{bills: int, amount: float}}
     */
    public function compare(int $days, ?array $codes = null): array
    {
        $all = $this->daily($days * 2, $codes);
        [$before, $now] = [array_slice($all, 0, $days), array_slice($all, $days)];
        $today = end($now);

        return [
            'series' => $now,
            'bills' => (int) array_sum(array_column($now, 'bills')),
            'amount' => round(array_sum(array_column($now, 'amount')), 2),
            'prev_bills' => (int) array_sum(array_column($before, 'bills')),
            'prev_amount' => round(array_sum(array_column($before, 'amount')), 2),
            'today' => ['bills' => $today['bills'], 'amount' => $today['amount']],
        ];
    }

    /**
     * จำนวนบิลของแต่ละอำเภอตั้งแต่วันที่กำหนด
     *
     * @param  array<int, string>|null  $codes
     * @return array<string, int>
     */
    public function billsByDistrict(CarbonInterface $from, ?array $codes = null): array
    {
        $out = [];
        if ($codes === []) {
            return $out;
        }
        foreach (array_keys(self::TABLES) as $table) {
            $rows = $this->paid($table, $from, null, $codes)->whereNotNull('zone_amp_code')
                ->groupBy('zone_amp_code')->selectRaw('zone_amp_code, COUNT(*) as n')->pluck('n', 'zone_amp_code');
            foreach ($rows as $code => $n) {
                $out[(string) $code] = ($out[(string) $code] ?? 0) + (int) $n;
            }
        }

        return $out;
    }

    /**
     * ร้านที่เปิดขายในอำเภอเหล่านี้ พร้อมจำนวนบิล 30 วัน และวันที่มีบิลล่าสุดในช่วง 90 วัน (ไม่บอกยอดขายและเบอร์ของร้าน)
     *
     * @param  array<int, string>  $codes
     * @return Collection<int, array{type: string, type_label: string, id: int, name: string, code: string, since: \Carbon\Carbon|null, bills: int, last: CarbonImmutable|null}>
     */
    public function shops(array $codes): Collection
    {
        if ($codes === []) {
            return collect();
        }
        $month = CarbonImmutable::today()->subDays(29);
        $quarter = CarbonImmutable::today()->subDays(89);

        $stats = [];
        foreach (self::TABLES as $table => [$shop]) {
            $stats[$table] = $this->paid($table, $quarter, null, $codes)->groupBy($shop)
                ->selectRaw($shop.' as shop, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as n, MAX(created_at) as last', [$month])
                ->get()->keyBy('shop');
        }
        $row = function (string $type, string $label, string $table, $shop, string $name) use ($stats): array {
            $s = $stats[$table]->get($shop->id);

            return [
                'type' => $type, 'type_label' => $label, 'id' => (int) $shop->id, 'name' => $name ?: 'ร้านไม่มีชื่อ',
                'code' => (string) $shop->zone_amp_code, 'since' => $shop->created_at,
                'bills' => (int) ($s->n ?? 0), 'last' => isset($s->last) ? CarbonImmutable::parse($s->last) : null,
            ];
        };

        return collect()
            ->concat(FreshMarketSeller::query()->active()->whereIn('zone_amp_code', $codes)->get(['id', 'shop_name', 'zone_amp_code', 'created_at'])
                ->map(fn ($s) => $row('market', 'ตลาดไทยพร้อม', 'fresh_market_orders', $s, (string) $s->shop_name)))
            ->concat(VendorStore::query()->active()->whereIn('zone_amp_code', $codes)->get(['id', 'store_name', 'zone_amp_code', 'created_at'])
                ->map(fn ($s) => $row('store', 'e-commerce', 'orders', $s, (string) $s->store_name)));
    }

    /** เปลี่ยนแปลงกี่ % จากช่วงก่อน (null = ช่วงก่อนเป็นศูนย์ เทียบไม่ได้) */
    public static function change(float $now, float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }
}
