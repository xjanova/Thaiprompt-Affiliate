{{--
    ผังผู้บริโภค (PV) — MlmDashboardController::genealogy
    ดีไซน์ที่บอสเลือก 2026-12-17 (docs/design/member-trees/): วงแหวน 5 วงรอบตัวเรา (ทิศทาง A) + คอลัมน์ไล่ชั้น/ค้นหา (ทิศทาง B)
    ตัวแปร: $member, $hasBinary, $referralUrl, $summary (ConsumerTreeReadService::summary)
    ข้อมูลในหน้านี้เป็นของผังผู้บริโภคเท่านั้น — ค่าบริหารจาก GP อยู่หน้า user.mlm.management
--}}
@extends('layouts.user-nova')

@section('title', 'ผังผู้บริโภค (PV)')

@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/member/mlm.css') }}?v={{ filemtime(public_path('theme-nova/member/mlm.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/trees.css') }}?v={{ filemtime(public_path('theme-nova/member/trees.css')) }}">
@endpush

@php
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $ret = $summary['retention'];
    $tone = match ($ret['status']) { 'active' => 'ok', 'grace_period' => 'warn', default => 'bad' };
    $retLabel = match ($ret['status']) { 'active' => 'รักษายอดแล้ว', 'grace_period' => 'ช่วงผ่อนผัน', default => 'ยังไม่ถึงเกณฑ์' };
    $isBiz = $member->isBusiness();
    $kpis = [
        ['PV ส่วนตัวเดือนนี้', number_format($summary['personal_pv']).' PV'],
        ['PV ทีมเดือนนี้', number_format($summary['team_pv']).' PV'],
        ['คอมมิชชั่น PV เดือนนี้', '฿'.number_format($summary['commission_month'], 2)],
    ];
@endphp

@section('content')
<div class="nvt nvt--pv"
     x-data="nvtConsumer(@js($summary['rings']), @js(route('user.mlm.consumer.children')), @js(route('user.mlm.consumer.search')))">

@include('user.mlm.partials.tree-head', ['tree' => 'pv', 'member' => $member, 'kpis' => $kpis])

