@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'แก้ไขสินค้า - ' . $product->name)

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
    ];
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $hint = 'font-size:11.5px; color:var(--ink2); margin-top:5px; line-height:1.5;';
    $check = 'display:flex; align-items:center; gap:9px; font-size:13px; cursor:pointer; padding:9px 12px; border-radius:12px;';

    // อัตรา GP ปัจจุบันที่ระบบใช้คิดเงิน (ก่อนแก้)
    $gpInfo = null;
    try {
        $gpInfo = app(\App\Services\Pricing\PricingEngine::class)->gpRateInfoForProduct($product);
    } catch (\Throwable $e) {
        $gpInfo = null;
    }
    $adminGp = old('admin_gp_rate', $product->admin_gp_rate !== null ? rtrim(rtrim(number_format((float) $product->admin_gp_rate, 2, '.', ''), '0'), '.') : '');
@endphp

@section('content')
<x-royal.page-header :title="($product->name)" icon="fa-pen" :sub="'ร้าน: '.($product->store?->store_name ?? '-').' · ผู้ขาย: '.($product->seller?->name ?? '-')">
        <a href="{{ route('admin.ecommerce.products.show', $product) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูสินค้า</a>
            <a href="{{ route('admin.ecommerce.products.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการ</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @if($product->hasVariantOptions())
        <div class="tr-card ![padding:14px_18px] text-[13px]"><i class="fas fa-palette [color:var(--accent1)]" aria-hidden="true"></i> สินค้านี้มีหลายแบบ ราคาและสต็อกที่ใช้ขายจริงคือของแต่ละแบบ <a class="tr-link" href="{{ route('admin.ecommerce.products.show', $product) }}">ดูและแก้ทีละแบบ</a></div>
    @endif

    <div class="flex flex-wrap gap-[16px] items-start">

        {{-- ===== ฟอร์มหลัก ===== --}}
        <form id="product-edit-form" method="POST" action="{{ route('admin.ecommerce.products.update', $product) }}" enctype="multipart/form-data"
              x-data="{ busy: false, shipping: @js(old('shipping_method', $product->shipping_method ?? 'store_default')),
                        mainPreview: null, gallery: [], deleted: [],
                        pickMain(e) { const f = e.target.files[0]; if (f && f.size > 5 * 1024 * 1024) { this.$dispatch('notify', { type: 'error', message: 'ขนาดไฟล์ต้องไม่เกิน 5MB' }); e.target.value = ''; return; } this.mainPreview = f ? URL.createObjectURL(f) : null; },
                        pickGallery(e) { this.gallery = Array.from(e.target.files).slice(0, 10).map(f => URL.createObjectURL(f)); },
                        toggleDelete(id) { this.deleted.includes(id) ? this.deleted = this.deleted.filter(x => x !== id) : this.deleted.push(id); } }"
              @submit="busy = true" data-once>
            @csrf
            @method('PUT')

<section class="tr-card tr-card p-0">
            {{-- ข้อมูลพื้นฐาน --}}
            <x-royal.section title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))] gap-[14px]">
                    <div class="[grid-column:1_/_-1]">
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ชื่อสินค้า <span class="[color:var(--tr-danger)]">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $product->name) }}" required maxlength="255" class="tr-input">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">SKU</label>
                        <input type="text" name="sku" value="{{ old('sku', $product->sku) }}" maxlength="100" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">แบรนด์</label>
                        <input type="text" name="brand" value="{{ old('brand', $product->brand) }}" maxlength="100" class="tr-input">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หมวดหมู่ <span class="[color:var(--tr-danger)]">*</span></label>
                        <select name="category_id" required class="tr-select">
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                            @if($product->category && ! $categories->contains('id', $product->category_id))
                                <option value="{{ $product->category_id }}" selected>{{ $product->category->name }} (ปิดใช้งาน)</option>
                            @endif
                        </select>
                    </div>
                    <div class="[grid-column:1_/_-1]">
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำอธิบายย่อ</label>
                        <textarea name="short_description" rows="2" maxlength="500" class="tr-textarea">{{ old('short_description', $product->short_description) }}</textarea>
                    </div>
                    <div class="[grid-column:1_/_-1]">
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รายละเอียดสินค้า</label>
                        <textarea name="description" rows="6" class="tr-textarea">{{ old('description', $product->description) }}</textarea>
                    </div>
                </div>
