{{--
 | โต๊ะทำงาน: รายการทางซ้าย + แผงรายละเอียดทางขวา (ใช้กับทุกหน้าที่ต้อง "ตรวจแล้วตัดสิน")
 |
 | <x-royal.desk :ids="$items->pluck('id')" title="รายละเอียดคำขอ" icon="fa-coins">
 |     <table class="tr-table">
 |         <tr data-row="{{ $id }}"> … <button type="button" class="tr-rowlink" data-open="{{ $id }}">WD-0001</button> … </tr>
 |     </table>
 |     <x-slot:panel>
 |         @foreach($items as $i)
 |             <div data-detail="{{ $i->id }}" hidden> <div class="tr-desk-b">เนื้อหา</div> <div class="tr-desk-f">ปุ่มอนุมัติ/ปฏิเสธ</div> </div>
 |         @endforeach
 |     </x-slot:panel>
 | </x-royal.desk>
 |
 | - คลิกที่แถว (ยกเว้น ปุ่ม/ลิงก์/ช่องกรอก) หรือ [data-open] = เปิดรายละเอียด · ลูกศรขึ้น/ลงเลื่อนรายการเมื่อโฟกัสอยู่ที่แถว
 | - จอ ≥ 1280px แผงอยู่ข้างตาราง เปิดรายการแรกให้เอง · จอเล็กกว่านั้นแผงเลื่อนเข้ามาทับ ปิดด้วย Esc/ฉากหลัง
 | - เปิดตรงรายการได้ด้วย ?open=ID หรือส่ง :open="ID" (เช่น หลังกรอกฟอร์มผิดแล้วเด้งกลับมา)
 --}}
@props(['ids' => [], 'title' => 'รายละเอียด', 'icon' => 'fa-list-check', 'panel' => null, 'open' => null])
<div {{ $attributes->merge(['class' => 'tr-desk']) }}
     x-data="{
        ids: @js(collect($ids)->map(fn ($i) => (string) $i)->values()), open: null, wide: window.matchMedia('(min-width: 1280px)'), back: null,
        init() {
            this.fit();
            const want = @js((string) ($open ?? (is_scalar(request('open')) ? request('open') : '')));
            this.show(want && this.ids.includes(want) ? want : (this.wide.matches ? this.ids[0] : null));
        },
        fit() { this.$refs.panel.style.setProperty('--desk-h', (window.innerHeight - Math.max(this.$root.getBoundingClientRect().top, 84) - 20) + 'px'); },
        show(id, focus) {
            this.open = id ?? null;
            this.$root.querySelectorAll('[data-detail]').forEach(d => d.hidden = d.dataset.detail !== this.open);
            this.$root.querySelectorAll('[data-row]').forEach(r => r.classList.toggle('is-picked', r.dataset.row === this.open));
            if (this.$refs.scroll) this.$refs.scroll.scrollTop = 0;
            if (focus) { const b = this.$root.querySelector(`[data-open='${CSS.escape(this.open)}']`); b?.focus({ preventScroll: true }); b?.scrollIntoView({ block: 'nearest' }); }
        },
        pick(id) { this.back = document.activeElement; this.show(id); if (!this.wide.matches) this.$nextTick(() => this.$refs.close.focus()); },
        move(n, focus) { const i = this.ids.indexOf(this.open) + n; if (this.ids[i]) this.show(this.ids[i], focus); },
        close() { this.show(null); this.back?.focus?.(); },
     }"
     @click="const o = $event.target.closest('[data-open]'), r = $event.target.closest('[data-row]');
             if (o) pick(o.dataset.open); else if (r && !$event.target.closest('a, button, input, select, textarea, label, form')) pick(r.dataset.row);"
     @scroll.window.passive="fit()" @resize.window="fit()"
     @keydown.escape.window="if (open && !wide.matches && !document.querySelector('dialog[open]')) close()">
    <div class="tr-desk-list"
         @keydown.arrow-down="if ($event.target.closest('[data-open]')) { $event.preventDefault(); move(1, true); }"
         @keydown.arrow-up="if ($event.target.closest('[data-open]')) { $event.preventDefault(); move(-1, true); }">{{ $slot }}</div>
    <div class="tr-desk-back" x-show="open" x-cloak @click="close()"></div>
    <aside x-ref="panel" class="tr-desk-panel tr-card" :class="{ 'is-open': open }" aria-label="{{ $title }}">
        <div class="tr-desk-h">
            <i class="fas {{ $icon }}" aria-hidden="true"></i><h2>{{ $title }}</h2>
            <button type="button" class="tr-btn tr-btn-sm" @click="move(-1)" :disabled="!open || ids.indexOf(open) <= 0" aria-label="รายการก่อนหน้า" title="รายการก่อนหน้า"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
            <button type="button" class="tr-btn tr-btn-sm" @click="move(1)" :disabled="!open || ids.indexOf(open) >= ids.length - 1" aria-label="รายการถัดไป" title="รายการถัดไป"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
            <button type="button" class="tr-btn tr-btn-sm tr-desk-x" x-ref="close" @click="close()" aria-label="ปิดรายละเอียด" title="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="tr-desk-s" x-ref="scroll">
            <div class="tr-empty" x-show="!open" x-cloak><i class="fas fa-hand-pointer" aria-hidden="true"></i><strong>เลือกรายการทางซ้ายเพื่อดูรายละเอียด</strong></div>
            {{ $panel }}
        </div>
    </aside>
</div>
