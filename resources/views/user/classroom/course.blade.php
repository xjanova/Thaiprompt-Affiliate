{{--
    คอร์ส (user.classroom.course) — บทเรียน (จัดตามโมดูล) + ลงทะเบียน/เรียนต่อ + สถานะสอบ + ใบประกาศ · ธีมโนวาเต็ม
    Controller: User\ClassroomController@course
    ตัวแปร: course (ClassroomPresenter::courseDetail — เหมือน GET /api/v1/classroom/courses/{id}),
            guides (คู่มือทีละขั้นของบทบาทนี้ — ClassroomGuideCatalog::forRole · หลักสูตรทั่วไป = []), pageTitle

    2 แบบ:
    - อบรมตามบทบาท (kind = role_training): ดูครบ → สอบ → ป้าย "ผ่านการอบรม" + คะแนนความประพฤติ (เหมือนเดิม)
    - หลักสูตรทั่วไป (kind = general): กด "เริ่มเรียน" (ลงทะเบียนฟรี) → เรียนครบ (+สอบถ้ามีข้อสอบ) → ใบประกาศ + XP
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ห้องเรียนเศรษฐี')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-home.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-home.css')) }}">
    @if(! empty($guides))
        <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-guide.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-guide.css')) }}">
    @endif
@endpush

@php
    $isGeneral = ($course['kind'] ?? 'role_training') === 'general';
    $courseSeconds = (int) ($isGeneral ? $course['estimated_seconds'] : $course['total_seconds']);
    $lessonCount = (int) $course['lesson_count'];
    $retryAt = $course['retry_available_at'] ? \Illuminate\Support\Carbon::parse($course['retry_available_at']) : null;
    $retryLeft = $retryAt ? max(0, $retryAt->getTimestamp() - now()->getTimestamp()) : 0;
    $nextLesson = collect($course['lessons'])->first(fn ($l) => ! $l['completed']);
    $startLabel = $course['certified'] && ! $course['needs_refresh'] ? 'สอบทบทวนอีกครั้ง' : 'เริ่มสอบ';
    $hasVideo = collect($course['lessons'])->contains(fn ($l) => ($l['type'] ?? 'video') === 'video');
    $showQuiz = ! $isGeneral || ! empty($course['has_exam']);
    $resumeId = $course['resume_lesson_id'] ?? null;
    $cert = $course['certificate'] ?? null;
    $modules = $course['modules'] ?? [];
    if ($modules === [] && count($course['lessons'])) {
        $modules = [['id' => null, 'title' => 'บทเรียนทั้งหมด', 'description' => null, 'lessons' => $course['lessons']]];
    }
    $lessonNo = 0;
    $courseFor = ($course['audience'] ?? 'all') !== 'all'
        ? (($course['kind'] ?? null) === 'role_training' && $course['audience'] === 'seller' ? $course['audience_label'] : (\App\Services\Classroom\ClassroomPaths::label((string) $course['audience']) ?? ($course['audience_label'] ?? null)))
        : null;
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cr">