</x-royal.section>

            {{-- ราคาและสต็อก --}}
            <x-royal.section title="ราคาและสต็อก" icon="fa-tag">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาที่ลูกค้าเห็น (฿) <span class="[color:var(--tr-danger)]">*</span></label>
                        <input type="number" name="price" step="0.01" min="0" required value="{{ old('price', $product->price) }}" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาก่อนลด (฿)</label>
                        <input type="number" name="compare_at_price" step="0.01" min="0" value="{{ old('compare_at_price', $product->shown_compare_at_price ?? $product->compare_at_price) }}" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ต้นทุน (฿)</label>
                        <input type="number" name="cost_price" step="0.01" min="0" value="{{ old('cost_price', $product->cost_price) }}" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">จำนวนสต็อก <span class="[color:var(--tr-danger)]">*</span></label>
                        <input type="number" name="stock_quantity" min="0" step="1" required value="{{ old('stock_quantity', $product->stock_quantity) }}" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">แจ้งเตือนเมื่อเหลือ <span class="[color:var(--tr-danger)]">*</span></label>
                        <input type="number" name="low_stock_threshold" min="0" step="1" required value="{{ old('low_stock_threshold', $product->low_stock_threshold ?? 10) }}" class="tr-input tr-num" placeholder="10">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">น้ำหนัก (กรัม)</label>
                        <input type="number" name="weight" step="0.01" min="0" value="{{ old('weight', $product->weight) }}" class="tr-input tr-num">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ขนาด (กxยxส)</label>
                        <input type="text" name="dimensions" maxlength="100" value="{{ old('dimensions', $product->dimensions) }}" class="tr-input" placeholder="เช่น 10x20x5 ซม.">
                    </div>
                </div>
