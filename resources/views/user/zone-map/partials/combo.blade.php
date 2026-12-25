{{--
  ช่องเลือกสถานที่เหนือแผนที่: พิมพ์ค้นหาหรือกดเลือกจากรายการ (ใช้คีย์บอร์ดได้)
  props: kind = province | amphoe · label · placeholder · input = คลาสของช่องกรอก
  ข้อมูลและการทำงานอยู่ใน resources/js/zone-map.js (combo / openCombo / chooseCombo)
--}}
<div class="relative min-w-0" @click.outside="combo.{{ $kind }}.open && closeCombo('{{ $kind }}')">
    <label for="zm-{{ $kind }}" class="mb-1 block text-xs font-semibold text-indigo-100/85">{{ $label }}</label>
    <div class="relative">
        {{-- ตัวอักษร 16px บนมือถือ กันหน้าจอซูมเองตอนแตะช่อง --}}
        <input type="text" id="zm-{{ $kind }}" x-ref="combo{{ ucfirst($kind) }}" role="combobox" autocomplete="off" enterkeyhint="go"
               aria-autocomplete="list" aria-controls="zm-{{ $kind }}-list" :aria-expanded="combo.{{ $kind }}.open"
               :aria-activedescendant="combo.{{ $kind }}.open ? 'zm-{{ $kind }}-' + combo.{{ $kind }}.at : null"
               x-model="combo.{{ $kind }}.q" @focus="openCombo('{{ $kind }}', $el)" @click="openCombo('{{ $kind }}', $el)" @input="typeCombo('{{ $kind }}')"
               @keydown.down.prevent="moveCombo('{{ $kind }}', 1)" @keydown.up.prevent="moveCombo('{{ $kind }}', -1)"
               @keydown.enter.prevent="enterCombo('{{ $kind }}')" @keydown.escape="closeCombo('{{ $kind }}')" @keydown.tab="closeCombo('{{ $kind }}')"
               :disabled="!ready" placeholder="{{ $placeholder }}" class="{{ $input }} min-h-[48px] pl-3 pr-11 !text-base disabled:opacity-60 sm:!text-sm">
        <button type="button" x-show="{{ $kind === 'province' ? 'province' : 'selected' }}" x-cloak @click="clearCombo('{{ $kind }}')" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-indigo-100/70 hover:text-white" aria-label="ล้าง{{ $label }}">✕</button>
        <span x-show="!{{ $kind === 'province' ? 'province' : 'selected' }}" class="pointer-events-none absolute inset-y-0 right-0 flex w-11 items-center justify-center text-indigo-100/60" aria-hidden="true">▾</span>
    </div>
    <div x-show="combo.{{ $kind }}.open" x-cloak class="absolute top-full z-40 mt-1 w-max min-w-full max-w-[min(20rem,calc(100vw-3.5rem))] {{ $kind === 'province' ? 'left-0' : 'right-0' }} overflow-hidden rounded-xl bg-[#1b0f45] shadow-[0_18px_40px_-10px_rgba(0,0,0,.8)] ring-1 ring-fuchsia-300/50">
        <div id="zm-{{ $kind }}-list" role="listbox" aria-label="{{ $label }}" class="relative max-h-[min(18rem,45vh)] overflow-y-auto overscroll-contain py-1">
            <template x-for="(o, i) in {{ $kind }}Options" :key="o.code">
                <button type="button" role="option" tabindex="-1" :id="'zm-{{ $kind }}-' + i" :aria-selected="i === combo.{{ $kind }}.at"
                        @mousedown.prevent @click="chooseCombo('{{ $kind }}', o.code)"
                        class="flex min-h-[44px] w-full items-center gap-2 px-3 py-1.5 text-left text-sm hover:bg-white/10" :class="i === combo.{{ $kind }}.at ? 'bg-white/10' : ''">
                    <span class="min-w-0 flex-1 truncate"><span class="font-semibold" x-text="o.label"></span> <span class="text-xs text-indigo-100/65" x-text="o.sub"></span></span>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                          :class="o.tone === 'free' ? 'bg-emerald-500/20 text-emerald-200' : (o.tone === 'mine' ? 'bg-amber-400/25 text-amber-200' : 'bg-white/10 text-indigo-100/75')" x-text="o.status"></span>
                </button>
            </template>
        </div>
        <p x-show="!{{ $kind }}Options.length" class="px-3 py-3 text-sm text-indigo-100/75"
           x-text="{{ $kind === 'province' ? "'ไม่พบจังหวัดนี้ ลองพิมพ์ใหม่'" : "(province || combo.amphoe.typed) ? 'ไม่พบชื่อนี้ ลองพิมพ์ใหม่' : 'พิมพ์ชื่ออำเภอได้เลย หรือเลือกจังหวัดก่อนเพื่อดูทุกอำเภอ'" }}"></p>
    </div>
</div>
