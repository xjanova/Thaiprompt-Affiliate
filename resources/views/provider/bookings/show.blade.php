@extends('layouts.app')

@section('title', 'รายละเอียดงาน')

@section('content')
@php
    $job = $job ?? null;                     // null = งานรุ่นเก่า (จ่ายค่างานผ่านระบบ)
    $opened = $opened ?? true;
    $steps = $job['steps'] ?? ['เริ่มเดินทาง', 'เริ่มบริการ', 'เสร็จสิ้น'];
    $contactPhone = $booking->contact_phone ?: $booking->user?->phone;
@endphp
<div class="max-w-4xl mx-auto px-4 py-8" x-data="providerBookingDetail()">
    <div class="mb-6">
        <a href="{{ route('provider.bookings.index') }}" class="text-purple-600 hover:text-purple-700">
            <i class="fas fa-arrow-left mr-2"></i>กลับไปหน้างาน
        </a>
    </div>

    {{-- Header --}}
    <div class="backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-2xl shadow-xl p-6 mb-6">
        <div class="flex items-start justify-between mb-4">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-xl bg-gradient-to-br from-purple-400 to-pink-400 flex items-center justify-center text-3xl">
                    @php $jobIcon = ($booking->category ?: $booking->service?->category)?->icon; @endphp
                    @if($jobIcon && str_ends_with($jobIcon, '.svg'))<img src="{{ asset($jobIcon) }}" alt="" class="w-full h-full object-cover rounded-xl">@else<i class="fas fa-wrench text-white"></i>@endif
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $job['headline'] ?? $booking->display_name }}</h1>
                    <p class="text-gray-600 dark:text-gray-400">{{ $booking->display_name }} · {{ $booking->booking_number }}</p>
                </div>
            </div>
            <x-booking-status-badge :status="$booking->status" />
        </div>

        {{-- Quick Actions --}}
        <div class="flex flex-wrap gap-3">
            @if(in_array($booking->status, ['waiting_provider', 'notifying_provider']))
                <button @click="acceptBooking()" :disabled="processing"
                        class="px-6 py-3 bg-green-600 hover:bg-green-700 text-white rounded-xl font-semibold shadow-lg transition-all disabled:opacity-50">
                    <i class="fas fa-check mr-2"></i>รับงานนี้
                </button>
                <button @click="showRejectModal = true"
                        class="px-6 py-3 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400 rounded-xl font-semibold transition-all">
                    <i class="fas fa-times mr-2"></i>ปฏิเสธ
                </button>
            @elseif($booking->status === 'provider_accepted')
                <form action="{{ route('provider.bookings.start-journey', $booking) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-6 py-3 bg-purple-600 hover:bg-purple-700 text-white rounded-xl font-semibold shadow-lg transition-all">
                        <i class="fas fa-route mr-2"></i>{{ $steps[0] }}
                    </button>
                </form>
            @elseif($booking->status === 'provider_on_way')
                <form action="{{ route('provider.bookings.start-service', $booking) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-6 py-3 bg-purple-600 hover:bg-purple-700 text-white rounded-xl font-semibold shadow-lg transition-all">
                        <i class="fas fa-play mr-2"></i>{{ $steps[1] }}
                    </button>
                </form>
            @elseif($booking->status === 'in_progress')
                <form action="{{ route('provider.bookings.complete', $booking) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-6 py-3 bg-green-600 hover:bg-green-700 text-white rounded-xl font-semibold shadow-lg transition-all">
                        <i class="fas fa-check-double mr-2"></i>{{ $steps[2] }}
                    </button>
                </form>
            @endif

            @if(! $job && $contactPhone && in_array($booking->status, ['provider_on_way', 'in_progress']))
                <a href="tel:{{ $contactPhone }}"
                   class="px-6 py-3 bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded-xl font-semibold transition-all">
                    <i class="fas fa-phone mr-2"></i>โทรหาลูกค้า
                </a>
            @endif

            {{-- Live Tracking Button --}}
            @if(! ($job['online'] ?? false) && in_array($booking->status, ['provider_accepted', 'provider_on_way', 'in_progress']))
                <a href="{{ route('provider.bookings.track', $booking) }}"
                   class="px-6 py-3 bg-gradient-to-r from-green-500 to-teal-500 hover:from-green-600 hover:to-teal-600 text-white rounded-xl font-semibold shadow-lg transition-all flex items-center gap-2">
                    <i class="fas fa-satellite-dish animate-pulse"></i>
                    <span>แผนที่นำทาง</span>
                </a>
            @endif

            @if($job && $job['can_withdraw'])
                <button @click="showWithdrawModal = true"
                        class="px-6 py-3 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400 rounded-xl font-semibold transition-all">
                    ไปไม่ได้ คืนงาน
                </button>
            @endif
        </div>
    </div>

    @if($job && $job['can_chat'])
        {{-- แชตและโทรในระบบกับลูกค้า --}}
        @include('order-chat._widget', ['chatType' => 'service', 'chatOrderId' => $booking->id])
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        @if($job)
            <div class="md:col-span-2 backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6">
                <h3 class="font-bold text-gray-900 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-clipboard-list text-purple-600"></i>สิ่งที่ลูกค้าแจ้ง</h3>
                @include('provider.bookings._intake', ['job' => $job])
            </div>
            @if($job['can_propose'] || $job['agreement'])
                @include('provider.bookings._agreement', ['booking' => $booking, 'job' => $job])
            @endif
            @if($job['checklist'] !== [] && ! in_array($booking->status, ['completed', 'cancelled'], true))
                <div class="md:col-span-2 backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6">
                    <h3 class="font-bold text-gray-900 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-list-check text-purple-600"></i>ก่อนออกไปทำงาน</h3>
                    <ul class="space-y-2 text-sm text-gray-700 dark:text-gray-300">
                        @foreach($job['checklist'] as $line)<li><i class="fas fa-check text-green-600 mr-2"></i>{{ $line }}</li>@endforeach
                    </ul>
                </div>
            @endif
        @endif
        {{-- Customer Info --}}
        <div class="backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6">
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <i class="fas fa-user text-purple-600"></i>
                ข้อมูลลูกค้า
            </h3>
            <div class="space-y-3 text-sm">
                @if($opened)
                    <div><strong>ชื่อ:</strong> {{ $booking->contact_name ?: $booking->user?->name }}</div>
                    @if($contactPhone && $booking->isAccepted())
                        <div><strong>เบอร์สำรอง:</strong> <a href="tel:{{ $contactPhone }}" class="text-blue-600">{{ $contactPhone }}</a></div>
                    @endif
                @else
                    <p class="text-gray-600 dark:text-gray-400"><i class="fas fa-lock mr-1"></i>ชื่อ เบอร์ และที่อยู่เต็มเปิดให้ดูหลังรับงาน</p>
                @endif
            </div>
        </div>

        {{-- Booking Info --}}
        <div class="backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6">
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <i class="fas fa-calendar text-purple-600"></i>
                วันเวลา
            </h3>
            <div class="space-y-3 text-sm">
                <div><strong>นัด:</strong> {{ $job ? $job['when_text'] : $booking->scheduled_at?->format('d/m/Y H:i') }}</div>
                @unless($job)
                    <div><strong>ระยะเวลา:</strong> {{ $booking->service_duration_minutes ?: 60 }} นาที</div>
                @endunless
                @if($job && $job['reference_price'])
                    <div><strong>ราคาอ้างอิงที่ลูกค้าเห็น:</strong> {{ number_format((float) $job['reference_price'], 0) }} บาท</div>
                @endif
            </div>
        </div>

        {{-- Location Info --}}
        @if($booking->customer_address)
        <div class="md:col-span-2 backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6">
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-purple-600"></i>
                สถานที่ให้บริการ
            </h3>
            <p class="text-sm text-gray-700 dark:text-gray-300 mb-3">{{ $opened ? $booking->customer_address : (\App\Services\ServiceTrades\BookingIntakePresenter::roughArea((string) $booking->customer_address) ?? 'ดูที่อยู่ได้หลังรับงาน') }}</p>
            @if($opened && $serviceSpot = $booking->locations->firstWhere('type', 'service_location'))
                @foreach(array_filter([trim(implode(' ', array_filter([$serviceSpot->building_name, $serviceSpot->floor_number ? 'ชั้น '.$serviceSpot->floor_number : null, $serviceSpot->room_number ? 'ห้อง '.$serviceSpot->room_number : null]))), $serviceSpot->landmark ? 'จุดสังเกต: '.$serviceSpot->landmark : null]) as $line)
                    <p class="text-sm text-gray-700 dark:text-gray-300 mb-3">{{ $line }}</p>
                @endforeach
            @endif
            @if($opened && $booking->customer_latitude && $booking->customer_longitude)
                <a href="https://www.google.com/maps/dir/?api=1&destination={{ $booking->customer_latitude }},{{ $booking->customer_longitude }}"
                   target="_blank"
                   class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition-all">
                    <i class="fas fa-directions"></i>
                    เปิด Google Maps
                </a>
            @endif
        </div>
        @endif

        {{-- Provider Earnings Breakdown (งานรุ่นเก่าที่จ่ายผ่านระบบเท่านั้น) --}}
        @if($job)
            <p class="md:col-span-2 text-sm text-gray-600 dark:text-gray-400"><i class="fas fa-info-circle mr-1"></i>ค่างานเก็บจากลูกค้าโดยตรงเต็มจำนวน ระบบไม่หักเปอร์เซ็นต์</p>
        @else
        <div class="md:col-span-2 backdrop-blur-xl bg-gradient-to-br from-green-50/90 to-emerald-50/90 dark:from-green-900/20 dark:to-emerald-900/20 rounded-xl shadow-lg p-6 border border-green-200 dark:border-green-800">
            <h3 class="font-bold text-green-900 dark:text-green-300 mb-4 flex items-center gap-2">
                <i class="fas fa-coins"></i>
                รายได้ของคุณ
            </h3>
            <div class="space-y-2 text-sm mb-4">
                {{-- ราคารวม --}}
                <div class="flex justify-between">
                    <span class="text-gray-600 dark:text-gray-400">ราคารวมทั้งหมด:</span>
                    <span class="font-semibold text-gray-900 dark:text-gray-100">
                        ฿{{ number_format($booking->total_amount, 2) }}
                    </span>
                </div>

                {{-- ค่าแพลตฟอร์ม --}}
                <div class="flex justify-between">
                    <span class="text-gray-600 dark:text-gray-400 flex items-center gap-1">
                        ค่าแพลตฟอร์ม
                        <span class="text-xs opacity-70">({{ number_format($booking->platform_fee_percentage, 2) }}%)</span>
                    </span>
                    <span class="text-red-600 dark:text-red-400">
                        -฿{{ number_format($booking->platform_fee_amount, 2) }}
                    </span>
                </div>

                {{-- ค่า PV/การตลาด --}}
                <div class="flex justify-between">
                    <span class="text-gray-600 dark:text-gray-400 flex items-center gap-1">
                        ค่า PV/การตลาด
                        <span class="text-xs opacity-70">({{ number_format($booking->provider_pv_percentage, 2) }}%)</span>
                        <i class="fas fa-info-circle text-xs cursor-help"
                           title="ค่าการตลาดที่คุณตั้งไว้เพื่อเพิ่มโอกาสถูกแนะนำ"></i>
                    </span>
                    <span class="text-orange-600 dark:text-orange-400">
                        -฿{{ number_format($booking->provider_pv_amount, 2) }}
                    </span>
                </div>
            </div>

            {{-- รายได้สุทธิ --}}
            <div class="pt-3 border-t border-green-300 dark:border-green-700 flex justify-between text-xl font-bold text-green-600 dark:text-green-400">
                <span>คุณจะได้รับ:</span>
                <span>฿{{ number_format($booking->provider_earnings, 2) }}</span>
            </div>

            {{-- เปอร์เซ็นต์รายได้ --}}
            <div class="text-center mt-3">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    คุณได้รับ {{ number_format(100 - $booking->platform_fee_percentage - $booking->provider_pv_percentage, 2) }}% จากยอดขาย
                </span>
            </div>

            {{-- Tip: ปรับ PV --}}
            @if($booking->status === 'completed')
            <div class="mt-4 p-3 rounded-lg bg-blue-50/50 dark:bg-blue-900/20 border border-blue-200/50 dark:border-blue-700/30">
                <p class="text-xs text-blue-700 dark:text-blue-300 flex items-start gap-2">
                    <i class="fas fa-lightbulb mt-0.5"></i>
                    <span>
                        <strong>💡 เคล็ดลับ:</strong> คุณสามารถปรับค่า PV ในบริการของคุณได้
                        ยิ่ง PV สูง = โอกาสถูกแนะนำมากขึ้น แต่กำไรลดลง
                    </span>
                </p>
            </div>
            @endif
        </div>

        @endif

        {{-- Customer Notes --}}
        @if(! $job && $opened && $booking->customer_notes)
        <div class="md:col-span-2 backdrop-blur-xl bg-blue-50/90 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl p-6">
            <h3 class="font-bold text-blue-900 dark:text-blue-300 mb-2 flex items-center gap-2">
                <i class="fas fa-comment"></i>
                หมายเหตุจากลูกค้า
            </h3>
            <p class="text-sm text-blue-800 dark:text-blue-400">{{ $booking->customer_notes }}</p>
        </div>
        @endif
    </div>

    {{-- Reject Modal --}}
    <div x-show="showRejectModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div x-show="showRejectModal" @click="showRejectModal = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm"></div>
            <div x-show="showRejectModal" class="relative bg-white dark:bg-gray-800 rounded-2xl p-6 max-w-md w-full shadow-xl">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                    <i class="fas fa-times-circle text-red-600 mr-2"></i>ปฏิเสธงาน
                </h3>
                <form action="{{ route('provider.bookings.reject', $booking) }}" method="POST">
                    @csrf
                    <div class="mb-4">
                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                            เหตุผลที่ปฏิเสธ <span class="text-red-500">*</span>
                        </label>
                        <textarea name="reason" required rows="3"
                                  class="w-full px-4 py-3 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-red-500 text-gray-900 dark:text-white"
                                  placeholder="โปรดระบุเหตุผล..."></textarea>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl font-semibold transition-all">
                            ยืนยันการปฏิเสธ
                        </button>
                        <button type="button" @click="showRejectModal = false" class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-xl font-semibold transition-all">
                            ยกเลิก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- คืนงานที่รับไว้ --}}
    @if($job && $job['can_withdraw'])
    <div x-show="showWithdrawModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div @click="showWithdrawModal = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-2xl p-6 max-w-md w-full shadow-xl">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">คืนงานนี้</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">ระบบจะหาคนใหม่ให้ลูกค้าทันที โทรบอกลูกค้าก่อนจะดีที่สุด</p>
                <form action="{{ route('provider.bookings.withdraw', $booking) }}" method="POST">
                    @csrf
                    <textarea name="reason" required rows="3" maxlength="500" placeholder="เหตุผล เช่น รถเสีย ติดงานด่วน"
                              class="w-full px-4 py-3 mb-4 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-xl text-gray-900 dark:text-white"></textarea>
                    <div class="flex gap-3">
                        <button type="submit" class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl font-semibold transition-all">คืนงาน</button>
                        <button type="button" @click="showWithdrawModal = false" class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-xl font-semibold transition-all">ปิด</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function providerBookingDetail() {
    return {
        showRejectModal: false,
        showWithdrawModal: false,
        processing: false,

        async acceptBooking() {
            if (!confirm('ยืนยันการรับงานนี้?')) return;

            this.processing = true;
            try {
                const response = await fetch('{{ route('provider.bookings.accept', $booking) }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    window.location.reload();
                } else {
                    alert('เกิดข้อผิดพลาด');
                }
            } catch (error) {
                console.error(error);
                alert('เกิดข้อผิดพลาด');
            } finally {
                this.processing = false;
            }
        }
    }
}
</script>
@endpush
