{{-- ปุ่มเช็คอิน/เช็คเอาท์ของการจอง (ใช้ $booking, $btnClass) --}}
@foreach(['confirmed' => ['checked_in', 'เช็คอิน', 'fa-door-open'], 'checked_in' => ['checked_out', 'เช็คเอาท์', 'fa-door-closed']] as $from => [$to, $text, $icon])
    @if($booking->status === $from)
        <form method="POST" action="{{ route('admin.hotels.bookings.update-status', $booking->id) }}" class="inline" data-confirm="คุณต้องการเปลี่ยนสถานะการจองนี้? ({{ $text }} {{ $booking->booking_number }})" data-once>
            @csrf
            <input type="hidden" name="status" value="{{ $to }}">
            <button type="submit" class="tr-btn {{ $btnClass ?? 'tr-btn-sm' }}" title="{{ $text }}" aria-label="{{ $text }}"><i class="fas {{ $icon }}" aria-hidden="true"></i>@if($withText ?? false) {{ $text }}@endif</button>
        </form>
    @endif
@endforeach
