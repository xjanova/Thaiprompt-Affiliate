{{-- ผังองค์กร — Leadership\CeoController::org · แท็บเขต: ภาค → ผู้จัดการเขต · แท็บผู้บริหาร: เปิดดูทีละชั้นจาก orgNodes --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', 'ผังองค์กร')

@section('content')
<div class="nvm-stack">
    <section class="ld-top"><div class="ld-top__head">
        <div><h1>ผังองค์กร</h1><p>{{ $tab === 'zones' ? 'ใครดูแลพื้นที่ไหน แยกตามภาค' : 'สายงานนักธุรกิจทั้งระบบ กดชื่อเพื่อดูคนถัดไป' }}</p></div>
        <nav class="ld-seg" aria-label="เลือกผัง" data-tour="network.ceo-org.tabs">
            <a href="{{ route('user.ceo.org') }}" @if($tab === 'zones') aria-current="true" @endif>ผู้จัดการเขต</a>
            <a href="{{ route('user.ceo.org', ['tab' => 'business']) }}" @if($tab === 'business') aria-current="true" @endif>ผังผู้บริหาร</a>
        </nav>
    </div></section>

    @if($tab === 'zones')
        <section class="nvm-card ld-box" data-tour="network.ceo-org.tree">
            <ul class="ld-tree">
                @foreach($regions as $r)
                    <li><details open>
                        <summary><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg><span class="ld-row__t"><b>{{ $r['name'] }}</b><small>ผู้ดูแล {{ number_format($r['totals']['managers']) }} คน · จองแล้ว {{ number_format($r['totals']['total'] - $r['totals']['free']) }} จาก {{ number_format($r['totals']['total']) }} อำเภอ</small></span></summary>
                        <ul>
                            @forelse($r['managers'] as $x)
                                <li><a class="ld-row" href="{{ route('user.ceo.team.show', $x['manager']['id']) }}">
                                    @if($x['manager']['photo'])<img class="ld-av" src="{{ $x['manager']['photo'] }}" alt="" loading="lazy" width="44" height="44">@else<span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-user"/></svg></span>@endif
                                    <span class="ld-row__t"><b>{{ $x['manager']['name'] }}</b><small>{{ collect($x['provinces'])->map(fn ($c, $p) => $p.' '.$c)->join(' · ') }} อำเภอ</small></span>
                                    <span class="nvm-chip nvm-chip--{{ $x['manager']['approved'] ? 'ok' : 'warn' }}">{{ $x['manager']['approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ' }}</span>
                                </a></li>
                            @empty<li><p class="ld-none">ยังไม่มีผู้ดูแลในภาคนี้</p></li>@endforelse
                        </ul>
                    </details></li>
                @endforeach
            </ul>
        </section>
    @else
        <section class="nvm-card ld-box" data-tour="network.ceo-org.tree" x-data="ldOrg({{ \Illuminate\Support\Js::from(['url' => route('user.ceo.org.nodes', [], false), 'tree' => $tree]) }})">
            <form class="ld-filter" @submit.prevent="search()" role="search">
                <label class="nvm-sr" for="ld-oq">ค้นหานักธุรกิจ</label>
                <input id="ld-oq" class="nvm-input" type="search" x-model="q" maxlength="60" placeholder="ชื่อหรือรหัสสมาชิก อย่างน้อย 2 ตัวอักษร">
                <button class="nvm-btn nvm-btn--line" :disabled="busy">ค้นหา</button>
            </form>
            <div class="ld-path nvm-gap-t">
                <button type="button" @click="open(null)">บนสุดของผัง</button>
                <template x-for="p in tree.path" :key="p.id"><span>› <button type="button" @click="open(p.id)" x-text="p.name"></button></span></template>
                <template x-if="tree.owner"><span>› <b x-text="tree.owner.name"></b></span></template>
                <template x-if="found"><span>› <b>ผลค้นหา</b></span></template>
            </div>
            <p class="nvm-note is-bad" x-show="error" x-cloak x-text="error" role="alert"></p>
            <ul class="ld-list" :class="busy ? 'is-loading' : ''" aria-live="polite">
                <template x-for="n in tree.items" :key="n.id">
                    <li><button type="button" class="ld-row ld-node" @click="open(n.id)" :disabled="n.children === 0">
                        <span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg></span>
                        <span class="ld-row__t"><b x-text="n.name"></b><small x-text="detail(n)"></small></span>
                        <span class="nvm-chip" x-show="n.children > 0" x-text="'สายตรง ' + n.children + ' คน'"></span>
                    </button></li>
                </template>
            </ul>
            <p class="ld-none" x-show="!busy && tree.items.length === 0" x-cloak>ไม่มีรายชื่อในชั้นนี้</p>
            <div class="ld-filter nvm-gap-t" x-show="tree.last_page > 1" x-cloak>
                <button type="button" class="nvm-btn nvm-btn--line" @click="open(tree.owner?.id ?? null, tree.page - 1)" :disabled="busy || tree.page <= 1">ก่อนหน้า</button>
                <span x-text="'หน้า ' + tree.page + ' จาก ' + tree.last_page"></span>
                <button type="button" class="nvm-btn nvm-btn--line" @click="open(tree.owner?.id ?? null, tree.page + 1)" :disabled="busy || tree.page >= tree.last_page">ถัดไป</button>
            </div>
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => Alpine.data('ldOrg', (cfg) => ({
    tree: cfg.tree, q: '', found: false, busy: false, error: '', seq: 0,
    detail(n) {
        return [n.code, n.since ? 'เป็นนักธุรกิจ ' + n.since : '', n.parent ? 'ใต้ ' + n.parent.name : '', n.paid_month > 0 ? 'ค่าบริหารเดือนนี้ ฿' + n.paid_month.toLocaleString('th-TH', { minimumFractionDigits: 2 }) : ''].filter(Boolean).join(' · ');
    },
    open(node, page = 1) { this.load({ ...(node ? { node } : {}), page }, false); },
    search() { const q = this.q.trim(); q.length < 2 ? (q === '' ? this.open(null) : this.error = 'พิมพ์อย่างน้อย 2 ตัวอักษร') : this.load({ q }, true); },
    async load(params, found) {
        const seq = ++this.seq; // คำตอบที่มาช้ากว่าต้องไม่ทับรายการล่าสุด
        this.busy = true; this.error = '';
        try {
            const r = await fetch(cfg.url + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20000) });
            if (!r.ok) throw new Error();
            const d = await r.json();
            if (seq === this.seq) { this.tree = d; this.found = found; }
        } catch (e) {
            if (seq === this.seq) this.error = 'โหลดผังไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้วลองใหม่';
        } finally { if (seq === this.seq) this.busy = false; }
    },
})));
</script>
@endpush
