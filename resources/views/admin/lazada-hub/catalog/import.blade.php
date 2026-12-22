@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'นำเข้าเข้าแคตตาล็อก Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — นำเข้าเข้าแคตตาล็อก (วางลิงก์ / scrape)
     ต่างจาก "นำเข้าจาก Lazada" เดิม: อันนี้เข้า marketplace_products (catalog ของ Hub)
     ════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col gap-[18px]" x-data="catalogImport()">

    {{-- ── Header ── --}}
    <x-royal.page-header title="นำเข้าเข้าแคตตาล็อก" icon="fa-file-import" sub="วางลิงก์หน้าสินค้า Lazada → ระบบดึงต้นทุน + คำนวณราคาขายให้">
        <a href="{{ route('admin.lazada-hub.catalog.index') }}" class="tr-btn"><i class="fas fa-layer-group" aria-hidden="true"></i> <span>ดูแคตตาล็อก</span></a>
    </x-royal.page-header>

    {{-- ── ฟอร์มวางลิงก์ ── --}}
    <div class="tr-card flex !flex-col !gap-[14px] p-5">
        <div>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">ลิงก์สินค้า Lazada (บรรทัดละ 1 ลิงก์ สูงสุด 30)</label>
            <textarea x-model="urls" rows="5" spellcheck="false" class="tr-textarea tr-num !min-h-[120px] ![resize:vertical] !text-[12.5px] ![line-height:1.6]"
                placeholder="https://www.lazada.co.th/products/...-i1234567890.html"></textarea>
        </div>
        <div class="flex flex-wrap items-center gap-[12px]">
            <button @click="preview()" :disabled="loading" type="button" class="tr-btn tr-btn-primary !h-[44px]">
                <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'"></i>
                <span x-text="loading ? 'กำลังดึง...' : 'ดึงข้อมูล'"></span>
            </button>
            <span class="text-tr-muted text-[.78rem]">markup เริ่มต้น <b class="tr-num text-tr-ink">{{ $defaults['markup'] }}%</b> · โหมดเริ่มต้น <b class="text-tr-ink">{{ $defaults['mode']==='affiliate' ? 'Affiliate' : 'ขายเอง' }}</b></span>
        </div>
        <p class="hidden [color:var(--tr-danger)] text-[.85rem] m-0" x-show="error" x-cloak x-text="error"></p>
    </div>

    {{-- ── ดึงไม่สำเร็จ ── --}}
    <div x-show="failed.length > 0" x-cloak class="tr-card hidden ![border-left:4px_solid_var(--tr-danger)] p-5">
        <div class="font-bold [color:var(--tr-danger)] mb-[8px] text-[.9rem]"><i class="fas fa-triangle-exclamation"></i> ดึงไม่สำเร็จ <span x-text="failed.length"></span> ลิงก์</div>
        <ul class="m-0 pl-[18px] text-tr-muted text-[.78rem] [line-height:1.6]">
            <template x-for="(f, i) in failed" :key="i"><li class="[word-break:break-all]"><span x-text="f.url"></span> — <span class="[color:var(--tr-danger)]" x-text="f.error"></span></li></template>
        </ul>
    </div>

    {{-- ── พรีวิว ── --}}
    <div class="hidden flex-col gap-[14px]" x-show="items.length > 0" x-cloak>
        <div class="tr-card flex !flex-wrap !items-center !justify-between !gap-[12px] p-5">
            <span class="text-[.86rem] text-tr-muted">พบ <b class="tr-num text-tr-ink" x-text="items.length"></b> · เลือก <b class="tr-num [color:var(--deep1)]" x-text="selected.length"></b></span>
            <div class="flex gap-[8px]">
                <button @click="toggleAll(true)" type="button" class="tr-btn tr-btn-sm">เลือกทั้งหมด</button>
                <button @click="toggleAll(false)" type="button" class="tr-btn tr-btn-sm">ไม่เลือก</button>
            </div>
        </div>

        <div class="grid [grid-template-columns:repeat(auto-fill,minmax(250px,1fr))] gap-[14px]">
            <template x-for="item in items" :key="item.item_id">
                <div class="tr-card !p-0 !overflow-hidden flex !flex-col"
                     :style="item.selected ? 'box-shadow: var(--card-shadow), 0 0 0 2px var(--accent1);' : ''">
                    <div class="[position:relative]">
                        <label class="[position:absolute] [top:10px] [left:10px] [z-index:5]" :style="item.already ? 'opacity:.45;' : 'cursor:pointer;'">
                            <input class="w-[22px] h-[22px] [accent-color:var(--accent1)]" type="checkbox" x-model="item.selected" :disabled="item.already">
                        </label>
                        <span x-show="item.already" class="tr-pill ![position:absolute] ![top:10px] ![right:10px] ![z-index:5] ![background:var(--ink2)] ![color:var(--surf)] !text-xs !font-bold">มีแล้ว</span>
                        <div class="rounded-lg border border-tr-border bg-tr-sunken [aspect-ratio:1/1] flex items-center justify-center overflow-hidden [background:var(--surf)]">
                            <img class="w-full h-full [object-fit:contain]" :src="item.main_image" :alt="item.name" loading="lazy" onerror="this.style.opacity=0">
                        </div>
                    </div>
                    <div class="p-[13px] flex flex-col flex-1 gap-[7px]">
                        <div class="text-tr-muted text-xs" x-show="item.brand" x-text="item.brand"></div>
                        <div class="text-[.84rem] font-semibold text-tr-ink [line-height:1.4] [display:-webkit-box] [-webkit-line-clamp:2] [-webkit-box-orient:vertical] overflow-hidden" x-text="item.name"></div>
                        <div class="flex [align-items:baseline] justify-between gap-[6px] mt-[2px]">
                            <span class="text-tr-muted text-xs">ต้นทุน <span class="tr-num" x-text="'฿'+fmt(item.cost_price)"></span></span>
                            <span class="tr-num text-[1.05rem] font-extrabold [color:var(--deep1)]" x-text="'฿'+fmt(item.selling_price)"></span>
                        </div>
                        <div class="[margin-top:auto] pt-[4px]">
                            <label class="text-tr-muted block text-xs font-semibold mb-[4px]">โหมด</label>
                            <select x-model="item.mode" class="tr-select !text-[.78rem] ![padding:7px_10px]">
                                <option value="affiliate">Affiliate (ได้ค่าคอม)</option>
                                <option value="resell">ขายเอง (บวกกำไร)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div class="[position:sticky] [bottom:16px] flex justify-center">
            <button @click="importSelected()" :disabled="importing || selected.length===0" type="button" class="tr-btn ![background:var(--tr-success)] ![color:var(--tr-surface)] !h-[50px] ![padding:0_30px] !text-[.95rem] !font-bold !rounded-[25px] ![box-shadow:var(--raise)]"
