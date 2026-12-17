{{--
    ผังผู้บริหาร — MlmManagementController::index
    ดีไซน์ที่บอสเลือก 2026-12-17 (docs/design/member-trees/): พีระมิด 20 ชั้น (ทิศทาง A) + รายชั้นแบบกางดู/ค้นหา (ทิศทาง B)
    ตัวแปร: $member (?MlmMember), $summary (ManagementTreeService::summaryFor), $maxLevels, $gp (GpSplitService::config)
    ผังนี้มีเฉพาะนักธุรกิจ · เงินมาจากค่า GP ของออเดอร์ที่ส่งสำเร็จ · ไม่มีคะแนน PV ปน
--}}
@extends('layouts.user-nova')

@section('title', 'ผังผู้บริหาร')

@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/member/mlm.css') }}?v={{ filemtime(public_path('theme-nova/member/mlm.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/trees.css') }}?v={{ filemtime(public_path('theme-nova/member/trees.css')) }}">
@endpush

@php
    $isBiz = (bool) ($summary['is_business'] ?? false);
    $levels = $summary['levels'] ?? array_fill(1, $maxLevels, 0);
    $byLevel = $summary['payouts']['by_level_this_month'] ?? [];
    $filled = count(array_filter($levels, fn ($n) => $n > 0));

    // สัดส่วนต่อชั้นตามค่าตั้งจริง → % ของก้อนค่าบริหารสายงาน (หารด้วยผลรวม เหมือนตอนแบ่งเงินจริง)
    $weights = collect($gp['management_levels'] ?? [])->keyBy('level')->map(fn ($r) => (float) $r['percentage']);
    $wSum = max($weights->sum(), 0.0001);
    $share = fn (int $lv) => round(($weights[$lv] ?? 0) / $wSum * 100, 2);
    $pctTxt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';

    $split = [
        ['แพลตฟอร์ม', $gp['platform_percent'] ?? 0, '#3b6ea5'],
        ['CEO', $gp['ceo_percent'] ?? 0, '#14b8a6'],
        ['โบนัสผู้บริหาร', $gp['keymen_percent'] ?? 0, '#8a6cff'],
        ['ค่าบริหารสายงาน', $gp['management_percent'] ?? 0, '#d4a64a'],
    ];

    $kpis = $isBiz ? [
        ['ค่าบริหารเดือนนี้', '฿'.number_format($summary['payouts']['this_month'], 2)],
        ['ค่าบริหารสะสม', '฿'.number_format($summary['payouts']['all_time'], 2)],
    ] : [];

    // ชั้นแรกที่มีคน — เปิดไว้ก่อนในรายชั้น
    $firstLevel = collect($levels)->filter(fn ($n) => $n > 0)->keys()->first();
    $fmtDate = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->locale('th')->translatedFormat('j M y') : '-';
@endphp

@section('content')
<div class="nvt nvt--mg"
     x-data="nvtManagement(@js(route('user.mlm.management.level')), @js(route('user.mlm.management.search')), @js($isBiz ? $firstLevel : null))">

@if(! $member)
    <section class="nvm-card nvt-box">
        <p class="nvt-empty">บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน</p>
    </section>
@else

@include('user.mlm.partials.tree-head', ['tree' => 'mg', 'member' => $member, 'kpis' => $kpis])

@foreach(['success' => 'ok', 'info' => 'warn'] as $key => $t)
    @if(session($key))
        <div class="nvm-card nvm-alert nvm-alert--{{ $t }}" role="status"><b>{{ session($key) }}</b></div>
    @endif
@endforeach

