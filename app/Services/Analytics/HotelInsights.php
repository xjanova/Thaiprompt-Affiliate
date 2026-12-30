<?php

namespace App\Services\Analytics;

use App\Models\Hotel;
use App\Support\Analytics\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * สิ่งที่เจ้าของโรงแรมควรรู้และทำต่อ คิดจากการจองจริงด้วยกติกาตายตัว (ไม่เรียก AI ไม่มีค่าใช้จ่าย)
 *
 * แต่ละข้อบอกครบ: เกิดอะไร รู้ได้จากอะไร ทำอะไรต่อ · ข้อมูลน้อยเกินไป = ไม่พูด ไม่เดา
 */
class HotelInsights
{
    private const NOTICEABLE_CHANGE = 20;

    private const MIN_BOOKINGS = 5;

    private const HIGH_CANCEL_RATE = 20.0;

    /** คืนที่ว่างเกินครึ่ง = ยังขายได้อีกมาก */
    private const QUIET_RATE = 50.0;

    /** แบบห้องที่เต็มเกือบตลอด = น่าลองขยับราคา */
    private const FULL_RATE = 85.0;

    public function __construct(private readonly HotelAnalytics $hotel) {}

    /**
     * @param  array<string, mixed>  $now  ผลจาก HotelAnalytics::money
     * @param  array<string, mixed>  $before
     * @return array<int, array{key: string, tone: string, icon: string, title: string, why: string, action: string, href: string}>
     */
    public function build(Hotel $hotel, Period $period, array $now, array $before): array
    {
        $found = [];
        foreach ([
            'pending' => [],
            'reviews' => [],
            'incomeChange' => [$period, $now, $before],
            'cancellations' => [$period],
            'quietWeekend' => [],
            'fullRoom' => [],
        ] as $rule => $input) {
            try {
                if ($insight = $this->{$rule}($hotel, ...$input)) {
                    $found[] = ['key' => $rule] + $insight;
                }
            } catch (\Throwable $e) {
                Log::warning('Analytics: คำแนะนำของโรงแรมคำนวณไม่สำเร็จ', ['rule' => $rule, 'hotel_id' => $hotel->id, 'error' => $e->getMessage()]);
            }
        }

        $order = ['bad' => 0, 'warn' => 1, 'good' => 2, 'info' => 3];
        usort($found, fn ($a, $b) => $order[$a['tone']] <=> $order[$b['tone']]);

        return $found;
    }

    private function pending(Hotel $hotel): ?array
    {
        $count = $this->hotel->today($hotel)['pending'];

        return $count === 0 ? null : [
            'tone' => 'warn', 'icon' => 'fa-clock',
            'title' => 'มีการจองที่ยังไม่จ่าย '.number_format($count).' รายการ',
            'why' => 'ห้องถูกกันไว้ให้แล้วแต่ยังไม่ยืนยัน โทรถามลูกค้าก่อนถึงวันเข้าพักจะรู้ว่าควรปล่อยห้องไหม',
            'action' => 'ดูรายการ',
            'href' => route('hotel-admin.bookings.index', ['status' => 'pending']),
        ];
    }

    private function reviews(Hotel $hotel): ?array
    {
        $reviews = $this->hotel->reviews($hotel);

        return $reviews['unanswered'] === 0 ? null : [
            'tone' => 'warn', 'icon' => 'fa-star',
            'title' => 'มีรีวิวที่ยังไม่ได้ตอบ '.number_format($reviews['unanswered']).' รีวิว',
            'why' => 'คนที่กำลังเลือกโรงแรมเห็นคำตอบด้วย คะแนนเฉลี่ยตอนนี้ '.number_format($reviews['average'], 1).' จาก '.number_format($reviews['count']).' รีวิว',
            'action' => 'ตอบรีวิว',
            'href' => route('hotel-admin.reviews.index', ['show' => 'unanswered']),
        ];
    }

