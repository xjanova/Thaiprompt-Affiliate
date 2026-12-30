<?php

namespace App\Services\Analytics;

use App\Models\Hotel;
use App\Models\HotelBooking;
use App\Models\HotelReview;
use App\Support\Analytics\Period;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ตัวเลขของโรงแรมหนึ่งแห่ง — นิยามเดียวที่ทุกหน้าของโรงแรมใช้
 *
 *  - เงินที่โรงแรมได้ = ส่วนของโรงแรม (hotel_net_amount ไม่รวม GP และ VAT) ของการจองที่จ่ายแล้ว ลงวันที่ตามเวลาที่จ่าย
 *  - คืนเงินบางส่วนลดส่วนของโรงแรมตามสัดส่วน · ยกเลิกหรือคืนเต็มจำนวน = ไม่นับ (ตรงกับยอดขายฝั่งแอดมิน)
 *  - ห้องที่ขายได้ = ห้อง × คืน เฉพาะคืนที่อยู่ในช่วงที่ดู ของการจองที่ยืนยันแล้ว · คืนวันเช็กเอาต์ไม่นับ
 *  - อัตราเข้าพัก = ห้องที่ขายได้ ÷ (จำนวนห้องที่เปิดขาย × จำนวนคืน)
 */
class HotelAnalytics
{
    /** สถานะที่ห้องถูกใช้หรือจองไว้จริง */
    public const STAYING = ['confirmed', 'checked_in', 'checked_out', 'completed'];

    public const STATUSES = [
        'pending' => ['รอยืนยัน', 'is-warn'],
        'confirmed' => ['ยืนยันแล้ว', ''],
        'checked_in' => ['เข้าพักอยู่', 'is-good'],
        'checked_out' => ['เช็กเอาต์แล้ว', 'is-good'],
        'completed' => ['เสร็จสิ้น', 'is-good'],
        'cancelled' => ['ยกเลิก', 'is-bad'],
        'no_show' => ['ไม่มาเข้าพัก', 'is-bad'],
    ];

    /**
     * เงินของช่วงเวลา (ไม่ระบุโรงแรม = ทุกโรงแรม ใช้กับหลังบ้าน)
     *
     * @return array{net: float, guest: float, refunded: float, gp: float, tax: float, bookings: int, buckets: array<string, array{net: float, guest: float, bookings: int}>}
     */
    public function money(?Hotel $hotel, Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $out = ['net' => 0.0, 'guest' => 0.0, 'refunded' => 0.0, 'gp' => 0.0, 'tax' => 0.0, 'bookings' => 0, 'buckets' => array_map(fn () => ['net' => 0.0, 'guest' => 0.0, 'bookings' => 0], $period->buckets($previous))];

        $rows = DB::query()->fromSub($this->paid($hotel, $from, $to), 's')
            ->selectRaw($period->bucketSql('at').' as bucket, SUM(net) as net, SUM(gross - refunded) as guest, SUM(refunded) as refunded, SUM(gp) as gp, SUM(tax) as tax, SUM(CASE WHEN gross > refunded THEN 1 ELSE 0 END) as bookings')
            ->groupBy('bucket')->get();

        foreach ($rows as $row) {
            foreach (['net', 'guest', 'refunded', 'gp', 'tax'] as $key) {
                $out[$key] = round($out[$key] + (float) $row->{$key}, 2);
            }
            $out['bookings'] += (int) $row->bookings;
            if (isset($out['buckets'][$row->bucket])) {
                $out['buckets'][$row->bucket] = ['net' => round((float) $row->net, 2), 'guest' => round((float) $row->guest, 2), 'bookings' => (int) $row->bookings];
            }
        }

        return $out;
    }