<div class="nvt-grid">
    {{-- ซ้าย: รักษายอด · อัตราคอม · ความหมายสี --}}
    <div class="nvt-col nvt-col--left">
        <section class="nvm-card nvt-box" aria-labelledby="nvt-ret-h" data-tour="network.genealogy.retention">
            <h2 class="nvt-h" id="nvt-ret-h"><span><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>สถานะรักษายอด PV</span><small>{{ now()->locale('th')->translatedFormat('F') }}</small></h2>
            @if($ret['retention_enabled'])
                <div class="nvt-ret tone-{{ $tone }}">
                    <div class="nvt-ret__ring" style="--p: {{ (float) $ret['pv_percentage'] }}">{{-- ค่าความคืบหน้าจริงต้องส่งผ่าน CSS variable --}}
                        <div><span><b>{{ $retLabel }}</b>{{ number_format($ret['pv_percentage']) }}%</span></div>
                    </div>
                    <ul>
                        <li>เป้าหมาย <b>{{ number_format($ret['required_pv']) }} PV</b></li>
                        <li>ทำได้แล้ว <b>{{ number_format($ret['monthly_pv']) }} PV</b></li>
                        @if($ret['remaining_pv'] > 0)
                            <li>ขาดอีก <b>{{ number_format($ret['remaining_pv']) }} PV</b></li>
                        @endif
                        @if($ret['in_grace_period'])
                            <li class="nvt-muted">อยู่ในช่วงผ่อนผัน {{ $ret['grace_days'] }} วันหลังซื้อล่าสุด</li>
                        @endif
                    </ul>
                </div>
            @else
                <p class="nvt-muted">ระบบรักษายอดปิดอยู่ — สมาชิกที่สถานะใช้งานได้รับคอม PV ทุกคน</p>
            @endif
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-rate-h" data-tour="network.genealogy.rates">
            <h2 class="nvt-h" id="nvt-rate-h"><span><svg class="nvm-ico"><use href="#nvm-i-leaf"/></svg>อัตราคอมจากคะแนน PV</span></h2>
            @if(count($summary['rates']))
                <table class="nvt-rates">
                    @foreach($summary['rates'] as $r)
                        <tr><td>ชั้น {{ $r['level'] }}</td><td>{{ rtrim(rtrim(number_format($r['percentage'], 2), '0'), '.') }}%</td></tr>
                    @endforeach
                </table>
            @else
                <p class="nvt-muted">ยังไม่ได้ตั้งอัตราคอมรายชั้น</p>
            @endif
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-leg-h">
            <h2 class="nvt-h" id="nvt-leg-h"><span><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ความหมายของสี</span></h2>
            <ul class="nvt-legend">
                <li class="tone-ok"><i class="nvt-dot"></i>รักษายอดแล้ว</li>
                <li class="tone-warn"><i class="nvt-dot"></i>ช่วงผ่อนผัน (ใกล้หมดอายุ)</li>
                <li class="tone-bad"><i class="nvt-dot"></i>ยังไม่ถึงเกณฑ์</li>
                <li><i class="nvt-dot nvt-dot--biz"></i>ขอบม่วง = เป็นนักธุรกิจด้วย</li>
            </ul>
        </section>
    </div>

    {{-- กลาง: วงแหวน 5 วง --}}
    <section class="nvm-card nvt-stage" aria-labelledby="nvt-ring-h">
        <h2 class="nvt-h" id="nvt-ring-h"><span><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>ทีมผู้บริโภครอบตัวคุณ 5 ชั้น</span><small>{{ number_format($summary['team_total']) }} คน</small></h2>

        @if($summary['team_total'] === 0)
            <p class="nvt-empty">ยังไม่มีสมาชิกในทีม — แชร์ลิงก์ด้านล่างเพื่อเริ่มสร้างทีม</p>
        @endif

        <div class="nvt-rings" role="group" data-tour="network.genealogy.rings" aria-label="วงแหวนสมาชิกชั้น 1 ถึง 5">
            <template x-for="ring in rings" :key="ring.level">
                <div class="nvt-ring" :style="`width:${radius(ring.level) * 2}%;height:${radius(ring.level) * 2}%`">
                    <span class="nvt-ring__tag">ชั้น <span x-text="ring.level"></span> <small x-text="'(' + fmt(ring.count) + ' คน)'"></small></span>
                </div>
            </template>
            <template x-for="p in pins" :key="p.code">
                <button type="button" class="nvt-pin" :class="['tone-' + p.status, p.type === 'business' ? 'is-biz' : '', sel && sel.code === p.code ? 'is-sel' : '']"
                        :style="`left:${p.x}%;top:${p.y}%`" @click="sel = p" :aria-label="p.name + ' ชั้น ' + p.level"></button>
            </template>
            <template x-for="m in mores" :key="'m' + m.level">
                <span class="nvt-more" :style="`left:${m.x}%;top:${m.y}%`" x-text="'+' + fmt(m.n)"></span>
            </template>
            <span class="nvt-me" aria-label="คุณ">
                @if(auth()->user()->profile_picture || auth()->user()->line_picture_url)
                    <img src="{{ auth()->user()->profile_picture_url }}" alt="">
                @else
                    {{ mb_strtoupper(mb_substr(trim((string) auth()->user()->name) ?: 'U', 0, 1)) }}
                @endif
            </span>

            <div class="nvt-pop" x-show="sel" x-cloak x-transition.opacity role="dialog" aria-label="รายละเอียดสมาชิก">
                <div><b x-text="sel?.name"></b> <span class="nvt-tag" :class="sel?.type === 'business' ? 'nvt-tag--mg' : 'nvt-tag--pv'" x-text="sel?.type === 'business' ? 'นักธุรกิจ' : 'ผู้บริโภค'"></span></div>
                <button type="button" @click="sel = null" aria-label="ปิด"><svg class="nvm-ico"><use href="#nvm-i-close"/></svg></button>
                <span class="nvt-muted"><span x-text="sel?.code"></span> · ชั้น <span x-text="sel?.level"></span> · <b x-text="fmt(sel?.pv) + ' PV'"></b> เดือนนี้ · <span x-text="statusText(sel?.status)"></span></span>
            </div>
        </div>
        <p class="nvt-muted nvt-stage__hint">แตะจุดเพื่อดูสมาชิก · วงแหวนแสดงได้วงละ {{ \App\Services\ConsumerTreeReadService::RING_SAMPLE }} คน ดูครบทุกคนได้ที่ "ไล่ดูทีมทีละชั้น" ด้านล่าง</p>
    </section>

    {{-- ขวา: จำนวนต่อชั้น · ลิงก์เชิญ · ชวนอัปเกรด --}}
    <div class="nvt-col">
        <section class="nvm-card nvt-box" aria-labelledby="nvt-cnt-h">
            <h2 class="nvt-h" id="nvt-cnt-h"><span><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>สมาชิกในทีมผู้บริโภค</span><small>5 ชั้น</small></h2>
            <div class="nvt-levels">
                @foreach($summary['level_counts'] as $lv => $n)
                    <div><small>ชั้น {{ $lv }}</small><b>{{ number_format($n) }}</b></div>
                @endforeach
            </div>
            @if($hasBinary && $nvR('user.mlm.binary-position'))
                <a class="nvm-btn nvm-btn--line nvm-btn--sm nvt-mt" href="{{ route('user.mlm.binary-position') }}"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ดูตำแหน่งขา Binary</a>
            @endif
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-ref-h" data-tour="network.genealogy.link">
            <h2 class="nvt-h" id="nvt-ref-h"><span><svg class="nvm-ico"><use href="#nvm-i-gift"/></svg>ลิงก์เชิญเข้าทีม</span></h2>
            <p class="nvt-muted">เพื่อนสมัครผ่านลิงก์นี้จะอยู่ในผังผู้บริโภคของคุณ และเลือกได้ว่าจะเป็นนักธุรกิจด้วยหรือไม่</p>
            <div class="nvm-copy nvm-copy--box">
                <code>{{ $referralUrl }}</code>
                <button type="button" @click="nvmCopy(@js($referralUrl), 'คัดลอกลิงก์เชิญแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอก</button>
            </div>
        </section>

        @unless($isBiz)
            <a class="nvm-card nvt-cta nvt-cta--link" data-tour="network.genealogy.upgrade" href="{{ route('user.mlm.management') }}">
                <svg class="nvm-ico nvt-cta__crown"><use href="#nvm-i-crown"/></svg>
                <h3>อัปเกรดเป็นนักธุรกิจ</h3>
                <p>เข้าผังผู้บริหาร รับค่าบริหารสายงานจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว ลึก 20 ชั้น — ผังผู้บริโภคของคุณยังอยู่เหมือนเดิม</p>
                <span class="nvm-btn nvm-btn--gold">ดูผังผู้บริหาร<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
            </a>
        @endunless
    </div>