</x-royal.section>

            {{-- การจัดส่ง --}}
            <x-royal.section title="การจัดส่ง" icon="fa-truck">
                <select name="shipping_method" x-model="shipping" class="tr-select">
                    <option value="store_default">ใช้ค่าตั้งต้นของร้าน</option>
                    <option value="free">ส่งฟรี</option>
                    <option value="flat_rate">ค่าส่งคงที่</option>
                    <option value="weight_based">คิดตามน้ำหนัก</option>
                </select>
                <div x-show="shipping === 'flat_rate'" x-cloak class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px] mt-[12px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ค่าส่ง (฿)</label>
                        <input type="number" name="shipping_fee" step="0.01" min="0" value="{{ old('shipping_fee', $product->shipping_fee) }}" class="tr-input tr-num" :disabled="shipping !== 'flat_rate'">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ส่งฟรีเมื่อซื้อครบ (฿)</label>
                        <input type="number" name="free_shipping_min_amount" step="0.01" min="0" value="{{ old('free_shipping_min_amount', $product->free_shipping_min_amount) }}" class="tr-input tr-num" placeholder="0 = ไม่มี" :disabled="shipping !== 'flat_rate'">
                    </div>
                </div>
                <div x-show="shipping === 'weight_based'" x-cloak class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px] mt-[12px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">น้ำหนักพัสดุ (กก.)</label>
                        <input type="number" name="shipping_weight_kg" step="0.001" min="0" value="{{ old('shipping_weight_kg', $product->shipping_weight_kg) }}" class="tr-input tr-num" :disabled="shipping !== 'weight_based'">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ส่งฟรีเมื่อซื้อครบ (฿)</label>
                        <input type="number" name="free_shipping_min_amount_weight" step="0.01" min="0" value="{{ old('free_shipping_min_amount_weight', $product->free_shipping_min_amount) }}" class="tr-input tr-num" placeholder="0 = ไม่มี" :disabled="shipping !== 'weight_based'">
                    </div>
                </div>
</x-royal.section>

            {{-- รูปภาพ --}}
            <x-royal.section title="รูปภาพ" icon="fa-images">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(220px,1fr))] gap-[16px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปหลัก (ไม่เกิน 5MB)</label>
                        <div class="flex gap-[12px] items-center">
                            <div class="rounded-lg border border-tr-border bg-tr-sunken w-[88px] h-[88px] rounded-[14px] overflow-hidden flex-none grid place-items-center text-tr-muted">
                                <template x-if="mainPreview"><img class="w-full h-full object-cover" :src="mainPreview" alt=""></template>
                                <template x-if="!mainPreview">
                                    @if($product->primary_image_url)
                                        <img class="w-full h-full object-cover" src="{{ $product->primary_image_url }}" alt="">
                                    @else
                                        <i class="fas fa-image"></i>
                                    @endif
                                </template>
                            </div>
                            <input type="file" name="main_image" accept="image/*" class="tr-input ![padding:9px_12px]" @change="pickMain($event)">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">เพิ่มรูปเพิ่มเติม</label>
                        <input type="file" name="images[]" accept="image/*" multiple class="tr-input ![padding:9px_12px]" @change="pickGallery($event)">
                        <div class="flex gap-[6px] flex-wrap mt-[8px]">
                            <template x-for="(src, i) in gallery" :key="i"><img class="w-[52px] h-[52px] object-cover rounded-[10px] [box-shadow:0_0_0_2px_var(--tr-success)]" :src="src" alt=""></template>
                        </div>
                    </div>
                </div>
                @if($product->images->isNotEmpty())
                    <div class="mt-[14px]">
                        <div class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปเพิ่มเติมปัจจุบัน — แตะเพื่อเลือกลบ</div>
                        <div class="flex gap-[8px] flex-wrap">
                            @foreach($product->images as $image)
                                <button class="[position:relative] w-[72px] h-[72px] border-0 p-0 rounded-[12px] overflow-hidden cursor-pointer" type="button" @click="toggleDelete({{ $image->id }})"

                                        :style="{ opacity: deleted.includes({{ $image->id }}) ? '.35' : '1', boxShadow: deleted.includes({{ $image->id }}) ? '0 0 0 2px var(--tr-danger)' : 'var(--raise)' }">
                                    <img class="w-full h-full object-cover" src="{{ $image->url }}" alt="" loading="lazy">
                                    <span x-show="deleted.includes({{ $image->id }})" x-cloak class="grid [position:absolute] [inset:0] place-items-center [color:var(--tr-danger)] text-[22px]"><i class="fas fa-trash"></i></span>
                                </button>
                            @endforeach
                        </div>
                        <template x-for="id in deleted" :key="id"><input type="hidden" name="deleted_images[]" :value="id"></template>
                        <div class="text-[12px] [color:var(--tr-danger)] mt-[6px]" x-show="deleted.length > 0" x-cloak><span x-text="deleted.length"></span> รูปจะถูกลบเมื่อกดบันทึก</div>
                    </div>
                @endif
</x-royal.section>

            {{-- GP / PV / เงินคืน --}}
            <x-royal.section title="ค่า GP และค่าแนะนำ" icon="fa-percent">
                @if($gpInfo)
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] mb-[14px] text-[13px]">
                        ตอนนี้ระบบคิด GP สินค้านี้ <strong class="tr-num [color:var(--deep1)]">{{ rtrim(rtrim(number_format((float) $gpInfo['rate'], 2), '0'), '.') }}%</strong>
                        <span class="text-tr-muted">— {{ $gpInfo['label_th'] }}</span>
                    </div>
                @endif
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(170px,1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">อัตรา GP เฉพาะสินค้านี้ (%)</label>
                        <input type="number" name="admin_gp_rate" step="0.01" min="0" max="100" value="{{ $adminGp }}" class="tr-input tr-num" placeholder="ว่าง = ใช้อัตราตามแพ็กเกจร้าน">
                        <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ตั้งค่านี้แล้วจะทับอัตราแพ็กเกจ เดือนฟรีของร้านใหม่ และแคมเปญฟรีค่า GP · เว้นว่างเพื่อกลับไปใช้อัตราปกติ</div>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">PV ต่อชิ้น</label>
                        <input type="number" name="pv_value" step="0.01" min="0" value="{{ old('pv_value', $product->pv_value ?? 0) }}" class="tr-input tr-num">
                        <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ใช้คิดค่าแนะนำ (เมื่อเปิดระบบค่าแนะนำ)</div>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">เงินคืนลูกค้า (%)</label>
                        <input type="number" name="cashback_percentage" step="0.01" min="0" max="100" value="{{ old('cashback_percentage', $product->cashback_percentage ?? 0) }}" class="tr-input tr-num">
                    </div>
                </div>
</x-royal.section>

            {{-- การแสดงผล --}}
            <x-royal.section title="การแสดงผล" icon="fa-toggle-on">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))] gap-[8px]">
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-[9px] text-[13px] cursor-pointer [padding:9px_12px] rounded-[12px]"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> เปิดขาย</label>
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-[9px] text-[13px] cursor-pointer [padding:9px_12px] rounded-[12px]"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))> <i class="fas fa-star [color:var(--tr-gold)]" aria-hidden="true"></i> สินค้าแนะนำ</label>
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-[9px] text-[13px] cursor-pointer [padding:9px_12px] rounded-[12px]"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_hidden" value="1" @checked(old('is_hidden', $product->is_hidden ?? false))> ซ่อนจากหน้าร้าน</label>
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-[9px] text-[13px] cursor-pointer [padding:9px_12px] rounded-[12px]"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory', $product->track_inventory))> นับสต็อก</label>
                </div>
