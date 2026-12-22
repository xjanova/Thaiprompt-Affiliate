@extends('layouts.admin-v3')

@section('title', 'แก้ไขบริการ')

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
                <i class="fas fa-edit mr-3"></i>แก้ไขบริการ
            </h1>
            <p class="mt-2 text-sm text-tr-muted">
                แก้ไขข้อมูลบริการ "{{ $service->name }}"
            </p>
        </div>
    </div>

    {{-- Provider Information Card --}}
    <div class="border border-tr-border rounded-xl p-6 mb-6 bg-tr-surface">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0">
                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                    {{ substr($service->provider->name ?? 'N', 0, 1) }}
                </div>
            </div>
            <div class="flex-1">
                <h3 class="text-lg font-bold text-tr-ink mb-1">
                    ข้อมูลผู้ให้บริการ (Provider)
                </h3>
                <div class="space-y-2 text-sm">
                    <div class="flex items-center gap-2 text-tr-ink">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        <span><strong>ชื่อ:</strong> {{ $service->provider->name ?? 'N/A' }}</span>
                    </div>
                    <div class="flex items-center gap-2 text-tr-ink">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        <span><strong>Email:</strong> {{ $service->provider->email ?? 'N/A' }}</span>
                    </div>
                    <div class="flex items-center gap-2 text-tr-ink">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                        </svg>
                        <span><strong>Provider ID:</strong> #{{ $service->provider_id }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Block Status Alert (ถ้าถูกบล็อก) --}}
    @if($service->is_blocked)
    <div class="border border-tr-danger rounded-xl p-6 mb-6 bg-tr-danger-soft">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0">
                <svg class="w-12 h-12 text-tr-danger" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
            </div>
            <div class="flex-1">
                <h3 class="text-lg font-bold text-tr-danger mb-2">
                    ⚠️ บริการนี้ถูกบล็อกแล้ว
                </h3>
                <div class="space-y-2 text-sm text-tr-danger">
                    <p><strong>เหตุผล:</strong> {{ $service->block_reason }}</p>
                    <p><strong>บล็อกเมื่อ:</strong> {{ $service->blocked_at?->format('d/m/Y H:i') ?? 'N/A' }}</p>
                    <p><strong>บล็อกโดย:</strong> {{ $service->blockedByUser->name ?? 'N/A' }}</p>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Grid Layout: Form + Calculator --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Left Column: Form (2/3 width on desktop) --}}
        <div class="lg:col-span-2">
    {{-- Form --}}
    <form action="{{ route('admin.services.update', $service) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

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
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id', $service->category_id) == $category->id ? 'selected' : '' }}>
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
                        <input type="text" name="name" value="{{ old('name', $service->name) }}" required
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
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
                                  class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">{{ old('description', $service->description) }}</textarea>
                        @error('description')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Current Image --}}
                    @if($service->image_path)
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-tr-ink mb-2">รูปปัจจุบัน</label>
                            <img src="{{ asset('storage/' . $service->image_path) }}" class="w-32 h-32 object-cover rounded-xl border-2 border-tr-gold-line">
                        </div>
                    @endif

                    {{-- Image Upload --}}
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-2">
                            อัพโหลดรูปใหม่ (ถ้าต้องการเปลี่ยน)
                        </label>
                        <input type="file" name="image" accept="image/*" @change="previewImage($event)"
                               class="block w-full text-sm text-tr-ink file:mr-4 file:py-3 file:px-6 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-tr-raised file:text-tr-gold-ink hover:file:bg-tr-raised file:cursor-pointer cursor-pointer border border-tr-field rounded-xl bg-tr-surface">
                        <div x-show="imagePreview" class="mt-4">
                            <img :src="imagePreview" class="w-32 h-32 object-cover rounded-xl border-2 border-tr-gold-line">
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
                            <input type="number" name="base_price" x-model.number="price" value="{{ old('base_price', $service->base_price) }}" required min="0" step="0.01"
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
                            <input type="number" name="estimated_duration_minutes" value="{{ old('estimated_duration_minutes', $service->estimated_duration_minutes) }}" min="15" step="15"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                        </div>

                        {{-- Platform Fee --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-percentage text-tr-info"></i> ค่าแพลตฟอร์ม (%)
                            </label>
                            <input type="number" name="platform_fee_percentage" x-model.number="platformFee" value="{{ old('platform_fee_percentage', $service->platform_fee_percentage ?? 10) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ค่าธรรมเนียมแพลตฟอร์ม (default: 10%)</p>
                        </div>

                        {{-- Provider PV --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-chart-line text-tr-gold-ink"></i> Provider PV (%)
                            </label>
                            <input type="number" name="provider_pv_percentage" x-model.number="providerPv" value="{{ old('provider_pv_percentage', $service->provider_pv_percentage ?? 5) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ค่าการตลาดของ Provider (ส่วนเสริมสำหรับบริการ)</p>
                        </div>

                        {{-- Cashback --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-gift text-tr-success"></i> Cashback (%)
                            </label>
                            <input type="number" name="cashback_percentage" x-model.number="cashback" value="{{ old('cashback_percentage', $service->cashback_percentage ?? 0) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">คืนเงินลูกค้า (Provider จ่าย)</p>
                        </div>

                        {{-- VAT --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-receipt text-tr-warning"></i> VAT (%)
                            </label>
                            <input type="number" name="vat_percentage" x-model.number="vat" value="{{ old('vat_percentage', $service->vat_percentage ?? 7) }}" min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line text-tr-ink bg-tr-surface">
                            <p class="mt-1 text-xs text-tr-muted">ภาษีมูลค่าเพิ่ม (default: 7%)</p>
                        </div>

                        {{-- PV Value --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-star text-tr-warning"></i> PV Value (คะแนน)
                            </label>
                            <input type="number" name="pv_value" x-model.number="pvValue" value="{{ old('pv_value', $service->pv_value ?? 0) }}" min="0" step="0.01"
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
                            <input type="checkbox" name="requires_location" value="1" {{ old('requires_location', $service->requires_location) ? 'checked' : '' }} class="sr-only peer">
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
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $service->is_active) ? 'checked' : '' }} class="sr-only peer">
                            <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                        </label>
                    </div>

                    {{-- Stats (Read-only) --}}
                    <div class="p-4 border border-tr-info rounded-xl bg-tr-info-soft">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-chart-bar text-tr-info text-xl mt-1"></i>
                            <div class="flex-1">
                                <h4 class="text-sm font-semibold text-tr-info mb-2">สถิติการใช้งาน</h4>
                                <div class="grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <span class="text-tr-info">การจอง:</span>
                                        <span class="font-semibold text-tr-info ml-1">{{ $service->bookings_count ?? 0 }}</span>
                                    </div>
                                    <div>
                                        <span class="text-tr-info">คะแนน:</span>
                                        <span class="font-semibold text-tr-info ml-1">{{ number_format($service->average_rating ?? 0, 1) }} / 5</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Block/Unblock Section --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-lock mr-2 text-tr-danger"></i>
                        การจัดการสถานะบริการ (Admin)
                    </h2>
                </div>

                <div class="p-6">
                    @if($service->is_blocked)
                        {{-- Unblock Button --}}
                        <form action="{{ route('admin.services.unblock', $service) }}" method="POST"
                              onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการปลดบล็อกบริการนี้?')">
                            @csrf
                            <button type="submit"
                                    class="w-full px-6 py-3 text-white font-bold rounded-xl transition-all duration-200 inline-flex items-center justify-center gap-2 bg-tr-success-fill">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                                </svg>
                                ปลดบล็อกบริการ
                            </button>
                        </form>
                    @else
                        {{-- Block Button with Modal --}}
                        <div x-data="{ showBlockModal: false }">
                            <button @click="showBlockModal = true"
                                    type="button"
                                    class="w-full px-6 py-3 text-white font-bold rounded-xl transition-all duration-200 inline-flex items-center justify-center gap-2 bg-tr-danger-fill">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                </svg>
                                บล็อกบริการนี้
                            </button>

                            {{-- Block Modal --}}
                            <div x-show="showBlockModal"
                                 x-transition:enter="transition ease-out duration-300"
                                 x-transition:enter-start="opacity-0"
                                 x-transition:enter-end="opacity-100"
                                 x-transition:leave="transition ease-in duration-200"
                                 x-transition:leave-start="opacity-100"
                                 x-transition:leave-end="opacity-0"
                                 class="fixed inset-0 z-50 overflow-y-auto"
                                 style="display: none;">

                                {{-- Backdrop --}}
                                <div class="bg-black/50 fixed inset-0 backdrop-blur-sm" @click="showBlockModal = false"></div>

                                {{-- Modal Content --}}
                                <div class="flex min-h-screen items-center justify-center p-4">
                                    <div class="relative w-full max-w-lg rounded-xl p-6 bg-tr-surface"
                                         @click.away="showBlockModal = false">

                                        <h3 class="text-2xl font-bold text-tr-ink mb-4">
                                            🚫 บล็อกบริการ
                                        </h3>

                                        <p class="text-tr-muted mb-4">
                                            กรุณาระบุเหตุผลในการบล็อกบริการนี้ ระบบจะส่งการแจ้งเตือนให้ผู้ให้บริการทราบทันที
                                        </p>

                                        <form action="{{ route('admin.services.block', $service) }}" method="POST">
                                            @csrf

                                            <div class="mb-4">
                                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                                    เหตุผล <span class="text-tr-danger">*</span>
                                                </label>
                                                <textarea name="block_reason"
                                                          required
                                                          rows="4"
                                                          class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:border-tr-danger focus:ring-2 focus:ring-tr-gold-line transition-all"
                                                          placeholder="เช่น: ข้อมูลไม่ถูกต้อง, บริการไม่เหมาะสม, ละเมิดข้อกำหนด..."></textarea>
                                            </div>

                                            <div class="flex gap-3">
                                                <button type="button"
                                                        @click="showBlockModal = false"
                                                        class="flex-1 px-4 py-2 text-tr-ink rounded-xl hover:bg-tr-sunken transition-colors bg-tr-sunken">
                                                    ยกเลิก
                                                </button>
                                                <button type="submit"
                                                        class="flex-1 px-4 py-2 text-white font-bold rounded-xl transition-all bg-tr-danger-fill">
                                                    ยืนยันการบล็อก
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <p class="mt-3 text-xs text-tr-muted">
                        ⚠️ <strong>หมายเหตุ:</strong> เมื่อบล็อกบริการ ระบบจะปิดการแสดงบริการอัตโนมัติและแจ้งเตือนผู้ให้บริการทันที
                    </p>
                </div>
            </div>

            {{-- Form Actions --}}
            <div class="flex flex-col sm:flex-row items-center gap-4">
                <button type="submit"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl font-semibold transform transition-all duration-200 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-save"></i>
                    <span>บันทึกการเปลี่ยนแปลง</span>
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
                    :price="old('base_price', $service->base_price)"
                    :platformFee="old('platform_fee_percentage', $service->platform_fee_percentage ?? 10)"
                    :providerPv="old('provider_pv_percentage', $service->provider_pv_percentage ?? 5)"
                    :cashback="old('cashback_percentage', $service->cashback_percentage ?? 0)"
                    :vat="old('vat_percentage', $service->vat_percentage ?? 7)"
                    :pvValue="old('pv_value', $service->pv_value ?? 0)"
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
        price: {{ old('base_price', $service->base_price) }},
        platformFee: {{ old('platform_fee_percentage', $service->platform_fee_percentage ?? 10) }},
        providerPv: {{ old('provider_pv_percentage', $service->provider_pv_percentage ?? 5) }},
        cashback: {{ old('cashback_percentage', $service->cashback_percentage ?? 0) }},
        vat: {{ old('vat_percentage', $service->vat_percentage ?? 7) }},
        pvValue: {{ old('pv_value', $service->pv_value ?? 0) }},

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
