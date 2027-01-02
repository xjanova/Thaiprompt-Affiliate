{{--
 | ห้องประชุมของฉัน — ผู้ดูแลระบบสูงสุด · CEO · ผู้จัดการเขตที่อนุมัติแล้ว สร้างห้องแล้วได้ลิงก์ส่งให้ทีมงาน เปิดพร้อมกันได้หลายห้อง
 | เวทีด้านบน = ห้องที่เพิ่งสร้าง หรือห้องที่กำลังประชุม/ใกล้ถึงเวลาที่สุด · หน้าตา: public/theme-nova/member/meeting.css
--}}
@extends('layouts.user-nova')

@section('title', 'ห้องประชุม')

@section('content')
@php
    $scene = fn (string $theme, string $size = '') => asset('images/meeting/'.(isset(\App\Models\MeetingRoom::THEMES[$theme]) ? $theme : 'royal').$size.'.webp');
    $day = fn ($at, string $format) => $at->locale('th')->translatedFormat($format);
    // ข้อความเชิญชุดเดียวกันทั้งปุ่มคัดลอกและปุ่ม LINE
    $say = fn ($room) => 'ห้องประชุม '.$room->title."\n".($room->starts_at ? $day($room->starts_at, 'j M').' '.$room->starts_at->format('H:i')." น.\n" : '').$room->inviteUrl();
    $usable = fn ($room) => ! $room->isClosing() && ! $room->bookingExpired(($relayRooms[$room->relayName()]['devices'] ?? 0) > 0);
    $next = $created && $usable($created) ? $created : ($open->onFirstPage() ? $open->getCollection()->first($usable) : null);
    $others = $open->getCollection()->reject(fn ($room) => $room->is($next));
    $later = old('_token') ? (bool) old('starts_at') : ($booking || ! $days[0]['left']);
    $start = old('starts_at') ?: ($booking ? $booking.'T'.($booking === today()->toDateString() ? '' : '09:00') : '');
@endphp

