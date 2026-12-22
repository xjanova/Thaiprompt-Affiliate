@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'แคตตาล็อก Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — แคตตาล็อกสินค้า
     โชว์ ต้นทุน(Lazada) · markup% · ราคาเรา · กำไร · โหมด + แก้ราคา/โหมด inline + sync ราคา
     ════════════════════════════════════════════════════════════ --}}
@php
    $rowsForJs = $products->getCollection()->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'brand' => $p->brand,
        'image' => $p->main_image_url,
        'cost_price' => (float) $p->effective_cost,
        'selling_price' => (float) $p->effective_selling_price,
        'markup_percent' => (float) ($p->markup_percent ?? 0),
        'price_is_manual' => (bool) $p->price_is_manual,
        'fulfillment_mode' => $p->fulfillment_mode,
        'profit' => (float) $p->profit,
        'profit_percent' => (float) $p->profit_percent,
        'is_active' => (bool) $p->is_active,
        'commission_rate' => (float) ($p->commission_rate ?? 0),
        'source' => $p->source,
        'source_url' => $p->source_url,
    ])->values();
@endphp
<div class="flex flex-col gap-[18px]" x-data="lazadaCatalog(@js($rowsForJs))">

    {{-- ── Header ── --}}
    <x-royal.page-header title="แคตตาล็อกสินค้า" icon="fa-boxes-stacked" sub="ต้นทุน · markup · ราคาเรา · กำไร — แก้ราคา/โหมดได้รายตัว">
        <a href="{{ route('admin.lazada-hub.catalog.import') }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-cloud-download-alt" aria-hidden="true"></i> <span>นำเข้าสินค้า</span>
        </a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-boxes-stacked'],
        ['label' => 'affiliate', 'value' => number_format($stats['affiliate']), 'icon' => 'fa-link', 'tone' => 'info'],
        ['label' => 'ขายเอง', 'value' => number_format($stats['resell']), 'icon' => 'fa-tags', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.lazada-hub.catalog.index')" search="q" placeholder="ค้นหาชื่อ/แบรนด์">
            <select name="mode" class="tr-select" aria-label="โหมด" onchange="this.form.submit()">
                <option value="">ทุกโหมด</option>
                <option value="affiliate" @selected(($filters['mode'] ?? '')==='affiliate')>Affiliate</option>
                <option value="resell" @selected(($filters['mode'] ?? '')==='resell')>ขายเอง</option>
            </select>
        </x-royal.toolbar>
    </section>

    {{-- ── ตาราง ── --}}
    @if($products->total() === 0)
        <div class="tr-card !text-center ![padding:40px_20px] !text-tr-muted">
            <i class="fas fa-box-open text-[2rem] [opacity:.4]"></i>
            <p class="[margin:12px_0_0]">ยังไม่มีสินค้าในแคตตาล็อก — กด "นำเข้าสินค้า" เพื่อเริ่ม</p>
        </div>
    @else
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>สินค้า</th>
                            <th class="num">ต้นทุน</th>
                            <th class="text-center">markup</th>
                            <th class="num">ราคาเรา</th>
                            <th class="num">กำไร</th>
                            <th class="text-center">โหมด</th>
                            <th class="text-center">สถานะ</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in rows" :key="r.id">
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                {{-- สินค้า --}}
                                <td data-label="สินค้า">
                                    <div class="flex items-center gap-[10px]">
                                        <div class="rounded-lg border border-tr-border bg-tr-sunken w-[42px] h-[42px] rounded-[9px] overflow-hidden shrink-0 [background:var(--surf)]">
                                            <img class="w-full h-full [object-fit:contain]" :src="r.image || '/images/no-image.png'" :alt="r.name" loading="lazy" onerror="this.style.opacity=0">
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-tr-ink max-w-[280px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" x-text="r.name"></div>
                                            <a :href="r.source_url" target="_blank" rel="noopener" class="text-tr-muted text-xs no-underline" x-show="r.source_url"><i class="fas fa-external-link-alt"></i> Lazada</a>
                                        </div>
                                    </div>
                                </td>
                                {{-- ต้นทุน --}}
                                <td data-label="ต้นทุน" class="num text-tr-muted" x-text="'฿' + fmt(r.cost_price)"></td>
                                {{-- markup --}}
                                <td class="text-center text-tr-muted" data-label="markup">
                                    <span x-show="!r.price_is_manual" x-text="r.markup_percent + '%'"></span>
                                    <span x-show="r.price_is_manual" class="tr-pill ![background:var(--tr-warning)] ![color:var(--tr-surface)] !text-xs">ตั้งเอง</span>
                                </td>
                                {{-- ราคาเรา --}}
                                <td data-label="ราคาเรา" class="num font-bold [color:var(--deep1)]" x-text="'฿' + fmt(r.selling_price)"></td>
                                {{-- กำไร --}}
                                <td data-label="กำไร" class="num">
                                    <div :style="r.fulfillment_mode==='resell' ? 'color:var(--tr-success);font-weight:700;' : 'color:var(--ink2);'">
                                        <span x-show="r.fulfillment_mode==='resell'" x-text="'฿' + fmt(r.profit)"></span>
                                        <span x-show="r.fulfillment_mode==='affiliate'" x-text="'คอม ' + r.commission_rate + '%'"></span>
                                    </div>
                                    <div class="text-tr-muted text-xs" x-show="r.fulfillment_mode==='resell'" x-text="r.profit_percent + '%'"></div>
                                </td>
                                {{-- โหมด --}}
                                <td class="text-center" data-label="โหมด">
                                    <span class="tr-pill !text-xs !font-bold" :style="r.fulfillment_mode==='affiliate' ? 'background:var(--tr-info);color:var(--tr-surface);' : 'background:var(--tr-success-fill);color:var(--tr-surface);'" x-text="r.fulfillment_mode==='affiliate' ? 'Affiliate' : 'ขายเอง'"></span>
                                </td>
                                {{-- สถานะ --}}
                                <td class="text-center" data-label="สถานะ">
                                    <span class="tr-pill !text-xs" :style="r.is_active ? 'background:var(--tr-success-fill);color:var(--tr-surface);' : 'background:var(--ink2);color:var(--tr-surface);'" x-text="r.is_active ? 'เปิด' : 'ปิด'"></span>
                                </td>
                                {{-- จัดการ --}}
                                <td class="act whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                    <button class="tr-btn tr-btn-sm" @click="openEdit(r)" title="แก้ราคา/โหมด"><i class="fas fa-pen"></i></button>
                                    @component('admin.users._row-menu')
                                    <button class="tr-btn tr-btn-sm tr-btn-ghost" @click="syncPrice(r)" :disabled="busy===r.id"><i class="fas" :class="busy===r.id ? 'fa-spinner fa-spin' : 'fa-rotate'"></i> ดึงราคาล่าสุด</button>
                                    <button class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger" @click="remove(r)"><i class="fas fa-trash"></i> ลบ</button>
                                    @endcomponent
                                    </div>
                                    </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $products->links('components.royal.pagination') }}</div>
    @endif

    {{-- ── Modal แก้ไข ── --}}
    <div class="hidden [position:fixed] [inset:0] [z-index:9999] [background:rgba(0,0,0,.5)] items-center justify-center p-[16px]" x-show="editing" x-cloak @keydown.escape.window="editing=null"