    private function incomeChange(Hotel $hotel, Period $period, array $now, array $before): ?array
    {
        $change = Period::change($now['net'], $before['net']);
        if ($change === null || abs($change) < self::NOTICEABLE_CHANGE || max($now['bookings'], $before['bookings']) < self::MIN_BOOKINGS) {
            return null;
        }
        $up = $change > 0;

        return [
            'tone' => $up ? 'good' : 'warn', 'icon' => $up ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down',
            'title' => 'เงินที่โรงแรมได้'.($up ? 'เพิ่มขึ้น ' : 'ลดลง ').number_format(abs($change), 0).'% จากช่วงก่อน',
            'why' => 'การจองที่จ่ายแล้วจาก '.number_format($before['bookings']).' เป็น '.number_format($now['bookings']).' รายการ เฉลี่ยรายการละ '.$this->average($before).' เป็น '.$this->average($now).' บาท',
            'action' => 'ดูรายได้',
            'href' => route('hotel-admin.reports.revenue', $period->query()),
        ];
    }

    private function cancellations(Hotel $hotel, Period $period): ?array
    {
        $demand = $this->hotel->demand($hotel, $period->from, $period->to);

        return $demand['all'] < self::MIN_BOOKINGS * 2 || $demand['cancel_rate'] < self::HIGH_CANCEL_RATE ? null : [
            'tone' => 'warn', 'icon' => 'fa-calendar-xmark',
            'title' => 'ลูกค้ายกเลิก '.number_format($demand['cancel_rate'], 0).'% ของการจอง',
            'why' => 'ยกเลิก '.number_format($demand['cancelled']).' จาก '.number_format($demand['all']).' รายการในช่วงนี้ ลองอ่านเหตุผลที่ลูกค้าให้ไว้ และดูว่าเงื่อนไขการยกเลิกเขียนชัดพอไหม',
            'action' => 'ดูรายการที่ยกเลิก',
            'href' => route('hotel-admin.bookings.index', ['status' => 'cancelled']),
        ];
    }

    /** ศุกร์และเสาร์ที่จะถึงใน 14 คืนข้างหน้าที่ยังว่างเกินครึ่ง */
    private function quietWeekend(Hotel $hotel): ?array
    {
        $ahead = $this->hotel->nights($hotel, today(), today()->addDays(13));
        if ($ahead['rooms'] === 0) {
            return null;
        }
        $quiet = array_filter($ahead['days'], fn ($sold, $date) => in_array(CarbonImmutable::parse($date)->dayOfWeek, [5, 6], true) && $sold / $ahead['rooms'] * 100 < self::QUIET_RATE, ARRAY_FILTER_USE_BOTH);
        if ($quiet === []) {
            return null;
        }
        $first = array_key_first($quiet);

        return [
            'tone' => 'info', 'icon' => 'fa-moon',
            'title' => 'คืนวันศุกร์และเสาร์ยังว่างเกินครึ่ง '.number_format(count($quiet)).' คืนใน 2 สัปดาห์นี้',
            'why' => 'คืนแรกคือ '.CarbonImmutable::parse($first)->locale('th')->isoFormat('dddd D MMM').' ขายไปแล้ว '.number_format($quiet[$first]).' จาก '.number_format($ahead['rooms']).' ห้อง ยังมีเวลาทำข้อเสนอหรือโพสต์ชวน',
            'action' => 'ดูคืนที่ว่าง',
            'href' => route('hotel-admin.reports.occupancy').'#an-ahead',
        ];
    }

    private function fullRoom(Hotel $hotel): ?array
    {
        $nights = $this->hotel->nights($hotel, today()->subDays(29), today());
        $full = $this->hotel->byRoomType($hotel, $nights)->filter(fn ($r) => $r->rate >= self::FULL_RATE)->sortByDesc('rate')->first();

        return ! $full ? null : [
            'tone' => 'good', 'icon' => 'fa-bed',
            'title' => 'ห้อง '.$full->name.' เกือบเต็มตลอด 30 วันที่ผ่านมา',
            'why' => 'มีคนพัก '.number_format($full->rate, 0).'% ได้เฉลี่ยคืนละ '.number_format($full->average).' บาท ลองขยับราคาคืนที่คนจองเยอะ แล้วดูว่าการจองลดไหม',
            'action' => 'ดูทุกแบบห้อง',
            'href' => route('hotel-admin.reports.occupancy').'#an-types',
        ];
    }

    private function average(array $sum): string
    {
        return number_format($sum['bookings'] > 0 ? $sum['net'] / $sum['bookings'] : 0);
    }
}
