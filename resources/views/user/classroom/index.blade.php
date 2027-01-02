{{--
    ห้องเรียน (user.classroom.index) — ฉากเปิด · เริ่มที่นี่ · สรุปการเรียน · เรียนต่อ · ชั้นเรียน (ระดับ → กลุ่มอาชีพ) · คู่มือหน้าจอจริง
    Controller: User\ClassroomController@index
    ตัวแปร: shelves (ClassroomShelves::build — เหมือน GET /api/v1/classroom/shelves), filters {q, category, level, group},
            heroNext (หลักสูตรถัดไปของเส้นทางที่แนะนำ — ClassroomPaths),
            guides (ClassroomGuideCatalog::all — คู่มือทีละขั้นจากหน้าจอจริง),
            summary (ClassroomRewardService::summary), myCourses (ไม่เกิน 4) + myCourseTotal, requiredRoles, firstPlan, pageTitle

    ค้นหาเป็นฟอร์มธรรมดา (ใช้ได้แม้ไม่มีสคริปต์) สคริปต์ท้ายหน้าดึงเฉพาะส่วน #catalog มาแทน จึงไม่กระโดดกลับหัวหน้า
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'ห้องเรียนเศรษฐี')

@push('styles')
    @foreach(['classroom-video.css', 'classroom-home.css', 'classroom-guide.css'] as $css)
        <link rel="stylesheet" href="{{ asset('theme-nova/member/'.$css) }}?v={{ filemtime(public_path('theme-nova/member/'.$css)) }}">
    @endforeach
@endpush

@php
    // ปุ่มหลักของฉากเปิด: มีคอร์สค้าง = เรียนต่อ, ไม่มี = หลักสูตรแรกของเส้นทางที่แนะนำ
    $heroResume = collect($myCourses)->first(fn ($c) => empty($c['course_completed']) && ! empty($c['resume_lesson_id']));
    $heroLessons = collect($shelves['courses']);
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
                @if(! empty($shelves['levels']))
                    <a href="#catalog" class="nvm-btn nvm-cr-ghost">เลือกชั้นเรียน</a>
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
                @include('user.classroom.partials.course-card', ['c' => $c, 'tourless' => true])
            @endforeach
        </div>
    </section>
@endif

@if(empty($shelves['levels']))
    <section class="nvm-card nvm-box">
        <div class="nvm-empty">
            <img src="{{ asset('images/classroom/icons/book.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีคอร์สเปิดสอน</b>
            แอดมินกำลังเตรียมบทเรียน กลับมาดูใหม่เร็วๆ นี้
        </div>
    </section>
@else
    @include('user.classroom.partials.shelves')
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
    // ── ค้นหาหลักสูตรโดยไม่โหลดหน้าใหม่: ดึงหน้าเดิมด้วยคำค้นใหม่ แล้วแทนเฉพาะส่วน #catalog ──
    (function () {
        var busy = null;
        // สลับชั้นเรียนเปลี่ยนแค่ level/group ในที่อยู่ (ไม่ต้องโหลดใหม่) — ดูเฉพาะคำค้นกับหมวด
        function asked(search) { var p = new URLSearchParams(search); return (p.get('q') || '') + '|' + (p.get('category') || ''); }
        var shown = asked(window.location.search);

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
                shown = asked(new URL(url).search);
                if (typing) { var q = document.getElementById('cv-q'); if (q) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); } }
            } catch (e) {
                if (e.name === 'AbortError') return;
                window.location.href = url;
                return;
            }
            if (busy === ctl) { busy = null; box.classList.remove('is-loading'); }
        }

        document.addEventListener('click', function (e) {
            var a = e.target.closest('#catalog a[data-cr-load]');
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
        // ย้อนกลับ/ไปข้างหน้า: โหลดใหม่เฉพาะเมื่อคำค้นต่างจากที่แสดงอยู่ (การเลื่อนไป #catalog ไม่นับ)
        window.addEventListener('popstate', function () { if (asked(window.location.search) !== shown) load(window.location.href, false); });
    })();
</script>
@endpush
