{{-- โปรไฟล์และบัญชีรับเงิน (provider.profile.edit) — ฟอร์มแยกสองใบ: provider.profile.update และ provider.bank-info.update --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-pf-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Profile</div>
                <h1 id="pv-pf-h">โปรไฟล์และบัญชีรับเงิน</h1>
                <p class="nvm-ph__lead">ข้อมูลที่ลูกค้าเห็นก่อนเรียกคุณ และงานที่คุณรับ</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/account/profile.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    @include('provider.partials.errors')

    <form method="POST" action="{{ route('provider.profile.update') }}" enctype="multipart/form-data" class="nvm-form" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true">
        @csrf @method('PUT')
        <section class="nvm-card nvm-box" aria-labelledby="pv-me-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">About you</small><h2 id="pv-me-h">ข้อมูลของคุณ</h2></div></div>
            @include('provider.partials.person-fields')
        </section>
        <section id="trades" class="nvm-card nvm-box" aria-labelledby="pv-tr-h" data-tour="provider.profile.trades">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Services</small><h2 id="pv-tr-h">งานที่รับ</h2></div></div>
            @include('provider.partials.trade-picker')
        </section>
        <div><button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent" data-tour="provider.profile.save"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>บันทึกโปรไฟล์</button></div>
    </form>

    <form id="bank" method="POST" action="{{ route('provider.bank-info.update') }}" class="nvm-card nvm-box nvm-form" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true" data-tour="provider.profile.bank">
        @csrf @method('PUT')
        <div class="nvm-sec-h"><div><small class="nvm-latin">Bank account</small><h2>บัญชีธนาคาร</h2></div></div>
        <p class="nvm-desc">บัญชีที่แจ้งไว้กับทีมงาน ชื่อบัญชีควรตรงกับบัตรประชาชน</p>
        @include('provider.partials.bank-fields', ['bag' => 'bank'])
        <div><button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent"><svg class="nvm-ico"><use href="#nvm-i-bank"/></svg>บันทึกบัญชีธนาคาร</button></div>
    </form>
</div>
@endsection
