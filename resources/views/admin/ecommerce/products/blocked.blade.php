@extends('layouts.admin-royal')

@section('title', 'สินค้าที่ถูกบล็อก')

@php
    $bad = 'var(--tr-danger)';
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
@endphp

@section('content')
<x-royal.page-header title="สินค้าที่ถูกบล็อก" icon="fa-ban" sub="สินค้าที่ถูกระงับการขาย — ปลดบล็อกแล้วร้านต้องเปิดขายเอง">
        <a href="{{ route('admin.ecommerce.products.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> สินค้าทั้งหมด</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))] gap-[14px]">
        <div class="tr-card !p-[16px]">
            <div class="flex items-center gap-[12px]">
                <div class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[42px] h-[42px] text-[17px]" style="background:{{ $bad }};"><i class="fas fa-ban"></i></div>
                <div>
                    <div class="tr-num text-[24px] font-extrabold [line-height:1]">{{ number_format($products->total()) }}</div>
                    <div class="text-[12px] text-tr-muted mt-[3px]">สินค้าถูกบล็อก</div>
                </div>
            </div>
        </div>
    </div>

    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.products.blocked')" search="search" placeholder="ชื่อ SKU หรือเหตุผล">
            <select aria-label="หมวดหมู่" name="category" class="tr-select">
                    <option value="">ทุกหมวดหมู่</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th>ผู้ขาย</th>
                        <th>เหตุผลที่บล็อก</th>
                        <th>บล็อกโดย</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-[10px]">
                                    @if($product->primary_image_url)
                                        <img class="w-[44px] h-[44px] rounded-[11px] object-cover [opacity:.6] flex-none" src="{{ $product->primary_image_url }}" alt="" loading="lazy">
                                    @else
                                        <span class="rounded-lg border border-tr-border bg-tr-sunken w-[44px] h-[44px] rounded-[11px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-bold [text-decoration:line-through] max-w-[240px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->name }}</div>
                                        <div class="text-xs text-tr-muted">SKU: {{ $product->sku ?: '-' }} · <span class="tr-num">฿{{ number_format((float) $product->price, 2) }}</span></div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="ผู้ขาย">{{ $product->seller?->name ?? '-' }}</td>
                            <td class="max-w-[280px] [overflow-wrap:anywhere]" data-label="เหตุผลที่บล็อก" style="color:{{ $bad }};">{{ $product->block_reason ?: 'ไม่ระบุเหตุผล' }}</td>
                            <td class="whitespace-nowrap" data-label="บล็อกโดย">
                                <div>{{ $product->blockedByUser?->name ?? '-' }}</div>
                                <div class="tr-num text-xs text-tr-muted">{{ $product->blocked_at ? $product->blocked_at->format('d/m/Y H:i') : '-' }}</div>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex gap-[6px]">
                                    <a href="{{ route('admin.ecommerce.products.show', $product) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye"></i> ดู</a>
                                    <form method="POST" action="{{ route('admin.ecommerce.products.unblock', $product) }}"
                                          data-confirm="{{ 'ปลดบล็อก "'.$product->name.'" ? ร้านค้าจะได้รับแจ้งเตือน' }}">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-lock-open"></i> ปลดบล็อก</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ไม่มีสินค้าที่ถูกบล็อก" icon="fa-circle-check" /></td></tr>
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
