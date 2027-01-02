{{--
    ใบประกาศของฉัน (user.classroom.certificates) — ทุกใบ ใหม่สุดก่อน · ธีมโนวาเต็ม
    Controller: User\ClassroomController@certificates
    ตัวแปร: certificates (ClassroomPresenter::certificates — เหมือน GET /api/v1/classroom/certificates), pageTitle
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ใบประกาศของฉัน')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
@endpush

@section('content')
<div class="nvm-stack nvm-cv">

<section class="nvm-ph" aria-labelledby="nvm-cv-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.classroom.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ห้องเรียนเศรษฐี</a>
            <div class="nvm-eyebrow nvm-latin">Certificates</div>
            <h1 id="nvm-cv-h">ใบประกาศของฉัน</h1>
            <p class="nvm-ph__lead">ใบประกาศเรียนจบหลักสูตร พิมพ์เป็น A4 ได้ และส่งลิงก์ตรวจสอบให้คนอื่นยืนยันได้ว่าเป็นของจริง</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--glass nvm-num">{{ count($certificates) }} ใบ</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<section class="nvm-card nvm-box" aria-label="รายการใบประกาศ">
    @if(! empty($certificates))
        <p class="nvm-help nvm-cv-fix">ชื่อบนใบสะกดผิดหรืออยากเปลี่ยน <a class="nvm-cv-go" href="{{ route('user.classroom.index') }}#certificate-name">แก้ชื่อบนใบประกาศ</a></p>
    @endif
    @include('user.classroom.partials.certificate-list', ['certificates' => $certificates])
</section>

</div>
@endsection
