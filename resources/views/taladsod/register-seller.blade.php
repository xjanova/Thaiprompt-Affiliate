{{--
 | สมัครเปิดร้านตลาดไทยพร้อม (taladsod.register-seller) — ธีมโนวาเต็ม (layouts.user-nova)
 | Controller: FreshMarket\HomeController@registerSeller (สมัครแล้ว → ไปหน้าร้านวันนี้)
 | ส่งฟอร์ม POST taladsod.register-seller.store: shop_name*, phone*, address*, latitude*, longitude*, agree_terms*(accepted),
 |   shop_description, province, district, sub_district
 --}}
@extends('layouts.user-nova')

@section('title', 'สมัครเปิดร้านตลาดไทยพร้อม')

@php
    $rsGpOffer = app(\App\Services\Pricing\PricingEngine::class)->newFreshShopOfferText();
    $rsTermsUrl = \Illuminate\Support\Facades\Route::has('terms-of-service') ? route('terms-of-service') : url('/terms');
@endphp

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/taladsod.css') }}?v={{ filemtime(public_path('theme-nova/member/taladsod.css')) }}">@endpush

@section('content')
@include('taladsod.partials.kit-js')
<x-theme-v4.leaflet />

<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="nvm-td-rs-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('taladsod.home') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ตลาดไทยพร้อม</a>
            <div class="nvm-eyebrow nvm-latin">Open your stall</div>
            <h1 id="nvm-td-rs-h">สมัครเปิดร้านตลาดไทยพร้อม</h1>
            <p class="nvm-ph__lead">กรอกข้อมูล 2 นาที แล้วลงเมนูและกดเปิดร้านได้เลย — รถเข็น ตลาดนัด ร้านเล็ก ขายได้ทันที</p>
            <div data-tour="market-shop.register.offer" class="nvm-pills">
                <span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-gift"/></svg>{{ $rsGpOffer }}</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/svc/market.webp') }}" alt="" width="200" height="200">
    </div>
</section>

{{-- session('info') (เช่น "กรุณาสมัครเป็นผู้ขายก่อนค่ะ") แสดงเป็น toast จากโครงโนวาแล้ว — ไม่ทำกล่องซ้ำที่นี่ --}}
<form method="POST" action="{{ route('taladsod.register-seller.store') }}" class="nvm-stack"
      x-data="{ agree: {{ old('agree_terms') ? 'true' : 'false' }}, sending: false }" x-on:submit="sending = true" @pageshow.window="sending = false">
    @csrf
    @if($errors->any())
        <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>สมัครไม่สำเร็จ กรุณาตรวจสอบ</b>
                @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        </section>
    @endif

    @include('taladsod.partials.shop-form', ['shopData' => null])

    <section class="nvm-card nvm-box nvm-form" aria-label="ยอมรับเงื่อนไขและสมัคร">
        <label data-tour="market-shop.register.agree" class="nvm-td-agree">
            <input type="checkbox" name="agree_terms" value="1" x-model="agree">
            <span>
                ฉันยอมรับ<a href="{{ $rsTermsUrl }}" target="_blank" rel="noopener">เงื่อนไขการใช้งาน</a> และเงื่อนไขการขายในตลาดไทยพร้อม:
                ขายสินค้าที่ถูกกฎหมาย ปลอดภัย ราคาตรงกับหน้าร้าน รับ/ยกเลิกออเดอร์ตามจริง และยินยอมให้ระบบบวกค่าธรรมเนียมการขาย (GP) บนราคาร้านเมื่อลูกค้าสั่งออนไลน์ โดยร้านได้รับเต็มราคาที่ตั้งไว้ ({{ \App\Services\Pricing\NewShopGpFree::freshRuleText() }})
            </span>
        </label>
        @error('agree_terms')<span class="nvm-err">{{ $message }}</span>@enderror
        <button data-tour="market-shop.register.submit" type="submit" class="nvm-btn nvm-btn--gold nvm-btn--block nvm-w-full" :disabled="!agree || sending">
            <svg class="nvm-ico"><use href="#nvm-i-store"/></svg><span x-text="sending ? 'กำลังสมัคร…' : 'สมัครเปิดร้าน'">สมัครเปิดร้าน</span>
        </button>
        <span class="nvm-help">สมัครแล้วตั้งเป็น "ร้านเคลื่อนที่" ได้ที่หน้าร้านวันนี้ (สำหรับรถเข็น/ตลาดนัด)</span>
    </section>
</form>

</div>
@endsection
