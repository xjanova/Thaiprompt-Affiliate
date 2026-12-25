{{--
    คู่มือใช้งานทีละขั้นจากหน้าจอจริง (user.classroom.guide) · ธีมโนวาเต็ม
    Controller: User\ClassroomController@guide
    ตัวแปร: guide (ClassroomGuideCatalog::find — บท → ขั้นตอน → ภาพหน้าจอ + จุดชี้ marks[].box เป็น % ของภาพ), pageTitle

    - ภาพ = หน้าจอจริงบนมือถือ ถ่ายด้วย scripts/classroom-guides/capture.cjs · หมายเลขบนภาพตรงกับรายการคำอธิบายข้างภาพ
    - ชี้/แตะรายการคำอธิบาย → กรอบบนภาพกะพริบ (Alpine: active ต่อขั้น)
    - "อ่านบทนี้จบแล้ว" เก็บในเครื่อง (localStorage) — คู่มืออ่านทบทวนได้ตลอด ไม่ผูกกับการสอบ
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'คู่มือ')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-guide.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-guide.css')) }}">
@endpush

@php
    $chapterSlugs = array_column($guide['chapters'], 'slug');
    $stepCount = array_sum(array_map(fn ($c) => count($c['steps']), $guide['chapters']));
@endphp

@section('content')
<div class="nvm-stack nvm-cv nvm-cg"
     x-data="crGuide({{ \Illuminate\Support\Js::from(['key' => 'tp.classroom.guide.'.$guide['slug'], 'chapters' => $chapterSlugs]) }})"
     x-init="boot()">

    <div class="nvm-cv-row nvm-cv-row--between">
        <a href="{{ route('user.classroom.index') }}" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ห้องเรียน</a>
        <span class="nvm-chip nvm-chip--gold">คู่มือใช้งาน</span>
    </div>

    <section class="nvm-ph" aria-labelledby="nvm-cg-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Step-by-step Guide</div>
                <h1 id="nvm-cg-h">{{ $guide['title'] }}</h1>
                <p class="nvm-ph__lead">{{ $guide['summary'] }}</p>
                <div class="nvm-pills">
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ count($guide['chapters']) }} บท · {{ $stepCount }} ขั้นตอน</span>
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ไม่ต้องสอบ อ่านทบทวนได้ทุกเมื่อ</span>
                </div>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    {{-- สารบัญ + ความคืบหน้า (นับบทที่กด "อ่านจบแล้ว") --}}
    <nav class="nvm-card nvm-box nvm-cg-toc" aria-label="สารบัญคู่มือ">
        <div class="nvm-meter nvm-cv-bar" data-tour="learn.guide.progress" :class="{ 'is-ok': done.length === chapters.length }">
            <div class="nvm-meter__row">
                <span>อ่านจบแล้ว <b class="nvm-num" x-text="done.length">0</b>/{{ count($guide['chapters']) }} บท</span>
                <b class="nvm-num" x-text="pct() + '%'">0%</b>
            </div>
            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="pct()" aria-label="ความคืบหน้าการอ่านคู่มือ"><i style="--w: 0%" :style="'--w: ' + pct() + '%'"></i></div>
        </div>
        <ol class="nvm-cg-toc__list" data-tour="learn.guide.contents">
            @foreach($guide['chapters'] as $ci => $chapter)
                <li>
                    <a href="#cg-{{ $chapter['slug'] }}" class="nvm-cg-toc__item" :class="{ 'is-done': isDone('{{ $chapter['slug'] }}') }">
                        <span class="nvm-cg-toc__ic" aria-hidden="true">{{ $chapter['icon'] }}</span>
                        <span class="nvm-cg-toc__t"><small>บทที่ {{ $ci + 1 }}</small>{{ $chapter['title'] }}</span>
                        <span class="nvm-cv-check" :class="{ 'is-ok': isDone('{{ $chapter['slug'] }}') }" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
                    </a>
                </li>
            @endforeach
        </ol>
        @if($guide['captured_note'] !== '')
            <p class="nvm-help nvm-cg-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>{{ $guide['captured_note'] }}</p>
        @endif
    </nav>

    @foreach($guide['chapters'] as $ci => $chapter)
        <section class="nvm-cg-chapter" id="cg-{{ $chapter['slug'] }}" aria-labelledby="cg-{{ $chapter['slug'] }}-h">
            <header class="nvm-cg-chapter__head">
                <span class="nvm-cg-chapter__ic" aria-hidden="true">{{ $chapter['icon'] }}</span>
                <div>
                    <small class="nvm-cg-chapter__no">บทที่ {{ $ci + 1 }} จาก {{ count($guide['chapters']) }}</small>
                    <h2 id="cg-{{ $chapter['slug'] }}-h">{{ $chapter['title'] }}</h2>
                    @if($chapter['summary'] !== '')
                        <p>{{ $chapter['summary'] }}</p>
                    @endif
                </div>
            </header>

            @foreach($chapter['steps'] as $step)
                <article class="nvm-card nvm-cg-step" id="cg-step-{{ $step['id'] }}" x-data="{ active: null }" aria-labelledby="cg-step-{{ $step['id'] }}-h">
                    @if($step['image_url'])
                        <figure class="nvm-cg-shot">
                            <a href="{{ $step['image_url'] }}" target="_blank" rel="noopener" class="nvm-cg-shot__frame" aria-label="ดูภาพหน้าจอขนาดเต็ม: {{ $step['title'] }}">
                                <img src="{{ $step['image_url'] }}" alt="ภาพหน้าจอจริง: {{ $step['title'] }}" width="{{ $step['image_width'] ?: 585 }}" height="{{ $step['image_height'] ?: 1266 }}" loading="lazy" decoding="async">
                                @foreach($step['marks'] as $mark)
                                    @if($mark['box'])
                                        <span class="nvm-cg-mark" :class="{ 'is-on': active === {{ $mark['n'] }} }"
                                              style="--x: {{ $mark['box']['x'] }}%; --y: {{ $mark['box']['y'] }}%; --w: {{ $mark['box']['w'] }}%; --h: {{ $mark['box']['h'] }}%;"
                                              aria-hidden="true"><b>{{ $mark['n'] }}</b></span>
                                    @endif
                                @endforeach
                            </a>
                            <figcaption class="nvm-cv-muted nvm-cv-small">แตะภาพเพื่อดูขนาดเต็ม</figcaption>
                        </figure>
                    @endif

                    <div class="nvm-cg-step__txt" data-tour="learn.guide.step">
                        <div class="nvm-cv-row">
                            <span class="nvm-chip nvm-chip--gold">ขั้นที่ {{ $step['number'] }}</span>
                        </div>
                        <h3 id="cg-step-{{ $step['id'] }}-h">{{ $step['title'] }}</h3>
                        <p class="nvm-cv-lead">{{ $step['body'] }}</p>

                        @if(! empty($step['marks']))
                            <ol class="nvm-cg-legend" aria-label="ปุ่มและช่องในภาพ">
                                @foreach($step['marks'] as $mark)
                                    <li @mouseenter="active = {{ $mark['n'] }}" @mouseleave="active = null"
                                        @click="active = active === {{ $mark['n'] }} ? null : {{ $mark['n'] }}"
                                        :class="{ 'is-on': active === {{ $mark['n'] }} }">
                                        <b class="nvm-cg-legend__n" aria-hidden="true">{{ $mark['n'] }}</b>
                                        <span><span class="nvm-sr">หมายเลข {{ $mark['n'] }}: </span>{{ $mark['text'] }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif

                        @if($step['tip'])
                            <div class="nvm-cg-note nvm-cg-note--tip"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span><b>เคล็ดลับ</b> {{ $step['tip'] }}</span></div>
                        @endif
                        @if($step['warn'])
                            <div class="nvm-cg-note nvm-cg-note--warn" role="note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span><b>ระวัง</b> {{ $step['warn'] }}</span></div>
                        @endif

                        @if($step['open_url'])
                            <a href="{{ $step['open_url'] }}" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-cg-open" target="_blank" rel="noopener">
                                เปิดหน้านี้จริง<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach

            <div class="nvm-cg-chapter__end" data-tour="learn.guide.done">
                <button type="button" class="nvm-btn" :class="isDone('{{ $chapter['slug'] }}') ? 'nvm-btn--line' : 'nvm-btn--gold'" @click="toggle('{{ $chapter['slug'] }}')">
                    <svg class="nvm-ico"><use href="#nvm-i-check"/></svg>
                    <span x-text="isDone('{{ $chapter['slug'] }}') ? 'อ่านบทนี้จบแล้ว (แตะเพื่อยกเลิก)' : 'อ่านบทนี้จบแล้ว'">อ่านบทนี้จบแล้ว</span>
                </button>
                @if(isset($guide['chapters'][$ci + 1]))
                    <a href="#cg-{{ $guide['chapters'][$ci + 1]['slug'] }}" class="nvm-btn nvm-btn--line">
                        บทถัดไป: {{ \Illuminate\Support\Str::limit($guide['chapters'][$ci + 1]['title'], 30) }}<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
                    </a>
                @else
                    <a href="{{ route('user.classroom.index') }}" class="nvm-btn nvm-btn--line">กลับห้องเรียน<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
                @endif
            </div>
        </section>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
    // ── คู่มือ: จำบทที่อ่านจบไว้ในเครื่อง (ไม่ส่งเซิร์ฟเวอร์) ──
    window.crGuide = function (cfg) {
        return {
            chapters: cfg.chapters,
            done: [],

            boot() {
                try {
                    const saved = JSON.parse(localStorage.getItem(cfg.key) || '[]');
                    // กรองเฉพาะบทที่ยังมีอยู่ (บทถูกเปลี่ยนชื่อ/ลบ → ไม่นับ)
                    this.done = Array.isArray(saved) ? saved.filter((s) => this.chapters.includes(s)) : [];
                } catch (e) {
                    this.done = [];
                }
            },

            isDone(slug) {
                return this.done.includes(slug);
            },

            toggle(slug) {
                this.done = this.isDone(slug) ? this.done.filter((s) => s !== slug) : this.done.concat([slug]);
                try { localStorage.setItem(cfg.key, JSON.stringify(this.done)); } catch (e) { /* โหมดส่วนตัว — ไม่จำก็ไม่เป็นไร */ }
            },

            pct() {
                return this.chapters.length ? Math.round(this.done.length * 100 / this.chapters.length) : 0;
            },
        };
    };
</script>
@endpush
