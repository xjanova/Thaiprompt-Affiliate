{{--
    ความสำเร็จในห้องเรียน (user.classroom.achievements) — สรุป · ตราสัญลักษณ์ (ความคืบหน้า) · อันดับ XP 30 วันล่าสุด · ธีมโนวาเต็ม
    Controller: User\ClassroomController@achievements
    ตัวแปร: summary (ClassroomRewardService::summary), badges (badgeBoard), leaderboard (leaderboard(viewer, 30) — ชื่อย่อเพื่อความเป็นส่วนตัว), pageTitle
    ⚠️ XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน ไม่แลกเหรียญ/กระเป๋าเงิน
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ความสำเร็จในห้องเรียนเศรษฐี')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-home.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-home.css')) }}">
@endpush

@php
    $level = $summary['level'] ?? ['level' => 1, 'xp' => 0, 'level_floor' => 0, 'next_level_xp' => 100, 'progress_pct' => 0];
    $earned = array_values(array_filter($badges, fn ($b) => $b['earned']));
    $locked = array_values(array_filter($badges, fn ($b) => ! $b['earned']));
    \App\Services\Classroom\CourseHonours::prime(array_column($leaderboard, 'user_id'));
    $cabinet = \App\Services\Classroom\CourseHonours::cabinet((int) auth()->id());
    $meInBoard = collect($leaderboard)->contains(fn ($r) => $r['is_me']);
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cr">

<section class="nvm-ph" aria-labelledby="nvm-cv-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.classroom.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ห้องเรียนเศรษฐี</a>
            <div class="nvm-eyebrow nvm-latin">Achievements</div>
            <h1 id="nvm-cv-h">ตราสัญลักษณ์และอันดับ</h1>
            <p class="nvm-ph__lead">เรียนจบบท ทำแบบฝึกหัด และเรียนจบหลักสูตรเพื่อสะสม XP เลื่อนเลเวล และปลดล็อกตราสัญลักษณ์</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--gold nvm-num">เลเวล {{ (int) $level['level'] }}</span>
                <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>XP ใช้จัดอันดับและเลเวลเท่านั้น ไม่ใช่เงิน</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/garland.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@include('user.classroom.partials.stats', ['summary' => $summary])

<section class="nvm-card nvm-box" data-tour="learn.achievements.level" aria-labelledby="nvm-cv-lv-h">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Level</small><h2 id="nvm-cv-lv-h">เลเวล {{ (int) $level['level'] }}</h2></div></div>
    <div class="nvm-meter nvm-cv-bar">
        <div class="nvm-meter__row">
            <span>มี <b class="nvm-num">{{ number_format((int) $level['xp']) }}</b> XP · เลเวลถัดไปที่ <b class="nvm-num">{{ number_format((int) $level['next_level_xp']) }}</b> XP</span>
            <b class="nvm-num">{{ (int) $level['progress_pct'] }}%</b>
        </div>
        <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $level['progress_pct'] }}" aria-label="ความคืบหน้าสู่เลเวลถัดไป"><i style="--w: {{ (int) $level['progress_pct'] }}%"></i></div>
    </div>
</section>

