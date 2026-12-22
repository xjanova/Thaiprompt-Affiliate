{{--
 | หน้าร้านค้าหลัก (Storefront) — ธีม V4 (frontend-v4)
 | ข้อมูลจาก StorefrontController@index:
 |   $banners, $categories, $flashDeals, $flashDealEndTime, $flashDealCheckedAt, $featuredStores,
 |   $products (paginator), $stats, $browseMode ('home'|'browse'), $activeCategory, $categoryCover
 | โหลดสินค้าเพิ่ม: กดปุ่มเท่านั้น (GET storefront.products ตอบ JSON) — ห้ามโหลดอัตโนมัติตอนเลื่อน (เจ้าของสั่งไว้)
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ร้านค้าออนไลน์ - สินค้าคุณภาพ ราคาดี ส่งทั่วไทย')
@section('meta_description', 'ช้อปสินค้าคุณภาพหลากหลายหมวดหมู่ ราคาพิเศษ ส่งทั่วประเทศ ส่งด่วนด้วยไรเดอร์ในพื้นที่ ร้านค้าทางการและร้านค้าคุณภาพ')

@php
    // ค่าตัวกรองจาก query string — บังคับเป็น string เสมอ (กัน ?q[]=x)
    $sfSearch = is_scalar(request('search')) ? (string) request('search') : (is_scalar(request('q')) ? (string) request('q') : '');
    $sfShopType = is_scalar(request('shop_type')) ? (string) request('shop_type') : 'all';
    $sfSortBy = is_scalar(request('sort_by')) ? (string) request('sort_by') : 'newest';
    $sfTag = is_scalar(request('tag')) ? (string) request('tag') : '';
    $sfCategory = is_scalar(request('category')) ? (string) request('category') : '';

    // รายการโปรดของผู้ใช้ (query เดียวต่อหน้า)
    $sfFavIds = [];
    if (auth()->check()) {
        try {
            $sfIds = collect($products->items())->pluck('id')
                ->merge(($flashDeals ?? collect())->pluck('id'))
                ->filter()->unique()->values()->all();
            if ($sfIds !== []) {
                $sfFavIds = \App\Models\ProductFavorite::where('user_id', auth()->id())
                    ->whereIn('product_id', $sfIds)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
            }
        } catch (\Throwable $e) {
            $sfFavIds = [];
        }
    }

    // ลิงก์ในแบนเนอร์มาจากแอดมิน — รับเฉพาะ http(s) หรือ path ภายใน
    $sfSafeUrl = function ($url) {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return (str_starts_with($url, '/') || preg_match('#^https?://#i', $url)) ? $url : null;
    };

    $sfFreeShip = \App\Services\ShippingService::DEFAULT_FREE_SHIPPING_THRESHOLD;
    $sfSortOptions = [
        'newest' => 'ใหม่ล่าสุด',
        'popular' => 'ยอดนิยม',
        'price_low' => 'ราคาต่ำ → สูง',
        'price_high' => 'ราคาสูง → ต่ำ',
        'rating' => 'คะแนนสูงสุด',
        'discount' => 'ลดราคามากสุด',
    ];
    $sfTabs = [
        'all' => ['label' => 'ทั้งหมด', 'icon' => 'fa-border-all', 'count' => $stats['all'] ?? 0],
        'official' => ['label' => 'ร้านทางการ', 'icon' => 'fa-circle-check', 'count' => $stats['official'] ?? 0],
        'premium' => ['label' => 'เรตติ้งสูง', 'icon' => 'fa-star', 'count' => $stats['premium'] ?? 0],
    ];
    $sfTabUrl = fn (string $type) => route('storefront.index', array_filter(array_merge(request()->except(['page', 'shop_type']), $type === 'all' ? [] : ['shop_type' => $type]), fn ($v) => $v !== null && $v !== ''));
    $sfCoverService = app(\App\Services\CategoryImageService::class);

    // หน้าแรก (ยังไม่เลือกดูอะไร) = ธีม "โนวา" · หน้าค้นหา/หมวด ยังเป็นธีม V4
    $sfNova = $browseMode === 'home';
    $sfNovaVer = static fn (string $p) => is_file(public_path($p)) ? filemtime(public_path($p)) : 1;
@endphp

@if($sfNova)
    @push('styles')
        <link href="https://fonts.googleapis.com/css2?family=Trirong:wght@600;700&family=Cinzel:wght@600&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="{{ asset('theme-nova/nova.css') }}?v={{ $sfNovaVer('theme-nova/nova.css') }}">
        {{-- ซ่อนการ์ดไว้เผยตอนเลื่อนถึง — ถ้าสคริปต์โหลดไม่ขึ้นภายใน 3 วิ ให้โชว์ทุกอย่างตามปกติ --}}
        <script>document.documentElement.classList.add('nv-js');setTimeout(function(){if(!window.__nvReady){document.documentElement.classList.remove('nv-js');}},3000);</script>
    @endpush
    @push('scripts')
        <script src="{{ asset('theme-nova/nova.js') }}?v={{ $sfNovaVer('theme-nova/nova.js') }}" defer></script>
    @endpush
@endif

@if($sfNova)
    {{-- ธีมโนวา: เปลี่ยนตัวแปรสี V4 ทั้งหน้า (การ์ดสินค้า/ร้าน ชิป ปุ่ม แจ้งเตือน) เป็นกรมท่า-ทอง — ดู theme-nova/nova.css --}}
    @section('body_class', 'nv-body')
@endif

@section('content')
<x-theme-v4.shop-kit />
@if($sfNova)
<div class="nv-page">
    <x-nova.header active="home" />
    @include('storefront.nova.top')
    <div class="nv-sheet nv-sheet--2">
        <img class="nv-sheet__crest" src="{{ asset('images/nova/brand/tabbar-kanok-arch.webp') }}" alt="" aria-hidden="true" decoding="async">
@else
<x-theme-v4.public-header active="shop" :search="true" :search-value="$sfSearch" />
@endif

<main style="flex:1; padding-bottom:40px;">

    {{-- ════════ HERO (เฉพาะหน้าแรกของร้านค้า — ธีม V4 เดิม เมื่อปิดธีมโนวา) ════════ --}}

    @if($sfNova)
        @include('storefront.partials.brand-band')
    @endif

    {{-- ════════ หัวหมวด (เมื่อเลือกดูหมวด) ════════ --}}
    @if($browseMode === 'browse' && $activeCategory)
        @php
            $chMode = $categoryCover['mode'] ?? 'glyph';
            $chUrls = array_values(array_filter((array) ($categoryCover['urls'] ?? [])));
            $chTotal = method_exists($products, 'total') ? $products->total() : $products->count();
        @endphp
        <section class="sf-wrap" style="padding-top:22px;">
            <div data-tour="order.browse.category-head" style="position:relative; overflow:hidden; border-radius:24px; box-shadow:var(--card-shadow); background:var(--card-bg);">
                <div aria-hidden="true" style="position:absolute; inset:0; opacity:.35;">
                    @if($chMode === 'image' && ! empty($chUrls[0]))
                        <img src="{{ $chUrls[0] }}" alt="" style="width:100%; height:100%; object-fit:cover;" loading="lazy" onerror="this.style.display='none';">
                    @elseif($chMode === 'mosaic' && count($chUrls) > 1)
                        <div style="display:grid; grid-template-columns:repeat(4, 1fr); height:100%;">
                            @foreach(array_slice($chUrls, 0, 4) as $u)
                                <img src="{{ $u }}" alt="" style="width:100%; height:100%; object-fit:cover;" loading="lazy" onerror="this.style.display='none';">
                            @endforeach
                        </div>
                    @endif
                </div>
                <div aria-hidden="true" style="position:absolute; inset:0; background:linear-gradient(90deg, var(--card-bg) 20%, color-mix(in srgb, var(--card-bg) 60%, transparent) 100%);"></div>
                <div style="position:relative; padding:clamp(20px, 3.6vw, 34px);">
                    <nav class="sf-breadcrumb" aria-label="เส้นทางหมวดหมู่">
                        <a href="{{ route('storefront.index') }}">ร้านค้า</a>
                        @if($activeCategory->parent)
                            <span aria-hidden="true">/</span>
                            <a href="{{ route('storefront.index', ['category' => $activeCategory->parent->slug]) }}">{{ $activeCategory->parent->name }}</a>
                        @endif
                        <span aria-hidden="true">/</span>
                        <span style="color:var(--ink); font-weight:700;">{{ $activeCategory->name }}</span>
                    </nav>
                    <div style="display:flex; align-items:flex-start; gap:14px; margin-top:10px;">
                        <span class="tp-tile" style="width:58px; height:58px; border-radius:17px; padding:6px;"><img src="{{ \App\Support\Shop\CategoryIcons::forCategory($activeCategory, \App\Support\Shop\CategoryIcons::MAIN_SITE_SET) }}" alt="" width="96" height="96" style="width:100%; height:100%; object-fit:contain;" decoding="async"></span>
                        <div style="min-width:0;">
                            <h1 class="sf-h1">{{ $activeCategory->name }}</h1>
                            @if($activeCategory->description)
                                <p class="tp-muted" style="margin:6px 0 0; font-size:14px; line-height:1.6; max-width:640px;">{{ \Illuminate\Support\Str::limit($activeCategory->description, 180) }}</p>
                            @endif
                            <div style="margin-top:8px;"><span class="tp-pill tp-pill-soft">{{ number_format($chTotal) }} รายการ</span></div>
                        </div>
                    </div>
                    @if($activeCategory->children && $activeCategory->children->count() > 0)
                        <div class="sf-scroll" style="margin-top:14px;" data-tour="order.browse.categories">
                            @foreach($activeCategory->children as $child)
                                <a href="{{ route('storefront.index', ['category' => $child->slug]) }}" class="sf-chip"><img class="sf-chip-ic" src="{{ \App\Support\Shop\CategoryIcons::forCategory($child, \App\Support\Shop\CategoryIcons::MAIN_SITE_SET) }}" alt="" width="48" height="48" loading="lazy" decoding="async">{{ $child->name }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- ════════ FLASH DEALS (ดีลที่ยืนยันกับปลายทางแล้วเท่านั้น) — ธีมโนวามีแถบดีลของตัวเองใน nova/top ════════ --}}

    {{-- ════════ หมวดหมู่ (หน้าแรก) — ธีมโนวาใช้การ์ดหมวดหมู่ในแถบกลางคืนแทน ════════ --}}

    {{-- ════════ ร้านค้าแนะนำ ════════ --}}
    <section class="sf-wrap sf-section" data-tour="order.browse.stores">
        <div class="sf-section-h">
            <div>
                <div class="sf-kicker">FEATURED STORES</div>
                <h2 class="sf-title">ร้านค้าแนะนำ</h2>
            </div>
            <a href="{{ route('storefront.stores') }}" class="tp-btn" style="text-decoration:none;">ดูร้านทั้งหมด <i class="fas fa-arrow-right"></i></a>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:14px;">
            <x-theme-v4.store-card :official="true" :count="$stats['official'] ?? null" />
            @foreach(($featuredStores ?? collect())->take(6) as $fStore)
                <x-theme-v4.store-card :store="$fStore" :products="$fStore->products" />
            @endforeach
        </div>
    </section>

    {{-- ════════ ตัวกรองที่ใช้อยู่ ════════ --}}
    @if($sfTag !== '' || $sfSearch !== '' || $sfCategory !== '' || request()->boolean('deals'))
        <section class="sf-wrap" style="padding-top:18px;">
            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:8px;" data-tour="order.browse.filters">
                <span class="tp-muted" style="font-size:12.5px; font-weight:600;">กำลังกรอง:</span>
                @if($sfSearch !== '')
                    <a href="{{ route('storefront.index', array_filter(request()->except(['search', 'q', 'page']))) }}" class="sf-chip is-on" title="ลบตัวกรองนี้">ค้นหา: “{{ \Illuminate\Support\Str::limit($sfSearch, 30) }}” <i class="fas fa-xmark"></i></a>
                @endif
                @if($sfTag !== '')
                    <a href="{{ route('storefront.index', array_filter(request()->except(['tag', 'page']))) }}" class="sf-chip is-on" title="ลบตัวกรองนี้">แท็ก: {{ \Illuminate\Support\Str::limit($sfTag, 30) }} <i class="fas fa-xmark"></i></a>
                @endif
                @if($sfCategory !== '')
                    <a href="{{ route('storefront.index', array_filter(request()->except(['category', 'page']))) }}" class="sf-chip is-on" title="ลบตัวกรองนี้">หมวด: {{ $activeCategory->name ?? \Illuminate\Support\Str::limit($sfCategory, 30) }} <i class="fas fa-xmark"></i></a>
                @endif
                @if(request()->boolean('deals'))
                    <a href="{{ route('storefront.index', array_filter(request()->except(['deals', 'page']))) }}" class="sf-chip is-on" title="ลบตัวกรองนี้">เฉพาะดีลเด็ด <i class="fas fa-xmark"></i></a>
                @endif
                <a href="{{ route('storefront.index') }}" class="sf-chip">ล้างตัวกรองทั้งหมด</a>
            </div>
        </section>
    @endif

    {{-- ════════ สินค้าทั้งหมด ════════ --}}
    <section class="sf-wrap sf-section" id="products">
        @if($sfNova)
            <div class="sf-section-h nv-sec--decor">
                <div>
                    <div class="sf-kicker">ALL PRODUCTS</div>
                    <h2 class="sf-title">สินค้า<em>ทั้งหมด</em></h2>
                </div>
                <img class="nv-deco nv-hide-m" src="{{ asset('images/nova/deco/bag.webp') }}" alt="" aria-hidden="true" loading="lazy" decoding="async" style="--x:262px;--y:-26px;--w:84px;--z:10;--t:9s;--r0:-6deg;--r1:2deg">
            </div>
        @endif
        <div class="tp-card" style="padding:clamp(14px, 2.4vw, 22px);">
            <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-bottom:16px;">
                <div class="sf-scroll" style="padding-bottom:4px;" role="tablist" aria-label="ประเภทร้าน" data-tour="order.browse.tabs">
                    @foreach($sfTabs as $tabKey => $tab)
                        <a href="{{ $sfTabUrl($tabKey) }}#products" role="tab" aria-selected="{{ $sfShopType === $tabKey ? 'true' : 'false' }}"
                           class="sf-chip {{ $sfShopType === $tabKey ? 'is-on' : '' }}">
                            <i class="fas {{ $tab['icon'] }}"></i> {{ $tab['label'] }}
                            <span class="tp-num" style="opacity:.8;">{{ number_format($tab['count']) }}</span>
                        </a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('storefront.index') }}#products" style="display:flex; align-items:center; gap:8px;" data-tour="order.browse.sort">
                    @foreach(request()->except(['sort_by', 'page']) as $qk => $qv)
                        @if(is_scalar($qv))
                            <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
                        @endif
                    @endforeach
                    <label for="sf-sort" class="tp-muted" style="font-size:12.5px; font-weight:600; white-space:nowrap;">เรียงตาม</label>
                    <select id="sf-sort" name="sort_by" class="tp-input" style="height:44px; padding:0 12px; width:auto; min-width:150px;" onchange="this.form.submit()">
                        @foreach($sfSortOptions as $sk => $sl)
                            <option value="{{ $sk }}" @selected($sfSortBy === $sk)>{{ $sl }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="tp-btn">ใช้</button></noscript>
                </form>
            </div>

            @if($products->count() > 0)
                <div x-data="tpStorefrontMore({{ \Illuminate\Support\Js::from([
                        'url' => route('storefront.products'),
                        'page' => $products->currentPage(),
                        'hasMore' => $products->hasMorePages(),
                        'total' => $products->total(),
                        'shown' => $products->count(),
                    ]) }})">
                <div class="sf-grid" data-tour="order.browse.grid">
                    @foreach($products as $product)
                        <x-theme-v4.product-card :product="$product" :favorited="in_array((int) $product->id, $sfFavIds, true)" />
                    @endforeach

                    {{-- สินค้าที่โหลดเพิ่ม (หน้าตาเดียวกับการ์ดด้านบน) --}}
                    <template x-for="p in items" :key="p.id">
                        <article class="sf-card">
                            <a :href="p.url">
                                <div class="sf-media">
                                    <img :src="p.main_image_url" :alt="p.name" loading="lazy" decoding="async">
                                    <div class="sf-badges">
                                        <template x-if="p.is_affiliate"><span class="sf-badge" style="background:var(--sf-lazada, #0f146d);" x-text="p.external_platform === 'aliexpress' ? 'AliExpress' : 'Lazada'"></span></template>
                                        <template x-if="p.discount > 0"><span class="sf-badge sf-badge-sale" x-text="'-' + p.discount + '%'"></span></template>
                                        <template x-if="p.is_featured"><span class="sf-badge sf-badge-gold">แนะนำ</span></template>
                                    </div>
                                    <template x-if="p.free_shipping && !p.is_affiliate"><span class="sf-ribbon">ส่งฟรี</span></template>
                                </div>
                                <div class="sf-body">
                                    <div class="sf-name" x-text="p.name"></div>
                                    <div style="display:flex; align-items:baseline; gap:7px; flex-wrap:wrap;">
                                        <span class="sf-price" x-text="'฿' + Number(p.price || 0).toLocaleString('th-TH')"></span>
                                        <template x-if="p.compare_at_price && Number(p.compare_at_price) > Number(p.price || 0)">
                                            <span class="sf-compare" x-text="'฿' + Number(p.compare_at_price).toLocaleString('th-TH')"></span>
                                        </template>
                                    </div>
                                    <div class="sf-meta">
                                        <template x-if="Number(p.rating_average) > 0"><span><span class="sf-stars">★</span> <span x-text="Number(p.rating_average).toFixed(1)"></span></span></template>
                                        <template x-if="Number(p.sales_count) > 0"><span x-text="'ขายแล้ว ' + Number(p.sales_count).toLocaleString('th-TH')"></span></template>
                                        <template x-if="Number(p.pv) > 0"><span class="sf-points"><i class="fas fa-star"></i> <span x-text="'คะแนนสะสม ' + Number(p.pv).toLocaleString('th-TH')"></span></span></template>
                                    </div>
                                </div>
                            </a>
                            <div class="sf-card-cta">
                                <template x-if="p.is_affiliate"><a :href="p.url" class="tp-btn" style="text-decoration:none;"><i class="fas fa-eye"></i> ดูรายละเอียด</a></template>
                                <template x-if="!p.is_affiliate"><button type="button" class="tp-btn tp-btn-primary" @click="window.tpShop.addToCart(p.id, 1, { button: $el })"><i class="fas fa-cart-plus"></i> ใส่ตะกร้า</button></template>
                            </div>
                        </article>
                    </template>
                </div>

                    <div style="display:flex; flex-direction:column; align-items:center; gap:10px; margin-top:18px;" data-tour="order.browse.more">
                        <button type="button" class="sf-btn3d" x-show="hasMore" @click="loadMore()" :disabled="loading">
                            <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-chevron-down'"></i>
                            <span x-text="loading ? 'กำลังโหลด...' : 'โหลดสินค้าเพิ่มเติม'"></span>
                        </button>
                        <p x-show="error" x-cloak x-text="error" class="sf-note sf-note-err" style="margin:0;" role="alert"></p>
                        <p class="tp-muted" style="margin:0; font-size:12.5px;">แสดง <span class="tp-num" style="font-weight:800; color:var(--ink);" x-text="shown"></span> จาก <span class="tp-num" style="font-weight:800; color:var(--ink);" x-text="total"></span> รายการ</p>
                    </div>
                </div>
            @else
                <div style="text-align:center; padding:40px 12px;" data-tour="order.browse.empty">
                    <div style="font-size:46px;" aria-hidden="true">🔎</div>
                    <h3 style="margin:10px 0 6px; font-size:18px; font-weight:800; color:var(--ink);">ไม่พบสินค้า</h3>
                    <p class="tp-muted" style="margin:0 0 16px; font-size:13.5px;">ลองค้นหาด้วยคำอื่น หรือล้างตัวกรอง</p>
                    <a href="{{ route('storefront.index') }}" class="sf-btn3d">ดูสินค้าทั้งหมด</a>
                </div>
            @endif
        </div>
    </section>

    {{-- ════════ จุดเด่น + รับข่าวสาร (หน้าแรก V4 — ธีมโนวาใช้ส่วนสร้างรายได้/แถบแอปแทน) ════════ --}}
