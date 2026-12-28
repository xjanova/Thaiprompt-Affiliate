{{-- งานใหม่ + งานที่รับไว้ บนแดชบอร์ด (ถูกส่งใหม่จาก provider.live) — ตัวแปร: $provider, $newBookings, $jobs, $activeBookings --}}
@php $isOnline = \App\Support\ProviderPanel::lampOf($provider) === 'online'; @endphp
<div class="nvm-pv-stack">
    @if($newBookings->isNotEmpty())
        <section aria-labelledby="pv-new-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">New jobs</small><h2 id="pv-new-h">งานใหม่รอคุณตอบ</h2></div></div>
            <div class="nvm-rd-jobs">
                @foreach($newBookings as $booking)
                    @include('provider.partials.job-card', ['booking' => $booking, 'job' => $jobs[$booking->id] ?? null])
                @endforeach
            </div>
        </section>
    @endif

    @if($activeBookings->isNotEmpty())
        <section class="nvm-card nvm-box" aria-labelledby="pv-act-h">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Accepted</small><h2 id="pv-act-h">งานที่รับไว้</h2></div>
                <a href="{{ route('provider.bookings.index') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            <div class="nvm-txs nvm-tks">
                @foreach($activeBookings as $booking)
                    @include('provider.partials.job-row', ['booking' => $booking])
                @endforeach
            </div>
        </section>
    @elseif($newBookings->isEmpty())
        <section class="nvm-card nvm-empty">
            <img src="{{ asset('images/nova/deco/'.($isOnline ? 'lamp' : 'lantern').'.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>{{ $isOnline ? 'กำลังรองานใหม่' : 'ยังไม่ได้เปิดรับงาน' }}</b>
            {{ $isOnline ? 'งานที่ตรงกับประเภทและพื้นที่ของคุณจะขึ้นที่นี่พร้อมแจ้งเตือน' : 'กดเปิดรับงานด้านบน แล้วงานใกล้คุณจะขึ้นที่นี่' }}
        </section>
    @endif
</div>
