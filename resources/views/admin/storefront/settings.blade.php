@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าหน้าร้าน (Storefront)')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $check = 'display:flex; align-items:center; gap:9px; font-size:13px; cursor:pointer; padding:11px 13px; border-radius:12px;';

    // สีหน้าร้าน (ข้อมูลที่ร้านค้าหน้าบ้านใช้ ไม่ใช่สีของหลังบ้าน V4)
    $colors = [
        'primary' => (string) setting('storefront_primary_color', '#F97316'),
        'secondary' => (string) setting('storefront_secondary_color', '#EF4444'),
        'accent' => (string) setting('storefront_accent_color', '#EC4899'),
    ];
    $perRow = (string) setting('storefront_products_per_row', '6');
    $toggles = [
        ['show_flash_deals', 'storefront_show_flash_deals', '1', 'แสดง Flash Deals', 'โซนสินค้าลดราคาจำกัดเวลา'],
        ['show_featured_stores', 'storefront_show_featured_stores', '1', 'แสดงร้านค้าแนะนำ', 'ร้านที่เลือกในหน้า "ร้านแนะนำ"'],
        ['show_categories', 'storefront_show_categories', '1', 'แสดงหมวดหมู่', 'แถบหมวดหมู่หลักบนหน้าแรก'],
        ['show_pv_on_products', 'storefront_show_pv', '1', 'แสดง PV บนสินค้า', 'สำหรับสมาชิกที่ใช้ระบบค่าแนะนำ'],
        ['show_commission_on_products', 'storefront_show_commission', '0', 'แสดงค่าคอมมิชชั่นบนสินค้า', 'แนะนำให้ปิดสำหรับลูกค้าทั่วไป'],
    ];
    $activeTab = in_array(request('tab'), ['theme', 'banners', 'categories', 'layout'], true) ? request('tab') : 'theme';
@endphp

