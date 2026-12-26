{{--
    ตัวสำรวจผังผู้บริหารทั้งระบบ (ใช้ร่วม: แดชบอร์ดสายงาน แท็บผังผู้บริหาร · หน้าผังผู้บริหาร)
    JSON จาก MlmReportController::managementTree / managementSearch

    ตัวแปร:
      $hasBusiness  bool       มีนักธุรกิจในระบบไหม (ไม่มี = ไม่ต้องโหลด)
      $startId      ?int       เปิดที่ลูกทีมของนักธุรกิจคนนี้ (null = เริ่มจากบนสุดของผัง)
      $browserTitle ?string    หัวข้อการ์ด
--}}
@once
@push('styles')
<style>
/* ตัวสำรวจผังผู้บริหาร (โหลดทีละชั้น) — สีจากโทเคน --tr-* */
.gmt-search { display:flex; align-items:center; gap:10px; }
.gmt-search > i { color:var(--tr-muted); }
.gmt-search input { flex:1; min-width:0; }
.gmt-crumbs { display:flex; flex-wrap:wrap; align-items:center; gap:4px 6px; margin:12px 0; }
.gmt-crumbs button { max-width:220px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gmt-crumbs button.is-cur { border-color:var(--tr-gold-line); background:var(--tr-raised); }
.gmt-crumbs i { color:var(--tr-muted); font-size:10px; }
.gmt-contents { display:contents; }
.gmt-nodes { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,280px),1fr)); gap:10px; }
.gmt-node { display:flex; align-items:center; gap:10px; min-width:0; padding:10px 12px; border:1px solid var(--tr-border); border-radius:10px; background:var(--tr-surface); color:var(--tr-ink); }
.gmt-node.is-owner { grid-column:1 / -1; border-color:var(--tr-gold-line); background:var(--tr-raised); }
.gmt-node__main { flex:1; min-width:0; min-height:44px; display:flex; align-items:center; gap:10px; padding:0; border:0; background:transparent; color:inherit; font-family:inherit; text-align:left; cursor:pointer; }
.gmt-node__main[disabled] { cursor:default; }
.gmt-av { flex:none; width:38px; height:38px; border-radius:10px; display:grid; place-items:center; font-weight:700; background:var(--tr-primary); color:var(--tr-on-primary); }
.gmt-av--mg { background:var(--tr-violet-fill); color:#fff; }
.gmt-node__txt { flex:1; min-width:0; }
.gmt-node__txt b, .gmt-node__txt small { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gmt-node__txt b { font-size:14px; }
.gmt-node__txt small { font-size:12px; color:var(--tr-muted); }
.gmt-node__meta { flex:none; text-align:right; font-size:12px; color:var(--tr-muted); }
.gmt-node__meta b, .gmt-node__meta span { display:block; }
.gmt-node__meta b { color:var(--tr-ink); }
.gmt-pager { display:flex; align-items:center; justify-content:center; gap:10px; margin-top:12px; font-size:13px; color:var(--tr-muted); }
</style>
@endpush
@endonce

@php
    $startId = isset($startId) && (int) $startId > 0 ? (int) $startId : null;
    $browserTitle = $browserTitle ?? 'สำรวจผังผู้บริหารทั้งระบบ';
@endphp
<section class="tr-card tr-card-body" aria-labelledby="gmt-h"
         x-data="mldMgTree(@js(route('admin.mlm.reports.management-tree')), @js(route('admin.mlm.reports.management-search')), {{ $hasBusiness ? 'true' : 'false' }}, @js($startId))">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 mb-3">
        <h2 id="gmt-h" class="flex items-center gap-2 text-base font-bold"><i class="fas fa-sitemap text-tr-gold-ink" aria-hidden="true"></i> {{ $browserTitle }}</h2>
        <span class="tr-hint">เริ่มจากนักธุรกิจบนสุด · แตะชื่อเพื่อกางลูกทีมนักธุรกิจ</span>
    </div>

    <template x-if="! hasBusiness">
        <p class="tr-empty">ยังไม่มีนักธุรกิจในผังผู้บริหาร — ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลางจนกว่าจะมีนักธุรกิจ</p>
    </template>

    <div x-show="hasBusiness">
        <label class="gmt-search">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <span class="sr-only">ค้นหานักธุรกิจในผังผู้บริหาร</span>
            <input type="search" class="tr-input" x-model="q" @input.debounce.350ms="search()" @keydown.enter.prevent="search()" maxlength="60"
                   placeholder="ค้นหานักธุรกิจ: ชื่อ · อีเมล · เบอร์ · รหัสสมาชิก" autocomplete="off">
        </label>

        {{-- ผลค้นหา --}}
        <div class="mt-3" x-show="q.trim().length >= 2" x-cloak>
            <p class="tr-hint" x-show="searching">กำลังค้นหา…</p>
            <p class="tr-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้น</p>
            <div class="gmt-nodes" x-show="hits.length">
                <template x-for="h in hits" :key="'s' + h.id">
                    <div class="gmt-node">
                        <button type="button" class="gmt-node__main" @click="open(h.id)" :aria-label="'เปิดสายงานของ ' + h.name">
                            <span class="gmt-av gmt-av--mg" x-text="ini(h.name)"></span>
                            <span class="gmt-node__txt">
                                <b x-text="h.name"></b>
                                <small x-text="(h.code || '-') + ' · แม่: ' + (h.parent ? h.parent.name + ' (' + (h.parent.code || '-') + ')' : 'บนสุดของผัง')"></small>
                            </span>
                            <span class="gmt-node__meta"><b x-text="h.children"></b>ลูกทีม</span>
                        </button>
                        <a class="tr-btn" :href="h.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + h.name"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>
            </div>
        </div>

        {{-- สายงาน --}}
        <div x-show="q.trim().length < 2">
            <nav class="gmt-crumbs" aria-label="ตำแหน่งในผัง">
                <button type="button" class="tr-btn tr-btn-sm" :class="{ 'is-cur': ! data || ! data.owner }" @click="load(null)"><i class="fas fa-house"></i> บนสุดของผัง</button>
                <template x-for="p in (data ? data.path : [])" :key="'p' + p.id">
                    <span class="gmt-contents"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" class="tr-btn tr-btn-sm" @click="load(p.id)" x-text="p.name"></button></span>
                </template>
                <template x-if="data && data.owner">
                    <span class="gmt-contents"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" class="tr-btn tr-btn-sm is-cur" x-text="data.owner.name"></button></span>
                </template>
            </nav>

            <p class="tr-hint" x-show="loading">กำลังโหลด…</p>
            <p class="tr-error" x-show="err" x-text="err"></p>

            <div class="gmt-nodes" x-show="! loading && data">
                <template x-if="data && data.owner">
                    <div class="gmt-node is-owner">
                        <span class="gmt-av" x-text="ini(data.owner.name)"></span>
                        <span class="gmt-node__txt">
                            <b><span x-text="data.owner.name"></span> <span class="tr-pill is-warning" x-show="data.owner.is_root">รากกลาง</span></b>
                            <small x-text="(data.owner.code || '-') + (data.owner.email ? ' · ' + data.owner.email : '') + ' · ลูกทีมนักธุรกิจ ' + data.total + ' คน'"></small>
                        </span>
                        <span class="gmt-node__meta"><b x-text="baht(data.owner.paid_month)"></b>เดือนนี้</span>
                        <a class="tr-btn" :href="data.owner.url" title="เปิดหน้าสมาชิก"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>

                <template x-for="n in (data ? data.items : [])" :key="'n' + n.id">
                    <div class="gmt-node">
                        <button type="button" class="gmt-node__main" :disabled="n.children === 0" @click="load(n.id)"
                                :aria-label="n.children ? ('กางลูกทีมของ ' + n.name) : (n.name + ' ยังไม่มีลูกทีมนักธุรกิจ')">
                            <span class="gmt-av gmt-av--mg" x-text="ini(n.name)"></span>
                            <span class="gmt-node__txt">
                                <b><span x-text="n.name"></span> <span class="tr-pill is-warning" x-show="n.is_root">รากกลาง</span></b>
                                <small x-text="(n.code || '-') + ' · ' + statusTh(n.status) + (n.since ? ' · ตั้งแต่ ' + n.since : '')"></small>
                            </span>
                            <span class="gmt-node__meta"><b x-text="n.children"></b>ลูกทีม<template x-if="n.paid_month > 0"><span x-text="baht(n.paid_month)"></span></template></span>
                            <i class="fas fa-chevron-right text-tr-muted" x-show="n.children > 0" aria-hidden="true"></i>
                        </button>
                        <a class="tr-btn" :href="n.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + n.name"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>
            </div>

            <p class="tr-empty" x-show="! loading && data && data.items.length === 0"
               x-text="data && data.owner ? 'คนนี้ยังไม่มีลูกทีมนักธุรกิจ' : 'ไม่พบนักธุรกิจบนสุดของผัง'"></p>

            <div class="gmt-pager" x-show="data && data.last_page > 1">
                <button type="button" class="tr-btn tr-btn-sm" :disabled="loading || !data || data.page <= 1" @click="data && load(cur, data.page - 1)">ก่อนหน้า</button>
                <span x-text="data ? ('หน้า ' + data.page + ' / ' + data.last_page + ' · ' + data.total + ' คน') : ''"></span>
                <button type="button" class="tr-btn tr-btn-sm" :disabled="loading || !data || data.page >= data.last_page" @click="data && load(cur, data.page + 1)">ถัดไป</button>
            </div>
        </div>
    </div>
</section>

@once
@push('scripts')
<script>
/**
 * ตัวสำรวจผังผู้บริหาร — โหลดทีละระดับ (บนสุด → ลูกนักธุรกิจตรง) จาก route แอดมิน
 * คำขอที่ตอบช้ากว่าคำขอใหม่ถูกทิ้ง (seq) กดสลับเร็ว ๆ แล้วรายชื่อไม่สลับผิดคน
 * startId = เปิดที่ลูกทีมของคนนี้ก่อน (มาจากหน้าสมาชิก) — โหลดไม่ได้ (เช่นถูกเปลี่ยนเป็นผู้บริโภคแล้ว) → ถอยไปบนสุดของผัง
 */
function mldMgTree(treeUrl, searchUrl, hasBusiness, startId = null) {
    return {
        hasBusiness, data: null, cur: null, loading: false, err: '', seq: 0,
        q: '', hits: [], searching: false, sseq: 0,

        async init() {
            if (! this.hasBusiness) { return; }
            if (startId) {
                await this.load(startId);
                if (this.err) { this.err = 'เปิดสายงานของสมาชิกคนนี้ไม่ได้ (' + this.err + ') — แสดงบนสุดของผังแทน'; await this.load(null, 1, true); }
                return;
            }
            this.load(null);
        },

        async load(parent, page = 1, keepErr = false) {
            const my = ++this.seq;
            this.loading = true;
            if (! keepErr) { this.err = ''; }
            try {
                const url = new URL(treeUrl, location.origin);
                if (parent) { url.searchParams.set('parent', parent); }
                url.searchParams.set('page', page);
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my !== this.seq) { return; }
                if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดผังไม่สำเร็จ ลองใหม่อีกครั้ง'); }
                this.data = json.data;
                this.cur = parent;
            } catch (e) {
                if (my === this.seq) { this.err = e.message || 'โหลดผังไม่สำเร็จ ลองใหม่อีกครั้ง'; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        open(id) { this.q = ''; this.hits = []; this.load(id); },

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

        ini(name) { return ((name || '?').trim().charAt(0) || '?').toUpperCase(); },
        baht(v) { return '฿' + Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        statusTh(s) { return ({ active: 'ใช้งาน', inactive: 'ไม่ใช้งาน', suspended: 'ระงับ' })[s] || s || '-'; },
    };
}
</script>
@endpush
@endonce
