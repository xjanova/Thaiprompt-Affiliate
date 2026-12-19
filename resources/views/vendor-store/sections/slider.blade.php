{{--
 | แบนเนอร์สไลด์ของร้าน V5 (Alpine ล้วน) — Fresh Cream บนจอกว้าง: สไลด์ใหญ่ + แบนเนอร์เล็ก 2 ช่องด้านข้าง (สไลด์ที่ 2–3)
 | ตัวแปร: $layoutSettings (slider_enabled, slider_images[{image, link, title, subtitle}], slider_autoplay_speed, slider_show_arrows, slider_show_dots, slider_effect), $template, $isPreview
 --}}
@php
    $vsPreview = (bool) ($isPreview ?? false);
    $vsSlides = collect(is_array($layoutSettings->slider_images) ? $layoutSettings->slider_images : [])
        ->filter(fn ($s) => is_array($s) && ! empty($s['image']))
        ->map(fn ($s) => [
            'image' => \App\Support\Shop\StoreTheme::image($s['image']),
            'link' => $vsPreview ? null : \App\Support\Shop\StoreTheme::url($s['link'] ?? null),
            'title' => mb_substr((string) ($s['title'] ?? ''), 0, 80),
            'subtitle' => mb_substr((string) ($s['subtitle'] ?? ''), 0, 140),
        ])
        ->filter(fn ($s) => $s['image'])
        ->values();
    $vsSpeed = max(2000, min(15000, (int) ($layoutSettings->slider_autoplay_speed ?? 5000)));
    $vsSide = ($template['key'] ?? '') === 'fresh_cream' && $vsSlides->count() >= 3 ? $vsSlides->slice(1, 2)->values() : collect();
    $vsFade = ($layoutSettings->slider_effect ?? 'fade') !== 'slide';
@endphp

@if($layoutSettings->slider_enabled && $vsSlides->isNotEmpty())
    <section class="sf-wrap" style="padding-top:16px;">
        <div class="sf5-banner-grid {{ $vsSide->isNotEmpty() ? 'has-side' : '' }}">
            <div class="sf5-slider"
                 x-data="{ i: 0, n: {{ $vsSlides->count() }}, t: null,
                           go(k) { this.i = (k + this.n) % this.n; },
                           start() { if (this.n > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) { this.stop(); this.t = setInterval(() => this.go(this.i + 1), {{ $vsSpeed }}); } },
                           stop() { clearInterval(this.t); } }"
                 x-init="start()" @mouseenter="stop()" @mouseleave="start()" @focusin="stop()" @focusout="start()">
                @foreach($vsSlides as $k => $slide)
                    <a class="sf5-slide" @if($slide['link']) href="{{ $slide['link'] }}" @endif x-show="i === {{ $k }}"
                       @if($vsFade) x-transition.opacity.duration.500ms @else x-transition:enter="transition ease-out duration-500" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0" @endif
                       @if($k > 0) x-cloak @endif>
                        <img src="{{ $slide['image'] }}" alt="{{ $slide['title'] ?: 'แบนเนอร์ร้าน' }}" @if($k > 0) loading="lazy" @endif>
                        @if($slide['title'] !== '' || $slide['subtitle'] !== '')
                            <span class="sf5-slide-text">
                                @if($slide['title'] !== '')<span class="sf5-slide-title">{{ $slide['title'] }}</span>@endif
                                @if($slide['subtitle'] !== '')<span class="sf5-slide-sub">{{ $slide['subtitle'] }}</span>@endif
                            </span>
                        @endif
                    </a>
                @endforeach
                @if($vsSlides->count() > 1 && $layoutSettings->slider_show_arrows)
                    <button type="button" @click="go(i - 1)" class="tp-icon-btn" aria-label="สไลด์ก่อนหน้า" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); z-index:2;"><i class="fas fa-chevron-left"></i></button>
                    <button type="button" @click="go(i + 1)" class="tp-icon-btn" aria-label="สไลด์ถัดไป" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); z-index:2;"><i class="fas fa-chevron-right"></i></button>
                @endif
                @if($vsSlides->count() > 1 && $layoutSettings->slider_show_dots)
                    <div class="sf5-dots">
                        @foreach($vsSlides as $k => $slide)
                            <button type="button" @click="go({{ $k }})" aria-label="สไลด์ที่ {{ $k + 1 }}"
                                    :style="i === {{ $k }} ? 'width:24px; background:var(--store-b, #fff);' : 'width:9px; background:rgba(255,255,255,.6);'"></button>
                        @endforeach
                    </div>
                @endif
            </div>
            @if($vsSide->isNotEmpty())
                <div class="sf5-side">
                    @foreach($vsSide as $tile)
                        <a class="sf5-side-tile" @if($tile['link']) href="{{ $tile['link'] }}" @endif>
                            <img src="{{ $tile['image'] }}" alt="{{ $tile['title'] ?: 'แบนเนอร์ร้าน' }}" loading="lazy">
                            @if($tile['title'] !== '')<span>{{ $tile['title'] }}</span>@endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@elseif($isPreview ?? false)
    <section class="sf-wrap" style="padding-top:16px;"><div class="sf-empty-hint"><i class="fas fa-images"></i> ยังไม่มีรูปแบนเนอร์ — อัปโหลดรูปในแผงตั้งค่าด้านขวา</div></section>
@endif
