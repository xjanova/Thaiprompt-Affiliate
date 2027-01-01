@extends('layouts.user-nova')
@section('title', 'จัดการห้องประชุมและรีเลย์')
@section('content')
<div class="mtg" x-data="mtgControl">
    @include('meeting._top', ['title' => 'จัดการห้องประชุม', 'lead' => 'ดูทุกห้องที่เปิดอยู่ กำลังของรีเลย์ และกำหนดเพดานการใช้งาน', 'tab' => 'control', 'canHost' => true, 'admin' => true])

    <section class="mtg-console" aria-label="สถานะรีเลย์">
        <div class="mtg-row mtg-row--ends">
            <h2 x-text="!s ? (problem ? 'อ่านสถานะรีเลย์ไม่ได้' : 'กำลังตรวจรีเลย์…') : (s.paused ? 'พักการเข้าห้องอยู่' : (s.online ? 'รีเลย์พร้อมใช้งาน' : 'รีเลย์ไม่ตอบ'))">กำลังตรวจรีเลย์…</h2>
            <button type="button" class="mtg-act" @click="read()" :disabled="busy">@include('meeting._icon', ['name' => 'refresh'])<span class="mtg-num" x-text="busy ? 'กำลังตรวจ…' : 'ตรวจอีกครั้ง' + (s ? ' ล่าสุด ' + s.checked.slice(0, 5) : '')">ตรวจอีกครั้ง</span></button>
        </div>
        <p role="alert" x-show="problem" x-cloak x-text="problem" style="color:#ffb3ac"></p>
        <div class="mtg-console__in">
            <div class="mtg-gauge" :class="load >= 90 ? 'is-hot' : (load >= 70 && 'is-warm')">
                <svg viewBox="0 0 200 112" aria-hidden="true"><path d="M14 102a86 86 0 0 1 172 0"/><path d="M14 102a86 86 0 0 1 172 0" pathLength="100" :stroke-dasharray="Math.min(100, load) + ' 200'" stroke-dasharray="0 200" :style="{ opacity: load ? 1 : 0 }"/></svg>
                <strong class="mtg-num" x-text="s?.online ? s.available : '–'">–</strong>
                <p>เครื่องที่ยังรับได้</p>
                <p class="mtg-num" x-text="s?.online ? 'ใช้อยู่ ' + s.devices + ' จาก ' + s.capacity + ' (' + s.load + '%)' : ''"></p>
            </div>
            <div>
                <p>คนที่คาดว่าจะเข้าพร้อมกัน ใน 24 ชั่วโมงข้างหน้า</p>
                <h2 x-text="!s ? '…' : (s.forecast.at ? 'สูงสุด ' + s.forecast.peak + ' คน เวลา ' + s.forecast.at.slice(-5) + ' น.' : 'ไม่มีนัดในช่วงนี้')">…</h2>
                <p x-show="s && s.forecast.peak > s.capacity" x-cloak style="color:#ffb3ac" x-text="s && 'เกินความจุที่ตั้งไว้ ' + (s.forecast.peak - s.capacity) + ' เครื่อง'"></p>
                <div class="mtg-plot" role="img" :aria-label="s?.forecast.at ? 'กราฟคาดการณ์ สูงสุด ' + s.forecast.peak + ' คน จากความจุ ' + s.capacity + ' เครื่อง' : 'ไม่มีนัดใน 24 ชั่วโมงข้างหน้า'"
                     @pointermove="point($event)" @pointerdown="point($event)" @pointerleave="at = null">
                    <svg viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true">
                        <path class="area" :d="area"/><path class="line" :d="line"/><path class="base" d="M0 100H1440"/><path class="cap" :d="s ? 'M0 ' + y(s.capacity) + 'H1440' : ''"/>
                    </svg>
                    <span class="mtg-plot__cap" x-show="s" x-cloak :style="{ top: (s ? y(s.capacity) : 0) + '%' }" x-text="s && 'ความจุ ' + s.capacity"></span>
                    <div class="mtg-plot__at" x-show="at !== null && s" x-cloak :class="at > 960 && 'is-end'" :style="{ left: (at || 0) / 14.4 + '%' }"><span class="mtg-num" x-text="hour(at || 0) + ' น. ' + people(at || 0) + ' คน'"></span></div>
                </div>
                <div class="mtg-axis mtg-num" aria-hidden="true"><template x-for="m in [0, 360, 720, 1080, 1440]" :key="m"><span x-text="m ? hour(m) : 'ตอนนี้'"></span></template></div>
            </div>
        </div>
        <div class="mtg-facts">
            <p x-show="s?.online" x-cloak x-text="s?.online && 'เปิดไมค์ กล้อง หรือแชร์อยู่ ' + s.publishers + ' เครื่อง'"></p>
            <p x-show="s?.online" x-cloak x-text="s?.online && 'รีเลย์ตอบใน ' + s.ms + ' ms'"></p>
            <p>คิดจากจำนวนเครื่องที่ตั้งไว้ ไม่ใช่ CPU หรือแบนด์วิดท์ ห้องที่ไม่ระบุจำนวนคนนับเต็มเพดาน</p>
        </div>
    </section>

    <div class="mtg-admin">
        <section class="nvm-card mtg-card">
            <nav class="mtg-filter" aria-label="กรองห้อง">
                @foreach (['all' => 'ห้องทั้งหมด', 'live' => 'กำลังประชุม', 'booked' => 'จองไว้', 'stuck' => 'รอจัดการ'] as $key => $label)
                    <a href="{{ route('meeting.control', array_filter(['show' => $key === 'all' ? null : $key, 'q' => $search])) }}" @if ($show === $key) aria-current="page" @endif @class(['has-work' => $key === 'stuck' && $counts[$key]])>{{ $label }} <span class="mtg-num">{{ $counts[$key] }}</span></a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('meeting.control') }}" class="mtg-search" role="search">
                @if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
                @include('meeting._icon', ['name' => 'search'])<input type="search" name="q" value="{{ $search }}" maxlength="60" class="nvm-input" placeholder="ค้นหาชื่อห้องหรือผู้จัด แล้วกด Enter" aria-label="ค้นหาชื่อห้องหรือผู้จัด">
            </form>
            <div>
                @forelse ($rooms as $room)
                    @php
                        $at = $room->starts_at ?? $room->created_at;
                        $old = $room->status === 'open' && $room->bookingExpired();
                        [$chip, $word] = $room->isClosing() ? ['bad', 'รอปิดห้อง'] : ($old ? ['warn', 'เลยวันจอง'] : ($room->status === 'live' ? ['ok', 'กำลังประชุม'] : ['', 'จองไว้']));
                    @endphp
                    <article @class(['mtg-item', 'is-live' => $room->status === 'live']) x-data="{ code: {{ Js::from($room->code) }} }">
                        <img src="{{ asset('images/meeting/'.(isset(\App\Models\MeetingRoom::THEMES[$room->theme]) ? $room->theme : 'royal').'-thumb.webp') }}" alt="" loading="lazy">
                        <div>
                            <h3>{{ $room->title }}</h3>
                            <p class="mtg-sub">{{ $room->host?->name ?? 'ไม่พบผู้จัด' }}, {{ $at->isToday() ? 'วันนี้' : $at->locale('th')->translatedFormat('j M').' '.($at->year + 543) }} {{ $at->format('H:i') }} น.</p>
                            <p class="mtg-row"><span class="nvm-chip {{ $chip ? 'nvm-chip--'.$chip : '' }}">{{ $word }}</span>@if ($room->locked)<span class="nvm-chip nvm-chip--warn">ล็อกอยู่</span>@endif</p>
                            @if ($room->isClosing())<p class="nvm-err">รีเลย์ยังไม่ยืนยันการปิดห้อง ตอนนี้ไม่รับคนเพิ่ม</p>@endif
                        </div>
                        <div class="mtg-count mtg-num" x-show="s?.online && (s.rooms[code] || {{ Js::from($room->status === 'live') }})" x-cloak>
                            <span><b x-text="s?.rooms?.[code] || 0"></b> เครื่อง</span>
                            <span class="mtg-bar"><i :style="{ width: Math.min(100, 100 * (s?.rooms?.[code] || 0) / {{ $limit->people() }}) + '%' }"></i></span>
                            <template x-if="s?.quality?.[code]"><span :class="s.quality[code].poor && 'nvm-err'" x-text="s.quality[code].poor ? 'สัญญาณอ่อน ' + s.quality[code].poor : 'สัญญาณดี'"></span></template>
                        </div>
                        <form method="POST" action="{{ route('meeting.control.manage', $room) }}">
                            @csrf
                            @unless ($old || $room->isClosing())
                                <button name="action" class="mtg-act" value="{{ $room->locked ? 'unlock' : 'lock' }}">@include('meeting._icon', ['name' => $room->locked ? 'unlock' : 'lock']){{ $room->locked ? 'ปลดล็อก' : 'ล็อกห้อง' }}</button>
                            @endunless
                            @if ($room->status === 'live')
                                <button name="action" class="mtg-act" value="mute" data-ask="ปิดไมค์ทุกคนไหม" data-ask-text="ไมค์ของสมาชิกทุกคนใน {{ $room->title }} จะปิดทันที" data-ask-ok="ปิดไมค์">@include('meeting._icon', ['name' => 'mic-off'])ปิดไมค์สมาชิก</button>
                            @endif
                            <button name="action" class="mtg-act mtg-act--bad" value="end" data-ask="ปิดห้องนี้ไหม" data-ask-text="{{ $room->title }} จะจบทุกเครื่องทันที และลิงก์นี้ใช้ไม่ได้อีก" data-ask-ok="ปิดห้อง">{{ $room->isClosing() ? 'ลองปิดห้องอีกครั้ง' : 'ปิดห้อง' }}</button>
                        </form>
                    </article>
                @empty
                    <p class="mtg-empty">{{ $search !== '' ? 'ไม่พบห้องที่ตรงกับ "'.$search.'"' : ($show === 'stuck' ? 'ไม่มีห้องค้าง ทุกห้องปิดเรียบร้อย' : 'ยังไม่มีห้องในกลุ่มนี้') }}</p>
                @endforelse
            </div>
            <div class="nvm-pager">{{ $rooms->links() }}</div>
        </section>

        <form method="POST" action="{{ route('meeting.control.settings') }}" class="nvm-card mtg-card mtg-settings" x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true">
            @csrf
            <h2>เพดานการใช้งาน</h2>
            @foreach ([
                'daily_rooms' => ['ห้องต่อวัน รวมทุกทีม', $limit->daily_rooms, 1000, 'วันนี้ใช้ไป '.$today.' ห้อง'],
                'room_people' => ['คนต่อห้อง รวมผู้จัด', $limit->people(), 10000, 'คนถัดไปจะเข้าไม่ได้เมื่อครบ'],
                'relay_devices' => ['ความจุของรีเลย์ (เครื่อง)', $limit->relay_devices, 100000, 'ใช้ประเมินโหลด ไม่ได้กันคนเข้า'],
            ] as $key => [$label, $value, $max, $hint])
                <div class="nvm-field"><label class="nvm-label" for="mtg-{{ $key }}">{{ $label }}</label>
                    <div class="mtg-step">
                        <button type="button" aria-label="ลด {{ $label }}" @click="$refs.{{ $key }}.stepDown(); dirty = true">@include('meeting._icon', ['name' => 'minus'])</button>
                        <input id="mtg-{{ $key }}" x-ref="{{ $key }}" type="number" inputmode="numeric" name="{{ $key }}" required min="1" max="{{ $max }}" value="{{ old($key, $value) }}">
                        <button type="button" aria-label="เพิ่ม {{ $label }}" @click="$refs.{{ $key }}.stepUp(); dirty = true">@include('meeting._icon', ['name' => 'plus'])</button>
                    </div>
                    <span class="nvm-help">{{ $hint }}</span>
                </div>
            @endforeach
            <label class="mtg-switch"><span>พักการเข้าห้องใหม่ทุกห้อง<small>คนที่อยู่ในห้องยังประชุมต่อได้</small></span><input type="checkbox" role="switch" value="1" name="paused" @checked($limit->paused)></label>
            <button class="nvm-btn nvm-btn--gold" x-text="dirty ? 'บันทึกที่แก้ไว้' : 'บันทึกการตั้งค่า'">บันทึกการตั้งค่า</button>
        </form>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => Alpine.data('mtgControl', () => ({
    s: null, problem: '', busy: false, timer: null, at: null,
    init() { this.read(); this.timer = setInterval(() => { if (!document.hidden) this.read(); }, 30000); },
    destroy() { clearInterval(this.timer); },
    async read() {
        if (this.busy) return;
        this.busy = true;
        try {
            const r = await fetch({{ Js::from(route('meeting.control.status', [], false)) }}, { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error();
            this.s = await r.json();
            this.problem = this.s.problem;
        } catch { this.s = null; this.problem = 'อ่านสถานะไม่ได้ ลองโหลดหน้าอีกครั้ง'; }
        finally { this.busy = false; }
    },
    get load() { return this.s?.online ? this.s.load : 0; },
    // แกนตั้งรวมความจุเสมอ จึงเห็นว่าเหลือที่ว่างเท่าไร
    y(n) { return 100 - 100 * n / (Math.max(this.s.capacity, this.s.forecast.peak, 1) * 1.06); },
    get line() {
        if (!this.s?.forecast.at) return '';
        let d = '', last = 0;
        for (const [m, n] of this.s.forecast.steps) { d += (d ? 'H' + m : 'M0 ' + this.y(0) + 'H' + m) + 'V' + this.y(n); last = n; }
        return d + 'H1440';
    },
    get area() { return this.line && this.line + 'V100H0Z'; },
    people(m) { let n = 0; for (const [at, count] of this.s?.forecast.steps || []) if (at <= m) n = count; return n; },
    hour(m) { const [h, i] = (this.s?.checked || '00:00').split(':'); const t = +h * 60 + +i + m; return String(Math.floor(t / 60) % 24).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); },
    point(e) { const box = e.currentTarget.getBoundingClientRect(); this.at = Math.round(Math.min(1, Math.max(0, (e.clientX - box.left) / box.width)) * 1440); },
})));
</script>
@endsection
