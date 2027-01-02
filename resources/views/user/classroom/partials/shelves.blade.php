{{--
    🗄️ ชั้นเรียน: เลือกระดับ (ขั้นต้น / กลาง / สูง / เสริมความรู้) แล้วเลือกกลุ่มอาชีพข้างใน — แอปใช้โครงเดียวกัน (components/classroom/ShelfKit.tsx)
    ตัวแปร: shelves (ClassroomShelves::build), filters {q, category, level, group}
    ทุกชั้นอยู่ในหน้าแล้ว สลับด้วย Alpine ทันที ที่อยู่หน้าเว็บจำชั้นไว้ → กดย้อนกลับจากหลักสูตรแล้วอยู่ชั้นเดิม
    น้อง Eve: เริ่มสอนเมื่อไหร่ กลับไปขั้นต้น/ทั้งหมดก่อน จุดที่ชี้จึงอยู่บนจอเสมอ
--}}
@php
    $shCourses = collect($shelves['courses'])->keyBy('id');
    $shLevels = collect($shelves['levels'])->keyBy('key');
    $shLevel = $shLevels->has($filters['level']) ? $filters['level'] : (string) $shLevels->keys()->first();
    $shMap = $shLevels->map(fn ($l) => array_column($l['groups'], 'key'))->all();
    $shGroup = in_array($filters['group'], $shMap[$shLevel] ?? [], true) ? $filters['group'] : '';
