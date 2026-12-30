{{--
 | ภาพรวมโรงแรม — ตัวเลขทั้งหมดมาจาก App\Services\Analytics\HotelAnalytics (นิยามอยู่ที่นั่นที่เดียว)
 | ลำดับ: งานของวันนี้ → ช่วงเวลา → ตัวเลขสำคัญ → ทำอะไรต่อ → กราฟ → การจองและรีวิวล่าสุด
 --}}
@extends('layouts.hotel-admin')

@section('title', 'ภาพรวม '.$hotel->name)
@section('page-title', $hotel->name)

@section('content')
<div class="hotel-page an-page">
    <div class="an-kpis is-four" aria-label="งานของวันนี้">
        @foreach([
            ['เช็กอินวันนี้', $today['arriving'], 'confirmed'],
            ['เช็กเอาต์วันนี้', $today['leaving'], 'checked_in'],
            ['พักอยู่ตอนนี้', $today['staying'], 'checked_in'],
            ['รอจ่ายหรือยืนยัน', $today['pending'], 'pending'],
        ] as [$label, $count, $status])
            <a class="an-kpi" style="text-decoration:none" href="{{ route('hotel-admin.bookings.index', ['status' => $status]) }}"><span class="an-kpi-l">{{ $label }}</span><span class="an-kpi-v">{{ number_format($count) }}</span></a>
        @endforeach
    </div>

    <x-analytics.period :period="$period" />

    <div class="an-kpis">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    <section class="an-card" aria-labelledby="an-next">
        <div class="an-card-h"><h2 id="an-next">ควรทำอะไรต่อ</h2></div>
        <x-analytics.insights :items="$insights" :show="3" />
    </section>

    <section class="an-card" aria-labelledby="an-trend">
        <div class="an-card-h"><h2 id="an-trend">แนวโน้ม</h2></div>
        <div class="an-card-b"><x-analytics.line-chart title="แนวโน้มของโรงแรม" :labels="$labels" :previous-labels="$previousLabels" :series="$series" :open="$period->isOpen()" /></div>
    </section>

    <div class="an-two">
        <section class="an-card" aria-labelledby="an-bookings">
            <div class="an-card-h"><h2 id="an-bookings">การจองล่าสุด</h2></div>
            @if($recentBookings->isEmpty())
                <div class="an-empty"><strong>ยังไม่มีการจอง</strong><p>เมื่อลูกค้าจองห้อง รายการจะขึ้นที่นี่</p></div>
            @else
                @include('hotel-admin.partials.booking-rows', ['bookings' => $recentBookings])
                <div class="an-foot"><a class="an-link" href="{{ route('hotel-admin.bookings.index') }}">ดูการจองทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            @endif
        </section>
        <section class="an-card" aria-labelledby="an-reviews">
            <div class="an-card-h"><h2 id="an-reviews">รีวิว</h2><p>@if($reviewStats['count'] > 0)เฉลี่ย {{ number_format($reviewStats['average'], 1) }} จาก 5 · {{ number_format($reviewStats['count']) }} รีวิว · รอตอบ {{ number_format($reviewStats['unanswered']) }}@elseยังไม่มีรีวิวที่เผยแพร่@endif</p></div>
            @if($recentReviews->isEmpty())
                <div class="an-empty"><strong>ยังไม่มีรีวิว</strong><p>ลูกค้ารีวิวได้หลังเช็กเอาต์</p></div>
            @else
                <ul class="an-bars">
                    @foreach($recentReviews as $review)
                        <li><div class="an-bar"><span class="an-bar-l">{{ $review->guest_name }}</span><span class="an-bar-v">{{ $review->overall_rating }}/5</span><span class="an-bar-s" style="grid-column: span 2; text-align: left;">{{ \Illuminate\Support\Str::limit($review->comment ?: $review->title ?: 'ให้คะแนนอย่างเดียว', 110) }}</span></div></li>
                    @endforeach
                </ul>
                <div class="an-foot"><a class="an-link" href="{{ route('hotel-admin.reviews.index') }}">อ่านและตอบรีวิว <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            @endif
        </section>
    </div>
</div>
@endsection
