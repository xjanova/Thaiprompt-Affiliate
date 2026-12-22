@extends('layouts.admin-v3')

@section('content')
<div class="">
    <!-- Gradient Header -->
    <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
        <div class="bg-black/10 absolute inset-0"></div>
        <div class="relative">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                        <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2" data-translate>รายละเอียดห้องพัก</h1>
                        <p class="text-white/85">{{ $room->name }}</p>
                        <p class="text-white/85 text-sm">{{ $hotel->name }}</p>
                    </div>
                </div>

                <!-- Language Switcher -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open"
                            class="px-4 py-2 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                        <span class="mr-2">🇹🇭</span>
                        <span data-translate>ภาษา</span>
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="open"
                         @click.away="open = false"
                         x-transition
                         class="absolute right-0 mt-2 w-48 rounded-xl shadow-xl py-2 z-50 bg-tr-surface">
                        <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                            <span class="mr-2">🇹🇭</span>
                            <span>ไทย</span>
                        </a>
                        <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                            <span class="mr-2">🇬🇧</span>
                            <span>English</span>
                        </a>
                        <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                            <span class="mr-2">🇨🇳</span>
                            <span>中文</span>
                        </a>
                        <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                            <span class="mr-2">🇯🇵</span>
                            <span>日本語</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="flex space-x-3">
                <a href="{{ route('admin.hotels.rooms.index', $hotel->id) }}"
                   class="px-6 py-3 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span data-translate>กลับ</span>
                </a>
                <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}"
                   class="px-6 py-3 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                    <span data-translate>แก้ไข</span>
                </a>
                <a href="{{ route('admin.hotels.rooms.availability', [$hotel->id, $room->id]) }}"
                   class="px-6 py-3 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span data-translate>จัดการปฏิทิน</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-2">
                <p class="text-white/85 text-sm" data-translate>จำนวนห้องทั้งหมด</p>
                <svg class="w-8 h-8 text-white/85" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
            </div>
            <p class="text-3xl font-bold">{{ $room->total_rooms }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-2">
                <p class="text-white/85 text-sm" data-translate>ห้องว่าง</p>
                <svg class="w-8 h-8 text-white/85" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <p class="text-3xl font-bold">{{ $room->available_rooms ?? $room->total_rooms }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-2">
                <p class="text-white/85 text-sm" data-translate>ราคา/คืน</p>
                <svg class="w-8 h-8 text-white/85" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <p class="text-3xl font-bold">฿{{ number_format($room->base_price) }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-2">
                <p class="text-white/85 text-sm" data-translate>ผู้เข้าพักสูงสุด</p>
                <svg class="w-8 h-8 text-white/85" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
            <p class="text-3xl font-bold">{{ $room->max_adults + $room->max_children }}</p>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Left Column (2/3) -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Room Images -->
            @if($room->main_image_url || ($room->images && count($room->images) > 0))
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-2xl font-bold text-tr-ink flex items-center">
                        <svg class="w-6 h-6 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span data-translate>รูปภาพห้องพัก</span>
                    </h2>
                </div>
                <div class="p-6">
                    @if($room->main_image_url)
                    <div class="mb-4">
                        <img src="{{ $room->main_image_url }}" alt="{{ $room->name }}" class="w-full h-96 object-cover rounded-xl">
                    </div>
                    @endif
                    @if($room->images && count($room->images) > 0)
                    <div class="grid grid-cols-4 gap-4">
                        @foreach($room->images as $image)
                        <img src="{{ $image }}" alt="Room image" class="w-full h-24 object-cover rounded-lg transition cursor-pointer">
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
            @endif

            <!-- Room Information -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-2xl font-bold text-tr-ink flex items-center">
                        <svg class="w-6 h-6 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>ข้อมูลห้องพัก</span>
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 gap-6">
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ชื่อห้อง</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $room->name }}</p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ขนาดห้อง</p>
                            <p class="text-lg font-semibold text-tr-ink">
                                @if($room->size_sqm)
                                    {{ $room->size_sqm }} <span data-translate>ตร.ม.</span>
                                @else
                                    -
                                @endif
                            </p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ผู้ใหญ่สูงสุด</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $room->max_adults }} <span data-translate>คน</span></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>เด็กสูงสุด</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $room->max_children }} <span data-translate>คน</span></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ราคาปกติ</p>
                            <p class="text-lg font-semibold text-tr-info">฿{{ number_format($room->base_price) }}</p>
                        </div>
                        @if($room->weekend_price)
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ราคาวันหยุด</p>
                            <p class="text-lg font-semibold text-tr-info">฿{{ number_format($room->weekend_price) }}</p>
                        </div>
                        @endif
                        @if($room->view_type)
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ประเภทวิว</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ ucfirst($room->view_type) }}</p>
                        </div>
                        @endif
                        @if($room->bed_type)
                        <div class="space-y-1">
                            <p class="text-sm text-tr-muted" data-translate>ประเภทเตียง</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $room->bed_type }}</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Description -->
            @if($room->description)
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-2xl font-bold text-tr-ink flex items-center">
                        <svg class="w-6 h-6 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span data-translate>คำอธิบาย</span>
                    </h2>
                </div>
                <div class="p-6">
                    <p class="text-tr-ink leading-relaxed">{{ $room->description }}</p>
                </div>
            </div>
            @endif

            <!-- Amenities -->
            @if($room->amenities && count($room->amenities) > 0)
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-2xl font-bold text-tr-ink flex items-center">
                        <svg class="w-6 h-6 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                        </svg>
                        <span data-translate>สิ่งอำนวยความสะดวก</span>
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        @foreach($room->amenities as $amenity)
                        <div class="flex items-center space-x-2">
                            <svg class="w-5 h-5 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            <span class="text-tr-ink">{{ $amenity }}</span>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @endif
        </div>

        <!-- Right Column (1/3) -->
        <div class="lg:col-span-1 space-y-6">
            <!-- Status Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h3 class="text-xl font-bold text-tr-ink flex items-center">
                        <svg class="w-5 h-5 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>สถานะ</span>
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>สถานะห้อง</span>
                        @if($room->is_active)
                        <span class="px-3 py-1 text-tr-success rounded-full text-sm font-semibold bg-tr-success-soft" data-translate>เปิดใช้งาน</span>
                        @else
                        <span class="px-3 py-1 text-tr-danger rounded-full text-sm font-semibold bg-tr-danger-soft" data-translate>ปิดใช้งาน</span>
                        @endif
                    </div>
                    @if($room->is_popular)
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>ห้องยอดนิยม</span>
                        <span class="px-3 py-1 text-tr-warning rounded-full text-sm font-semibold bg-tr-warning-soft">⭐</span>
                    </div>
                    @endif
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>จำนวนห้องทั้งหมด</span>
                        <span class="text-tr-ink font-semibold">{{ $room->total_rooms }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>ห้องที่ว่าง</span>
                        <span class="text-tr-ink font-semibold">{{ $room->available_rooms ?? $room->total_rooms }}</span>
                    </div>
                </div>
            </div>

            <!-- Pricing Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h3 class="text-xl font-bold text-tr-ink flex items-center">
                        <svg class="w-5 h-5 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>ราคา</span>
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>ราคาปกติ/คืน</span>
                        <span class="text-tr-info font-bold text-xl">฿{{ number_format($room->base_price) }}</span>
                    </div>
                    @if($room->weekend_price)
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>ราคาวันหยุด/คืน</span>
                        <span class="text-tr-info font-bold text-xl">฿{{ number_format($room->weekend_price) }}</span>
                    </div>
                    @endif
                    @if($room->special_price)
                    <div class="flex items-center justify-between">
                        <span class="text-tr-muted" data-translate>ราคาพิเศษ</span>
                        <span class="text-tr-success font-bold text-xl">฿{{ number_format($room->special_price) }}</span>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Actions Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h3 class="text-xl font-bold text-tr-ink flex items-center">
                        <svg class="w-5 h-5 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                        </svg>
                        <span data-translate>การจัดการ</span>
                    </h3>
                </div>
                <div class="p-6 space-y-3">
                    <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}"
                       class="w-full flex items-center justify-center px-4 py-3 hover:bg-tr-primary-hover rounded-xl transition font-semibold bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                        <span data-translate>แก้ไขข้อมูล</span>
                    </a>
                    <a href="{{ route('admin.hotels.rooms.availability', [$hotel->id, $room->id]) }}"
                       class="w-full flex items-center justify-center px-4 py-3 hover:opacity-90 text-white rounded-xl transition font-semibold bg-tr-success-fill">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span data-translate>จัดการปฏิทิน</span>
                    </a>
                    <button onclick="deleteRoom()"
                            class="w-full flex items-center justify-center px-4 py-3 hover:opacity-90 text-white rounded-xl transition font-semibold bg-tr-danger-fill">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span data-translate>ลบห้องพัก</span>
                    </button>
                </div>
            </div>

            <!-- Timestamps -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h3 class="text-xl font-bold text-tr-ink flex items-center">
                        <svg class="w-5 h-5 mr-2 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>ข้อมูลเวลา</span>
                    </h3>
                </div>
                <div class="p-6 space-y-3">
                    <div>
                        <p class="text-sm text-tr-muted" data-translate>สร้างเมื่อ</p>
                        <p class="text-tr-ink font-medium">{{ $room->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted" data-translate>อัพเดทล่าสุด</p>
                        <p class="text-tr-ink font-medium">{{ $room->updated_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * ลบห้องพัก
 */
function deleteRoom() {
    if (confirm('คุณแน่ใจหรือว่าต้องการลบห้องพักนี้? การกระทำนี้ไม่สามารถย้อนกลับได้')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route('admin.hotels.rooms.destroy', [$hotel->id, $room->id]) }}';
        form.innerHTML = `
            @csrf
            @method('DELETE')
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
@endsection
