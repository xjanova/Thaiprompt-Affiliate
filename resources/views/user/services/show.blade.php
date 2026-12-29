{{--
    รายละเอียดบริการที่มีราคาอ้างอิง + ฟอร์มเรียกบริการ (ธีมโนวาเต็ม) — ServiceBookingController::show
    ฟอร์มใช้ชุดเดียวกับหน้าหมวดอาชีพ (partials/call-form) ส่งไป POST user.services.store-booking
    ราคาในหน้านี้เป็นราคาอ้างอิงของผู้ให้บริการ ระบบเก็บเฉพาะค่าธรรมเนียมต่อบิล
--}}
@extends('layouts.user-nova')

@section('title', $service->name)

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/orders-shipping.css') }}?v={{ filemtime(public_path('theme-nova/member/orders-shipping.css')) }}"><link rel="stylesheet" href="{{ asset('theme-nova/member/services-nfc.css') }}?v={{ filemtime(public_path('theme-nova/member/services-nfc.css')) }}">@endpush

@php
    $baht = fn ($n) => '฿'.number_format((float) $n, 2);
    $img = $service->main_image;
    $imgUrl = $img ? (preg_match('#^(https?:)?//#', $img) ? $img : asset(str_starts_with($img, '/') ? ltrim($img, '/') : 'storage/'.$img)) : null;
    $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $service->category?->color) ? $service->category->color : null;
    $rating = (float) ($service->average_rating ?? 0);
@endphp

@section('content')
<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="nvm-sns-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ $service->category ? route('user.services.category', $service->category) : route('user.services.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>{{ $service->category->name ?? 'บริการทั้งหมด' }}</a>
            <div class="nvm-eyebrow nvm-latin">Service</div>
            <h1 id="nvm-sns-h">{{ $service->name }}</h1>
            @if($service->short_description)
                <p class="nvm-ph__lead">{{ $service->short_description }}</p>
            @endif
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--gold nvm-num">ราคาอ้างอิง {{ $baht($service->base_price) }}</span>
                <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>{{ $service->duration_minutes ? $service->duration_text : '60 นาที' }}</span>
                @if($service->requires_location)
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg>บริการถึงที่</span>
                @endif
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/lamp.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@if($errors->any())
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt">
            <b>ยังส่งไม่สำเร็จ ตรวจข้อมูลอีกครั้ง</b>
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    </section>
@endif

<div class="nvm-split">
    <div class="nvm-stack">
        <section class="nvm-card nvm-sn-hero-img" aria-label="รูปบริการ">
            <div class="nvm-sn-svc__img" @if($color) style="--c: {{ $color }}" @endif>
                @if($imgUrl)
                    <img src="{{ $imgUrl }}" alt="{{ $service->name }}">
                @else
                    <img class="is-art" src="{{ \App\Support\TradeArt::large($service->category) ?? asset('images/nova/deco/lotus.webp') }}" alt="">
                @endif
                @if($service->category)<span class="nvm-sn-svc__tag">{{ $service->category->name }}</span>@endif
                @if($service->is_featured)<span class="nvm-sn-svc__hot">แนะนำ</span>@endif
            </div>
        </section>

        <section class="nvm-card nvm-box" aria-labelledby="nvm-sns-d-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">About</small><h2 id="nvm-sns-d-h">รายละเอียดบริการ</h2></div></div>
            <div class="nvm-minis" data-tour="service.detail.about">
                <div class="nvm-mini"><small>ระยะเวลา</small><b>{{ $service->duration_minutes ? $service->duration_text : '60 นาที' }}</b></div>
                <div class="nvm-mini"><small>ราคาอ้างอิง</small><b class="nvm-num">{{ $baht($service->base_price) }}</b><x-tpix-price :thb="$service->base_price" /></div>
                <div class="nvm-mini">
                    <small>คะแนน</small>
                    <b class="nvm-sn-stars nvm-sn-stars--lg" aria-label="คะแนน {{ number_format($rating, 1) }} จาก 5">
                        @for($i = 1; $i <= 5; $i++)<span class="{{ $i <= round($rating) ? 'is-on' : '' }}" aria-hidden="true">★</span>@endfor
                        <b class="nvm-num">{{ number_format($rating, 1) }}</b>
                    </b>
                </div>
                <div class="nvm-mini"><small>รีวิว</small><b class="nvm-num">{{ number_format($service->reviews_count ?? 0) }} รีวิว</b></div>
            </div>
            @if($service->description)
                <p class="nvm-desc nvm-gap-t">{{ $service->description }}</p>
            @endif
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ราคานี้เป็นราคาอ้างอิง ราคาจริงตกลงกับ{{ $trade['provider'] }}หลังรับงาน แล้วจ่ายกันโดยตรง</p>
        </section>
    </div>

    <aside class="nvm-card nvm-box nvm-sn-callbox" id="nvm-sn-book" aria-labelledby="nvm-sns-b-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Request</small><h2 id="nvm-sns-b-h">{{ $trade['call'] }}</h2></div></div>
        @include('user.services.partials.call-form', ['category' => $service->category, 'trade' => $trade, 'service' => $service])
    </aside>
</div>

</div>
@endsection
