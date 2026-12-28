{{--
 | 🎓 การ์ด "เหลืออะไรบ้างก่อนเริ่มได้" (ธีมโนวา) — ร้านใหม่ / ไรเดอร์ใหม่ที่ยังติดด่านสอบ
 | แสดงเฉพาะคอร์สที่บังคับ (1 คอร์สต่อบทบาท) ไม่ใช่ทั้งห้องเรียน · ไม่มีคอร์สบังคับ / สอบผ่านแล้ว = ไม่แสดงอะไร
 | ผู้เรียกเช็ก TrainingGate::blocks() ก่อนวางการ์ด
 |
 | steps = ขั้นอื่นที่ต้องทำก่อนเรียน [['label', 'sub', 'done' => bool, 'wait' => bool (รอทีมงาน), 'href', 'cta'], ...]
 | finish = ['label', 'sub'] สิ่งที่เกิดขึ้นเมื่อทำครบ
 | @example <x-classroom.start-checklist role="rider" :steps="$steps" :finish="['label' => 'เปิดรับงานได้', 'sub' => 'เปิดในแอป']" />
 --}}
@props(['role', 'user' => null, 'steps' => [], 'finish' => null, 'title' => null])
@php
    $scCourse = app(\App\Services\Classroom\TrainingGate::class)->requirementFor($user ?? auth()->user(), $role);
@endphp
@if($scCourse)
@php
    $scUrl = route('user.classroom.course', $scCourse['id']);
    $scTotal = $scCourse['lesson_count'];
    $scDone = $scCourse['completed_lessons'];
    $scReady = $scCourse['quiz_unlocked'];
    $scLast = $scCourse['last_attempt'];

    $scRows = array_merge($steps, [
        [
            'label' => 'เรียนให้ครบ '.$scTotal.' บท',
            'sub' => $scReady ? 'เรียนครบแล้ว' : 'เรียนแล้ว '.$scDone.' จาก '.$scTotal.' บท',
            'done' => $scReady,
            'pct' => $scReady ? null : $scCourse['progress_pct'],
        ],
        [
            'label' => 'สอบให้ผ่าน '.$scCourse['pass_score'].' จาก '.$scCourse['question_count'].' ข้อ',
            'sub' => match (true) {
                ! $scReady => 'ข้อสอบเปิดเมื่อเรียนครบทุกบท',
                $scLast !== null => 'ครั้งล่าสุดได้ '.$scLast['score'].' ข้อ สอบใหม่ได้',
                default => 'พร้อมสอบแล้ว มีเวลา '.$scCourse['exam_minutes'].' นาที',
            },
            'done' => false,
        ],
    ]);
    $scLeft = count(array_filter($scRows, fn (array $r) => empty($r['done']) && empty($r['wait'])));

    // ปุ่มหลักพาไปขั้นถัดไปของคอร์สตรง ๆ
    [$scHref, $scCta] = match (true) {
        $scReady => [$scUrl.'#nvm-cv-qz-h', 'ไปทำข้อสอบ'],
        $scCourse['resume_lesson_id'] !== null => [route('user.classroom.lesson', $scCourse['resume_lesson_id']), $scDone > 0 ? 'เรียนต่อ' : 'เริ่มเรียนบทแรก'],
        default => [$scUrl, 'เปิดคอร์ส'],
    };
    $scId = 'nvm-sc-'.$role;
    $scNowUsed = false;
@endphp
@once
    @push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/start-checklist.css') }}?v={{ filemtime(public_path('theme-nova/member/start-checklist.css')) }}">@endpush
@endonce
<section {{ $attributes->class('nvm-card nvm-sc') }} aria-labelledby="{{ $scId }}">
    <div class="nvm-sc__top">
        <img src="{{ asset('images/classroom/icons/cap.webp') }}" alt="" width="72" height="72">
        <div>
            <h2 id="{{ $scId }}">{{ $title ?? ($role === 'rider' ? 'เหลืออีก '.$scLeft.' อย่าง ก่อนเริ่มรับงาน' : 'เหลืออีก '.$scLeft.' อย่าง ก่อนเปิดร้านได้') }}</h2>
        </div>
    </div>

    <ol class="nvm-sc__list">
        @foreach($scRows as $row)
            @php
                $scState = ! empty($row['done']) ? 'is-done' : (! empty($row['wait']) ? 'is-wait' : 'is-todo');
                if ($scState === 'is-todo' && ! $scNowUsed) {
                    $scState .= ' is-now';
                    $scNowUsed = true;
                }
            @endphp
            <li class="{{ $scState }}">
                <i aria-hidden="true">@if(! empty($row['done']))<svg class="nvm-ico"><use href="#nvm-i-check"/></svg>@elseif(! empty($row['wait']))<svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>@else{{ $loop->iteration }}@endif</i>
                <div>
                    <b>{{ $row['label'] }}</b>
                    <small>{{ $row['sub'] }}</small>
                    @if(isset($row['pct']))
                        <span class="nvm-sc__bar" role="progressbar" aria-label="ความคืบหน้าการเรียน" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['pct'] }}"><span style="width: {{ $row['pct'] }}%"></span></span>
                    @endif
                </div>
                @if(empty($row['done']) && ! empty($row['href']))
                    <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ $row['href'] }}">{{ $row['cta'] }}</a>
                @endif
            </li>
        @endforeach
        @if($finish)
            <li class="is-goal">
                <i aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-{{ $role === 'rider' ? 'scooter' : 'store' }}"/></svg></i>
                <div><b>{{ $finish['label'] }}</b><small>{{ $finish['sub'] }}</small></div>
            </li>
        @endif
    </ol>

    <div class="nvm-sc__course">
        <div>
            <small>คอร์สที่ต้องเรียน มีคอร์สเดียว</small>
            <a href="{{ $scUrl }}">{{ $scCourse['title'] }}</a>
            <p>{{ $scTotal }} บท ใช้เวลาประมาณ {{ \App\Models\ClassroomLesson::minutesText($scCourse['estimated_seconds']) }} เรียนฟรี</p>
        </div>
        <a class="nvm-btn nvm-btn--gold" data-tour="learn.first.start" href="{{ $scHref }}"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>{{ $scCta }}</a>
    </div>
    <p class="nvm-sc__foot">คอร์สอื่นในห้องเรียนไม่บังคับ เลือกเรียนเพิ่มทีหลังได้</p>
</section>
@endif