<section class="nvm-cr-course" aria-labelledby="nvm-cv-h">
    <div class="nvm-cr-course__in">
        <div>
            <a class="nvm-ph__back" href="{{ route('user.classroom.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ห้องเรียนเศรษฐี</a>
            <h1 id="nvm-cv-h">{!! str_replace('e-commerce', '<span class="whitespace-nowrap">e-commerce</span>', e($course['title'])) !!}</h1>
            @if($course['description'])
                <p class="nvm-cr-course__lead">{{ $course['description'] }}</p>
            @endif
            <div class="nvm-pills">
                @if($isGeneral)
                    @if($courseFor)
                        <span class="nvm-pill nvm-pill--gold">สำหรับ{{ $courseFor }}</span>
                    @endif
                    <span class="nvm-pill nvm-pill--glass">{{ $course['category']['name'] ?? 'หลักสูตรทั่วไป' }}</span>
                    <span class="nvm-pill nvm-pill--glass">ระดับ{{ $course['level_label'] }}</span>
                    @if(! empty($course['course_completed']))
                        <span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เรียนจบแล้ว</span>
                    @endif
                @else
                    <span class="nvm-pill nvm-pill--gold">คอร์ส{{ $course['role_label'] }}</span>
                    <span class="nvm-pill nvm-pill--glass">กติการุ่น {{ $course['rules_version'] }}</span>
                    @if($course['training_badge'])
                        <span class="nvm-pill nvm-pill--glass"><x-training-badge :badge="$course['training_badge']" :size="18" label /></span>
                    @endif
                @endif
            </div>
            <ul class="nvm-cr-course__facts" data-tour="learn.course.summary" aria-label="สรุปคอร์ส">
                <li><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ $lessonCount }} บท</li>
                @if($courseSeconds > 0)
                    <li><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>อย่างน้อย {{ \App\Models\ClassroomLesson::minutesText($courseSeconds) }}</li>
                @endif
                @if($showQuiz)
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>สอบท้ายคอร์ส {{ $course['question_count'] }} ข้อ ต้องถูก {{ $course['pass_score'] }} ข้อ</li>
                @else
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ไม่มีสอบท้ายคอร์ส เรียนครบทุกบทก็จบหลักสูตร</li>
                @endif
                @if($isGeneral && $course['certificate_enabled'])
                    <li><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>จบแล้วรับใบประกาศ</li>
                @endif
                @if($isGeneral && $course['xp_reward'] > 0)
                    <li><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>+{{ $course['xp_reward'] }} XP</li>
                @elseif(! $isGeneral)
                    <li><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>ผ่านครั้งแรกได้ +{{ $course['points_reward'] }} คะแนนความประพฤติ</li>
                @endif
            </ul>
            @if(! $isGeneral || ! empty($course['enrolled']))
                <div class="nvm-meter nvm-cv-bar nvm-cr-course__bar">
                    <div class="nvm-meter__row"><span>เรียนแล้ว {{ $course['completed_lessons'] }}/{{ $lessonCount }} บท</span><b class="nvm-num">{{ $course['progress_pct'] }}%</b></div>
                    <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $course['progress_pct'] }}" aria-label="ความคืบหน้าคอร์ส"><i style="--w: {{ (int) $course['progress_pct'] }}%"></i></div>
                </div>
            @endif
            <div class="nvm-cr-course__go" data-tour="learn.course.start">
                @if($isGeneral && empty($course['enrolled']))
                    @if($lessonCount > 0)
                        <form method="POST" action="{{ route('user.classroom.enroll', $course['id']) }}" x-data="{ busy: false }" x-on:submit="busy = true" x-on:pageshow.window="busy = false">
                            @csrf
                            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">
                                <svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="busy ? 'กำลังเปิดบทเรียน...' : 'เริ่มเรียน'">เริ่มเรียน</span>
                            </button>
                        </form>
                        <small>เรียนฟรี ไม่มีค่าใช้จ่าย</small>
                    @endif
                @elseif($isGeneral && $resumeId)
                    <a href="{{ route('user.classroom.lesson', $resumeId) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>{{ ! empty($course['course_completed']) ? 'ทบทวนบทเรียน' : 'เรียนต่อ' }}</a>
                @elseif(! $isGeneral && $nextLesson)
                    <a href="{{ route('user.classroom.lesson', $nextLesson['id']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>{{ $course['completed_lessons'] > 0 ? 'เรียนต่อ' : 'เริ่มเรียน' }}</a>
                @endif
                @if($cert)
                    <a href="{{ route('user.classroom.certificate', $cert['code']) }}" class="nvm-btn nvm-cr-ghost"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>ดูใบประกาศ</a>
                @endif
            </div>
        </div>
        <figure class="nvm-cr-course__art">
            <img src="{{ $course['cover_url'] ?: asset('images/classroom/hero.webp') }}" alt="" width="800" height="450" fetchpriority="high">
        </figure>
    </div>
</section>

@if(session('error'))
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt"><b>ทำรายการไม่สำเร็จ</b><p>{{ session('error') }}</p></div>
    </section>
@endif

{{-- คู่มือใช้งานจากหน้าจอจริงของบทบาทนี้ (อ่านประกอบ ไม่นับเป็นบทเรียน/ไม่ผูกการสอบ) --}}
@foreach($guides ?? [] as $g)
    @include('user.classroom.partials.guide-card', ['g' => $g])
@endforeach

