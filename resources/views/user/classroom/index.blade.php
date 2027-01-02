{{--
    ห้องเรียน (user.classroom.index) — ฉากเปิด · แผนที่การเรียนตามเป้าหมาย · เรียนต่อ · หลักสูตรทั้งหมด · อบรมตามบทบาท · คู่มือหน้าจอจริง
    Controller: User\ClassroomController@index
    ตัวแปร: courses (ClassroomPresenter::courseList — เหมือน GET /api/v1/classroom/courses),
            paths + activePath (ClassroomPaths — ลำดับหลักสูตรของแต่ละเป้าหมาย),
            guides (ClassroomGuideCatalog::all — คู่มือทีละขั้นจากหน้าจอจริง),
            summary (ClassroomRewardService::summary), myCourses (ไม่เกิน 4) + myCourseTotal,
            catalog (ClassroomPresenter::catalog — เหมือน GET /api/v1/classroom/catalog), filters {category, audience, q},
            hasGeneral (มีหลักสูตรทั่วไปเปิดอยู่ไหม — ไม่สนตัวกรอง), pageTitle

    กรองหลักสูตรเป็นลิงก์/ฟอร์มธรรมดา (ใช้ได้แม้ไม่มีสคริปต์) สคริปต์ท้ายหน้าดึงเฉพาะส่วน #catalog มาแทน จึงไม่กระโดดกลับหัวหน้า
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ห้องเรียนเศรษฐี')

@push('styles')
    @foreach(['classroom-video.css', 'classroom-home.css', 'classroom-guide.css'] as $css)
        <link rel="stylesheet" href="{{ asset('theme-nova/member/'.$css) }}?v={{ filemtime(public_path('theme-nova/member/'.$css)) }}">
    @endforeach
@endpush

@php
    // ไอคอนตามบทบาทของคอร์ส (ชุดไอคอน nvm-i-*)
    $crIcons = ['market' => 'basket', 'seller' => 'store', 'rider' => 'scooter', 'buyer' => 'basket', 'partner' => 'users'];
    $crArt = fn (string $name) => asset('images/classroom/icons/'.$name.'.webp');

    // ปุ่มหลักของฉากเปิด: มีคอร์สค้าง = เรียนต่อ, ไม่มี = หลักสูตรแรกของเส้นทางที่แนะนำ
    $heroResume = collect($myCourses)->first(fn ($c) => empty($c['course_completed']) && ! empty($c['resume_lesson_id']));
    $heroNext = $paths[$activePath]['next'] ?? null;
    $heroLessons = collect($paths)->flatMap(fn ($p) => $p['steps'])->unique('id');
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cr">

<section class="nvm-cr-hero" aria-labelledby="nvm-cv-h">
    <img class="nvm-cr-hero__bg" src="{{ asset('images/classroom/hero.webp') }}" alt="" width="1600" height="900" fetchpriority="high">
    <span class="nvm-cr-sparks" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
    <div class="nvm-cr-hero__in">
        <div class="nvm-cr-hero__txt">
            <div class="nvm-eyebrow">ห้องเรียนเศรษฐี</div>
            <h1 id="nvm-cv-h">เรียนให้เห็นทาง <span>แล้วลงมือทำได้จริง</span></h1>
            <p>หัวใจธุรกิจ เส้นทางเศรษฐี และเครื่องมือทุกตัวในระบบ สอนทีละขั้น ตัวเลขในบทเรียนมาจากอัตราที่ใช้อยู่จริงวันนี้</p>
            <div class="nvm-cr-hero__cta">
                @if($heroResume)
                    <a href="{{ route('user.classroom.lesson', $heroResume['resume_lesson_id']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>เรียนต่อ</a>
                @elseif($heroNext)
                    <a href="{{ route('user.classroom.course', $heroNext['id']) }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>เริ่มเรียนบทแรก</a>
                @endif
                @if($hasGeneral)
                    <a href="#catalog" class="nvm-btn nvm-cr-ghost">ดูหลักสูตรทั้งหมด</a>
                @endif
            </div>
            @if($heroResume)
                <p class="nvm-cr-hero__now">ค้างไว้ที่ <b>{{ $heroResume['title'] }}</b> เรียนแล้ว {{ $heroResume['completed_lessons'] }}/{{ $heroResume['lesson_count'] }} บท</p>
            @endif
            @if($heroLessons->isNotEmpty())
                <ul class="nvm-cr-hero__facts">
                    <li><b class="nvm-num">{{ $heroLessons->count() }}</b> หลักสูตร</li>
                    <li><b class="nvm-num">{{ number_format($heroLessons->sum('lesson_count')) }}</b> บทเรียน</li>
                    <li><b>ฟรี</b> ทุกบท</li>
                </ul>
            @endif
            @include('user.classroom.partials.certificate-name', ['summary' => $summary])
        </div>
        <img class="nvm-cr-hero__eve" src="{{ asset('images/classroom/eve-teacher.webp') }}" alt="น้อง Eve ถือหนังสือเรียนสีทอง" width="458" height="680">
    </div>
</section>

@if(session('error'))
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt"><b>ทำรายการไม่สำเร็จ</b><p>{{ session('error') }}</p></div>
    </section>
@endif

{{-- 🎒 เข้าครั้งแรก: คอร์สแรกตามประเภทที่สมัครมา (คอร์สบังคับสอบมีการ์ดของตัวเองด้านล่างแล้ว) --}}
@if($firstPlan && $firstPlan['known'] && empty($requiredRoles))
    <section class="nvm-card nvm-cr-first" aria-labelledby="nvm-cr-first-h">
        <img src="{{ asset('images/classroom/icons/millionaire.webp') }}" alt="" width="96" height="96">
        <div>
            <small>เริ่มที่นี่ สำหรับ{{ $firstPlan['label'] }}</small>
            <h2 id="nvm-cr-first-h">{{ $firstPlan['course'] }}</h2>
        </div>
        <a class="nvm-btn nvm-btn--gold" data-tour="learn.first.start" href="{{ $firstPlan['url'] }}"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>เริ่มเรียน</a>
    </section>
@endif

@foreach($requiredRoles as $requiredRole)
    <x-classroom.start-checklist :role="$requiredRole" :title="$requiredRole === 'rider' ? 'คอร์สที่ต้องสอบผ่านก่อนรับงานไรเดอร์' : 'คอร์สที่ต้องสอบผ่านก่อนเปิดร้าน'" />
@endforeach

{{-- สรุปผู้เรียน (XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน) --}}
@include('user.classroom.partials.stats', ['summary' => $summary])

@if(! empty($paths))
    {{-- 🧭 แผนที่การเรียน: เลือกเป้าหมาย แล้วเห็นว่าหลักสูตรไหนมาก่อนหลัง --}}
    <section aria-labelledby="nvm-cr-path-h" class="nvm-stack nvm-cr-paths" x-data="{ path: @js($activePath) }">
        <div class="nvm-cr-head">
            <h2 id="nvm-cr-path-h">คุณอยากไปทางไหน</h2>
            <p>เลือกเป้าหมาย แล้วเรียนตามลำดับที่จัดไว้ให้ ข้ามไปหลักสูตรไหนก่อนก็ได้</p>
        </div>
        <div class="nvm-cr-goals" data-tour="learn.classroom.goals" role="tablist" aria-label="เป้าหมายการเรียน">
            @foreach($paths as $key => $path)
                <button type="button" role="tab" id="cr-tab-{{ $key }}" aria-controls="cr-panel-{{ $key }}" class="nvm-cr-goal {{ $key === $activePath ? 'is-on' : '' }}"
                        :class="{ 'is-on': path === '{{ $key }}' }" :aria-selected="path === '{{ $key }}' ? 'true' : 'false'" aria-selected="{{ $key === $activePath ? 'true' : 'false' }}"
                        x-on:click="path = '{{ $key }}'">
                    <img src="{{ $crArt($path['icon']) }}" alt="" width="64" height="64">
                    <span><b>{{ $path['label'] }}</b><small>{{ count($path['steps']) }} หลักสูตร@if($path['progress_pct'] > 0) · {{ $path['progress_pct'] }}%@endif</small></span>
                </button>
            @endforeach
        </div>
        @foreach($paths as $key => $path)
            <div role="tabpanel" id="cr-panel-{{ $key }}" aria-labelledby="cr-tab-{{ $key }}" class="nvm-card nvm-cr-road" x-show="path === '{{ $key }}'" x-transition.opacity.duration.300ms @if($key !== $activePath) x-cloak @endif>
                <div class="nvm-cr-road__top">
                    <div>
                        <h3>เส้นทาง{{ $path['label'] }}</h3>
                        <p>{{ $path['goal'] }}</p>
                    </div>
                    <div class="nvm-cr-road__sum">
                        <span class="nvm-cr-ring" style="--p: {{ (int) $path['progress_pct'] }}" role="img" aria-label="เรียนเส้นทางนี้แล้ว {{ $path['progress_pct'] }}%"><b class="nvm-num">{{ $path['progress_pct'] }}%</b></span>
                        <span class="nvm-help">{{ number_format($path['lessons']) }} บท<br>อย่างน้อย {{ \App\Models\ClassroomLesson::minutesText($path['seconds']) }}</span>
                    </div>
                </div>
                <ol class="nvm-cr-steps">
                    @foreach($path['steps'] as $n => $step)
                        @php
                            $stepDone = ! empty($step['course_completed']);
                            $stepNow = ! $stepDone && ($path['next']['id'] ?? null) === $step['id'];
                        @endphp
                        <li class="{{ $stepDone ? 'is-done' : ($stepNow ? 'is-now' : '') }}">
                            <a href="{{ route('user.classroom.course', $step['id']) }}" @if($stepNow) data-tour="learn.first.path" @endif>
                                <span class="nvm-cr-steps__img">
                                    @if($step['cover_url'])<img src="{{ $step['cover_url'] }}" alt="" width="320" height="180" loading="lazy">@endif
                                    <i class="nvm-num">@if($stepDone)<svg class="nvm-ico"><use href="#nvm-i-check"/></svg>@else{{ $n + 1 }}@endif</i>
                                </span>
                                <span class="nvm-cr-steps__txt">
                                    <b>{{ $step['title'] }}</b>
                                    <small>
                                        @if($stepDone) เรียนจบแล้ว
                                        @elseif($step['completed_lessons'] > 0) เรียนแล้ว {{ $step['completed_lessons'] }}/{{ $step['lesson_count'] }} บท
                                        @elseif($stepNow) เริ่มที่นี่ · {{ $step['lesson_count'] }} บท
                                        @else {{ $step['lesson_count'] }} บท @endif
                                    </small>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
    </section>
@endif

@if(! empty($myCourses))
    <section aria-labelledby="nvm-cv-my-h" class="nvm-stack nvm-rv">
        <div class="nvm-cr-head nvm-cr-head--row">
            <h2 id="nvm-cv-my-h" data-tour="learn.classroom.mine">เรียนต่อจากที่ค้างไว้</h2>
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
    <section aria-labelledby="nvm-cv-cat-h" class="nvm-stack nvm-cr-catalog" id="catalog" aria-live="polite">
        <div class="nvm-cr-head">
            <h2 id="nvm-cv-cat-h">หลักสูตรทั้งหมด</h2>
            <p>เรียนฟรี เรียนจบรับ XP และใบประกาศ</p>
        </div>
        <div class="nvm-cr-filters">
            <form method="GET" action="{{ route('user.classroom.index') }}#catalog" class="nvm-cv-search" data-tour="learn.classroom.search" role="search">
                @if($audFilter !== '')
                    <input type="hidden" name="audience" value="{{ $audFilter }}">
                @endif
                @if($catFilter !== '')
                    <input type="hidden" name="category" value="{{ $catFilter }}">
                @endif
                <label class="nvm-sr" for="cv-q">ค้นหาหลักสูตร</label>
                <input id="cv-q" type="search" name="q" value="{{ $qFilter }}" maxlength="100" class="nvm-input" placeholder="อยากเรียนเรื่องอะไร เช่น ค่า GP คูปอง ถอนเงิน">
                <button type="submit" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-search"/></svg>ค้นหา</button>
                @if($qFilter !== '' || $catFilter !== '' || $audFilter !== '')
                    <a href="{{ route('user.classroom.index') }}#catalog" class="nvm-btn nvm-btn--line">ล้างตัวกรอง</a>
                @endif
            </form>
            @if(! empty($catalog['audiences']))
                {{-- (2026-12-20) หลักสูตรแยกตามกลุ่มผู้เรียน --}}
                <ul class="nvm-cv-chips" aria-label="กลุ่มผู้เรียน">
                    <li><a href="{{ route('user.classroom.index', array_filter(['category' => $catFilter, 'q' => $qFilter])) }}#catalog" class="nvm-cv-chipbtn {{ $audFilter === '' ? 'is-on' : '' }}" @if($audFilter === '') aria-current="true" @endif>ทุกกลุ่ม</a></li>
                    @foreach($catalog['audiences'] as $aud)
                        <li>
                            <a href="{{ route('user.classroom.index', array_filter(['audience' => $aud['key'], 'category' => $catFilter, 'q' => $qFilter])) }}#catalog"
                               class="nvm-cv-chipbtn {{ $audFilter === $aud['key'] ? 'is-on' : '' }}" @if($audFilter === $aud['key']) aria-current="true" @endif>
                                <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-{{ $crIcons[$aud['key']] ?? 'award' }}"/></svg>{{ \App\Services\Classroom\ClassroomPaths::label($aud['key']) ?? $aud['label'] }} <small class="nvm-num">{{ $aud['course_count'] }}</small>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if(! empty($catalog['categories']))
                <ul class="nvm-cv-chips nvm-cr-cats" aria-label="หมวดหลักสูตร">
                    <li><a href="{{ route('user.classroom.index', array_filter(['audience' => $audFilter, 'q' => $qFilter])) }}#catalog" class="nvm-cv-chipbtn {{ $catFilter === '' ? 'is-on' : '' }}" @if($catFilter === '') aria-current="true" @endif>ทุกหมวด</a></li>
                    @foreach($catalog['categories'] as $cat)
                        <li>
                            <a href="{{ route('user.classroom.index', array_filter(['audience' => $audFilter, 'category' => $cat['slug'], 'q' => $qFilter])) }}#catalog"
                               class="nvm-cv-chipbtn {{ $catFilter === $cat['slug'] ? 'is-on' : '' }}" @if($catFilter === $cat['slug']) aria-current="true" @endif>{{ $cat['name'] }} <small class="nvm-num">{{ $cat['course_count'] }}</small></a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if(empty($catalog['courses']))
            <section class="nvm-card nvm-box">
                <div class="nvm-empty">
                    <img src="{{ $crArt('compass') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ไม่พบหลักสูตรที่ตรงกับการค้นหา</b>
                    ลองเปลี่ยนคำค้น หรือกดล้างตัวกรองเพื่อดูทั้งหมด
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
            <img src="{{ $crArt('book') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีคอร์สเปิดสอน</b>
            แอดมินกำลังเตรียมบทเรียน กลับมาดูใหม่เร็วๆ นี้
        </div>
    </section>
@elseif(! empty($courses))
    <section aria-labelledby="nvm-cr-badge-h" class="nvm-stack nvm-rv">
        <div class="nvm-cr-head">
            <h2 id="nvm-cr-badge-h" data-tour="learn.classroom.role">อบรมรับป้าย "ผ่านการอบรม"</h2>
            <p>ดูครบแล้วสอบผ่าน ป้ายจะขึ้นข้างป้ายยืนยันตัวตนของคุณ ร้านใหม่และไรเดอร์ใหม่ต้องสอบผ่านก่อนเริ่มขายหรือรับงาน</p>
        </div>
        <div class="nvm-cr-badges">
            @foreach($courses as $course)
                @php
                    $done = $course['lesson_count'] > 0 && $course['completed_lessons'] >= $course['lesson_count'];
                @endphp
                <a href="{{ route('user.classroom.course', $course['id']) }}" class="nvm-card nvm-cr-badge">
                    <span class="nvm-cv-course__ic"><svg class="nvm-ico"><use href="#nvm-i-{{ $crIcons[$course['role']] ?? 'award' }}"/></svg></span>
                    <div class="nvm-cr-badge__txt">
                        <h3>{{ $course['title'] }}</h3>
                        <p>{{ number_format($course['lesson_count']) }} บท@if($course['total_seconds'] > 0) · {{ \App\Models\ClassroomLesson::minutesText((int) $course['total_seconds']) }}@endif · สอบ {{ $course['question_count'] }} ข้อ ผ่าน {{ $course['pass_score'] }}</p>
                        <div class="nvm-cv-bar nvm-cv-bar--thin {{ $done ? 'is-ok' : '' }}">
                            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $course['progress_pct'] }}" aria-label="ความคืบหน้าคอร์ส{{ $course['role_label'] }}"><i style="--w: {{ (int) $course['progress_pct'] }}%"></i></div>
                        </div>
                        <div class="nvm-cv-row">
                            @if($course['certified'])
                                <x-training-badge :badge="['certified' => true, 'role' => $course['role'], 'label' => \App\Services\Classroom\TrainingBadge::label($course['role']), 'needs_refresh' => $course['needs_refresh']]" :size="22" label />
                            @endif
                            @if($course['certified'] && $course['needs_refresh'])
                                <span class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>กติกาอัปเดตแล้ว ควรทบทวน</span>
                            @elseif($course['certified'])
                                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผ่านแล้ว</span>
                            @elseif($course['lesson_count'] === 0)
                                <span class="nvm-chip"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>บทเรียนเร็วๆ นี้</span>
                            @elseif($done)
                                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>พร้อมสอบแล้ว</span>
                            @else
                                <span class="nvm-chip">เรียนแล้ว {{ $course['completed_lessons'] }}/{{ $course['lesson_count'] }} บท</span>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
