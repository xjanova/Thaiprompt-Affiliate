{{--
    รายได้ (provider.earnings.index) — ?period=today|week|month|all
    ตัวแปร: provider, period, summary, allTime (null เมื่อดูทั้งหมดอยู่), completedBookings (paginator), walletBalance, pageTitle
    เงินสองทาง: direct = เก็บจากลูกค้าเอง (ไม่ผ่านระบบ) · wallet = จ่ายผ่านแพลตฟอร์มแล้วเข้ากระเป๋า · held = ยังพักไว้ — แยกให้เห็นเสมอ
--}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php
    $ui = \App\Support\RiderWebUi::class;
    $periods = \App\Services\ServiceTrades\ProviderIncome::PERIODS;
    $bars = $ui::dailyBars($summary['daily'], $period, $summary['from']);
    $all = $allTime ?? $summary;
    $kpis = [
        ['เก็บจากลูกค้าเอง', 'Paid directly', '฿'.$ui::money($summary['direct']), 'deco/coins', $periods[$period].' · ไม่ผ่านระบบ'],
        ['เข้ากระเป๋าเงิน', 'To wallet', '฿'.$ui::money($summary['wallet']), 'icons/wallet', $summary['held'] > 0 ? 'พักไว้อีก ฿'.$ui::money($summary['held']).' ก่อนหัก GP' : 'งานที่ลูกค้าจ่ายผ่านแพลตฟอร์ม หลังหัก GP'],
        ['ค่างานสะสมทั้งหมด', 'All time', '฿'.$ui::money($all['total']), 'deco/garland', number_format($all['jobs']).' งานตั้งแต่เริ่มรับงาน'],
    ];
@endphp

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-inc-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Income</div>
                <h1 id="pv-inc-h">รายได้ของคุณ</h1>
                <div class="nvm-bal" data-tour="provider.earnings.total"><small>ค่างาน{{ $periods[$period] }}</small><b class="nvm-foil nvm-num">฿{{ $ui::money($summary['total']) }}</b></div>
                <div class="nvm-pills"><span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>จบแล้ว {{ number_format($summary['jobs']) }} งาน</span></div>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    <nav class="nvm-tabs" aria-label="เลือกช่วงเวลา" data-tour="provider.earnings.period">
        @foreach($periods as $key => $label)
            <a href="{{ route('provider.earnings.index', ['period' => $key]) }}" class="{{ $period === $key ? 'is-on' : '' }}" @if($period === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if($summary['unpriced'] > 0)
        <section class="nvm-card nvm-alert nvm-alert--info" role="status">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt"><b>มี {{ number_format($summary['unpriced']) }} งานที่ไม่ได้ใส่ราคา</b><p>ยอดรวมจึงน้อยกว่าที่คุณได้จริง ครั้งหน้าใส่ราคาที่ตกลงกันในหน้างานก่อนจบงาน</p></div>
        </section>
    @endif

    <section class="nvm-kpis nvm-kpis--3" aria-label="สรุปรายได้" data-tour="provider.earnings.kpis">
        @foreach($kpis as [$label, $en, $value, $img, $foot])
            <div class="nvm-card nvm-kpi">
                <img class="nvm-kpi__img" src="{{ asset('images/nova/'.$img.'.webp') }}" alt="" width="78" height="78" loading="lazy">
                <div class="nvm-kpi__lbl">{{ $label }}</div><div class="nvm-kpi__en nvm-latin">{{ $en }}</div>
                <div class="nvm-kpi__val nvm-num">{{ $value }}</div><div class="nvm-kpi__foot"><small>{{ $foot }}</small></div>
            </div>
        @endforeach
    </section>

    <section class="nvm-card nvm-alert nvm-alert--ok" aria-label="กระเป๋าเงิน" data-tour="provider.earnings.wallet">
        <img class="nvm-alert__img" src="{{ asset('images/nova/icons/wallet.webp') }}" alt="" width="58" height="58" loading="lazy">
        <div class="nvm-alert__txt"><b>ยอดในกระเป๋าเงิน</b><p>รวมเงินทุกอย่างในบัญชีสมาชิกของคุณ ไม่ใช่เฉพาะค่างานช่าง</p></div>
        <div class="nvm-alert__side"><b class="nvm-num">฿{{ $ui::money($walletBalance) }}</b></div>
        <div class="nvm-rd-acts"><a href="{{ route('user.wallet.index') }}" class="nvm-btn nvm-btn--gold nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>ไปที่กระเป๋า</a></div>
    </section>

    @if($bars !== [])
        <section class="nvm-card nvm-box" aria-labelledby="pv-day-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Daily</small><h2 id="pv-day-h">ค่างานรายวัน</h2></div></div>
            <div class="nvm-rd-scroll" style="--n: {{ count($bars) }}">
                <div class="nvm-bars" role="img" aria-label="กราฟค่างานรายวัน{{ $periods[$period] }}">
                    @foreach($bars as $i => $bar)
                        <div class="nvm-bar {{ $bar['is_today'] ? 'is-now' : '' }}" style="--h: {{ $bar['pct'] }}%; --d: {{ $i * 30 }}ms" title="{{ $bar['sub'] }}: ฿{{ $ui::money($bar['earnings']) }} ({{ $bar['jobs'] }} งาน)"><em class="nvm-num">฿{{ $ui::money($bar['earnings']) }}</em><i></i><span>{{ $bar['label'] }}</span></div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="nvm-card nvm-box" aria-labelledby="pv-paid-h" data-tour="provider.earnings.jobs">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Completed jobs</small><h2 id="pv-paid-h">งานที่จบแล้ว</h2></div>
            @if($completedBookings->total() > 0)<a href="{{ route('provider.earnings.export', ['period' => $period]) }}" data-tour="provider.earnings.export">ดาวน์โหลด CSV<svg class="nvm-ico"><use href="#nvm-i-load"/></svg></a>@endif
        </div>
        @if($completedBookings->isEmpty())
            <div class="nvm-empty"><img src="{{ asset('images/nova/wallet/empty.webp') }}" alt="" width="86" height="86" loading="lazy"><b>ยังไม่มีงานที่จบในช่วงนี้</b>จบงานแล้วค่างานจะแสดงที่นี่</div>
        @else
            <div class="nvm-txs nvm-tks">
                @foreach($completedBookings as $booking)
                    @include('provider.partials.job-row', ['booking' => $booking])
                @endforeach
            </div>
            @if($completedBookings->hasPages())<div class="nvm-pager nvm-gap-t">{{ $completedBookings->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
