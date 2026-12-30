<?php

namespace App\Services\Analytics;

use App\Models\ServiceBooking;
use App\Support\Analytics\Period;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ผลงานของบริการเรียกช่าง — ลูกค้าเรียกแล้วได้คนไหม และรอนานแค่ไหน
 *
 *  - นับตามวันที่ลูกค้าเรียก · งานที่ยังหาคนอยู่ไม่เอามาคิดเป็น "หาคนไม่ได้"
 *  - ได้คนรับ = มีเวลารับงาน แม้ภายหลังจะยกเลิก · เวลารอนับจากเริ่มหาคนรอบล่าสุด
 *  - เงินอยู่ที่ SalesBySource ('service') และ PlatformIncome ไม่คิดซ้ำที่นี่
 */
class ServiceJobs
{
    /** กำลังหาคนหรือรอคำตอบอยู่ ยังสรุปไม่ได้ */
    private const SEARCHING = "('pending', 'paid', 'notifying_provider', 'waiting_provider', 'provider_rejected')";

    /** งานน้อยกว่านี้ยังไม่พอบอกว่าอาชีพนั้นขาดคน */
    public const MIN_CALLS = 5;

    /** หาคนได้ต่ำกว่านี้ถือว่าขาดคน (%) */
    public const LOW_MATCH = 70.0;

    /**
     * @return array{calls: int, searching: int, matched: int, unmatched: int, match_rate: float|null, completed: int, cancelled_after: int, wait: float|null, rating: float|null, rated: int, agreed: float, buckets: array<string, int>, statuses: array<string, int>}
     */
    public function totals(Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $row = $this->calls($from, $to)->selectRaw(self::counts().', AVG(CASE WHEN provider_accepted_at >= COALESCE(search_started_at, created_at) THEN TIMESTAMPDIFF(SECOND, COALESCE(search_started_at, created_at), provider_accepted_at) END) / 60 as wait,
            COALESCE(SUM(status = \'cancelled\' AND provider_accepted_at IS NOT NULL), 0) as cancelled_after, AVG(rating) as rating, COUNT(rating) as rated,
            COALESCE(SUM(CASE WHEN status = \'completed\' THEN agreed_price END), 0) as agreed')->first();

        $buckets = array_map(fn () => 0, $period->buckets($previous));
        foreach ($this->calls($from, $to)->selectRaw($period->bucketSql('created_at').' as bucket, COUNT(*) as calls')->groupBy('bucket')->pluck('calls', 'bucket') as $key => $count) {
            if (isset($buckets[$key])) {
                $buckets[$key] = (int) $count;
            }
        }

        return $this->rates($row) + [
            'cancelled_after' => (int) $row->cancelled_after,
            'wait' => $row->wait === null ? null : round((float) $row->wait, 1),
            'rating' => $row->rating === null ? null : round((float) $row->rating, 2),
            'rated' => (int) $row->rated,
            'agreed' => round((float) $row->agreed, 2),
            'buckets' => $buckets,
            'statuses' => $this->calls($from, $to)->selectRaw('status, COUNT(*) as calls')->groupBy('status')->orderByDesc('calls')->pluck('calls', 'status')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /**
     * แยกตามอาชีพ เรียงจากที่ถูกเรียกมากสุด
     *
     * @return Collection<int, object{name: string, calls: int, matched: int, unmatched: int, match_rate: float|null, completed: int}>
     */
    public function byTrade(Period $period, int $limit = 12): Collection
    {
        return $this->calls($period->from, $period->to, 'b')->leftJoin('services as s', 's.id', '=', 'b.service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', DB::raw('COALESCE(b.category_id, s.category_id)'))
            ->selectRaw('COALESCE(c.id, 0) as trade, MAX(COALESCE(c.name, s.name, \'ไม่ระบุ\')) as name, '.self::counts('b.'))
            ->groupBy('trade')->orderByDesc('calls')->limit($limit)->get()
            ->map(fn ($row) => (object) (['name' => (string) $row->name] + $this->rates($row)));
    }

    /** สูตรนับชุดเดียว ใช้ทั้งยอดรวมและแยกอาชีพ */
    private static function counts(string $t = ''): string
    {
        return "COUNT(*) as calls, COALESCE(SUM({$t}provider_accepted_at IS NOT NULL), 0) as matched,
            COALESCE(SUM({$t}provider_accepted_at IS NULL AND {$t}status IN ".self::SEARCHING."), 0) as searching,
            COALESCE(SUM({$t}status = 'completed'), 0) as completed";
    }

    /** @return array{calls: int, searching: int, matched: int, unmatched: int, match_rate: float|null, completed: int} */
    private function rates(object $row): array
    {
        $settled = (int) $row->calls - (int) $row->searching;

        return [
            'calls' => (int) $row->calls, 'searching' => (int) $row->searching, 'matched' => (int) $row->matched,
            'unmatched' => max(0, $settled - (int) $row->matched),
            'match_rate' => $settled > 0 ? round(min($settled, (int) $row->matched) / $settled * 100, 1) : null,
            'completed' => (int) $row->completed,
        ];
    }

    private function calls($from, $to, string $as = 'service_bookings')
    {
        return DB::table('service_bookings as '.$as)->whereNull($as.'.deleted_at')->whereBetween($as.'.created_at', [$from, $to]);
    }

    /** ชื่อสถานะบนหน้าสถิติ */
    public static function statusLabel(string $status): string
    {
        return (new ServiceBooking)->forceFill(['status' => $status])->status_text;
    }
}
