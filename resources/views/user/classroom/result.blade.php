{{--
    ผลสอบ (user.classroom.result) — คะแนน + ป้ายผ่านการอบรม + เรื่องที่ต้องทบทวน · ธีมโนวาเต็ม
    Controller: User\ClassroomController@result
    ตัวแปร: course (ClassroomCourse), result (ClassroomPresenter::attemptResult — เหมือน POST /api/v1/classroom/attempts/{id}/submit), pageTitle
    (2026-12-20) ข้อหลายคำตอบ (chosen_indexes / correct_indexes) · ใบประกาศเรียนจบ · XP / ตราที่ได้จากการส่งครั้งนี้ (XP ไม่ใช่เงิน)
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ผลสอบ')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
@endpush

@php
    $cert = $result['certification'];
    $retryAt = $result['retry_available_at'] ? \Illuminate\Support\Carbon::parse($result['retry_available_at']) : null;
    $retryLeft = $retryAt ? max(0, $retryAt->getTimestamp() - now()->getTimestamp()) : 0;
    $scorePct = $result['total'] > 0 ? (int) round($result['score'] * 100 / $result['total']) : 0;
    $certBadge = $cert ? ['certified' => true, 'role' => $cert['role'], 'label' => $cert['label'], 'needs_refresh' => false] : null;
    $courseCert = $result['certificate'] ?? null;
    $xpAwarded = (int) ($result['xp_awarded'] ?? 0);
    $badgesAwarded = is_array($result['badges_awarded'] ?? null) ? $result['badges_awarded'] : [];
@endphp

@section('content')
<div class="nvm-stack nvm-cv">

<section class="nvm-ph" aria-labelledby="nvm-cv-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.classroom.course', $result['course_id']) }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>กลับหน้าคอร์ส</a>
            <div class="nvm-eyebrow nvm-latin">Quiz result</div>
            <h1 id="nvm-cv-h">ผลสอบ{{ $course?->title ? ': '.$course->title : '' }}</h1>
            <div class="nvm-pills">
                @if($result['passed'])
                    <span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>สอบผ่าน</span>
                @else
                    <span class="nvm-pill nvm-pill--bad"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ยังไม่ผ่าน</span>
                @endif
                <span class="nvm-pill nvm-pill--glass nvm-num">{{ $result['score'] }}/{{ $result['total'] }} คะแนน</span>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset($result['passed'] ? 'images/nova/deco/garland.webp' : 'images/nova/cat/books.webp') }}" alt="" width="200" height="200">
    </div>
</section>

{{-- สรุปผล --}}
<section class="nvm-card nvm-box nvm-cv-result" data-tour="learn.result.summary" aria-labelledby="nvm-cv-sum-h">
    @if($result['passed'])
        @if($certBadge)
            <x-training-badge :badge="$certBadge" :size="96" />
        @endif
        <h2 id="nvm-cv-sum-h">{{ ! empty($cert['newly_certified']) ? 'ยินดีด้วย! คุณผ่านการอบรมแล้ว' : 'สอบผ่านแล้ว' }}</h2>
        @if($certBadge)
            <x-training-badge :badge="$certBadge" :size="22" label />
            @if(! empty($cert['newly_certified']) && $cert['points_awarded'] > 0)
                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>ได้คะแนนความประพฤติ +{{ $cert['points_awarded'] }}</span>
            @elseif(! empty($cert['refreshed']))
                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ทบทวนกติการุ่นใหม่เรียบร้อย</span>
            @endif
            <p>ป้ายนี้จะแสดงข้างป้ายยืนยันตัวตนของคุณทั้งในแอปและบนเว็บ</p>
        @endif
    @else
        <img class="nvm-cv-result__art" src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="96" height="96">
        <h2 id="nvm-cv-sum-h">ยังไม่ผ่าน ลองอีกครั้งนะ</h2>
        <p>ต้องตอบถูกอย่างน้อย {{ $result['pass_score'] }} จาก {{ $result['total'] }} ข้อ ดูเรื่องที่ต้องทบทวนด้านล่าง อ่านบทเรียนแล้วสอบใหม่ได้ รอบหน้าจะได้ข้อชุดใหม่</p>
    @endif

    <div class="nvm-cv-score nvm-num {{ $result['passed'] ? 'is-ok' : '' }}">{{ $result['score'] }}<small>/{{ $result['total'] }}</small></div>
    <div class="nvm-cv-bar {{ $result['passed'] ? 'is-ok' : '' }}">
        <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $scorePct }}" aria-label="คะแนนที่ได้"><i style="--w: {{ $scorePct }}%"></i></div>
    </div>

    @if($xpAwarded > 0 || $badgesAwarded !== [])
        <div class="nvm-cv-reward">
            @if($xpAwarded > 0)
                <span class="nvm-chip nvm-chip--gold"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>+{{ number_format($xpAwarded) }} XP</span>
            @endif
            @foreach($badgesAwarded as $b)
                <span class="nvm-chip nvm-chip--ok">{{ $b['icon'] ?? '🏅' }} ได้ตรา {{ $b['name'] ?? '' }}</span>
            @endforeach
        </div>
    @endif
    @if(! empty($result['course_completed']))
        <div class="nvm-status"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>ยินดีด้วย! คุณเรียนจบหลักสูตรนี้แล้ว</span></div>
    @endif
    @if($courseCert)
        <div class="nvm-cv-row" data-tour="learn.result.certificate">
            <a href="{{ route('user.classroom.certificate', $courseCert['code']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>เปิดใบประกาศ</a>
            <span class="nvm-help">รหัสตรวจสอบ <span class="nvm-num">{{ $courseCert['code'] }}</span></span>
        </div>
    @endif

    @if(! $result['passed'])
        <div x-data="{ left: {{ $retryLeft }} }" x-init="setInterval(() => { if (left > 0) left-- }, 1000)" class="nvm-cv-result" data-tour="learn.result.retry">
            <span x-show="left > 0" class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>สอบใหม่ได้ในอีก <span class="nvm-num" x-text="Math.floor(left / 3600) ? Math.floor(left / 3600) + ' ชั่วโมง ' + Math.ceil(left % 3600 / 60) + ' นาที' : (left >= 60 ? Math.ceil(left / 60) + ' นาที' : left + ' วินาที')"></span></span>
            <form method="POST" action="{{ route('user.classroom.quiz.start', $result['course_id']) }}" class="nvm-cv-form" x-data="{ busy: false }" x-on:submit="busy = true">
                @csrf
                <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy || left > 0">
                    <svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>สอบใหม่
                </button>
            </form>
        </div>
    @endif
