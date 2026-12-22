@extends('layouts.admin-v3')

@section('title', $softwareProduct->name)

@section('content')
<div class="">
    <div class="">

        {{-- Header --}}
        <div class="mb-8">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-4">
                    <a href="{{ route('admin.software-products.index') }}"
                       class="p-2 hover:bg-tr-sunken rounded-lg transition-colors">
                        <svg class="w-6 h-6 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                        </svg>
                    </a>
                    <div>
                        <h1 class="text-2xl font-bold text-tr-ink">
                            {{ $softwareProduct->name }}
                        </h1>
                        <p class="text-tr-muted mt-1">
                            @if($softwareProduct->category)
                                <span class="text-tr-info font-medium">{{ $softwareProduct->category->name }}</span>
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex gap-3">
                    <a href="{{ route('admin.software-products.edit', $softwareProduct) }}"
                       class="inline-flex items-center gap-2 px-6 py-3 hover:bg-tr-primary-hover font-semibold rounded-xl transition-all duration-300 bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                        แก้ไข
                    </a>
                    <form action="{{ route('admin.software-products.destroy', $softwareProduct) }}" method="POST" class="inline" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะลบผลิตภัณฑ์นี้?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-6 py-3 hover:opacity-90 text-white font-semibold rounded-xl transition-all duration-300 bg-tr-danger-fill">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            ลบ
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Main Content --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Hero Image --}}
                @if($softwareProduct->main_image_url)
                <div class="rounded-xl overflow-hidden bg-tr-surface">
                    <img src="{{ $softwareProduct->main_image_url }}"
                         alt="{{ $softwareProduct->name }}"
                         class="w-full h-96 object-cover">
                </div>
                @endif

                {{-- Description --}}
                @if($softwareProduct->description)
                <div class="rounded-xl p-8 bg-tr-surface">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="p-2 rounded-xl bg-tr-navy">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                        </div>
                        <h2 class="text-2xl font-bold text-tr-ink">รายละเอียด</h2>
                    </div>
                    <div class="prose dark:prose-invert max-w-none text-tr-ink">
                        {!! nl2br(e($softwareProduct->description)) !!}
                    </div>
                </div>
                @endif

                {{-- Features --}}
                @if($softwareProduct->features && count($softwareProduct->features) > 0)
                <div class="rounded-xl p-8 bg-tr-surface">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="p-2 rounded-xl bg-tr-navy">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <h2 class="text-2xl font-bold text-tr-ink">คุณสมบัติ</h2>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach($softwareProduct->features as $feature)
                        <div class="flex items-start gap-3 p-4 rounded-xl bg-tr-info-soft">
                            <svg class="w-6 h-6 text-tr-info flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            <span class="text-tr-ink">{{ $feature }}</span>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- Gallery --}}
                @if($softwareProduct->gallery_images && count($softwareProduct->gallery_images) > 0)
                <div class="rounded-xl p-8 bg-tr-surface">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="p-2 rounded-xl bg-tr-navy">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <h2 class="text-2xl font-bold text-tr-ink">แกลเลอรี่</h2>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        @foreach($softwareProduct->gallery_images as $image)
                        <div class="group relative aspect-video rounded-xl overflow-hidden cursor-pointer transition-shadow bg-tr-sunken"
                             onclick="openImageModal('{{ $image }}')">
                            <img src="{{ $image }}"
                                 alt="Gallery"
                                 class="w-full h-full object-cover transition-transform duration-300">
                            <div class="bg-black/0 absolute inset-0 group-hover:bg-tr-sunken transition-colors flex items-center justify-center">
                                <svg class="w-12 h-12 text-tr-ink opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"></path>
                                </svg>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- Technical Specs --}}
                @if($softwareProduct->technical_specs && count($softwareProduct->technical_specs) > 0)
                <div class="rounded-xl p-8 bg-tr-surface">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="p-2 rounded-xl bg-tr-navy">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"></path>
                            </svg>
                        </div>
                        <h2 class="text-2xl font-bold text-tr-ink">ข้อมูลทางเทคนิค</h2>
                    </div>
                    <div class="space-y-3">
                        @foreach($softwareProduct->technical_specs as $key => $value)
                        <div class="flex items-center justify-between p-4 rounded-xl bg-tr-sunken">
                            <span class="text-tr-muted font-medium">{{ $key }}</span>
                            <span class="text-tr-ink font-semibold">{{ $value }}</span>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                {{-- Pricing Card --}}
                <div class="rounded-xl p-8 text-white bg-tr-navy">
                    <div class="text-center">
                        <p class="text-white/85 text-sm font-medium mb-2">{{ $softwareProduct->price_label ?? 'เริ่มต้น' }}</p>
                        <div class="text-5xl font-bold mb-1">
                            {{ number_format($softwareProduct->base_price, 0) }}
                        </div>
                        <p class="text-white/85 text-lg">{{ $softwareProduct->currency }}</p>
                    </div>

                    @if($softwareProduct->demo_url || $softwareProduct->documentation_url)
                    <div class="mt-6 space-y-3">
                        @if($softwareProduct->demo_url)
                        <a href="{{ $softwareProduct->demo_url }}"
                           target="_blank"
                           class="block w-full px-6 py-3 text-tr-info font-semibold rounded-xl text-center hover:bg-tr-info-soft transition-colors bg-tr-surface">
                            ทดลองใช้งาน
                        </a>
                        @endif
                        @if($softwareProduct->documentation_url)
                        <a href="{{ $softwareProduct->documentation_url }}"
                           target="_blank"
                           class="block w-full px-6 py-3 text-white font-semibold rounded-xl text-center hover:bg-white/20 transition-colors bg-white/15">
                            เอกสารประกอบ
                        </a>
                        @endif
                    </div>
                    @endif
                </div>

                {{-- Status Card --}}
                <div class="rounded-xl p-6 bg-tr-surface">
                    <h3 class="text-lg font-bold text-tr-ink mb-4">สถานะ</h3>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-tr-muted">เปิดใช้งาน</span>
                            @if($softwareProduct->is_active)
                            <span class="px-3 py-1 text-tr-success text-sm font-semibold rounded-full bg-tr-success-soft">
                                ใช่
                            </span>
                            @else
                            <span class="px-3 py-1 text-tr-ink text-sm font-semibold rounded-full bg-tr-sunken">
                                ไม่
                            </span>
                            @endif
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-tr-muted">แนะนำ</span>
                            @if($softwareProduct->is_featured)
                            <span class="px-3 py-1 text-tr-gold-ink text-sm font-semibold rounded-full bg-tr-raised">
                                ใช่
                            </span>
                            @else
                            <span class="px-3 py-1 text-tr-ink text-sm font-semibold rounded-full bg-tr-sunken">
                                ไม่
                            </span>
                            @endif
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-tr-muted">กำหนดเอง</span>
                            @if($softwareProduct->is_customizable)
                            <span class="px-3 py-1 text-tr-warning text-sm font-semibold rounded-full bg-tr-warning-soft">
                                ใช่
                            </span>
                            @else
                            <span class="px-3 py-1 text-tr-ink text-sm font-semibold rounded-full bg-tr-sunken">
                                ไม่
                            </span>
                            @endif
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-tr-muted">ต้องปรึกษา</span>
                            @if($softwareProduct->requires_consultation)
                            <span class="px-3 py-1 text-tr-info text-sm font-semibold rounded-full bg-tr-info-soft">
                                ใช่
                            </span>
                            @else
                            <span class="px-3 py-1 text-tr-ink text-sm font-semibold rounded-full bg-tr-sunken">
                                ไม่
                            </span>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Meta Info --}}
                <div class="rounded-xl p-6 bg-tr-surface">
                    <h3 class="text-lg font-bold text-tr-ink mb-4">ข้อมูลเพิ่มเติม</h3>
                    <div class="space-y-3 text-sm">
                        @if($softwareProduct->estimated_delivery_days)
                        <div class="flex items-center gap-2 text-tr-muted">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span>ส่งมอบภายใน {{ $softwareProduct->estimated_delivery_days }} วัน</span>
                        </div>
                        @endif

                        <div class="flex items-center gap-2 text-tr-muted">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span>Slug: {{ $softwareProduct->slug }}</span>
                        </div>

                        @if($softwareProduct->sort_order)
                        <div class="flex items-center gap-2 text-tr-muted">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"></path>
                            </svg>
                            <span>ลำดับ: {{ $softwareProduct->sort_order }}</span>
                        </div>
                        @endif

                        <div class="flex items-center gap-2 text-tr-muted">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            <span>สร้าง: {{ $softwareProduct->created_at->format('d/m/Y') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Tags --}}
                @if($softwareProduct->tags && count($softwareProduct->tags) > 0)
                <div class="rounded-xl p-6 bg-tr-surface">
                    <h3 class="text-lg font-bold text-tr-ink mb-4">แท็ก</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach($softwareProduct->tags as $tag)
                        <span class="px-3 py-1 text-tr-info text-sm rounded-full bg-tr-info-soft">
                            {{ $tag }}
                        </span>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Image Modal --}}
<div id="imageModal" class="bg-black/90 hidden fixed inset-0 backdrop-blur-sm z-50 flex items-center justify-center p-4" onclick="closeImageModal()">
    <div class="max-w-6xl max-h-full">
        <img id="modalImage" src="" alt="Preview" class="max-w-full max-h-[90vh] object-contain rounded-xl">
    </div>
    <button onclick="closeImageModal()" class="absolute top-4 right-4 p-2 hover:bg-tr-sunken rounded-full transition-colors bg-tr-sunken">
        <svg class="w-8 h-8 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
        </svg>
    </button>
</div>

@push('scripts')
<script>
function openImageModal(src) {
    document.getElementById('modalImage').src = src;
    document.getElementById('imageModal').classList.remove('hidden');
}

function closeImageModal() {
    document.getElementById('imageModal').classList.add('hidden');
}
</script>
@endpush
@endsection
