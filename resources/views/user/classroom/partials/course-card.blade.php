{{--
    การ์ดหลักสูตร 1 คอร์ส (ชั้นเรียน / คอร์สของฉัน)
    ตัวแปร: c (ClassroomShelves::build()['courses'][] หรือ myCourses()[] — มี enrolled, course_completed)
    tourless = true ในส่วนเรียนต่อของหน้าแรก (น้อง Eve ต้องชี้การ์ดในชั้นเรียน ไม่ใช่การ์ดนี้)
    inShelf = true เมื่ออยู่ใต้หัวกลุ่มในชั้นเรียน (ไม่ต้องบอกกลุ่มซ้ำ)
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
    $ccRole = ($c['kind'] ?? '') === 'role_training';
    $ccFor = ($c['audience'] ?? 'all') !== 'all'
        ? ($ccRole ? (\App\Services\Classroom\ClassroomShelves::GROUPS[$c['audience']]['label'] ?? null) : (\App\Services\Classroom\ClassroomPaths::label((string) $c['audience']) ?? ($c['audience_label'] ?? null)))
        : null;
    // อยู่ใต้หัวกลุ่มของตัวเองแล้ว ป้ายบอกซ้ำไม่จำเป็น — ยกเว้นคนขายที่ต้องแยกร้านตลาดไทยพร้อมกับร้าน e-commerce
    if (! empty($inShelf) && ($ccRole || ! in_array($c['audience'], ['market', 'seller'], true))) {
        $ccFor = null;
    }
@endphp
<a href="{{ $ccHref }}" @if(! empty($tourless)) @elseif($ccRole && isset($c['shelf'])) data-tour="learn.classroom.role" @else data-tour="learn.classroom.card" @endif class="nvm-card nvm-cr-card {{ $ccDone ? 'is-done' : '' }}">
    <span class="nvm-cr-card__img">
        @if(! empty($c['cover_url']))
            <img src="{{ $c['cover_url'] }}" alt="" width="800" height="450" loading="lazy">
        @else
            <img class="is-icon" src="{{ asset('images/classroom/'.($ccRole ? 'levels/group-'.$c['role'] : 'icons/book').'.webp') }}" alt="" width="96" height="96" loading="lazy">
        @endif
        <span class="nvm-cr-card__tags">
            @if(! empty($c['required']))<em class="is-gold">ต้องสอบผ่านก่อน{{ $c['role'] === 'rider' ? 'รับงาน' : 'เปิดร้าน' }}</em>
            @elseif(! empty($c['is_featured']))<em class="is-gold">เริ่มที่นี่</em>@endif
            @if($ccFor)<em>สำหรับ{{ $ccFor }}</em>@endif
        </span>
        @if($ccDone)<span class="nvm-cr-card__done"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เรียนจบแล้ว</span>@endif
    </span>
    <span class="nvm-cr-card__body">
        <small>{{ collect([$c['category']['name'] ?? null, $c['shelf_label'] ?? $c['level_label']])->filter()->implode(' · ') }}</small>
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
        @if(! empty($c['certified']))
            <span class="nvm-cv-row">
                <x-training-badge :badge="['certified' => true, 'role' => $c['role'], 'label' => \App\Services\Classroom\TrainingBadge::label($c['role']), 'needs_refresh' => $c['needs_refresh']]" :size="22" label />
                @if($c['needs_refresh'])<span class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>กติกาอัปเดตแล้ว ควรทบทวน</span>@endif
            </span>
        @endif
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
