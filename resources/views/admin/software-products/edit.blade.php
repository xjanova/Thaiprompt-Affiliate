@extends('layouts.admin-v3')

@section('title', 'แก้ไข: ' . $softwareProduct->name)

@push('styles')
<style>
    .feature-item {
        animation: slideIn 0.3s ease-out;
    }
    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(-20px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
</style>
@endpush

@section('content')
<div class="">
    <div class="">

        {{-- Header --}}
        <div class="mb-8">
            <div class="flex items-center gap-4 mb-4">
                <a href="{{ route('admin.software-products.show', $softwareProduct) }}"
                   class="p-2 hover:bg-tr-sunken rounded-lg transition-colors">
                    <svg class="w-6 h-6 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink">
                        แก้ไขผลิตภัณฑ์
                    </h1>
                    <p class="text-tr-muted mt-1">{{ $softwareProduct->name }}</p>
                </div>
            </div>
        </div>

        <form action="{{ route('admin.software-products.update', $softwareProduct) }}" method="POST" x-data="productForm()">
            @csrf
            @method('PUT')

            {{-- Basic Information --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">ข้อมูลพื้นฐาน</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ชื่อผลิตภัณฑ์ <span class="text-tr-danger">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               value="{{ old('name', $softwareProduct->name) }}"
                               required
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            Slug
                        </label>
                        <input type="text"
                               name="slug"
                               value="{{ old('slug', $softwareProduct->slug) }}"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            หมวดหมู่
                        </label>
                        <select name="category_id"
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                            <option value="">ไม่ระบุ</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id', $softwareProduct->category_id) == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            คำอธิบายสั้น
                        </label>
                        <textarea name="short_description"
                                  rows="2"
                                  class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">{{ old('short_description', $softwareProduct->short_description) }}</textarea>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            คำอธิบายแบบเต็ม
                        </label>
                        <textarea name="description"
                                  rows="6"
                                  class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">{{ old('description', $softwareProduct->description) }}</textarea>
                    </div>
                </div>
            </div>

            {{-- Pricing --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">ราคา</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ราคาเริ่มต้น <span class="text-tr-danger">*</span>
                        </label>
                        <input type="number"
                               name="base_price"
                               value="{{ old('base_price', $softwareProduct->base_price) }}"
                               required
                               step="0.01"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            สกุลเงิน
                        </label>
                        <select name="currency"
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                            <option value="THB" {{ old('currency', $softwareProduct->currency) == 'THB' ? 'selected' : '' }}>THB</option>
                            <option value="USD" {{ old('currency', $softwareProduct->currency) == 'USD' ? 'selected' : '' }}>USD</option>
                            <option value="EUR" {{ old('currency', $softwareProduct->currency) == 'EUR' ? 'selected' : '' }}>EUR</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ป้ายราคา
                        </label>
                        <input type="text"
                               name="price_label"
                               value="{{ old('price_label', $softwareProduct->price_label) }}"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>
                </div>
            </div>

            {{-- Images --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">รูปภาพ</h2>
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            รูปภาพหลัก (URL)
                        </label>
                        <input type="url"
                               name="main_image_url"
                               value="{{ old('main_image_url', $softwareProduct->main_image_url) }}"
                               x-model="mainImage"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                        <template x-if="mainImage">
                            <div class="mt-4">
                                <img :src="mainImage" alt="Preview" class="w-full h-48 object-cover rounded-xl">
                            </div>
                        </template>
                    </div>

                    <div x-data="{ galleryImages: {{ json_encode($softwareProduct->gallery_images ?? []) }} }">
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            แกลเลอรี่ (URLs)
                        </label>
                        <template x-for="(img, index) in galleryImages" :key="index">
                            <div class="flex gap-2 mb-2">
                                <input type="url"
                                       :name="'gallery_images[' + index + ']'"
                                       x-model="galleryImages[index]"
                                       class="flex-1 px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                <button type="button"
                                        @click="galleryImages.splice(index, 1)"
                                        class="px-4 py-2 hover:opacity-90 text-white rounded-xl transition-colors bg-tr-danger-fill">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                    </svg>
                                </button>
                            </div>
                        </template>
                        <button type="button"
                                @click="galleryImages.push('')"
                                class="mt-2 px-4 py-2 hover:bg-tr-primary-hover rounded-xl transition-colors bg-tr-primary text-tr-on-primary">
                            + เพิ่มรูปภาพ
                        </button>
                    </div>
                </div>
            </div>

            {{-- Features --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface" x-data="{ features: {{ json_encode($softwareProduct->features ?? []) }} }">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">คุณสมบัติ</h2>
                </div>

                <template x-for="(feature, index) in features" :key="index">
                    <div class="flex gap-2 mb-3 feature-item">
                        <input type="text"
                               :name="'features[' + index + ']'"
                               x-model="features[index]"
                               class="flex-1 px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                        <button type="button"
                                @click="features.splice(index, 1)"
                                class="px-4 py-2 hover:opacity-90 text-white rounded-xl transition-colors bg-tr-danger-fill">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                </template>
                <button type="button"
                        @click="features.push('')"
                        class="mt-2 px-4 py-2 hover:bg-tr-primary-hover rounded-xl transition-colors bg-tr-primary text-tr-on-primary">
                    + เพิ่มคุณสมบัติ
                </button>
            </div>

            {{-- Additional Information --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">ข้อมูลเพิ่มเติม</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            URL สาธิต
                        </label>
                        <input type="url"
                               name="demo_url"
                               value="{{ old('demo_url', $softwareProduct->demo_url) }}"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            URL เอกสาร
                        </label>
                        <input type="url"
                               name="documentation_url"
                               value="{{ old('documentation_url', $softwareProduct->documentation_url) }}"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ระยะเวลาส่งมอบ (วัน)
                        </label>
                        <input type="number"
                               name="estimated_delivery_days"
                               value="{{ old('estimated_delivery_days', $softwareProduct->estimated_delivery_days) }}"
                               min="0"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ลำดับการแสดง
                        </label>
                        <input type="number"
                               name="sort_order"
                               value="{{ old('sort_order', $softwareProduct->sort_order) }}"
                               min="0"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    </div>
                </div>
            </div>

            {{-- Options --}}
            <div class="rounded-xl p-8 mb-6 bg-tr-surface">
                <div class="flex items-center gap-3 mb-6">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-tr-ink">ตัวเลือก</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="flex items-center gap-3 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $softwareProduct->is_active) ? 'checked' : '' }} class="w-5 h-5 text-tr-info rounded focus:ring-tr-gold-line">
                        <span class="text-tr-ink font-medium">เปิดใช้งาน</span>
                    </label>

                    <label class="flex items-center gap-3 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $softwareProduct->is_featured) ? 'checked' : '' }} class="w-5 h-5 text-tr-gold-ink rounded focus:ring-tr-gold-line">
                        <span class="text-tr-ink font-medium">แนะนำ</span>
                    </label>

                    <label class="flex items-center gap-3 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        <input type="checkbox" name="is_customizable" value="1" {{ old('is_customizable', $softwareProduct->is_customizable) ? 'checked' : '' }} class="w-5 h-5 text-tr-warning rounded focus:ring-tr-gold-line">
                        <span class="text-tr-ink font-medium">กำหนดเองได้</span>
                    </label>

                    <label class="flex items-center gap-3 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        <input type="checkbox" name="requires_consultation" value="1" {{ old('requires_consultation', $softwareProduct->requires_consultation) ? 'checked' : '' }} class="w-5 h-5 text-tr-info rounded focus:ring-tr-gold-line">
                        <span class="text-tr-ink font-medium">ต้องการคำปรึกษา</span>
                    </label>
                </div>
            </div>

            {{-- Submit Buttons --}}
            <div class="flex gap-4">
                <button type="submit"
                        class="flex-1 px-8 py-4 font-bold rounded-xl transition-all duration-300 transform bg-tr-primary text-tr-on-primary">
                    <svg class="w-5 h-5 inline-block mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    บันทึกการเปลี่ยนแปลง
                </button>
                <a href="{{ route('admin.software-products.show', $softwareProduct) }}"
                   class="px-8 py-4 hover:bg-tr-sunken text-tr-ink font-bold rounded-xl transition-colors bg-tr-border">
                    ยกเลิก
                </a>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function productForm() {
    return {
        mainImage: '{{ $softwareProduct->main_image_url }}',
    }
}
</script>
@endpush
@endsection