@section('content')
<div class="flex flex-col gap-[18px]" x-data="{ tab: @js($activeTab) }">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header title="ตั้งค่าหน้าร้าน" icon="fa-sliders" sub="สี แบนเนอร์ หมวดหมู่ และการจัดวางของหน้าตลาดรวมร้านค้า">
        <a href="{{ route('admin.featured-stores.index') }}" class="tr-btn"><i class="fas fa-award" aria-hidden="true"></i> ร้านแนะนำ</a>
            <a href="{{ route('admin.storefront.vendor-stores.index') }}" class="tr-btn"><i class="fas fa-store" aria-hidden="true"></i> ร้านค้า</a>
            <a href="{{ route('storefront.index') }}" target="_blank" rel="noopener" class="tr-btn tr-btn-primary"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> ดูหน้าร้าน</a>
    </x-royal.page-header>

    {{-- ===== แท็บ ===== --}}
    <div class="tr-card tr-card !p-0">
        <div class="tr-tabs ![border-bottom:0]" role="tablist" aria-label="หมวดการตั้งค่า">
            @foreach(['theme' => ['fa-palette', 'สีธีม'], 'banners' => ['fa-images', 'แบนเนอร์ ('.$banners->count().')'], 'categories' => ['fa-tags', 'หมวดหมู่'], 'layout' => ['fa-table-cells', 'การจัดวาง']] as $key => [$icon, $label])
                <button type="button" class="tr-tab" role="tab" :aria-selected="(tab === @js($key)).toString()" @click="tab = @js($key)">
                    <i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- ===== สีธีม ===== --}}
    <div x-show="tab === 'theme'" class="tr-card p-5"
         x-data="{ primary: @js($colors['primary']), secondary: @js($colors['secondary']), accent: @js($colors['accent']) }">
        <div class="text-base font-semibold mb-[4px]">สีของหน้าร้าน</div>
        <div class="text-[12px] text-tr-muted mb-[14px]">ใช้กับปุ่ม ป้าย และไล่เฉดบนหน้าตลาดรวม (ไม่กระทบธีมหลังบ้าน)</div>
        <form class="flex flex-col gap-[16px]" method="POST" action="{{ route('admin.storefront.update-theme') }}" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            @method('PUT')
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))] gap-[14px]">
                @foreach(['primary' => 'สีหลัก (Primary)', 'secondary' => 'สีรอง (Secondary)', 'accent' => 'สีเน้น (Accent)'] as $key => $label)
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">{{ $label }}</label>
                        <div class="flex gap-[10px] items-center">
                            <input class="w-[48px] h-[44px] border-0 p-0 [background:transparent] cursor-pointer flex-none" type="color" name="{{ $key }}_color" x-model="{{ $key }}">
                            <input type="text" name="{{ $key }}_color_hex" x-model="{{ $key }}" maxlength="20" class="tr-input tr-num" pattern="^#?[0-9A-Fa-f]{3,8}$">
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="rounded-[18px] p-[22px] [color:var(--tp-on-accent,#fff)]" :style="{ background: 'linear-gradient(120deg,' + primary + ',' + secondary + ',' + accent + ')' }">
                <div class="font-extrabold text-[17px]">ตัวอย่างไล่เฉดหน้าร้าน</div>
                <div class="text-[13px] [opacity:.85] mt-[3px]">สีจริงที่ลูกค้าจะเห็นบนหน้าตลาดรวม</div>
                <span class="inline-block mt-[12px] [padding:8px_16px] rounded-[11px] font-bold text-[13px] [background:var(--tp-on-accent,#fff)]" :style="{ color: primary }">ปุ่มตัวอย่าง</span>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas fa-floppy-disk"></i> บันทึกสีธีม</button>
            </div>
        </form>
    </div>

    {{-- ===== แบนเนอร์ ===== --}}
    <div x-show="tab === 'banners'" x-cloak class="tr-card p-5">
        <div class="flex justify-between gap-[10px] flex-wrap items-center mb-[14px]">
            <div class="text-base font-semibold">แบนเนอร์หน้าแรก</div>
            <div class="flex gap-[8px] flex-wrap">
                <a href="{{ route('admin.storefront.banners.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-sort"></i> จัดการ/เรียงลำดับ</a>
                <a href="{{ route('admin.storefront.banners.create') }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-plus"></i> เพิ่มแบนเนอร์</a>
            </div>
        </div>
        @if($banners->count() > 0)
            <div class="grid [grid-template-columns:repeat(auto-fill,minmax(min(100%,240px),1fr))] gap-[14px]">
                @foreach($banners as $banner)
                    <div class="rounded-lg border border-tr-border bg-tr-sunken p-0 overflow-hidden rounded-[16px]">
                        <div class="[position:relative] [aspect-ratio:16/7] [background:linear-gradient(120deg,var(--accent1),var(--accent2))]">
                            @if($banner->image_url)
                                <img class="w-full h-full object-cover" src="{{ $banner->image_url }}" alt="{{ $banner->title }}" loading="lazy">
                            @else
                                <div class="[position:absolute] [inset:0] grid place-items-center [color:var(--tp-on-accent,#fff)] font-extrabold p-[10px] text-center">{{ $banner->title ?: 'ไม่มีรูป' }}</div>
                            @endif
                            <span class="tr-pill ![position:absolute] ![top:8px] ![left:8px]" style="{{ $pill($banner->is_active ? $c['ok'] : $c['mute']) }} background:var(--card-bg);">{{ $banner->is_active ? 'แสดงอยู่' : 'ปิด' }}</span>
                        </div>
                        <div class="[padding:10px_12px] flex justify-between gap-[8px] items-center">
                            <div class="min-w-0">
                                <div class="font-bold text-[13px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $banner->title ?: 'ไม่มีหัวข้อ' }}</div>
                                <div class="text-xs text-tr-muted">ลำดับ {{ $banner->sort_order }}</div>
                            </div>
                            <a href="{{ route('admin.storefront.banners.edit', $banner) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="แก้ไข"><i class="fas fa-pen"></i></a>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="text-center text-tr-muted [padding:36px_0] text-[13px]">
                <i class="fas fa-image text-[30px] block mb-[8px] [opacity:.5]"></i>
                ยังไม่มีแบนเนอร์ — <a class="[color:var(--deep1)]" href="{{ route('admin.storefront.banners.create') }}">เพิ่มแบนเนอร์แรก</a>
            </div>
        @endif
    </div>

    {{-- ===== หมวดหมู่ ===== --}}
    <div x-show="tab === 'categories'" x-cloak class="tr-card p-5">
        <div class="flex justify-between gap-[10px] flex-wrap items-center mb-[14px]">
            <div>
                <div class="text-base font-semibold">หมวดหมู่หลักที่แสดงบนหน้าร้าน</div>
                <div class="text-[12px] text-tr-muted mt-[3px]">แสดงเฉพาะหมวดที่เปิดใช้งานและไม่มีหมวดแม่</div>
            </div>
            <a href="{{ route('admin.ecommerce.categories.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-tags"></i> จัดการหมวดหมู่</a>
        </div>
        @if($categories->count() > 0)
            <div class="grid [grid-template-columns:repeat(auto-fill,minmax(min(100%,180px),1fr))] gap-[12px]">
                @foreach($categories as $category)
                    <a href="{{ route('admin.ecommerce.products.index', ['category' => $category->id]) }}" class="rounded-lg border border-tr-border bg-tr-sunken p-[12px] rounded-[14px] flex gap-[10px] items-center no-underline text-tr-ink">
                        @if($category->image_url_full)
                            <img class="w-[38px] h-[38px] rounded-[10px] object-cover flex-none" src="{{ $category->image_url_full }}" alt="" loading="lazy">
                        @else
                            <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[38px] h-[38px] text-[15px]"><i class="{{ $category->icon ?: 'fas fa-tag' }}"></i></span>
                        @endif
                        <div class="min-w-0">
                            <div class="font-bold text-[13px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $category->name }}</div>
                            <div class="text-xs text-tr-muted">{{ number_format((int) ($category->products_count ?? $category->products()->count())) }} สินค้า</div>
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <div class="text-center text-tr-muted [padding:30px_0] text-[13px]">ยังไม่มีหมวดหมู่หลักที่เปิดใช้งาน</div>
        @endif
    </div>

    {{-- ===== การจัดวาง ===== --}}
    <div x-show="tab === 'layout'" x-cloak class="tr-card p-5">
        <div class="text-base font-semibold mb-[14px]">การจัดวางหน้าตลาดรวม</div>
        <form class="flex flex-col gap-[14px]" method="POST" action="{{ route('admin.storefront.update-layout') }}" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            @method('PUT')
            <div class="max-w-[320px]">
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">จำนวนสินค้าต่อแถว (จอใหญ่)</label>
                <select name="products_per_row" class="tr-select">
                    <option value="4" @selected($perRow === '4')>4 สินค้า</option>
                    <option value="5" @selected($perRow === '5')>5 สินค้า</option>
                    <option value="6" @selected($perRow === '6')>6 สินค้า (แนะนำ)</option>
                </select>
            </div>
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr))] gap-[10px]">
                @foreach($toggles as [$name, $key, $default, $label, $desc])
                    <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-[9px] text-[13px] cursor-pointer [padding:11px_13px] rounded-[12px]">
                        <input class="[accent-color:var(--accent1)] w-[18px] h-[18px] flex-none" type="checkbox" name="{{ $name }}" value="1" @checked((bool) setting($key, $default))>
                        <span><span class="font-semibold">{{ $label }}</span><br><span class="text-xs text-tr-muted">{{ $desc }}</span></span>
                    </label>
                @endforeach
            </div>
            <div class="flex justify-end">
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas fa-floppy-disk"></i> บันทึกการจัดวาง</button>
            </div>
        </form>
    </div>
</div>
@endsection
