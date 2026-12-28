{{-- ต้องเชื่อมบัญชี LINE ก่อนสมัครบนเว็บ (provider.line-required) --}}
@extends('layouts.provider-nova')

@section('title', 'เชื่อมบัญชี LINE ก่อนสมัคร')

@section('content')
<div class="nvm-stack">
    <section class="nvm-card nvm-box" aria-labelledby="pv-line-h">
        <div class="nvm-rd-head">
            <span class="nvm-rd-badge is-ok"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg></span>
            <div>
                <h1 id="pv-line-h">เชื่อมบัญชี LINE ก่อนสมัคร</h1>
                <p>สมัครรับงานช่างและบริการบนเว็บต้องเชื่อม LINE ไว้หนึ่งครั้ง เพื่อผูกใบสมัครกับตัวคุณและเข้าสู่ระบบได้ง่าย เสร็จแล้วกลับมากรอกใบสมัครต่อ</p>
            </div>
        </div>
        <div class="nvm-rd-acts nvm-gap-t">
            <a class="nvm-btn nvm-btn--gold" href="{{ route('line.link') }}"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg>เชื่อมบัญชี LINE</a>
            <a class="nvm-btn nvm-btn--line" href="{{ route('user.tickets.create') }}">เชื่อมไม่ได้ แจ้งทีมงาน</a>
        </div>
    </section>
</div>
@endsection