>
        <div class="tr-card !max-w-[420px] !w-full flex !flex-col !gap-[14px] p-5" @click.outside="editing=null" x-show="editing" x-transition>
            <div class="font-extrabold text-tr-ink text-[1.05rem]" x-text="form.name"></div>

            <div>
                <label class="block font-semibold text-tr-ink text-[.82rem] mb-[6px]">โหมด</label>
                <div class="flex gap-[8px]">
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex-1 p-[9px] rounded-[10px] cursor-pointer text-center text-[.82rem] text-tr-ink" :style="form.fulfillment_mode==='affiliate' ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : ''">
                        <input class="hidden" type="radio" value="affiliate" x-model="form.fulfillment_mode"> <i class="fas fa-percent" aria-hidden="true"></i> Affiliate
                    </label>
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex-1 p-[9px] rounded-[10px] cursor-pointer text-center text-[.82rem] text-tr-ink" :style="form.fulfillment_mode==='resell' ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : ''">
                        <input class="hidden" type="radio" value="resell" x-model="form.fulfillment_mode"> <i class="fas fa-store" aria-hidden="true"></i> ขายเอง
                    </label>
                </div>
            </div>

            <div class="flex items-center gap-[8px] text-xs text-tr-muted">
                <span>ต้นทุน <b class="tr-num text-tr-ink" x-text="'฿'+fmt(form.cost_price)"></b></span>
            </div>

            <div>
                <label class="block font-semibold text-tr-ink text-[.82rem] mb-[6px]">markup (%)</label>
                <input type="number" step="0.01" min="0" max="1000" x-model.number="form.markup_percent" :disabled="form.price_is_manual" class="tr-input tr-num">
            </div>

            <label class="flex items-center gap-[8px] text-[.82rem] text-tr-ink cursor-pointer">
                <input class="w-[17px] h-[17px] [accent-color:var(--accent1)]" type="checkbox" x-model="form.price_is_manual">
                ตั้งราคาเอง (ไม่ให้ sync ทับ)
            </label>

            <div x-show="form.price_is_manual">
                <label class="block font-semibold text-tr-ink text-[.82rem] mb-[6px]">ราคาเรา (฿)</label>
                <input type="number" step="0.01" min="0" x-model.number="form.selling_price" class="tr-input tr-num">
            </div>

            <p class="text-tr-muted text-xs m-0" x-show="!form.price_is_manual">
                ราคาเรา ≈ <b class="tr-num" x-text="'฿'+fmt(preview())"></b> (ต้นทุน + markup, ปัดเศษตามตั้งค่า)
            </p>

            <label class="flex items-center gap-[8px] text-[.82rem] text-tr-ink cursor-pointer">
                <input class="w-[17px] h-[17px] [accent-color:var(--accent1)]" type="checkbox" x-model="form.is_active"> เปิดใช้งาน
            </label>

            <div class="flex justify-end gap-[10px]">
                <button class="tr-btn" @click="editing=null">ยกเลิก</button>
                <button class="tr-btn tr-btn-primary" @click="save()" :disabled="saving">
                    <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> <span>บันทึก</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function lazadaCatalog(initialRows) {
    return {
        rows: initialRows,
        editing: null,
        form: {},
        saving: false,
        busy: null,
        rounding: @js($defaults['rounding']),
        csrf: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
        base: '{{ url('admin/lazada-hub/catalog') }}',

        fmt(n) { return Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },

        round(p) {
            if (p <= 0) return 0;
            if (this.rounding === 'baht') return Math.ceil(p);
            if (this.rounding === 'ten') return Math.ceil(p / 10) * 10;
            if (this.rounding === 'nine') return Math.ceil(p / 10) * 10 - 1;
            return Math.round(p * 100) / 100;
        },
        preview() {
            return this.round(Number(this.form.cost_price || 0) * (1 + Number(this.form.markup_percent || 0) / 100));
        },

        openEdit(r) {
            this.form = { ...r };
            this.editing = true;
        },

        async save() {
            this.saving = true;
            try {
                const res = await fetch(`${this.base}/${this.form.id}`, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({
                        fulfillment_mode: this.form.fulfillment_mode,
                        markup_percent: this.form.markup_percent,
                        selling_price: this.form.selling_price,
                        price_is_manual: this.form.price_is_manual,
                        is_active: this.form.is_active,
                    })
                });
                const data = await res.json();
                if (data.success) {
                    this.applyRow(data.product);
                    this.editing = null;
                    this.notify(data.message || 'บันทึกแล้ว', 'success');
                } else {
                    this.notify(data.message || 'บันทึกไม่สำเร็จ', 'error');
                }
            } catch (e) { this.notify('ผิดพลาด: ' + e.message, 'error'); }
            this.saving = false;
        },

        async syncPrice(r) {
            this.busy = r.id;
            try {
                const res = await fetch(`${this.base}/${r.id}/sync-price`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                });
                const data = await res.json();
                if (data.success) { this.applyRow(data.product); this.notify(data.message, 'success'); }
                else this.notify(data.message || 'sync ไม่สำเร็จ', 'error');
            } catch (e) { this.notify('ผิดพลาด: ' + e.message, 'error'); }
            this.busy = null;
        },

        async remove(r) {
            if (! await trAsk('ลบ "' + r.name + '" ออกจากแคตตาล็อก?', { title: 'ลบสินค้าออกจากแคตตาล็อก', ok: 'ลบ', tone: 'danger' })) return;
            try {
                const res = await fetch(`${this.base}/${r.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                });
                const data = await res.json();
                if (data.success) { this.rows = this.rows.filter(x => x.id !== r.id); this.notify('ลบแล้ว', 'success'); }
            } catch (e) { this.notify('ผิดพลาด: ' + e.message, 'error'); }
        },

        applyRow(payload) {
            const i = this.rows.findIndex(x => x.id === payload.id);
            if (i !== -1) this.rows[i] = { ...this.rows[i], ...payload };
        },

        notify(message, type) {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
        }
    };
}
</script>
@endpush
