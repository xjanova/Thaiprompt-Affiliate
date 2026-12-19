{{--
 | หน้าร้านของผู้ขาย (/store/{slug}) ตามเลย์เอาต์ที่ผู้ขายจัดเอง — ธีม V4 (frontend-v4)
 | ข้อมูลจาก VendorStoreController@show: $store, $products (paginator), $categories, $stats, $layoutSettings, $featuredProducts,
 |   $coupons, $reviews, $isFollowing, $contact
 | หน้าตาตามเทมเพลต V5 ที่ร้านเลือก (Royal Night / Fresh Cream / Gallery Minimal) — วาดผ่าน vendor-store.partials.storefront
 |
 | 🔒 ความปลอดภัย: สี/ลิงก์/CSS/เนื้อหาท้ายร้านที่ผู้ขายกรอก ผ่านการล้างทุกครั้ง (StoreTheme / SafeHtml)
 |    และ "โค้ด JavaScript เพิ่มเติม" ของร้านจะไม่ถูกรันบนหน้าสาธารณะ — หน้านี้อยู่โดเมนเดียวกับระบบหลัก
 |    โค้ดของผู้ขายจะอ่าน session/คุกกี้ของผู้ซื้อและแอดมินที่เข้าชมได้
 --}}
@extends('layouts.frontend-v4')

@section('title', $layoutSettings->meta_title ?: $store->store_name)
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) ($layoutSettings->meta_description ?: ($store->store_description ?: 'ร้านค้าออนไลน์บนไทยพร๊อมท์'))), 160))

@section('meta')
    @if($layoutSettings->meta_keywords)
        <meta name="keywords" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $layoutSettings->meta_keywords), 250) }}">
    @endif
@endsection

@php
    $vsCss = \App\Support\Shop\StoreTheme::css($layoutSettings->custom_css ?? null);
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="shop" :search="true" />

@include('vendor-store.partials.storefront', [
    'store' => $store,
    'layoutSettings' => $layoutSettings,
    'products' => $products ?? null,
    'categories' => $categories ?? collect(),
    'featuredProducts' => $featuredProducts ?? collect(),
    'stats' => $stats ?? [],
    'coupons' => $coupons ?? [],
    'reviews' => $reviews ?? null,
    'isFollowing' => $isFollowing ?? false,
    'contact' => $contact ?? null,
    'isPreview' => false,
])

{{-- CSS เพิ่มเติมของร้าน — push หลังสไตล์เทมเพลต เพื่อให้ร้านเขียนทับได้ --}}
@if($vsCss !== '')
    @push('styles')
    <style>{!! $vsCss !!}</style>
    @endpush
@endif

<x-theme-v4.public-footer />
<x-eve.widget surface="storefront" />
@endsection
