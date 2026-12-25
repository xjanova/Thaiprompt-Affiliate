{{--
    บทเรียนชนิดบทความ (user.classroom.lesson, type = article) · ธีมโนวาเต็ม
    Controller: User\ClassroomController@lesson (เรียก ClassroomProgressService::open ก่อน = เริ่มนับเวลาอ่าน)
    ตัวแปร: lesson (ClassroomPresenter::lessonDetail — เหมือน GET /api/v1/classroom/lessons/{id}), pageTitle

    กดจบได้เมื่อเปิดอ่านครบ min_read_seconds — ตัดสินที่เซิร์ฟเวอร์ (422 READ_TOO_FAST {wait_seconds}) หน้านี้แค่นับถอยหลังให้ดู
    content_html = Markdown ที่แปลงแบบ escape HTML ดิบ + ตัดลิงก์อันตรายแล้ว (ClassroomLesson::contentHtml)
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'บทเรียน')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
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
<div class="nvm-stack nvm-cv" x-data="crArticle({{ \Illuminate\Support\Js::from($articleCfg) }})" x-init="boot()">
    <div class="nvm-cv-row nvm-cv-row--between">
        <a href="{{ route('user.classroom.course', $lesson['course']['id']) }}" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>{{ \Illuminate\Support\Str::limit($lesson['course']['title'], 40) }}</a>
        <div class="nvm-cv-row">
            <span class="nvm-chip nvm-chip--info">📖 บทความ</span>
            @if($lesson['lesson_number'])
                <span class="nvm-chip nvm-chip--gold">บทที่ {{ $lesson['lesson_number'] }}/{{ $lesson['lesson_total'] }}</span>
            @endif
        </div>
    </div>

    <article class="nvm-card nvm-box" aria-labelledby="nvm-cv-ar-h">
        <h1 id="nvm-cv-ar-h" class="nvm-cv-title" data-tour="learn.lesson.content">{{ $lesson['title'] }}</h1>
        @if($lesson['summary'])
            <p class="nvm-cv-lead nvm-gap-t">{{ $lesson['summary'] }}</p>
        @endif
        <div class="nvm-cv-prose nvm-gap-t">
            @if($lesson['content_html'] !== '' && $lesson['content_html'] !== null)
                {!! $lesson['content_html'] !!}
            @else
                <p class="nvm-cv-muted">บทนี้ยังไม่มีเนื้อหา</p>
            @endif
        </div>
    </article>

    <section class="nvm-card nvm-box nvm-cv-sticky" data-tour="learn.lesson.read" aria-label="สถานะการอ่าน">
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

            boot() {
                setInterval(() => { if (this.wait > 0) this.wait--; }, 1000);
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
