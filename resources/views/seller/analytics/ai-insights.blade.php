{{-- คำแนะนำร้าน — ทุกข้อคิดจากกติกาและข้อมูลจริง (ShopInsights) ไม่ได้เรียก AI --}}
@extends('layouts.seller-v4')

@section('title', 'คำแนะนำร้าน')

@php
    $most = max(1, (int) collect($journey)->max('count'));
    $baht = fn ($v) => '฿'.number_format((float) $v);
@endphp

@section('content')
<div class="an-page">
    <x-seller-kit.header title="คำแนะนำร้าน" crumb="ร้านค้า · วิเคราะห์" subtitle="สิ่งที่ควรทำต่อพร้อมเหตุผล คิดจากข้อมูลจริงของร้านใน 30 วันล่าสุด" />

    @include('seller.analytics.partials.nav')

    <section class="tp-card an-card" aria-labelledby="an-all" data-tour="shop.an-ai.insights">
        <div class="an-card-h"><h2 id="an-all">ควรทำอะไรต่อ</h2><p>เรียงจากเรื่องที่ลูกค้ารออยู่ก่อน ทำทีละเรื่องแล้วดูผล</p></div>
        <x-analytics.insights :items="$insights" :show="20" />
    </section>

    <div class="an-two is-even">
        <section class="tp-card an-card" aria-labelledby="an-forecast" data-tour="shop.an-ai.forecast">
            <div class="an-card-h"><h2 id="an-forecast">เดือนนี้น่าจะจบที่เท่าไร</h2><p>ถ้าขายได้วันละเท่ากับ 28 วันที่ผ่านมา</p></div>
            @if($forecast === null)
                <div class="an-empty"><strong>ข้อมูลยังไม่พอ</strong><p>ต้องขายมาแล้วอย่างน้อย 28 วันและมียอดในช่วงนั้น จึงจะประมาณได้</p></div>
            @else
                <div class="an-card-b">
                    <div class="an-kpi is-hero" style="padding:0 0 12px; border:0;">
                        <span class="an-kpi-l">ยอดขายทั้งเดือนโดยประมาณ</span>
                        <span class="an-kpi-v">{{ $baht($forecast['expected']) }}</span>
                        <span class="an-kpi-n">อยู่ระหว่าง {{ $baht($forecast['low']) }} ถึง {{ $baht($forecast['high']) }}</span>
                    </div>
                    <p class="an-note">ขายไปแล้ว {{ $baht($forecast['so_far']) }} เฉลี่ยวันละ {{ $baht($forecast['daily']) }} เหลืออีก {{ $forecast['days_left'] }} วันหลังวันนี้ เดือนก่อนขายได้ {{ $baht($forecast['last_month']) }}</p>
                    <p class="an-note">เป็นการคูณจากยอดที่ผ่านมา ไม่ใช่การรับประกัน ช่วงต่ำสุดและสูงสุดมาจากสัปดาห์ที่ขายน้อยและมากที่สุด</p>
                </div>
            @endif
        </section>

        <section class="tp-card an-card" aria-labelledby="an-journey" data-tour="shop.an-ai.funnel">
            <div class="an-card-h"><h2 id="an-journey">จากเข้าร้านถึงได้รับของ</h2><p>30 วันล่าสุด เฉพาะออนไลน์</p></div>
            <div class="an-card-b">
                <ul class="an-steps">
                    @foreach($journey as $i => $step)
                        @php($prev = $journey[$i - 1]['count'] ?? null)
                        <li>
                            <span>{{ $step['label'] }} <small>{{ $step['note'] }}</small></span><b>{{ $step['count'] === null ? 'ไม่มีสถิติ' : number_format($step['count']) }}</b>
                            <span class="an-track" aria-hidden="true">@if($step['count'])<i style="width:{{ max(1, $step['count'] / $most * 100) }}%"></i>@endif</span>
                            @if($prev && $step['count'] !== null)<small class="is-loss">{{ number_format($step['count'] / $prev * 100, $i === 1 ? 1 : 0) }}% ของขั้นก่อนหน้า</small>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    </div>

    @if($unusual !== [])
        <section class="tp-card an-card" aria-labelledby="an-unusual" data-tour="shop.an-ai.anomalies">
            <div class="an-card-h"><h2 id="an-unusual">วันที่ยอดผิดจากปกติ</h2><p>เทียบกับวันเดียวกันของสัปดาห์ก่อน ๆ ลองนึกดูว่าวันนั้นมีโปร ไลฟ์ หรือปัญหาอะไร</p></div>
            <table class="an-table is-cards is-tri">
                <thead><tr><th>วัน</th><th class="num">ขายได้</th><th class="num">ปกติ</th><th>ต่างกัน</th></tr></thead>
                <tbody>
                    @foreach($unusual as $day)
                        <tr>
                            <td>{{ $day['date']->locale('th')->isoFormat('dddd D MMM') }}</td>
                            <td class="num" data-label="ขายได้">{{ $baht($day['net']) }}</td>
                            <td class="num" data-label="ปกติ">{{ $baht($day['usual']) }}</td>
                            <td data-label="ต่างกัน"><x-analytics.delta :change="\App\Support\Analytics\Period::change($day['net'], $day['usual'])" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</div>
@endsection