>
                <i class="fas" :class="importing ? 'fa-spinner fa-spin' : 'fa-download'"></i>
                <span x-text="importing ? 'กำลังนำเข้า...' : ('นำเข้าที่เลือก ('+selected.length+')')"></span>
            </button>
        </div>
    </div>

    {{-- ── ผลลัพธ์ ── --}}
    <div x-show="results" x-cloak class="tr-card hidden !flex-col !gap-[10px] p-5">
        <h2 class="text-[1.05rem] font-extrabold text-tr-ink m-0"><i class="fas fa-clipboard-check [color:var(--tr-success)]"></i> ผลการนำเข้า</h2>
        <p class="font-semibold text-tr-ink text-[.9rem] m-0" x-text="results?.summary"></p>
        <a href="{{ route('admin.lazada-hub.catalog.index') }}" class="tr-btn tr-btn-primary tr-btn-sm ![align-self:flex-start]"><i class="fas fa-layer-group"></i> <span>ไปที่แคตตาล็อก</span></a>
    </div>
</div>
@endsection

@push('scripts')
<script>
function catalogImport() {
    return {
        urls: '',
        loading: false,
        importing: false,
        items: [],
        failed: [],
        results: null,
        error: '',
        defaultMode: @js($defaults['mode']),
        csrf: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),

        get selected() { return this.items.filter(i => i.selected && !i.already); },
        fmt(n) { return Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
        toggleAll(v) { this.items.forEach(i => { if (!i.already) i.selected = v; }); },

        async preview() {
            if (!this.urls.trim()) { this.error = 'กรุณาวางลิงก์อย่างน้อย 1 รายการ'; return; }
            this.loading = true; this.error = ''; this.results = null;
            try {
                const res = await fetch('{{ route('admin.lazada-hub.catalog.import-preview') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ urls: this.urls })
                });
                const data = await res.json();
                if (!data.success) { this.error = data.message || 'ดึงไม่สำเร็จ'; this.items = []; this.failed = []; return; }
                this.items = (data.items || []).map(i => ({ ...i, selected: !i.already, mode: this.defaultMode }));
                this.failed = data.failed || [];
                if (this.items.length === 0 && this.failed.length === 0) this.error = 'ไม่พบสินค้าจากลิงก์ที่วาง';
            } catch (e) { this.error = 'ผิดพลาด: ' + e.message; }
            this.loading = false;
        },

        async importSelected() {
            const picks = this.selected.map(i => ({ url: i.source_url, mode: i.mode }));
            if (picks.length === 0) return;
            this.importing = true; this.error = ''; this.results = null;
            try {
                const res = await fetch('{{ route('admin.lazada-hub.catalog.import-store') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ items: picks })
                });
                const data = await res.json();
                this.results = data;
                const names = new Set((data.imported || []).map(x => x.name));
                this.items.forEach(i => { if (names.has(i.name)) { i.already = true; i.selected = false; } });
                if (data.summary) window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: data.summary } }));
                window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
            } catch (e) { this.error = 'ผิดพลาด: ' + e.message; }
            this.importing = false;
        }
    };
}
</script>
@endpush