    /**
     * เงินของแต่ละโรงแรมในช่วงเวลา เรียงจากที่ลูกค้าจ่ายมากสุด (นิยามเดียวกับ money)
     *
     * @param  array<int, int>|null  $only  เฉพาะโรงแรมเหล่านี้
     * @return Collection<int, object{hotel_id: int, guest: float, net: float, gp: float, bookings: int}>
     */
    public function byHotel(CarbonInterface $from, CarbonInterface $to, ?array $only = null, ?int $limit = null): Collection
    {
        return DB::query()->fromSub($this->paid(null, $from, $to)->when($only !== null, fn ($q) => $q->whereIn('hotel_id', $only)), 's')
            ->selectRaw('hotel_id, SUM(gross - refunded) as guest, SUM(net) as net, SUM(gp) as gp, SUM(CASE WHEN gross > refunded THEN 1 ELSE 0 END) as bookings')
            ->groupBy('hotel_id')->orderByDesc('guest')->when($limit, fn ($q) => $q->limit($limit))->get()
            ->map(fn ($row) => (object) ['hotel_id' => (int) $row->hotel_id, 'guest' => round((float) $row->guest, 2), 'net' => round((float) $row->net, 2), 'gp' => round((float) $row->gp, 2), 'bookings' => (int) $row->bookings]);
    }

    /**
     * ห้องที่ขายได้ของแต่ละคืน (รวมวันแรกและวันสุดท้ายที่ส่งมา)
     *
     * @return array{rooms: int, nights: int, sold: int, rate: float|null, days: array<string, int>, value: float, types: array<int, array{sold: int, value: float}>}
     */
    public function nights(Hotel $hotel, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay()->addDay();
        $days = [];
        for ($at = $from; $at->lt($end); $at = $at->addDay()) {
            $days[$at->toDateString()] = 0;
        }

        $sold = 0;
        $value = 0.0;
        $types = [];
        $stays = DB::table('hotel_bookings')->whereNull('deleted_at')->where('hotel_id', $hotel->id)->whereIn('status', self::STAYING)
            ->where('check_in_date', '<', $end->toDateString())->where('check_out_date', '>', $from->toDateString())
            ->selectRaw('room_type_id, check_in_date, check_out_date, number_of_rooms, '.self::NET.' as net')->get();

        foreach ($stays as $stay) {
            $in = CarbonImmutable::parse($stay->check_in_date);
            $out = CarbonImmutable::parse($stay->check_out_date);
            $rooms = max(1, (int) $stay->number_of_rooms);
            $length = max(1, (int) $in->diffInDays($out));
            $inside = 0;
            for ($at = $in->max($from); $at->lt($out->min($end)); $at = $at->addDay()) {
                $days[$at->toDateString()] += $rooms;
                $inside++;
            }
            $share = (float) $stay->net * $inside / $length;
            $sold += $rooms * $inside;
            $value += $share;
            $type = (int) $stay->room_type_id;
            $types[$type] = ['sold' => ($types[$type]['sold'] ?? 0) + $rooms * $inside, 'value' => ($types[$type]['value'] ?? 0.0) + $share];
        }

        $rooms = $this->rooms($hotel)->sum('total_rooms');
        $capacity = $rooms * count($days);

        return [
            'rooms' => (int) $rooms, 'nights' => count($days), 'sold' => $sold, 'rate' => $capacity > 0 ? round($sold / $capacity * 100, 1) : null,
            'days' => $days, 'value' => round($value, 2), 'types' => $types,
        ];
    }

