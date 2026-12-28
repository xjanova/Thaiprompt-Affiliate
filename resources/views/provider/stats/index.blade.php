{{-- คะแนนและรีวิว (provider.stats.index) — ตัวแปร: provider, reviews (paginator), distribution [ดาว => จำนวน], reviewCount, average, completed, cancelled, pageTitle --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php
    $answered = (int) $provider->total_accepted + (int) $provider->total_rejected;
    $finished = $completed + $cancelled;
    $kpis = [
        ['งานสำเร็จ', 'Completed', number_format($completed), 'deco/garland', $finished > 0 ? number_format($completed / $finished * 100, 0).'% ของงานที่จบหรือยกเลิก' : 'ยังไม่มีงานที่จบ'],
        ['อัตรารับงาน', 'Acceptance', $answered > 0 ? number_format((float) $provider->acceptance_rate, 0).'%' : '—', 'deco/bell', $answered > 0 ? 'รับ '.number_format((int) $provider->total_accepted).' จาก '.number_format($answered).' งาน' : 'นับเมื่อมีงานแรกเข้ามา'],
        ['งานที่ยกเลิก', 'Cancelled', number_format($cancelled), 'deco/umbrella', 'รวมที่ลูกค้ายกเลิกเอง'],
    ];
@endphp

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-rate-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Reviews</div>
                <h1 id="pv-rate-h">คะแนนและรีวิว</h1>
                <p class="nvm-ph__lead">คะแนนและอัตรารับงานมีผลต่อลำดับที่ระบบเลือกส่งงานให้คุณ</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/deco/crystal.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    <section class="nvm-kpis nvm-kpis--3" aria-label="สรุปผลงาน" data-tour="provider.stats.kpis">
        @foreach($kpis as [$label, $en, $value, $img, $foot])
            <div class="nvm-card nvm-kpi">
                <img class="nvm-kpi__img" src="{{ asset('images/nova/'.$img.'.webp') }}" alt="" width="78" height="78" loading="lazy">
                <div class="nvm-kpi__lbl">{{ $label }}</div><div class="nvm-kpi__en nvm-latin">{{ $en }}</div>
                <div class="nvm-kpi__val nvm-num">{{ $value }}</div><div class="nvm-kpi__foot"><small>{{ $foot }}</small></div>
            </div>
        @endforeach
    </section>

    <section class="nvm-card nvm-box" aria-labelledby="pv-rv-h" data-tour="provider.stats.reviews">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Customer reviews</small><h2 id="pv-rv-h">รีวิวจากลูกค้า</h2></div></div>
        @if($reviewCount === 0)
            <div class="nvm-empty"><img src="{{ asset('images/nova/deco/lotus.webp') }}" alt="" width="86" height="86" loading="lazy"><b>ยังไม่มีรีวิว</b>ลูกค้าให้คะแนนได้หลังคุณกดจบงาน</div>
        @else
            <div class="nvm-pv-score">
                <div class="nvm-pv-score__n"><b class="nvm-num">{{ number_format((float) $average, 1) }}</b><span class="nvm-pv-stars" style="--p: {{ $average / 5 * 100 }}%" aria-hidden="true">★★★★★</span><small class="nvm-help">{{ number_format($reviewCount) }} รีวิว</small></div>
                <ul class="nvm-pv-dist">
                    @for($star = 5; $star >= 1; $star--)
                        @php $n = $distribution[$star] ?? 0; @endphp
                        <li><span>{{ $star }} ดาว</span><span class="nvm-meter__bar"><i style="width: {{ round($n / $reviewCount * 100, 1) }}%"></i></span><b class="nvm-num">{{ number_format($n) }}</b></li>
                    @endfor
                </ul>
            </div>
            <div class="nvm-gap-t">
                @foreach($reviews as $review)
                    <article class="nvm-pv-review">
                        <span class="nvm-pv-stars" style="--p: {{ (int) $review->rating / 5 * 100 }}%" role="img" aria-label="{{ (int) $review->rating }} ดาว">★★★★★</span>
                        @if($review->review)<p>{{ $review->review }}</p>@endif
                        <small>{{ $review->user?->name ?? 'ลูกค้า' }} · {{ $review->display_name }} · {{ \App\Support\RiderWebUi::date($review->rated_at, false) }}</small>
                    </article>
                @endforeach
            </div>
            @if($reviews->hasPages())<div class="nvm-pager nvm-gap-t">{{ $reviews->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
