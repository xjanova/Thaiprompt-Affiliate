{{--
    บทเรียนชนิดแบบฝึกหัด (user.classroom.lesson, type = exercise) · ธีมโนวาเต็ม
    Controller: User\ClassroomController@lesson
    ตัวแปร: lesson (ClassroomPresenter::lessonDetail — exercise.questions ไม่มีเฉลย), pageTitle

    ส่งคำตอบ: fetch POST user.classroom.lesson.exercise {answers: {"<qid>": index | [index, ...]}}
      → JSON เดียวกับแอป + html = เฉลยรายข้อที่เรนเดอร์จากเซิร์ฟเวอร์ (หน้านี้ไม่มีเฉลยจนกว่าจะส่ง)
    ทำซ้ำได้ไม่จำกัด · ตอบถูก ≥ pass_percent = จบบท
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'แบบฝึกหัด')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-video.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-video.css')) }}">
@endpush

@php
    $exercise = $lesson['exercise'] ?? ['questions' => [], 'pass_percent' => 60, 'best_score' => null, 'best_total' => null, 'passed' => false, 'attempts' => 0];
    $questions = $exercise['questions'];
    $exerciseCfg = [
        'submitUrl' => route('user.classroom.lesson.exercise', $lesson['id']),
        'csrf' => csrf_token(),
        'total' => count($questions),
        'completed' => (bool) $lesson['completed'],
        'quizUnlocked' => (bool) $lesson['quiz_unlocked'],
    ];
@endphp

@section('content')
<div class="nvm-stack nvm-cv" x-data="crExercise({{ \Illuminate\Support\Js::from($exerciseCfg) }})">
    <div class="nvm-cv-row nvm-cv-row--between">
        <a href="{{ route('user.classroom.course', $lesson['course']['id']) }}" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>{{ \Illuminate\Support\Str::limit($lesson['course']['title'], 40) }}</a>
        <div class="nvm-cv-row">
            <span class="nvm-chip nvm-chip--ok">แบบฝึกหัด</span>
            @if($lesson['lesson_number'])
                <span class="nvm-chip nvm-chip--gold">บทที่ {{ $lesson['lesson_number'] }}/{{ $lesson['lesson_total'] }}</span>
            @endif
        </div>
    </div>

    <section class="nvm-card nvm-box" data-tour="learn.lesson.content" aria-labelledby="nvm-cv-ex-h">
        <h1 id="nvm-cv-ex-h" class="nvm-cv-title">{!! str_replace('e-commerce', '<span class="whitespace-nowrap">e-commerce</span>', e($lesson['title'])) !!}</h1>
        @if($lesson['summary'])
            <p class="nvm-cv-lead nvm-gap-t">{{ $lesson['summary'] }}</p>
        @endif
        <ul class="nvm-cv-meta nvm-gap-t">
            <li><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ count($questions) }} ข้อ · ไม่จับเวลา</li>
            <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผ่านเมื่อตอบถูก {{ $exercise['pass_percent'] }}% ขึ้นไป</li>
            <li><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ทำซ้ำได้ไม่จำกัด</li>
            @if($lesson['xp_reward'] > 0)
                <li><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>ผ่านครั้งแรก +{{ $lesson['xp_reward'] }} XP</li>
            @endif
        </ul>
        @if($exercise['best_score'] !== null)
            <dl class="nvm-kv nvm-gap-t">
                <dt>ผลดีที่สุด ({{ $exercise['attempts'] }} ครั้ง)</dt>
                <dd>
                    <span class="nvm-num">{{ $exercise['best_score'] }}/{{ $exercise['best_total'] }}</span>
                    @if($exercise['passed'])
                        <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผ่าน</span>
                    @else
                        <span class="nvm-chip nvm-chip--bad"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ยังไม่ผ่าน</span>
                    @endif
                </dd>
            </dl>
        @endif
    </section>

    @if(count($questions) === 0)
        <section class="nvm-card nvm-box">
            <div class="nvm-empty">
                <img src="{{ asset('images/nova/cat/books.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>แบบฝึกหัดบทนี้ยังไม่มีข้อ</b>
                แอดมินกำลังเตรียมคำถาม กลับมาลองใหม่เร็วๆ นี้
            </div>
        </section>
    @else
        {{-- ฟอร์มทำแบบฝึกหัด (ซ่อนระหว่างดูเฉลย) --}}
        <form x-ref="form" x-show="!result" class="nvm-stack" x-on:submit.prevent="submit()" x-on:change="count()" novalidate>
            @foreach($questions as $n => $q)
                @php $multi = ($q['type'] ?? 'single') === 'multiple'; @endphp
                <fieldset class="nvm-card nvm-box nvm-cv-q" data-qid="{{ $q['id'] }}" data-multi="{{ $multi ? '1' : '0' }}">
                    <legend class="nvm-cv-q__t"><span class="nvm-cv-q__n nvm-num">{{ $n + 1 }}.</span> {{ $q['question'] }}</legend>
                    @if($multi)
                        <p class="nvm-help">เลือกได้มากกว่า 1 ข้อ (ต้องเลือกให้ครบทุกข้อที่ถูก)</p>
                    @elseif(($q['type'] ?? '') === 'true_false')
                        <p class="nvm-help">ตอบ ถูก หรือ ผิด</p>
                    @endif
                    @foreach($q['choices'] as $ci => $choice)
                        <label class="nvm-cv-choice">
                            @if($multi)
                                <input type="checkbox" name="answers[{{ $q['id'] }}][]" value="{{ $ci }}">
                            @else
                                <input type="radio" name="answers[{{ $q['id'] }}]" value="{{ $ci }}">
                            @endif
                            <span>{{ $choice }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach

            <section class="nvm-card nvm-box" data-tour="learn.lesson.answers">
                <p x-show="answered < total" class="nvm-help">ยังไม่ได้ตอบอีก <b class="nvm-num" x-text="total - answered"></b> ข้อ — ข้อที่ไม่ตอบนับว่าผิด</p>
                <p x-show="error" x-cloak class="nvm-err" role="alert" x-text="error"></p>
                <div class="nvm-cv-row nvm-cv-row--between nvm-cv-nav nvm-gap-t">
                    <a href="{{ route('user.classroom.course', $lesson['course']['id']) }}" class="nvm-btn nvm-btn--line nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>กลับหน้าคอร์ส</a>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">
                        <svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="busy ? 'กำลังตรวจ...' : 'ส่งคำตอบ'">ส่งคำตอบ</span>
                    </button>
                </div>
            </section>
        </form>

        {{-- ผลตรวจ + เฉลย (มาจากเซิร์ฟเวอร์หลังส่งเท่านั้น) --}}
        <section x-show="result" x-cloak class="nvm-card nvm-box nvm-cv-result" aria-live="polite" x-ref="summary">
            <h2 x-text="result && result.passed ? 'ผ่านแบบฝึกหัดแล้ว เก่งมาก!' : 'ยังไม่ผ่าน ดูเฉลยแล้วลองใหม่ได้เลย'"></h2>
            <div class="nvm-cv-score nvm-num" :class="{ 'is-ok': result && result.passed }"><span x-text="result ? result.score : 0"></span><small>/<span x-text="result ? result.total : 0"></span></small></div>
            <p x-show="result">ต้องตอบถูกอย่างน้อย <span class="nvm-num" x-text="result ? result.required : 0"></span> ข้อ ({{ $exercise['pass_percent'] }}%)</p>
            @include('user.classroom.partials.lesson-reward')
            <div class="nvm-cv-row">
                <button type="button" class="nvm-btn nvm-btn--line" x-on:click="retry()"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ทำใหม่อีกครั้ง</button>
            </div>
        </section>
        <section x-show="result" x-cloak class="nvm-stack" aria-label="เฉลยและคำอธิบาย" x-html="reviewHtml"></section>
    @endif

    <section class="nvm-card nvm-box">
        <div x-show="completed" x-cloak class="nvm-status nvm-gap-t">
            <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>ผ่านแบบฝึกหัดบทนี้แล้ว</span>
        </div>
        <div class="nvm-gap-t">
            @include('user.classroom.partials.lesson-nav', ['lesson' => $lesson])
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    // ── แบบฝึกหัด: เก็บคำตอบจากฟอร์ม → ส่ง JSON → แสดงคะแนน + เฉลย (HTML จากเซิร์ฟเวอร์) · ทำซ้ำได้ ──
    window.crExercise = function (cfg) {
        return {
            total: cfg.total,
            answered: 0,
            completed: !!cfg.completed,
            quizUnlocked: !!cfg.quizUnlocked,
            busy: false,
            error: '',
            result: null,
            reviewHtml: '',
            reward: { xp: 0, badges: [], courseCompleted: false, certificateUrl: '' },

            collect() {
                const answers = {};
                this.$refs.form.querySelectorAll('fieldset[data-qid]').forEach((fs) => {
                    const picked = Array.from(fs.querySelectorAll('input:checked')).map((el) => parseInt(el.value, 10));
                    if (!picked.length) return;
                    answers[fs.dataset.qid] = fs.dataset.multi === '1' ? picked : picked[0];
                });
                return answers;
            },

            count() {
                this.answered = Object.keys(this.collect()).length;
            },

            async submit() {
                if (this.busy) return;
                const answers = this.collect();
                if (Object.keys(answers).length < this.total && !window.confirm('ยังตอบไม่ครบ ' + (this.total - Object.keys(answers).length) + ' ข้อ (ข้อที่ไม่ตอบนับว่าผิด) ต้องการส่งเลยไหม?')) {
                    return;
                }
                this.busy = true;
                this.error = '';
                try {
                    const res = await fetch(cfg.submitUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ answers: answers }),
                    });
                    const json = await res.json().catch(() => ({}));
                    if (res.ok && json.success) {
                        const d = json.data || {};
                        this.result = { passed: !!d.passed, score: d.score | 0, total: d.total | 0, required: d.required | 0 };
                        this.reviewHtml = json.html || '';
                        this.completed = this.completed || !!d.lesson_completed;
                        this.reward = {
                            xp: d.xp_awarded | 0,
                            badges: Array.isArray(d.badges) ? d.badges : [],
                            courseCompleted: !!d.course_completed,
                            certificateUrl: d.certificate_url || '',
                        };
                        window.showNotification(json.message || 'ตรวจแล้ว', d.passed ? 'success' : 'info');
                        this.$nextTick(() => this.$refs.summary.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                    } else {
                        this.error = json.message || 'ตรวจแบบฝึกหัดไม่สำเร็จ กรุณาลองใหม่';
                    }
                } catch (e) {
                    this.error = 'เชื่อมต่อไม่ได้ กรุณาลองใหม่อีกครั้ง';
                } finally {
                    this.busy = false;
                }
            },

            retry() {
                this.result = null;
                this.reviewHtml = '';
                this.reward = { xp: 0, badges: [], courseCompleted: false, certificateUrl: '' };
                this.$refs.form.reset();
                this.answered = 0;
                this.$nextTick(() => this.$refs.form.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
        };
    };
</script>
@endpush