@endif

@if(! empty($guides))
    @php
        $guideCats = array_intersect_key(\App\Services\Classroom\ClassroomGuideCatalog::CATEGORIES, array_flip(array_column($guides, 'category')));
        // ดัชนีค้นหา: ชื่อหน้าจอทุกบทของทุกเล่ม (ค้นในเครื่อง ไม่ยิงเซิร์ฟเวอร์)
        $guideIndex = [];
        foreach ($guides as $g) {
            foreach ($g['chapters'] as $c) {
                $guideIndex[] = [$c['title'], $g['category_label'], route('user.classroom.guide', $g['slug']).'#cg-'.$c['slug']];
            }
        }
    @endphp
    <section aria-labelledby="nvm-cg-list-h" class="nvm-stack nvm-rv" x-data="{
            cat: '', q: '', index: {{ \Illuminate\Support\Js::from($guideIndex) }},
            hits() { const q = this.q.trim().toLowerCase(); return q === '' ? [] : this.index.filter((r) => r[0].toLowerCase().includes(q)).slice(0, 24); },
         }">
        <div class="nvm-cr-head">
            <h2 id="nvm-cg-list-h" data-tour="learn.classroom.guides">คู่มือใช้งานจากหน้าจอจริง</h2>
            <p>{{ count($guideIndex) }} หน้าจอ มีหมายเลขชี้ทุกปุ่ม เลือกตามงานที่คุณทำ ไม่ต้องสอบ</p>
        </div>
        <div class="nvm-cg-find">
            <label class="nvm-sr" for="nvm-cg-q">ค้นหาหน้าจอที่อยากใช้เป็น</label>
            <input id="nvm-cg-q" type="search" x-model="q" placeholder="ค้นหาหน้าจอ เช่น ถอนเงิน คูปอง ติดตามไรเดอร์" autocomplete="off">
            <div class="nvm-cg-cats" role="group" aria-label="เลือกหมวดคู่มือ" x-show="q.trim() === ''">
                <button type="button" :aria-pressed="(cat === '').toString()" aria-pressed="true" @click="cat = ''">ทั้งหมด</button>
                @foreach($guideCats as $key => $label)
                    <button type="button" :aria-pressed="(cat === '{{ $key }}').toString()" aria-pressed="false" @click="cat = '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <ul class="nvm-cg-hits" x-show="q.trim() !== ''" x-cloak>
            <template x-for="r in hits()" :key="r[2]">
                <li><a :href="r[2]"><span x-text="r[0]"></span><small x-text="r[1]"></small></a></li>
            </template>
            <li x-show="hits().length === 0" class="nvm-cv-muted">ไม่พบหน้าจอที่ตรงกับคำนี้ ลองใช้คำสั้นลง หรือเลือกจากหมวดแทน</li>
        </ul>
        <div class="nvm-cv-grid" x-show="q.trim() === ''">
            @foreach($guides as $g)
                <div x-show="cat === '' || cat === '{{ $g['category'] }}'">
                    @include('user.classroom.partials.guide-card', ['g' => $g])
                </div>
            @endforeach
        </div>
    </section>
