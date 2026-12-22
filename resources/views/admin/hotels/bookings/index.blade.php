@extends('layouts.admin-v3')

@section('content')
<div class="">
    <div class="">

        <!-- Alpine.js Language Switcher -->
        <div x-data="{ open: false, currentLang: '🇹🇭 ไทย' }" class="flex justify-end mb-6">
            <div class="relative">
                <button @click="open = !open" class="flex items-center space-x-2 px-4 py-2 rounded-xl transition-all border border-tr-border bg-tr-surface">
                    <span class="text-sm font-medium text-tr-ink" x-text="currentLang"></span>
                    <svg class="w-4 h-4 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" @click.away="open = false" x-transition class="absolute right-0 mt-2 w-48 rounded-xl shadow-xl border border-tr-border py-2 z-50 bg-tr-surface">
                    <a href="#" @click.prevent="currentLang = '🇹🇭 ไทย'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-raised">🇹🇭 ไทย</a>
                    <a href="#" @click.prevent="currentLang = '🇬🇧 English'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-raised">🇬🇧 English</a>
                    <a href="#" @click.prevent="currentLang = '🇨🇳 中文'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-raised">🇨🇳 中文</a>
                    <a href="#" @click.prevent="currentLang = '🇯🇵 日本語'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-raised">🇯🇵 日本語</a>
                </div>
            </div>
        </div>

        <!-- Gradient Header -->
        <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
            <div class="bg-black/10 absolute inset-0"></div>
            <div class="relative flex items-center justify-between flex-wrap gap-4">
                <div class="flex items-center">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                        <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2" data-translate>จัดการการจองโรงแรม</h1>
                        <p class="text-white/85" data-translate>ระบบจัดการการจองและห้องพัก</p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.hotels.bookings.calendar') }}"
                       class="px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span data-translate>ปฏิทิน</span>
                    </a>
                    <a href="{{ route('admin.hotels.bookings.analytics') }}"
                       class="px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                        <span data-translate>รายงาน</span>
                    </a>
                    <a href="{{ route('admin.hotels.bookings.create') }}"
                       class="px-6 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span data-translate>จองแบบ Manual</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="p-3 rounded-xl inline-block mb-2 bg-white/15">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>การจองทั้งหมด</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['total']) }}</p>
                </div>
            </div>

            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="p-3 rounded-xl inline-block mb-2 bg-white/15">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>รอชำระเงิน</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['pending']) }}</p>
                </div>
            </div>

            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="p-3 rounded-xl inline-block mb-2 bg-white/15">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>ยืนยันแล้ว</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['confirmed']) }}</p>
                </div>
            </div>

            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="p-3 rounded-xl inline-block mb-2 bg-white/15">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>รายได้รวม</p>
                    <p class="text-3xl font-bold">฿{{ number_format($stats['total_revenue']) }}</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="rounded-xl border border-tr-border p-6 mb-6 bg-tr-surface">
            <form method="GET" action="{{ route('admin.hotels.bookings.index') }}">
                <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                    <div class="md:col-span-2 relative">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <input type="text" name="search" value="{{ request('search') }}"
                               class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                               placeholder="ค้นหาเลขที่จอง, ชื่อผู้จอง..." data-translate-placeholder>
                    </div>

                    <select name="status"
                            class="px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                        <option value="all" data-translate>สถานะทั้งหมด</option>
                        <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }} data-translate>รอชำระเงิน</option>
                        <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }} data-translate>ยืนยันแล้ว</option>
                        <option value="checked_in" {{ request('status') == 'checked_in' ? 'selected' : '' }} data-translate>เช็คอินแล้ว</option>
                        <option value="checked_out" {{ request('status') == 'checked_out' ? 'selected' : '' }} data-translate>เช็คเอาท์แล้ว</option>
                        <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }} data-translate>ยกเลิกแล้ว</option>
                        <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }} data-translate>เสร็จสิ้น</option>
                    </select>

                    <select name="hotel_id"
                            class="px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                        <option value="" data-translate>โรงแรมทั้งหมด</option>
                        @foreach($hotels as $hotel)
                            <option value="{{ $hotel->id }}" {{ request('hotel_id') == $hotel->id ? 'selected' : '' }}>
                                {{ $hotel->name }}
                            </option>
                        @endforeach
                    </select>

                    <input type="date" name="date_from" value="{{ request('date_from') }}"
                           class="px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">

                    <input type="date" name="date_to" value="{{ request('date_to') }}"
                           class="px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">

                    <button type="submit"
                            class="px-6 py-3 font-semibold rounded-xl transition-all transform flex items-center justify-center md:col-span-1 bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </button>
                </div>
            </form>
        </div>

        <!-- Bookings Table -->
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="px-8 py-6 bg-tr-navy">
                <h2 class="text-2xl font-bold text-white" data-translate>รายการจอง</h2>
            </div>

            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>เลขที่จอง</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>โรงแรม</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ผู้จอง</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>เช็คอิน</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>เช็คเอาท์</th>
                                <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase" data-translate>คืน</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ยอดเงิน</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ชำระเงิน</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase" data-translate>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line bg-tr-surface">
                            @forelse($bookings as $booking)
                                <tr class="hover:bg-tr-sunken transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-tr-gold-ink">{{ $booking->booking_number }}</span>
                                            <span class="text-xs text-tr-muted">{{ $booking->created_at->format('d/m/Y H:i') }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-semibold text-tr-ink">{{ $booking->hotel->name }}</span>
                                            <span class="text-xs text-tr-muted">{{ $booking->roomType->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-medium text-tr-ink">{{ $booking->guest_name }}</span>
                                            <span class="text-xs text-tr-muted">{{ $booking->guest_email }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                                        {{ $booking->check_in_date->format('d/m/Y') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                                        {{ $booking->check_out_date->format('d/m/Y') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center">
                                        <span class="inline-flex px-3 py-1 text-tr-info rounded-full text-xs font-bold bg-tr-info-soft">
                                            {{ $booking->number_of_nights }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="text-lg font-bold text-tr-success">
                                            ฿{{ number_format($booking->total_amount) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @php
                                            $statusMap = [
                                                'pending' => ['bg' => 'text-tr-warning bg-tr-warning-soft', 'label' => 'รอชำระเงิน'],
                                                'confirmed' => ['bg' => 'text-tr-success bg-tr-success-soft', 'label' => 'ยืนยันแล้ว'],
                                                'checked_in' => ['bg' => 'text-tr-info bg-tr-info-soft', 'label' => 'เช็คอินแล้ว'],
                                                'checked_out' => ['bg' => 'text-tr-gold-ink bg-tr-raised', 'label' => 'เช็คเอาท์แล้ว'],
                                                'cancelled' => ['bg' => 'text-tr-danger bg-tr-danger-soft', 'label' => 'ยกเลิกแล้ว'],
                                                'completed' => ['bg' => 'text-tr-success bg-tr-success-soft', 'label' => 'เสร็จสิ้น']
                                            ];
                                            $status = $statusMap[$booking->status] ?? ['bg' => 'text-tr-ink bg-tr-sunken', 'label' => $booking->status];
                                        @endphp
                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold {{ $status['bg'] }}">
                                            {{ $status['label'] }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @php
                                            $paymentMap = [
                                                'paid' => ['bg' => 'text-tr-success bg-tr-success-soft', 'label' => 'ชำระแล้ว'],
                                                'pending' => ['bg' => 'text-tr-warning bg-tr-warning-soft', 'label' => 'รอชำระ'],
                                                'failed' => ['bg' => 'text-tr-danger bg-tr-danger-soft', 'label' => 'ล้มเหลว'],
                                                'refunded' => ['bg' => 'text-tr-info bg-tr-info-soft', 'label' => 'คืนเงินแล้ว']
                                            ];
                                            $payment = $paymentMap[$booking->payment_status] ?? ['bg' => 'text-tr-ink bg-tr-sunken', 'label' => $booking->payment_status];
                                        @endphp
                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold {{ $payment['bg'] }}">
                                            {{ $payment['label'] }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <a href="{{ route('admin.hotels.bookings.show', $booking->id) }}"
                                               class="p-2 text-tr-info rounded-lg hover:bg-tr-info-soft transition-colors bg-tr-info-soft"
                                               title="ดูรายละเอียด">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                            </a>
                                            @if($booking->status === 'confirmed')
                                                <button onclick="updateStatus({{ $booking->id }}, 'checked_in')"
                                                        class="p-2 text-tr-success rounded-lg hover:bg-tr-success-soft transition-colors bg-tr-success-soft"
                                                        title="เช็คอิน">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                                                    </svg>
                                                </button>
                                            @endif
                                            @if($booking->status === 'checked_in')
                                                <button onclick="updateStatus({{ $booking->id }}, 'checked_out')"
                                                        class="p-2 text-tr-gold-ink rounded-lg hover:bg-tr-raised transition-colors bg-tr-raised"
                                                        title="เช็คเอาท์">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                                    </svg>
                                                </button>
                                            @endif
                                            @if(in_array($booking->status, ['pending', 'confirmed']))
                                                <button onclick="cancelBooking({{ $booking->id }})"
                                                        class="p-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition-colors bg-tr-danger-soft"
                                                        title="ยกเลิก">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                    </svg>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                                <svg class="w-8 h-8 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                                </svg>
                                            </div>
                                            <p class="text-tr-muted text-lg font-medium" data-translate>ไม่พบข้อมูลการจอง</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-6">
                    {{ $bookings->links('components.royal.pagination') }}
                </div>
            </div>
        </div>

    </div>
</div>


@push('scripts')
<script>
function updateStatus(bookingId, status) {
    if (confirm('คุณต้องการเปลี่ยนสถานะการจองนี้?')) {
        fetch(`/admin/hotels/bookings/${bookingId}/update-status`, {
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
        });
    }
}

function cancelBooking(bookingId) {
    const reason = prompt('กรุณาระบุเหตุผลในการยกเลิก:');
    if (reason !== null) {
        fetch(`/admin/hotels/bookings/${bookingId}/cancel`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ reason: reason })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาด');
            }
        });
    }
}
</script>
@endpush
@endsection
