@extends('layouts.admin-royal')

@section('title', $softwareProduct->name)

@section('content')
<x-royal.page-header :title="$softwareProduct->name" icon="fa-laptop-code" :sub="$softwareProduct->category?->name" :back="route('admin.software-products.index')">
    <a href="{{ route('admin.software-products.edit', $softwareProduct) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <form action="{{ route('admin.software-products.destroy', $softwareProduct) }}" method="POST"
          data-confirm="คุณแน่ใจหรือไม่ที่จะลบผลิตภัณฑ์นี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start" x-data="{ zoom: null }">
    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        @if($softwareProduct->main_image_url)
            <section class="tr-card overflow-hidden"><img src="{{ $softwareProduct->main_image_url }}" alt="{{ $softwareProduct->name }}" class="w-full h-80 object-cover"></section>
        @endif

        <x-royal.card title="รายละเอียด" icon="fa-file-lines">
            @if($softwareProduct->description)
                <p class="whitespace-pre-line">{{ $softwareProduct->description }}</p>
            @else
                <p class="tr-hint">{{ $softwareProduct->short_description ?: 'ยังไม่มีคำอธิบาย' }}</p>
            @endif
        </x-royal.card>

        @if($softwareProduct->features && count($softwareProduct->features) > 0)
            <x-royal.card title="คุณสมบัติ" icon="fa-list-check">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    @foreach($softwareProduct->features as $feature)
                        <div class="flex items-start gap-3"><i class="fas fa-check mt-1 text-tr-success" aria-hidden="true"></i><span>{{ is_array($feature) ? implode(' ', $feature) : $feature }}</span></div>
                    @endforeach
                </div>
            </x-royal.card>
        @endif

        @if($softwareProduct->gallery_images && count($softwareProduct->gallery_images) > 0)
            <x-royal.card title="แกลเลอรี่" icon="fa-images">
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                    @foreach($softwareProduct->gallery_images as $image)
                        <button type="button" class="aspect-video rounded-xl overflow-hidden bg-tr-sunken" @click="zoom = @js($image)" aria-label="ขยายรูป">
                            <img src="{{ $image }}" alt="รูปในแกลเลอรี่" class="w-full h-full object-cover" loading="lazy">
                        </button>
                    @endforeach
                </div>
            </x-royal.card>
        @endif

        @if($softwareProduct->technical_specs && count($softwareProduct->technical_specs) > 0)
            <x-royal.card title="ข้อมูลทางเทคนิค" icon="fa-microchip">
                <dl class="tr-dl">
                    @foreach($softwareProduct->technical_specs as $key => $value)
                        <div><dt>{{ $key }}</dt><dd>{{ is_array($value) ? implode(', ', $value) : $value }}</dd></div>
                    @endforeach
                </dl>
            </x-royal.card>
        @endif
    </div>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="ราคา" icon="fa-coins">
            <div class="tr-total text-center">
                <span class="tr-hint">{{ $softwareProduct->price_label ?? 'เริ่มต้น' }}</span>
                <b>{{ number_format($softwareProduct->base_price, 0) }}</b>
                <span>{{ $softwareProduct->currency }}</span>
            </div>
            @if($softwareProduct->demo_url || $softwareProduct->documentation_url)
                <div class="mt-3 space-y-2">
                    @if($softwareProduct->demo_url)<a href="{{ $softwareProduct->demo_url }}" target="_blank" rel="noopener" class="tr-btn tr-btn-block"><i class="fas fa-play" aria-hidden="true"></i> ทดลองใช้งาน</a>@endif
                    @if($softwareProduct->documentation_url)<a href="{{ $softwareProduct->documentation_url }}" target="_blank" rel="noopener" class="tr-btn tr-btn-block"><i class="fas fa-book" aria-hidden="true"></i> เอกสารประกอบ</a>@endif
                </div>
            @endif
        </x-royal.card>

        <x-royal.card title="สถานะ" icon="fa-toggle-on">
            <dl class="tr-dl">
                @foreach(['เปิดใช้งาน' => $softwareProduct->is_active, 'แนะนำ' => $softwareProduct->is_featured, 'กำหนดเอง' => $softwareProduct->is_customizable, 'ต้องปรึกษา' => $softwareProduct->requires_consultation] as $label => $on)
                    <div><dt>{{ $label }}</dt><dd><x-royal.status :tone="$on ? 'success' : 'neutral'" :icon="$on ? 'fa-circle-check' : 'fa-circle-minus'" :label="$on ? 'ใช่' : 'ไม่'" /></dd></div>
                @endforeach
            </dl>
        </x-royal.card>

        <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-circle-info">
            <dl class="tr-dl">
                @if($softwareProduct->estimated_delivery_days)<div><dt>ส่งมอบภายใน</dt><dd>{{ $softwareProduct->estimated_delivery_days }} วัน</dd></div>@endif
                <div><dt>Slug</dt><dd>{{ $softwareProduct->slug }}</dd></div>
                @if($softwareProduct->sort_order)<div><dt>ลำดับ</dt><dd>{{ $softwareProduct->sort_order }}</dd></div>@endif
                <div><dt>สร้าง</dt><dd>{{ $softwareProduct->created_at->format('d/m/Y') }}</dd></div>
            </dl>
        </x-royal.card>

        @if($softwareProduct->tags && count($softwareProduct->tags) > 0)
            <x-royal.card title="แท็ก" icon="fa-tags">
                <div class="flex flex-wrap gap-2">
                    @foreach($softwareProduct->tags as $tag)<span class="tr-pill is-info">{{ is_array($tag) ? implode(' ', $tag) : $tag }}</span>@endforeach
                </div>
            </x-royal.card>
        @endif
    </div>

    {{-- ขยายรูป --}}
    <div class="tr-modal" x-show="zoom" x-cloak @click="zoom = null" @keydown.escape.window="zoom = null">
        <img :src="zoom" alt="รูปขยาย" class="max-w-full max-h-[90vh] object-contain rounded-xl">
        <button type="button" class="tr-btn absolute top-4 right-4" aria-label="ปิด" title="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
</div>
@endsection
