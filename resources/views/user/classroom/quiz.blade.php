{{--
    ทำข้อสอบ (user.classroom.attempt) — ตัวเลือกสลับลำดับต่อผู้สอบ · ไม่มีเฉลยในหน้านี้ · ธีมโนวาเต็ม
    Controller: User\ClassroomController@attempt
    ตัวแปร: course (ClassroomCourse), quiz (ClassroomPresenter::attemptQuestions — เหมือน POST /api/v1/classroom/courses/{id}/quiz/start), pageTitle
    ส่งคำตอบ: answers[<question_id>] = ตำแหน่งตัวเลือก (เริ่ม 0) → POST user.classroom.attempt.submit
    🛡️ (2026-12-27) ทีละข้อ + ผังข้อ · กันคัดลอกข้อความ · ลายน้ำรหัสผู้สอบ · นับการออกจากหน้า → integrity[leaves|away_seconds] (ExamIntegrity)
    (2026-12-20) ข้อเลือกได้หลายคำตอบ (type = multiple) = checkbox answers[<question_id>][] · ข้อถูก/ผิด (true_false) = radio 2 ตัวเลือก
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'แบบทดสอบ')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
@endpush

@php
    $quizCfg = [
        'left' => (int) $quiz['time_left_seconds'],
        'total' => count($quiz['questions']),
        'courseUrl' => route('user.classroom.course', $quiz['course_id']),
        'ids' => array_column($quiz['questions'], 'id'),
        'key' => 'tp-exam-'.$quiz['attempt_id'],
    ];
    // ลายน้ำ: รูปข้อสอบที่หลุดออกไปบอกได้ว่ามาจากใคร
    $mark = 'ID '.auth()->id().' · '.$quiz['attempt_id'];
    $startClock = sprintf('%02d:%02d', intdiv($quizCfg['left'], 60), $quizCfg['left'] % 60);
@endphp

@section('content')
<form method="POST" action="{{ route('user.classroom.attempt.submit', $quiz['attempt_id']) }}" class="nvm-stack nvm-cv nvm-cv-exam"
      x-data="crQuiz({{ \Illuminate\Support\Js::from($quizCfg) }})" x-init="boot()" x-on:submit="guard($event)"
      x-on:copy.prevent x-on:cut.prevent x-on:contextmenu.prevent x-on:dragstart.prevent>
    @csrf
    <input type="hidden" name="integrity[leaves]" :value="leaves">
    <input type="hidden" name="integrity[away_seconds]" :value="away">
    <div class="nvm-cv-mark" aria-hidden="true">@for($m = 0; $m < 24; $m++)<span>{{ $mark }}</span>@endfor</div>

    <section class="nvm-card nvm-cv-quizbar nvm-cv-sticky" data-tour="learn.quiz.bar" aria-label="สถานะการทำข้อสอบ">
        <div>
            <div class="nvm-help">{{ $course?->isRoleTraining() ? 'แบบทดสอบคอร์ส'.$course->roleLabel() : 'แบบทดสอบท้ายหลักสูตร'.($course ? ' '.\Illuminate\Support\Str::limit($course->title, 40) : '') }}</div>
            <b>ตอบแล้ว <span class="nvm-num" x-text="answered">0</span>/{{ count($quiz['questions']) }} · ต้องถูก {{ $quiz['pass_score'] }} ข้อ</b>
        </div>
        <span class="nvm-cv-clock" :class="{ 'is-low': left <= 300 }" aria-live="polite">
            <svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span class="nvm-num" x-text="clock()">{{ $startClock }}</span>
        </span>
    </section>

    <div class="nvm-cv-map" role="group" aria-label="ผังข้อสอบ">
        @foreach($quiz['questions'] as $n => $q)
            <button type="button" class="nvm-num" :class="{ 'is-now': idx === {{ $n }}, 'is-done': isDone({{ $q['id'] }}) }" :aria-current="idx === {{ $n }} ? 'step' : null" x-on:click="go({{ $n }})" aria-label="ข้อ {{ $n + 1 }}">{{ $n + 1 }}</button>
        @endforeach
    </div>

    <p x-show="leaves > 0" x-cloak class="nvm-note" role="status"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>ระบบบันทึกว่าคุณออกจากหน้าสอบ <b class="nvm-num" x-text="leaves"></b> ครั้ง กรุณาอยู่ในหน้านี้จนส่งคำตอบ</span></p>

    @foreach($quiz['questions'] as $n => $q)
        @php $multi = ($q['type'] ?? 'single') === 'multiple'; @endphp
        <fieldset class="nvm-card nvm-box nvm-cv-q" data-tour="learn.quiz.question" x-show="idx === {{ $n }}" @if($n > 0) x-cloak @endif>
            <legend class="nvm-cv-q__t"><span class="nvm-cv-q__n nvm-num">{{ $n + 1 }}.</span> {{ $q['question'] }}</legend>
            @if($multi)
                <p class="nvm-help">เลือกได้มากกว่า 1 ข้อ (ต้องเลือกให้ครบทุกข้อที่ถูก)</p>
            @elseif(($q['type'] ?? '') === 'true_false')
                <p class="nvm-help">ตอบ ถูก หรือ ผิด</p>
            @endif
            @foreach($q['choices'] as $ci => $choice)
                @if($multi)
                    <label class="nvm-cv-choice" :class="{ 'is-picked': (picked[{{ $q['id'] }}] || []).includes({{ $ci }}) }">
                        <input type="checkbox" name="answers[{{ $q['id'] }}][]" value="{{ $ci }}" :checked="(picked[{{ $q['id'] }}] || []).includes({{ $ci }})" x-on:change="toggle({{ $q['id'] }}, {{ $ci }}, $event.target.checked)">
                        <span>{{ $choice }}</span>
                    </label>
                @else
                    <label class="nvm-cv-choice" :class="{ 'is-picked': picked[{{ $q['id'] }}] === {{ $ci }} }">
                        <input type="radio" name="answers[{{ $q['id'] }}]" value="{{ $ci }}" :checked="picked[{{ $q['id'] }}] === {{ $ci }}" x-on:change="pick({{ $q['id'] }}, {{ $ci }})" required>
                        <span>{{ $choice }}</span>
                    </label>
                @endif
            @endforeach
        </fieldset>
    @endforeach

    <section class="nvm-card nvm-box" data-tour="learn.quiz.submit">
        <div class="nvm-cv-row nvm-cv-row--between nvm-cv-nav">
            <button type="button" class="nvm-btn nvm-btn--line nvm-cv-back" :disabled="idx === 0" x-on:click="go(idx - 1)"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ข้อก่อนหน้า</button>
            <button type="button" class="nvm-btn" :disabled="idx >= total - 1" x-on:click="go(idx + 1)">ข้อถัดไป<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></button>
        </div>
        <p x-show="answered < total" class="nvm-help nvm-gap-t">ยังไม่ได้ตอบอีก <b class="nvm-num" x-text="total - answered"></b> ข้อ — ข้อที่ไม่ตอบนับว่าผิด</p>
        <div class="nvm-cv-row nvm-cv-row--between nvm-cv-nav nvm-gap-t">
            <a href="{{ route('user.classroom.course', $quiz['course_id']) }}" class="nvm-btn nvm-btn--line nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>กลับหน้าคอร์ส</a>
            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy" formnovalidate>
                <svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="busy ? 'กำลังส่งคำตอบ...' : 'ส่งคำตอบ'">ส่งคำตอบ</span>
            </button>
        </div>
    </section>
</form>
@endsection

@push('scripts')
<script>
    // ── หน้าทำข้อสอบ: นับถอยหลัง + นับข้อที่ตอบ + กันกดส่งซ้ำ ──
    window.crQuiz = function (cfg) {
        return {
            left: cfg.left,
            total: cfg.total,
            picked: {},
            answered: 0,
            busy: false,
            idx: 0,
            leaves: 0,
            away: 0,
            leftAt: null,
            unloading: false,

            boot() {
                // โหลดหน้าใหม่กลางคัน: คำตอบและตัวนับยังอยู่ (เก็บในเครื่องเฉพาะแท็บนี้)
                try {
                    const saved = JSON.parse(sessionStorage.getItem(cfg.key) || 'null');
                    if (saved) {
                        this.picked = saved.picked || {};
                        this.leaves = saved.leaves || 0;
                        this.away = saved.away || 0;
                        this.idx = Math.min(saved.idx || 0, this.total - 1);
                        this.answered = Object.keys(this.picked).length;
                        // กลับมาจากหน้าอื่น = นับ · กดรีเฟรช (เน็ตหลุด) = ไม่นับ
                        const nav = performance.getEntriesByType('navigation')[0];
                        if (nav && nav.type !== 'reload') this.leaves++;
                    }
                } catch (e) { /* เครื่องปิดที่เก็บข้อมูล: ทำข้อสอบต่อได้ตามปกติ */ }

                this.save();
                window.addEventListener('pagehide', () => { this.unloading = true; });
                window.addEventListener('pageshow', (e) => {
                    if (e.persisted) { this.unloading = false; this.busy = false; this.leaves++; this.save(); }
                });
                document.addEventListener('visibilitychange', () => {
                    if (this.busy || this.unloading) return;
                    if (document.hidden) {
                        this.leftAt = Date.now();
                        this.leaves++;
                    } else if (this.leftAt) {
                        this.away += Math.round((Date.now() - this.leftAt) / 1000);
                        this.leftAt = null;
                    }
                    this.save();
                });
                setInterval(() => {
                    if (this.left > 0) this.left--;
                    if (this.left === 0 && !this.busy) {
                        // หมดเวลา = ชุดนี้ใช้ไม่ได้แล้ว (เซิร์ฟเวอร์ตอบ ATTEMPT_EXPIRED) → กลับหน้าคอร์ส
                        window.location.href = cfg.courseUrl;
                    }
                }, 1000);
            },

            save() {
                try {
                    sessionStorage.setItem(cfg.key, JSON.stringify({ picked: this.picked, leaves: this.leaves, away: this.away, idx: this.idx }));
                } catch (e) { /* ไม่เป็นไร */ }
            },

            go(i) {
                this.idx = Math.max(0, Math.min(this.total - 1, i));
                this.save();
            },

            isDone(qid) {
                return this.picked[qid] !== undefined;
            },

            pick(qid, index) {
                this.picked[qid] = index;
                this.answered = Object.keys(this.picked).length;
                this.save();
            },

            // ข้อเลือกได้หลายคำตอบ: เก็บเป็นรายการ · ติ๊กออกหมด = ยังไม่ได้ตอบ
            toggle(qid, index, on) {
                const list = (this.picked[qid] || []).filter((i) => i !== index);
                if (on) list.push(index);
                if (list.length) {
                    this.picked[qid] = list;
                } else {
                    delete this.picked[qid];
                }
                this.answered = Object.keys(this.picked).length;
                this.save();
            },

            clock() {
                const m = Math.floor(this.left / 60), s = this.left % 60;
                return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            },

            guard(e) {
                if (this.busy) { e.preventDefault(); return; }
                if (this.answered < this.total && !window.confirm('ยังตอบไม่ครบ ' + (this.total - this.answered) + ' ข้อ (ข้อที่ไม่ตอบนับว่าผิด) ต้องการส่งเลยไหม?')) {
                    e.preventDefault();
                    this.go(cfg.ids.findIndex((id) => !this.isDone(id)));
                    return;
                }
                this.busy = true;
            },
        };
    };
</script>
@endpush
