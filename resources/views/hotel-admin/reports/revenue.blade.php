@extends('layouts.hotel-admin')

@section('title', 'รายได้โรงแรม')
@section('page-title', 'รายได้')

@php
    $parts = [['โรงแรมได้', $now['net']], ['GP ของแพลตฟอร์ม', $now['gp']], ['ภาษีมูลค่าเพิ่ม', $now['tax']]];
    $bars = array_map(fn ($p) => ['label' => $p[0], 'value' => '฿'.number_format($p[1]), 'share' => $now['guest'] > 0 ? $p[1] / $now['guest'] * 100 : 0, 'right' => $now['guest'] > 0 ? number_format($p[1] / $now['guest'] * 100, 1).'%' : ''], $parts);
@endphp

@section('content')
<div class="hotel-page an-page">
    <x-analytics.period :period="$period" />

    <div class="an-kpis is-three">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    <div class="an-two">
        <section class="an-card" aria-labelledby="an-trend">
            <div class="an-card-h"><h2 id="an-trend">แนวโน้มรายได้</h2><p>ลงวันที่ตามวันที่ลูกค้าจ่าย ไม่ใช่วันเข้าพัก</p></div>
            <div class="an-card-b"><x-analytics.line-chart title="รายได้โรงแรม" :labels="$labels" :previous-labels="$previousLabels" :series="$series" :open="$period->isOpen()" /></div>
        </section>
        <section class="an-card" aria-labelledby="an-split">
            <div class="an-card-h"><h2 id="an-split">เงินที่ลูกค้าจ่ายไปไหนบ้าง</h2></div>
            <x-analytics.bars :items="$bars" />
            <div class="an-sum"><span>ลูกค้าจ่ายหลังหักเงินคืน</span><b>฿{{ number_format($now['guest']) }}</b></div>
            @if($now['refunded'] > 0)<div class="an-foot">คืนเงินหรือยกเลิกไป ฿{{ number_format($now['refunded']) }} หักออกจากทุกตัวเลขแล้ว</div>@endif
        </section>
    </div>

    <section class="an-card" aria-labelledby="an-rows">
        <div class="an-card-h" style="display:flex; flex-wrap:wrap; gap:8px 16px; align-items:center; justify-content:space-between;">
            <h2 id="an-rows">{{ $period->unit === 'month' ? 'รายเดือน' : ($period->unit === 'hour' ? 'รายชั่วโมง' : 'รายวัน') }}</h2>
            <a class="an-btn is-line" href="{{ route('hotel-admin.reports.export', $period->query()) }}"><i class="fas fa-download" aria-hidden="true"></i>ดาวน์โหลด CSV</a>
        </div>
        <div class="an-scroll" tabindex="0" role="region" aria-labelledby="an-rows">
            <table class="an-table">
                <thead><tr><th>เวลา</th><th class="num">โรงแรมได้</th><th class="num">ลูกค้าจ่าย</th><th class="num">การจอง</th></tr></thead>
                <tbody>
                    @foreach(array_reverse($period->buckets(), true) as $key => $label)
                        <tr><td>{{ $label }}</td><td class="num">฿{{ number_format($now['buckets'][$key]['net']) }}</td><td class="num">฿{{ number_format($now['buckets'][$key]['guest']) }}</td><td class="num">{{ number_format($now['buckets'][$key]['bookings']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
