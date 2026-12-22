@extends('layouts.admin-royal')

@section('title', 'สินค้า Marketplace')

@section('content')
@php
    $tabQuery = array_filter(request()->except(['status', 'page']), 'is_scalar');
    $current = request('status');
    $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.marketplace.products.index', $tabQuery), 'active' => ! $current, 'count' => $stats['total_products'] ?? 0]];
    foreach ([
        'active' => ['ใช้งาน', 'fa-circle-check', $stats['active_products'] ?? 0],
        'inactive' => ['ไม่ใช้งาน', 'fa-circle-pause', ($stats['total_products'] ?? 0) - ($stats['active_products'] ?? 0)],
        'available' => ['มีสินค้า', 'fa-warehouse', $stats['available_products'] ?? 0],
        'out_of_stock' => ['หมดสต็อก', 'fa-triangle-exclamation', $stats['out_of_stock'] ?? 0],
    ] as $key => [$label, $icon, $count]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.marketplace.products.index', $tabQuery + ['status' => $key]), 'active' => $current === $key, 'count' => $count];
    }
@endphp

<x-royal.page-header title="สินค้า Marketplace" icon="fa-boxes-stacked" sub="สินค้าที่ Sync มาจาก Lazada, Shopee, TikTok Shop" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'สินค้าทั้งหมด', 'value' => number_format($stats['total_products'] ?? 0), 'icon' => 'fa-boxes-stacked'],
        ['label' => 'คลิกทั้งหมด', 'value' => number_format($stats['total_clicks'] ?? 0), 'icon' => 'fa-arrow-pointer'],
        ['label' => 'ยอดขาย', 'value' => number_format($stats['total_sales'] ?? 0), 'icon' => 'fa-cart-shopping', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="สถานะสินค้า" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.marketplace.products.index')" search="search" placeholder="ค้นหาชื่อสินค้า SKU" :keep="['status', 'account', 'min_price', 'max_price']">
            <select name="platform" class="tr-select" aria-label="แพลตฟอร์ม">
                <option value="">ทุก Platform</option>
                @foreach($platforms ?? [] as $platform)
                    <option value="{{ $platform->id }}" @selected(request('platform') == $platform->id)>{{ $platform->name }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>สินค้า</th><th>Platform</th><th class="num">ราคา</th><th class="num">สต็อก</th><th class="num">ค่าคอม</th><th class="num">เข้าชม / คลิก / ขาย</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                        <tr>
                            <td data-label="สินค้า">
                                <span class="flex items-center gap-3 min-w-0">
                                    @if($product->main_image_url)
                                        <img src="{{ $product->main_image_url }}" alt="" class="w-12 h-12 rounded-lg object-cover flex-none">
                                    @else
                                        <span class="w-12 h-12 rounded-lg bg-tr-sunken grid place-items-center flex-none"><i class="fas fa-image text-tr-muted" aria-hidden="true"></i></span>
                                    @endif
                                    <a href="{{ route('admin.marketplace.products.show', $product) }}" class="tr-rowlink line-clamp-2" title="{{ $product->name }}">{{ $product->name }}</a>
                                </span>
                            </td>
                            <td data-label="Platform">{{ $product->platform->name ?? '-' }}</td>
                            <td data-label="ราคา" class="num">฿{{ number_format($product->price, 2) }}
                                @if($product->original_price && $product->original_price > $product->price)<span class="sub line-through">฿{{ number_format($product->original_price, 2) }}</span>@endif
                            </td>
                            <td data-label="สต็อก" class="num">{{ number_format($product->stock_quantity ?? 0) }}</td>
                            <td data-label="ค่าคอม" class="num">{{ number_format($product->commission_rate ?? 0, 1) }}%</td>
                            <td data-label="เข้าชม / คลิก / ขาย" class="num">{{ number_format($product->view_count ?? 0) }} / {{ number_format($product->click_count ?? 0) }} / {{ number_format($product->sales_count ?? 0) }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$product->is_active ? 'active' : 'inactive'" /></td>
                            <td class="act">
                                <a href="{{ route('admin.marketplace.products.show', $product) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.marketplace.products.destroy', $product) }}" method="POST" class="inline" data-confirm="ต้องการลบสินค้านี้?" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-outline-danger" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full">
                            <x-royal.empty icon="fa-box" title="ยังไม่มีสินค้า Marketplace" text="Sync สินค้าจาก Lazada, Shopee หรือ TikTok Shop เพื่อแสดงสินค้าในระบบ">
                                <a href="{{ route('admin.marketplace.accounts.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-rotate" aria-hidden="true"></i> ไป Sync สินค้าจากบัญชี Marketplace</a>
                            </x-royal.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $products->links('components.royal.pagination') }}
</div>
@endsection
