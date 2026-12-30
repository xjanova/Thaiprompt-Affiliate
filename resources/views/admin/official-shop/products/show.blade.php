@extends('layouts.admin-royal')

@section('title', $product->name . ' · Official Shop')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $row = 'display:flex; justify-content:space-between; gap:12px; font-size:13px; padding:7px 0; border-top:1px dashed color-mix(in srgb, var(--ink2) 16%, transparent);';
    $gallery = collect([$product->primary_image_url])
        ->merge($product->images->map(fn ($img) => $img->url))
        ->filter()->unique()->values();
    $reviews = $product->approvedReviews->sortByDesc('created_at')->take(10);
@endphp

@section('content')
{{-- รายละเอียดสินค้าร้านทางการ (OfficialShopAdminController::show — เดิมไม่มีไฟล์ view → 500) --}}
<x-royal.page-header :title="$product->name" icon="fa-box" :back="route('admin.official-shop.products.index')">
        @if($product->slug)
                <a href="{{ route('official-shop.show', $product->slug) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> ดูหน้าสินค้า</a>
            @endif
            <a href="{{ route('admin.official-shop.products.edit', $product) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="tr-pill" style="{{ $pill($product->is_active ? $c['ok'] : $c['mute']) }}">{{ $product->is_active ? 'เปิดขาย' : 'ปิดขาย' }}</span>
                @if($product->is_featured)<span class="tr-pill is-warning"><i class="fas fa-star" aria-hidden="true"></i> แนะนำ</span>@endif
                @if($product->allow_coin_purchase)<span class="tr-pill"><i class="fas fa-coins" aria-hidden="true"></i> ซื้อด้วยเหรียญได้</span>@endif
                <span class="tr-pill tr-num">SKU: {{ $product->sku ?: '-' }}</span>
    </div>

    <section class="tr-card">@include('admin.official-shop._tabs', ['current' => 'products'])</section>