</section>

{{-- ทบทวนรายหัวข้อ (ไม่บอกคำตอบที่ถูก กันส่งเฉลยต่อกัน) --}}
@php
    $byTopic = collect($result['results'])->groupBy(fn (array $r) => (string) ($r['topic'] ?? ''));
    $wrongRows = collect($result['results'])->reject(fn (array $r) => $r['correct']);
@endphp
<section class="nvm-stack" aria-labelledby="nvm-cv-ans-h">
    <div class="nvm-sec-h" data-tour="learn.result.answers"><div><small class="nvm-latin">Review</small><h2 id="nvm-cv-ans-h">{{ $wrongRows->isEmpty() ? 'ตอบถูกทุกข้อ' : 'เรื่องที่ควรกลับไปทบทวน' }}</h2></div></div>
    @if($byTopic->keys()->filter()->isNotEmpty())
        <div class="nvm-card nvm-box nvm-cv-topics">
            @foreach($byTopic as $topic => $rows)
                @php $right = $rows->where('correct', true)->count(); $lessonId = $rows->first()['lesson_id'] ?? null; @endphp
                <div class="nvm-cv-topic {{ $right === $rows->count() ? 'is-ok' : 'is-miss' }}">
                    <div><b>{{ $topic !== '' ? $topic : 'เรื่องทั่วไป' }}</b><small class="nvm-num">ถูก {{ $right }}/{{ $rows->count() }}</small></div>
                    @if($right < $rows->count() && $lessonId)
                        <a class="nvm-btn nvm-btn--line" href="{{ route('user.classroom.lesson', $lessonId) }}">อ่านบทนี้</a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    @foreach($wrongRows as $n => $row)
        @php $mine = collect($row['chosen_indexes'])->map(fn ($i) => $row['choices'][$i] ?? null)->filter()->implode(' · '); @endphp
        <article class="nvm-card nvm-box">
            <div class="nvm-cv-row nvm-cv-row--between">
                <p class="nvm-cv-q__t"><span class="nvm-cv-q__n nvm-num">{{ $n + 1 }}.</span> {{ $row['question'] }}</p>
                <span class="nvm-chip {{ $mine !== '' ? 'nvm-chip--bad' : '' }}">{{ $mine !== '' ? 'ผิด' : 'ไม่ได้ตอบ' }}</span>
            </div>
            @if($mine !== '')
                <p class="nvm-help">คุณตอบ: {{ $mine }}</p>
            @endif
        </article>
    @endforeach
    @if($wrongRows->isNotEmpty())
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>ข้อสอบไม่แสดงคำตอบที่ถูก เพื่อให้ทุกคนสอบอย่างยุติธรรม คำตอบทุกข้ออยู่ในบทเรียน</span></p>
    @endif
</section>

</div>
@endsection
