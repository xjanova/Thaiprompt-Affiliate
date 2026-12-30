{{--
 | ฟอร์มสินค้าร้านทางการ (ใช้ร่วม create/edit) — ธีม V4
 | ตัวแปร: $product (Product|null), $categories, $action, $method ('POST'|'PUT')
 | ฟิลด์ตรงกับ OfficialShopAdminController@store/update · checkbox ส่ง hidden 0 เพราะ controller ใช้ $request->boolean(x, ค่าเริ่มต้น true)
 --}}
@php
    $p = $product ?? null;
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $hint = 'font-size:11.5px; color:var(--ink2); margin-top:5px; line-height:1.5;';
    $check = 'display:flex; align-items:flex-start; gap:10px; font-size:13px; cursor:pointer; padding:11px 13px; border-radius:13px;';
    $bad = 'var(--tr-danger)';
    $flags = [
        ['is_active', 'เปิดขาย', 'แสดงในหน้า Official Shop', (bool) old('is_active', $p?->is_active ?? true)],
        ['is_featured', 'สินค้าแนะนำ', 'ขึ้นโซนแนะนำของร้านทางการ', (bool) old('is_featured', $p?->is_featured ?? false)],
        ['track_inventory', 'นับสต็อก', 'ปิดถ้าเป็นสินค้าที่ไม่จำกัดจำนวน', (bool) old('track_inventory', $p?->track_inventory ?? true)],
    ];
@endphp

@if($errors->any())
    <div class="tr-card ![padding:14px_18px]" style="border-left:4px solid {{ $bad }};">
        <div class="font-bold mb-[6px]" style="color:{{ $bad }};"><i class="fas fa-circle-exclamation"></i> บันทึกไม่สำเร็จ</div>
        <ul class="m-0 pl-[18px] text-[13px]">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $action }}" enctype="multipart/form-data"
      x-data="{ busy: false, price: @js((string) old('price', $p?->price)), hasOptions: @js((bool) $p?->hasVariantOptions()), coins: @js((bool) old('allow_coin_purchase', $p?->allow_coin_purchase ?? false)), mainPreview: null, gallery: [], removed: [],
                pickMain(e) { const f = e.target.files[0]; if (f && f.size > 5 * 1024 * 1024) { this.$dispatch('notify', { type: 'error', message: 'ขนาดไฟล์ต้องไม่เกิน 5MB' }); e.target.value = ''; return; } this.mainPreview = f ? URL.createObjectURL(f) : null; },
                pickGallery(e) { this.gallery = Array.from(e.target.files).slice(0, 10).map(f => URL.createObjectURL(f)); },
                toggleRemove(id) { this.removed.includes(id) ? this.removed = this.removed.filter(x => x !== id) : this.removed.push(id); } }"
      @submit="busy = true" @variants-changed.window="hasOptions = $event.detail.enabled" data-once>
    @csrf
    @if(($method ?? 'POST') === 'PUT')
        @method('PUT')
    @endif

<section class="tr-card tr-card p-0">
    
        <x-royal.section title="ข้อมูลสินค้า" icon="fa-circle-info">
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[14px]">
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ชื่อสินค้า <span style="color:{{ $bad }};">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $p?->name) }}" required maxlength="255" class="tr-input">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หมวดหมู่ <span style="color:{{ $bad }};">*</span></label>
                    <select name="category_id" required class="tr-select">
                        <option value="">-- เลือกหมวดหมู่ --</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id', $p?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">SKU</label>
                    <input type="text" name="sku" value="{{ old('sku', $p?->sku) }}" maxlength="100" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">แบรนด์</label>
                    <input type="text" name="brand" value="{{ old('brand', $p?->brand) }}" maxlength="100" class="tr-input">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">น้ำหนัก (กรัม)</label>
                    <input type="number" name="weight" step="0.01" min="0" value="{{ old('weight', $p?->weight) }}" class="tr-input tr-num">
                </div>
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำอธิบายย่อ</label>
                    <textarea name="short_description" rows="2" maxlength="500" class="tr-textarea">{{ old('short_description', $p?->short_description) }}</textarea>
                </div>
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รายละเอียดสินค้า</label>
                    <textarea name="description" rows="6" class="tr-textarea">{{ old('description', $p?->description) }}</textarea>
                </div>
            </div>
