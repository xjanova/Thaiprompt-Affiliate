@extends('layouts.admin-royal')

@section('title', 'สินค้า Official Shop')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
@endphp

@section('content')
<x-royal.page-header title="สินค้าร้านทางการ" icon="fa-crown" sub="สินค้าที่แพลตฟอร์มขายเอง (ไม่มีค่า GP)">
            <a href="{{ route('admin.official-shop.products.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสินค้า</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @php
        $trStats = [];
        foreach ([
            ['ทั้งหมด', $stats['total'] ?? 0, 'fa-box', null, []],
            ['เปิดขาย', $stats['active'] ?? 0, 'fa-circle-check', $c['ok'], ['status' => 'active']],
            ['แนะนำ', $stats['featured'] ?? 0, 'fa-star', $c['warn'], ['status' => 'featured']],
            ['สินค้าหมด', $stats['out_of_stock'] ?? 0, 'fa-circle-xmark', $c['bad'], ['stock_status' => 'out_of_stock']],
        ] as [$label, $value, $icon, $color, $query]) {
            $trStats[] = ['label' => $label, 'value' => number_format((int) $value), 'icon' => $icon, 'href' => route('admin.official-shop.products.index', $query), 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    <section class="tr-card tr-card !p-0 !overflow-hidden">
        @include('admin.official-shop._tabs', ['current' => 'products', 'productTotal' => $stats['total'] ?? 0])
        <x-royal.toolbar :action="route('admin.official-shop.products.index')" search="search" placeholder="ชื่อ SKU หรือคำอธิบาย">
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
                    <option value="featured" @selected(request('status') === 'featured')>สินค้าแนะนำ</option>
                </select>
            <select aria-label="สต็อก" name="stock_status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="in_stock" @selected(request('stock_status') === 'in_stock')>มีสินค้า</option>
                    <option value="low_stock" @selected(request('stock_status') === 'low_stock')>ใกล้หมด</option>
                    <option value="out_of_stock" @selected(request('stock_status') === 'out_of_stock')>หมด</option>
                </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th>หมวดหมู่</th>
                        <th class="num">ราคา</th>
                        <th class="num">สต็อก</th>
                        <th class="text-center">เปิดขาย</th>
                        <th class="text-center">แนะนำ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-[10px]">
                                    @if($product->primary_image_url)
                                        <img class="w-[46px] h-[46px] rounded-[12px] object-cover flex-none" src="{{ $product->primary_image_url }}" alt="" loading="lazy">
                                    @else
                                        <span class="rounded-lg border border-tr-border bg-tr-sunken w-[46px] h-[46px] rounded-[12px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <a class="font-bold text-tr-ink no-underline block max-w-[260px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.official-shop.products.show', $product) }}">{{ $product->name }}</a>
                                        <div class="text-xs text-tr-muted">SKU: {{ $product->sku ?: '-' }}@if((float) $product->pv_value > 0) · PV <span class="tr-num">{{ rtrim(rtrim(number_format((float) $product->pv_value, 2), '0'), '.') }}</span>@endif</div>
                                        @if($product->hasVariantOptions())
                                            <span class="tr-pill mt-[4px]"><i class="fas fa-palette" aria-hidden="true"></i> มี {{ number_format($product->variants_count) }} แบบ ({{ collect($product->variant_options)->pluck('name')->implode(' / ') }})</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="text-tr-muted" data-label="หมวดหมู่">{{ $product->category?->name ?? 'ไม่ระบุ' }}</td>
                            <td data-label="ราคา" class="num whitespace-nowrap">
                                <div class="tr-num font-bold">฿{{ number_format((float) $product->price, 2) }}</div>
                                @if($product->shown_compare_at_price)
                                    <div class="tr-num text-xs text-tr-muted [text-decoration:line-through]">฿{{ number_format((float) $product->shown_compare_at_price, 2) }}</div>
                                @endif
                            </td>
                            <td data-label="สต็อก" class="num">
                                @if(! $product->track_inventory)
                                    <span class="text-[12px] text-tr-muted">ไม่นับ</span>
                                @else
                                    <span class="tr-num font-extrabold" style="color:{{ (int) $product->stock_quantity <= 0 ? $c['bad'] : ((int) $product->stock_quantity <= (int) ($product->low_stock_threshold ?? 5) ? $c['warn'] : $c['ok']) }};">{{ number_format((int) $product->stock_quantity) }}</span>
                                @endif
                            </td>
                            <td class="text-center" data-label="เปิดขาย">
                                <form method="POST" action="{{ route('admin.official-shop.products.toggle-active', $product) }}">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![margin:auto]" style="color:{{ $product->is_active ? $c['ok'] : $c['mute'] }};" title="{{ $product->is_active ? 'ปิดการขาย' : 'เปิดการขาย' }}">
                                        <i class="fas {{ $product->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }} text-[18px]"></i>
                                    </button>
                                </form>
                            </td>
                            <td class="text-center" data-label="แนะนำ">
                                <form method="POST" action="{{ route('admin.official-shop.products.toggle-featured', $product) }}">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![margin:auto]" style="color:{{ $product->is_featured ? 'var(--accent1)' : $c['mute'] }};" title="{{ $product->is_featured ? 'เลิกแนะนำ' : 'ตั้งเป็นสินค้าแนะนำ' }}">
                                        <i class="{{ $product->is_featured ? 'fas' : 'far' }} fa-star"></i>
                                    </button>
                                </form>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                <a href="{{ route('admin.official-shop.products.edit', $product) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="แก้ไข"><i class="fas fa-pen"></i></a>
                                @component('admin.users._row-menu')
                                @if($product->slug)
                                <a href="{{ route('official-shop.show', $product->slug) }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-up-right-from-square"></i> ดูหน้าสินค้า</a>
                                @endif
                                <form method="POST" action="{{ route('admin.official-shop.products.destroy', $product) }}"
                                data-confirm="{{ 'ลบสินค้า "'.$product->name.'" ?' }}" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"><i class="fas fa-trash"></i> ลบ</button>
                                </form>
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ยังไม่มีสินค้าร้านทางการ" icon="fa-box-open"><a href="{{ route('admin.official-shop.products.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสินค้าแรก</a></x-royal.empty></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($products->hasPages())
        <div>{{ $products->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
