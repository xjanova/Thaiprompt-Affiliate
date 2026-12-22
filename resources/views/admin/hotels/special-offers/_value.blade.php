{{-- มูลค่าส่วนลดตามประเภท (ใช้ $offer) --}}
@if($offer->discount_type == 'percentage'){{ rtrim(rtrim(number_format((float) $offer->discount_value, 2), '0'), '.') }}%@elseif($offer->discount_type == 'fixed')฿{{ number_format($offer->discount_value) }}@else ฟรี {{ $offer->free_nights }} คืน @endif
