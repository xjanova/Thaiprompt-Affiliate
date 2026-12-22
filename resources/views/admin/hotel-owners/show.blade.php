@extends('layouts.admin-v3')

@section('title', 'รายละเอียดเจ้าของโรงแรม')

@section('content')
<div class="">
    <div class="">

        {{-- Header with Back Button --}}
        <div class="mb-6">
            <a href="{{ route('admin.hotel-owners.index') }}"
               class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken text-tr-ink rounded-xl transition-all border border-tr-border bg-tr-surface">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                กลับไปรายการเจ้าของโรงแรม
            </a>
        </div>

        {{-- Owner Profile Card --}}
        <div class="rounded-xl border border-tr-border overflow-hidden mb-8 bg-tr-surface">
            {{-- Header Gradient --}}
            <div class="relative h-32 bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
            </div>

            {{-- Profile Content --}}
            <div class="relative px-8 pb-8">
                {{-- Avatar --}}
                <div class="flex items-end justify-between -mt-16 mb-6">
                    <div class="flex items-end">
                        <div class="h-32 w-32 rounded-xl flex items-center justify-center text-white font-bold text-4xl border-4 border-white bg-tr-navy">
                            {{ strtoupper(substr($hotelOwner->name, 0, 2)) }}
                        </div>
                        <div class="ml-6 mb-2">
                            <h1 class="text-2xl font-bold text-tr-ink">{{ $hotelOwner->name }}</h1>
                            <p class="text-tr-muted">เจ้าของโรงแรม #{{ $hotelOwner->id }}</p>
                        </div>
                    </div>

                    {{-- Action Buttons --}}
                    <div class="flex items-center gap-3 mb-2">
                        <a href="{{ route('admin.hotel-owners.edit', $hotelOwner->id) }}"
                           class="inline-flex items-center px-6 py-3 rounded-xl font-semibold transition-all bg-tr-primary text-tr-on-primary">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            แก้ไขข้อมูล
                        </a>

                        {{-- Block/Unblock Button --}}
                        @if($hotelOwner->blocked_at)
                            <button onclick="alert('ฟังก์ชันยกเลิกบล็อกจะทำงานผ่าน AJAX')"
                                    class="inline-flex items-center px-6 py-3 hover:opacity-90 text-white rounded-xl font-semibold transition-all bg-tr-success-fill">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                                </svg>
                                ยกเลิกบล็อก
                            </button>
                        @else
                            <button onclick="alert('ฟังก์ชันบล็อกจะทำงานผ่าน AJAX')"
                                    class="inline-flex items-center px-6 py-3 hover:opacity-90 text-white rounded-xl font-semibold transition-all bg-tr-danger-fill">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                                บล็อกบัญชี
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Info Grid --}}
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    {{-- Email --}}
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <div class="flex items-center mb-2">
                            <svg class="w-5 h-5 text-tr-gold-ink mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="text-sm text-tr-muted">อีเมล</span>
                        </div>
                        <p class="text-tr-ink font-medium">{{ $hotelOwner->email }}</p>
                    </div>

                    {{-- Phone --}}
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <div class="flex items-center mb-2">
                            <svg class="w-5 h-5 text-tr-gold-ink mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                            </svg>
                            <span class="text-sm text-tr-muted">เบอร์โทรศัพท์</span>
                        </div>
                        <p class="text-tr-ink font-medium">{{ $hotelOwner->phone ?? '-' }}</p>
                    </div>

                    {{-- Status --}}
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <div class="flex items-center mb-2">
                            <svg class="w-5 h-5 text-tr-gold-ink mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="text-sm text-tr-muted">สถานะ</span>
                        </div>
                        @if($hotelOwner->blocked_at)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-danger bg-tr-danger-soft">
                                ถูกบล็อก
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-success bg-tr-success-soft">
                                ใช้งานปกติ
                            </span>
                        @endif
                    </div>

                    {{-- Joined Date --}}
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <div class="flex items-center mb-2">
                            <svg class="w-5 h-5 text-tr-gold-ink mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span class="text-sm text-tr-muted">วันที่เข้าร่วม</span>
                        </div>
                        <p class="text-tr-ink font-medium">{{ $hotelOwner->created_at->format('d/m/Y') }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Managed Hotel --}}
        @if($hotelOwner->managedHotel)
            <div class="rounded-xl border border-tr-border p-8 mb-8 bg-tr-surface">
                <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                    <svg class="w-7 h-7 mr-3 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                    โรงแรมที่ดูแล
                </h2>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {{-- Hotel Info --}}
                    <div class="space-y-4">
                        <div>
                            <h3 class="text-xl font-bold text-tr-ink">{{ $hotelOwner->managedHotel->name }}</h3>
                            <p class="text-tr-muted">{{ $hotelOwner->managedHotel->address }}</p>
                            <p class="text-tr-muted">{{ $hotelOwner->managedHotel->city }}, {{ $hotelOwner->managedHotel->country }}</p>
                        </div>

                        <div class="flex items-center">
                            <span class="px-4 py-2 rounded-lg text-tr-info font-medium bg-tr-info-soft">
                                {{ ucfirst($hotelOwner->managedHotel->type) }}
                            </span>
                            @if($hotelOwner->managedHotel->is_active)
                                <span class="ml-3 px-4 py-2 rounded-lg text-tr-success font-medium bg-tr-success-soft">
                                    เปิดใช้งาน
                                </span>
                            @else
                                <span class="ml-3 px-4 py-2 rounded-lg text-tr-danger font-medium bg-tr-danger-soft">
                                    ปิดใช้งาน
                                </span>
                            @endif
                        </div>

                        <a href="{{ route('admin.hotels.show', $hotelOwner->managedHotel->id) }}"
                           class="inline-flex items-center px-6 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl font-semibold transition-all bg-tr-sunken">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                            ดูรายละเอียดโรงแรม
                        </a>
                    </div>

                    {{-- Hotel Statistics --}}
                    @if($statistics)
                        <div class="grid grid-cols-2 gap-4">
                            {{-- Total Bookings --}}
                            <div class="p-4 rounded-xl bg-tr-info-soft">
                                <div class="text-sm text-tr-muted mb-1">การจองทั้งหมด</div>
                                <div class="text-2xl font-bold text-tr-ink">{{ number_format($statistics['total_bookings']) }}</div>
                            </div>

                            {{-- Completed Bookings --}}
                            <div class="p-4 rounded-xl bg-tr-success-soft">
                                <div class="text-sm text-tr-muted mb-1">เสร็จสิ้นแล้ว</div>
                                <div class="text-2xl font-bold text-tr-ink">{{ number_format($statistics['completed_bookings']) }}</div>
                            </div>

                            {{-- Total Revenue --}}
                            <div class="p-4 rounded-xl bg-tr-raised">
                                <div class="text-sm text-tr-muted mb-1">รายได้รวม</div>
                                <div class="text-xl font-bold text-tr-ink">฿{{ number_format($statistics['total_revenue'], 2) }}</div>
                            </div>

                            {{-- Average Rating --}}
                            <div class="p-4 rounded-xl bg-tr-warning-soft">
                                <div class="text-sm text-tr-muted mb-1">คะแนนเฉลี่ย</div>
                                <div class="text-2xl font-bold text-tr-ink flex items-center">
                                    <svg class="w-6 h-6 text-tr-warning mr-1" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                    </svg>
                                    {{ $statistics['average_rating'] }}
                                </div>
                            </div>

                            {{-- Total Reviews --}}
                            <div class="p-4 rounded-xl bg-tr-info-soft">
                                <div class="text-sm text-tr-muted mb-1">รีวิวทั้งหมด</div>
                                <div class="text-2xl font-bold text-tr-ink">{{ number_format($statistics['total_reviews']) }}</div>
                            </div>

                            {{-- Total Rooms --}}
                            <div class="p-4 rounded-xl bg-tr-danger-soft">
                                <div class="text-sm text-tr-muted mb-1">ห้องพักทั้งหมด</div>
                                <div class="text-2xl font-bold text-tr-ink">{{ number_format($statistics['total_rooms']) }}</div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <div class="rounded-xl border border-tr-border p-12 mb-8 bg-tr-surface">
                <div class="text-center">
                    <svg class="w-20 h-20 mx-auto text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                    <h3 class="text-xl font-bold text-tr-ink mb-2">ยังไม่มีโรงแรมที่ดูแล</h3>
                    <p class="text-tr-muted mb-6">เจ้าของโรงแรมท่านนี้ยังไม่ได้รับมอบหมายโรงแรม</p>
                    <button onclick="alert('ฟังก์ชันกำหนดโรงแรมจะทำงานผ่าน AJAX')"
                            class="inline-flex items-center px-6 py-3 rounded-xl font-semibold transition-all bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        กำหนดโรงแรม
                    </button>
                </div>
            </div>
        @endif

    </div>
</div>
@endsection
