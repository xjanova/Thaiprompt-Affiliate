<?php

namespace App\Services\Analytics;

use App\Models\User;
use App\Support\Analytics\Period;
use Illuminate\Support\Facades\Cache;

/**
 * ข้อมูลทั้งหน้าภาพรวมแพลตฟอร์ม — หน้าเว็บ ไฟล์ CSV และ Excel อ่านจากที่นี่ที่เดียว ตัวเลขจึงตรงกันเสมอ
 */
class PlatformOverview
{
    /** คำนวณใหม่ทุกกี่นาที (หน้าบอกเวลาที่คำนวณไว้ให้เห็น) */
    private const CACHE_MINUTES = 5;

    public function __construct(
        private readonly SalesBySource $sales,
        private readonly PlatformIncome $income,
        private readonly PlatformInsights $insights,
    ) {}

    /** @return array<string, mixed> */
    public function get(Period $period): array
    {
        return Cache::remember('analytics:platform-overview:v2:'.$period->cacheKey(), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->build($period));
    }

    /** @return array<string, mixed> */
    private function build(Period $period): array
    {
        $now = $this->sales->totals($period);
        $before = $this->sales->totals($period, true);
        $income = $this->income->totals($period);
        $incomeBefore = $this->income->totals($period, true);
        $members = fn ($from, $to) => User::whereBetween('created_at', [$from, $to]);

        $metric = fn (string $label, float|int|null $value, float|int|null $previous, string $format, bool $upIsGood = true, ?string $note = null) => [
            'label' => $label, 'value' => $value, 'previous' => $previous, 'format' => $format, 'up_is_good' => $upIsGood, 'note' => $note,
            'change' => $value === null || $previous === null ? null : Period::change((float) $value, (float) $previous),
        ];
        $average = fn (array $sum) => $sum['orders'] > 0 ? round($sum['net'] / $sum['orders'], 2) : 0.0;

        $sources = [];
        foreach (SalesBySource::SOURCES as $key => $info) {
            $sum = $now['sources'][$key];
            $sources[] = [
                'key' => $key, 'label' => $info['label'], 'icon' => $info['icon'], 'route' => $info['route'],
                'net' => $sum['net'], 'orders' => $sum['orders'], 'refunded' => $sum['refunded'],
                'previous' => $before['sources'][$key]['net'],
                'change' => Period::change($sum['net'], $before['sources'][$key]['net']),
                'share' => $now['net'] > 0 ? round($sum['net'] / $now['net'] * 100, 1) : 0.0,
                'failed' => in_array($key, $now['failed'], true),
            ];
        }
        usort($sources, fn ($a, $b) => $b['net'] <=> $a['net']);

        // กราฟ: ช่วงก่อนวางทับจุดต่อจุด (วันแรกกับวันแรก)
        $line = fn (array $buckets, string $field) => array_map(fn ($b) => round((float) $b[$field], 2), array_values($buckets));

        return [
            'metrics' => [
                'sales' => $metric('ยอดขายทั้งแพลตฟอร์ม', $now['net'], $before['net'], 'baht', note: 'เงินที่ลูกค้าจ่ายจริง หักที่คืนแล้ว'),
                'income' => $metric('รายได้ไทยพร้อม', $income['revenue'], $incomeBefore['revenue'], 'baht', note: 'เฉพาะส่วนที่เป็นของแพลตฟอร์ม'),
                'net' => $metric('คงเหลือหลังจ่ายส่วนแบ่ง', $income['net'], $incomeBefore['net'], 'baht', note: 'ยังไม่หักค่าเซิร์ฟเวอร์และภาษี'),
                'orders' => $metric('ออเดอร์ที่จ่ายแล้ว', $now['orders'], $before['orders'], 'count', note: 'รวมทุกแหล่ง หักที่คืนเต็มจำนวนแล้ว'),
                'average' => $metric('เฉลี่ยต่อออเดอร์', $average($now), $average($before), 'baht', note: 'ยอดขายหารด้วยออเดอร์ที่จ่ายแล้ว'),
                'buyers' => $metric('ลูกค้าที่ซื้อ', $this->sales->buyers($period->from, $period->to), $this->sales->buyers($period->previousFrom, $period->previousTo), 'count', note: 'นับคนไม่ซ้ำ ไม่รวมหน้าร้าน'),
                'members' => $metric('สมาชิกใหม่', $members($period->from, $period->to)->count(), $members($period->previousFrom, $period->previousTo)->count(), 'count', note: 'ทั้งหมด '.number_format(User::count()).' คน'),
            ],
            'chart' => [
                'labels' => array_values($period->buckets()),
                'previous_labels' => array_values($period->buckets(true)),
                'sales' => ['now' => $line($now['buckets'], 'net'), 'before' => $line($before['buckets'], 'net')],
                'income' => ['now' => $line($income['buckets'], 'revenue'), 'before' => $line($incomeBefore['buckets'], 'revenue')],
                'orders' => ['now' => $line($now['buckets'], 'orders'), 'before' => $line($before['buckets'], 'orders')],
            ],
            'sources' => $sources,
            'refunded' => $now['refunded'],
            'refund_rate' => $now['gross'] > 0 ? round($now['refunded'] / $now['gross'] * 100, 1) : 0.0,
            'income' => ['by_revenue' => $income['by_revenue'], 'by_cost' => $income['by_cost'], 'revenue' => $income['revenue'], 'cost' => $income['cost'], 'net' => $income['net']],
            'held' => $this->income->held(),
            'insights' => $this->insights->build($period, $now, $before, $income),
            'failed' => array_values(array_unique(array_merge($now['failed'], $before['failed']))),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
