{{-- ข้อตกลงผู้ขาย (ร้าน e-commerce) — เนื้อหาอยู่ที่ resources/legal/seller-agreement.md (App\Support\Seller\SellerAgreement) --}}
@extends('layouts.frontend-v4')

@section('title', "ข้อตกลงผู้ขาย · ไทยพร้อม")
@section('meta_description', "ข้อตกลงผู้ขาย ร้าน e-commerce บนไทยพร้อม")

@push('styles')
<style>
    .legal-doc { color: var(--ink); line-height: 1.85; font-size: 15px; }
    .legal-doc h2 { font-size: 1.22rem; font-weight: 700; color: var(--ink); margin: 30px 0 12px; display:flex; align-items:center; gap:8px; }
    .legal-doc h3 { font-size: 1.04rem; font-weight: 700; color: var(--deep1); margin: 18px 0 8px; }
    .legal-doc p { margin: 0 0 12px; color: var(--ink2); }
    .legal-doc ul, .legal-doc ol { margin: 0 0 14px; padding-left: 22px; color: var(--ink2); }
    .legal-doc li { margin: 6px 0; }
    .legal-doc a { color: var(--deep1); text-decoration: none; }
    .legal-doc a:hover { text-decoration: underline; }
    .legal-doc strong, .legal-doc b { color: var(--ink); }
    .legal-doc table { width: 100%; border-collapse: collapse; margin: 12px 0; }
    .legal-doc th, .legal-doc td { border: 1px solid color-mix(in srgb, var(--ink2) 25%, transparent); padding: 8px 11px; text-align: left; font-size: 13.5px; }
    .legal-doc th { background: var(--surf); font-weight: 700; color: var(--ink); }
</style>
@endpush

@section('content')
<x-theme-v4.public-header />
<div style="max-width:920px; margin:0 auto; padding:40px clamp(16px,3vw,40px) 60px;">
    <div style="text-align:center; margin-bottom:28px;">
        <h1 style="font-size:clamp(26px,4vw,34px); font-weight:800; color:var(--ink); margin:0;">ข้อตกลงผู้ขาย ร้าน e-commerce</h1>
        <p class="tp-muted" style="margin:8px 0 0; font-size:13px;">ฉบับวันที่ {{ \Illuminate\Support\Carbon::parse(\App\Support\Seller\SellerAgreement::VERSION)->format('d/m/Y') }}</p>
    </div>

    <div class="tp-card legal-doc" style="padding:clamp(20px,4vw,40px); overflow-x:auto;">
        {!! \App\Support\Seller\SellerAgreement::html() !!}

        <h2 data-tour="site.seller-agreement.contact">ติดต่อเรา</h2>
        <ul>
            <li>อีเมล: {{ \App\Support\ContactInfo::supportEmail() }}</li>
            <li><a href="{{ route('terms-of-service') }}">ข้อกำหนดการใช้งาน</a> · <a href="{{ route('privacy-policy') }}">นโยบายความเป็นส่วนตัว</a></li>
        </ul>
    </div>
</div>
<x-theme-v4.public-footer />
@endsection
