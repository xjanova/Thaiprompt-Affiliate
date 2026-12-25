{{--
    การ์ดหลักสูตรทั่วไป 1 คอร์ส (แคตตาล็อก / คอร์สของฉัน)
    ตัวแปร: c (ClassroomPresenter::catalog()['courses'][] หรือ myCourses()[] — มี enrolled, course_completed)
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
@endphp
<a href="{{ $ccHref }}" class="nvm-card nvm-cv-course" data-tour="learn.classroom.card">
    @if(! empty($c['cover_url']))
        <img class="nvm-cv-cover" src="{{ $c['cover_url'] }}" alt="" width="320" height="180" loading="lazy">
    @endif
    <div class="nvm-cv-course__top">
        <span class="nvm-cv-course__ic">
            @if(! empty($c['category']['icon']))
                <span class="nvm-cv-course__emoji" aria-hidden="true">{{ $c['category']['icon'] }}</span>
            @else
                <svg class="nvm-ico"><use href="#nvm-i-award"/></svg>
            @endif
        </span>
        <div class="nvm-cv-course__txt">
            <div class="nvm-cv-row">
                @if(! empty($c['audience_label']) && ($c['audience'] ?? 'all') !== 'all')
                    <span class="nvm-chip nvm-chip--gold">สำหรับ{{ $c['audience_label'] }}</span>
                @endif
                @if(! empty($c['category']))
                    <span class="nvm-chip nvm-chip--info">{{ $c['category']['name'] }}</span>
                @endif
                <span class="nvm-chip">{{ $c['level_label'] }}</span>
                @if(! empty($c['is_featured']))
                    <span class="nvm-chip nvm-chip--gold">แนะนำ</span>
                @endif
            </div>
            <h2>{{ $c['title'] }}</h2>
        </div>
    </div>
    @if($c['description'])
        <p>{{ \Illuminate\Support\Str::limit($c['description'], 140) }}</p>
    @endif

    <ul class="nvm-cv-meta">
        <li><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ number_format($c['lesson_count']) }} บท{{ $ccTypeText !== '' ? ' ('.$ccTypeText.')' : '' }}</li>
        @if($c['estimated_seconds'] > 0)
            <li><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>{{ \App\Models\ClassroomLesson::formatDuration((int) $c['estimated_seconds']) }}</li>
        @endif
        @if($c['xp_reward'] > 0)
            <li><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>จบคอร์ส +{{ $c['xp_reward'] }} XP</li>
        @endif
        @if($c['certificate_enabled'])
            <li><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>มีใบประกาศ</li>
        @endif
    </ul>

    @if(! empty($c['enrolled']))
        <div class="nvm-meter nvm-cv-bar {{ $ccDone ? 'is-ok' : '' }}">
            <div class="nvm-meter__row"><span>เรียนแล้ว {{ $c['completed_lessons'] }}/{{ $c['lesson_count'] }} บท</span><b class="nvm-num">{{ $c['progress_pct'] }}%</b></div>
            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $c['progress_pct'] }}" aria-label="ความคืบหน้า {{ $c['title'] }}"><i style="--w: {{ (int) $c['progress_pct'] }}%"></i></div>
        </div>
    @endif

    <div class="nvm-cv-row nvm-cv-row--between">
        @if($ccDone)
            <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เรียนจบแล้ว</span>
        @elseif(! empty($c['enrolled']))
            <span class="nvm-chip nvm-chip--gold">กำลังเรียน</span>
        @elseif($c['lesson_count'] === 0)
            <span class="nvm-chip"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>บทเรียนเร็วๆ นี้</span>
        @else
            <span class="nvm-chip">เรียนฟรี</span>
        @endif
        <span class="nvm-cv-go">{{ $ccDone ? 'ทบทวน' : (! empty($c['enrolled']) ? 'เรียนต่อ' : 'ดูหลักสูตร') }}<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
    </div>
</a>
