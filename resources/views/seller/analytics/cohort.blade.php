@extends('layouts.seller-v4')

@section('title', 'ลูกค้ากลับมาซื้อซ้ำ')

@php($columns = (int) collect($cohorts)->max(fn ($c) => count($c['months'])))

@section('content')
<div class="an-page">
    <x-seller-kit.header title="ลูกค้ากลับมาซื้อซ้ำ" crumb="ร้านค้า · วิเคราะห์" subtitle="คนที่เริ่มซื้อเดือนเดียวกัน กลับมาซื้ออีกกี่คนในเดือนถัดไป" />

    @include('seller.analytics.partials.nav')

    @if($cohorts === [])
        <div class="tp-card an-card"><div class="an-empty"><i class="fas fa-repeat" aria-hidden="true"></i><strong>ยังมีข้อมูลไม่พอ</strong><p>เมื่อมีลูกค้าใหม่ที่จ่ายเงินแล้ว ตารางจะเริ่มแสดงที่นี่</p></div></div>
    @else
        <section class="tp-card an-card" aria-labelledby="an-cohort" data-tour="shop.an-cohort.table">
            <div class="an-card-h"><h2 id="an-cohort">6 เดือนล่าสุด</h2><p>แถวคือเดือนที่ซื้อครั้งแรก ตัวเลขในช่องคือจำนวนคนที่กลับมาซื้อ</p></div>
            <div class="an-card-b" style="overflow-x:auto;">
                <div class="an-heat" style="grid-template-columns: auto auto repeat({{ max(1, $columns - 1) }}, minmax(68px, 1fr));">
                    <span class="is-day">เริ่มซื้อ</span><span>คนใหม่</span>
                    @for($m = 1; $m < max(2, $columns); $m++)<span>+{{ $m }} เดือน</span>@endfor
                    @foreach($cohorts as $row)
                        <span class="is-day" style="color:var(--an-ink);">{{ $row['month']->locale('th')->isoFormat('MMM') }} {{ substr((string) ($row['month']->year + 543), -2) }}</span>
                        <span style="padding:0 8px; font-family:var(--an-num); color:var(--an-ink);">{{ number_format($row['size']) }}</span>
                        @for($m = 1; $m < max(2, $columns); $m++)
                            @if(isset($row['months'][$m]))
                                <x-analytics.heat :share="$row['months'][$m]['rate'] * 2" :title="$row['months'][$m]['people'].' จาก '.$row['size'].' คน'">{{ number_format($row['months'][$m]['people']) }}@if($row['months'][$m]['people'] > 0) <small>({{ number_format($row['months'][$m]['rate'], 0) }}%)</small>@endif</x-analytics.heat>
                            @else
                                <span></span>
                            @endif
                        @endfor
                    @endforeach
                </div>
                <p class="an-note">ช่องสุดท้ายของแต่ละแถวคือเดือนนี้ซึ่งยังไม่จบ จึงยังเพิ่มได้</p>
            </div>
        </section>

        <section class="tp-card an-card" aria-labelledby="an-how" data-tour="shop.an-cohort.howto">
            <div class="an-card-h"><h2 id="an-how">อ่านอย่างไร</h2></div>
            <ul class="an-card-b" style="margin:0; padding-left:36px; list-style:disc; font-size:14px; line-height:1.7;">
                <li>เดือนที่สองน้อยทุกแถว แปลว่าคนลองแล้วไม่กลับมา ให้ดูที่การซื้อครั้งแรก เช่น การห่อ เวลาส่ง ของตรงรูปไหม</li>
                <li>แถวใหม่ดีกว่าแถวเก่า แปลว่าสิ่งที่เพิ่งปรับได้ผล</li>
                <li>อยากรู้ว่าใครกำลังจะหาย ดูที่ <a class="an-link" style="min-height:0;" href="{{ route('seller.analytics.segmentation') }}">กลุ่มลูกค้า</a></li>
            </ul>
        </section>
    @endif
</div>
@endsection
