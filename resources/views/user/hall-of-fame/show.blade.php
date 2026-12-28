{{--
    ทำเนียบคนเก่ง — 50 อันดับของด้านหนึ่ง (HallOfFameController::show)
    $rows: แถวอันดับ (position, user_id, name, sub, avatar, score) · $standing: อันดับจริงของตัวเอง (null = ยังไม่มีผลงาน)
    $period: ช่วงเวลาที่เลือก (HallOfFamePeriod)
--}}
@extends('layouts.user-nova')

@section('title', $info['title'])

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/hall-of-fame.css') }}?v={{ filemtime(public_path('theme-nova/member/hall-of-fame.css')) }}">
@endpush

@php
    $meId = (int) auth()->id();
    \App\Services\Classroom\CourseHonours::prime(array_column($rows, 'user_id'));
    $podium = array_slice($rows, 0, 3);
    $rest = array_slice($rows, 3);
    $url = fn ($p) => route('user.hall-of-fame.show', ['board' => $board] + $p->query());
    // เปลี่ยนด้านแล้วคงช่วงเวลาที่เลือกไว้
    $keep = $period->query();
@endphp

@section('content')
<div class="nvm-stack hof-tone--{{ $info['tone'] }}">

<section class="nvm-ph hof-hero hof-hero--board" aria-labelledby="hof-h">
    <div class="nvm-ph__bg"></div>
    <div class="hof-spark" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div>
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.hall-of-fame.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ทำเนียบคนเก่ง</a>
            <div class="nvm-eyebrow nvm-latin">{{ $info['latin'] }}</div>
            <h1 id="hof-h"><span class="nvm-foil">{{ $info['title'] }}</span></h1>
            <p class="nvm-ph__lead">{{ $info['lead'] }}</p>
            <div class="nvm-pills" data-tour="network.hall-board.me">
                @if($standing)
                    <span class="nvm-pill nvm-pill--gold"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>อันดับของคุณ <span class="nvm-num">#{{ number_format($standing['position']) }}</span></span>
                    <span class="nvm-pill nvm-pill--glass"><span class="nvm-num">{{ $standing['score'] }}</span> {{ $info['unit'] }}</span>
                @elseif($broken)
                    <span class="nvm-pill nvm-pill--glass">ยังแสดงอันดับไม่ได้</span>
                @elseif($hiddenFromBoard)
                    <span class="nvm-pill nvm-pill--glass">บัญชีนี้ไม่แสดงบนทำเนียบ</span>
                @else
                    <span class="nvm-pill nvm-pill--glass">คุณยังไม่มีอันดับ{{ $period->isAll() ? 'ในด้านนี้' : 'ในช่วงนี้' }}</span>
                @endif
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/hall-of-fame/'.$board.'.webp') }}" alt="" width="320" height="320">
    </div>
</section>

<nav class="hof-tabs" aria-label="เลือกด้าน" data-tour="network.hall-board.tabs" x-data x-init="const on = $el.querySelector('.is-on'); if (on) $el.scrollLeft = on.offsetLeft - ($el.clientWidth - on.offsetWidth) / 2">
    @foreach($boards as $key => $item)
        <a class="{{ $key === $board ? 'is-on' : '' }}" href="{{ route('user.hall-of-fame.show', ['board' => $key] + $keep) }}" @if($key === $board) aria-current="page" @endif>
            <img src="{{ asset('images/hall-of-fame/'.$key.'.webp') }}" alt="" width="320" height="320">{{ $item['title'] }}
        </a>
    @endforeach
</nav>

@if($info['dated'])
    <div class="hof-when" data-tour="network.hall-board.period">
        <nav class="hof-period" aria-label="ช่วงเวลา">
            @foreach(\App\Services\HallOfFame\HallOfFamePeriod::TYPES as $type => $name)
                <a class="{{ $period->type === $type ? 'is-on' : '' }}" href="{{ $url(\App\Services\HallOfFame\HallOfFamePeriod::make($type)) }}" @if($period->type === $type) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
        </nav>
        @unless($period->isAll())
            <div class="hof-step">
                @if($period->previous())
                    <a href="{{ $url($period->previous()) }}" aria-label="ก่อนหน้า {{ $period->previous()->label() }}"><svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
                @else
                    <span></span>
                @endif
                <b>{{ $period->label() }}</b>
                @if($period->next())
                    <a class="is-next" href="{{ $url($period->next()) }}" aria-label="ถัดไป {{ $period->next()->label() }}"><svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
                @else
                    <span></span>
                @endif
            </div>
        @endunless
    </div>