<div class="nvt-grid">
    {{-- ซ้าย: ตัวเลข · อัตราต่อชั้น --}}
    <div class="nvt-col nvt-col--left">
        <section class="nvm-card nvt-box" aria-labelledby="nvt-mgs-h">
            <h2 class="nvt-h" id="nvt-mgs-h"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ภาพรวมผังผู้บริหาร</span></h2>
            <ul class="nvt-list">
                <li><span>นักธุรกิจในผังของคุณ</span><span class="amt">{{ number_format($summary['total_downline']) }} คน</span></li>
                <li><span>ชั้นที่มีนักธุรกิจ</span><span class="amt">{{ $filled }} / {{ $maxLevels }}</span></li>
                @if($isBiz)
                    <li><span>เป็นนักธุรกิจตั้งแต่</span><span class="amt">{{ $fmtDate($summary['business_since']) }}</span></li>
                @endif
            </ul>
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-mgr-h">
            <h2 class="nvt-h" id="nvt-mgr-h"><span><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>อัตราค่าบริหาร</span><small>% ของก้อนค่าบริหารสายงาน</small></h2>
            @if($weights->isEmpty())
                <p class="nvt-muted">ยังไม่ได้ตั้งอัตรารายชั้น</p>
            @else
                <table class="nvt-rates">
                    @foreach(range(1, $maxLevels) as $lv)
                        @continue(! isset($weights[$lv]))
                        <tr><td>ชั้น {{ $lv }}</td><td>{{ $pctTxt($share($lv)) }}</td></tr>
                    @endforeach
                </table>
            @endif
        </section>
    </div>

    {{-- กลาง: พีระมิด 20 ชั้น --}}
    <section class="nvm-card nvt-stage" aria-labelledby="nvt-pyr-h">
        <h2 class="nvt-h" id="nvt-pyr-h"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>พีระมิดผู้บริหาร {{ $maxLevels }} ชั้น</span><small>แตะชั้นเพื่อดูรายชื่อ</small></h2>

        @unless($isBiz)
            <p class="nvt-empty">คุณยังเป็น <b>ผู้บริโภค</b> จึงยังไม่มีผังผู้บริหาร — อัปเกรดเป็นนักธุรกิจด้านขวาเพื่อเริ่มรับค่าบริหารสายงาน</p>
        @endunless

        <div class="nvt-pyr" role="list">
            <div class="nvt-pyr__top">
                <svg class="nvm-ico nvt-pyr__crown"><use href="#nvm-i-crown"/></svg>
                <span class="nvt-me" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) auth()->user()->name) ?: 'U', 0, 1)) }}</span>
                <span class="nvt-badge {{ $isBiz ? 'nvt-badge--mg' : 'nvt-badge--pv' }}">คุณ ({{ $isBiz ? 'นักธุรกิจ' : 'ผู้บริโภค' }})</span>
            </div>
            @foreach(range(1, $maxLevels) as $lv)
                @php $n = (int) ($levels[$lv] ?? 0); $w = 44 + ($lv - 1) * (56 / max($maxLevels - 1, 1)); @endphp
                @if($n > 0)
                    <button type="button" role="listitem" class="nvt-tier" style="--w: {{ round($w, 2) }}%" {{-- ความกว้างแต่ละชั้นต้องคำนวณ --}}
                            :class="{ 'is-on': open === {{ $lv }} }" @click="toggle({{ $lv }}, true)"
                            aria-label="ชั้น {{ $lv }} มีนักธุรกิจ {{ $n }} คน">
                        <b>ชั้น {{ $lv }}</b>
                        <span>{{ number_format($n) }} คน · {{ $pctTxt($share($lv)) }}</span>
                        <span class="nvt-tier__amt">฿{{ number_format($byLevel[$lv] ?? 0, 2) }}</span>
                    </button>
                @else
                    <div role="listitem" class="nvt-tier is-empty" style="--w: {{ round($w, 2) }}%">
                        <b>ชั้น {{ $lv }}</b>
                        <span>ยังไม่มีนักธุรกิจ — ส่วนนี้คืนกองกลาง</span>
                    </div>
                @endif
            @endforeach
        </div>
        <p class="nvt-muted nvt-stage__hint">ยอดบาทในแต่ละชั้น = ค่าบริหารที่คุณได้รับจากชั้นนั้นเดือนนี้</p>
    </section>

    {{-- ขวา: ผู้แนะนำ / อัปเกรด · รายการล่าสุด · ที่มาเงิน --}}
    <div class="nvt-col">
        @if($isBiz)
            <section class="nvm-card nvt-box" aria-labelledby="nvt-up-h">
                <h2 class="nvt-h" id="nvt-up-h"><span><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>ผู้แนะนำในผังผู้บริหาร</span></h2>
                @if($summary['management_parent'])
                    <div class="nvt-person">
                        <span class="nvt-av">{{ mb_strtoupper(mb_substr(trim((string) ($summary['management_parent']['name'] ?? '')) ?: 'U', 0, 1)) }}</span>
                        <div><b>{{ $summary['management_parent']['name'] ?? '-' }}</b><br><small class="nvt-muted">รหัสสมาชิก {{ $summary['management_parent']['member_code'] }}</small></div>
                    </div>
                @else
                    <p class="nvt-muted">คุณอยู่บนสุดของผังผู้บริหาร</p>
                @endif
            </section>
        @else
            <section class="nvm-card nvt-cta" aria-labelledby="nvt-upg-h" x-data="{ busy: false }">
                <svg class="nvm-ico nvt-cta__crown"><use href="#nvm-i-crown"/></svg>
                <h3 id="nvt-upg-h">อัปเกรดเป็นนักธุรกิจ</h3>
                <p>เข้าผังผู้บริหาร รับค่าบริหารสายงานจาก GP ลึก {{ $maxLevels }} ชั้น ไม่ต้องรักษายอด PV — ผังผู้บริโภคของคุณยังอยู่เหมือนเดิม</p>
                <form method="POST" action="{{ route('user.mlm.management.upgrade') }}" @submit="busy = true">
                    @csrf
                    <label class="nvm-sr" for="nvt-ref">รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)</label>
                    <input id="nvt-ref" type="text" name="referral_code" maxlength="64" value="{{ old('referral_code', $suggestedCode ?? '') }}"
                           placeholder="รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)" autocomplete="off">
                    @error('referral_code')<p class="nvt-err">{{ $message }}</p>@enderror
                    @if (! empty($suggestedCode))
                        <p class="nvt-okmsg">ระบบเติมรหัสนักธุรกิจที่แนะนำคุณไว้ให้แล้ว (ตามสายผู้แนะนำตัวจริง) · ถ้าลบออก ระบบจะต่อสายใต้รหัสกลาง</p>
                    @else
                        <p class="nvt-okmsg">ไม่ใส่รหัส ระบบจะต่อสายให้ใต้รหัสกลางของผังผู้บริหาร</p>
                    @endif
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">
                        <span x-show="! busy">อัปเกรดเป็นนักธุรกิจ</span><span x-show="busy" x-cloak>กำลังอัปเกรด…</span>
                    </button>
                </form>
            </section>
        @endif

        @if($isBiz)
            <section class="nvm-card nvt-box" aria-labelledby="nvt-pay-h">
                <h2 class="nvt-h" id="nvt-pay-h"><span><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>รายการค่าบริหารล่าสุด</span></h2>
                @if(count($summary['payouts']['latest']))
                    <ul class="nvt-list">
                        @foreach(array_slice($summary['payouts']['latest'], 0, 8) as $row)
                            <li>
                                <span>ออเดอร์ #{{ $row['order_id'] }} <small>· ชั้น {{ $row['level'] }}</small><br><small>{{ $fmtDate($row['created_at']) }}</small></span>
                                <span class="amt">฿{{ number_format($row['amount'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="nvt-empty">ยังไม่มีค่าบริหาร — จะเกิดเมื่อออเดอร์ในสายของคุณส่งสำเร็จ</p>
                @endif
            </section>
        @endif

        <section class="nvm-card nvt-box" aria-labelledby="nvt-gp-h">
            <h2 class="nvt-h" id="nvt-gp-h"><span><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ค่าบริหารมาจากไหน</span></h2>
            <p class="nvt-muted">ค่า GP 100% ของออเดอร์ที่ส่งสำเร็จ แบ่งเป็น</p>
            <div class="nvt-split" role="img" aria-label="สัดส่วนแบ่งค่า GP">
                @foreach($split as [$label, $pct, $color])
                    @if($pct > 0)
                        <span class="nvt-split__seg" style="flex: {{ (float) $pct }}; background: {{ $color }}">{{ $pctTxt($pct) }}</span>{{-- สัดส่วนจากค่าตั้งจริง --}}
                    @endif
                @endforeach
            </div>
            <ul class="nvt-split-legend">
                @foreach($split as [$label, $pct, $color])
                    <li><i style="background: {{ $color }}"></i>{{ $label }} {{ $pctTxt($pct) }}</li>
                @endforeach
            </ul>
            <p class="nvt-muted nvt-mt">คุณได้รับจาก "ค่าบริหารสายงาน" ตามชั้นที่ผู้ซื้ออยู่ใต้คุณ ชั้นที่ไม่มีนักธุรกิจคืนกองกลาง · "โบนัสผู้บริหาร" เป็นตำแหน่งที่แอดมินแต่งตั้ง แยกจากผังนี้</p>
        </section>
    </div>
</div>

@if($isBiz)
{{-- ล่าง: รายชื่อนักธุรกิจรายชั้น + ค้นหา --}}
<section class="nvm-card nvt-box" aria-labelledby="nvt-acc-h" x-ref="list">
    <h2 class="nvt-h" id="nvt-acc-h"><span><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>รายชื่อนักธุรกิจในสายงาน ({{ $maxLevels }} ชั้น)</span></h2>

    <div class="nvt-tools">
        <label class="nvt-search">
            <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
            <span class="nvm-sr">ค้นหาชื่อหรือรหัสสมาชิกในผังผู้บริหาร</span>
            <input type="search" placeholder="ค้นหาชื่อหรือรหัสสมาชิก" x-model="q" @input.debounce.400ms="search()" maxlength="60">
        </label>
    </div>

    <div x-show="q.trim().length >= 2" x-cloak>
        <p class="nvt-muted" x-show="searching">กำลังค้นหา…</p>
        <p class="nvt-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้นในผังของคุณ</p>
        <table class="nvt-table" x-show="hits.length">
            <thead><tr><th>ชื่อสมาชิก</th><th>รหัสสมาชิก</th><th>ชั้น</th><th>เป็นนักธุรกิจเมื่อ</th></tr></thead>
            <tbody>
                <template x-for="h in hits" :key="h.member_code">
                    <tr><td x-text="h.name || '-'"></td><td x-text="h.member_code"></td><td x-text="h.level"></td><td x-text="date(h.business_since)"></td></tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="nvt-acc" x-show="q.trim().length < 2">
        @foreach(range(1, $maxLevels) as $lv)
            @php $n = (int) ($levels[$lv] ?? 0); @endphp
            <div class="nvt-acc__row {{ $n === 0 ? 'is-empty' : '' }}" :class="{ 'is-open': open === {{ $lv }} }" id="nvt-lv-{{ $lv }}">
                <button type="button" class="nvt-acc__btn" @if($n > 0) @click="toggle({{ $lv }})" :aria-expanded="open === {{ $lv }}" @else disabled @endif>
                    <b>ชั้น {{ $lv }}</b>
                    <span>{{ number_format($n) }} คน</span>
                    <span class="nvt-muted">อัตรา {{ $pctTxt($share($lv)) }}</span>
                    @if($n > 0)<svg class="nvm-ico"><use href="#nvm-i-down"/></svg>@endif
                </button>
                @if($n > 0)
                    <div x-show="open === {{ $lv }}" x-cloak>
                        <p class="nvt-muted nvt-pad" x-show="loading">กำลังโหลด…</p>
                        <p class="nvt-err nvt-pad" x-show="err" x-text="err"></p>
                        <table class="nvt-table" x-show="! loading && page && page.level === {{ $lv }}">
                            <thead><tr><th>#</th><th>ชื่อสมาชิก</th><th>รหัสสมาชิก</th><th>เป็นนักธุรกิจเมื่อ</th></tr></thead>
                            <tbody>
                                <template x-for="(r, i) in (page ? page.data : [])" :key="r.member_code">
                                    <tr><td x-text="(page.page - 1) * page.per_page + i + 1"></td><td x-text="r.name || '-'"></td><td x-text="r.member_code"></td><td x-text="date(r.business_since)"></td></tr>
                                </template>
                            </tbody>
                        </table>
                        <div class="nvt-pager" x-show="page && page.level === {{ $lv }} && page.last_page > 1">
                            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="loading || page.page <= 1" @click="fetchLevel({{ $lv }}, page.page - 1)">ก่อนหน้า</button>
                            <span class="nvt-muted" x-text="page ? ('หน้า ' + page.page + ' / ' + page.last_page) : ''"></span>
                            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="loading || page.page >= page.last_page" @click="fetchLevel({{ $lv }}, page.page + 1)">ถัดไป</button>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
@endif

@endif
</div>
@endsection

@push('scripts')
<script>
/**
 * ผังผู้บริหาร — พีระมิด/รายชั้นเปิดชั้นเดียวกัน · รายชื่อโหลดทีละหน้า (20 คน) จาก route ของผู้ใช้ที่ล็อกอิน
 * คำขอที่ตอบช้ากว่าคำขอใหม่ถูกทิ้ง (seq) — กดสลับชั้นเร็ว ๆ แล้วรายชื่อไม่สลับผิดชั้น
 */
function nvtManagement(levelUrl, searchUrl, firstLevel) {
    return {
        open: null, page: null, loading: false, err: '', seq: 0,
        q: '', hits: [], searching: false, sseq: 0,

        init() { if (firstLevel) { this.toggle(firstLevel); } },

        toggle(lv, scroll = false) {
            if (this.open === lv && ! scroll) { this.open = null; return; }
            this.open = lv;
            this.q = '';
            this.fetchLevel(lv, 1);
            if (scroll) {
                this.$nextTick(() => document.getElementById('nvt-lv-' + lv)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
            }
        },

        async fetchLevel(lv, p) {
            const my = ++this.seq;
            this.loading = true; this.err = '';
            try {
                const res = await fetch(levelUrl + '?level=' + lv + '&page=' + p, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my !== this.seq) { return; }
                if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดรายชื่อไม่สำเร็จ ลองใหม่อีกครั้ง'); }
                this.page = json.data;
            } catch (e) {
                if (my === this.seq) { this.err = e.message; this.page = null; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        async search() {
            const q = this.q.trim();
            const my = ++this.sseq;
            if (q.length < 2) { this.hits = []; this.searching = false; return; }
            this.searching = true;
            try {
                const res = await fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my === this.sseq) { this.hits = (res.ok && json.success) ? json.data : []; }
            } catch (e) {
                if (my === this.sseq) { this.hits = []; }
            } finally {
                if (my === this.sseq) { this.searching = false; }
            }
        },

        date(iso) {
            if (! iso) { return '-'; }
            const d = new Date(iso);
            return isNaN(d) ? '-' : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
        },
    };
}
</script>
@endpush
