@extends('layouts.seller-v4')

@section('title', 'กลุ่มลูกค้า')

@php
    $all = (int) collect($segments)->sum('count');
    $meta = \App\Services\Analytics\ShopAnalytics::SEGMENTS;
    $first = collect($segments)->filter(fn ($s) => $s['count'] > 0)->keys()->first();
@endphp

@section('content')
<div class="an-page">
    <x-seller-kit.header title="กลุ่มลูกค้า" crumb="ร้านค้า · วิเคราะห์" subtitle="แบ่งคนที่เคยซื้อออนไลน์กับร้าน ตามว่าซื้อล่าสุดเมื่อไรและกี่ครั้ง เพื่อรู้ว่าควรดูแลใครก่อน">
        <a href="{{ route('seller.coupons.create') }}" class="an-btn"><i class="fas fa-ticket" aria-hidden="true"></i>สร้างคูปอง</a>
    </x-seller-kit.header>

    @include('seller.analytics.partials.nav')

    <section class="tp-card an-card" aria-labelledby="an-seg" data-tour="shop.an-seg.groups">
        <div class="an-card-h"><h2 id="an-seg">ลูกค้าทั้งหมด {{ number_format($all) }} คน</h2></div>
        <x-analytics.bars :items="collect($meta)->map(fn ($m, $key) => [
            'label' => $m[0], 'value' => number_format($segments[$key]['count']).' คน', 'share' => $all > 0 ? $segments[$key]['count'] / $all * 100 : 0,
            'left' => $m[1], 'right' => $all > 0 ? number_format($segments[$key]['count'] / $all * 100).'%' : '', 'href' => $segments[$key]['count'] > 0 ? '#seg-'.$key : null,
        ])->values()->all()" />
    </section>

    @if($all === 0)
        <div class="tp-card an-card"><div class="an-empty"><i class="fas fa-users" aria-hidden="true"></i><strong>ยังไม่มีลูกค้าที่จ่ายเงินแล้ว</strong><p>เมื่อมีออเดอร์แรก ระบบจะจัดกลุ่มลูกค้าให้เอง</p></div></div>
    @endif

    @foreach($meta as $key => [$label, $rule, $todo])
        @continue($segments[$key]['count'] === 0)
        <section class="tp-card an-card" id="seg-{{ $key }}" aria-labelledby="an-seg-{{ $key }}" @if($key === $first) data-tour="shop.an-seg.table" @endif>
            <div class="an-card-h"><h2 id="an-seg-{{ $key }}">{{ $label }} {{ number_format($segments[$key]['count']) }} คน</h2><p>{{ $todo }} กลุ่มนี้เคยซื้อรวม ฿{{ number_format($segments[$key]['spent']) }}</p></div>
            <table class="an-table is-cards is-tri">
                <thead><tr><th>ลูกค้า</th><th class="num">ซื้อล่าสุด</th><th class="num">ซื้อกี่ครั้ง</th><th class="num">ซื้อรวม</th></tr></thead>
                <tbody>
                    @foreach($segments[$key]['people'] as $person)
                        <tr>
                            <td>{{ $person['name'] }}</td>
                            <td class="num" data-label="ซื้อล่าสุด">{{ $person['days'] === 0 ? 'วันนี้' : number_format($person['days']).' วันก่อน' }}</td>
                            <td class="num" data-label="ซื้อกี่ครั้ง">{{ number_format($person['orders']) }}</td>
                            <td class="num" data-label="ซื้อรวม">฿{{ number_format($person['spent']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if($segments[$key]['count'] > count($segments[$key]['people']))
                <p class="an-foot" style="padding-top:12px;">แสดงคนที่ซื้อมากที่สุด {{ count($segments[$key]['people']) }} คน</p>
            @endif
        </section>
    @endforeach
</div>
@endsection
