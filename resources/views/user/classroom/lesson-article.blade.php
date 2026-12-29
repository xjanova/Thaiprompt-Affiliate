{{--
    บทเรียนชนิดบทความ (user.classroom.lesson, type = article) · ธีมโนวาเต็ม
    Controller: User\ClassroomController@lesson (เรียก ClassroomProgressService::open ก่อน = เริ่มนับเวลาอ่าน)
    ตัวแปร: lesson (ClassroomPresenter::lessonDetail — เหมือน GET /api/v1/classroom/lessons/{id}), pageTitle,
            topic (บทในคู่มือที่สอนหน้าจอเดียวกัน — ClassroomGuideCatalog::topicForRoute, null = ไม่มี)

    กดจบได้เมื่อเปิดอ่านครบ min_read_seconds — ตัดสินที่เซิร์ฟเวอร์ (422 READ_TOO_FAST {wait_seconds}) หน้านี้แค่นับถอยหลังให้ดู
    content_html = Markdown ที่แปลงแบบ escape HTML ดิบ + ตัดลิงก์อันตรายแล้ว (ClassroomLesson::contentHtml)
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'บทเรียน')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-home.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-home.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-lesson-media.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-lesson-media.css')) }}">
    @if($topic)
        <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-guide.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-guide.css')) }}">
    @endif
@endpush

@php
    $articleCfg = [
        'completeUrl' => route('user.classroom.lesson.complete', $lesson['id']),
        'csrf' => csrf_token(),
        'wait' => (int) $lesson['read_wait_seconds'],
        'completed' => (bool) $lesson['completed'],
        'quizUnlocked' => (bool) $lesson['quiz_unlocked'],
    ];
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cr" x-data="crArticle({{ \Illuminate\Support\Js::from($articleCfg) }})" x-init="boot()">
    <div class="nvm-cr-read" aria-hidden="true"><i x-ref="bar"></i></div>

    <article class="nvm-card nvm-cr-article" aria-labelledby="nvm-cv-ar-h">
        <header class="nvm-cr-article__top{{ $lesson['image_url'] ? ' has-art' : '' }}">
            @if($lesson['image_url'])
                <img class="nvm-cr-article__art" src="{{ $lesson['image_url'] }}" alt="" width="960" height="540" fetchpriority="high">
            @elseif(! empty($lesson['course']['cover_url']))
                <img src="{{ $lesson['course']['cover_url'] }}" alt="" width="800" height="450">
            @endif
            <a class="nvm-ph__back" href="{{ route('user.classroom.course', $lesson['course']['id']) }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>{{ \Illuminate\Support\Str::limit($lesson['course']['title'], 60) }}</a>
            <h1 id="nvm-cv-ar-h" data-tour="learn.lesson.content">{!! str_replace('e-commerce', '<span class="whitespace-nowrap">e-commerce</span>', e($lesson['title'])) !!}</h1>
            @if($lesson['summary'])
                <p>{{ $lesson['summary'] }}</p>
            @endif
            <div class="nvm-pills">
                @if($lesson['lesson_number'])
                    <span class="nvm-pill nvm-pill--gold">บทที่ {{ $lesson['lesson_number'] }}/{{ $lesson['lesson_total'] }}</span>
                @endif
                <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>อ่านอย่างน้อย {{ \App\Models\ClassroomLesson::minutesText((int) $lesson['estimated_seconds']) }}</span>
                @if($lesson['completed'])
                    <span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>อ่านจบแล้ว</span>
                @endif
            </div>
        </header>
        <div class="nvm-cr-article__in" :class="{ 'has-toc': toc.length > 2 }">
            <div class="nvm-cv-prose{{ $lesson['screen'] && ! $topic ? ' has-screen' : '' }}" x-ref="prose">
                @if($lesson['screen'] && ! $topic)
                    {{-- ภาพหน้าจอจริงของระบบ (ข้อมูลในภาพเป็นข้อมูลตัวอย่าง) --}}
                    <figure class="nvm-cr-screen">
                        <img src="{{ $lesson['screen']['image_url'] }}" alt="ภาพหน้าจอ {{ $lesson['screen']['label'] }}" width="585" height="1080">
                        <figcaption>
                            <b>{{ $lesson['screen']['label'] }}</b>
                            <span>หน้าจอจริง ข้อมูลในภาพเป็นตัวอย่าง</span>
                            @if($lesson['screen']['open_url'])
                                <a class="nvm-cr-open" href="{{ $lesson['screen']['open_url'] }}" target="_blank" rel="noopener">เปิดหน้านี้</a>
                            @endif
                        </figcaption>
                    </figure>
                @endif
                @if($lesson['content_html'] !== '' && $lesson['content_html'] !== null)
                    {!! $lesson['content_html'] !!}
                @else
                    <p class="nvm-cv-muted">บทนี้ยังไม่มีเนื้อหา</p>
                @endif
            </div>
            <nav class="nvm-cr-toc" aria-label="หัวข้อในบทนี้" x-show="toc.length > 2" x-cloak>
                <b>หัวข้อในบทนี้</b>
                <template x-for="h in toc" :key="h.id">
                    <a :href="'#' + h.id" :class="{ 'is-on': here === h.id }" x-text="h.text"></a>
                </template>
            </nav>
        </div>
    </article>

    @if($topic)
        {{-- หน้าจอจริงพร้อมเลขกำกับ ชุดเดียวกับในคู่มือ (ถ่ายใหม่ที่เดียว ขึ้นทั้งสองที่) --}}
        <section class="nvm-cg nvm-stack" aria-labelledby="nvm-cr-shots-h">
            <div class="nvm-cv-row nvm-cv-row--between">
                <h2 id="nvm-cr-shots-h">หน้าจอจริง: {{ $topic['chapter']['title'] }}</h2>
                <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ $topic['url'] }}">อ่านวิธีใช้ทีละขั้นในคู่มือ<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @foreach($topic['chapter']['steps'] as $i => $step)
                @include('user.classroom.partials.guide-step', ['step' => ['number' => $i + 1] + $step, 'label' => 'ภาพที่'])
            @endforeach
        </section>
    @endif

    <section class="nvm-card nvm-box nvm-cr-finish" data-tour="learn.lesson.read" :class="{ 'is-won': won }" aria-label="สถานะการอ่าน">
        <div class="nvm-stack">
            <div x-show="completed" x-cloak class="nvm-status">
                <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>อ่านบทนี้จบแล้ว</span>
            </div>

            <div x-show="!completed" class="nvm-cv-row nvm-cv-row--between">
                <p class="nvm-help" x-show="wait > 0">อ่านอีกประมาณ <span class="nvm-cv-countdown nvm-num" x-text="fmt(wait)">{{ \App\Models\ClassroomLesson::formatDuration((int) $lesson['read_wait_seconds']) }}</span> แล้วกดปุ่มได้</p>
                <p class="nvm-help" x-show="wait <= 0" x-cloak>อ่านครบแล้ว กดปุ่มเพื่อบันทึกว่าเรียนจบบทนี้@if($lesson['xp_reward'] > 0) (+{{ $lesson['xp_reward'] }} XP)@endif</p>
                <button type="button" class="nvm-btn nvm-btn--gold" x-on:click="complete()" :disabled="busy || wait > 0">
                    <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span x-text="busy ? 'กำลังบันทึก...' : 'อ่านจบแล้ว'">อ่านจบแล้ว</span>
                </button>
            </div>

            <p x-show="error" x-cloak class="nvm-err" role="alert" x-text="error"></p>

            @include('user.classroom.partials.lesson-reward')
            @include('user.classroom.partials.lesson-nav', ['lesson' => $lesson])
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('theme-nova/member/classroom-lesson-media.js') }}?v={{ filemtime(public_path('theme-nova/member/classroom-lesson-media.js')) }}" defer></script>
<script>
    // ── บทความ: นับถอยหลังเวลาอ่าน + ปุ่ม "อ่านจบแล้ว" (เซิร์ฟเวอร์เป็นคนตัดสินเวลาจริง) ──
    window.crArticle = function (cfg) {
        return {
            wait: Math.max(0, cfg.wait | 0),
            completed: !!cfg.completed,
            quizUnlocked: !!cfg.quizUnlocked,
            busy: false,
            error: '',
            reward: { xp: 0, badges: [], courseCompleted: false, certificateUrl: '' },
            toc: [],
            here: '',
            won: false,

            boot() {
                setInterval(() => { if (this.wait > 0) this.wait--; }, 1000);
                // $refs ของลูกยังไม่พร้อมตอน x-init ของตัวแม่ ต้องรอรอบถัดไป
                this.$nextTick(() => {
                    this.dress();
                    let queued = false;
                    const track = () => {
                        if (queued) return;
                        queued = true;
                        requestAnimationFrame(() => { queued = false; this.track(); });
                    };
                    window.addEventListener('scroll', track, { passive: true });
                    window.addEventListener('resize', track, { passive: true });
                    this.track();
                });
            },

            // แต่งเนื้อหาที่แปลงจาก Markdown: สารบัญจากหัวข้อ · ตารางกว้างเลื่อนข้างได้ · ลิงก์ไปหน้าจริงของระบบเห็นชัด
            dress() {
                const box = this.$refs.prose;
                this.toc = Array.from(box.querySelectorAll('h2')).map((h, i) => {
                    h.id = 'cr-h-' + (i + 1);
                    return { id: h.id, text: h.textContent.trim() };
                });
                box.querySelectorAll('table').forEach((table) => {
                    const wrap = document.createElement('div');
                    wrap.className = 'nvm-cr-table';
                    wrap.tabIndex = 0;
                    table.replaceWith(wrap);
                    wrap.appendChild(table);
                });
                box.querySelectorAll('a[href]').forEach((a) => {
                    if (a.querySelector('img')) return;
                    if (a.host !== window.location.host) {
                        // เว็บนอก (เช่น meta.ai) เปิดแท็บใหม่ บทเรียนยังอยู่ที่เดิม
                        a.target = '_blank';
                        a.rel = 'noopener';
                        return;
                    }
                    a.classList.add('nvm-cr-open');
                    a.insertAdjacentHTML('beforeend', '<svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-chev"/></svg>');
                });
            },

            // แถบอ่านไปถึงไหน + หัวข้อที่อยู่ตรงหน้า
            track() {
                const r = this.$refs.prose.getBoundingClientRect();
                const total = Math.max(1, r.height - window.innerHeight * 0.6);
                this.$refs.bar.style.setProperty('--r', Math.min(1, Math.max(0, (90 - r.top) / total)).toFixed(3));
                let here = this.toc.length ? this.toc[0].id : '';
                this.toc.forEach((h) => { if (document.getElementById(h.id).getBoundingClientRect().top < 160) here = h.id; });
                this.here = here;
            },

            async complete() {
                if (this.busy || this.completed) return;
                this.busy = true;
                this.error = '';
                try {
                    const res = await fetch(cfg.completeUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: '{}',
                    });
                    const json = await res.json().catch(() => ({}));
                    if (res.ok && json.success) {
                        const d = json.data || {};
                        this.completed = true;
                        this.won = true;
                        this.quizUnlocked = !!d.course_quiz_unlocked;
                        this.reward = {
                            xp: d.xp_awarded | 0,
                            badges: Array.isArray(d.badges) ? d.badges : [],
                            courseCompleted: !!d.course_completed,
                            certificateUrl: d.certificate_url || '',
                        };
                        window.showNotification(this.reward.xp > 0 ? 'อ่านจบแล้ว ได้ +' + this.reward.xp + ' XP' : (json.message || 'บันทึกว่าอ่านจบแล้ว'), 'success');
                    } else if (json.code === 'READ_TOO_FAST') {
                        this.wait = Math.max(1, (json.data && json.data.wait_seconds) | 0);
                        this.error = json.message || 'กรุณาอ่านเนื้อหาให้จบก่อน';
                    } else {
                        this.error = json.message || 'บันทึกการอ่านไม่สำเร็จ กรุณาลองใหม่';
                    }
                } catch (e) {
                    this.error = 'เชื่อมต่อไม่ได้ กรุณาลองใหม่อีกครั้ง';
                } finally {
                    this.busy = false;
                }
            },

            fmt(s) {
                s = Math.max(0, s | 0);
                const m = Math.floor(s / 60), r = s % 60;
                return m + ':' + String(r).padStart(2, '0');
            },
        };
    };
</script>
@endpush