</div>

{{-- ล่าง: ไล่ดูทีมทีละชั้น (คอลัมน์) + ค้นหา --}}
<section class="nvm-card nvt-box" aria-labelledby="nvt-col-h">
    <h2 class="nvt-h" id="nvt-col-h"><span><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>ไล่ดูทีมทีละชั้น</span><small>สูงสุด 5 ชั้น</small></h2>

    <div class="nvt-tools" data-tour="network.genealogy.search">
        <label class="nvt-search">
            <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
            <span class="nvm-sr">ค้นหาชื่อหรือรหัสสมาชิกในผังผู้บริโภค</span>
            <input type="search" placeholder="ค้นหาชื่อหรือรหัสสมาชิก" x-model="q" @input.debounce.400ms="search()" maxlength="60">
        </label>
    </div>

    <div x-show="q.trim().length >= 2" x-cloak>
        <p class="nvt-muted" x-show="searching">กำลังค้นหา…</p>
        <p class="nvt-empty" x-show="! searching && hits.length === 0">ไม่พบสมาชิกที่ตรงกับคำค้นในผังผู้บริโภค 5 ชั้นของคุณ</p>
        <ul class="nvt-list" x-show="hits.length">
            <template x-for="h in hits" :key="h.code">
                <li>
                    <button type="button" class="nvt-mem" @click="openPath(h)">
                        <b x-text="h.name"></b>
                        <span class="nvt-mem__pv"><span x-text="fmt(h.pv) + ' PV'"></span><i class="nvt-dot" :class="'tone-' + h.status"></i></span>
                        <small><span x-text="h.code"></span> · ชั้น <span x-text="h.level"></span></small>
                    </button>
                </li>
            </template>
        </ul>
    </div>

    <nav class="nvt-crumb" aria-label="เส้นทางที่กำลังดู">
        <template x-for="(c, i) in cols" :key="'c' + i">
            <span class="nvt-crumb__item">
                <span x-show="i > 0">›</span>
                <button type="button" @click="cut(i)" x-text="i === 0 ? 'ทีมของฉัน (ชั้น 1)' : c.owner.name + ' (ชั้น ' + c.level + ')'"></button>
            </span>
        </template>
    </nav>

    <p class="nvt-err" x-show="err" x-text="err" x-cloak></p>

    <div class="nvt-cols" data-tour="network.genealogy.columns" x-ref="cols">
        <template x-for="(c, i) in cols" :key="'col' + i + c.owner.code">
            <div class="nvt-colm">
                <div class="nvt-colm__h">ชั้น <span x-text="c.level"></span>
                    <small x-text="(i === 0 ? 'แนะนำตรง' : 'ทีมของ ' + c.owner.name) + ' · ' + fmt(c.total ?? c.members.length) + ' คน' + ((c.total ?? 0) > c.members.length ? ' (แสดง ' + fmt(c.members.length) + ' คนแรก ใช้ช่องค้นหาหาคนที่เหลือ)' : '')"></small>
                </div>
                <p class="nvt-empty" x-show="c.members.length === 0">ยังไม่มีสมาชิก</p>
                <ul>
                    <template x-for="m in c.members" :key="m.code">
                        <li>
                            <button type="button" class="nvt-mem" :class="{ 'is-sel': cols[i + 1] && cols[i + 1].owner.code === m.code, 'is-hit': hitCode === m.code }"
                                    @click="expand(i, m)" :aria-label="m.name + ' ' + fmt(m.pv) + ' PV'">
                                <b><span x-text="m.name"></span> <span class="nvt-tag nvt-tag--mg" x-show="m.type === 'business'"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>นักธุรกิจ</span></b>
                                <span class="nvt-mem__pv"><span x-text="fmt(m.pv) + ' PV'"></span><i class="nvt-dot" :class="'tone-' + m.status"></i></span>
                                <small><span x-text="m.code"></span><span x-show="m.expandable" x-text="' · ทีม ' + fmt(m.children) + ' คน ›'"></span></small>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
        <div class="nvt-colm" x-show="loading" x-cloak><p class="nvt-empty">กำลังโหลด…</p></div>
    </div>
