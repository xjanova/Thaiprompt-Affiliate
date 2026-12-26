{{--
 | การ์ดร้านตลาดไทยพร้อม ธีม V4 (คู่กับ store-card ของร้าน e-commerce) — ต้องมี <x-theme-v4.shop-kit /> ในหน้า
 |
 | ตัวอย่าง:  <x-theme-v4.market-shop-card :shop="$seller" />
 |
 | props:
 |   shop  FreshMarketSeller  ต้องโหลด listings (ตัวอย่าง 4 ชิ้น) + products_count มาแล้ว
 --}}
@props(['shop'])

@php
    $mcLogo = \App\Services\Shop\ShopPresenter::imageUrl($shop->shop_image);
    $mcItems = $shop->listings->take(4)->map(fn ($l) => ['name' => $l->title, 'image' => \App\Services\Shop\ShopPresenter::imageUrl($l->primary_image)]);
    $mcBanner = $mcItems->pluck('image')->filter()->first();
    $mcCount = (int) ($shop->products_count ?? 0);
    $mcOpen = $shop->isOpenNow();
    $mcReason = $shop->recommendation(); // ร้านซื้อโฆษณาต้องมีป้าย "โฆษณา" เสมอ
    $mcRating = (float) $shop->rating_average;
@endphp

<a href="{{ route('taladsod.seller', $shop->id) }}" class="sf-card" style="text-decoration:none; color:inherit;">
    <div style="position:relative; height:96px; overflow:hidden; background:linear-gradient(135deg, var(--sf-ok, #4f9e7e), var(--sf-ok2, #3b8467));">
        @if($mcBanner)
            <img src="{{ $mcBanner }}" alt="" aria-hidden="true" loading="lazy" decoding="async" style="width:100%; height:100%; object-fit:cover;" onerror="this.style.display='none';">
        @endif
        <div class="sf-badges" style="right:52px; flex-flow:row wrap;">
            <span class="sf-badge sf-badge-ok"><i class="fas fa-basket-shopping"></i> ตลาดไทยพร้อม</span>
            @if($mcReason)
                <span class="sf-badge {{ $mcReason['type'] === 'ad' ? 'sf-badge-ink' : 'sf-badge-gold' }}">{{ $mcReason['label'] }}</span>
            @endif
        </div>
    </div>
    <div style="padding:0 14px 14px; display:flex; flex-direction:column; gap:10px; flex:1;">
        <div style="display:flex; align-items:flex-end; gap:10px; margin-top:-26px; position:relative;">
            <span style="width:56px; height:56px; flex:none; border-radius:50%; overflow:hidden; display:grid; place-items:center; font-size:24px; background:var(--surf); box-shadow:var(--raise); border:3px solid var(--card-bg);">
                @if($mcLogo)
                    <img src="{{ $mcLogo }}" alt="{{ $shop->shop_name }}" loading="lazy" style="width:100%; height:100%; object-fit:cover;" onerror="this.style.display='none';">
                @else
                    🧺
                @endif
            </span>
            <div style="min-width:0; padding-top:32px;">
                <div style="font-weight:800; font-size:14px; color:var(--ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $shop->shop_name }}</div>
                <div class="sf-meta" style="margin-top:3px;">
                    @if($mcRating > 0)
                        <span><span class="sf-stars">★</span> {{ number_format($mcRating, 1) }} ({{ number_format((int) $shop->rating_count) }})</span>
                    @endif
                    <span>{{ $mcCount > 0 ? number_format($mcCount).' เมนู/สินค้า' : 'กำลังเตรียมสินค้า' }}</span>
                </div>
            </div>
        </div>

        <div class="sf-meta">
            <span style="font-weight:700; color:{{ $mcOpen ? 'var(--sf-ok, #4f9e7e)' : 'var(--ink2)' }};">● {{ $mcOpen ? 'เปิดอยู่' : 'ปิดอยู่' }}</span>
            @if($shop->isMobileShop())
                <span><i class="fas fa-cart-flatbed"></i> ร้านเคลื่อนที่</span>
            @endif
            @if($shop->province)
                <span><i class="fas fa-location-dot"></i> {{ $shop->province }}</span>
            @endif
        </div>

        @if($mcItems->isNotEmpty())
            <div style="display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:6px;">
                @foreach($mcItems as $mcItem)
                    <span style="aspect-ratio:1/1; border-radius:10px; overflow:hidden; background:var(--surf); box-shadow:var(--inset-sm); display:grid; place-items:center; font-size:16px;">
                        @if($mcItem['image'])
                            <img src="{{ $mcItem['image'] }}" alt="{{ $mcItem['name'] }}" loading="lazy" style="width:100%; height:100%; object-fit:cover;" onerror="this.style.display='none';">
                        @else
                            🍽️
                        @endif
                    </span>
                @endforeach
            </div>
        @endif

        <span class="tp-btn tp-btn-sm" style="margin-top:auto; width:100%;">เข้าชมร้าน <i class="fas fa-arrow-right"></i></span>
    </div>
</a>