<div class="{{ $showQuiz || $cert ? 'nvm-split' : 'nvm-stack' }}">
    {{-- บทเรียน --}}
    <section class="nvm-card nvm-box" aria-labelledby="nvm-cv-ls-h">
        <div class="nvm-sec-h">
            <div data-tour="learn.course.lessons"><h2 id="nvm-cv-ls-h">บทเรียน</h2></div>
        </div>
        @if($hasVideo)
            <p class="nvm-help">ต้องดูแต่ละบทอย่างน้อย 90% ของความยาว (กดข้ามไปข้างหน้าระบบไม่นับเวลาให้)</p>
        @endif

        @if(count($course['lessons']))
            @foreach($modules as $module)
                <div class="nvm-cv-module nvm-gap-t">
                    @if(count($modules) > 1 || $module['id'] !== null)
                        <h3 class="nvm-cv-module__h">{{ $module['title'] }}</h3>
                        @if(! empty($module['description']))
                            <p class="nvm-cv-module__d">{{ $module['description'] }}</p>
                        @endif
                    @endif
                    <ol class="nvm-cv-lessons">
                        @foreach($module['lessons'] as $lesson)
                            @php $lessonNo++; @endphp
                            <li>@include('user.classroom.partials.lesson-row', ['lesson' => $lesson, 'number' => $lessonNo, 'isNext' => ($nextLesson['id'] ?? null) === $lesson['id'] && $course['completed_lessons'] > 0])</li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        @else
            <div class="nvm-empty">
                <img src="{{ asset('images/classroom/icons/book.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>คอร์สนี้ยังไม่มีบทเรียน</b>
                แอดมินกำลังเตรียมบทเรียน กลับมาดูใหม่เร็วๆ นี้
            </div>
        @endif
    </section>

    @if($showQuiz)
    {{-- แบบทดสอบ --}}
    <section class="nvm-card nvm-box" data-tour="learn.course.quiz" aria-labelledby="nvm-cv-qz-h"
             x-data="{ left: {{ $retryLeft }}, tick() { if (this.left > 0) { this.left--; if (this.left === 0) window.location.reload(); } } }"
             x-init="setInterval(() => tick(), 1000)">
        <div class="nvm-sec-h"><div><h2 id="nvm-cv-qz-h">แบบทดสอบท้ายคอร์ส</h2></div></div>

        @if($course['last_attempt'])
            <dl class="nvm-kv">
                <dt>ผลสอบล่าสุด</dt>
                <dd>
                    <span class="nvm-num">{{ $course['last_attempt']['score'] }}/{{ $course['last_attempt']['total'] }}</span>
                    @if($course['last_attempt']['passed'])
                        <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผ่าน</span>
                    @else
                        <span class="nvm-chip nvm-chip--bad"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ยังไม่ผ่าน</span>
                    @endif
                </dd>
            </dl>
        @endif

        <div class="nvm-stack nvm-gap-t">
            @if($course['open_attempt'])
                <div class="nvm-status is-warn">
                    <svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>
                    <span>คุณมีชุดข้อสอบที่ทำค้างอยู่<small>ทำต่อให้เสร็จก่อนหมดเวลา</small></span>
                </div>
                <div><a href="{{ route('user.classroom.attempt', $course['open_attempt']['attempt_id']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>ทำข้อสอบต่อ</a></div>
            @elseif(! $course['quiz_unlocked'])
                <p class="nvm-note">
                    <svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>
                    <span>{{ $lessonCount === 0 ? 'คอร์สนี้ยังไม่มีบทเรียน จึงยังสอบไม่ได้' : 'เรียนบทเรียนให้ครบทุกบทก่อน จึงจะเริ่มสอบได้ (เหลืออีก '.($lessonCount - $course['completed_lessons']).' บท)' }}</span>
                </p>
                <div><button type="button" class="nvm-btn nvm-btn--gold" disabled><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>เริ่มสอบ</button></div>
            @else
                <div x-show="left > 0" x-cloak class="nvm-status is-warn">
                    <svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>
                    <span>สอบไม่ผ่านรอบที่แล้ว สอบใหม่ได้ในอีก <b class="nvm-num" x-text="Math.floor(left / 3600) ? Math.floor(left / 3600) + ' ชั่วโมง ' + Math.ceil(left % 3600 / 60) + ' นาที' : (left >= 60 ? Math.ceil(left / 60) + ' นาที' : left + ' วินาที')"></b><small>ยิ่งสอบไม่ผ่านหลายครั้งติดกันยิ่งต้องพักนานขึ้น ระหว่างนี้กลับไปอ่านบทเรียนก่อน</small></span>
                </div>
                <form method="POST" action="{{ route('user.classroom.quiz.start', $course['id']) }}" class="nvm-cv-form" x-data="{ busy: false }" x-on:submit="busy = true">
                    @csrf
                    <p class="nvm-help">สุ่ม {{ $course['question_count'] }} ข้อ มีเวลา {{ $course['exam_minutes'] }} นาที ต้องตอบถูกอย่างน้อย {{ $course['pass_score'] }} ข้อ แต่ละคนได้ข้อไม่เหมือนกัน</p>
                    <button type="submit" class="nvm-btn nvm-btn--gold nvm-gap-t" :disabled="busy || left > 0">
                        <svg class="nvm-ico"><use href="#nvm-i-send"/></svg>
                        <span x-text="busy ? 'กำลังเตรียมข้อสอบ...' : @js($startLabel)">{{ $startLabel }}</span>
                    </button>
                </form>
            @endif
        </div>

        @if($cert && ! $isGeneral)
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg><span>ได้รับใบประกาศแล้ว · <a href="{{ route('user.classroom.certificate', $cert['code']) }}">ดูใบประกาศ</a></span></p>
        @endif
    </section>
    @elseif($cert)
    {{-- ใบประกาศ (หลักสูตรทั่วไปที่ไม่มีสอบ) --}}
    <section class="nvm-card nvm-box" aria-labelledby="nvm-cv-cert-h">
        <div class="nvm-sec-h"><div><h2 id="nvm-cv-cert-h">ใบประกาศของคุณ</h2></div></div>
        <dl class="nvm-kv">
            <dt>รหัสใบประกาศ</dt><dd class="nvm-num">{{ $cert['code'] }}</dd>
        </dl>
        <div class="nvm-cv-row nvm-gap-t">
            <a href="{{ route('user.classroom.certificate', $cert['code']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>เปิดใบประกาศ</a>
        </div>
    </section>
    @endif
</div>

</div>
@endsection