@endphp
<section aria-labelledby="nvm-cv-cat-h" class="nvm-stack nvm-cr-catalog" id="catalog" aria-live="polite">
    <div class="nvm-cr-head nvm-cr-head--find">
        <div>
            <h2 id="nvm-cv-cat-h">เลือกชั้นเรียน</h2>
            <p>เลือกระดับก่อน แล้วเลือกกลุ่มของคุณ เรียนฟรีทุกหลักสูตร</p>
        </div>
        <form method="GET" action="{{ route('user.classroom.index') }}#catalog" class="nvm-cv-search" data-tour="learn.classroom.search" role="search">
            <label class="nvm-sr" for="cv-q">ค้นหาหลักสูตรหรือชื่อบทเรียน</label>
            <input id="cv-q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" class="nvm-input" placeholder="ค้นหา เช่น ค่า GP คูปอง ถอนเงิน">
            <button type="submit" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-search"/></svg>ค้นหา</button>
        </form>
    </div>

    @if($shelves['results'] !== null)
        <div class="nvm-cr-found">
            <p>พบ <b class="nvm-num">{{ count($shelves['results']) }}</b> หลักสูตร@if($filters['q'] !== '') สำหรับ "{{ $filters['q'] }}"@endif</p>
            <a href="{{ route('user.classroom.index') }}#catalog" class="nvm-btn nvm-btn--line nvm-btn--sm" data-cr-load>กลับไปดูชั้นเรียน</a>
        </div>
        @if($shelves['results'] === [])
            <section class="nvm-card nvm-box">
                <div class="nvm-empty">
                    <img src="{{ asset('images/classroom/icons/compass.webp') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ไม่พบหลักสูตรที่ตรงกับการค้นหา</b>
                    ลองใช้คำที่สั้นลง หรือกลับไปเลือกจากชั้นเรียน
                </div>
            </section>
        @else
            <ul class="nvm-cr-shelf__grid">
                @foreach($shelves['results'] as $id)
                    <li>@include('user.classroom.partials.course-card', ['c' => $shCourses[$id]])</li>
                @endforeach
            </ul>
        @endif
    @else
        <div class="nvm-stack" x-data="{
                level: @js($shLevel), group: @js($shGroup), groups: {{ \Illuminate\Support\Js::from($shMap) }},
                keep() {
                    const u = new URL(window.location.href);
                    ['audience', 'category', 'q'].forEach((k) => u.searchParams.delete(k));
                    u.searchParams.set('level', this.level);
                    this.group ? u.searchParams.set('group', this.group) : u.searchParams.delete('group');
                    history.replaceState(history.state, '', u);
                },
                pick(level) { this.level = level; if (! this.groups[level].includes(this.group)) this.group = ''; this.keep(); },
                only(group) { this.group = group; this.keep(); },
             }"
             x-on:eve-tour:start.window="if (['learn.classroom', 'learn.first-course'].includes($event.detail.tour)) { level = @js((string) $shLevels->keys()->first()); group = '' }">
            <div class="nvm-cr-levels" data-tour="learn.classroom.levels" role="group" aria-label="ระดับของหลักสูตร">
                @foreach($shLevels as $key => $level)
                    <button type="button" class="nvm-cr-level nvm-cr-level--{{ $key }} {{ $key === $shLevel ? 'is-on' : '' }}" :class="{ 'is-on': level === '{{ $key }}' }"
                            aria-pressed="{{ $key === $shLevel ? 'true' : 'false' }}" :aria-pressed="(level === '{{ $key }}').toString()" x-on:click="pick('{{ $key }}')">
                        <img src="{{ $level['image'] }}" alt="" width="240" height="240">
                        <span>
                            <b>{{ $level['label'] }}</b>
                            <small>{{ $level['hint'] }}</small>
                            <em class="nvm-num">@if($level['completed_count'] > 0)จบแล้ว {{ $level['completed_count'] }} จาก {{ $level['course_count'] }}@else{{ $level['course_count'] }} หลักสูตร@endif</em>
                        </span>
                    </button>
                @endforeach
            </div>

            @foreach($shLevels as $key => $level)
                <div class="nvm-stack" x-show="level === '{{ $key }}'" @if($key !== $shLevel) x-cloak @endif>
                    @if(count($level['groups']) > 1)
                        <div class="nvm-cr-groups" data-tour="learn.classroom.goals" role="group" aria-label="กลุ่มใน{{ $level['label'] }}">
                            <button type="button" class="nvm-cr-group {{ $shGroup === '' ? 'is-on' : '' }}" :class="{ 'is-on': group === '' }"
                                    aria-pressed="{{ $shGroup === '' ? 'true' : 'false' }}" :aria-pressed="(group === '').toString()" x-on:click="only('')">ทั้งหมด</button>
                            @foreach($level['groups'] as $g)
                                <button type="button" class="nvm-cr-group {{ $shGroup === $g['key'] ? 'is-on' : '' }}" :class="{ 'is-on': group === '{{ $g['key'] }}' }"
                                        aria-pressed="{{ $shGroup === $g['key'] ? 'true' : 'false' }}" :aria-pressed="(group === '{{ $g['key'] }}').toString()" x-on:click="only('{{ $g['key'] }}')">
                                    <img src="{{ $g['image'] }}" alt="" width="34" height="34">{{ $g['label'] }} <small class="nvm-num">{{ count($g['course_ids']) }}</small>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @foreach($level['groups'] as $g)
                        @php
                            $shIsHome = $g['home_ids'] !== [];
                            $shNext = collect($g['course_ids'])->first(fn ($id) => ! $shCourses[$id]['course_completed'] && $shCourses[$id]['lesson_count'] > 0);
                        @endphp
                        {{-- ดูทั้งหมด = เห็นแต่ละหลักสูตรครั้งเดียวในกลุ่มหลักของมัน · เลือกกลุ่ม = เห็นครบทุกหลักสูตรของกลุ่มนั้น --}}
                        <section class="nvm-cr-shelf" aria-labelledby="cr-{{ $key }}-{{ $g['key'] }}"
                                 x-show="group === '{{ $g['key'] }}'{{ $shIsHome ? " || group === ''" : '' }}" @if($shGroup !== $g['key'] && ! ($shIsHome && $shGroup === '')) x-cloak @endif>
                            <header>
                                <img src="{{ $g['image'] }}" alt="" width="56" height="56" loading="lazy">
                                <div>
                                    <h3 id="cr-{{ $key }}-{{ $g['key'] }}">{{ $g['label'] }}</h3>
                                    @if($g['hint'] !== '')<p>{{ $g['hint'] }}</p>@endif
                                </div>
                            </header>
                            <ul class="nvm-cr-shelf__grid">
                                @foreach($g['course_ids'] as $id)
                                    @php $shMirror = ! in_array($id, $g['home_ids'], true); @endphp
                                    <li @if($shMirror) x-show="group !== ''" @if($shGroup === '') x-cloak @endif @endif @if($id === $shNext) data-tour="learn.first.path" @endif>
                                        @include('user.classroom.partials.course-card', ['c' => $shCourses[$id], 'inShelf' => true])
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</section>