</section>

</div>
@endsection

@push('scripts')
<script>
/**
 * ผังผู้บริโภค (PV) — วงแหวน 5 วง + คอลัมน์ไล่ชั้น + ค้นหา
 * ข้อมูลวงแหวนมาพร้อมหน้า (summary.rings) · คอลัมน์/ค้นหาดึงทีละครั้งจาก route ของผู้ใช้ที่ล็อกอินเท่านั้น
 * กดซ้ำเร็ว ๆ: คำขอเก่าที่ตอบช้ากว่าถูกทิ้ง (seq) ไม่เขียนทับคอลัมน์ที่ใหม่กว่า
 */
function nvtConsumer(rings, childrenUrl, searchUrl) {
    return {
        rings, pins: [], mores: [], sel: null,
        cols: [], loading: false, err: '', seq: 0,
        q: '', hits: [], searching: false, sseq: 0, hitCode: null,

        init() {
            this.layout();
            this.load(null, 0);
        },

        // รัศมีวงแหวน (% ของความกว้างกล่อง) — วง 1 ในสุด วง 5 นอกสุด
        radius(level) { return 14 + level * 7; },

        layout() {
            const pins = [], mores = [];
            this.rings.forEach((ring) => {
                const r = this.radius(ring.level);
                const n = ring.members.length;
                const off = ring.level * 0.7; // หมุนแต่ละวงไม่ให้จุดเรียงตรงกัน
                ring.members.forEach((m, j) => {
                    const a = off + (2 * Math.PI * j) / Math.max(n, 1);
                    pins.push(Object.assign({}, m, { x: 50 + r * Math.cos(a), y: 50 + r * Math.sin(a) }));
                });
                if (ring.count > n) {
                    mores.push({ level: ring.level, n: ring.count - n, x: 50 + r * 0.72, y: 50 - r * 0.72 });
                }
            });
            this.pins = pins;
            this.mores = mores;
        },

        async get(url) {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const json = await res.json().catch(() => ({}));
            if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดข้อมูลไม่สำเร็จ ลองใหม่อีกครั้ง'); }
            return json.data;
        },

        async load(code, index) {
            const my = ++this.seq;
            this.loading = true; this.err = '';
            try {
                const url = childrenUrl + (code ? ('?code=' + encodeURIComponent(code)) : '');
                const data = await this.get(url);
                if (my !== this.seq) { return; }
                this.cols = this.cols.slice(0, index).concat([data]);
                this.$nextTick(() => { const el = this.$refs.cols; if (el) { el.scrollTo({ left: el.scrollWidth, behavior: 'smooth' }); } });
            } catch (e) {
                if (my === this.seq) { this.err = e.message; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        expand(i, m) {
            if (! m.expandable) { this.cols = this.cols.slice(0, i + 1); return; }
            this.load(m.code, i + 1);
        },

        cut(i) { this.cols = this.cols.slice(0, i + 1); },

        async search() {
            const q = this.q.trim();
            const my = ++this.sseq;
            if (q.length < 2) { this.hits = []; this.searching = false; return; }
            this.searching = true;
            try {
                const data = await this.get(searchUrl + '?q=' + encodeURIComponent(q));
                if (my === this.sseq) { this.hits = data; }
            } catch (e) {
                if (my === this.sseq) { this.hits = []; }
            } finally {
                if (my === this.sseq) { this.searching = false; }
            }
        },

        // กางคอลัมน์ตามเส้นทางไปหาคนที่ค้นเจอ (path = รหัสชั้น 1 → คนนั้น)
        async openPath(h) {
            this.hitCode = h.code;
            // คอลัมน์แรก (ทีมของฉัน) ยังไม่มา/โหลดพัง → โหลดใหม่ก่อน ไม่งั้นคอลัมน์จะเลื่อนผิดชั้น
            if (! this.cols.length) { await this.load(null, 0); }
            if (! this.cols.length) { return; }
            this.cols = this.cols.slice(0, 1);
            const parents = h.path.slice(0, -1);
            for (let i = 0; i < parents.length; i++) {
                await this.load(parents[i], i + 1);
                if (this.err) { break; }
            }
            this.q = ''; this.hits = [];
        },

        statusText(s) { return s === 'ok' ? 'รักษายอดแล้ว' : (s === 'warn' ? 'ช่วงผ่อนผัน' : 'ยังไม่ถึงเกณฑ์'); },
        fmt(v) { return Number(v || 0).toLocaleString('th-TH'); },
    };
}
</script>
@endpush
