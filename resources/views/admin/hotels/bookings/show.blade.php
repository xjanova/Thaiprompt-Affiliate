@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการจอง #' . $booking->booking_number)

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
            <div class="flex items-center">
                <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                    <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2">
                        <span data-translate>การจอง</span> #{{ $booking->booking_number }}
                    </h1>
                    <p class="text-white/85" data-translate>รายละเอียดการจองโรงแรม</p>
                </div>
            </div>

            <a href="{{ route('admin.hotels.bookings.index') }}"
               class="relative overflow-hidden group px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <span data-translate>กลับ</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Main Content (2/3) -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Booking Details Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                        <span data-translate>รายละเอียดการจอง</span>
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                        <div class="space-y-4">
                            <div class="p-4 rounded-xl border border-tr-success bg-tr-success-soft">
                                <p class="text-sm text-tr-muted mb-1" data-translate>โรงแรม</p>
                                <a href="{{ route('admin.hotels.show', $booking->roomType->hotel->id) }}" class="text-lg font-bold text-tr-success hover:underline">
                                    {{ $booking->roomType->hotel->name }}
                                </a>
                            </div>

                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1" data-translate>ประเภทห้อง</p>
                                <p class="text-lg font-semibold text-tr-ink">{{ $booking->roomType->name }}</p>
                            </div>

                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1" data-translate>จำนวนห้อง</p>
                                <p class="text-lg font-semibold text-tr-ink">{{ $booking->rooms_count }} <span data-translate>ห้อง</span></p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div class="p-4 rounded-xl border border-tr-info bg-tr-info-soft">
                                <p class="text-sm text-tr-muted mb-2" data-translate>เช็คอิน</p>
                                <p class="text-xl font-bold text-tr-info">{{ $booking->check_in_date->format('d/m/Y') }}</p>
                            </div>

                            <div class="p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                                <p class="text-sm text-tr-muted mb-2" data-translate>เช็คเอาท์</p>
                                <p class="text-xl font-bold text-tr-gold-ink">{{ $booking->check_out_date->format('d/m/Y') }}</p>
                            </div>

                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1" data-translate>จำนวนคืน</p>
                                <p class="text-lg font-semibold text-tr-ink">{{ $booking->nights }} <span data-translate>คืน</span></p>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-tr-border pt-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-3">
                                <h3 class="text-lg font-bold text-tr-ink mb-3 flex items-center">
                                    <svg class="w-5 h-5 mr-2 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                    <span data-translate>ผู้จอง</span>
                                </h3>
                                <div class="p-3 rounded-lg bg-tr-sunken">
                                    <p class="text-tr-ink font-medium">{{ $booking->user->name }}</p>
                                    <p class="text-sm text-tr-muted">{{ $booking->user->email }}</p>
                                    <p class="text-sm text-tr-muted">{{ $booking->user->phone }}</p>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <h3 class="text-lg font-bold text-tr-ink mb-3 flex items-center">
                                    <svg class="w-5 h-5 mr-2 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                    </svg>
                                    <span data-translate>ผู้เข้าพัก</span>
                                </h3>
                                <div class="p-3 rounded-lg bg-tr-sunken">
                                    <p class="text-tr-ink font-medium">{{ $booking->guest_name }}</p>
                                    <p class="text-sm text-tr-muted">{{ $booking->guest_email }}</p>
                                    <p class="text-sm text-tr-muted">{{ $booking->guest_phone }}</p>
                                </div>
                                <div class="flex gap-3">
                                    <div class="flex-1 p-3 rounded-lg border border-tr-info bg-tr-info-soft">
                                        <p class="text-xs text-tr-muted" data-translate>ผู้ใหญ่</p>
                                        <p class="text-lg font-bold text-tr-info">{{ $booking->adults }}</p>
                                    </div>
                                    <div class="flex-1 p-3 rounded-lg border border-tr-gold-line bg-tr-raised">
                                        <p class="text-xs text-tr-muted" data-translate>เด็ก</p>
                                        <p class="text-lg font-bold text-tr-gold-ink">{{ $booking->children }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if($booking->special_requests)
                        <div class="mt-4 p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                            <p class="text-sm font-semibold text-tr-warning mb-2" data-translate>คำขอพิเศษ</p>
                            <p class="text-tr-ink">{{ $booking->special_requests }}</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Payment Information Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                        </svg>
                        <span data-translate>ข้อมูลการชำระเงิน</span>
                    </h2>
                </div>
                <div class="p-6">
                    <div class="space-y-3">
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted" data-translate>ค่าห้องพัก</span>
                            <span class="text-lg font-semibold text-tr-ink">฿{{ number_format($booking->room_total, 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted">
                                <span data-translate>ภาษี</span> ({{ $booking->tax_rate }}%)
                            </span>
                            <span class="text-lg font-semibold text-tr-ink">฿{{ number_format($booking->tax_amount, 2) }}</span>
                        </div>
                        @if((float) $booking->service_charge > 0)
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted">ค่าบริการ (รายการเดิม)</span>
                            <span class="text-lg font-semibold text-tr-ink">฿{{ number_format($booking->service_charge, 2) }}</span>
                        </div>
                        @endif
                        @if($booking->platform_gp_amount !== null)
                        {{-- แอดมินเห็นเท่านั้น: GP ที่บวกในราคาห้อง + เงินที่โรงแรมได้ (แขกไม่เห็นตัวเลขนี้) --}}
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted">GP แพลตฟอร์ม {{ rtrim(rtrim(number_format((float) $booking->platform_gp_rate, 2), '0'), '.') }}% (อยู่ในราคาห้อง)</span>
                            <span class="text-lg font-semibold text-tr-ink">฿{{ number_format($booking->platform_gp_amount, 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted">โรงแรมได้รับ</span>
                            <span class="text-lg font-semibold text-tr-success">฿{{ number_format($booking->hotel_net_amount, 2) }}</span>
                        </div>
                        @endif
                        @if($booking->discount_amount > 0)
                        <div class="flex justify-between items-center py-2 border-b border-tr-border">
                            <span class="text-tr-muted" data-translate>ส่วนลด</span>
                            <span class="text-lg font-semibold text-tr-success">-฿{{ number_format($booking->discount_amount, 2) }}</span>
                        </div>
                        @endif
                        <div class="flex justify-between items-center py-3 rounded-xl px-4 mt-3 bg-tr-success-soft">
                            <span class="text-lg font-bold text-tr-ink" data-translate>ยอดรวมทั้งสิ้น</span>
                            <span class="text-2xl font-bold text-tr-success">฿{{ number_format($booking->total_amount, 2) }}</span>
                        </div>
                    </div>

                    <div class="mt-6 pt-6 border-t border-tr-border">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1" data-translate>วิธีชำระเงิน</p>
                                <p class="text-lg font-semibold text-tr-ink">{{ ucfirst($booking->payment_method) }}</p>
                            </div>
                            @if($booking->payment_status == 'paid')
                            <div class="p-4 rounded-xl border border-tr-success bg-tr-success-soft">
                                <p class="text-sm text-tr-muted mb-1">Transaction ID</p>
                                <p class="text-sm font-mono font-semibold text-tr-success">{{ $booking->transaction_id }}</p>
                                <p class="text-xs text-tr-muted mt-2">
                                    <span data-translate>ชำระเมื่อ:</span> {{ $booking->paid_at?->format('d/m/Y H:i') }}
                                </p>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- MLM Member Info Card -->
            @if($booking->mlmMember)
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <span data-translate>ข้อมูลสมาชิกสายงาน</span>
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                            <p class="text-sm text-tr-muted mb-1">สมาชิกสายงาน</p>
                            <p class="text-lg font-semibold text-tr-gold-ink">{{ $booking->mlmMember->user->name ?? 'N/A' }}</p>
                        </div>
                        <div class="p-4 rounded-xl border border-tr-success bg-tr-success-soft">
                            <p class="text-sm text-tr-muted mb-1" data-translate>ค่าคอมมิชชั่น</p>
                            <p class="text-xl font-bold text-tr-success">฿{{ number_format($booking->commission_amount, 2) }}</p>
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <!-- Sidebar (1/3) -->
        <div class="lg:col-span-1 space-y-6">
            <!-- Status Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span data-translate>สถานะ</span>
                    </h2>
                </div>
                <div class="p-6 space-y-4">
                    <div>
                        <p class="text-sm text-tr-muted mb-2" data-translate>สถานะการจอง</p>
                        @php
                            $statusMap = [
                                'pending' => ['bg' => 'text-tr-warning border-tr-warning bg-tr-warning-soft', 'label' => 'รอชำระเงิน'],
                                'confirmed' => ['bg' => 'text-tr-success border-tr-success bg-tr-success-soft', 'label' => 'ยืนยันแล้ว'],
                                'checked_in' => ['bg' => 'text-tr-info border-tr-info bg-tr-info-soft', 'label' => 'เช็คอินแล้ว'],
                                'checked_out' => ['bg' => 'text-tr-gold-ink border-tr-gold-line bg-tr-raised', 'label' => 'เช็คเอาท์แล้ว'],
                                'cancelled' => ['bg' => 'text-tr-danger border-tr-danger bg-tr-danger-soft', 'label' => 'ยกเลิกแล้ว'],
                                'completed' => ['bg' => 'text-tr-success border-tr-success bg-tr-success-soft', 'label' => 'เสร็จสิ้น']
                            ];
                            $status = $statusMap[$booking->status] ?? ['bg' => 'text-tr-ink border-tr-border bg-tr-sunken', 'label' => $booking->status];
                        @endphp
                        <span class="inline-flex px-4 py-2 rounded-xl text-sm font-bold {{ $status['bg'] }} border-2 {{ $status['border'] ?? '' }}">
                            {{ $status['label'] }}
                        </span>
                    </div>

                    <div>
                        <p class="text-sm text-tr-muted mb-2" data-translate>สถานะการชำระเงิน</p>
                        <span class="inline-flex px-4 py-2 rounded-xl text-sm font-bold {{ $booking->payment_status == 'paid' ? 'text-tr-success border-2 border-tr-success bg-tr-success-soft' : 'text-tr-warning border-2 border-tr-warning bg-tr-warning-soft' }}">
                            {{ $booking->payment_status == 'paid' ? 'ชำระแล้ว' : 'รอชำระ' }}
                        </span>
                    </div>

                    <div class="pt-4 border-t border-tr-border">
                        <p class="text-sm text-tr-muted mb-1" data-translate>สร้างเมื่อ</p>
                        <p class="text-tr-ink font-semibold">{{ $booking->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>

            <!-- Actions Card -->
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                        </svg>
                        <span data-translate>การจัดการ</span>
                    </h2>
                </div>
                <div class="p-6 space-y-3">
                    @if($booking->status == 'confirmed')
                        <button onclick="updateStatus('checked_in')" class="w-full px-6 py-3 text-white font-semibold rounded-xl transform transition-all flex items-center justify-center bg-tr-success-fill">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                            </svg>
                            Check In
                        </button>
                    @endif

                    @if($booking->status == 'checked_in')
                        <button onclick="updateStatus('checked_out')" class="w-full px-6 py-3 font-semibold rounded-xl transform transition-all flex items-center justify-center bg-tr-primary text-tr-on-primary">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            Check Out
                        </button>
                    @endif

                    @if($booking->status == 'checked_out')
                        <button onclick="updateStatus('completed')" class="w-full px-6 py-3 text-white font-semibold rounded-xl transform transition-all flex items-center justify-center bg-tr-success-fill">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span data-translate>ทำรายการสำเร็จ</span>
                        </button>
                    @endif

                    @if(in_array($booking->status, ['pending', 'confirmed']))
                        <button onclick="cancelBooking()" class="w-full px-6 py-3 text-white font-semibold rounded-xl transform transition-all flex items-center justify-center bg-tr-danger-fill">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span data-translate>ยกเลิกการจอง</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * อัพเดทสถานะการจอง
 *
 * @param {string} status - สถานะใหม่ที่ต้องการอัพเดท
 */
function updateStatus(status) {
    if (confirm('คุณต้องการเปลี่ยนสถานะ?')) {
        fetch('/admin/hotels/bookings/{{ $booking->id }}/update-status', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ status: status })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('เกิดข้อผิดพลาดในการเชื่อมต่อ');
        });
    }
}

/**
 * ยกเลิกการจอง
 */
function cancelBooking() {
    if (confirm('คุณต้องการยกเลิกการจองนี้? การกระทำนี้ไม่สามารถย้อนกลับได้')) {
        fetch('/admin/hotels/bookings/{{ $booking->id }}/cancel', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('เกิดข้อผิดพลาดในการเชื่อมต่อ');
        });
    }
}
</script>
@endsection