<div class="mtg">
    @include('meeting._top', ['title' => 'ห้องประชุม', 'lead' => 'เปิดห้อง ส่งลิงก์ให้ทีม แล้วเข้าประชุมได้เลย', 'tab' => 'index', 'canHost' => true])

    @unless ($ready)
        <p class="mtg-note mtg-note--bad">@include('meeting._icon', ['name' => 'alert'])ระบบประชุมยังไม่พร้อมใช้งาน สร้างห้องไว้ก่อนได้ แต่ยังเข้าห้องไม่ได้</p>
    @endunless

    @if ($next)
        @php $live = $next->status === 'live'; @endphp
        <section class="mtg-stage" style="background-image:url('{{ $scene($next->theme) }}')" x-data="mtgRoom">
            @if ($created && $next->is($created))
                <p class="mtg-when">@include('meeting._icon', ['name' => 'check'])สร้างห้องแล้ว คัดลอกลิงก์ส่งให้ทีมงานได้เลย</p>
            @else
                <p @class(['mtg-when', 'is-live' => $live]) @if (! $live && $next->starts_at) x-data="mtgWhen({{ $next->starts_at->timestamp }})" x-text="text" @endif>{{ $live ? 'กำลังประชุม' : ($next->starts_at ? 'ห้องถัดไป' : 'เปิดเข้าได้ทันที') }}</p>
            @endif
            <h2>{{ $next->title }}</h2>
            <p>{{ $next->starts_at ? $day($next->starts_at, 'lที่ j F').' เวลา '.$next->starts_at->format('H:i').' น.' : 'ไม่ได้นัดเวลา เข้าได้ตลอดวันนี้' }} ใช้ประมาณ {{ $next->duration_minutes ?? 60 }} นาที</p>
            @if ($created && $next->is($created))<p class="mtg-link">{{ $next->inviteUrl() }}</p>@endif
            <div class="mtg-row" data-tour="network.meeting-rooms.room">@include('meeting._actions', ['room' => $next, 'available' => true, 'main' => true])</div>
            @include('meeting._team', ['room' => $next])
        </section>
    @else
        <section class="mtg-stage" style="background-image:url('{{ asset('images/meeting/hero.webp') }}')">
            <h2>ยังไม่มีห้องที่รอประชุม</h2>
            <p>ตั้งชื่อห้องแล้วเปิดได้ทันที หรือเลือกวันนัดล่วงหน้า</p>
            <div class="mtg-row"><a href="#book" class="nvm-btn nvm-btn--gold">จองห้อง</a></div>
        </section>
    @endif

    <div class="mtg-cols">
        <div class="mtg-list">
            <div class="mtg-row mtg-row--ends">
                <h2>{{ $next ? 'ห้องอื่นของฉัน' : 'ห้องของฉัน' }}</h2>
                <a href="#book" class="mtg-act mtg-jump">@include('meeting._icon', ['name' => 'plus'])จองห้องใหม่</a>
            </div>
            @forelse ($others as $room)
                @php
                    $at = $room->starts_at ?? $room->created_at;
                    $available = $usable($room);
                    $unverified = $room->status === 'live' && $room->pastBookingDay() && $relayRooms === null;
                @endphp
                <article @class(['nvm-card mtg-room', 'is-off' => ! $available]) x-data="mtgRoom">
                    <div class="mtg-room__day" style="background-image:url('{{ $scene($room->theme, '-thumb') }}')"><span>{{ $at->isToday() ? 'วันนี้' : $day($at, 'D') }}</span><b>{{ $at->day }}</b><span>{{ $day($at, 'M') }}</span></div>
                    <div class="mtg-room__body">
                        <div>
                            <h3>{{ $room->title }}</h3>
                            <p class="mtg-sub">
                                @if ($available)
                                    {{ $room->status === 'live' ? 'กำลังประชุม เริ่ม '.$at->format('H:i').' น.' : ($room->starts_at ? $at->format('H:i').' – '.$at->copy()->addMinutes($room->duration_minutes ?? 60)->format('H:i').' น.' : 'เปิดเข้าได้ทันที') }}
                                @elseif ($unverified)
                                    ยังตรวจสถานะห้องข้ามวันไม่ได้ ลองโหลดหน้าใหม่อีกครั้ง
                                @else
                                    {{ $room->isClosing() ? 'รีเลย์ยังไม่ยืนยันการปิดห้อง' : 'เลยวันจองแล้ว ปิดห้องนี้แล้วจองใหม่' }}
                                @endif
                            </p>
                        </div>
                        <div class="mtg-row">@include('meeting._actions', ['main' => false])</div>
                        @includeWhen($available, 'meeting._team')
                    </div>
                </article>
            @empty
                <p class="nvm-card mtg-empty">{{ $next ? 'ไม่มีห้องอื่นที่จองไว้' : 'ห้องที่เปิดหรือจองไว้จะอยู่ตรงนี้' }}</p>
            @endforelse
            <div class="nvm-pager">{{ $open->links() }}</div>

            @if ($ended->isNotEmpty())
                <section class="nvm-card mtg-card">
                    <h2>ประชุมที่จบแล้ว</h2>
                    <ul class="mtg-past">
                        @foreach ($ended as $room)
                            <li><span>{{ $room->title }}</span><span>{{ $room->ended_at ? $day($room->ended_at, 'j M H:i') : '' }} เข้า {{ $room->joined_count }} คน @if ($room->joined_count)<a class="mtg-names" href="{{ route('meeting.attendance', $room) }}">โหลดรายชื่อ</a>@endif</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <form id="book" method="POST" action="{{ route('meeting.store') }}" class="nvm-card mtg-card mtg-form" x-data="mtgBook">
            @csrf
            <div>
                <h2>สร้างห้องใหม่</h2>
                <p class="mtg-sub">วันละ {{ $limit->daily_rooms }} ห้อง รวมทุกทีม ห้องละไม่เกิน {{ $limit->people() }} คน</p>
            </div>

            <div class="mtg-form" data-tour="network.meeting-rooms.name">
                <label class="nvm-field"><span class="nvm-label">ชื่อห้อง</span>
                    <input type="text" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="เช่น ประชุมทีมประจำสัปดาห์" class="nvm-input @error('title') is-bad @enderror">
                    @error('title')<span class="nvm-err">{{ $message }}</span>@enderror
                </label>
                <div class="nvm-field" data-part="when">
                    <span class="nvm-label">ประชุมเมื่อไร</span>
                    <div class="mtg-seg">
                        <button type="button" :aria-pressed="!later" @click="later = false">เปิดเลยตอนนี้</button>
                        <button type="button" :aria-pressed="later" @click="later = true">นัดล่วงหน้า</button>
                    </div>
                    <p class="nvm-err" x-show="!later && !days[0].left" x-cloak>วันนี้เต็มแล้ว เลือกนัดวันอื่น</p>
                    @error('starts_at')<p class="nvm-err">{{ $message }}</p>@enderror
                </div>
                <div class="nvm-field" x-show="later" @unless ($later) x-cloak @endunless>
                    <input type="hidden" name="starts_at" :value="date + 'T' + time" :disabled="!later">
                    <div class="mtg-days" role="group" aria-label="เลือกวันนัด">
                        <template x-for="d in days" :key="d.date">
                            <button type="button" :disabled="!d.left" :aria-pressed="date === d.date" :aria-label="say(d.date) + (d.left ? ' ว่าง ' + d.left + ' ห้อง' : ' เต็ม')" @click="date = d.date">
                                <span x-text="d.date === today ? 'วันนี้' : th(d.date, { weekday: 'short' })"></span><b x-text="+d.date.slice(8)"></b><span x-text="d.left ? 'ว่าง ' + d.left : 'เต็ม'"></span>
                            </button>
                        </template>
                    </div>
                    <div class="mtg-two">
                        <label class="nvm-field"><span class="nvm-label">เวลาเริ่ม</span>
                            <select class="nvm-input" x-model="time" @change="chosen = true" aria-label="เวลาเริ่ม">
                                <template x-for="t in times" :key="t"><option :value="t" x-text="t + ' น.'" :selected="t === time"></option></template>
                            </select>
                        </label>
                        <label class="nvm-field"><span class="nvm-label">หรือเลือกวันอื่น</span>
                            <input type="date" class="nvm-input" :min="today" max="2037-12-31" x-model.lazy="picked">
                        </label>
                    </div>
                </div>
            </div>

            <div class="nvm-field">
                <span class="nvm-label">ใช้เวลากี่นาที</span>
                <div class="nvm-picks">
                    @foreach ([30, 60, 90, 120, 180] as $minutes)
                        <button type="button" :class="+mins === {{ $minutes }} && 'is-on'" :aria-pressed="+mins === {{ $minutes }}" @click="mins = {{ $minutes }}">{{ $minutes }}</button>
                    @endforeach
                </div>
            </div>
            <div class="mtg-two">
                <label class="nvm-field"><span class="nvm-label">กำหนดเอง (นาที)</span>
                    <input class="nvm-input" type="number" inputmode="numeric" name="duration_minutes" min="15" max="720" required x-model.number="mins" value="{{ old('duration_minutes', 60) }}">
                </label>
                <div class="nvm-field"><label class="nvm-label" for="mtg-people">กี่คน รวมผู้จัด</label>
                    <div class="mtg-step">
                        <button type="button" aria-label="ลดจำนวนคน" :disabled="people <= 1" @click="people = Math.max(1, (+people || 1) - 1)">@include('meeting._icon', ['name' => 'minus'])</button>
                        <input id="mtg-people" type="number" inputmode="numeric" name="expected_people" min="1" max="{{ $limit->people() }}" required x-model.number="people" value="{{ old('expected_people', min(10, $limit->people())) }}">
                        <button type="button" aria-label="เพิ่มจำนวนคน" :disabled="people >= {{ $limit->people() }}" @click="people = Math.min({{ $limit->people() }}, (+people || 0) + 1)">@include('meeting._icon', ['name' => 'plus'])</button>
                    </div>
                </div>
            </div>
            @error('expected_people')<p class="nvm-err">{{ $message }}</p>@enderror

            <fieldset data-tour="network.meeting-rooms.theme">
                <legend class="nvm-label">ฉากของห้อง เปลี่ยนได้ตลอดระหว่างประชุม</legend>
                <div class="mtg-scenes">
                    @foreach (\App\Models\MeetingRoom::THEMES as $key => $label)
                        <label><input type="radio" name="theme" value="{{ $key }}" @checked(old('theme', 'royal') === $key)><img src="{{ $scene($key, '-thumb') }}" alt="" loading="lazy"><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset>

            <div data-tour="network.meeting-rooms.rules">
                @foreach ([
                    'mute_on_join' => ['ปิดไมค์ทุกคนตอนเข้าห้อง', 'ลดเสียงรบกวนตอนเริ่ม', true],
                    'allow_unmute' => ['สมาชิกเปิดไมค์เองได้', 'ถ้าปิด ต้องยกมือขอพูด', true],
                    'allow_share' => ['สมาชิกแชร์หน้าจอได้', 'ถ้าปิด แชร์ได้เฉพาะผู้จัด', false],
                    'waiting_room' => ['ต้องรออนุมัติก่อนเข้าห้อง', 'เหมาะกับประชุมเฉพาะกลุ่ม', false],
                    'multi_device' => ['ไอดีเดียวเข้าได้หลายเครื่อง', 'ใช้คอมกับมือถือพร้อมกัน', true],
                ] as $key => [$label, $hint, $default])
                    <label class="mtg-switch"><span>{{ $label }}<small>{{ $hint }}</small></span><input type="checkbox" role="switch" name="{{ $key }}" value="1" @checked(old('_token') ? old($key) : $default)></label>
                @endforeach
            </div>

            <p class="mtg-sum" aria-live="polite"><b x-text="later ? say(date) : 'เปิดเข้าได้ทันที'"></b><span x-text="(later ? time + ' – ' + until + ' น. ' : '') + (+mins || 0) + ' นาที ' + (+people || 0) + ' คน'"></span></p>
            <button class="nvm-btn nvm-btn--gold" data-tour="network.meeting-rooms.create" :disabled="!later && !days[0].left" x-text="later ? 'จองห้อง' : 'สร้างห้อง'">สร้างห้อง</button>
            <p class="nvm-help">ปฏิทินรวมแสดงชื่อผู้จัดและเวลา ไม่แสดงชื่อห้องหรือลิงก์</p>
        </form>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('mtgRoom', () => ({
        copied: false, team: false,
        async copy(text) {
            try { await navigator.clipboard.writeText(text); } catch { window.prompt('คัดลอกลิงก์นี้', text); return; }
            this.copied = true;
            setTimeout(() => this.copied = false, 2500);
        },
    }));
    Alpine.data('mtgWhen', (at) => ({
        text: '', timer: null,
        init() { this.tick(); this.timer = setInterval(() => this.tick(), 15000); },
        destroy() { clearInterval(this.timer); },
        tick() {
            const m = Math.ceil((at - Date.now() / 1000) / 60), h = Math.floor(m / 60), d = Math.floor(h / 24);
            this.text = m <= 0 ? 'ถึงเวลานัดแล้ว เข้าห้องได้เลย'
                : 'เริ่มในอีก ' + (d ? d + ' วัน' + (h % 24 ? ' ' + h % 24 + ' ชม.' : '') : (h ? h + ' ชม. ' : '') + (m % 60 ? m % 60 + ' นาที' : ''));
        },
    }));
    Alpine.data('mtgTeam', (url) => ({
        q: '', rows: [], selected: {}, page: 1, more: false, busy: false, problem: '', seq: 0,
        get count() { return Object.keys(this.selected).length; },
        init() { this.load(1); },
        async load(page) {
            const seq = ++this.seq;
            this.problem = '';
            this.busy = true;
            try {
                const res = await fetch(url + '?' + new URLSearchParams({ q: this.q, page }), { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error();
                const data = await res.json();
                if (seq === this.seq) { this.rows = data.rows; this.more = data.more; this.page = page; }
            } catch {
                if (seq === this.seq) this.problem = 'โหลดรายชื่อไม่ได้ ลองค้นหาอีกครั้ง';
            } finally { if (seq === this.seq) this.busy = false; }
        },
    }));
    Alpine.data('mtgBook', () => {
        const now = {{ Js::from(now()->format('H:i')) }}, start = {{ Js::from($start) }}, days = {{ Js::from($days) }};
        const clock = (m) => String(Math.floor(m / 60) % 24).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
        const mins = (t) => +t.slice(0, 2) * 60 + +t.slice(3, 5);
        return {
            days, today: days[0].date, later: {{ Js::from($later) }}, picked: '',
            date: start.slice(0, 10) || (days.find((d) => d.left) || days[0]).date, time: start.slice(11, 16),
            mins: {{ Js::from(old('duration_minutes', 60)) }}, people: {{ Js::from(old('expected_people', min(10, $limit->people()))) }},
            chosen: !!start.slice(11), // เลือกเวลาเองแล้ว เปลี่ยนวันก็ไม่แก้ให้
            init() {
                this.fit();
                this.$watch('date', (value) => { this.picked = days.some((d) => d.date === value) ? '' : value; this.fit(); });
                this.$watch('picked', (value) => { if (value) this.date = value; });
                if (!days.some((d) => d.date === this.date)) this.picked = this.date;
            },
            // ทุก 15 นาที · วันนี้เหลือเฉพาะเวลาที่ยังไม่ผ่าน
            get times() {
                const from = this.date === this.today ? Math.ceil((mins(now) + 1) / 15) * 15 : 0;
                const list = Array.from({ length: 96 }, (_, i) => i * 15).filter((m) => m >= from).map(clock);
                if (this.time && !list.includes(this.time) && (this.date !== this.today || this.time > now)) list.push(this.time);
                return list.length ? list.sort() : ['23:59'];
            },
            fit() { if (!this.chosen || !this.times.includes(this.time)) this.time = this.date === this.today ? this.times[Math.min(1, this.times.length - 1)] : '09:00'; },
            get until() { return clock(mins(this.time || '00:00') + (+this.mins || 0)); },
            th: (date, format) => new Date(date + 'T00:00').toLocaleDateString('th-TH', format),
            say(date) { return this.th(date, { weekday: 'long', day: 'numeric', month: 'long' }); },
        };
    });
});
</script>
@endsection
