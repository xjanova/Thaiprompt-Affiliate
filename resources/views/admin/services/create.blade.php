@extends('layouts.admin-v3')

@section('title', 'เพิ่มบริการใหม่')

@section('content')
<div class="" x-data="serviceForm()">
    {{-- Header --}}
    <div class="mb-6">
        <a href="{{ route('admin.services.index') }}"
           class="inline-flex items-center gap-2 text-tr-muted hover:text-tr-gold-ink transition-colors mb-4">
            <i class="fas fa-arrow-left"></i>
            <span>กลับไปหน้ารายการ</span>
        </a>

        <div class="border border-tr-border rounded-xl p-6 bg-tr-surface">
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-plus-circle mr-3"></i>เพิ่มบริการใหม่
            </h1>
            <p class="mt-2 text-sm text-tr-muted">
                สร้างบริการใหม่สำหรับระบบจองบริการ
            </p>
        </div>
    </div>

    {{-- Grid Layout: Form + Calculator --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Left Column: Form (2/3 width on desktop) --}}
        <div class="lg:col-span-2">
    {{-- Form --}}
    <form action="{{ route('admin.services.store') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="space-y-6">
            {{-- Basic Information --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-info-circle mr-2 text-tr-gold-ink"></i>
                        ข้อมูลพื้นฐาน
                    </h2>
                </div>

                <div class="p-6 space-y-6">
                    {{-- Category --}}
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            หมวดหมู่บริการ <span class="text-tr-danger">*</span>
                        </label>
                        <select name="category_id" required
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <option value="">-- เลือกหมวดหมู่ --</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->icon }} {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Service Name --}}
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            ชื่อบริการ <span class="text-tr-danger">*</span>
                        </label>
                        <input type="text" name="name" value="{{ old('name') }}" required
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface"
                               placeholder="เช่น นวดแผนไทย 60 นาที">
                        @error('name')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Description --}}
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            คำอธิบาย <span class="text-tr-danger">*</span>
                        </label>
                        <textarea name="description" rows="4" required
                                  class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface"
                                  placeholder="รายละเอียดบริการ...">{{ old('description') }}</textarea>
                        @error('description')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Image Upload --}}
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            รูปภาพบริการ
                        </label>
                        <input type="file" name="image" accept="image/*" @change="previewImage($event)"
                               class="block w-full text-sm text-tr-ink file:mr-4 file:py-3 file:px-6 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-tr-raised file:text-tr-gold-ink hover:file:bg-tr-raised file:cursor-pointer cursor-pointer border border-tr-field rounded-xl bg-tr-surface">
                        <div x-show="imagePreview" class="mt-4">
                            <img :src="imagePreview" class="w-32 h-32 object-cover rounded-xl">
                        </div>
                    </div>
                </div>
            </div>

            {{-- Pricing --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-dollar-sign mr-2 text-tr-gold-ink"></i>
                        ราคาและค่าธรรมเนียม
                    </h2>
                </div>

                <div class="p-6 space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- Base Price --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ราคาพื้นฐาน (บาท) <span class="text-tr-danger">*</span>
                            </label>
                            <input type="number" name="base_price" x-model.number="price" value="{{ old('base_price', 1000) }}" required min="0" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            @error('base_price')
                                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Duration --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ระยะเวลา (นาที)
                            </label>
                            <input type="number" name="estimated_duration_minutes" value="{{ old('estimated_duration_minutes', 60) }}" min="15" step="15"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                        </div>

                        {{-- Platform Fee --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-percentage text-tr-info"></i> ค่าแพลตฟอร์ม (%)
                            </label>
                            <input type="number" name="platform_fee_percentage" x-model.number="platformFee" value="{{ old('platform_fee_percentage', 10) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ค่าธรรมเนียมแพลตฟอร์ม (default: 10%)</p>
                        </div>

                        {{-- Provider PV --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-chart-line text-tr-gold-ink"></i> Provider PV (%)
                            </label>
                            <input type="number" name="provider_pv_percentage" x-model.number="providerPv" value="{{ old('provider_pv_percentage', 5) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ค่าการตลาดของ Provider (ส่วนเสริมสำหรับบริการ)</p>
                        </div>

                        {{-- Cashback --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-gift text-tr-success"></i> Cashback (%)
                            </label>
                            <input type="number" name="cashback_percentage" x-model.number="cashback" value="{{ old('cashback_percentage', 0) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">คืนเงินลูกค้า (Provider จ่าย)</p>
                        </div>

                        {{-- VAT --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-receipt text-tr-warning"></i> VAT (%)
                            </label>
                            <input type="number" name="vat_percentage" x-model.number="vat" value="{{ old('vat_percentage', 7) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ภาษีมูลค่าเพิ่ม (default: 7%)</p>
                        </div>

                        {{-- PV Value --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-star text-tr-warning"></i> PV Value (คะแนน)
                            </label>
                            <input type="number" name="pv_value" x-model.number="pvValue" value="{{ old('pv_value', 0) }}" min="0" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">PV สำหรับคำนวณค่าคอมมิชชั่นสายงาน (0 = ไม่มีคอม, หรือใช้ราคาเป็น PV)</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Settings --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-cog mr-2 text-tr-gold-ink"></i>
                        การตั้งค่า
                    </h2>
                </div>

                <div class="p-6 space-y-4">
                    {{-- Require Location --}}
                    <div class="flex items-center justify-between p-4 rounded-xl bg-tr-sunken">
                        <div>
                            <label class="text-sm font-semibold text-tr-ink">
                                ต้องระบุตำแหน่ง GPS
                            </label>
                            <p class="text-xs text-tr-muted mt-1">
                                บังคับให้ลูกค้าระบุตำแหน่งเพื่อคำนวณค่าระยะทาง
                            </p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="requires_location" value="1" {{ old('requires_location', true) ? 'checked' : '' }} class="sr-only peer">
                            <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-navy bg-tr-sunken"></div>
                        </label>
                    </div>

                    {{-- Is Active --}}
                    <div class="flex items-center justify-between p-4 rounded-xl bg-tr-sunken">
                        <div>
                            <label class="text-sm font-semibold text-tr-ink">
                                เปิดใช้งานบริการ
                            </label>
                            <p class="text-xs text-tr-muted mt-1">
                                บริการที่ปิดใช้งานจะไม่แสดงในหน้าเว็บไซต์
                            </p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="sr-only peer">
                            <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Form Actions --}}
            <div class="flex flex-col sm:flex-row items-center gap-4">
                <button type="submit"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl font-semibold transform transition-all duration-200 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-save"></i>
                    <span>บันทึกบริการ</span>
                </button>

                <a href="{{ route('admin.services.index') }}"
                   class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-4 text-tr-ink border border-tr-border rounded-xl font-semibold shadow transition-all duration-200 bg-tr-surface">
                    <i class="fas fa-times"></i>
                    <span>ยกเลิก</span>
                </a>
            </div>
        </div>
    </form>
        </div>
        {{-- End Left Column --}}

        {{-- Right Column: Earnings Calculator (1/3 width on desktop, sticky) --}}
        <div class="lg:col-span-1">
            <div class="lg:sticky lg:top-6">
                <x-earnings-calculator
                    itemType="service"
                    :price="old('base_price', 1000)"
                    :platformFee="old('platform_fee_percentage', 10)"
                    :providerPv="old('provider_pv_percentage', 5)"
                    :cashback="old('cashback_percentage', 0)"
                    :vat="old('vat_percentage', 7)"
                    :pvValue="old('pv_value', 0)"
                    x-bind:price="price"
                    x-bind:platformFee="platformFee"
                    x-bind:providerPv="providerPv"
                    x-bind:cashback="cashback"
                    x-bind:vat="vat"
                    x-bind:pvValue="pvValue"
                />
            </div>
        </div>
        {{-- End Right Column --}}
    </div>
    {{-- End Grid Layout --}}
</div>
@endsection

@push('scripts')
<script>
function serviceForm() {
    return {
        // Image preview
        imagePreview: null,

        // Pricing data (reactive for calculator)
        price: {{ old('base_price', 1000) }},
        platformFee: {{ old('platform_fee_percentage', 10) }},
        providerPv: {{ old('provider_pv_percentage', 5) }},
        cashback: {{ old('cashback_percentage', 0) }},
        vat: {{ old('vat_percentage', 7) }},
        pvValue: {{ old('pv_value', 0) }},

        previewImage(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    this.imagePreview = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        }
    }
}
</script>
@endpush
