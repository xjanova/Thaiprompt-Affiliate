{{--
 | วิเคราะห์ร้าน · ภาพรวม — ตัวเลขทั้งหมดมาจาก App\Services\Analytics\ShopAnalytics (นิยามอยู่ที่นั่นที่เดียว)
 | ลำดับ: เลือกช่วง → ทำอะไรต่อ → ตัวเลขสำคัญ → กราฟ → สินค้าและเวลาขายดี → รายวัน
 --}}
@extends('layouts.seller-v4')

@section('title', 'วิเคราะห์ร้าน')

@php
    $days = \App\Services\Analytics\ShopInsights::DAYS;
    $channels = collect([['ออนไลน์', $now['online']], ['ขายหน้าร้าน (POS)', $now['pos']]])
        ->map(fn ($c) => ['label' => $c[0], 'value' => '฿'.number_format($c[1]['net']), 'share' => $now['net'] > 0 ? round($c[1]['net'] / $now['net'] * 100, 1) : 0, 'left' => number_format($c[1]['orders']).' ออเดอร์', 'right' => $now['net'] > 0 ? number_format($c[1]['net'] / $now['net'] * 100).'%' : ''])->all();
    $topBars = $topProducts->map(fn ($p) => ['label' => $p->name, 'value' => '฿'.number_format($p->net), 'share' => $topProducts->first()->net > 0 ? $p->net / $topProducts->first()->net * 100 : 0, 'left' => number_format($p->quantity).' ชิ้น', 'right' => $p->stock === null ? '' : ($p->stock <= 0 ? 'ของหมด' : 'เหลือ '.number_format($p->stock))])->all();
@endphp

@section('content')
<div class="an-page">
    <x-seller-kit.header title="วิเคราะห์ร้าน" crumb="ร้านค้า · วิเคราะห์" subtitle="ยอดขาย ลูกค้า และสิ่งที่ควรทำต่อ จากข้อมูลจริงของร้าน">
        <a href="{{ route('seller.analytics.export', $period->query()) }}" class="an-btn is-line" data-tour="shop.analytics.export"><i class="fas fa-download" aria-hidden="true"></i>ดาวน์โหลด CSV</a>
    </x-seller-kit.header>

    @include('seller.analytics.partials.nav')

    <x-analytics.period :period="$period" data-tour="shop.analytics.filter" />

    <div class="tp-card an-card an-live" data-tour="shop.analytics.realtime">
        <span>ตอนนี้มีคนดูร้าน <b>{{ number_format((int) $today['current_active_visitors']) }}</b> คน</span>
        <span>วันนี้เข้าร้านแล้ว <b>{{ number_format((int) $today['unique_visitors_today']) }}</b> คน</span>
    </div>

    <div class="an-kpis" data-tour="shop.analytics.summary">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    <section class="tp-card an-card" aria-labelledby="an-next">
        <div class="an-card-h"><h2 id="an-next">ควรทำอะไรต่อ</h2><p>เรียงจากเรื่องที่ลูกค้ารออยู่ก่อน</p></div>
        <x-analytics.insights :items="$insights" :show="3" />
    </section>

    <div class="an-two">
        <section class="tp-card an-card" aria-labelledby="an-trend" data-tour="shop.analytics.charts">
            <div class="an-card-h"><h2 id="an-trend">แนวโน้ม</h2></div>
            <div class="an-card-b"><x-analytics.line-chart title="แนวโน้มของร้าน" :labels="$labels" :previous-labels="$previousLabels" :series="$series" :open="$period->isOpen()" /></div>
        </section>
        <section class="tp-card an-card" aria-labelledby="an-top">
            <div class="an-card-h"><h2 id="an-top">สินค้าขายดี</h2></div>
            @if($topBars === [])
                <div class="an-empty"><strong>ยังไม่มียอดขายในช่วงนี้</strong><p>ลองเลือกช่วงเวลาที่ยาวขึ้น</p></div>
            @else
                <x-analytics.bars :items="$topBars" />
                <div class="an-foot"><a class="an-link" href="{{ route('seller.analytics.products', $period->query()) }}">ดูทุกสินค้า <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            @endif
        </section>
    </div>

    <div class="an-two">
        <section class="tp-card an-card" aria-labelledby="an-busy">
            <div class="an-card-h"><h2 id="an-busy">ลูกค้าซื้อตอนไหน</h2><p>จำนวนออเดอร์แยกตามวันและเวลา 8 สัปดาห์ล่าสุด ใช้เลือกเวลาโพสต์หรือไลฟ์</p></div>
            @if($busy['total'] < 10)
                <div class="an-empty"><strong>ออเดอร์ยังน้อยเกินไป</strong><p>เมื่อมีครบ 10 ออเดอร์ใน 8 สัปดาห์ จะเห็นว่าวันไหนเวลาไหนขายดี</p></div>
            @else
                <div class="an-card-b">
                    <div class="an-heat" style="grid-template-columns: auto repeat(8, minmax(0, 1fr));">
                        <span></span>@for($s = 0; $s < 8; $s++)<span title="{{ sprintf('%02d:00 ถึง %02d:00', $s * 3, $s * 3 + 3) }}">{{ sprintf('%02d', $s * 3) }}</span>@endfor
                        @foreach([1, 2, 3, 4, 5, 6, 0] as $d)
                            <span class="is-day">{{ ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'][$d] }}</span>
                            @foreach($busy['cells'][$d] as $s => $count)
                                <x-analytics.heat :share="$busy['max'] > 0 ? $count / $busy['max'] * 100 : 0" :title="'วัน'.$days[$d].sprintf(' %02d:00 ถึง %02d:00 ', $s * 3, $s * 3 + 3).$count.' ออเดอร์'">{{ $count ?: '' }}</x-analytics.heat>
                            @endforeach
                        @endforeach
                    </div>
                    <p class="an-note">ตัวเลขบนหัวคือเวลาเริ่มของช่วงละ 3 ชั่วโมง</p>
                </div>
            @endif
        </section>
        <section class="tp-card an-card" aria-labelledby="an-channel">
            <div class="an-card-h"><h2 id="an-channel">ขายจากช่องทางไหน</h2></div>
            <x-analytics.bars :items="$channels" />
        </section>
    </div>

    <section class="tp-card an-card" aria-labelledby="an-daily" data-tour="shop.analytics.daily">
        <div class="an-card-h"><h2 id="an-daily">{{ $period->unit === 'month' ? 'ยอดรายเดือน' : ($period->unit === 'hour' ? 'ยอดรายชั่วโมง' : 'ยอดรายวัน') }}</h2><p>ล่าสุดอยู่บนสุด</p></div>
        <div class="an-scroll" tabindex="0" role="region" aria-labelledby="an-daily">
            <table class="an-table">
                <thead><tr><th>เวลา</th><th class="num">ยอดขาย</th><th class="num">ออเดอร์</th>@if($visitors['buckets'] !== [])<th class="num">คนเข้าร้าน</th>@endif</tr></thead>
                <tbody>
                    @foreach(array_reverse($period->buckets(), true) as $key => $label)
                        <tr>
                            <td>{{ $label }}</td>
                            <td class="num">฿{{ number_format($now['buckets'][$key]['net']) }}</td>
                            <td class="num">{{ number_format($now['buckets'][$key]['orders']) }}</td>
                            @if($visitors['buckets'] !== [])<td class="num">{{ number_format($visitors['buckets'][$key]) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
