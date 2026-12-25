{{--
    ห้องเรียน (user.classroom.index) — สรุปผู้เรียน · คอร์สของฉัน · หลักสูตรทั่วไป · คอร์สผู้ขาย / ไรเดอร์ / ผู้ซื้อ · ธีมโนวาเต็ม
    Controller: User\ClassroomController@index
    ตัวแปร: courses (ClassroomPresenter::courseList — เหมือน GET /api/v1/classroom/courses),
            guides (ClassroomGuideCatalog::all — คู่มือทีละขั้นจากหน้าจอจริง),
            summary (ClassroomRewardService::summary), myCourses (ไม่เกิน 4) + myCourseTotal,
            catalog (ClassroomPresenter::catalog — เหมือน GET /api/v1/classroom/catalog), filters {category, q},
            hasGeneral (มีหลักสูตรทั่วไปเปิดอยู่ไหม — ไม่สนตัวกรอง), pageTitle
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ห้องเรียน')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    @if(! empty($guides))
        <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-guide.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-guide.css')) }}">
    @endif
@endpush

@php
    // ไอคอนตามบทบาทของคอร์ส (ชุดไอคอน nvm-i-*)
    $crIcons = ['seller' => 'store', 'rider' => 'scooter', 'buyer' => 'basket', 'partner' => 'users'];
    $crDuration = fn (int $s) => \App\Models\ClassroomLesson::formatDuration($s);
@endphp

@section('content')
<div class="nvm-stack nvm-cv">

<section class="nvm-ph" aria-labelledby="nvm-cv-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Thai Prompt Classroom</div>
            <h1 id="nvm-cv-h">ห้องเรียน Thai Prompt</h1>
            <p class="nvm-ph__lead">เรียนฟรีทั้งวิดีโอ บทความ และแบบฝึกหัด สะสม XP เก็บตราสัญลักษณ์ รับใบประกาศเมื่อเรียนจบ · คอร์สอบรมตามบทบาทสอบผ่านแล้วรับป้าย "ผ่านการอบรม" แสดงข้างป้ายยืนยันตัวตน</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ไม่บังคับ เปิดร้าน รับงาน หรือสั่งของได้ทันทีเหมือนเดิม</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@if(session('error'))
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt"><b>ทำรายการไม่สำเร็จ</b><p>{{ session('error') }}</p></div>
    </section>
@endif

{{-- สรุปผู้เรียน (XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน) --}}
@include('user.classroom.partials.stats', ['summary' => $summary])
<div class="nvm-cv-row" data-tour="learn.classroom.links">
    <a href="{{ route('user.classroom.my') }}" class="nvm-btn nvm-btn--line nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>คอร์สของฉัน</a>
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-btn nvm-btn--line nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>ตราและอันดับ</a>
    <a href="{{ route('user.classroom.certificates') }}" class="nvm-btn nvm-btn--line nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>ใบประกาศของฉัน</a>
</div>

@if(! empty($myCourses))
    <section aria-labelledby="nvm-cv-my-h" class="nvm-stack">
        <div class="nvm-cv-row nvm-cv-row--between">
            <h2 id="nvm-cv-my-h" class="nvm-cv-title" data-tour="learn.classroom.mine">📚 คอร์สของฉัน · เรียนต่อ</h2>
            @if($myCourseTotal > count($myCourses))
                <a href="{{ route('user.classroom.my') }}" class="nvm-cv-go">ดูทั้งหมด {{ $myCourseTotal }} คอร์ส<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            @endif
        </div>
        <div class="nvm-cv-grid">
            @foreach($myCourses as $c)
                @include('user.classroom.partials.course-card', ['c' => $c])
            @endforeach
        </div>
    </section>
@endif

@if($hasGeneral)
    @php
        $catFilter = (string) ($filters['category'] ?? '');
        $qFilter = (string) ($filters['q'] ?? '');
        $audFilter = (string) ($filters['audience'] ?? '');
    @endphp
    <section aria-labelledby="nvm-cv-cat-h" class="nvm-stack" id="catalog">
        <div class="nvm-cv-row nvm-cv-row--between">
            <h2 id="nvm-cv-cat-h" class="nvm-cv-title">🎒 หลักสูตรทั้งหมด</h2>
            <span class="nvm-help">เรียนฟรี เรียนจบรับ XP และใบประกาศ</span>
        </div>
        @if(! empty($catalog['audiences']))
            {{-- 👥 (2026-12-20) หลักสูตรแยกตามกลุ่ม ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์ --}}
            <ul class="nvm-cv-chips" aria-label="กลุ่มผู้เรียน">
                <li><a href="{{ route('user.classroom.index', array_filter(['category' => $catFilter, 'q' => $qFilter])) }}#catalog" class="nvm-cv-chipbtn {{ $audFilter === '' ? 'is-on' : '' }}" @if($audFilter === '') aria-current="true" @endif>ทุกกลุ่ม</a></li>
                @foreach($catalog['audiences'] as $aud)
                    <li>
                        <a href="{{ route('user.classroom.index', array_filter(['audience' => $aud['key'], 'category' => $catFilter, 'q' => $qFilter])) }}#catalog"
                           class="nvm-cv-chipbtn {{ $audFilter === $aud['key'] ? 'is-on' : '' }}" @if($audFilter === $aud['key']) aria-current="true" @endif>
                            <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-{{ $crIcons[$aud['key']] ?? 'award' }}"/></svg>{{ $aud['label'] }} <small class="nvm-num">{{ $aud['course_count'] }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <form method="GET" action="{{ route('user.classroom.index') }}#catalog" class="nvm-cv-search" data-tour="learn.classroom.search" role="search">
            @if($audFilter !== '')
                <input type="hidden" name="audience" value="{{ $audFilter }}">
            @endif
            @if($catFilter !== '')
                <input type="hidden" name="category" value="{{ $catFilter }}">
            @endif
            <label class="nvm-sr" for="cv-q">ค้นหาหลักสูตร</label>
            <input id="cv-q" type="search" name="q" value="{{ $qFilter }}" maxlength="100" class="nvm-input" placeholder="ค้นหาชื่อหลักสูตร หรือคำอธิบาย">
            <button type="submit" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-search"/></svg>ค้นหา</button>
            @if($qFilter !== '' || $catFilter !== '' || $audFilter !== '')
                <a href="{{ route('user.classroom.index') }}#catalog" class="nvm-btn nvm-btn--line">ล้าง</a>
            @endif
        </form>
        @if(! empty($catalog['categories']))
            <ul class="nvm-cv-chips" aria-label="หมวดหลักสูตร">
                <li><a href="{{ route('user.classroom.index', array_filter(['audience' => $audFilter, 'q' => $qFilter])) }}#catalog" class="nvm-cv-chipbtn {{ $catFilter === '' ? 'is-on' : '' }}" @if($catFilter === '') aria-current="true" @endif>ทั้งหมด</a></li>
                @foreach($catalog['categories'] as $cat)
                    <li>
                        <a href="{{ route('user.classroom.index', array_filter(['audience' => $audFilter, 'category' => $cat['slug'], 'q' => $qFilter])) }}#catalog"
                           class="nvm-cv-chipbtn {{ $catFilter === $cat['slug'] ? 'is-on' : '' }}" @if($catFilter === $cat['slug']) aria-current="true" @endif>
                            @if($cat['icon'])<span aria-hidden="true">{{ $cat['icon'] }}</span>@endif{{ $cat['name'] }} <small class="nvm-num">{{ $cat['course_count'] }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if(empty($catalog['courses']))
            <section class="nvm-card nvm-box">
                <div class="nvm-empty">
                    <img src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ไม่พบหลักสูตรที่ตรงกับการค้นหา</b>
                    ลองเปลี่ยนคำค้น หรือเลือกหมวด "ทั้งหมด"
                </div>
            </section>
        @else
            <div class="nvm-cv-grid">
                @foreach($catalog['courses'] as $c)
                    @include('user.classroom.partials.course-card', ['c' => $c])
                @endforeach
            </div>
        @endif
    </section>
@endif

@if(empty($courses) && ! $hasGeneral)
    <section class="nvm-card nvm-box">
        <div class="nvm-empty">
            <img src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีคอร์สเปิดสอน</b>
            แอดมินกำลังเตรียมบทเรียน กลับมาดูใหม่เร็วๆ นี้
        </div>
    </section>
@elseif(! empty($courses))
    <div class="nvm-cv-row nvm-cv-row--between" data-tour="learn.classroom.role">
        <h2 class="nvm-cv-title">🎓 อบรมตามบทบาท</h2>
        <span class="nvm-help">สอบผ่านรับป้าย "ผ่านการอบรม" · ร้านใหม่และไรเดอร์ใหม่ต้องสอบผ่านก่อนเริ่ม</span>
    </div>
    <div class="nvm-cv-grid">
        @foreach($courses as $course)
            @php
                $done = $course['lesson_count'] > 0 && $course['completed_lessons'] >= $course['lesson_count'];
            @endphp
            <a href="{{ route('user.classroom.course', $course['id']) }}" class="nvm-card nvm-cv-course">
                <div class="nvm-cv-course__top">
                    <span class="nvm-cv-course__ic"><svg class="nvm-ico"><use href="#nvm-i-{{ $crIcons[$course['role']] ?? 'award' }}"/></svg></span>
                    <div class="nvm-cv-course__txt">
                        <div class="nvm-cv-row">
                            <span class="nvm-chip nvm-chip--info">{{ $course['role_label'] }}</span>
                            @if($course['certified'])
                                <x-training-badge :badge="['certified' => true, 'role' => $course['role'], 'label' => \App\Services\Classroom\TrainingBadge::label($course['role']), 'needs_refresh' => $course['needs_refresh']]" :size="22" label />
                            @endif
                        </div>
                        <h2>{{ $course['title'] }}</h2>
                    </div>
                </div>
                @if($course['description'])
                    <p>{{ \Illuminate\Support\Str::limit($course['description'], 160) }}</p>
                @endif

                <ul class="nvm-cv-meta">
                    <li><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ number_format($course['lesson_count']) }} บท</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>{{ $crDuration($course['total_seconds']) }}</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>สอบ {{ $course['question_count'] }} ข้อ (ผ่าน {{ $course['pass_score'] }})</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>+{{ $course['points_reward'] }} คะแนน</li>
                </ul>

                <div class="nvm-meter nvm-cv-bar {{ $done ? 'is-ok' : '' }}">
                    <div class="nvm-meter__row"><span>เรียนแล้ว {{ $course['completed_lessons'] }}/{{ $course['lesson_count'] }} บท</span><b class="nvm-num">{{ $course['progress_pct'] }}%</b></div>
                    <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $course['progress_pct'] }}" aria-label="ความคืบหน้าคอร์ส{{ $course['role_label'] }}"><i style="--w: {{ (int) $course['progress_pct'] }}%"></i></div>
                </div>

                <div class="nvm-cv-row nvm-cv-row--between">
                    @if($course['certified'] && $course['needs_refresh'])
                        <span class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>กติกาอัปเดตแล้ว ควรทบทวน</span>
                    @elseif($course['certified'])
                        <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผ่านการอบรมแล้ว</span>
                    @elseif($course['lesson_count'] === 0)
                        <span class="nvm-chip"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>บทเรียนเร็วๆ นี้</span>
                    @elseif($done)
                        <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>พร้อมสอบแล้ว</span>
                    @else
                        <span class="nvm-chip nvm-chip--gold">กำลังเรียน</span>
                    @endif
                    <span class="nvm-cv-go">เข้าเรียน<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
                </div>
            </a>
        @endforeach
    </div>
@endif

@if(! empty($guides))
    <section aria-labelledby="nvm-cg-list-h" class="nvm-stack">
        <div class="nvm-cv-row nvm-cv-row--between" data-tour="learn.classroom.guides">
            <h2 id="nvm-cg-list-h" class="nvm-cv-title">📖 คู่มือใช้งานจากหน้าจอจริง</h2>
            <span class="nvm-help">ไม่ต้องสอบ อ่านทบทวนได้ทุกเมื่อ</span>
        </div>
        <div class="nvm-cv-grid">
            @foreach($guides as $g)
                @include('user.classroom.partials.guide-card', ['g' => $g])
            @endforeach
        </div>
    </section>
@endif

</div>
@endsection
