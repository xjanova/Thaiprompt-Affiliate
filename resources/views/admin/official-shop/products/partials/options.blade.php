{{--
 | สี/ขนาดของสินค้า Official Shop — แต่ละแบบมีราคา สต็อก SKU ของตัวเอง (ProductVariantService)
 | ตัวแปร: $optionEditor จาก ProductVariantService::editorState()
 --}}
<x-royal.section title="ตัวเลือกสินค้า" icon="fa-palette" hint="สินค้าที่มีหลายสีหรือหลายขนาด ลูกค้าเลือกก่อนกดซื้อ">
    <div class="space-y-3" x-data="productVariantsV4(@js(old('variants_json') ? json_decode(old('variants_json'), true) : $optionEditor))">
        <input type="hidden" name="variants_json" :value="json">
        <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-start gap-[10px] text-[13px] cursor-pointer [padding:11px_13px]">
            <input class="[accent-color:var(--accent1)] w-[18px] h-[18px] mt-[2px] flex-none" type="checkbox" x-model="enabled" @change="toggle()">
            <span><span class="font-bold">มีหลายสีหรือหลายขนาด</span><br><span class="text-xs text-tr-muted">แต่ละแบบตั้งราคาและสต็อกแยกได้ รวมกันไม่เกิน 100 แบบ</span></span>
        </label>
        @error('variants')<div class="text-[13px] text-tr-danger">{{ $message }}</div>@enderror

        <div class="space-y-3" x-show="enabled" x-cloak>
            <template x-for="(group, gi) in options" :key="gi">
                <div class="rounded-lg border border-tr-border bg-tr-sunken p-3 space-y-2">
                    <div class="flex gap-2">
                        <input type="text" class="tr-input" maxlength="30" x-model="group.name" @input="emit()" :placeholder="gi === 0 ? 'ชื่อกลุ่ม เช่น สี' : 'ชื่อกลุ่ม เช่น ขนาด'" aria-label="ชื่อกลุ่มตัวเลือก">
                        <button type="button" class="tr-btn tr-btn-sm flex-none" @click="removeGroup(gi)">ลบกลุ่ม</button>
                    </div>
                    <div class="flex flex-wrap gap-[6px]">
                        <template x-for="(value, vi) in group.values" :key="vi">
                            <span class="tr-pill"><span x-text="value"></span><button type="button" class="border-0 bg-transparent cursor-pointer pl-[4px]" @click="removeValue(gi, vi)" :aria-label="'ลบ ' + value">✕</button></span>
                        </template>
                    </div>
                    <div class="flex flex-wrap gap-[6px]" x-show="suggest(gi).length > 0">
                        <template x-for="word in suggest(gi)" :key="word">
                            <button type="button" class="tr-btn tr-btn-sm" @click="pick(gi, word)" x-text="'+ ' + word"></button>
                        </template>
                    </div>
                    <div class="flex gap-2">
                        <input type="text" class="tr-input" maxlength="80" x-model="drafts[gi]" @keydown.enter.prevent="addValue(gi)" placeholder="พิมพ์ตัวเลือก แล้วกดเพิ่ม เช่น แดง" aria-label="ตัวเลือกใหม่">
                        <button type="button" class="tr-btn flex-none" @click="addValue(gi)">เพิ่ม</button>
                    </div>
                </div>
            </template>

            <div class="flex flex-wrap gap-[6px]" x-show="options.length < 2">
                <template x-for="name in ['สี', 'ขนาด'].filter((n) => ! hasGroup(n))" :key="name">
                    <button type="button" class="tr-btn tr-btn-sm" @click="addGroup(name)" x-text="'+ ' + name"></button>
                </template>
                <button type="button" class="tr-btn tr-btn-sm" @click="addGroup()">+ เพิ่มกลุ่มตัวเลือก</button>
            </div>

            <div x-show="rows.length > 0">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <span class="font-bold text-[13px]">ราคาและสต็อกของแต่ละแบบ (<span x-text="rows.length"></span> แบบ)</span>
                    <button type="button" class="tr-btn tr-btn-sm" @click="fillPrice()">ใช้ราคาขายกับทุกแบบ</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-[13px]">
                        <thead>
                            <tr class="text-left text-tr-muted">
                                <th class="p-2">แบบ</th>
                                <th class="p-2 w-[120px]">ราคา (฿)</th>
                                <th class="p-2 w-[100px]">สต็อก</th>
                                <th class="p-2 w-[150px]">SKU</th>
                                <th class="p-2 w-[60px]">ขาย</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="row in rows" :key="row.key">
                                <tr :class="row.active ? '' : 'opacity-60'">
                                    <td class="p-2 font-bold" x-text="row.values.join(' / ')"></td>
                                    <td class="p-2"><input type="number" step="0.01" inputmode="decimal" class="tr-input tr-num" x-model="row.price" @input="emit()" :aria-label="'ราคา ' + row.values.join(' / ')"></td>
                                    <td class="p-2"><input type="number" step="1" inputmode="numeric" class="tr-input tr-num" x-model="row.stock" @input="emit()" :aria-label="'สต็อก ' + row.values.join(' / ')"></td>
                                    <td class="p-2"><input type="text" maxlength="100" class="tr-input tr-num" x-model="row.sku" @input="emit()" placeholder="อัตโนมัติ" :aria-label="'SKU ' + row.values.join(' / ')"></td>
                                    <td class="p-2"><input type="checkbox" class="w-[18px] h-[18px] [accent-color:var(--accent1)]" x-model="row.active" @change="emit()" :aria-label="'เปิดขาย ' + row.values.join(' / ')"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="text-[13px] text-tr-danger" x-show="tooMany" x-cloak>ตัวเลือกรวมกันได้ไม่เกิน 100 แบบ</div>
        </div>
    </div>
</x-royal.section>

@push('scripts')
    @include('partials.product-variants-script')
@endpush
