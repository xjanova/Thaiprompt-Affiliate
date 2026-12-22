@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการจอง')

@section('content')
<div class="">
    <div class="mb-6">
        <a href="{{ route('admin.service-bookings.index') }}" class="text-tr-gold-ink hover:text-tr-gold-ink">
            <i class="fas fa-arrow-left mr-2"></i>กลับไปหน้ารายการ
        </a>
    </div>

    {{-- Header --}}
    <div class="rounded-xl p-6 mb-6 bg-tr-surface">
        <div class="flex items-start justify-between">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-xl flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    {{ $booking->service->category->icon ?? '🔧' }}
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink">{{ $booking->service->name }}</h1>
                    <p class="text-tr-muted">{{ $booking->booking_number }}</p>
                </div>
            </div>
            <x-booking-status-badge :status="$booking->status" />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Info --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Customer Info --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-user text-tr-gold-ink"></i>
                    ข้อมูลลูกค้า
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ชื่อ:</span>
                        <span class="font-semibold">{{ $booking->user->name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">อีเมล:</span>
                        <span>{{ $booking->user->email }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">เบอร์โทร:</span>
                        <span>{{ $booking->contact_phone ?? $booking->user->phone ?? '-' }}</span>
                    </div>
                </div>
            </div>

            {{-- Provider Info --}}
            @if($booking->provider)
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-user-tie text-tr-gold-ink"></i>
                    ผู้ให้บริการ
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ชื่อ:</span>
                        <span class="font-semibold">{{ $booking->provider->name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">เบอร์โทร:</span>
                        <span>{{ $booking->provider->phone ?? '-' }}</span>
                    </div>
                    @if($booking->provider_accepted_at)
                        <div class="flex justify-between">
                            <span class="text-tr-muted">รับงานเมื่อ:</span>
                            <span>{{ $booking->provider_accepted_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                </div>
            </div>
            @else
            <div class="border border-tr-warning rounded-xl p-6 text-center bg-tr-warning-soft">
                <i class="fas fa-hourglass-half text-tr-warning text-3xl mb-2"></i>
                <p class="text-tr-warning font-semibold">กำลังหาผู้ให้บริการ...</p>
            </div>
            @endif

            {{-- Location Info --}}
            @if($booking->customer_address)
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-map-marker-alt text-tr-gold-ink"></i>
                    สถานที่ให้บริการ
                </h3>
                <p class="text-sm text-tr-ink">{{ $booking->customer_address }}</p>
                @if($booking->landmark)
                    <p class="text-sm text-tr-muted mt-2">
                        <i class="fas fa-building mr-1"></i>{{ $booking->landmark }}
                    </p>
                @endif
            </div>
            @endif

            {{-- Notes --}}
            @if($booking->customer_notes)
            <div class="border border-tr-info rounded-xl p-6 bg-tr-info-soft">
                <h3 class="font-bold text-tr-info mb-2 flex items-center gap-2">
                    <i class="fas fa-comment"></i>
                    หมายเหตุจากลูกค้า
                </h3>
                <p class="text-sm text-tr-info">{{ $booking->customer_notes }}</p>
            </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Booking Summary --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">สรุปการจอง</h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-tr-muted">วันที่นัดหมาย:</span>
                        <span class="font-semibold">{{ $booking->scheduled_at?->format('d/m/Y') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">เวลา:</span>
                        <span class="font-semibold">{{ $booking->scheduled_at?->format('H:i') }} น.</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ระยะเวลา:</span>
                        <span>{{ $booking->service->estimated_duration_minutes ?? 60 }} นาที</span>
                    </div>
                </div>
            </div>

            {{-- Pricing --}}
            <div class="rounded-xl p-6 border border-tr-gold-line bg-tr-raised">
                <h3 class="font-bold text-tr-gold-ink mb-4">ราคา</h3>
                <div class="space-y-2 text-sm mb-4">
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ค่าบริการ:</span>
                        <span>฿{{ number_format($booking->service_price, 2) }}</span>
                    </div>
                    @if($booking->distance_price > 0)
                        <div class="flex justify-between">
                            <span class="text-tr-muted">ค่าระยะทาง:</span>
                            <span>฿{{ number_format($booking->distance_price, 2) }}</span>
                        </div>
                    @endif
                    @if($booking->platform_fee > 0)
                        <div class="flex justify-between">
                            <span class="text-tr-muted">ค่าแพลตฟอร์ม:</span>
                            <span>฿{{ number_format($booking->platform_fee, 2) }}</span>
                        </div>
                    @endif
                </div>
                <div class="pt-3 border-t border-tr-gold-line flex justify-between text-lg font-bold text-tr-gold-ink">
                    <span>รวมทั้งหมด:</span>
                    <span>฿{{ number_format($booking->total_price, 2) }}</span>
                </div>
            </div>

            {{-- Actions --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">จัดการ</h3>
                <div class="space-y-3">
                    @if(!$booking->provider && in_array($booking->status, ['paid', 'waiting_provider']))
                        <button class="w-full px-4 py-3 hover:bg-tr-primary-hover rounded-lg font-semibold transition-all bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-user-plus mr-2"></i>มอบหมายผู้ให้บริการ
                        </button>
                    @endif
                    @if(in_array($booking->status, ['pending', 'paid']))
                        <button class="w-full px-4 py-3 hover:opacity-90 text-white rounded-lg font-semibold transition-all bg-tr-danger-fill">
                            <i class="fas fa-times mr-2"></i>ยกเลิกการจอง
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