    /** ห้องที่เปิดขายอยู่ */
    public function rooms(Hotel $hotel): Collection
    {
        return $hotel->roomTypes()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'total_rooms', 'base_price']);
    }

    /**
     * อัตราเข้าพักของแต่ละแบบห้อง เรียงตามเงินที่ได้
     *
     * @param  array{nights: int, types: array<int, array{sold: int, value: float}>}  $nights
     * @return Collection<int, object>
     */
    public function byRoomType(Hotel $hotel, array $nights): Collection
    {
        return $this->rooms($hotel)->map(function ($room) use ($nights) {
            $mine = $nights['types'][$room->id] ?? ['sold' => 0, 'value' => 0.0];
            $capacity = (int) $room->total_rooms * $nights['nights'];

            return (object) [
                'id' => $room->id, 'name' => $room->name, 'rooms' => (int) $room->total_rooms, 'sold' => $mine['sold'], 'value' => round($mine['value'], 2),
                'rate' => $capacity > 0 ? round($mine['sold'] / $capacity * 100, 1) : 0.0, 'average' => $mine['sold'] > 0 ? round($mine['value'] / $mine['sold'], 2) : 0.0,
            ];
        })->sortByDesc('value')->values();
    }

    /**
     * การจองที่เข้ามาในช่วงนี้ (นับตามวันที่จอง ทุกสถานะ)
     *
     * @return array{all: int, cancelled: int, cancel_rate: float|null, lead_days: float|null}
     */
    public function demand(?Hotel $hotel, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = HotelBooking::when($hotel, fn ($q) => $q->where('hotel_id', $hotel->id))->whereBetween('created_at', [$from, $to])->toBase()
            ->selectRaw("COUNT(*) as bookings, COALESCE(SUM(status = 'cancelled'), 0) as cancelled, AVG(GREATEST(DATEDIFF(check_in_date, created_at), 0)) as lead_days")->first();

        return [
            'all' => (int) $row->bookings, 'cancelled' => (int) $row->cancelled,
            'cancel_rate' => $row->bookings > 0 ? round($row->cancelled / $row->bookings * 100, 1) : null,
            'lead_days' => $row->lead_days === null ? null : round((float) $row->lead_days, 1),
        ];
    }

    /**
     * งานหน้าเคาน์เตอร์ของวันนี้
     *
     * @return array{arriving: int, leaving: int, staying: int, pending: int}
     */
    public function today(Hotel $hotel): array
    {
        $today = today()->toDateString();
        $row = HotelBooking::where('hotel_id', $hotel->id)->toBase()->selectRaw(
            "COALESCE(SUM(check_in_date = ? AND status = 'confirmed'), 0) as arriving, COALESCE(SUM(check_out_date = ? AND status = 'checked_in'), 0) as leaving, COALESCE(SUM(status = 'checked_in'), 0) as staying, COALESCE(SUM(status = 'pending' AND check_in_date >= ?), 0) as pending",
            [$today, $today, $today]
        )->first();

        return array_map('intval', (array) $row);
    }

    /** @return array{count: int, average: float|null, unanswered: int} */
    public function reviews(Hotel $hotel): array
    {
        $row = HotelReview::where('hotel_id', $hotel->id)->where('is_approved', true)->toBase()
            ->selectRaw("COUNT(*) as reviews, AVG(overall_rating) as average, COALESCE(SUM(hotel_response IS NULL OR hotel_response = ''), 0) as unanswered")->first();

        return ['count' => (int) $row->reviews, 'average' => $row->average === null ? null : round((float) $row->average, 1), 'unanswered' => (int) $row->unanswered];
    }

    /** ส่วนของโรงแรมหลังหักเงินคืนตามสัดส่วน (แถวก่อนมีคอลัมน์ hotel_net_amount ใช้ค่าห้องหลังหักส่วนลดและ GP) */
    private const NET = "(CASE WHEN payment_status = 'refunded' OR status = 'cancelled' THEN 0 WHEN total_amount > 0 THEN COALESCE(hotel_net_amount, subtotal - discount_amount - COALESCE(platform_gp_amount, 0)) * (1 - LEAST(COALESCE(refund_amount, 0), total_amount) / total_amount) ELSE 0 END)";

    /** แถวการจองที่จ่ายแล้วในรูป at, gross, refunded, net, gp, tax */
    private function paid(?Hotel $hotel, CarbonInterface $from, CarbonInterface $to): Builder
    {
        $kept = "(CASE WHEN payment_status = 'refunded' OR status = 'cancelled' OR total_amount <= 0 THEN 0 ELSE 1 - LEAST(COALESCE(refund_amount, 0), total_amount) / total_amount END)";

        return DB::table('hotel_bookings')->whereNull('deleted_at')->when($hotel, fn ($q) => $q->where('hotel_id', $hotel->id))->whereIn('payment_status', ['paid', 'refunded'])
            ->where(fn ($q) => $q->whereBetween('payment_date', [$from, $to])->orWhere(fn ($old) => $old->whereNull('payment_date')->whereBetween('created_at', [$from, $to])))
            ->selectRaw("hotel_id, COALESCE(payment_date, created_at) as at, total_amount as gross, total_amount * (1 - {$kept}) as refunded, ".self::NET." as net, COALESCE(platform_gp_amount, 0) * {$kept} as gp, tax_amount * {$kept} as tax");
    }
}
