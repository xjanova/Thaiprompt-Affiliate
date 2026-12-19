{{--
 | ตัววาดหน้าร้านตามเทมเพลต V5 — ใช้ร่วมกัน: หน้าร้านจริง (vendor-store.show-custom) + หน้าตัวอย่างใน Store Builder (seller.store.layout-preview)
 |
 | ตัวแปร:
 |   $store, $layoutSettings, $products (paginator|null), $categories, $featuredProducts, $stats
 |   $coupons   array<int, array> จาก StorefrontService::couponCard()
 |   $reviews   ['stats' => [...], 'items' => array<int, array> จาก reviewCard()]
 |   $isFollowing bool · $contact array|null (StorefrontService::contactLink) · $isPreview bool
 |
 | ทุกส่วนห่อด้วย .sf-sec[data-sf-section] — หน้า Store Builder ใช้คลิกเลือก/เลื่อนไปยังส่วนที่กำลังแก้ (postMessage)
 --}}
@php
    $sfTemplate = \App\Support\Shop\StorefrontTemplates::get($layoutSettings->layout_style);
    $sfPreview = (bool) ($isPreview ?? false);
    $sfSections = \App\Support\Shop\StorefrontTemplates::sections();
    $sfA = \App\Support\Shop\StoreTheme::brand($layoutSettings->primary_color ?? null, $sfTemplate['palette']['accent']);
    $sfB = \App\Support\Shop\StoreTheme::brand($layoutSettings->secondary_color ?? null, $sfTemplate['palette']['accent_light']);
    $sfC = \App\Support\Shop\StoreTheme::brand($layoutSettings->accent_color ?? null, $sfTemplate['palette']['sale']);
    $sfMap = [
        'header' => 'vendor-store.sections.header',
        'slider' => 'vendor-store.sections.slider',
        'coupons' => 'vendor-store.sections.coupons',
        'categories' => 'vendor-store.sections.categories',
        'featured_products' => 'vendor-store.sections.featured-products',
        'promotion' => 'vendor-store.sections.promotion',
        'all_products' => 'vendor-store.sections.all-products',
        'reviews' => 'vendor-store.sections.reviews',
        'footer' => 'vendor-store.sections.footer',
    ];
    // หน้าตัวอย่างแสดงทุกส่วน (ส่วนที่ปิดอยู่จะจางลง) เพื่อให้ผู้ขายคลิกเลือกแก้ได้ · หน้าจริงแสดงเฉพาะส่วนที่เปิด
    $sfOrder = $sfPreview
        ? \App\Support\Shop\StorefrontTemplates::normalizeOrder($layoutSettings->sections_order)
        : $layoutSettings->getOrderedSections();
    $sfVisible = \App\Support\Shop\StorefrontTemplates::normalizeVisibility($layoutSettings->sections_visibility);
    $sfData = [
        'store' => $store,
        'layoutSettings' => $layoutSettings,
        'products' => $products ?? null,
        'categories' => $categories ?? collect(),
        'featuredProducts' => $featuredProducts ?? collect(),
        'stats' => $stats ?? [],
        'coupons' => $coupons ?? [],
        'reviews' => $reviews ?? ['stats' => ['average' => 0, 'total' => 0, 'distribution_percent' => []], 'items' => []],
        'isFollowing' => (bool) ($isFollowing ?? false),
        'contact' => $contact ?? null,
        'template' => $sfTemplate,
        'isPreview' => $sfPreview,
    ];
@endphp

@include('vendor-store.partials.template-styles')

<main class="sf-tpl {{ $sfPreview ? 'is-preview' : '' }}" data-sf-tpl="{{ $sfTemplate['key'] }}"
      style="flex:1; padding-bottom:48px; --store-a: {{ $sfA }}; --store-b: {{ $sfB }}; --store-c: {{ $sfC }};">
    @foreach($sfOrder as $sfKey)
        @if(isset($sfMap[$sfKey]))
            <div class="sf-sec" data-sf-section="{{ $sfKey }}" data-sf-label="{{ $sfSections[$sfKey]['label'] ?? $sfKey }}"
                 @if($sfPreview && ! ($sfVisible[$sfKey] ?? true)) style="opacity:.35;" title="ส่วนนี้ซ่อนอยู่" @endif>
                @include($sfMap[$sfKey], $sfData)
            </div>
        @endif
    @endforeach
</main>

@if($sfPreview)
    {{-- สื่อสารกับหน้า Store Builder (หน้าแม่โดเมนเดียวกัน): คลิกส่วน → แจ้งหน้าแม่ · หน้าแม่สั่งไฮไลต์/เลื่อนไปยังส่วน --}}
    <script>
        (function () {
            var parentOrigin = window.location.origin;
            document.addEventListener('click', function (e) {
                var a = e.target.closest('a[href], button');
                var sec = e.target.closest('.sf-sec');
                if (a && !(a.tagName === 'A' && a.getAttribute('href') === '#')) { e.preventDefault(); }
                if (sec && window.parent !== window) {
                    window.parent.postMessage({ type: 'sf:select', section: sec.dataset.sfSection }, parentOrigin);
                }
            }, true);
            document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
            window.addEventListener('message', function (e) {
                if (e.origin !== parentOrigin || !e.data || e.data.type !== 'sf:focus') { return; }
                document.querySelectorAll('.sf-sec.sf-focus').forEach(function (el) { el.classList.remove('sf-focus'); });
                var el = document.querySelector('.sf-sec[data-sf-section="' + String(e.data.section).replace(/[^a-z_]/g, '') + '"]');
                if (el) {
                    el.classList.add('sf-focus');
                    if (e.data.scroll !== false) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                }
            });
            if (window.parent !== window) { window.parent.postMessage({ type: 'sf:ready' }, parentOrigin); }
        })();
    </script>
@endif
