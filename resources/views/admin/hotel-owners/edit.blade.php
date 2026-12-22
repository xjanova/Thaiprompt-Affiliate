@extends('layouts.admin-v3')

@section('title', 'แก้ไขข้อมูลเจ้าของโรงแรม')

@section('content')
<div class="">
    <div class="">

        {{-- Header with Back Button --}}
        <div class="mb-6">
            <a href="{{ route('admin.hotel-owners.show', $hotelOwner->id) }}"
               class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken text-tr-ink rounded-xl transition-all border border-tr-border bg-tr-surface">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                กลับไปหน้ารายละเอียด
            </a>
        </div>

        {{-- Form Card --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            {{-- Header Gradient --}}
            <div class="relative h-32 p-8 flex items-center bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative flex items-center">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                        <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-1">แก้ไขข้อมูลเจ้าของโรงแรม</h1>
                        <p class="text-white/85">แก้ไขข้อมูลของ {{ $hotelOwner->name }}</p>
                    </div>
                </div>
            </div>

            {{-- Form --}}
            <form method="POST" action="{{ route('admin.hotel-owners.update', $hotelOwner->id) }}" class="p-8">
                @csrf
                @method('PUT')

                <div class="space-y-6">
                    {{-- Personal Information Section --}}
                    <div class="border-b border-tr-border pb-6">
                        <h2 class="text-xl font-bold text-tr-ink mb-4 flex items-center">
                            <svg class="w-6 h-6 mr-2 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                            ข้อมูลส่วนตัว
                        </h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {{-- Name --}}
                            <div class="md:col-span-2">
                                <label for="name" class="block text-sm font-medium text-tr-ink mb-2">
                                    ชื่อ-นามสกุล <span class="text-tr-danger">*</span>
                                </label>
                                <input type="text"
                                       name="name"
                                       id="name"
                                       required
                                       value="{{ old('name', $hotelOwner->name) }}"
                                       class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all @error('name') border-tr-danger @enderror"
                                       placeholder="กรอกชื่อ-นามสกุลเจ้าของโรงแรม">
                                @error('name')
                                    <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Email --}}
                            <div>
                                <label for="email" class="block text-sm font-medium text-tr-ink mb-2">
                                    อีเมล <span class="text-tr-danger">*</span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                        </svg>
                                    </div>
                                    <input type="email"
                                           name="email"
                                           id="email"
                                           required
                                           value="{{ old('email', $hotelOwner->email) }}"
                                           class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all @error('email') border-tr-danger @enderror"
                                           placeholder="example@hotel.com">
                                </div>
                                @error('email')
                                    <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Phone --}}
                            <div>
                                <label for="phone" class="block text-sm font-medium text-tr-ink mb-2">
                                    เบอร์โทรศัพท์
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                        </svg>
                                    </div>
                                    <input type="text"
                                           name="phone"
                                           id="phone"
                                           value="{{ old('phone', $hotelOwner->phone) }}"
                                           class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all @error('phone') border-tr-danger @enderror"
                                           placeholder="08X-XXX-XXXX">
                                </div>
                                @error('phone')
                                    <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    {{-- Security Section --}}
                    <div class="border-b border-tr-border pb-6">
                        <h2 class="text-xl font-bold text-tr-ink mb-4 flex items-center">
                            <svg class="w-6 h-6 mr-2 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            เปลี่ยนรหัสผ่าน (ไม่บังคับ)
                        </h2>

                        <div class="p-4 rounded-xl border border-tr-info mb-4 bg-tr-info-soft">
                            <p class="text-sm text-tr-info">
                                💡 <strong>หมายเหตุ:</strong> หากคุณไม่ต้องการเปลี่ยนรหัสผ่าน ให้เว้นช่องนี้ว่างไว้
                            </p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {{-- Password --}}
                            <div>
                                <label for="password" class="block text-sm font-medium text-tr-ink mb-2">
                                    รหัสผ่านใหม่
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                        </svg>
                                    </div>
                                    <input type="password"
                                           name="password"
                                           id="password"
                                           class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all @error('password') border-tr-danger @enderror"
                                           placeholder="อย่างน้อย 8 ตัวอักษร">
                                </div>
                                @error('password')
                                    <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                                @enderror
                                <p class="mt-2 text-xs text-tr-muted">เว้นว่างไว้หากไม่ต้องการเปลี่ยนรหัสผ่าน</p>
                            </div>

                            {{-- Confirm Password --}}
                            <div>
                                <label for="password_confirmation" class="block text-sm font-medium text-tr-ink mb-2">
                                    ยืนยันรหัสผ่านใหม่
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    </div>
                                    <input type="password"
                                           name="password_confirmation"
                                           id="password_confirmation"
                                           class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                                           placeholder="กรอกรหัสผ่านอีกครั้ง">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Hotel Assignment Section --}}
                    <div class="pb-6">
                        <h2 class="text-xl font-bold text-tr-ink mb-4 flex items-center">
                            <svg class="w-6 h-6 mr-2 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                            </svg>
                            โรงแรมที่ดูแล
                        </h2>

                        <div>
                            <label for="managed_hotel_id" class="block text-sm font-medium text-tr-ink mb-2">
                                เลือกโรงแรมที่ต้องการมอบหมาย
                            </label>
                            <select name="managed_hotel_id"
                                    id="managed_hotel_id"
                                    class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                                <option value="">-- ไม่กำหนดโรงแรม --</option>
                                @foreach($availableHotels as $hotel)
                                    <option value="{{ $hotel->id }}"
                                            {{ old('managed_hotel_id', $hotelOwner->managed_hotel_id) == $hotel->id ? 'selected' : '' }}>
                                        {{ $hotel->name }} ({{ $hotel->city }})
                                    </option>
                                @endforeach
                            </select>
                            @if($hotelOwner->managedHotel)
                                <p class="mt-2 text-sm text-tr-success">
                                    ✅ กำลังดูแล: <strong>{{ $hotelOwner->managedHotel->name }}</strong>
                                </p>
                            @endif
                            @if($availableHotels->isEmpty())
                                <div class="mt-3 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                                    <p class="text-sm text-tr-warning">
                                        ⚠️ ขณะนี้ไม่มีโรงแรมที่ว่างให้เลือก
                                    </p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="flex items-center justify-end gap-4 mt-8 pt-6 border-t border-tr-border">
                    <a href="{{ route('admin.hotel-owners.show', $hotelOwner->id) }}"
                       class="px-6 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl font-semibold transition-all bg-tr-sunken">
                        ยกเลิก
                    </a>
                    <button type="submit"
                            class="px-8 py-3 rounded-xl font-semibold transition-all flex items-center bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        บันทึกการแก้ไข
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>
@endsection
