{{-- สถิติการจองโรงแรม: ลูกค้าจ่ายเท่าไร ไทยพร้อมได้เท่าไร ยกเลิกมากไหม (ข้อมูลจาก HotelAnalytics) --}}
@extends('layouts.admin-royal')

@section('title', 'สถิติการจองโรงแรม')

@section('content')
@php
    use App\Services\Analytics\HotelAnalytics;

    $most = max(0.01, (float) $top->max('guest'));
@endphp
<x-royal.page-header title="สถิติการจองโรงแรม" icon="fa-chart-line" :sub="$hotel ? $hotel->name : 'ทุกโรงแรม'" :back="route('admin.hotels.bookings.index')">
    <a href="{{ route('admin.hotels.bookings.analytics', ['export' => 'csv', 'hotel_id' => $hotel?->id] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-analytics.period :period="$period" :keep="['hotel_id']" />
    @if($hotels->count() > 1)
        <form method="GET" action="{{ route('admin.hotels.bookings.analytics') }}" class="flex flex-wrap items-end gap-3">
            @foreach($period->query() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <div class="w-full sm:w-72">
                <label class="tr-label" for="ha-hotel">โรงแรม</label>
                <select id="ha-hotel" name="hotel_id" class="tr-select" onchange="this.form.submit()">
                    <option value="">ทุกโรงแรม</option>
                    @foreach($hotels as $option)<option value="{{ $option->id }}" @selected($hotel?->id === $option->id)>{{ $option->name }}</option>@endforeach
                </select>
            </div>
            <noscript><button type="submit" class="tr-btn">ดู</button></noscript>
        </form>
    @endif

    <div class="an-kpis is-five">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
        <x-analytics.line-chart :open="$period->isOpen()" title="แนวโน้มการจองโรงแรม" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="[
            'guest' => ['label' => 'ลูกค้าจ่าย', 'unit' => 'baht', 'now' => array_column($now['buckets'], 'guest'), 'before' => array_column($before['buckets'], 'guest')],
            'bookings' => ['label' => 'การจองที่จ่ายแล้ว', 'unit' => 'count', 'now' => array_column($now['buckets'], 'bookings'), 'before' => array_column($before['buckets'], 'bookings')],
        ]" />
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="โรงแรมที่ขายได้มากสุด" icon="fa-trophy" flush>
            @if($top->isEmpty())
                <x-royal.empty title="ยังไม่มีการจองที่จ่ายแล้วในช่วงเวลานี้" icon="fa-hotel" />
            @else
                <x-analytics.bars :items="$top->map(fn ($row) => [
                    'label' => $names[$row->hotel_id] ?? 'โรงแรมถูกลบ', 'value' => '฿'.number_format($row->guest), 'share' => $row->guest / $most * 100,
                    'href' => route('admin.hotels.bookings.analytics', ['hotel_id' => $row->hotel_id] + $period->query()),
                    'left' => number_format($row->bookings).' การจอง', 'right' => 'GP ฿'.number_format($row->gp),
                ])->all()" />
            @endif
        </x-royal.card>
        <x-royal.card title="สถานะของใบจองที่เข้ามา" icon="fa-list-check" flush>
            @if($statuses === [])
                <x-royal.empty title="ยังไม่มีคนจองในช่วงเวลานี้" icon="fa-calendar-xmark" />
            @else
                <x-analytics.bars :items="collect($statuses)->map(fn ($n, $status) => [
                    'label' => HotelAnalytics::STATUSES[$status][0] ?? $status, 'value' => number_format($n), 'share' => $n / max(1, $demand['all']) * 100, 'href' => null,
                ])->values()->all()" />
                @if($demand['lead_days'] !== null)<p class="an-foot pt-3">ลูกค้าจองล่วงหน้าเฉลี่ย {{ number_format($demand['lead_days'], 1) }} วัน</p>@endif
            @endif
        </x-royal.card>
    </div>
</div>
@endsection