</x-royal.section>

        <x-royal.section title="ราคาและสต็อก" icon="fa-tag">
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr))] gap-[14px]">
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาขาย (฿) <span style="color:{{ $bad }};">*</span></label>
                    <input type="number" name="price" step="0.01" min="0" required value="{{ old('price', $p?->price) }}" x-model="price" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาก่อนลด (฿)</label>
                    <input type="number" name="compare_at_price" step="0.01" min="0" value="{{ old('compare_at_price', $p?->compare_at_price) }}" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ต้นทุน (฿)</label>
                    <input type="number" name="cost_price" step="0.01" min="0" value="{{ old('cost_price', $p?->cost_price) }}" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">จำนวนสต็อก</label>
                    <input type="number" name="stock_quantity" min="0" value="{{ old('stock_quantity', $p?->stock_quantity ?? 0) }}" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">แจ้งเตือนเมื่อเหลือ</label>
                    <input type="number" name="low_stock_threshold" min="0" value="{{ old('low_stock_threshold', $p?->low_stock_threshold ?? 5) }}" class="tr-input tr-num">
                </div>
            </div>
            <div class="text-xs text-tr-muted mt-[8px]" x-show="hasOptions" x-cloak>สินค้านี้มีหลายแบบ ราคาและสต็อกที่ใช้ขายจริงคือของแต่ละแบบ</div>

            {{-- ราคา TPIX คงที่ — มีเฉพาะฟอร์ม Official Shop (ห้ามเพิ่มในฟอร์มผู้ขายทั่วไป) --}}
            @php
                $pTpix = $p?->price_tpix !== null && $p?->price_tpix !== '' ? rtrim(rtrim((string) $p->price_tpix, '0'), '.') : null;
            @endphp
            <div class="mt-[14px]">
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]" for="price_tpix">ราคา TPIX คงที่ (ไม่บังคับ)</label>
                <input type="number" id="price_tpix" name="price_tpix" step="any" min="0" inputmode="decimal" value="{{ old('price_tpix', $pTpix) }}" placeholder="ว่าง = ตามราคาตลาด" class="tr-input tr-num">
                <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ว่าง = คิดจากราคาบาทตามราคาตลาดจริง · ใช้ได้เฉพาะสินค้า Official Shop</div>
                @if($p?->price)
                    <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5] flex flex-wrap items-center gap-[6px]">
                        <span>ราคาบาทที่บันทึกไว้ แปลงตามตลาดตอนนี้:</span>
                        <x-tpix-price :thb="$p->price" />
                    </div>
                @endif
            </div>
</x-royal.section>

        @if(isset($optionEditor))
            @include('admin.official-shop.products.partials.options')
        @elseif($p?->hasVariantOptions())
            <x-royal.section title="ตัวเลือกสินค้า" icon="fa-palette">
                <div class="text-[13px] text-tr-muted">สีและขนาดของสินค้านี้มาจาก Lazada ระบบอัปเดตราคาและสต็อกให้เอง <a class="tr-link" href="{{ route('admin.official-shop.products.show', $p) }}">ดูและแก้ราคาทีละแบบ</a></div>
            </x-royal.section>
        @endif

        <x-royal.section title="รูปภาพ" icon="fa-images">
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-[16px]">
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปหลัก (ไม่เกิน 5MB)</label>
                    <div class="flex gap-[12px] items-center">
                        <div class="rounded-lg border border-tr-border bg-tr-sunken w-[88px] h-[88px] rounded-[14px] overflow-hidden flex-none grid place-items-center text-tr-muted">
                            <template x-if="mainPreview"><img class="w-full h-full object-cover" :src="mainPreview" alt=""></template>
                            <template x-if="!mainPreview">
                                @if($p?->primary_image_url)
                                    <img class="w-full h-full object-cover" src="{{ $p->primary_image_url }}" alt="">
                                @else
                                    <i class="fas fa-image"></i>
                                @endif
                            </template>
                        </div>
                        <input type="file" name="main_image" accept="image/*" class="tr-input ![padding:9px_12px]" @change="pickMain($event)">
                    </div>
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปเพิ่มเติม (สูงสุด 10 รูป)</label>
                    <input type="file" name="images[]" accept="image/*" multiple class="tr-input ![padding:9px_12px]" @change="pickGallery($event)">
                    <div class="flex gap-[6px] flex-wrap mt-[8px]">
                        <template x-for="(src, i) in gallery" :key="i"><img class="w-[52px] h-[52px] object-cover rounded-[10px] [box-shadow:var(--raise)]" :src="src" alt=""></template>
                    </div>
                </div>
            </div>
            @if($p && $p->images->isNotEmpty())
                <div class="mt-[14px]">
                    <div class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปเพิ่มเติมปัจจุบัน — แตะเพื่อเลือกลบ</div>
                    <div class="flex gap-[8px] flex-wrap">
                        @foreach($p->images as $image)
                            <button class="[position:relative] w-[72px] h-[72px] border-0 p-0 rounded-[12px] overflow-hidden cursor-pointer" type="button" @click="toggleRemove({{ $image->id }})"

                                    :style="{ opacity: removed.includes({{ $image->id }}) ? '.35' : '1', boxShadow: removed.includes({{ $image->id }}) ? '0 0 0 2px var(--tr-danger)' : 'var(--raise)' }">
                                <img class="w-full h-full object-cover" src="{{ $image->url }}" alt="" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                    <template x-for="id in removed" :key="id"><input type="hidden" name="delete_images[]" :value="id"></template>
                    <div class="text-[12px] mt-[6px]" x-show="removed.length > 0" x-cloak style="color:{{ $bad }};"><span x-text="removed.length"></span> รูปจะถูกลบเมื่อกดบันทึก</div>
                </div>
            @endif
