{{-- การ์ดในแถวสินค้าแนะนำหน้าแรก — ใช้ทั้งตอนเปิดหน้าและตอนรู้ตำแหน่งลูกค้าแล้ว (storefront.picks) · ตัวแปร: $picks $favIds --}}
@foreach($picks as $pick)
    <div class="hm-rail__item" @if($pick->hasAttribute('home_reason')) data-hm-pick="{{ $pick->id }}" @endif>
        @if($pick->hasAttribute('home_reason'))<span class="hm-why">{{ $pick->home_reason }}</span>@endif
        <x-theme-v4.product-card :product="$pick" :favorited="in_array((int) $pick->id, $favIds, true)" />
    </div>
@endforeach
