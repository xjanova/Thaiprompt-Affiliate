{{--
    บัตรสมาชิก (ธีมโนวาเต็ม) — User\IdCardController::member
    ตัวแปร: $user, $currentRank, $hasPhoto, $canInvite, $card (ชุดข้อมูลของตัววาด), $fontsUrl
    แบบบัตรแอดมินเป็นคนเลือกที่ /admin/id-card หน้านี้ดู ดาวน์โหลด พิมพ์ แชร์ และจัดตำแหน่งรูปของตัวเองได้
--}}
@extends('layouts.user-nova')

@section('title', 'บัตรสมาชิก')

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/user-misc.css') }}?v={{ filemtime(public_path('theme-nova/member/user-misc.css')) }}">@endpush

@php
    $rankNameTh = $currentRank?->name_th ?? 'ยังไม่มีระดับ';
    $rankStars = max(0, (int) $currentRank?->stars);
    $privileges = $currentRank && $currentRank->privileges ? $currentRank->getPrivilegesWithDescriptions() : [];
@endphp

@section('content')

<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="nvm-um-idc-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.ranks.dashboard') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ระดับสมาชิก</a>
            <div class="nvm-eyebrow nvm-latin">Member card</div>
            <h1 id="nvm-um-idc-h">บัตรสมาชิก</h1>
            <p class="nvm-ph__lead">ใช้แสดงตัวในมือถือ เก็บเป็นรูป หรือพิมพ์เป็นบัตรจริงได้ ลวดลายเปลี่ยนตามระดับของคุณ</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--gold"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>{{ $currentRank ? 'ระดับ'.$rankNameTh : $rankNameTh }}</span>
                <span class="nvm-pill nvm-pill--glass nvm-num"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>{{ $card['data']['barcode'] }}</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/account/idcard.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@include('user.partials.id-card-panel', ['file' => 'thaiprompt-member-card', 'cropUrl' => route('user.ranks.id-card.crop'), 'inviteUrl' => $canInvite ? route('user.mlm.referral') : null, 'photoHint' => $hasPhoto ? null : ['บัตรยังไม่มีรูปของคุณ ใส่รูปในโปรไฟล์แล้วรูปจะขึ้นบนบัตรเอง', route('user.profile'), 'ไปที่โปรไฟล์']])

{{-- ── ข้อมูลระดับ ─────────────────────────────────────────── --}}
<section class="nvm-kpis nvm-kpis--3" data-tour="network.id-card.stats" aria-label="ข้อมูลสมาชิก">
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/brand/tabbar-kanok-medallion.webp') }}" alt="" width="78" height="78" loading="lazy">
        <div class="nvm-kpi__lbl">ระดับปัจจุบัน</div>
        <div class="nvm-kpi__en nvm-latin">Current rank</div>
        <div class="nvm-kpi__val">{{ $rankNameTh }}</div>
        <div class="nvm-kpi__foot"><small>{{ $rankStars > 0 ? str_repeat('★', min($rankStars, 10)) : 'ยังไม่มีดาว' }}</small></div>
    </div>
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/deco/crystal.webp') }}" alt="" width="78" height="78" loading="lazy">
        <div class="nvm-kpi__lbl">คะแนนสะสม</div>
        <div class="nvm-kpi__en nvm-latin">Rank points</div>
        <div class="nvm-kpi__val nvm-num">{{ number_format((int) ($user->rank_points ?? 0)) }}</div>
        <div class="nvm-kpi__foot"><small>สะสมเพื่อเลื่อนระดับ</small></div>
    </div>
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/deco/lantern.webp') }}" alt="" width="78" height="78" loading="lazy">
        <div class="nvm-kpi__lbl">วันที่เป็นสมาชิก</div>
        <div class="nvm-kpi__en nvm-latin">Days with us</div>
        <div class="nvm-kpi__val nvm-num">{{ number_format((int) $user->created_at?->diffInDays(now())) }}</div>
        <div class="nvm-kpi__foot"><small>ตั้งแต่ {{ $user->created_at?->locale('th')->translatedFormat('j M Y') }}</small></div>
    </div>
</section>

@if(count($privileges))
    <section class="nvm-card nvm-box" aria-labelledby="nvm-um-idc-perk">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Privileges</small><h2 id="nvm-um-idc-perk">สิทธิพิเศษของคุณ</h2></div></div>
        <ul class="nvm-um-feats nvm-um-feats--grid">
            @foreach($privileges as $privilege)
                <li>
                    <span class="nvm-um-ic nvm-um-ic--txt" aria-hidden="true">{{ $privilege['icon'] ?? '★' }}</span>
                    <span><b>{{ $privilege['name_th'] ?? ($privilege['name'] ?? '') }}</b></span>
                </li>
            @endforeach
        </ul>
    </section>
@endif

</div>
@endsection
