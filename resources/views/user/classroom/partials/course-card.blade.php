{{--
    การ์ดหลักสูตรทั่วไป 1 คอร์ส (แคตตาล็อก / คอร์สของฉัน)
    ตัวแปร: c (ClassroomPresenter::catalog()['courses'][] หรือ myCourses()[] — มี enrolled, course_completed)
    ต้องโหลด theme-nova/member/classroom-home.css ในหน้าแม่
--}}
@php
    $ccDone = ! empty($c['course_completed']);
    $ccTypes = $c['lesson_types'] ?? [];
    $ccTypeText = collect(['video' => 'วิดีโอ', 'article' => 'บทความ', 'exercise' => 'แบบฝึกหัด'])
        ->filter(fn ($label, $type) => ! empty($ccTypes[$type]))
        ->map(fn ($label, $type) => $label.' '.$ccTypes[$type])
        ->implode(' · ');
    $ccResume = $c['resume_lesson_id'] ?? null;
    $ccHref = ! empty($c['enrolled']) && $ccResume && ! $ccDone
        ? route('user.classroom.lesson', $ccResume)
        : route('user.classroom.course', $c['id']);
    $ccFor = ($c['audience'] ?? 'all') !== 'all'
        ? (\App\Services\Classroom\ClassroomPaths::label((string) $c['audience']) ?? ($c['audience_label'] ?? null))
        : null;
@endphp
<a href="{{ $ccHref }}" data-tour="learn.classroom.card" class="nvm-card nvm-cr-card {{ $ccDone ? 'is-done' : '' }}">
    <span class="nvm-cr-card__img">
        @if(! empty($c['cover_url']))
            <img src="{{ $c['cover_url'] }}" alt="" width="800" height="450" loading="lazy">
        @else
            <img class="is-icon" src="{{ asset('images/classroom/icons/book.webp') }}" alt="" width="96" height="96" loading="lazy">
        @endif
        <span class="nvm-cr-card__tags">
            @if(! empty($c['is_featured']))<em class="is-gold">เริ่มที่นี่</em>@endif
            @if($ccFor)<em>สำหรับ{{ $ccFor }}</em>@endif
        </span>
        @if($ccDone)<span class="nvm-cr-card__done"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เรียนจบแล้ว</span>@endif
    </span>
    <span class="nvm-cr-card__body">
        <small>{{ collect([$c['category']['name'] ?? null, 'ระดับ'.$c['level_label']])->filter()->implode(' · ') }}</small>
        <b>{{ $c['title'] }}</b>
        @if($c['description'])
            <span class="nvm-cr-card__desc">{{ \Illuminate\Support\Str::limit($c['description'], 130) }}</span>
        @endif
        <span class="nvm-cr-card__meta">
            <span title="{{ $ccTypeText }}"><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ number_format($c['lesson_count']) }} บท</span>
            @if($c['estimated_seconds'] > 0)
                <span title="เวลาเรียนขั้นต่ำ"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>{{ \App\Models\ClassroomLesson::minutesText((int) $c['estimated_seconds']) }}</span>
            @endif
            @if($c['certificate_enabled'])
                <span><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>ใบประกาศ</span>
            @endif
        </span>
        <span class="nvm-cr-card__foot">
            @if(! empty($c['enrolled']) && ! $ccDone)
                <span class="nvm-cv-bar nvm-cv-bar--thin"><span class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $c['progress_pct'] }}" aria-label="ความคืบหน้า {{ $c['title'] }}"><i style="--w: {{ (int) $c['progress_pct'] }}%"></i></span></span>
                <small class="nvm-num">{{ $c['completed_lessons'] }}/{{ $c['lesson_count'] }} บท</small>
            @elseif($c['lesson_count'] === 0)
                <small>บทเรียนเร็วๆ นี้</small>
            @elseif(! $ccDone)
                <small>เรียนฟรี{{ $c['xp_reward'] > 0 ? ' · จบได้ +'.$c['xp_reward'].' XP' : '' }}</small>
            @endif
            <span class="nvm-cv-go">{{ $ccDone ? 'ทบทวน' : (! empty($c['enrolled']) ? 'เรียนต่อ' : 'ดูหลักสูตร') }}<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
        </span>
    </span>
</a>
