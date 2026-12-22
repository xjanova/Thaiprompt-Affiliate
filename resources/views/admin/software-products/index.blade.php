@extends('layouts.admin-royal')

@section('title', 'จัดการผลิตภัณฑ์ซอฟต์แวร์')

@section('content')
<x-royal.page-header title="ผลิตภัณฑ์ซอฟต์แวร์" icon="fa-laptop-code" sub="จัดการและติดตามผลิตภัณฑ์ซอฟต์แวร์ทั้งหมดของคุณ">
    <a href="{{ route('admin.software-categories.index') }}" class="tr-btn"><i class="fas fa-tags" aria-hidden="true"></i> หมวดหมู่</a>
    <a href="{{ route('admin.software-products.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผลิตภัณฑ์ใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-laptop-code'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'แนะนำ', 'value' => number_format($stats['featured']), 'icon' => 'fa-star', 'tone' => 'warning'],
        ['label' => 'กำหนดเอง', 'value' => number_format($stats['customizable']), 'icon' => 'fa-sliders', 'tone' => 'info'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.software-products.index')" search="search" placeholder="ค้นหาผลิตภัณฑ์...">
            <select name="category" class="tr-select" aria-label="หมวดหมู่" onchange="this.form.submit()">
                <option value="">ทุกหมวดหมู่</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
    </section>

    @if($products->count() > 0)
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 md:gap-5">
            @foreach($products as $product)
                <article class="tr-card overflow-hidden flex flex-col">
                    <div class="h-40 bg-tr-sunken flex items-center justify-center">
                        @if($product->main_image_url)
                            <img src="{{ $product->main_image_url }}" alt="{{ $product->name }}" class="w-full h-full object-cover" loading="lazy">
                        @else
                            <i class="fas fa-laptop-code text-4xl text-tr-gold-ink" aria-hidden="true"></i>
                        @endif
                    </div>
                    <div class="p-4 flex-1 flex flex-col gap-2">
                        <div class="flex flex-wrap gap-1.5">
                            <x-royal.status :value="$product->is_active ? 'active' : 'inactive'" />
                            @if($product->is_featured)<span class="tr-pill is-warning"><i class="fas fa-star" aria-hidden="true"></i>แนะนำ</span>@endif
                            @if($product->is_customizable)<span class="tr-pill"><i class="fas fa-sliders" aria-hidden="true"></i>กำหนดเอง</span>@endif
                            @if($product->requires_consultation)<span class="tr-pill is-info"><i class="fas fa-comments" aria-hidden="true"></i>ปรึกษา</span>@endif
                            @if($product->estimated_delivery_days)<span class="tr-pill"><i class="fas fa-clock" aria-hidden="true"></i>{{ $product->estimated_delivery_days }} วัน</span>@endif
                        </div>
                        <h2 class="font-semibold line-clamp-2">{{ $product->name }}</h2>
                        @if($product->category)<p class="tr-hint"><i class="fas fa-tag" aria-hidden="true"></i> {{ $product->category->name }}</p>@endif
                        @if($product->short_description)<p class="tr-hint line-clamp-2">{{ $product->short_description }}</p>@endif
                        <p class="mt-auto"><span class="tr-hint">เริ่มต้น</span> <b class="tr-num text-xl">{{ number_format($product->base_price, 0) }}</b> <span class="tr-hint">{{ $product->currency }}</span></p>
                        <div class="flex gap-2">
                            <a href="{{ route('admin.software-products.show', $product) }}" class="tr-btn tr-btn-sm flex-1"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a>
                            <a href="{{ route('admin.software-products.edit', $product) }}" class="tr-btn tr-btn-sm" aria-label="แก้ไข {{ $product->name }}" title="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                            <form action="{{ route('admin.software-products.destroy', $product) }}" method="POST"
                                  data-confirm="คุณแน่ใจหรือไม่ที่จะลบผลิตภัณฑ์นี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" aria-label="ลบ {{ $product->name }}" title="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        {{ $products->links('components.royal.pagination') }}
    @else
        <section class="tr-card">
            <x-royal.empty icon="fa-laptop-code" :title="request()->filled('search') || request()->filled('category') ? 'ไม่พบผลิตภัณฑ์ตามเงื่อนไข' : 'ยังไม่มีผลิตภัณฑ์'">
                <a href="{{ route('admin.software-products.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผลิตภัณฑ์ใหม่</a>
            </x-royal.empty>
        </section>
    @endif
</div>
@endsection
