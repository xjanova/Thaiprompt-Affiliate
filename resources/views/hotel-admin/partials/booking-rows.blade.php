{{-- แถวการจอง (ใช้ในหน้าภาพรวมและหน้ารายการ) --}}
<table class="an-table is-cards">
    <thead><tr><th>ผู้เข้าพัก</th><th>ห้อง</th><th>วันที่พัก</th><th class="num">โรงแรมได้</th><th>สถานะ</th></tr></thead>
    <tbody>
        @foreach($bookings as $booking)
            @php([$label, $tone] = \App\Services\Analytics\HotelAnalytics::STATUSES[$booking->status])
            <tr>
                <td><a class="an-link" href="{{ route('hotel-admin.bookings.show', $booking->id) }}">{{ $booking->guest_name }}</a><small>{{ $booking->booking_number }}</small></td>
                <td data-label="ห้อง">{{ $booking->roomType->name ?? 'ไม่พบแบบห้อง' }}@if($booking->number_of_rooms > 1) × {{ $booking->number_of_rooms }}@endif</td>
                <td data-label="วันที่พัก">{{ $booking->check_in_date->locale('th')->isoFormat('D MMM') }} ถึง {{ $booking->check_out_date->locale('th')->isoFormat('D MMM') }}<small>{{ $booking->number_of_nights }} คืน</small></td>
                <td data-label="โรงแรมได้" class="num">@if($booking->status === 'cancelled' || $booking->payment_status === 'refunded')-@else฿{{ number_format($booking->hotel_net_amount ?? $booking->subtotal - $booking->discount_amount - $booking->platform_gp_amount) }}@endif<small>{{ $booking->status === 'cancelled' ? 'ไม่นับเป็นรายได้' : ($booking->payment_status === 'paid' ? 'จ่ายแล้ว' : ($booking->payment_status === 'refunded' ? 'คืนเงินแล้ว' : 'ยังไม่จ่าย')) }}</small></td>
                <td data-label="สถานะ"><span class="an-tag {{ $tone }}">{{ $label }}</span></td>
            </tr>
        @endforeach
    </tbody>
</table>
