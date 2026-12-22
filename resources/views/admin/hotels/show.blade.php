@extends('layouts.admin-v3')

@section('title', 'รายละเอียดโรงแรม - ' . $hotel->name)

@section('content')
<div class="">
    <!-- Language Switcher -->
    <div class="flex justify-end mb-4" x-data="{ open: false }">
        <div class="relative">
            <button @click="open = !open" class="flex items-center space-x-2 px-4 py-2 rounded-xl border border-tr-border transition-all bg-tr-surface">
                <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"/>
                </svg>
                <span class="text-sm font-semibold text-tr-ink">ภาษา</span>
            </button>
            <div x-show="open" @click.away="open = false" x-transition class="absolute right-0 mt-2 w-48 rounded-xl shadow-xl border border-tr-border py-2 z-50 bg-tr-surface">
                <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                    <span class="text-2xl mr-3">🇹🇭</span>
                    <span class="text-tr-ink">ไทย</span>
                </a>
                <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                    <span class="text-2xl mr-3">🇬🇧</span>
                    <span class="text-tr-ink">English</span>
                </a>
                <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                    <span class="text-2xl mr-3">🇨🇳</span>
                    <span class="text-tr-ink">中文</span>
                </a>
                <a href="#" class="flex items-center px-4 py-2 hover:bg-tr-sunken transition">
                    <span class="text-2xl mr-3">🇯🇵</span>
                    <span class="text-tr-ink">日本語</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Gradient Header -->
    <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
        <div class="bg-black/10 absolute inset-0"></div>
        <div class="absolute inset-0 bg-white/15"></div>

        <div class="relative flex items-center justify-between">
            <div class="flex items-center flex-1">
                <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                    <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2">{{ $hotel->name }}</h1>
                    <p class="text-white/85 flex items-center">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        {{ $hotel->city }}, {{ $hotel->province }}
                    </p>
                </div>
            </div>

            <div class="flex space-x-3">
                <a href="{{ route('admin.hotels.edit', $hotel->id) }}"
                   class="relative overflow-hidden group px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                    <span data-translate>แก้ไข</span>
                </a>
                <a href="{{ route('hotels.show', $hotel->slug) }}" target="_blank"
                   class="relative overflow-hidden group px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                    <span data-translate>ดูหน้าเว็บ</span>
                </a>
                <a href="{{ route('admin.hotels.index') }}"
                   class="relative overflow-hidden group px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span data-translate>กลับ</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="rounded-xl p-6 text-white transform transition-all bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm mb-1" data-translate>จำนวนการดู</p>
                    <p class="text-3xl font-bold">{{ number_format($hotel->views_count ?? 0) }}</p>
                </div>
                <div class="p-3 rounded-xl bg-white/15">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white transform transition-all bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm mb-1" data-translate>จำนวนการจอง</p>
                    <p class="text-3xl font-bold">{{ number_format($hotel->bookings->count()) }}</p>
                </div>
                <div class="p-3 rounded-xl bg-white/15">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white transform transition-all bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm mb-1" data-translate>รายได้รวม</p>
                    <p class="text-3xl font-bold">฿{{ number_format($hotel->bookings->where('status', 'completed')->sum('total_amount')) }}</p>
                </div>
                <div class="p-3 rounded-xl bg-white/15">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white transform transition-all bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm mb-1" data-translate>คะแนนรีวิว</p>
                    <p class="text-3xl font-bold">{{ number_format($hotel->rating, 1) }}/5.0</p>
                    <p class="text-xs text-white/85">{{ $hotel->reviews->count() }} รีวิว</p>
                </div>
                <div class="p-3 rounded-xl bg-white/15">
                    <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Main Content (2/3) -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Hotel Images -->
            @if($hotel->main_image || ($hotel->gallery_images && count($hotel->gallery_images) > 0))
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span data-translate>รูปภาพ</span>
                    </h2>
                </div>
                <div class="p-6">
                    @if($hotel->main_image)
                    <div class="mb-6">
                        <label class="block text-sm font-semibold text-tr-ink mb-3" data-translate>รูปหลัก</label>
                        <img src="{{ $hotel->main_image_url }}" alt="{{ $hotel->name }}" class="w-full h-96 object-cover rounded-xl">
                    </div>
                    @endif

                    @if($hotel->gallery_images && count($hotel->gallery_images) > 0)
                    <div>
                        <label class="block text-sm font-semibold text-tr-ink mb-3">
                            <span data-translate>แกลเลอรี่</span> ({{ count($hotel->gallery_images) }} <span data-translate>รูป</span>)
                        </label>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            @foreach($hotel->gallery_images as $image)
                            <img src="{{ Storage::url($image) }}" alt="Gallery" class="w-full h-32 object-cover rounded-xl transition-transform cursor-pointer">
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            <!-- Description -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/>
                        </svg>
                        <span data-translate>รายละเอียด</span>
                    </h2>
                </div>
                <div class="p-6">
                    <p class="text-tr-ink leading-relaxed whitespace-pre-line">{{ $hotel->description }}</p>
                </div>
            </div>

            <!-- Room Types -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 flex justify-between items-center bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        <span data-translate>ห้องพัก</span> ({{ $hotel->roomTypes->count() }} <span data-translate>ประเภท</span>)
                    </h2>
                    <a href="{{ route('admin.hotels.rooms.create', $hotel->id) }}"
                       class="px-4 py-2 hover:bg-white/20 rounded-lg transition-all text-white font-semibold flex items-center bg-white/15">
                        <svg class="w-5 h-5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span data-translate>เพิ่มห้องพัก</span>
                    </a>
                </div>
                <div class="overflow-x-auto">
                    @if($hotel->roomTypes->count() > 0)
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-tr-ink uppercase" data-translate>รูปภาพ</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ชื่อห้อง</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ราคา</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-tr-ink uppercase" data-translate>จำนวน</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                                <th class="px-6 py-3 text-right text-xs font-bold text-tr-ink uppercase" data-translate>การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line bg-tr-surface">
                            @foreach($hotel->roomTypes as $room)
                            <tr class="hover:bg-tr-sunken transition">
                                <td class="px-6 py-4">
                                    @if($room->main_image)
                                    <img src="{{ $room->main_image_url }}" alt="{{ $room->name }}" class="w-20 h-16 object-cover rounded-lg shadow">
                                    @else
                                    <div class="w-20 h-16 rounded-lg flex items-center justify-center bg-tr-sunken">
                                        <svg class="w-8 h-8 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                        </svg>
                                    </div>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <p class="text-sm font-semibold text-tr-ink">{{ $room->name }}</p>
                                    <p class="text-xs text-tr-muted">{{ $room->size_sqm }} ตร.ม.</p>
                                </td>
                                <td class="px-6 py-4">
                                    <p class="text-sm font-bold text-tr-success">฿{{ number_format($room->base_price) }}</p>
                                    @if($room->weekend_price)
                                    <p class="text-xs text-tr-muted">วันหยุด: ฿{{ number_format($room->weekend_price) }}</p>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-sm text-tr-ink">{{ $room->total_rooms }} ห้อง</td>
                                <td class="px-6 py-4">
                                    @if($room->is_active)
                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-tr-success border-2 border-tr-success bg-tr-success-soft" data-translate>เปิดใช้งาน</span>
                                    @else
                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-tr-ink border-2 border-tr-border bg-tr-sunken" data-translate>ปิดใช้งาน</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $room->id]) }}" class="inline-flex items-center px-3 py-1 hover:bg-tr-primary-hover rounded-lg text-xs font-semibold transition bg-tr-primary text-tr-on-primary">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                    </a>
                                    <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}" class="inline-flex items-center px-3 py-1 hover:bg-tr-primary-hover rounded-lg text-xs font-semibold transition bg-tr-primary text-tr-on-primary">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @else
                    <div class="text-center py-12">
                        <svg class="w-16 h-16 text-tr-muted mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        <p class="text-tr-muted" data-translate>ยังไม่มีห้องพัก</p>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Facilities -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                        </svg>
                        <span data-translate>สิ่งอำนวยความสะดวก</span>
                    </h2>
                </div>
                <div class="p-6">
                    @if($hotel->facilities->count() > 0)
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        @foreach($hotel->facilities as $facility)
                        <div class="flex items-center p-3 rounded-xl border border-tr-success bg-tr-success-soft">
                            <svg class="w-5 h-5 text-tr-success mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            <span class="text-sm text-tr-ink">{{ $facility->name }}</span>
                        </div>
                        @endforeach
                    </div>
                    @else
                    <p class="text-tr-muted text-center" data-translate>ยังไม่ได้เพิ่มสิ่งอำนวยความสะดวก</p>
                    @endif
                </div>
            </div>
        </div>

        <!-- Sidebar (1/3) -->
        <div class="lg:col-span-1 space-y-6">
            <!-- Status & Settings -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span data-translate>การตั้งค่า</span>
                    </h2>
                </div>
                <div class="p-6 space-y-4">
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm font-semibold text-tr-ink" data-translate>สถานะโรงแรม</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" class="sr-only peer" {{ $hotel->is_active ? 'checked' : '' }} onchange="toggleStatus({{ $hotel->id }})">
                            <div class="w-11 h-6 peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-border"></div>
                        </label>
                    </div>

                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm font-semibold text-tr-ink" data-translate>แนะนำพิเศษ</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" class="sr-only peer" {{ $hotel->is_featured ? 'checked' : '' }} onchange="toggleFeatured({{ $hotel->id }})">
                            <div class="w-11 h-6 peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-border"></div>
                        </label>
                    </div>

                    <div class="pt-4 border-t border-tr-border space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-tr-muted" data-translate>ระดับดาว</span>
                            <span class="text-tr-warning flex">
                                @for($i = 1; $i <= $hotel->star_rating; $i++)
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                </svg>
                                @endfor
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-tr-muted" data-translate>ค่าคอมมิชชั่น</span>
                            <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold text-tr-success bg-tr-success-soft">{{ $hotel->commission_rate }}%</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Location -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span data-translate>ที่อยู่</span>
                    </h2>
                </div>
                <div class="p-6">
                    <p class="text-sm text-tr-ink mb-2">{{ $hotel->address }}</p>
                    <p class="text-sm text-tr-ink mb-2">{{ $hotel->district }}, {{ $hotel->city }}</p>
                    <p class="text-sm text-tr-ink mb-2">{{ $hotel->province }} {{ $hotel->postal_code }}</p>
                    <p class="text-sm text-tr-ink">{{ $hotel->country }}</p>
                </div>
            </div>

            <!-- Contact -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                        </svg>
                        <span data-translate>ติดต่อ</span>
                    </h2>
                </div>
                <div class="p-6 space-y-3">
                    @if($hotel->phone)
                    <div class="flex items-center p-3 rounded-xl bg-tr-info-soft">
                        <svg class="w-5 h-5 text-tr-info mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                        </svg>
                        <span class="text-sm text-tr-ink">{{ $hotel->phone }}</span>
                    </div>
                    @endif

                    @if($hotel->email)
                    <div class="flex items-center p-3 rounded-xl bg-tr-success-soft">
                        <svg class="w-5 h-5 text-tr-success mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        <span class="text-sm text-tr-ink">{{ $hotel->email }}</span>
                    </div>
                    @endif

                    @if($hotel->website)
                    <div class="flex items-center p-3 rounded-xl bg-tr-raised">
                        <svg class="w-5 h-5 text-tr-gold-ink mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
                        </svg>
                        <a href="{{ $hotel->website }}" target="_blank" class="text-sm text-tr-gold-ink hover:underline">{{ $hotel->website }}</a>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Policies -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>นโยบาย</span>
                    </h2>
                </div>
                <div class="p-6 space-y-3">
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm font-semibold text-tr-ink" data-translate>เช็คอิน</span>
                        <span class="text-sm text-tr-muted">{{ $hotel->check_in_time }}</span>
                    </div>
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm font-semibold text-tr-ink" data-translate>เช็คเอาท์</span>
                        <span class="text-sm text-tr-muted">{{ $hotel->check_out_time }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * สลับสถานะโรงแรม
 *
 * @param {number} hotelId - ID ของโรงแรม
 */
function toggleStatus(hotelId) {
    if (!confirm('คุณต้องการเปลี่ยนสถานะโรงแรมนี้หรือไม่?')) {
        event.target.checked = !event.target.checked;
        return;
    }

    fetch(`/admin/hotels/${hotelId}/toggle-status`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('เปลี่ยนสถานะสำเร็จ');
        } else {
            alert(data.message || 'เกิดข้อผิดพลาด');
            event.target.checked = !event.target.checked;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('เกิดข้อผิดพลาด');
        event.target.checked = !event.target.checked;
    });
}

/**
 * สลับการแนะนำพิเศษ
 *
 * @param {number} hotelId - ID ของโรงแรม
 */
function toggleFeatured(hotelId) {
    fetch(`/admin/hotels/${hotelId}/toggle-featured`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('เปลี่ยนการแนะนำสำเร็จ');
        } else {
            alert(data.message || 'เกิดข้อผิดพลาด');
            event.target.checked = !event.target.checked;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('เกิดข้อผิดพลาด');
        event.target.checked = !event.target.checked;
    });
}
</script>
@endsection
