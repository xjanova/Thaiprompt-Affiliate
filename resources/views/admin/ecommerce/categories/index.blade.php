@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'หมวดหมู่สินค้า')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $allCategories = $allCategories ?? $categories->getCollection();
    $updateUrlTemplate = route('admin.ecommerce.categories.update', ['category' => '__ID__']);
@endphp

@section('content')
<div class="flex flex-col gap-[18px]"
     x-data="{
        open: false,
        busy: false,
        form: { id: null, name: '', slug: '', description: '', sort_order: 0, parent_id: '', is_active: true },
        storeUrl: @js(route('admin.ecommerce.categories.store')),
        updateUrl: @js($updateUrlTemplate),
        get action() { return this.form.id ? this.updateUrl.replace('__ID__', this.form.id) : this.storeUrl; },
        create() { this.form = { id: null, name: '', slug: '', description: '', sort_order: 0, parent_id: '', is_active: true }; this.open = true; },
        edit(cat) { this.form = Object.assign({}, cat, { parent_id: cat.parent_id ?? '' }); this.open = true; }
     }"
     @keydown.escape.window="open = false">

    <x-royal.page-header title="หมวดหมู่สินค้า" icon="fa-tags" sub="จัดหมวดหมู่ที่ร้านค้าใช้ลงสินค้าและลูกค้าใช้ค้นหา">
        <button type="button" class="tr-btn tr-btn-primary" @click="create()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่</button>
    </x-royal.page-header>

    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.categories.index')" search="search" placeholder="ค้นหาชื่อหมวดหมู่" />
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>หมวดหมู่</th>
                        <th>Slug</th>
                        <th>หมวดแม่</th>
                        <th class="num">สินค้า</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($categories as $category)
                        @php
                            $payload = [
                                'id' => $category->id,
                                'name' => (string) $category->name,
                                'slug' => (string) $category->slug,
                                'description' => (string) $category->description,
                                'sort_order' => (int) $category->sort_order,
                                'parent_id' => $category->parent_id,
                                'is_active' => (bool) $category->is_active,
                            ];
                        @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="หมวดหมู่">
                                <div class="flex items-center gap-[10px]">
                                    @if($category->image_url_full)
                                        <img class="w-[40px] h-[40px] rounded-[11px] object-cover flex-none" src="{{ $category->image_url_full }}" alt="" loading="lazy">
                                    @else
                                        <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[40px] h-[40px] text-[15px]"><i class="fas fa-tag"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-bold">{{ $category->name }}</div>
                                        @if($category->description)<div class="text-xs text-tr-muted max-w-[280px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ \Illuminate\Support\Str::limit($category->description, 70) }}</div>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="text-tr-muted" data-label="Slug">{{ $category->slug }}</td>
                            <td class="text-tr-muted" data-label="หมวดแม่">{{ $category->parent?->name ?? '—' }}</td>
                            <td data-label="สินค้า" class="num">
                                <a href="{{ route('admin.ecommerce.products.index', ['category' => $category->id]) }}" class="tr-num font-bold [color:var(--deep1)] no-underline">{{ number_format((int) ($category->products_count ?? 0)) }}</a>
                            </td>
                            <td data-label="สถานะ">
                                <span class="tr-pill" style="{{ $pill($category->is_active ? $c['ok'] : $c['mute']) }}">{{ $category->is_active ? 'ใช้งาน' : 'ปิด' }}</span>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex gap-[6px]">
                                    <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="แก้ไข" @click="edit(@js($payload))"><i class="fas fa-pen"></i></button>
                                    <form method="POST" action="{{ route('admin.ecommerce.categories.delete', $category) }}"
                                          data-confirm="{{ 'ลบหมวดหมู่ "'.$category->name.'" ? (ลบได้เฉพาะหมวดที่ไม่มีสินค้า)' }}" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![color:var(--tr-danger)]" title="ลบ" @disabled(($category->products_count ?? 0) > 0)><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ยังไม่มีหมวดหมู่" icon="fa-tags" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($categories->hasPages())
        <div>{{ $categories->links('components.royal.pagination') }}</div>
    @endif

    {{-- ===== โมดัลเพิ่ม/แก้ไข ===== --}}
    <div x-show="open" x-cloak x-transition.opacity class="flex [position:fixed] [inset:0] [z-index:80] [background:rgba(0,0,0,.45)] items-start justify-center [padding:24px_12px] overflow-y-auto"

         @click.self="open = false">
        <div class="tr-card !w-full !max-w-[560px] p-5">
            <div class="flex justify-between items-center mb-[14px]">
                <div class="text-base font-semibold" x-text="form.id ? 'แก้ไขหมวดหมู่' : 'เพิ่มหมวดหมู่ใหม่'"></div>
                <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" @click="open = false" aria-label="ปิด"><i class="fas fa-xmark"></i></button>
            </div>
            <form class="flex flex-col gap-[12px]" method="POST" :action="action" enctype="multipart/form-data" @submit="busy = true">
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="!form.id">
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ชื่อหมวดหมู่ <span class="[color:var(--tr-danger)]">*</span></label>
                    <input type="text" name="name" x-model="form.name" required maxlength="255" class="tr-input">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">Slug (เว้นว่างให้สร้างอัตโนมัติ)</label>
                    <input type="text" name="slug" x-model="form.slug" maxlength="255" class="tr-input tr-num">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำอธิบาย</label>
                    <textarea name="description" x-model="form.description" rows="3" class="tr-textarea"></textarea>
                </div>
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(160px,1fr))] gap-[12px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หมวดแม่</label>
                        <select name="parent_id" x-model="form.parent_id" class="tr-select">
                            <option value="">— ไม่มี (หมวดหลัก) —</option>
                            @foreach($allCategories as $cat)
                                <option value="{{ $cat->id }}" :disabled="String(form.id) === '{{ $cat->id }}'">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ลำดับ</label>
                        <input type="number" name="sort_order" x-model="form.sort_order" class="tr-input tr-num">
                    </div>
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปหมวดหมู่ (ไม่เกิน 5MB)</label>
                    <input type="file" name="category_image" accept="image/*" class="tr-input ![padding:9px_12px]">
                </div>
                <label class="flex items-center gap-[8px] text-[13px] cursor-pointer">
                    <input class="[accent-color:var(--accent1)] w-[17px] h-[17px]" type="checkbox" name="is_active" value="1" x-model="form.is_active"> เปิดใช้งาน
                </label>
                <div class="flex justify-end gap-[10px]">
                    <button type="button" class="tr-btn" @click="open = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas fa-floppy-disk"></i> บันทึก</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
