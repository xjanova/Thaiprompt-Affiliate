{{--
 | ร้านค้าทั้งหมด — ธีม V4 (frontend-v4) แยกร้านตลาดไทยพร้อมกับร้าน e-commerce
 | ข้อมูลจาก StorefrontController@stores:
 |   $sections  [market|ecommerce => {shops: paginator, categories, starred: id[]}]
 |   $type      market|ecommerce|null (null = แสดงทั้งสองส่วน)
 |   $filters   {search, category, featured, starred, sort}
 |   $counts    จำนวนร้านแต่ละแบบ (ไม่รวมตัวกรอง)
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ร้านค้าทั้งหมด')
@section('meta_description', 'รวมร้านตลาดไทยพร้อมใกล้บ้าน และร้าน e-commerce ส่งทั่วไทย เลือกตามหมวด ร้านแนะนำ หรือร้านที่คุณติดดาวไว้')

@php
    $stKinds = [
        'market' => ['icon' => '🧺', 'name' => 'ตลาดไทยพร้อม', 'desc' => 'อาหาร ของสด รถเข็น จากร้านใกล้บ้าน'],
        'ecommerce' => ['icon' => '🛍️', 'name' => 'ร้าน e-commerce', 'desc' => 'สินค้าทั่วไป ส่งพัสดุทั่วไทย'],
    ];

    // ลิงก์ที่คงตัวกรองเดิมไว้ แล้วเปลี่ยนเฉพาะค่าที่ส่งมา (หน้ากลับไปหน้า 1 เสมอ)
    $stUrl = fn (array $change = []) => route('storefront.stores', array_filter(array_merge([
        'type' => $type,
        'category' => $filters['category'],
        'search' => $filters['search'],
        'featured' => $filters['featured'] ? 1 : null,
        'starred' => $filters['starred'] ? 1 : null,
        'sort_by' => $filters['sort'] === 'recommended' ? null : $filters['sort'],
    ], $change)));

    $stPlain = $filters['search'] === '' && $filters['category'] === '' && ! $filters['featured'] && ! $filters['starred'];
    $stTotal = collect($sections)->sum(fn ($s) => $s['shops']->total());
@endphp

@push('styles')
<style>
    .st-types { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px; }
    .st-type { display:flex; align-items:center; gap:12px; min-width:0; padding:14px 16px; border-radius:20px; text-decoration:none; color:var(--ink); background:var(--card-bg); box-shadow:var(--card-shadow); border:2px solid transparent; }
    .st-type-ic { font-size:28px; line-height:1; flex:none; }
    .st-type-n { font-weight:800; font-size:15px; }
    .st-type-d { font-size:12px; color:var(--ink2); }
    .st-market { --st-c:var(--sf-ok, #4f9e7e); }
    .st-ecommerce { --st-c:var(--accent2); }
    .st-all { --st-c:var(--accent1); }
    .st-type.is-on { border-color:var(--st-c); background:color-mix(in srgb, var(--st-c) 14%, var(--card-bg)); }
    .st-sec { margin-top:22px; padding:18px; border-radius:24px; border-top:5px solid var(--st-c); background:color-mix(in srgb, var(--st-c) 7%, transparent); }
    .st-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:14px; }
    .st-item { position:relative; display:grid; min-width:0; }
    .st-item .sf-fav.st-star.is-on, .st-item .sf-fav.st-star.is-on i { color:var(--sf-star, #e6b347) !important; }
    @media (max-width: 640px) {
        .st-types { gap:8px; }
        .st-type { flex-direction:column; text-align:center; gap:4px; padding:10px 6px; }
        .st-type-n { font-size:11.5px; }
        .st-type-n span { display:block; white-space:nowrap; }
        .st-type-d { display:none; }
        .st-sec { padding:14px 10px; }
    }
</style>
@endpush

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="shop" :search="true" />

<main style="flex:1; padding-bottom:40px;">
    <section class="sf-wrap" style="padding-top:24px;">
        <nav class="sf-breadcrumb" aria-label="เส้นทาง">
            <a href="{{ route('storefront.index') }}">ร้านค้า</a>
            <span aria-hidden="true">/</span>
            <span>ร้านค้าทั้งหมด</span>
        </nav>
        <h1 class="sf-h1" style="margin:8px 0 16px;">ร้านค้าทั้งหมด</h1>

        {{-- เลือกแบบร้าน (หมวดของแต่ละแบบไม่เหมือนกัน — เปลี่ยนแบบแล้วล้างหมวด) --}}
        <nav class="st-types" data-tour="site.stores.type" aria-label="แบบร้าน">
            <a href="{{ $stUrl(['type' => null, 'category' => null]) }}" class="st-type st-all {{ $type ? '' : 'is-on' }}" @if(! $type) aria-current="page" @endif>
                <span class="st-type-ic" aria-hidden="true">🏪</span>
                <span><span class="st-type-n"><span>ทั้งหมด</span> <span>({{ number_format(array_sum($counts)) }})</span></span><br><span class="st-type-d">ดูทั้งสองแบบ แยกคนละส่วน</span></span>
            </a>
            @foreach($stKinds as $key => $kind)
                <a href="{{ $stUrl(['type' => $key, 'category' => null]) }}" class="st-type st-{{ $key }} {{ $type === $key ? 'is-on' : '' }}" @if($type === $key) aria-current="page" @endif>
                    <span class="st-type-ic" aria-hidden="true">{{ $kind['icon'] }}</span>
                    <span><span class="st-type-n"><span>{{ $kind['name'] }}</span> <span>({{ number_format($counts[$key]) }})</span></span><br><span class="st-type-d">{{ $kind['desc'] }}</span></span>
                </a>
            @endforeach
        </nav>
    </section>

    <section class="sf-wrap" style="padding-top:16px;">
        <div class="tp-card" style="display:flex; flex-wrap:wrap; align-items:center; gap:12px; justify-content:space-between;">
            <form data-tour="site.stores.search" method="GET" action="{{ route('storefront.stores') }}" role="search" style="flex:1 1 260px; display:flex; gap:8px; max-width:520px;">
                @foreach(['type' => $type, 'category' => $filters['category'], 'featured' => $filters['featured'] ? 1 : null, 'starred' => $filters['starred'] ? 1 : null, 'sort_by' => $filters['sort']] as $k => $v)
                    @if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                @endforeach
                <label for="st-search" style="position:absolute; left:-9999px;">ค้นหาร้านค้า</label>
                <input id="st-search" type="search" name="search" value="{{ $filters['search'] }}" maxlength="100" class="tp-input" placeholder="ค้นหาชื่อร้าน..." style="height:44px;">
                <button type="submit" class="tp-btn tp-btn-primary" style="height:44px;"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
            </form>
            <div data-tour="site.stores.filter" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                <a href="{{ $stUrl(['featured' => $filters['featured'] ? null : 1]) }}" class="sf-chip {{ $filters['featured'] ? 'is-on' : '' }}"><i class="fas fa-award"></i> ร้านแนะนำ</a>
                <a href="{{ $stUrl(['starred' => $filters['starred'] ? null : 1]) }}" class="sf-chip {{ $filters['starred'] ? 'is-on' : '' }}"><i class="fas fa-star"></i> ที่ติดดาว</a>
                <form method="GET" action="{{ route('storefront.stores') }}" style="display:flex; align-items:center; gap:6px;">
                    @foreach(['type' => $type, 'category' => $filters['category'], 'search' => $filters['search'], 'featured' => $filters['featured'] ? 1 : null, 'starred' => $filters['starred'] ? 1 : null] as $k => $v)
                        @if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <label for="st-sort" class="tp-muted" style="font-size:12.5px; font-weight:600;">เรียง</label>
                    <select id="st-sort" name="sort_by" class="tp-input" style="height:44px; width:auto; padding:0 12px;" onchange="this.form.submit()">
                        @foreach(\App\Services\Shop\StoreDirectory::SORTS as $sk => $sl)
                            <option value="{{ $sk }}" @selected($filters['sort'] === $sk)>{{ $sl }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
    </section>

    @if($stTotal === 0 && ! $stPlain)
        <section class="sf-wrap">
            <div data-tour="site.stores.empty" class="tp-card" style="text-align:center; padding:40px 16px; margin-top:22px;">
                <div style="font-size:44px;" aria-hidden="true">{{ $filters['starred'] ? '⭐' : '🏪' }}</div>
                @if($filters['starred'] && auth()->guest())
                    <h2 style="margin:10px 0 6px; font-size:18px; font-weight:800; color:var(--ink);">เข้าสู่ระบบเพื่อดูร้านที่ติดดาว</h2>
                    <p class="tp-muted" style="margin:0 0 14px; font-size:13.5px;">ติดดาวร้านที่ชอบไว้ แล้วกลับมาหาได้เร็วในที่เดียว</p>
                    <a href="{{ route('login') }}" class="sf-btn3d">เข้าสู่ระบบ</a>
                @else
                    <h2 style="margin:10px 0 6px; font-size:18px; font-weight:800; color:var(--ink);">{{ $filters['starred'] ? 'ยังไม่มีร้านที่ติดดาวตามเงื่อนไขนี้' : 'ไม่พบร้านค้า' }}</h2>
                    <p class="tp-muted" style="margin:0 0 14px; font-size:13.5px;">{{ $filters['starred'] ? 'กดรูปดาวบนการ์ดร้านเพื่อเก็บร้านที่ชอบไว้' : 'ลองค้นหาด้วยชื่ออื่น เปลี่ยนตัวกรอง หรือดูร้านทั้งหมด' }}</p>
                    <a href="{{ route('storefront.stores') }}" class="sf-btn3d">ดูร้านทั้งหมด</a>
                @endif
            </div>
        </section>
    @else
        <div class="sf-wrap" data-tour="site.stores.grid">
            @foreach($sections as $key => $section)
                @php $shops = $section['shops']; @endphp
                <section class="st-sec st-{{ $key }}" aria-labelledby="st-h-{{ $key }}">
                    <div class="sf-section-h" style="margin-bottom:12px;">
                        <div>
                            <h2 id="st-h-{{ $key }}" class="sf-title" style="margin:0;"><span aria-hidden="true">{{ $stKinds[$key]['icon'] }}</span> {{ $stKinds[$key]['name'] }}</h2>
                            <div class="tp-muted" style="font-size:13px; margin-top:2px;">{{ $stKinds[$key]['desc'] }} · {{ number_format($shops->total()) }} ร้าน</div>
                        </div>
                        @if(! $type && $shops->hasMorePages())
                            <a href="{{ $stUrl(['type' => $key]) }}" class="tp-btn" style="text-decoration:none;">ดูทั้งหมด <i class="fas fa-arrow-right"></i></a>
                        @endif
                    </div>

                    @if($section['categories']->isNotEmpty())
                        <nav class="sf-scroll" aria-label="หมวดของ{{ $stKinds[$key]['name'] }}">
                            <a href="{{ $stUrl(['type' => $key, 'category' => null]) }}" class="sf-chip {{ $type === $key && $filters['category'] === '' ? 'is-on' : '' }}">ทุกหมวด</a>
                            @foreach($section['categories'] as $cat)
                                <a href="{{ $stUrl(['type' => $key, 'category' => $cat->slug]) }}" class="sf-chip {{ $filters['category'] === $cat->slug ? 'is-on' : '' }}"><img class="sf-chip-ic" src="{{ \App\Support\Shop\CategoryIcons::forCategory($cat, \App\Support\Shop\CategoryIcons::MAIN_SITE_SET) }}" alt="" width="48" height="48" loading="lazy" decoding="async">{{ $cat->name }}</a>
                            @endforeach
                        </nav>
                    @endif

                    <div class="st-grid">
                        @if($key === 'ecommerce' && $stPlain && $shops->onFirstPage() && \App\Models\Product::officialShopOpen())
                            <div class="st-item"><x-theme-v4.store-card :official="true" :kind="true" /></div>
                        @endif
                        @foreach($shops as $shop)
                            @php $starred = in_array((int) $shop->id, $section['starred'], true); @endphp
                            <div class="st-item">
                                @if($key === 'market')
                                    <x-theme-v4.market-shop-card :shop="$shop" />
                                @else
                                    <x-theme-v4.store-card :store="$shop" :products="$shop->products" :kind="true" />
                                @endif
                                <button type="button" class="sf-fav st-star {{ $starred ? 'is-on' : '' }}" onclick="stToggleStar(this)"
                                        data-kind="{{ $key }}" data-on="{{ $starred ? 1 : 0 }}"
                                        data-url="{{ $key === 'market' ? route('taladsod.shop.follow', $shop->id) : route('user.interactions.stores.follow', $shop->id) }}"
                                        aria-pressed="{{ $starred ? 'true' : 'false' }}" aria-label="ติดดาวร้านนี้" title="ติดดาวร้านนี้">
                                    <i class="{{ $starred ? 'fas' : 'far' }} fa-star"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>

                    @if($shops->isEmpty() && ! ($key === 'ecommerce' && $stPlain))
                        <p class="tp-muted" style="margin:6px 0; font-size:13.5px;">ไม่มีร้านแบบนี้ตามเงื่อนไขที่เลือก</p>
                    @endif

                    @if($type && $shops->hasPages())
                        <div data-tour="site.stores.pager" style="margin-top:20px;">
                            {{ $shops->withQueryString()->links('vendor.pagination.tp-v4') }}
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</main>

<x-theme-v4.public-footer />
<x-eve.widget surface="storefront" />
@endsection

@push('scripts')
<script>
    // ติดดาว = ติดตามร้าน (ระบบเดียวกับแอป) — ตลาดไทยพร้อมใช้ POST/DELETE ส่วนร้าน e-commerce ใช้ POST สลับสถานะ
    async function stToggleStar(btn) {
        const shop = window.tpShop;
        if (shop.config.isGuest) {
            shop.notify('กรุณาเข้าสู่ระบบเพื่อติดดาวร้าน', 'info');
            setTimeout(function () { window.location.href = shop.config.loginUrl; }, 700);
            return;
        }
        if (btn.dataset.busy === '1') { return; }
        btn.dataset.busy = '1';

        const paint = function (on) {
            btn.dataset.on = on ? '1' : '0';
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.querySelector('i').className = (on ? 'fas' : 'far') + ' fa-star';
        };
        const was = btn.dataset.on === '1';
        paint(!was);

        try {
            const res = await fetch(btn.dataset.url, {
                method: btn.dataset.kind === 'market' && was ? 'DELETE' : 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': shop.csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: '{}'
            });
            if (res.status === 419) {
                shop.notify('หน้านี้เปิดค้างไว้นานเกินไป กำลังโหลดใหม่...', 'error');
                setTimeout(function () { window.location.reload(); }, 900);
                paint(was);
                return;
            }
            const data = await res.json().catch(function () { return null; });
            if (!res.ok || !data || data.success === false) {
                paint(was);
                const reason = res.status < 500 && data ? ((data.error && data.error.message) || data.message) : '';
                shop.notify(reason || 'ติดดาวไม่สำเร็จ กรุณาลองใหม่', 'error');
                return;
            }
            const on = typeof data.following === 'boolean' ? data.following : !was;
            paint(on);
            shop.notify(on ? 'ติดดาวร้านแล้ว ดูได้ที่ปุ่ม "ที่ติดดาว"' : 'เอาดาวออกแล้ว', 'success');
        } catch (e) {
            paint(was);
            shop.notify('เชื่อมต่อไม่สำเร็จ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่', 'error');
        } finally {
            btn.dataset.busy = '0';
        }
    }
</script>
@endpush
