@extends('layouts.admin-royal')

@section('title', 'Official Shop — ร้านทางการ')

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
    $catMax = max(1, (int) collect($categoriesWithProducts ?? [])->max('products_count'));
@endphp

@section('content')
<x-royal.page-header title="Official Shop" icon="fa-crown" sub="สินค้าที่แพลตฟอร์มขายเอง — ไม่มีค่า GP รายได้เข้ากระเป๋าร้านทางการ">
        <a href="{{ route('official-shop.index') }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> ดูหน้าร้าน</a>
                <a href="{{ route('admin.official-shop.products.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสินค้า</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ===== KPI ===== --}}
    <section class="tr-card">@include('admin.official-shop._tabs', ['current' => 'dashboard', 'productTotal' => $stats['total_products'] ?? 0])</section>

    @php
        $trStats = [];
        foreach ([
            ['สินค้าทั้งหมด', $stats['total_products'] ?? 0, 'fa-box', null, route('admin.official-shop.products.index')],
            ['เปิดขาย', $stats['active_products'] ?? 0, 'fa-circle-check', $c['ok'], route('admin.official-shop.products.index', ['status' => 'active'])],
            ['สินค้าแนะนำ', $stats['featured_products'] ?? 0, 'fa-star', $c['warn'], route('admin.official-shop.products.index', ['status' => 'featured'])],
            ['สินค้าหมด', $stats['out_of_stock'] ?? 0, 'fa-circle-xmark', $c['bad'], route('admin.official-shop.products.index', ['stock_status' => 'out_of_stock'])],
            ['ขายแล้ว (ชิ้น)', $stats['total_sales'] ?? 0, 'fa-cart-shopping', $c['violet'], null],
        ] as [$label, $value, $icon, $color, $url]) {
            $trStats[] = ['label' => $label, 'note' => $label === 'ขายแล้ว (ชิ้น)' ? 'เข้าชม '.number_format((int) ($stats['total_views'] ?? 0)) : null, 'value' => number_format((int) $value), 'icon' => $icon, 'href' => $url, 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-[16px] items-start">
        @foreach([
            ['สินค้าขายดี', 'fa-fire', $topProducts, route('admin.official-shop.products.index', ['sort_by' => 'sales_count', 'sort_order' => 'desc'])],
            ['เพิ่มล่าสุด', 'fa-clock', $recentProducts, route('admin.official-shop.products.index')],
        ] as [$title, $icon, $list, $moreUrl])
            <div class="tr-card p-5">
                <div class="flex justify-between items-center mb-[10px]">
                    <div class="text-base font-semibold"><i class="fas {{ $icon }} [color:var(--accent1)]"></i> {{ $title }}</div>
                    <a class="text-[12.5px] [color:var(--deep1)]" href="{{ $moreUrl }}">ดูทั้งหมด →</a>
                </div>
                @forelse($list as $product)
                    <a class="flex gap-[10px] items-center [padding:8px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)] no-underline text-tr-ink" href="{{ route('admin.official-shop.products.show', $product) }}">
                        @if($product->main_image_url)
                            <img class="w-[42px] h-[42px] rounded-[11px] object-cover flex-none" src="{{ $product->main_image_url }}" alt="" loading="lazy">
                        @else
                            <span class="rounded-lg border border-tr-border bg-tr-sunken w-[42px] h-[42px] rounded-[11px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                        @endif
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold text-[13px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->name }}</div>
                            <div class="text-xs text-tr-muted">{{ $product->category?->name ?? 'ไม่ระบุหมวด' }} · ขาย <span class="tr-num">{{ number_format((int) $product->sales_count) }}</span></div>
                        </div>
                        <div class="text-right">
                            <div class="tr-num font-bold text-[13px]">฿{{ number_format((float) $product->price, 2) }}</div>
                            <span class="tr-pill" style="{{ $pill($product->is_active ? $c['ok'] : $c['mute']) }}">{{ $product->is_active ? 'เปิด' : 'ปิด' }}</span>
                        </div>
                    </a>
                @empty
                    <div class="text-[13px] text-tr-muted [padding:20px_0] text-center">ยังไม่มีสินค้า</div>
                @endforelse
            </div>
        @endforeach
    </div>

    <div class="tr-card p-5">
        <div class="text-base font-semibold mb-[12px]"><i class="fas fa-tags [color:var(--accent1)]"></i> หมวดหมู่ที่มีสินค้าร้านทางการ</div>
        @forelse($categoriesWithProducts as $category)
            <a class="block mb-[10px] no-underline text-tr-ink" href="{{ route('admin.official-shop.products.index', ['category' => $category->id]) }}">
                <div class="flex justify-between text-[13px]"><span>{{ $category->name }}</span><span class="tr-num font-bold">{{ number_format((int) $category->products_count) }}</span></div>
                <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[6px] mt-[5px] overflow-hidden">
                    <div class="h-full [background:var(--tr-gold)] rounded-[6px]" style="width:{{ round(((int) $category->products_count / $catMax) * 100) }}%;"></div>
                </div>
            </a>
        @empty
            <div class="text-[13px] text-tr-muted">ยังไม่มีสินค้าที่เปิดขาย</div>
        @endforelse
    </div>
</div>
@endsection
