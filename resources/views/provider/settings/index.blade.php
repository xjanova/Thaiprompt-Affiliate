{{-- ตั้งค่ารับงาน (provider.settings.index → PUT provider.settings.update) — มีเฉพาะค่าที่ระบบใช้หางานจริง --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-set-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Job settings</div>
                <h1 id="pv-set-h">ตั้งค่ารับงาน</h1>
                <p class="nvm-ph__lead">บอกระบบว่าจะรับงานเมื่อไร ที่ไหน และให้กดรับแทนหรือไม่</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/account/key.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    @include('provider.partials.errors')

    <form method="POST" action="{{ route('provider.settings.update') }}" class="nvm-form" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true">
        @csrf @method('PUT')
        <section id="hours" class="nvm-card nvm-box" aria-labelledby="pv-hr-h" data-tour="provider.settings.hours">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Working hours</small><h2 id="pv-hr-h">เวลาทำงาน</h2></div></div>
            @include('provider.partials.work-hours')
        </section>
        <section class="nvm-card nvm-box" aria-labelledby="pv-ar-h" data-tour="provider.settings.areas">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Areas</small><h2 id="pv-ar-h">พื้นที่รับงาน</h2></div></div>
            @include('provider.partials.area-picker')
        </section>
        <section class="nvm-card nvm-box" aria-labelledby="pv-au-h" data-tour="provider.settings.auto">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Auto accept</small><h2 id="pv-au-h">การรับงาน</h2></div></div>
            @include('provider.partials.auto-accept')
        </section>
        <div class="nvm-rd-acts">
            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent" data-tour="provider.settings.save"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>บันทึกการตั้งค่า</button>
            <a class="nvm-btn nvm-btn--line" href="{{ route('provider.profile.edit') }}#trades">เปลี่ยนประเภทงานที่รับ</a>
        </div>
    </form>
</div>
@endsection