</x-royal.section>
</section>

<x-royal.savebar label="บันทึกการเปลี่ยนแปลง" :cancel="route('admin.ecommerce.products.index')" />
</form>

        {{-- ===== แถบข้าง: บล็อก/ปลดบล็อก (ฟอร์มแยก ไม่ซ้อนในฟอร์มหลัก) ===== --}}
        <div class="[flex:1_1_260px] min-w-0 flex flex-col gap-[16px]">
            <div class="tr-card p-5" x-data="{ open: false, busy: false }">
                <div class="text-base font-semibold mb-[10px]"><i class="fas fa-shield-halved [color:var(--accent1)]"></i> การบล็อกสินค้า</div>
                @if($product->is_blocked)
                    <div class="text-[13px] mb-[10px]">
                        <span class="tr-pill ![background:color-mix(in_srgb,var(--tr-danger)_16%,transparent)] ![color:var(--tr-danger)]"><i class="fas fa-ban" aria-hidden="true"></i> ถูกบล็อกอยู่</span>
                        <div class="mt-[8px]">เหตุผล: {{ $product->block_reason ?: '-' }}</div>
                        @if($product->blocked_at)<div class="text-[12px] text-tr-muted">เมื่อ {{ $product->blocked_at->format('d/m/Y H:i') }}{{ $product->blockedByUser ? ' โดย '.$product->blockedByUser->name : '' }}</div>@endif
                    </div>
                    <form method="POST" action="{{ route('admin.ecommerce.products.unblock', $product) }}"
                          data-confirm="ปลดบล็อกสินค้านี้? ร้านค้าจะได้รับแจ้งเตือน และต้องเปิดขายเอง" @submit="busy = true">
                        @csrf
                        <button type="submit" class="tr-btn tr-btn-primary !w-full" :disabled="busy"><i class="fas fa-lock-open"></i> ปลดบล็อกสินค้า</button>
                    </form>
                @else
                    <div class="text-[12.5px] text-tr-muted mb-[10px]">บล็อกแล้วสินค้าจะถูกปิดขายทันที และร้านค้าได้รับแจ้งเตือนพร้อมเหตุผล</div>
                    <button type="button" class="tr-btn !w-full ![color:var(--tr-danger)]" @click="open = !open"><i class="fas fa-ban"></i> บล็อกสินค้านี้</button>
                    <form class="mt-[12px]" x-show="open" x-cloak method="POST" action="{{ route('admin.ecommerce.products.block', $product) }}"
                          data-confirm="ยืนยันบล็อกสินค้านี้?" data-confirm-tone="danger" @submit="busy = true">
                        @csrf
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">เหตุผล (ร้านค้าจะเห็น) <span class="[color:var(--tr-danger)]">*</span></label>
                        <textarea name="block_reason" rows="3" maxlength="1000" required class="tr-textarea" placeholder="เช่น ละเมิดลิขสิทธิ์ รูปไม่เหมาะสม ข้อมูลไม่ถูกต้อง"></textarea>
                        <button type="submit" class="tr-btn !w-full !mt-[10px] ![background:var(--tr-danger-fill)] !text-white" :disabled="busy">ยืนยันการบล็อก</button>
                    </form>
                @endif
            </div>

            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-[8px]"><i class="fas fa-circle-info [color:var(--accent1)]"></i> ข้อมูลระบบ</div>
                <div class="text-[12.5px] text-tr-muted [line-height:1.8]">
                    รหัสสินค้า: <span class="tr-num">#{{ $product->id }}</span><br>
                    สร้างเมื่อ: <span class="tr-num">{{ $product->created_at?->format('d/m/Y H:i') }}</span><br>
                    แก้ไขล่าสุด: <span class="tr-num">{{ $product->updated_at?->format('d/m/Y H:i') }}</span><br>
                    ขายแล้ว: <span class="tr-num">{{ number_format((int) ($product->sales_count ?? 0)) }}</span> ชิ้น
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
