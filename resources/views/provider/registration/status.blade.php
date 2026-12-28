{{-- สถานะใบสมัคร (provider.register.status) — รอตรวจ หรือไม่ผ่าน (อนุมัติแล้วถูกพาไปแดชบอร์ด) — ตัวแปร: provider, pageTitle --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php
    $rejected = $provider->verification_status === 'rejected';
    $steps = [
        ['label' => 'ส่งใบสมัคร', 'state' => 'done', 'sub' => \App\Support\RiderWebUi::date($provider->created_at, false)],
        ['label' => 'ทีมงานตรวจ', 'state' => $rejected ? 'stopped' : 'current', 'sub' => $rejected ? 'ไม่ผ่าน' : 'กำลังตรวจ'],
        ['label' => 'เริ่มรับงาน', 'state' => 'todo', 'sub' => null],
    ];
@endphp

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-st-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Application</div>
                <h1 id="pv-st-h">สถานะใบสมัคร</h1>
                <p class="nvm-ph__lead">สมัครรับงานช่างและบริการ</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/account/'.($rejected ? 'support' : 'shield').'.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    <section class="nvm-card nvm-box" aria-labelledby="pv-cur-h" data-tour="provider.status.current">
        <div class="nvm-rd-head">
            <span class="nvm-rd-badge {{ $rejected ? 'is-bad' : '' }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $rejected ? 'x' : 'clock' }}"/></svg></span>
            <div>
                <h2 id="pv-cur-h">{{ $rejected ? 'ยังไม่ผ่าน' : 'รอทีมงานตรวจ' }}</h2>
                <p>{{ $rejected ? ($provider->rejection_reason ?: 'ทีมงานไม่ได้ระบุเหตุผลไว้ สอบถามได้ที่แจ้งปัญหา') : 'ปกติใช้เวลา 1-2 วันทำการ รู้ผลแล้วจะแจ้งเตือนทันที' }}</p>
            </div>
        </div>
        <div class="nvm-rd-acts nvm-gap-t">
            @if($rejected)<a class="nvm-btn nvm-btn--gold" href="{{ route('provider.register') }}"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>แก้ใบสมัครแล้วส่งใหม่</a>@endif
            <a class="nvm-btn nvm-btn--line" href="{{ route('user.tickets.create') }}">สอบถามทีมงาน</a>
        </div>
        <div class="nvm-gap-t">@include('user.rider.partials.steps', ['steps' => $steps, 'stepsLabel' => 'ขั้นตอนการสมัคร'])</div>
    </section>

    <section class="nvm-card nvm-box" aria-labelledby="pv-sum-h" data-tour="provider.status.summary">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Summary</small><h2 id="pv-sum-h">ข้อมูลที่ส่งไว้</h2></div><a href="{{ route('provider.profile.edit') }}">แก้ไข<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a></div>
        <dl class="nvm-kv">
            <dt>ชื่อที่ลูกค้าเห็น</dt><dd>{{ $provider->display_name ?: $provider->name }}</dd>
            <dt>เบอร์โทร</dt><dd class="nvm-num">{{ $provider->phone }}</dd>
            <dt>งานที่รับ</dt><dd>{{ $provider->categories->pluck('name')->join(', ') ?: 'ยังไม่เลือก' }}</dd>
            <dt>พื้นที่รับงาน</dt><dd>{{ $provider->service_all_areas ? 'ทุกที่ใกล้ตัว' : ($provider->areas->pluck('name')->join(', ') ?: 'ยังไม่เลือก') }}</dd>
        </dl>
    </section>

    <x-nova.learn-banner :user="auth()->user()" />
</div>
@endsection