</main>

@if($sfNova)
        @include('storefront.nova.bottom')
    </div>
    <x-nova.footer />
    <x-nova.guide />
    <div class="nv-toast" id="nv-toast" role="status" aria-live="polite"></div>
</div>
@else
<x-theme-v4.public-footer />
@endif
<x-eve.widget surface="storefront" />
@endsection

@push('scripts')
<script>
    /**
     * โหลดสินค้าเพิ่ม (กดปุ่มเท่านั้น) — ใช้ query เดิมของหน้า + page ถัดไป
     */
    function tpStorefrontMore(cfg) {
        return {
            items: [],
            page: cfg.page,
            hasMore: !!cfg.hasMore,
            total: cfg.total,
            shown: cfg.shown,
            loading: false,
            error: '',
            async loadMore() {
                if (this.loading || !this.hasMore) { return; }
                this.loading = true;
                this.error = '';
                try {
                    const params = new URLSearchParams(window.location.search);
                    params.set('page', this.page + 1);
                    const res = await fetch(cfg.url + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) { throw new Error('HTTP ' + res.status); }
                    const data = await res.json();
                    const list = Array.isArray(data.products) ? data.products : [];
                    const seen = new Set(this.items.map(p => p.id));
                    list.forEach(p => { if (!seen.has(p.id)) { this.items.push(p); } });
                    this.page = data.current_page || (this.page + 1);
                    this.hasMore = !!data.has_more && list.length > 0;
                    this.total = data.total || this.total;
                    this.shown = cfg.shown + this.items.length;
                } catch (e) {
                    this.error = 'โหลดสินค้าเพิ่มไม่สำเร็จ กรุณาลองกดอีกครั้ง';
                } finally {
                    this.loading = false;
                }
            }
        };
    }
</script>
@endpush