<div class="space-y-4 md:space-y-5">

    @php
        $trStats = [];
        foreach ([
            ['ราคา', '฿'.number_format((float) $product->price, 2), 'fa-tag', null],
            ['ขายแล้ว', number_format((int) $product->sales_count).' ชิ้น', 'fa-cart-shopping', $c['ok']],
            ['เข้าชม', number_format((int) $product->view_count), 'fa-eye', $c['info']],
            ['สต็อก', $product->track_inventory ? number_format((int) $product->stock_quantity) : 'ไม่นับ', 'fa-boxes-stacked', $c['warn']],
        ] as [$label, $value, $icon, $color]) {
            $trStats[] = ['label' => $label, 'value' => $value, 'icon' => $icon, 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-[16px] items-start">
        <div class="tr-card p-5" x-data="{ active: 0 }">
            @if($gallery->isNotEmpty())
                <div class="rounded-lg border border-tr-border bg-tr-sunken rounded-[18px] overflow-hidden [aspect-ratio:1/1]">
                    @foreach($gallery as $i => $src)
                        <img x-show="active === {{ $i }}" @if($i > 0) x-cloak @endif src="{{ $src }}" alt="{{ $product->name }}" loading="lazy" class="w-full h-full object-cover">
                    @endforeach
                </div>
                @if($gallery->count() > 1)
                    <div class="flex gap-[8px] flex-wrap mt-[10px]">
                        @foreach($gallery as $i => $src)
                            <button class="border-0 p-0 cursor-pointer rounded-[11px] overflow-hidden w-[54px] h-[54px]" type="button" @click="active = {{ $i }}"
                                    :style="{ boxShadow: active === {{ $i }} ? '0 0 0 2px var(--accent1)' : 'var(--raise)' }">
                                <img class="w-full h-full object-cover" src="{{ $src }}" alt="" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            @else
                <div class="rounded-lg border border-tr-border bg-tr-sunken [aspect-ratio:1/1] rounded-[18px] grid place-items-center text-tr-muted"><i class="fas fa-image text-[36px] [opacity:.5]"></i></div>
            @endif
        </div>

        <div class="flex flex-col gap-[16px]">
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-[6px]"><i class="fas fa-circle-info [color:var(--accent1)]"></i> รายละเอียด</div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">หมวดหมู่</span><span>{{ $product->category?->name ?? 'ไม่ระบุ' }}</span></div>
                @if($product->brand)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">แบรนด์</span><span>{{ $product->brand }}</span></div>@endif
                @if($product->shown_compare_at_price)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ราคาก่อนลด</span><span class="tr-num [text-decoration:line-through]">฿{{ number_format((float) $product->shown_compare_at_price, 2) }}</span></div>@endif
                @if((float) $product->cost_price > 0)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ต้นทุน</span><span class="tr-num">฿{{ number_format((float) $product->cost_price, 2) }}</span></div>@endif
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ค่า GP</span><span>0% (ร้านทางการ)</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">PV ต่อชิ้น</span><span class="tr-num">{{ rtrim(rtrim(number_format((float) $product->pv_value, 2), '0'), '.') ?: '0' }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">เงินคืนลูกค้า</span><span class="tr-num">{{ rtrim(rtrim(number_format((float) $product->cashback_percentage, 2), '0'), '.') ?: '0' }}%</span></div>
                @if($product->allow_coin_purchase)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ราคาเป็นเหรียญ</span><span class="tr-num">{{ number_format((float) $product->price_coins) }}</span></div>@endif
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">สร้างเมื่อ</span><span class="tr-num">{{ $product->created_at?->format('d/m/Y H:i') }}</span></div>
            </div>

            <div class="tr-card flex !gap-[10px] !flex-wrap p-5">
                <form method="POST" action="{{ route('admin.official-shop.products.toggle-active', $product) }}">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $product->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i> {{ $product->is_active ? 'ปิดการขาย' : 'เปิดการขาย' }}</button>
                </form>
                <form method="POST" action="{{ route('admin.official-shop.products.toggle-featured', $product) }}">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-sm"><i class="{{ $product->is_featured ? 'far' : 'fas' }} fa-star"></i> {{ $product->is_featured ? 'เลิกแนะนำ' : 'ตั้งเป็นสินค้าแนะนำ' }}</button>
                </form>
                <form method="POST" action="{{ route('admin.official-shop.products.destroy', $product) }}"
                      data-confirm="{{ 'ลบสินค้า "'.$product->name.'" ?' }}" data-confirm-tone="danger">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-sm ![color:var(--tr-danger)]"><i class="fas fa-trash"></i> ลบ</button>
                </form>
            </div>
        </div>
    </div>

    @include('admin.partials.product-options', ['optionEditRoute' => 'admin.official-shop.products.edit'])

    @if($product->short_description || $product->description)
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[8px]"><i class="fas fa-align-left [color:var(--accent1)]"></i> คำอธิบายสินค้า</div>
            @if($product->short_description)<div class="font-semibold text-[13.5px] mb-[8px]">{{ $product->short_description }}</div>@endif
            <div class="text-[13px] [line-height:1.75] whitespace-pre-line [overflow-wrap:anywhere]">{{ $product->description }}</div>
        </div>
    @endif

    <div class="tr-card p-5">
        <div class="text-base font-semibold mb-[10px]"><i class="fas fa-star [color:var(--accent1)]"></i> รีวิวที่อนุมัติแล้ว</div>
        @forelse($reviews as $review)
            <div class="[padding:10px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_18%,transparent)] text-[13px]">
                <strong>{{ $review->user?->name ?? 'ผู้ใช้' }}</strong>
                <span class="[color:var(--tr-warning)]">{{ str_repeat('★', (int) $review->rating) }}</span>
                <span class="tr-num text-[12px] text-tr-muted">{{ $review->created_at?->format('d/m/Y') }}</span>
                @if($review->comment)<div class="mt-[4px] [overflow-wrap:anywhere]">{{ $review->comment }}</div>@endif
            </div>
        @empty
            <div class="text-[13px] text-tr-muted">ยังไม่มีรีวิว</div>
        @endforelse
    </div>
</div>
@endsection
