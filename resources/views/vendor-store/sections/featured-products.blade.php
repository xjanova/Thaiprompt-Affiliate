{{--
 | สินค้าแนะนำของร้าน V5 — การ์ดแนวนอน (รูปซ้าย ข้อมูลขวา ปุ่มตะกร้า) · Gallery Minimal เป็น bento ใบใหญ่ 1 + เล็ก
 | ตัวแปร: $store, $layoutSettings (show_featured_products, featured_title), $featuredProducts, $template, $isPreview
 | ต้องมี <x-theme-v4.shop-kit /> ในหน้าแม่ (window.tpShop.addToCart)
 --}}
@php
    $vfPreview = (bool) ($isPreview ?? false);
    $vfService = app(\App\Services\Shop\StorefrontService::class);
    $vfTiles = collect($featuredProducts ?? [])->map(fn ($p) => $vfService->productTile($p, $store, $vfPreview))->values();
    if (($template['key'] ?? '') === 'gallery_minimal') {
        $vfTiles = $vfTiles->take(5);
    }
@endphp

@if($layoutSettings->show_featured_products && $vfTiles->isNotEmpty())
    <section class="sf-wrap sf-section">
        <div class="sf-section-h">
            <div>
                <div class="sf-kicker" style="color:var(--store-a);"><i class="fas fa-star"></i> แนะนำจากร้าน</div>
                <h2 class="sf-title"><img class="sf5-sec-ic" src="{{ \App\Support\Shop\CategoryIcons::section('featured', $template['key'] ?? null) }}" alt="" width="34" height="34" loading="lazy" decoding="async"> {{ $layoutSettings->featured_title ?: 'สินค้าแนะนำ' }}</h2>
            </div>
            @if(! $vfPreview)
                <a href="{{ route('store.show', $store->store_slug) }}#all-products" class="tp-btn" style="text-decoration:none;">ดูทั้งหมด <i class="fas fa-arrow-right"></i></a>
            @endif
        </div>
        <div class="sf5-feat" data-tour="order.store.featured">
            @foreach($vfTiles as $tile)
                <article class="sf5-tile">
                    <span class="sf5-tile-img">
                        @if($tile['discount'] > 0)<span class="sf5-off">-{{ $tile['discount'] }}%</span>@endif
                        @if($tile['image'])
                            <img src="{{ $tile['image'] }}" alt="{{ $tile['name'] }}" loading="lazy" onerror="this.replaceWith(document.createTextNode('📦'))">
                        @else
                            📦
                        @endif
                    </span>
                    <span class="sf5-tile-body">
                        <a class="sf5-tile-name sf5-tile-link" href="{{ $tile['url'] }}">{{ $tile['name'] }}</a>
                        <span>
                            <span class="sf5-price">฿{{ number_format($tile['price'], $tile['price'] == floor($tile['price']) ? 0 : 2) }}</span>
                            @if($tile['compare'])<span class="sf5-compare">฿{{ number_format($tile['compare'], 0) }}</span>@endif
                        </span>
                        <span class="sf5-sub">
                            @if($tile['rating_count'] > 0)
                                <span><span class="sf5-star">★</span> {{ number_format($tile['rating'], 1) }}</span>
                            @endif
                            @if($tile['sold'] > 0)
                                <span>ขายแล้ว {{ number_format($tile['sold']) }}</span>
                            @endif
                        </span>
                    </span>
                    @if($tile['can_cart'])
                        <button type="button" class="sf5-cart" aria-label="ใส่ตะกร้า {{ $tile['name'] }}"
                                onclick="event.stopPropagation(); window.tpShop && window.tpShop.addToCart({{ $tile['id'] }}, 1, { button: this })">
                            <i class="fas fa-cart-plus"></i>
                        </button>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@elseif($vfPreview && $layoutSettings->show_featured_products)
    <section class="sf-wrap sf-section"><div class="sf-empty-hint"><i class="fas fa-star"></i> ยังไม่มีสินค้า — เพิ่มสินค้าแล้วติดดาว "สินค้าแนะนำ" เพื่อให้ขึ้นที่นี่</div></section>
@endif
