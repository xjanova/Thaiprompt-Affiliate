{{--
    การ์ดงานใหม่ที่รอตอบ (หน้างานใหม่ + แดชบอร์ด) — ตัวแปร: $booking, $job (BookingIntakePresenter แบบ provider / null = งานรุ่นเดิม)
    🛡️ ก่อนรับงานเห็นแค่ย่าน ชื่อ เบอร์ ที่อยู่เต็ม และหมายเหตุเปิดหลังรับงานเท่านั้น (กติกาเดียวกับแอป)
    ปุ่มไม่รับงานเปิดกล่องเหตุผลที่ provider.partials.reject-modal
--}}
@php
    $icon = \App\Support\ProviderPanel::categoryIcon(\App\Support\ProviderPanel::categoryOf($booking));
    $rough = $booking->customer_address ? (\App\Services\ServiceTrades\BookingIntakePresenter::roughArea((string) $booking->customer_address) ?? 'ดูที่อยู่ได้หลังรับงาน') : null;
@endphp
<article class="nvm-card nvm-box nvm-rd-job nvm-rd-live">
    <div class="nvm-rd-job__head">
        <div class="nvm-rd-job__who">
            <span class="nvm-rd-ic nvm-pv-ic">@if($icon)<img src="{{ $icon }}" alt="" width="28" height="28">@else<svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>@endif</span>
            <div>
                <b>{{ $job['headline'] ?? $booking->display_name }}</b>
                <small>{{ $booking->display_name }} · <span class="nvm-num">{{ $booking->booking_number }}</span></small>
            </div>
        </div>
        @unless($job)
            <div class="nvm-rd-earn"><small>คุณจะได้รับ</small><b class="nvm-num">฿{{ \App\Support\RiderWebUi::money($booking->provider_earnings) }}</b></div>
        @endunless
    </div>

    @if($booking->provider_response_deadline)
        <span class="nvm-pv-count" x-data="pvCountdown(@js($booking->provider_response_deadline->toIso8601String()))" :class="late ? 'is-late' : ''">
            <svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span class="nvm-num" x-text="text">ตอบภายใน {{ $booking->provider_response_deadline->format('H:i') }} น.</span>
        </span>
    @endif

    <div class="nvm-pv-lines">
        <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span>{{ $job ? $job['when_text'] : $booking->scheduled_at?->format('d/m/Y H:i').' น.' }}</span></p>
        @if($rough)<p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg><span>{{ $rough }}</span></p>@endif
    </div>

    @if($job)
        @include('provider.bookings._intake', ['job' => $job])
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg><span>ค่างานตกลงกับลูกค้าเองหลังรับงาน คุณได้เต็มจำนวน ระบบไม่หัก@if($job['reference_price']) · ลูกค้าเห็นราคาอ้างอิง {{ number_format((float) $job['reference_price'], 0) }} บาท @endif</span></p>
    @else
        @foreach($booking->items as $item)
            <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>{{ $item->name }}@if($item->quantity > 1) x{{ $item->quantity }}@endif</span></p>
        @endforeach
    @endif

    <div class="nvm-pv-answer">
        <form method="POST" action="{{ route('provider.bookings.accept', $booking) }}" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true">
            @csrf
            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>รับงานนี้</button>
        </form>
        <button type="button" class="nvm-btn nvm-btn--line" x-data x-on:click="$dispatch('pv-reject', { url: @js(route('provider.bookings.reject', $booking)), name: @js($job['headline'] ?? $booking->display_name) })">ไม่รับ</button>
    </div>
    <div class="nvm-rd-foot"><span><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ชื่อและเบอร์ลูกค้าเปิดให้ดูหลังรับงาน</span><a class="nvm-link" href="{{ route('provider.bookings.show', $booking) }}">ดูรายละเอียด</a></div>
</article>