</x-royal.section>

    
        <x-royal.section title="การแสดงผล" icon="fa-toggle-on">
            <div class="flex flex-col gap-[8px]">
                @foreach($flags as [$name, $label, $desc, $value])
                    <input type="hidden" name="{{ $name }}" value="0">
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-start gap-[10px] text-[13px] cursor-pointer [padding:11px_13px] rounded-[13px]">
                        <input class="[accent-color:var(--accent1)] w-[18px] h-[18px] mt-[2px] flex-none" type="checkbox" name="{{ $name }}" value="1" @checked($value)>
                        <span><span class="font-bold">{{ $label }}</span><br><span class="text-xs text-tr-muted">{{ $desc }}</span></span>
                    </label>
                @endforeach
            </div>
</x-royal.section>

        <x-royal.section title="ค่าแนะนำและเงินคืน" icon="fa-people-arrows">
            <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_12px] text-[12px] text-tr-muted mb-[12px]">สินค้าร้านทางการไม่มีค่า GP — รายได้สุทธิเข้ากระเป๋าร้านทางการ</div>
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">PV ต่อชิ้น</label>
            <input type="number" name="pv_value" step="0.01" min="0" value="{{ old('pv_value', $p?->pv_value ?? 0) }}" class="tr-input tr-num">
            <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ใช้คิดค่าแนะนำเมื่อเปิดระบบค่าแนะนำ</div>
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">เงินคืนลูกค้า (%)</label>
            <input type="number" name="cashback_percentage" step="0.01" min="0" max="100" value="{{ old('cashback_percentage', $p?->cashback_percentage ?? 0) }}" class="tr-input tr-num">
</x-royal.section>

        <x-royal.section title="ซื้อด้วยเหรียญ" icon="fa-coins">
            <input type="hidden" name="allow_coin_purchase" value="0">
            <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-start gap-[10px] text-[13px] cursor-pointer [padding:11px_13px] rounded-[13px]">
                <input class="[accent-color:var(--accent1)] w-[18px] h-[18px] mt-[2px] flex-none" type="checkbox" name="allow_coin_purchase" value="1" x-model="coins">
                <span><span class="font-bold">อนุญาตให้ซื้อด้วยเหรียญ</span><br><span class="text-xs text-tr-muted">ลูกค้าจ่ายเป็นเหรียญแทนเงินได้</span></span>
            </label>
            <div class="mt-[12px]" x-show="coins" x-cloak>
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาเป็นเหรียญ</label>
                <input type="number" name="price_coins" step="1" min="0" value="{{ old('price_coins', $p?->price_coins) }}" class="tr-input tr-num" :disabled="!coins">
            </div>
</x-royal.section>
</section>

<x-royal.savebar label="บันทึก" :cancel="route('admin.official-shop.products.index')" />
</form>
