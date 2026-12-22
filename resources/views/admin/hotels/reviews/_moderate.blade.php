{{-- ปุ่มอนุมัติ/ปฏิเสธรีวิว (ใช้ $review, $btnClass, $withText) --}}
@if(!$review->is_approved)
    @foreach([['approve', 'อนุมัติรีวิว', 'fa-check', 'tr-btn-success', 'คุณต้องการอนุมัติรีวิวนี้?'], ['reject', 'ปฏิเสธรีวิว', 'fa-xmark', 'tr-btn-danger-outline', 'คุณต้องการปฏิเสธรีวิวนี้?']] as [$act, $text, $icon, $tone, $ask])
        <form method="POST" action="{{ route('admin.hotels.reviews.'.$act, $review->id) }}" class="inline" data-confirm="{{ $ask }}" data-once>
            @csrf
            <button type="submit" class="tr-btn {{ $tone }} {{ $btnClass ?? 'tr-btn-sm' }}" title="{{ $text }}" aria-label="{{ $text }}"><i class="fas {{ $icon }}" aria-hidden="true"></i>@if($withText ?? false) {{ $text }}@endif</button>
        </form>
    @endforeach
@endif
