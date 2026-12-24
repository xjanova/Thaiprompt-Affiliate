{{--
    บัตรไรเดอร์ (user.rider.card) — User\IdCardController::rider เฉพาะไรเดอร์ที่อนุมัติแล้ว
    ตัวแปร: $rider, $card (ชุดข้อมูลของตัววาด), $fontsUrl · แบบบัตรแอดมินเป็นคนเลือก
--}}
@extends('layouts.user-nova')

@section('title', 'บัตรไรเดอร์')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/rider.css') }}?v={{ filemtime(public_path('theme-nova/member/rider.css')) }}">
@endpush

@section('content')
<div class="nvm-stack">
    @include('user.rider.partials.nav', ['rider' => $rider, 'active' => 'card'])

    <section class="nvm-ph" aria-labelledby="nvm-rd-card-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Rider card</div>
                <h1 id="nvm-rd-card-h">บัตรไรเดอร์</h1>
                <p class="nvm-ph__lead">แสดงให้ร้านและลูกค้าดูตอนรับส่งของ หรือพิมพ์ใส่สายคล้องคอ ลูกค้าสแกน QR แล้วเห็นชื่อ รูป และสถานะล่าสุดของคุณ</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/account/idcard.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    @include('user.partials.id-card-panel', ['file' => 'thaiprompt-rider-card', 'photoHint' => $card['data']['photo'] ? null : ['บัตรยังไม่มีรูปของคุณ อัปโหลดรูปถ่ายหน้าตรงแล้วรูปจะขึ้นบนบัตรเอง', route('user.rider.documents'), 'ไปที่เอกสาร']])
</div>
@endsection