@if($cabinet)
<section class="nvm-card nvm-box" aria-labelledby="nvm-cv-cup-h">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Trophies</small><h2 id="nvm-cv-cup-h">ตู้ถ้วยเกียรติยศ</h2></div>
        <span class="nvm-chip nvm-chip--gold nvm-num">ผ่านแล้ว {{ array_sum(array_column($cabinet, 'count')) }}/{{ array_sum(array_column($cabinet, 'total')) }} คอร์ส</span>
    </div>
    <p class="nvm-help">สอบผ่านคอร์สไหน ได้ถ้วยของสายนั้นติดท้ายชื่อคุณบนทุกทำเนียบ</p>
    <div class="nvm-cv-cups nvm-gap-t">
        @foreach($cabinet as $cup)
            <details class="nvm-cv-cup {{ $cup['count'] > 0 ? 'is-won' : '' }}">
                <summary>
                    <img src="{{ $cup['image'] }}" alt="" width="256" height="256" loading="lazy">
                    <b>{{ $cup['label'] }}</b>
                    <span class="nvm-num">{{ $cup['count'] }}/{{ $cup['total'] }} คอร์ส</span>
                </summary>
                <ul>
                    @foreach($cup['courses'] as $c)
                        <li class="{{ $c['passed'] ? 'is-ok' : '' }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $c['passed'] ? 'check' : 'arrow' }}"/></svg><a href="{{ route('user.classroom.course', $c['id']) }}">{{ $c['title'] }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
</section>
@endif

<section class="nvm-card nvm-box" aria-labelledby="nvm-cv-bd-h">
    <div class="nvm-sec-h" data-tour="learn.achievements.badges">
        <div><small class="nvm-latin">Badges</small><h2 id="nvm-cv-bd-h">ตราสัญลักษณ์</h2></div>
        <span class="nvm-chip nvm-chip--gold nvm-num">ได้แล้ว {{ count($earned) }}/{{ count($badges) }}</span>
    </div>
    @if(empty($badges))
        <div class="nvm-empty">
            <img src="{{ asset('images/nova/deco/garland.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีตราสัญลักษณ์</b>
            แอดมินกำลังเตรียมตราให้สะสม กลับมาดูใหม่เร็วๆ นี้
        </div>
    @else
        <div class="nvm-cv-badges nvm-gap-t">
            @foreach(array_merge($earned, $locked) as $b)
                @php
                    $bTarget = max(1, (int) $b['progress_target']);
                    $bPct = (int) min(100, floor(((int) $b['progress_current']) * 100 / $bTarget));
                @endphp
                <div class="nvm-cv-badge {{ $b['earned'] ? 'is-earned' : 'is-locked' }}" data-tour="learn.achievements.badge" data-color="{{ $b['color'] }}">
                    <span class="nvm-cv-badge__ic" aria-hidden="true">{{ $b['icon'] }}</span>
                    <div class="nvm-cv-badge__t">
                        <b>{{ $b['name'] }}</b>
                        @if($b['description'])
                            <p>{{ $b['description'] }}</p>
                        @endif
                        <div class="nvm-meter nvm-cv-bar {{ $b['earned'] ? 'is-ok' : '' }}">
                            <div class="nvm-meter__row">
                                <span class="nvm-cv-small">{{ $b['earned'] ? 'ได้รับแล้ว' : $b['rule_label'] }}</span>
                                <b class="nvm-num nvm-cv-small">{{ (int) $b['progress_current'] }}/{{ $bTarget }}</b>
                            </div>
                            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $bPct }}" aria-label="ความคืบหน้าตรา {{ $b['name'] }}"><i style="--w: {{ $bPct }}%"></i></div>
                        </div>
                        @if($b['xp_reward'] > 0)
                            <p class="nvm-cv-small">ได้ตรานี้ +{{ $b['xp_reward'] }} XP</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>

<section class="nvm-card nvm-box" aria-labelledby="nvm-cv-lb-h">
    <div class="nvm-sec-h" data-tour="learn.achievements.board">
        <div><small class="nvm-latin">Leaderboard</small><h2 id="nvm-cv-lb-h">อันดับ XP 30 วันล่าสุด</h2></div>
    </div>
    @if(empty($leaderboard))
        <div class="nvm-empty">
            <img src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีใครสะสม XP ในช่วงนี้</b>
            เริ่มเรียนบทแรกแล้วขึ้นอันดับเป็นคนแรกได้เลย
        </div>
    @else
        <div class="nvm-table-wrap nvm-gap-t">
            <table class="nvm-table nvm-cv-board">
                <thead>
                    <tr><th class="c">อันดับ</th><th>สมาชิก</th><th class="r">XP</th></tr>
                </thead>
                <tbody>
                    @foreach($leaderboard as $row)
                        <tr class="{{ $row['is_me'] ? 'is-me' : '' }}">
                            <td class="c"><span class="nvm-cv-rank {{ $row['rank'] <= 3 ? 'is-top' : '' }} nvm-num">{{ $row['rank'] }}</span></td>
                            <td>{{ $row['name'] }} <x-course-honours :user="$row['user_id']" />@if($row['is_me']) <span class="nvm-chip nvm-chip--gold">คุณ</span>@endif</td>
                            <td class="r nvm-num">{{ number_format($row['xp']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @unless($meInBoard || \App\Support\BoardVisibility::isHidden(auth()->user()))
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>คุณยังไม่อยู่ในตาราง เรียนจบบทหรือทำแบบฝึกหัดผ่านเพื่อสะสม XP</span></p>
        @endunless
    @endif
</section>

</div>
@endsection