@endif

@if($podium)
    <section class="hof-stage" aria-label="3 อันดับแรก" data-tour="network.hall-board.podium">
        <ol>
            @foreach($podium as $row)
                <li class="hof-pod hof-pod--{{ $row['position'] }} {{ $row['user_id'] === $meId ? 'is-me' : '' }}">
                    @include('user.hall-of-fame._avatar', ['row' => $row, 'frame' => $row['position']])
                    <b class="hof-pod__name">{{ $row['name'] }}</b>
                    <x-course-honours :user="$row['user_id']" :size="$row['position'] === 1 ? 34 : 28" class="hof-cups" />
                    @if($row['sub'])<span class="hof-pod__sub">{{ $row['sub'] }}</span>@endif
                    <span class="hof-pod__base">
                        <span class="hof-pod__no nvm-num">{{ $row['position'] }}</span>
                        <span class="hof-pod__score"><b class="nvm-num">{{ $row['score'] }}</b> {{ $info['unit'] }}</span>
                        @if($row['user_id'] === $meId)<span class="nvm-chip nvm-chip--gold">คุณ</span>@endif
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    @if($rest)
        <section class="nvm-card nvm-box" aria-labelledby="hof-rest-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Top 50</small><h2 id="hof-rest-h">อันดับ 4 ถึง {{ count($rows) }}</h2></div></div>
            <ol class="hof-list" start="4">
                @foreach($rest as $row)
                    <li class="{{ $row['user_id'] === $meId ? 'is-me' : '' }}" @if($row['user_id'] === $meId) aria-current="true" @endif>
                        <i class="hof-no nvm-num">{{ $row['position'] }}</i>
                        @include('user.hall-of-fame._avatar', ['row' => $row, 'frame' => null])
                        <span class="hof-list__who"><b>{{ $row['name'] }}</b>@if($row['sub'])<small>{{ $row['sub'] }}</small>@endif</span>
                        <x-course-honours :user="$row['user_id']" :size="26" class="hof-cups" />
                        @if($row['user_id'] === $meId)<span class="nvm-chip nvm-chip--gold">คุณ</span>@endif
                        <span class="hof-list__score"><b class="nvm-num">{{ $row['score'] }}</b> {{ $info['unit'] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
@elseif($broken)
    <section class="hof-stage hof-stage--none">
        <img src="{{ asset('images/hall-of-fame/frame-1.webp') }}" alt="" width="400" height="400">
        <b>ยังแสดงอันดับไม่ได้</b>
        <p>ด้านนี้ขัดข้องชั่วคราว กรุณากลับมาดูใหม่ภายหลัง</p>
    </section>
@else
    <section class="hof-stage hof-stage--none">
        <img src="{{ asset('images/hall-of-fame/frame-1.webp') }}" alt="" width="400" height="400">
        <b>{{ $period->isAll() ? 'ตำแหน่งแชมป์ยังว่าง' : $period->label().' '.($period->isCurrent() ? 'ยังไม่มีแชมป์' : 'ไม่มีแชมป์') }}</b>
        <p>{{ $period->isCurrent() ? 'คนแรกที่มีผลงานในด้านนี้จะได้กรอบทองอันดับ 1' : 'ไม่มีผลงานในด้านนี้ในช่วงเวลาที่เลือก' }}</p>
    </section>
@endif

<section class="nvm-card nvm-box hof-rule" data-tour="network.hall-board.rule">
    <div>
        <h2>นับอันดับอย่างไร</h2>
        <p>{{ $info['rule'] }} อันดับอัปเดตทุก 10 นาที</p>
        <p>ถ้วยข้างชื่อคือคอร์สที่เจ้าของชื่อเรียนและสอบผ่านใน<a href="{{ route('user.classroom.achievements') }}">ห้องเรียนเศรษฐี</a> เลขที่มุมถ้วยคือจำนวนคอร์ส</p>
    </div>
    @if($info['cta'] && \Illuminate\Support\Facades\Route::has($info['cta'][1]))
        <a class="nvm-btn nvm-btn--gold" href="{{ route($info['cta'][1]) }}">{{ $info['cta'][0] }}</a>
    @endif
</section>

</div>
@endsection
