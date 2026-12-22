{{--
 | แถบ "สาขาแบรนด์ดังใกล้คุณ" บนหน้าแรกเว็บ — ใช้แบนเนอร์แคมเปญแถวเดียวกับหน้าแรกของแอป
 | แอดมินแก้ข้อความ/ปิดได้ที่ /admin/app-banners · แสดงเฉพาะแบนเนอร์ที่ลิงก์ไป /taladsod/brands/
 --}}
@php
    $bbRow = collect(rescue(fn () => app(\App\Services\AppBannerService::class)->activeFor('home'), [], true))
        ->first(fn ($b) => ! empty($b['image_url']) && str_starts_with((string) ($b['cta_value'] ?? ''), '/taladsod/brands/'));
@endphp
@if($bbRow)
    <section class="sf-wrap" style="padding-top:24px;" aria-label="สาขาแบรนด์ดังใกล้คุณ">
        <a href="{{ \App\Support\TaladsodWebUi::bannerHref($bbRow) }}" class="tp-card"
           style="position:relative; isolation:isolate; overflow:hidden; display:flex; flex-direction:column; justify-content:flex-end; gap:8px; min-height:210px; padding:clamp(18px, 4vw, 34px); border-radius:24px; text-decoration:none; color:#fff;">
            <img src="{{ $bbRow['image_url'] }}" alt="" loading="lazy" decoding="async" style="position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center 8%; z-index:-2;">
            <span aria-hidden="true" style="position:absolute; inset:0; z-index:-1; background:linear-gradient(95deg, rgba(0,0,0,.72) 0%, rgba(0,0,0,.42) 50%, rgba(0,0,0,.05) 85%);"></span>
            @if(rtrim((string) $bbRow['cta_value'], '/') === '/taladsod/brands/kfc')
                <x-brand-mark slug="kfc" :height="40" />
            @endif
            <b style="font-size:clamp(22px, 4.4vw, 34px); line-height:1.25; max-width:560px; color:inherit;">{{ $bbRow['title'] }}</b>
            @if($bbRow['subtitle'])
                <span style="font-size:14.5px; line-height:1.55; max-width:460px;">{{ $bbRow['subtitle'] }}</span>
            @endif
            <span class="sf-chip is-on" style="align-self:flex-start; margin-top:4px;"><i class="fas fa-location-crosshairs" aria-hidden="true"></i> {{ $bbRow['cta_label'] ?? 'ดูเลย' }}</span>
        </a>
    </section>
@endif
