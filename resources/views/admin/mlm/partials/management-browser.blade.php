{{--
    ตัวสำรวจผังผู้บริหารทั้งระบบ (ใช้ร่วม: แดชบอร์ดสายงาน แท็บผังผู้บริหาร · หน้าผังผู้บริหาร)
    JSON จาก MlmReportController::managementTree / managementSearch

    ตัวแปร:
      $hasBusiness  bool       มีนักธุรกิจในระบบไหม (ไม่มี = ไม่ต้องโหลด)
      $startId      ?int       เปิดที่ลูกทีมของนักธุรกิจคนนี้ (null = เริ่มจากบนสุดของผัง)
      $browserTitle ?string    หัวข้อการ์ด
--}}
@php
    $startId = isset($startId) && (int) $startId > 0 ? (int) $startId : null;
    $browserTitle = $browserTitle ?? 'สำรวจผังผู้บริหารทั้งระบบ';
@endphp
<section class="tp-card" aria-labelledby="mld-br-h"
         x-data="mldMgTree(@js(route('admin.mlm.reports.management-tree')), @js(route('admin.mlm.reports.management-search')), {{ $hasBusiness ? 'true' : 'false' }}, @js($startId))">
    <div class="mld-h">
        <span id="mld-br-h"><i class="fas fa-sitemap"></i> {{ $browserTitle }}</span>
        <small>เริ่มจากนักธุรกิจบนสุด · แตะชื่อเพื่อกางลูกทีมนักธุรกิจ</small>
    </div>

    <template x-if="! hasBusiness">
        <p class="mld-empty">ยังไม่มีนักธุรกิจในผังผู้บริหาร — ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลางจนกว่าจะมีนักธุรกิจ</p>
    </template>

    <div x-show="hasBusiness">
        <label class="mld-search tp-well">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <span class="sr-only">ค้นหานักธุรกิจในผังผู้บริหาร</span>
            <input type="search" x-model="q" @input.debounce.350ms="search()" @keydown.enter.prevent="search()" maxlength="60"
                   placeholder="ค้นหานักธุรกิจ: ชื่อ · อีเมล · เบอร์ · รหัสสมาชิก" autocomplete="off">
        </label>

        {{-- ผลค้นหา --}}
        <div class="mld-gap-t" x-show="q.trim().length >= 2" x-cloak>
            <p class="mld-muted" x-show="searching">กำลังค้นหา…</p>
            <p class="mld-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้น</p>
            <div class="mld-nodes" x-show="hits.length">
                <template x-for="h in hits" :key="'s' + h.id">
                    <div class="mld-node">
                        <button type="button" class="mld-node__main" @click="open(h.id)" :aria-label="'เปิดสายงานของ ' + h.name">
                            <span class="mld-av mld-av--mg" x-text="ini(h.name)"></span>
                            <span class="mld-node__txt">
                                <b x-text="h.name"></b>
                                <small x-text="(h.code || '-') + ' · แม่: ' + (h.parent ? h.parent.name + ' (' + (h.parent.code || '-') + ')' : 'บนสุดของผัง')"></small>
                            </span>
                            <span class="mld-node__meta"><b x-text="h.children"></b>ลูกทีม</span>
                        </button>
                        <a class="mld-node__go" :href="h.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + h.name"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>
            </div>
        </div>

        {{-- สายงาน --}}
        <div x-show="q.trim().length < 2">
            <nav class="mld-crumbs" aria-label="ตำแหน่งในผัง">
                <button type="button" :class="{ 'is-cur': ! data || ! data.owner }" @click="load(null)"><i class="fas fa-house"></i> บนสุดของผัง</button>
                <template x-for="p in (data ? data.path : [])" :key="'p' + p.id">
                    <span class="mld-contents"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" @click="load(p.id)" x-text="p.name"></button></span>
                </template>
                <template x-if="data && data.owner">
                    <span class="mld-contents"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" class="is-cur" x-text="data.owner.name"></button></span>
                </template>
            </nav>

            <p class="mld-muted" x-show="loading">กำลังโหลด…</p>
            <p class="mld-err" x-show="err" x-text="err"></p>

            <div class="mld-nodes" x-show="! loading && data">
                <template x-if="data && data.owner">
                    <div class="mld-node is-owner">
                        <span class="mld-av" x-text="ini(data.owner.name)"></span>
                        <span class="mld-node__txt">
                            <b><span x-text="data.owner.name"></span> <span class="tp-pill tp-pill-gold mld-badge-root" x-show="data.owner.is_root">รากกลาง</span></b>
                            <small x-text="(data.owner.code || '-') + (data.owner.email ? ' · ' + data.owner.email : '') + ' · ลูกทีมนักธุรกิจ ' + data.total + ' คน'"></small>
                        </span>
                        <span class="mld-node__meta"><b x-text="baht(data.owner.paid_month)"></b>เดือนนี้</span>
                        <a class="mld-node__go" :href="data.owner.url" title="เปิดหน้าสมาชิก"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>

                <template x-for="n in (data ? data.items : [])" :key="'n' + n.id">
                    <div class="mld-node">
                        <button type="button" class="mld-node__main" :disabled="n.children === 0" @click="load(n.id)"
                                :aria-label="n.children ? ('กางลูกทีมของ ' + n.name) : (n.name + ' ยังไม่มีลูกทีมนักธุรกิจ')">
                            <span class="mld-av mld-av--mg" x-text="ini(n.name)"></span>
                            <span class="mld-node__txt">
                                <b><span x-text="n.name"></span> <span class="tp-pill tp-pill-gold mld-badge-root" x-show="n.is_root">รากกลาง</span></b>
                                <small x-text="(n.code || '-') + ' · ' + statusTh(n.status) + (n.since ? ' · ตั้งแต่ ' + n.since : '')"></small>
                            </span>
                            <span class="mld-node__meta"><b x-text="n.children"></b>ลูกทีม<template x-if="n.paid_month > 0"><span class="mld-block" x-text="baht(n.paid_month)"></span></template></span>
                            <i class="fas fa-chevron-right mld-ink2" x-show="n.children > 0" aria-hidden="true"></i>
                        </button>
                        <a class="mld-node__go" :href="n.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + n.name"><i class="fas fa-id-card"></i></a>
                    </div>
                </template>
            </div>

            <p class="mld-empty" x-show="! loading && data && data.items.length === 0"
               x-text="data && data.owner ? 'คนนี้ยังไม่มีลูกทีมนักธุรกิจ' : 'ไม่พบนักธุรกิจบนสุดของผัง'"></p>

            <div class="mld-pager" x-show="data && data.last_page > 1">
                <button type="button" class="tp-btn tp-btn-sm" :disabled="loading || !data || data.page <= 1" @click="data && load(cur, data.page - 1)">ก่อนหน้า</button>
                <span x-text="data ? ('หน้า ' + data.page + ' / ' + data.last_page + ' · ' + data.total + ' คน') : ''"></span>
                <button type="button" class="tp-btn tp-btn-sm" :disabled="loading || !data || data.page >= data.last_page" @click="data && load(cur, data.page + 1)">ถัดไป</button>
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