@endif

</div>
@endsection

@push('scripts')
<script>
    // ── กรอง/ค้นหาหลักสูตรโดยไม่โหลดหน้าใหม่: ดึงหน้าเดิมด้วยตัวกรองใหม่ แล้วแทนเฉพาะส่วน #catalog ──
    (function () {
        var busy = null;
        var shown = window.location.search;

        async function load(url, push) {
            var box = document.getElementById('catalog');
            if (!box || !window.fetch || !window.DOMParser) { window.location.href = url; return; }
            if (busy) busy.abort();
            var ctl = busy = new AbortController();
            box.classList.add('is-loading');
            try {
                var res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin', signal: ctl.signal });
                if (!res.ok || res.redirected) throw new Error('load');
                var next = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('catalog');
                if (!next) throw new Error('catalog');
                var typing = document.activeElement && document.activeElement.id === 'cv-q';
                box.innerHTML = next.innerHTML;
                if (push) history.pushState({ catalog: true }, '', url);
                shown = new URL(url).search;
                if (typing) { var q = document.getElementById('cv-q'); if (q) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); } }
            } catch (e) {
                if (e.name === 'AbortError') return;
                window.location.href = url;
                return;
            }
            if (busy === ctl) { busy = null; box.classList.remove('is-loading'); }
        }

        document.addEventListener('click', function (e) {
            var a = e.target.closest('#catalog .nvm-cr-filters a[href]');
            if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            load(a.href, true);
        });
        document.addEventListener('submit', function (e) {
            if (!e.target.matches('#catalog form[role="search"]')) return;
            e.preventDefault();
            var url = new URL(e.target.action);
            new FormData(e.target).forEach(function (v, k) { if (String(v).trim() !== '') url.searchParams.set(k, String(v).trim()); });
            load(url.href, true);
        });
        // ย้อนกลับ/ไปข้างหน้า: โหลดใหม่เฉพาะเมื่อตัวกรองต่างจากที่แสดงอยู่ (การเลื่อนไป #catalog ไม่นับ)
        window.addEventListener('popstate', function () { if (window.location.search !== shown) load(window.location.href, false); });
    })();
</script>
@endpush
