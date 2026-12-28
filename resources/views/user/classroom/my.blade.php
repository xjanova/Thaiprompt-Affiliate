{{--
    คอร์สของฉัน (user.classroom.my) — คอร์สที่ลงทะเบียนทั้งหมด + ใบประกาศ · ธีมโนวาเต็ม
    Controller: User\ClassroomController@my
    ตัวแปร: summary (ClassroomRewardService::summary), courses (ClassroomPresenter::myCourses — เหมือน GET /api/v1/classroom/my),
            certificates (ClassroomPresenter::certificates), pageTitle
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'คอร์สของฉัน')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-home.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-home.css')) }}">
@endpush

@php
    $inProgress = array_values(array_filter($courses, fn ($c) => empty($c['course_completed'])));
    $finished = array_values(array_filter($courses, fn ($c) => ! empty($c['course_completed'])));
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cr">

<section class="nvm-ph" aria-labelledby="nvm-cv-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.classroom.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ห้องเรียนเศรษฐี</a>
            <div class="nvm-eyebrow nvm-latin">My courses</div>
            <h1 id="nvm-cv-h">คอร์สของฉัน</h1>
            <p class="nvm-ph__lead">คอร์สที่ลงทะเบียนไว้ เรียงตามที่เรียนล่าสุด กดเพื่อเรียนต่อจากบทที่ค้างไว้</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--glass nvm-num">กำลังเรียน {{ count($inProgress) }} · จบแล้ว {{ count($finished) }}</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@include('user.classroom.partials.stats', ['summary' => $summary])

<section aria-labelledby="nvm-cv-prog-h" class="nvm-stack">
    <h2 id="nvm-cv-prog-h" class="nvm-cv-title" data-tour="learn.my-courses.progress">กำลังเรียน</h2>
    @if(empty($inProgress))
        <section class="nvm-card nvm-box">
            <div class="nvm-empty">
                <img src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>ยังไม่มีคอร์สที่กำลังเรียน</b>
                เลือกหลักสูตรที่สนใจแล้วกด "เริ่มเรียน" ได้ฟรี
                <div><a href="{{ route('user.classroom.index') }}#catalog" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-search"/></svg>ดูหลักสูตรทั้งหมด</a></div>
            </div>
        </section>
    @else
        <div class="nvm-cv-grid">
            @foreach($inProgress as $c)
                @include('user.classroom.partials.course-card', ['c' => $c])
            @endforeach
        </div>
    @endif
</section>

@if(! empty($finished))
    <section aria-labelledby="nvm-cv-done-h" class="nvm-stack">
        <h2 id="nvm-cv-done-h" class="nvm-cv-title" data-tour="learn.my-courses.finished">เรียนจบแล้ว</h2>
        <div class="nvm-cv-grid">
            @foreach($finished as $c)
                @include('user.classroom.partials.course-card', ['c' => $c])
            @endforeach
        </div>
    </section>
@endif

<section class="nvm-card nvm-box" aria-labelledby="nvm-cv-cert-h">
    <div class="nvm-sec-h" data-tour="learn.my-courses.certificates">
        <div><small class="nvm-latin">Certificates</small><h2 id="nvm-cv-cert-h">ใบประกาศของฉัน</h2></div>
        <a href="{{ route('user.classroom.certificates') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
    </div>
    <div class="nvm-gap-t">
        @include('user.classroom.partials.certificate-list', ['certificates' => array_slice($certificates, 0, 5)])
    </div>
</section>

</div>
@endsection
