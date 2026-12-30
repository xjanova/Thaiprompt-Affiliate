@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'สินค้าทั้งหมด')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    // เปิดฟอร์มเพิ่มสินค้าอัตโนมัติเมื่อบันทึกไม่ผ่าน validation
    $openCreate = $errors->any() && old('name') !== null;
@endphp

@section('content')
<div class="flex flex-col gap-[18px]" x-data="{ createOpen: @js($openCreate) }" @keydown.escape.window="createOpen = false">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header title="สินค้าทั้งหมด" icon="fa-box" sub="สินค้าของทุกร้านในระบบ — แก้ไข บล็อก หรือกำหนดอัตรา GP รายสินค้าได้จากหน้าแก้ไข">
        <a href="{{ route('admin.ecommerce.products.blocked') }}" class="tr-btn"><i class="fas fa-ban" aria-hidden="true"></i> สินค้าที่ถูกบล็อก</a>
            <a href="{{ route('admin.ecommerce.lazada-import.form') }}" class="tr-btn"><i class="fas fa-cloud-arrow-down" aria-hidden="true"></i> นำเข้าจาก Lazada</a>
            <button type="button" class="tr-btn tr-btn-primary" @click="createOpen = true"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสินค้า</button>
    </x-royal.page-header>

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.products.index')" search="search" placeholder="ชื่อสินค้า รหัส SKU หรือคำอธิบาย">
            <select aria-label="หมวดหมู่" name="category" class="tr-select">
                    <option value="">ทุกหมวดหมู่</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            <select aria-label="สถานะ" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') === 'active')>เปิดขาย</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>ปิดขาย</option>
                </select>
            <select aria-label="สต็อก" name="stock_status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="in_stock" @selected(request('stock_status') === 'in_stock')>มีสินค้า</option>
                    <option value="low_stock" @selected(request('stock_status') === 'low_stock')>ใกล้หมด</option>
                    <option value="out_of_stock" @selected(request('stock_status') === 'out_of_stock')>หมด</option>
                </select>
            <select aria-label="เรียงตาม" name="sort_by" class="tr-select">
                    <option value="created_at" @selected(request('sort_by', 'created_at') === 'created_at')>ล่าสุด</option>
                    <option value="name" @selected(request('sort_by') === 'name')>ชื่อ</option>
                    <option value="price" @selected(request('sort_by') === 'price')>ราคา</option>
                    <option value="stock_quantity" @selected(request('sort_by') === 'stock_quantity')>สต็อก</option>
                    <option value="sales_count" @selected(request('sort_by') === 'sales_count')>ยอดขาย</option>
                </select>
            <input type="hidden" name="store_id" value="{{ request('store_id') }}">
            <x-slot:actions><span class="tr-hint">พบ <span class="tr-num">{{ number_format($products->total()) }}</span> รายการ</span></x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th>ร้าน / ผู้ขาย</th>
                        <th>หมวดหมู่</th>
                        <th class="num">ราคา</th>
                        <th class="num">สต็อก</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-[10px]">
                                    @if($product->primary_image_url)
                                        <img class="w-[46px] h-[46px] rounded-[12px] object-cover [box-shadow:var(--inset-sm)] flex-none" src="{{ $product->primary_image_url }}" alt="" loading="lazy">
                                    @else
                                        <span class="rounded-lg border border-tr-border bg-tr-sunken w-[46px] h-[46px] rounded-[12px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <a class="font-bold text-tr-ink no-underline block max-w-[260px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.ecommerce.products.show', $product) }}">{{ $product->name }}</a>
                                        <div class="text-xs text-tr-muted">SKU: {{ $product->sku ?: '-' }}</div>
                                        @if($product->hasVariantOptions())
                                            <span class="tr-pill mt-[4px]"><i class="fas fa-palette" aria-hidden="true"></i> มี {{ number_format($product->variants_count) }} แบบ ({{ collect($product->variant_options)->pluck('name')->implode(' / ') }})</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td data-label="ร้าน / ผู้ขาย">
                                @if($product->store)
                                    <a class="text-tr-ink no-underline block max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.storefront.vendor-stores.show', $product->store) }}">{{ $product->store->store_name }}</a>
                                @endif
                                <div class="text-xs text-tr-muted max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->seller?->name ?? '-' }}</div>
                            </td>
                            <td class="text-tr-muted" data-label="หมวดหมู่">{{ $product->category?->name ?? 'ไม่ระบุ' }}</td>
                            <td data-label="ราคา" class="num whitespace-nowrap">
                                <div class="tr-num font-bold">฿{{ number_format((float) $product->price, 2) }}</div>
                                @if($product->shown_compare_at_price)
                                    <div class="tr-num text-xs text-tr-muted [text-decoration:line-through]">฿{{ number_format((float) $product->shown_compare_at_price, 2) }}</div>
                                @endif
                            </td>
                            <td data-label="สต็อก" class="num whitespace-nowrap">
                                @if(! $product->track_inventory)
                                    <span class="text-tr-muted text-[12px]">ไม่นับสต็อก</span>
                                @else
                                    @php $stockColor = (int) $product->stock_quantity <= 0 ? $c['bad'] : ((int) $product->stock_quantity <= (int) ($product->low_stock_threshold ?? 10) ? $c['warn'] : $c['ok']); @endphp
                                    <span class="tr-num font-extrabold" style="color:{{ $stockColor }};">{{ number_format((int) $product->stock_quantity) }}</span>
                                @endif
                            </td>
                            <td data-label="สถานะ">
                                <div class="flex gap-[5px] flex-wrap">
                                    @if($product->is_blocked)
                                        <span class="tr-pill" style="{{ $pill($c['bad']) }}"><i class="fas fa-ban" aria-hidden="true"></i> ถูกบล็อก</span>
                                    @elseif($product->is_active)
                                        <span class="tr-pill" style="{{ $pill($c['ok']) }}">เปิดขาย</span>
                                    @else
                                        <span class="tr-pill" style="{{ $pill($c['mute']) }}">ปิดขาย</span>
                                    @endif
                                    @if($product->is_featured)<span class="tr-pill is-warning"><i class="fas fa-star" aria-hidden="true"></i> แนะนำ</span>@endif
                                    @if($product->is_hidden)<span class="tr-pill">ซ่อน</span>@endif
                                    @if($product->admin_gp_rate !== null)<span class="tr-pill" style="{{ $pill($c['info']) }}" title="อัตรา GP ที่แอดมินกำหนด">GP {{ rtrim(rtrim(number_format((float) $product->admin_gp_rate, 2), '0'), '.') }}%</span>@endif
                                </div>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                <a href="{{ route('admin.ecommerce.products.show', $product) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="ดูรายละเอียด"><i class="fas fa-eye"></i></a>
                                @component('admin.users._row-menu')
                                <a href="{{ route('admin.ecommerce.products.edit', $product) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-pen"></i> แก้ไข</a>
                                <form method="POST" action="{{ route('admin.ecommerce.products.delete', $product) }}"
                                data-confirm="{{ 'ลบสินค้า "'.$product->name.'" ? การลบซ่อนสินค้าออกจากร้าน' }}" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"><i class="fas fa-trash"></i> ลบ</button>
                                </form>
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ไม่พบสินค้าตามเงื่อนไขนี้" icon="fa-box-open" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($products->hasPages())
        <div>{{ $products->links('components.royal.pagination') }}</div>
    @endif

    {{-- ===== ฟอร์มเพิ่มสินค้า (โมดัล) ===== --}}
    <div x-show="createOpen" x-cloak x-transition.opacity class="flex [position:fixed] [inset:0] [z-index:80] [background:rgba(0,0,0,.45)] items-start justify-center [padding:24px_12px] overflow-y-auto"

         @click.self="createOpen = false">
        <div class="tr-card !w-full !max-w-[760px] !p-0 !overflow-hidden"
             x-data="{ busy: false, shipping: @js(old('shipping_method', 'store_default')), mainPreview: null, gallery: [],
                       pickMain(e) { const f = e.target.files[0]; this.mainPreview = f ? URL.createObjectURL(f) : null; },
                       pickGallery(e) { this.gallery = Array.from(e.target.files).slice(0, 10).map(f => URL.createObjectURL(f)); } }">
            <div class="[padding:16px_20px] flex justify-between items-center [background:var(--tr-gold)] [color:#10223F]">
                <div>
                    <div class="font-extrabold text-[17px]">เพิ่มสินค้าใหม่</div>
                    <div class="text-[12px] [opacity:.9]">สินค้าที่แอดมินเพิ่มจากหน้านี้จะอยู่ในบัญชีของคุณ — สินค้าของแพลตฟอร์มควรเพิ่มที่ Official Shop</div>
                </div>
                <button type="button" class="tr-btn tr-btn-sm !w-[36px] !h-[36px]" @click="createOpen = false" aria-label="ปิด"><i class="fas fa-xmark"></i></button>
            </div>
            <form class="p-[20px] flex flex-col gap-[14px]" method="POST" action="{{ route('admin.ecommerce.products.store') }}" enctype="multipart/form-data" @submit="busy = true">
                @csrf
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ชื่อสินค้า <span class="[color:var(--tr-danger)]">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="255" class="tr-input" placeholder="กรอกชื่อสินค้า">
                </div>
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หมวดหมู่ <span class="[color:var(--tr-danger)]">*</span></label>
                        <select name="category_id" required class="tr-select">
                            <option value="">-- เลือกหมวดหมู่ --</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">SKU</label>
                        <input type="text" name="sku" value="{{ old('sku') }}" maxlength="100" class="tr-input tr-num" placeholder="รหัสสินค้า (ถ้ามี)">
                    </div>
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำอธิบาย</label>
                    <textarea name="description" rows="3" class="tr-textarea" placeholder="รายละเอียดสินค้า">{{ old('description') }}</textarea>
                </div>
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาขาย (฿) <span class="[color:var(--tr-danger)]">*</span></label>
                        <input type="number" name="price" step="0.01" min="0" required value="{{ old('price') }}" class="tr-input tr-num" placeholder="0.00">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ราคาก่อนลด (฿)</label>
                        <input type="number" name="compare_at_price" step="0.01" min="0" value="{{ old('compare_at_price') }}" class="tr-input tr-num" placeholder="0.00">
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">จำนวนสต็อก</label>
                        <input type="number" name="stock_quantity" min="0" value="{{ old('stock_quantity', 0) }}" class="tr-input tr-num">
                    </div>
                </div>

                <div class="p-[14px]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">การจัดส่ง</label>
                    <select name="shipping_method" x-model="shipping" class="tr-select">
                        <option value="store_default">ใช้ค่าตั้งต้นของร้าน</option>
                        <option value="free">ส่งฟรี</option>
                        <option value="flat_rate">ค่าส่งคงที่</option>
                        <option value="weight_based">คิดตามน้ำหนัก</option>
                    </select>
                    <div x-show="shipping === 'flat_rate'" x-cloak class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px] mt-[12px]">
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ค่าส่ง (฿)</label>
                            <input type="number" name="shipping_fee" step="0.01" min="0" value="{{ old('shipping_fee') }}" class="tr-input tr-num" placeholder="0.00" :disabled="shipping !== 'flat_rate'">
                        </div>
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ส่งฟรีเมื่อซื้อครบ (฿)</label>
                            <input type="number" name="free_shipping_min_amount" step="0.01" min="0" value="{{ old('free_shipping_min_amount') }}" class="tr-input tr-num" placeholder="0 = ไม่มี" :disabled="shipping !== 'flat_rate'">
                        </div>
                    </div>
                    <div x-show="shipping === 'weight_based'" x-cloak class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px] mt-[12px]">
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">น้ำหนัก (กก.)</label>
                            <input type="number" name="shipping_weight_kg" step="0.001" min="0" value="{{ old('shipping_weight_kg') }}" class="tr-input tr-num" placeholder="0.000" :disabled="shipping !== 'weight_based'">
                        </div>
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ส่งฟรีเมื่อซื้อครบ (฿)</label>
                            <input type="number" name="free_shipping_min_amount_weight" step="0.01" min="0" value="{{ old('free_shipping_min_amount_weight') }}" class="tr-input tr-num" placeholder="0 = ไม่มี" :disabled="shipping !== 'weight_based'">
                        </div>
                    </div>
                </div>

                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(220px,1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปหลัก (ไม่เกิน 5MB)</label>
                        <input type="file" name="main_image" accept="image/*" class="tr-input ![padding:9px_12px]" @change="pickMain($event)">
                        <template x-if="mainPreview"><img class="mt-[8px] w-[96px] h-[96px] object-cover rounded-[14px] [box-shadow:var(--raise)]" :src="mainPreview" alt=""></template>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปเพิ่มเติม (สูงสุด 10 รูป)</label>
                        <input type="file" name="images[]" accept="image/*" multiple class="tr-input ![padding:9px_12px]" @change="pickGallery($event)">
                        <div class="flex gap-[6px] flex-wrap mt-[8px]">
                            <template x-for="(src, i) in gallery" :key="i"><img class="w-[52px] h-[52px] object-cover rounded-[10px] [box-shadow:var(--raise)]" :src="src" alt=""></template>
                        </div>
                    </div>
                </div>

                <div class="flex gap-[16px] flex-wrap text-[13px]">
                    <label class="flex items-center gap-[7px] cursor-pointer"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_active" value="1" @checked(old('is_active', '1'))> เปิดขายทันที</label>
                    <label class="flex items-center gap-[7px] cursor-pointer"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_featured" value="1" @checked(old('is_featured'))> สินค้าแนะนำ</label>
                    <label class="flex items-center gap-[7px] cursor-pointer"><input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory'))> นับสต็อก</label>
                </div>

                <div class="flex justify-end gap-[10px] flex-wrap">
                    <button type="button" class="tr-btn" @click="createOpen = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                        <span x-text="busy ? 'กำลังบันทึก...' : 'บันทึกสินค้า'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
