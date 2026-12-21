{{--
 | Store Builder V5 — ปรับแต่งหน้าร้าน (/seller/store/layout) ตามแบบที่เจ้าของอนุมัติ (docs/design/store-v5/01-store-builder.png)
 |
 | ซ้าย: แท็บ "ส่วนต่าง ๆ" (ลากเรียง + เปิด/ปิด) · "เทมเพลต" (3 แบบ) · "ธีม & SEO"
 | กลาง: ตัวอย่างหน้าร้านจริงใน iframe (เดสก์ท็อป/แท็บเล็ต/มือถือ) — คลิกส่วนไหนในตัวอย่าง = เปิดแผงตั้งค่าส่วนนั้น
 | ขวา: แผงตั้งค่าของส่วนที่เลือก
 | จอเล็กกว่า 1280px: 3 คอลัมน์กลายเป็นแท็บ "ส่วนของร้าน / ตั้งค่า / ตัวอย่าง"
 |
 | บันทึกอัตโนมัติทุกครั้งที่แก้ (หน่วง ~0.7 วินาที) ผ่าน endpoint เดิมของ StoreLayoutController แล้วรีโหลดตัวอย่าง
 | หน้าร้านจริงใช้ค่าที่บันทึกทันที (เหมือนหน้าเดิม)
 | ข้อมูลจาก StoreLayoutController@index: $store, $layoutSettings, $templates, $sectionDefs, $sectionsOrder, $sectionsVisibility, $templateKey
 --}}
@extends('layouts.seller-v4')

@section('title', 'ปรับแต่งหน้าร้าน - '.($store->store_name ?? 'ร้านค้าของคุณ'))

@php
    $sbImg = fn ($path) => \App\Support\Shop\StoreTheme::image($path);
    $sbState = [
        // ส่วนหัวร้าน
        'show_store_logo' => (bool) $layoutSettings->show_store_logo,
        'show_store_name' => (bool) $layoutSettings->show_store_name,
        'show_store_description' => (bool) $layoutSettings->show_store_description,
        'show_store_stats' => (bool) $layoutSettings->show_store_stats,
        'header_height' => max(200, min(480, (int) ($layoutSettings->header_height ?: 300))),
        'header_image' => $layoutSettings->header_image,
        'header_image_url' => $sbImg($layoutSettings->header_image),
        // สี
        'primary_color' => \App\Support\Shop\StoreTheme::color($layoutSettings->primary_color, '#d4a84b'),
        'secondary_color' => \App\Support\Shop\StoreTheme::color($layoutSettings->secondary_color, '#f3d58a'),
        'accent_color' => \App\Support\Shop\StoreTheme::color($layoutSettings->accent_color, '#b8862f'),
        // สไลด์
        'slider_enabled' => (bool) $layoutSettings->slider_enabled,
        'slider_autoplay_speed' => max(2000, min(10000, (int) ($layoutSettings->slider_autoplay_speed ?: 5000))),
        'slider_show_arrows' => (bool) $layoutSettings->slider_show_arrows,
        'slider_show_dots' => (bool) $layoutSettings->slider_show_dots,
        'slider_effect' => ($layoutSettings->slider_effect ?? 'fade') === 'slide' ? 'slide' : 'fade',
        'slider_images' => collect(is_array($layoutSettings->slider_images) ? $layoutSettings->slider_images : [])
            ->filter(fn ($s) => is_array($s))
            ->map(fn ($s) => [
                'image' => (string) ($s['image'] ?? ''),
                'url' => $sbImg($s['image'] ?? null),
                'title' => (string) ($s['title'] ?? ''),
                'subtitle' => (string) ($s['subtitle'] ?? ''),
                'link' => (string) ($s['link'] ?? ''),
            ])->values()->all(),
        // หมวดหมู่ / สินค้าแนะนำ / โปร
        'show_categories' => (bool) $layoutSettings->show_categories,
        'categories_title' => (string) ($layoutSettings->categories_title ?? ''),
        'show_featured_products' => (bool) $layoutSettings->show_featured_products,
        'featured_title' => (string) ($layoutSettings->featured_title ?? ''),
        'featured_products_count' => max(4, min(24, (int) ($layoutSettings->featured_products_count ?: 8))),
        'show_promotion_banner' => (bool) $layoutSettings->show_promotion_banner,
        'promotion_image' => $layoutSettings->promotion_image,
        'promotion_image_url' => $sbImg($layoutSettings->promotion_image),
        'promotion_text' => (string) ($layoutSettings->promotion_text ?? ''),
        'promotion_link' => (string) ($layoutSettings->promotion_link ?? ''),
        // สินค้าทั้งหมด
        'products_per_row' => max(2, min(6, (int) ($layoutSettings->products_per_row ?: 4))),
        'show_sidebar' => (bool) $layoutSettings->show_sidebar,
        'sidebar_position' => ($layoutSettings->sidebar_position ?? 'left') === 'right' ? 'right' : 'left',
        // ท้ายร้าน + โซเชียล
        'show_footer' => (bool) $layoutSettings->show_footer,
        'footer_content' => (string) ($layoutSettings->footer_content ?? ''),
        'show_contact_info' => (bool) $layoutSettings->show_contact_info,
        'show_social_links' => (bool) $layoutSettings->show_social_links,
        'social_links' => array_merge(
            ['facebook' => '', 'line' => '', 'instagram' => '', 'tiktok' => '', 'youtube' => ''],
            array_intersect_key(is_array($layoutSettings->social_links) ? array_map('strval', array_filter($layoutSettings->social_links, 'is_scalar')) : [], array_flip(['facebook', 'line', 'instagram', 'tiktok', 'youtube']))
        ),
        // SEO + โค้ด
        'meta_title' => (string) ($layoutSettings->meta_title ?? ''),
        'meta_description' => (string) ($layoutSettings->meta_description ?? ''),
        'meta_keywords' => (string) ($layoutSettings->meta_keywords ?? ''),
        'custom_css' => (string) ($layoutSettings->custom_css ?? ''),
    ];
    $sbStorefront = app(\App\Services\Shop\StorefrontService::class);
    $sbCouponCount = $store ? $sbStorefront->coupons($store, 50)->count() : 0;
    $sbReviewCount = $store ? (int) (\App\Models\StoreRating::getStoreStats($store->id)['total'] ?? 0) : 0;
    $sbRoute = fn (string $name, $params = []) => \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;
    $sbConfig = [
        'state' => $sbState,
        'order' => $sectionsOrder,
        'vis' => $sectionsVisibility,
        'template' => $templateKey,
        'templates' => collect($templates)->map(fn ($t) => ['key' => $t['key'], 'name' => $t['name'], 'colors' => $t['colors']])->all(),
        'previewUrl' => route('seller.store.layout.preview'),
        'csrf' => csrf_token(),
        'urls' => [
            'general' => route('seller.store.layout.save-general'),
            'slider' => route('seller.store.layout.save-slider'),
            'featured' => route('seller.store.layout.save-featured'),
            'categories' => route('seller.store.layout.save-categories'),
            'promotion' => route('seller.store.layout.save-promotion'),
            'social' => route('seller.store.layout.save-social-links'),
            'seo' => route('seller.store.layout.save-seo'),
            'code' => route('seller.store.layout.save-custom-code'),
            'sections' => route('seller.store.layout.save-sections-order'),
            'template' => route('seller.store.layout.apply-template'),
            'reset' => route('seller.store.layout.reset'),
            'uploadSlide' => route('seller.store.layout.upload-slider-image'),
            'deleteSlide' => route('seller.store.layout.delete-slider-image'),
            'uploadHeader' => route('seller.store.layout.upload-header-image'),
            'uploadPromo' => route('seller.store.layout.upload-promotion-image'),
        ],
    ];
@endphp

@push('styles')
@include('seller.partials.v4-styles')
<style>
    .sb { --sb-h: max(560px, calc(100vh - 210px)); }
    .sb-top { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    .sb-status { display:inline-flex; align-items:center; gap:7px; padding:8px 13px; border-radius:99px; font-size:12px; font-weight:700; color:var(--ink2); box-shadow:var(--inset-sm); white-space:nowrap; }
    .sb-status i { font-size:12px; }
    .sb-status.is-saved i { color:var(--tp-ok, #2e9e6a); }
    .sb-status.is-error { color:var(--tp-bad, #d9534f); }
    .sb-dev { display:inline-flex; gap:4px; padding:5px; border-radius:14px; box-shadow:var(--inset-sm); }
    .sb-dev button { width:38px; height:34px; border:0; border-radius:10px; background:transparent; color:var(--ink2); cursor:pointer; font-size:14px; }
    .sb-dev button.on { color:var(--tp-on-accent, #fff); background:linear-gradient(135deg, var(--accent1), var(--accent2)); box-shadow:var(--raise); }

    .sb-grid { display:grid; gap:16px; grid-template-columns:330px minmax(0, 1fr) 360px; align-items:start; }
    .sb-col { min-width:0; }
    .sb-panel { display:flex; flex-direction:column; gap:12px; padding:14px; max-height:var(--sb-h); overflow:auto; scrollbar-width:thin; }
    .sb-mtabs { display:none; }
    /* จอกลาง (โน้ตบุ๊ก + แถบเมนู): 2 คอลัมน์ — รายการ/ตั้งค่า สลับด้วยแท็บ · ตัวอย่างเห็นตลอด */
    @media (min-width: 1024px) and (max-width: 1679px) {
        .sb-grid { grid-template-columns:340px minmax(0, 1fr); }
        .sb-col[data-col="list"], .sb-col[data-col="edit"] { grid-column:1; grid-row:1; }
        .sb-col[data-col="preview"] { grid-column:2; grid-row:1; }
        .sb-col[data-col="list"]:not(.is-active), .sb-col[data-col="edit"]:not(.is-active) { display:none; }
        .sb-mtabs { display:flex; }
        .sb-mtab-preview { display:none; }
    }
    /* แท็บเล็ต/มือถือ: ทีละคอลัมน์ */
    @media (max-width: 1023px) {
        .sb-grid { grid-template-columns:minmax(0, 1fr); }
        .sb-col:not(.is-active) { display:none; }
        .sb-mtabs { display:flex; }
        .sb-panel { max-height:none; overflow:visible; }
    }

    /* รายการส่วน (ลากเรียงได้) */
    .sb-list { display:flex; flex-direction:column; gap:8px; margin:0; padding:0; list-style:none; }
    .sb-item { display:flex; align-items:center; gap:10px; padding:10px 10px 10px 6px; border-radius:15px; background:var(--card-bg); box-shadow:var(--card-shadow-sm); cursor:pointer; border:1.5px solid transparent; transition:border-color .15s ease, box-shadow .15s ease; }
    .sb-item:hover { box-shadow:var(--card-shadow); }
    .sb-item.on { border-color:var(--accent1); box-shadow:0 0 0 3px color-mix(in srgb, var(--accent1) 18%, transparent), var(--card-shadow-sm); }
    .sb-item.is-off .sb-item-main { opacity:.5; }
    .sb-handle { width:28px; height:36px; flex:none; display:grid; place-items:center; border:0; border-radius:9px; background:transparent; color:var(--ink2); cursor:grab; touch-action:none; }
    .sb-handle:active { cursor:grabbing; }
    .sb-handle:focus-visible { outline:2px solid var(--accent1); }
    .sb-item-ic { width:36px; height:36px; flex:none; display:grid; place-items:center; border-radius:11px; color:var(--deep1); background:color-mix(in srgb, var(--accent1) 14%, transparent); }
    .sb-item-main { min-width:0; flex:1; }
    .sb-item-t { font-size:13.5px; font-weight:700; color:var(--ink); }
    .sb-item-h { font-size:11.5px; color:var(--ink2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sortable-ghost { opacity:.35; }
    .sortable-chosen { box-shadow:var(--card-shadow-hover, var(--card-shadow)); }

    /* การ์ดเทมเพลต */
    .sb-tpl { position:relative; display:flex; flex-direction:column; gap:10px; padding:10px; border-radius:18px; background:var(--card-bg); box-shadow:var(--card-shadow-sm); border:2px solid transparent; }
    .sb-tpl.on { border-color:var(--accent1); }
    .sb-tpl img { width:100%; aspect-ratio:4/3; object-fit:cover; object-position:top; border-radius:12px; background:var(--surf); }
    .sb-tpl-badge { position:absolute; top:16px; right:16px; padding:5px 10px; border-radius:99px; font-size:11px; font-weight:800; color:var(--tp-on-accent, #fff); background:linear-gradient(135deg, var(--accent1), var(--accent2)); box-shadow:var(--raise); }
    .sb-swatch { width:18px; height:18px; border-radius:50%; box-shadow:0 0 0 2px var(--card-bg), 0 0 0 3px color-mix(in srgb, var(--ink2) 30%, transparent); }

    /* ตัวอย่าง */
    .sb-stage { position:relative; height:var(--sb-h); border-radius:20px; overflow:hidden; background:var(--surf); box-shadow:var(--inset-sm); }
    .sb-stage-in { position:absolute; top:0; left:50%; transform-origin:top center; transition:width .25s ease; }
    .sb-stage iframe { display:block; width:100%; height:100%; border:0; background:#fff; border-radius:12px; box-shadow:0 10px 30px rgba(0,0,0,.18); }
    .sb-loading { position:absolute; inset:0; display:grid; place-items:center; background:color-mix(in srgb, var(--surf) 55%, transparent); color:var(--ink2); font-size:13px; font-weight:700; pointer-events:none; }

    /* แผงตั้งค่า */
    .sb-row { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:9px 0; }
    .sb-row + .sb-row { border-top:1px solid color-mix(in srgb, var(--ink2) 14%, transparent); }
    .sb-row-t { font-size:13px; font-weight:600; color:var(--ink); }
    .sb-field { display:flex; flex-direction:column; gap:6px; }
    .sb-field .tp-input { width:100%; min-height:42px; }
    .sb-range { width:100%; accent-color:var(--accent1); }
    .sb-img { position:relative; overflow:hidden; border-radius:14px; background:var(--surf); box-shadow:var(--inset-sm); aspect-ratio:21/8; display:grid; place-items:center; color:var(--ink2); font-size:12.5px; }
    .sb-img img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .sb-slide { padding:10px; border-radius:16px; background:var(--card-bg); box-shadow:var(--card-shadow-sm); display:flex; flex-direction:column; gap:8px; }
    .sb-color { display:flex; align-items:center; gap:10px; }
    .sb-color input[type=color] { width:44px; height:40px; padding:0; border:0; border-radius:12px; background:transparent; cursor:pointer; flex:none; }
    .sb-color input[type=color]::-webkit-color-swatch-wrapper { padding:3px; }
    .sb-color input[type=color]::-webkit-color-swatch { border:0; border-radius:9px; }
    .sb-file { position:relative; overflow:hidden; }
    .sb-file input[type=file] { position:absolute; inset:0; opacity:0; cursor:pointer; }

    /* กล่องยืนยัน */
    .sb-modal { position:fixed; inset:0; z-index:80; display:grid; place-items:center; padding:16px; background:rgba(8,10,20,.55); backdrop-filter:blur(3px); }
    .sb-modal-box { width:min(440px, 100%); padding:22px; border-radius:22px; background:var(--card-bg); box-shadow:0 24px 60px rgba(0,0,0,.35); }
</style>
@endpush

@section('content')
<div class="sv4-page sb" x-data="storeBuilder(@js($sbConfig))" x-init="init()">
    <x-seller-v4.header title="ปรับแต่งหน้าร้าน" subtitle="เลือกเทมเพลต จัดเรียงส่วนต่าง ๆ แล้วดูผลได้ทันที — บันทึกอัตโนมัติ" icon="🎨" :back="$sbRoute('seller.store.settings')">
        <div class="sb-top">
            <span class="sb-status" :class="'is-' + status" aria-live="polite" data-tour="shop.layout.status">
                <template x-if="status === 'saved'"><span><i class="fas fa-circle-check"></i> บันทึกอัตโนมัติแล้ว</span></template>
                <template x-if="status === 'pending' || status === 'saving'"><span><i class="fas fa-spinner fa-spin"></i> กำลังบันทึก…</span></template>
                <template x-if="status === 'error'"><span><i class="fas fa-triangle-exclamation"></i> บันทึกไม่สำเร็จ</span></template>
            </span>
            <div class="sb-dev" role="group" aria-label="ขนาดหน้าจอตัวอย่าง" data-tour="shop.layout.devices">
                <button type="button" :class="device === 'desktop' && 'on'" @click="setDevice('desktop')" aria-label="เดสก์ท็อป" title="เดสก์ท็อป"><i class="fas fa-desktop"></i></button>
                <button type="button" :class="device === 'tablet' && 'on'" @click="setDevice('tablet')" aria-label="แท็บเล็ต" title="แท็บเล็ต"><i class="fas fa-tablet-screen-button"></i></button>
                <button type="button" :class="device === 'mobile' && 'on'" @click="setDevice('mobile')" aria-label="มือถือ" title="มือถือ"><i class="fas fa-mobile-screen"></i></button>
            </div>
            @if($store && $store->store_slug)
                <a href="{{ route('store.show', $store->store_slug) }}" target="_blank" rel="noopener" class="tp-btn tp-btn-primary" data-tour="shop.layout.view-store"><i class="fas fa-arrow-up-right-from-square"></i> ดูหน้าร้านจริง</a>
            @endif
        </div>
    </x-seller-v4.header>

    {{-- แท็บสลับคอลัมน์บนจอเล็ก --}}
    <div class="sv4-tabs sb-mtabs" role="tablist" data-tour="shop.layout.mtabs">
        <button type="button" class="sv4-tab" :class="pane === 'list' && 'on'" @click="pane = 'list'"><i class="fas fa-layer-group"></i> ส่วนของร้าน</button>
        <button type="button" class="sv4-tab" :class="pane === 'edit' && 'on'" @click="pane = 'edit'"><i class="fas fa-sliders"></i> ตั้งค่า: <span x-text="defs[selected]?.label"></span></button>
        <button type="button" class="sv4-tab sb-mtab-preview" :class="pane === 'preview' && 'on'" @click="pane = 'preview'; $nextTick(() => fit())"><i class="fas fa-eye"></i> ตัวอย่าง</button>
    </div>

    <div class="sb-grid">
        {{-- ───────── ซ้าย: ส่วนต่าง ๆ / เทมเพลต / ธีม ───────── --}}
        <aside class="sb-col tp-card" data-col="list" style="padding:0;" :class="(pane === 'list' || (pane === 'preview' && wide2)) && 'is-active'">
            <div style="padding:12px 12px 0;">
                <div class="sv4-tabs" role="tablist">
                    <button type="button" class="sv4-tab" :class="tab === 'sections' && 'on'" @click="tab = 'sections'" data-tour="shop.layout.tab-sections">ส่วนต่าง ๆ</button>
                    <button type="button" class="sv4-tab" :class="tab === 'template' && 'on'" @click="tab = 'template'" data-tour="shop.layout.tab-template">เทมเพลต</button>
                    <button type="button" class="sv4-tab" :class="tab === 'theme' && 'on'" @click="tab = 'theme'" data-tour="shop.layout.tab-theme">ธีม & SEO</button>
                </div>
            </div>

            {{-- ส่วนต่าง ๆ --}}
            <div class="sb-panel" x-show="tab === 'sections'">
                <div class="sv4-hint" style="margin:0;"><i class="fas fa-grip-vertical"></i> ลากเพื่อจัดลำดับ · สวิตช์เปิด/ปิดการแสดง · แตะเพื่อตั้งค่า</div>
                <ul class="sb-list" x-ref="list" data-tour="shop.layout.sections">
                    @foreach($sectionsOrder as $key)
                        @php $def = $sectionDefs[$key]; @endphp
                        <li class="sb-item" data-key="{{ $key }}" :class="{ 'on': selected === '{{ $key }}', 'is-off': !vis['{{ $key }}'] }" @click="select('{{ $key }}')">
                            <button type="button" class="sb-handle" aria-label="ลากหรือกดลูกศรขึ้น/ลงเพื่อย้าย {{ $def['label'] }}" @click.stop
                                    @keydown.arrow-up.prevent="move('{{ $key }}', -1)" @keydown.arrow-down.prevent="move('{{ $key }}', 1)">
                                <i class="fas fa-grip-vertical"></i>
                            </button>
                            <span class="sb-item-ic sb-item-main"><i class="fas {{ $def['icon'] }}"></i></span>
                            <span class="sb-item-main">
                                <span class="sb-item-t" style="display:block;">{{ $def['label'] }}</span>
                                <span class="sb-item-h" style="display:block;">{{ $def['hint'] }}@if(! $def['app']) · เว็บเท่านั้น @endif</span>
                            </span>
                            <label class="sv4-switch" @click.stop title="แสดง/ซ่อน">
                                <input type="checkbox" x-model="vis['{{ $key }}']" @change="queue('sections', 200)" aria-label="แสดง {{ $def['label'] }}">
                                <span></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
                <div class="sv4-note" style="--c: var(--accent2);"><i class="fas fa-mobile-screen"></i> ลำดับและการเปิด/ปิดส่วน ใช้กับหน้าร้านในแอปมือถือด้วย</div>
            </div>

            {{-- เทมเพลต --}}
            <div class="sb-panel" x-show="tab === 'template'" x-cloak data-tour="shop.layout.templates">
                @foreach($templates as $t)
                    <div class="sb-tpl" :class="tpl === '{{ $t['key'] }}' && 'on'">
                        <img src="{{ $t['preview'] }}" alt="ตัวอย่างเทมเพลต {{ $t['name'] }}" loading="lazy">
                        <span class="sb-tpl-badge" x-show="tpl === '{{ $t['key'] }}'"><i class="fas fa-check"></i> ใช้อยู่</span>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <div style="min-width:0;">
                                <div style="font-weight:800; font-size:14.5px; color:var(--ink);"><i class="fas {{ $t['icon'] }}" style="color:var(--deep1);"></i> {{ $t['name'] }}</div>
                                <div style="font-size:11.5px; color:var(--ink2);">{{ $t['tagline'] }}</div>
                            </div>
                            <div style="display:flex; gap:6px;" aria-hidden="true">
                                <span class="sb-swatch" style="background:{{ $t['palette']['background'] }};"></span>
                                <span class="sb-swatch" style="background:{{ $t['colors']['primary_color'] }};"></span>
                                <span class="sb-swatch" style="background:{{ $t['colors']['secondary_color'] }};"></span>
                            </div>
                        </div>
                        <p style="margin:0; font-size:12px; line-height:1.6; color:var(--ink2);">{{ $t['description'] }}</p>
                        <button type="button" class="tp-btn" :class="tpl === '{{ $t['key'] }}' ? '' : 'tp-btn-primary'" :disabled="tpl === '{{ $t['key'] }}' || busy"
                                @click="askTemplate('{{ $t['key'] }}')" x-text="tpl === '{{ $t['key'] }}' ? 'กำลังใช้เทมเพลตนี้' : 'ใช้เทมเพลตนี้'"></button>
                    </div>
                @endforeach
            </div>

            {{-- ธีม & SEO --}}
            <div class="sb-panel" x-show="tab === 'theme'" x-cloak data-tour="shop.layout.theme">
                <div class="sv4-h2" style="font-size:14px; font-weight:800; color:var(--ink);">สีของร้าน</div>
                @foreach(['primary_color' => 'สีหลัก (ปุ่ม/ไฮไลต์)', 'secondary_color' => 'สีรอง (ไล่สี/จุดสไลด์)', 'accent_color' => 'สีเน้น (ป้ายลดราคา)'] as $field => $label)
                    <div class="sb-field">
                        <span class="sv4-label" style="margin:0;">{{ $label }}</span>
                        <div class="sb-color">
                            <input type="color" x-model="s.{{ $field }}" @input="queue('general')" aria-label="{{ $label }}">
                            <input type="text" class="tp-input" x-model="s.{{ $field }}" @change="if (isHex(s.{{ $field }})) queue('general')" maxlength="7" spellcheck="false" style="font-family:ui-monospace, monospace;">
                        </div>
                    </div>
                @endforeach
                <button type="button" class="tp-btn tp-btn-sm" @click="resetColors()"><i class="fas fa-rotate-left"></i> ใช้สีของเทมเพลต</button>

                <div class="sv4-divider"></div>
                <div class="sv4-h2" style="font-size:14px; font-weight:800; color:var(--ink);">SEO (การค้นหาบน Google)</div>
                <label class="sb-field"><span class="sv4-label" style="margin:0;">ชื่อหน้าร้าน (Title)</span>
                    <input type="text" class="tp-input" x-model="s.meta_title" @input="queue('seo', 900)" maxlength="255" placeholder="{{ $store->store_name ?? '' }}"></label>
                <label class="sb-field"><span class="sv4-label" style="margin:0;">คำอธิบาย <span class="sv4-hint" style="display:inline;" x-text="'(' + (s.meta_description || '').length + '/160)'"></span></span>
                    <textarea class="tp-input" rows="3" x-model="s.meta_description" @input="queue('seo', 900)" maxlength="500" style="padding:10px 12px;"></textarea></label>
                <label class="sb-field"><span class="sv4-label" style="margin:0;">คำค้นหา (คั่นด้วย ,)</span>
                    <input type="text" class="tp-input" x-model="s.meta_keywords" @input="queue('seo', 900)" maxlength="500"></label>

                <div class="sv4-divider"></div>
                <details class="sv4-details">
                    <summary><span style="font-size:13px; font-weight:800; color:var(--ink);"><i class="fas fa-code"></i> CSS เพิ่มเติม (ขั้นสูง)</span><i class="fas fa-chevron-down sv4-chev"></i></summary>
                    <div class="sb-field" style="margin-top:10px;">
                        <textarea class="tp-input" rows="6" x-model="s.custom_css" @input="queue('code', 1200)" maxlength="10000" spellcheck="false" style="padding:10px 12px; font-family:ui-monospace, monospace; font-size:12px;" placeholder=".sf5-name { letter-spacing: 0; }"></textarea>
                        <span class="sv4-hint">ใช้กับหน้าร้านบนเว็บเท่านั้น · โค้ด JavaScript ไม่ถูกรันบนหน้าร้านเพื่อความปลอดภัยของลูกค้า</span>
                    </div>
                </details>

                <div class="sv4-divider"></div>
                <button type="button" class="tp-btn sv4-btn-danger" @click="askReset()" data-tour="shop.layout.reset"><i class="fas fa-trash-arrow-up"></i> รีเซ็ตหน้าร้านเป็นค่าเริ่มต้น</button>
            </div>
        </aside>

        {{-- ───────── กลาง: ตัวอย่าง ───────── --}}
        <section class="sb-col" data-col="preview" :class="pane === 'preview' && 'is-active'" aria-label="ตัวอย่างหน้าร้าน" data-tour="shop.layout.preview">
            <div class="sb-stage" x-ref="stage">
                <div class="sb-stage-in" :style="stageStyle">
                    <iframe x-ref="frame" :src="previewUrl" title="ตัวอย่างหน้าร้าน" @load="loading = false; focusFrame(true)"></iframe>
                </div>
                <div class="sb-loading" x-show="loading" x-transition.opacity><span><i class="fas fa-spinner fa-spin"></i> กำลังโหลดตัวอย่าง…</span></div>
            </div>
        </section>

        {{-- ───────── ขวา: ตั้งค่าส่วนที่เลือก ───────── --}}
        <aside class="sb-col tp-card" data-col="edit" style="padding:0;" :class="pane === 'edit' && 'is-active'" data-tour="shop.layout.edit">
            <div class="sb-panel">
                <div style="display:flex; align-items:center; gap:10px;">
                    <span class="sb-item-ic"><i class="fas" :class="defs[selected]?.icon"></i></span>
                    <div style="min-width:0;">
                        <div style="font-size:11px; color:var(--ink2); font-weight:700;">ตั้งค่า</div>
                        <div style="font-size:16px; font-weight:800; color:var(--ink);" x-text="defs[selected]?.label"></div>
                    </div>
                    <label class="sv4-switch" style="margin-left:auto;" title="แสดง/ซ่อนส่วนนี้">
                        <input type="checkbox" x-model="vis[selected]" @change="queue('sections', 200)" aria-label="แสดงส่วนนี้">
                        <span></span>
                    </label>
                </div>
                <div class="sv4-note" style="--c: var(--tp-warn, #d99a2b);" x-show="!vis[selected]">ส่วนนี้ซ่อนอยู่ — ลูกค้าจะไม่เห็น</div>

                {{-- ส่วนหัวร้าน --}}
                <template x-if="selected === 'header'">
                    <div class="sb-field" style="gap:10px;">
                        <span class="sv4-label" style="margin:0;">รูปปกหัวร้าน</span>
                        <div class="sb-img">
                            <template x-if="s.header_image_url"><img :src="s.header_image_url" alt="รูปปกหัวร้าน"></template>
                            <span x-show="!s.header_image_url">ยังไม่มีรูปปก (ใช้แบนเนอร์ร้านแทน)</span>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <label class="tp-btn tp-btn-sm sb-file"><i class="fas fa-upload"></i> <span x-text="uploading === 'header' ? 'กำลังอัปโหลด…' : 'อัปโหลดรูปปก'"></span>
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" @change="upload($event, 'header')" :disabled="uploading"></label>
                            <button type="button" class="tp-btn tp-btn-sm" x-show="s.header_image" @click="ask('ลบรูปปกหัวร้าน? รูปที่อัปโหลดไว้จะถูกลบถาวร', () => clearImage('header'))"><i class="fas fa-trash"></i> ลบรูป</button>
                        </div>
                        <span class="sv4-hint" style="margin:0;">แนะนำ 1600×600 px ขึ้นไป ไม่เกิน 4 MB</span>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">ความสูงหัวร้าน <b x-text="s.header_height + ' px'"></b></span>
                            <input type="range" class="sb-range" min="200" max="480" step="10" x-model.number="s.header_height" @input="queue('general')"></label>
                        <div>
                            @foreach(['show_store_logo' => 'แสดงโลโก้ร้าน', 'show_store_name' => 'แสดงชื่อร้าน', 'show_store_description' => 'แสดงคำอธิบายร้าน', 'show_store_stats' => 'แสดงคะแนน / ผู้ติดตาม / จำนวนสินค้า', 'show_social_links' => 'แสดงไอคอนโซเชียล'] as $f => $l)
                                <div class="sb-row"><span class="sb-row-t">{{ $l }}</span><label class="sv4-switch"><input type="checkbox" x-model="s.{{ $f }}" @change="queue('general', 200)" aria-label="{{ $l }}"><span></span></label></div>
                            @endforeach
                        </div>
                        <span class="sv4-label" style="margin:6px 0 0;">ลิงก์โซเชียล</span>
                        @foreach(['facebook' => ['fab fa-facebook', 'https://facebook.com/...'], 'line' => ['fab fa-line', '@ไลน์ไอดี หรือ https://line.me/...'], 'instagram' => ['fab fa-instagram', 'https://instagram.com/...'], 'tiktok' => ['fab fa-tiktok', 'https://tiktok.com/@...'], 'youtube' => ['fab fa-youtube', 'https://youtube.com/...']] as $net => [$icon, $ph])
                            <label style="display:flex; align-items:center; gap:8px;"><i class="{{ $icon }}" style="width:18px; color:var(--ink2);"></i>
                                <input type="{{ $net === 'line' ? 'text' : 'url' }}" class="tp-input" style="flex:1; min-height:40px;" x-model="s.social_links.{{ $net }}" @input="queue('social', 1000)" maxlength="255" placeholder="{{ $ph }}" aria-label="{{ $net }}"></label>
                        @endforeach
                        <span class="sv4-hint" style="margin:0;">ใส่ LINE แล้วปุ่ม "แชตกับร้าน" บนหัวร้านจะเปิด LINE ให้ลูกค้าทันที</span>
                    </div>
                </template>

                {{-- แบนเนอร์สไลด์ --}}
                <template x-if="selected === 'slider'">
                    <div class="sb-field" style="gap:10px;">
                        <div class="sb-row" style="padding-top:0;"><span class="sb-row-t">เปิดใช้แบนเนอร์สไลด์</span><label class="sv4-switch"><input type="checkbox" x-model="s.slider_enabled" @change="queue('slider', 200)" aria-label="เปิดใช้แบนเนอร์สไลด์"><span></span></label></div>
                        <span class="sv4-label" style="margin:0;">รูปสไลด์ (<span x-text="s.slider_images.length"></span>/8)</span>
                        <template x-for="(slide, i) in s.slider_images" :key="i + '-' + slide.image">
                            <div class="sb-slide">
                                <div class="sb-img">
                                    <template x-if="slide.url"><img :src="slide.url" :alt="'สไลด์ที่ ' + (i + 1)"></template>
                                    <span x-show="!slide.url">ยังไม่มีรูป</span>
                                </div>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <label class="tp-btn tp-btn-sm sb-file"><i class="fas fa-upload"></i> <span x-text="uploading === 'slide' + i ? 'กำลังอัปโหลด…' : (slide.url ? 'เปลี่ยนรูป' : 'อัปโหลดรูป')"></span>
                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" @change="upload($event, 'slide', i)" :disabled="uploading"></label>
                                    <button type="button" class="tp-icon-btn" style="width:34px; height:34px;" @click="moveSlide(i, -1)" :disabled="i === 0" aria-label="เลื่อนขึ้น"><i class="fas fa-arrow-up"></i></button>
                                    <button type="button" class="tp-icon-btn" style="width:34px; height:34px;" @click="moveSlide(i, 1)" :disabled="i === s.slider_images.length - 1" aria-label="เลื่อนลง"><i class="fas fa-arrow-down"></i></button>
                                    <button type="button" class="tp-icon-btn" style="width:34px; height:34px; margin-left:auto; color:var(--tp-bad, #d9534f);" @click="ask('ลบสไลด์ที่ ' + (i + 1) + '? รูปที่อัปโหลดไว้จะถูกลบถาวร', () => removeSlide(i))" aria-label="ลบสไลด์"><i class="fas fa-trash"></i></button>
                                </div>
                                <input type="text" class="tp-input" x-model="slide.title" @input="queue('slider', 1000)" maxlength="80" placeholder="หัวข้อบนแบนเนอร์ (ไม่ใส่ก็ได้)">
                                <input type="text" class="tp-input" x-model="slide.subtitle" @input="queue('slider', 1000)" maxlength="140" placeholder="ข้อความรอง (ไม่ใส่ก็ได้)">
                                <input type="url" class="tp-input" x-model="slide.link" @input="queue('slider', 1000)" maxlength="500" placeholder="ลิงก์เมื่อกด เช่น https://...">
                            </div>
                        </template>
                        <button type="button" class="tp-btn" @click="addSlide()" :disabled="s.slider_images.length >= 8"><i class="fas fa-plus"></i> เพิ่มสไลด์</button>
                        <span class="sv4-hint" style="margin:0;">แนะนำ 1600×600 px · เทมเพลต Fresh Cream ใช้สไลด์ที่ 2–3 เป็นแบนเนอร์เล็กด้านข้างบนจอกว้าง</span>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">เอฟเฟกต์</span>
                            <select class="tp-input" x-model="s.slider_effect" @change="queue('slider', 200)"><option value="fade">จางเข้า-ออก</option><option value="slide">เลื่อน</option></select></label>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">เปลี่ยนสไลด์ทุก <b x-text="(s.slider_autoplay_speed / 1000).toFixed(1) + ' วินาที'"></b></span>
                            <input type="range" class="sb-range" min="2000" max="10000" step="500" x-model.number="s.slider_autoplay_speed" @input="queue('slider')"></label>
                        <div>
                            <div class="sb-row"><span class="sb-row-t">ลูกศรซ้าย-ขวา</span><label class="sv4-switch"><input type="checkbox" x-model="s.slider_show_arrows" @change="queue('slider', 200)" aria-label="ลูกศรซ้าย-ขวา"><span></span></label></div>
                            <div class="sb-row"><span class="sb-row-t">จุดบอกตำแหน่ง</span><label class="sv4-switch"><input type="checkbox" x-model="s.slider_show_dots" @change="queue('slider', 200)" aria-label="จุดบอกตำแหน่ง"><span></span></label></div>
                        </div>
                    </div>
                </template>

                {{-- คูปองร้าน --}}
                <template x-if="selected === 'coupons'">
                    <div class="sb-field" style="gap:10px;">
                        <div class="sv4-well" style="font-size:13px; color:var(--ink); line-height:1.7;">
                            <b>คูปองที่แสดงตอนนี้: {{ number_format($sbCouponCount) }} ใบ</b><br>
                            แสดงคูปองที่ตั้งเป็น "สาธารณะ" และยังไม่หมดอายุ/ยังไม่ครบจำนวนใช้ ลูกค้ากด "คัดลอกโค้ด" แล้วใส่ตอนชำระเงิน
                        </div>
                        @if($u = $sbRoute('seller.coupons.index'))
                            <a href="{{ $u }}" class="tp-btn tp-btn-primary"><i class="fas fa-ticket"></i> จัดการคูปองของร้าน</a>
                        @endif
                    </div>
                </template>

                {{-- หมวดหมู่ --}}
                <template x-if="selected === 'categories'">
                    <div class="sb-field" style="gap:10px;">
                        <div class="sb-row" style="padding-top:0;"><span class="sb-row-t">แสดงหมวดหมู่สินค้า</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_categories" @change="queue('categories', 200)" aria-label="แสดงหมวดหมู่สินค้า"><span></span></label></div>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">หัวข้อ</span>
                            <input type="text" class="tp-input" x-model="s.categories_title" @input="queue('categories', 900)" maxlength="255" placeholder="หมวดหมู่สินค้า"></label>
                        <span class="sv4-hint" style="margin:0;">หมวดหมู่มาจากสินค้าที่ร้านเปิดขายอยู่ — รูปแบบการแสดงเปลี่ยนตามเทมเพลต</span>
                    </div>
                </template>

                {{-- สินค้าแนะนำ --}}
                <template x-if="selected === 'featured_products'">
                    <div class="sb-field" style="gap:10px;">
                        <div class="sb-row" style="padding-top:0;"><span class="sb-row-t">แสดงสินค้าแนะนำ</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_featured_products" @change="queue('featured', 200)" aria-label="แสดงสินค้าแนะนำ"><span></span></label></div>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">หัวข้อ</span>
                            <input type="text" class="tp-input" x-model="s.featured_title" @input="queue('featured', 900)" maxlength="255" placeholder="สินค้าแนะนำ"></label>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">จำนวนสินค้า <b x-text="s.featured_products_count + ' ชิ้น'"></b></span>
                            <input type="range" class="sb-range" min="4" max="24" step="1" x-model.number="s.featured_products_count" @input="queue('featured')"></label>
                        <span class="sv4-hint" style="margin:0;">ใช้สินค้าที่ติดดาว "สินค้าแนะนำ" ก่อน ถ้าไม่มีจะใช้สินค้าล่าสุด</span>
                        @if($u = $sbRoute('seller.products.index'))
                            <a href="{{ $u }}" class="tp-btn"><i class="fas fa-box"></i> ไปที่รายการสินค้า</a>
                        @endif
                    </div>
                </template>

                {{-- โปรโมชัน --}}
                <template x-if="selected === 'promotion'">
                    <div class="sb-field" style="gap:10px;">
                        <div class="sb-row" style="padding-top:0;"><span class="sb-row-t">แสดงแบนเนอร์โปรโมชัน</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_promotion_banner" @change="queue('promotion', 200)" aria-label="แสดงแบนเนอร์โปรโมชัน"><span></span></label></div>
                        <div class="sb-img">
                            <template x-if="s.promotion_image_url"><img :src="s.promotion_image_url" alt="แบนเนอร์โปรโมชัน"></template>
                            <span x-show="!s.promotion_image_url">ยังไม่มีรูป (แสดงเป็นแถบสีพร้อมข้อความ)</span>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <label class="tp-btn tp-btn-sm sb-file"><i class="fas fa-upload"></i> <span x-text="uploading === 'promo' ? 'กำลังอัปโหลด…' : 'อัปโหลดรูป'"></span>
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" @change="upload($event, 'promo')" :disabled="uploading"></label>
                            <button type="button" class="tp-btn tp-btn-sm" x-show="s.promotion_image" @click="ask('ลบรูปแบนเนอร์โปรโมชัน? รูปที่อัปโหลดไว้จะถูกลบถาวร', () => clearImage('promo'))"><i class="fas fa-trash"></i> ลบรูป</button>
                        </div>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">ข้อความบนแบนเนอร์</span>
                            <input type="text" class="tp-input" x-model="s.promotion_text" @input="queue('promotion', 900)" maxlength="255" placeholder="เช่น ลดทั้งร้าน 20% ถึงสิ้นเดือน"></label>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">ลิงก์เมื่อกด</span>
                            <input type="url" class="tp-input" x-model="s.promotion_link" @input="queue('promotion', 900)" maxlength="500" placeholder="https://..."></label>
                    </div>
                </template>

                {{-- สินค้าทั้งหมด --}}
                <template x-if="selected === 'all_products'">
                    <div class="sb-field" style="gap:10px;">
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">สินค้าต่อแถว (จอกว้าง) <b x-text="s.products_per_row + ' ชิ้น'"></b></span>
                            <input type="range" class="sb-range" min="2" max="6" step="1" x-model.number="s.products_per_row" @input="queue('general')"></label>
                        <div class="sb-row"><span class="sb-row-t">แสดงแถบค้นหา & กรอง</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_sidebar" @change="queue('general', 200)" aria-label="แสดงแถบค้นหาและกรอง"><span></span></label></div>
                        <label class="sb-field" x-show="s.show_sidebar"><span class="sv4-label" style="margin:0;">ตำแหน่งแถบกรอง</span>
                            <select class="tp-input" x-model="s.sidebar_position" @change="queue('general', 200)"><option value="left">ซ้าย</option><option value="right">ขวา</option></select></label>
                    </div>
                </template>

                {{-- รีวิว --}}
                <template x-if="selected === 'reviews'">
                    <div class="sv4-well" style="font-size:13px; color:var(--ink); line-height:1.7;">
                        <b>รีวิวร้านที่อนุมัติแล้ว: {{ number_format($sbReviewCount) }} รีวิว</b><br>
                        แสดงคะแนนเฉลี่ยและรีวิวล่าสุด ชื่อลูกค้าแสดงแบบย่อ (เช่น "สมชาย ใ.") — ส่วนนี้จะซ่อนเองถ้ายังไม่มีรีวิว
                    </div>
                </template>

                {{-- ท้ายร้าน --}}
                <template x-if="selected === 'footer'">
                    <div class="sb-field" style="gap:10px;">
                        <div>
                            <div class="sb-row" style="padding-top:0;"><span class="sb-row-t">แสดงส่วนท้ายร้าน</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_footer" @change="queue('general', 200)" aria-label="แสดงส่วนท้ายร้าน"><span></span></label></div>
                            <div class="sb-row"><span class="sb-row-t">แสดงช่องทางติดต่อ</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_contact_info" @change="queue('general', 200)" aria-label="แสดงช่องทางติดต่อ"><span></span></label></div>
                            <div class="sb-row"><span class="sb-row-t">แสดงไอคอนโซเชียล</span><label class="sv4-switch"><input type="checkbox" x-model="s.show_social_links" @change="queue('general', 200)" aria-label="แสดงไอคอนโซเชียล"><span></span></label></div>
                        </div>
                        <label class="sb-field"><span class="sv4-label" style="margin:0;">ข้อความท้ายร้าน</span>
                            <textarea class="tp-input" rows="5" x-model="s.footer_content" @input="queue('general', 1200)" maxlength="5000" style="padding:10px 12px;" placeholder="เช่น เวลาทำการ นโยบายเปลี่ยน/คืนสินค้า"></textarea></label>
                        <span class="sv4-hint" style="margin:0;">แสดงบนหน้าร้านเว็บ (แอปมีแถบเมนูล่างของตัวเอง) · ลิงก์โซเชียลตั้งได้ที่ "ส่วนหัวร้าน"</span>
                    </div>
                </template>
            </div>
        </aside>
    </div>

    {{-- กล่องยืนยัน (ใช้กับการเปลี่ยนเทมเพลต / ลบรูป / รีเซ็ต) --}}
    <div class="sb-modal" x-show="confirm" x-cloak x-transition.opacity @keydown.escape.window="confirm = null" @click.self="confirm = null" role="dialog" aria-modal="true">
        <div class="sb-modal-box">
            <div style="font-size:17px; font-weight:800; color:var(--ink); margin-bottom:8px;" x-text="confirm?.title || 'ยืนยัน'"></div>
            <p style="margin:0 0 18px; font-size:13.5px; line-height:1.7; color:var(--ink2);" x-text="confirm?.text"></p>
            <div style="display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="tp-btn" @click="confirm = null">ยกเลิก</button>
                <button type="button" class="tp-btn tp-btn-primary" :class="confirm?.danger && 'sv4-btn-danger'" @click="const fn = confirm.run; confirm = null; fn()" x-text="confirm?.ok || 'ยืนยัน'"></button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
/**
 * Store Builder V5 — state ของหน้าปรับแต่งหน้าร้าน (บันทึกอัตโนมัติแยกตามกลุ่ม endpoint)
 */
function storeBuilder(cfg) {
    const DEVICE_W = { desktop: 1280, tablet: 820, mobile: 390 };
    const MAX_UPLOAD = 4 * 1024 * 1024;

    return {
        s: cfg.state,
        order: cfg.order,
        vis: cfg.vis,
        tpl: cfg.template,
        defs: @js(collect($sectionDefs)->map(fn ($d) => ['label' => $d['label'], 'icon' => $d['icon']])),
        selected: cfg.order[0] || 'header',
        tab: 'sections',
        pane: 'list',
        wide2: false, // จอกลาง 1024–1679px = 2 คอลัมน์ (ตัวอย่างเห็นตลอด)
        device: 'desktop',
        status: 'saved',
        timers: {},
        inflight: 0,
        frameKey: Date.now(),
        loading: true,
        busy: false,
        uploading: null,
        confirm: null,
        stageW: 800,
        stageH: 600,

        get previewUrl() { return cfg.previewUrl + '?embed=1&t=' + this.frameKey; },
        get stageStyle() {
            const w = DEVICE_W[this.device];
            const scale = Math.min(1, (this.stageW - 24) / w);
            return `width:${w}px; height:${Math.round((this.stageH - 12) / scale)}px; transform:translateX(-50%) scale(${scale}); top:12px;`;
        },

        init() {
            const mid = window.matchMedia('(min-width: 1024px) and (max-width: 1679px)');
            const syncMid = () => { this.wide2 = mid.matches; this.$nextTick(() => this.fit()); };
            syncMid();
            mid.addEventListener ? mid.addEventListener('change', syncMid) : mid.addListener(syncMid);
            this.$nextTick(() => { this.initSortable(); this.fit(); });
            if (window.ResizeObserver && this.$refs.stage) {
                new ResizeObserver(() => this.fit()).observe(this.$refs.stage);
            }
            window.addEventListener('message', (e) => {
                if (e.origin !== window.location.origin || !e.data) return;
                if (e.data.type === 'sf:select' && this.defs[e.data.section]) {
                    this.select(e.data.section, false);
                }
            });
            window.addEventListener('beforeunload', (e) => {
                if (Object.keys(this.timers).length || this.inflight) { e.preventDefault(); e.returnValue = ''; }
            });
        },

        fit() {
            const el = this.$refs.stage;
            if (!el || !el.clientWidth) return;
            this.stageW = el.clientWidth;
            this.stageH = el.clientHeight;
        },

        setDevice(d) { this.device = d; this.$nextTick(() => this.fit()); },

        initSortable() {
            if (!window.Sortable || !this.$refs.list) return;
            window.Sortable.create(this.$refs.list, {
                handle: '.sb-handle',
                animation: 160,
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                onEnd: () => { this.readOrder(); this.queue('sections', 250); },
            });
        },

        readOrder() {
            this.order = [...this.$refs.list.querySelectorAll('[data-key]')].map((el) => el.dataset.key);
        },

        // ย้ายด้วยคีย์บอร์ด (ลูกศรขึ้น/ลงบนปุ่มจับลาก)
        move(key, dir) {
            const list = this.$refs.list;
            const item = list.querySelector(`[data-key="${key}"]`);
            if (!item) return;
            const sibling = dir < 0 ? item.previousElementSibling : item.nextElementSibling;
            if (!sibling) return;
            dir < 0 ? list.insertBefore(item, sibling) : list.insertBefore(sibling, item);
            item.querySelector('.sb-handle')?.focus();
            this.readOrder();
            this.queue('sections', 400);
        },

        select(key, scroll = true) {
            this.selected = key;
            if (window.matchMedia('(max-width: 1679px)').matches) this.pane = 'edit';
            this.focusFrame(scroll);
        },

        focusFrame(scroll) {
            const w = this.$refs.frame?.contentWindow;
            if (w) w.postMessage({ type: 'sf:focus', section: this.selected, scroll: scroll !== false }, window.location.origin);
        },

        isHex(v) { return /^#(?:[0-9a-fA-F]{3}){1,2}$/.test(String(v || '')); },

        // ── บันทึกอัตโนมัติ ──
        queue(group, delay = 700) {
            clearTimeout(this.timers[group]);
            if (this.status !== 'saving') this.status = 'pending';
            this.timers[group] = setTimeout(() => { delete this.timers[group]; this.save(group); }, delay);
        },

        payload(group) {
            const s = this.s;
            switch (group) {
                case 'general': {
                    const p = {
                        show_store_logo: s.show_store_logo, show_store_name: s.show_store_name,
                        show_store_description: s.show_store_description, show_store_stats: s.show_store_stats,
                        header_height: s.header_height, products_per_row: s.products_per_row,
                        show_sidebar: s.show_sidebar, sidebar_position: s.sidebar_position,
                        show_footer: s.show_footer, footer_content: s.footer_content,
                        show_contact_info: s.show_contact_info, show_social_links: s.show_social_links,
                    };
                    ['primary_color', 'secondary_color', 'accent_color'].forEach((k) => { if (this.isHex(s[k])) p[k] = s[k]; });
                    return p;
                }
                case 'slider': return {
                    slider_enabled: s.slider_enabled, slider_autoplay_speed: s.slider_autoplay_speed,
                    slider_show_arrows: s.slider_show_arrows, slider_show_dots: s.slider_show_dots, slider_effect: s.slider_effect,
                    slider_images: s.slider_images.filter((x) => x.image).map((x) => ({ image: x.image, title: x.title, subtitle: x.subtitle, link: x.link })),
                };
                case 'featured': return { show_featured_products: s.show_featured_products, featured_title: s.featured_title, featured_products_count: s.featured_products_count };
                case 'categories': return { show_categories: s.show_categories, categories_title: s.categories_title };
                case 'promotion': return { show_promotion_banner: s.show_promotion_banner, promotion_text: s.promotion_text, promotion_link: s.promotion_link };
                case 'social': {
                    const links = {};
                    Object.entries(s.social_links).forEach(([k, v]) => { links[k] = String(v || '').trim() || null; });
                    return { social_links: links };
                }
                case 'seo': return { meta_title: s.meta_title, meta_description: s.meta_description, meta_keywords: s.meta_keywords };
                case 'code': return { custom_css: s.custom_css };
                case 'sections': return { sections_order: this.order, sections_visibility: this.vis };
            }
            return {};
        },

        async request(url, body, method = 'POST') {
            const isForm = body instanceof FormData;
            const r = await fetch(url, {
                method,
                headers: Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, isForm ? {} : { 'Content-Type': 'application/json' }),
                body: isForm ? body : JSON.stringify(body || {}),
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || d.success === false) {
                const errs = d.errors ? Object.values(d.errors)[0] : null;
                const msg = (errs && errs[0]) || (r.status === 419 ? 'หน้านี้เปิดค้างนานเกินไป กรุณารีเฟรชหน้า' : null) || d.message || 'บันทึกไม่สำเร็จ ลองใหม่อีกครั้ง';
                throw new Error(msg);
            }
            return d;
        },

        async save(group) {
            this.inflight++;
            this.status = 'saving';
            let ok = true;
            try {
                await this.request(cfg.urls[group], this.payload(group));
            } catch (e) {
                ok = false;
                this.toast(e instanceof TypeError ? 'เชื่อมต่อไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' : e.message, 'error');
            }
            this.inflight--;
            if (!ok) { this.status = 'error'; return; }
            if (!this.inflight && !Object.keys(this.timers).length) {
                this.status = 'saved';
                this.reloadFrame();
            }
        },

        reloadFrame() { this.loading = true; this.frameKey = Date.now(); },

        toast(msg, type = 'success') {
            if (window.showNotification) window.showNotification(msg, type);
        },

        ask(text, run, opts = {}) { this.confirm = Object.assign({ text, run, danger: true, ok: 'ลบ' }, opts); },

        // ── เทมเพลต ──
        askTemplate(key) {
            const t = cfg.templates[key];
            this.ask(`เปลี่ยนเป็นเทมเพลต "${t.name}"? สีของร้านจะเปลี่ยนเป็นสีของเทมเพลต (รูป ข้อความ และลำดับส่วนยังอยู่ครบ)`,
                () => this.applyTemplate(key), { title: 'เปลี่ยนเทมเพลต', ok: 'ใช้เทมเพลตนี้', danger: false });
        },
        async applyTemplate(key) {
            if (this.busy) return;
            this.busy = true;
            try {
                const d = await this.request(cfg.urls.template, { template: key });
                this.tpl = key;
                const c = cfg.templates[key].colors;
                Object.assign(this.s, c);
                if (d.data) {
                    this.s.products_per_row = d.data.products_per_row ?? this.s.products_per_row;
                }
                this.toast(d.message || 'เปลี่ยนเทมเพลตแล้ว');
                this.reloadFrame();
            } catch (e) {
                this.toast(e.message, 'error');
            }
            this.busy = false;
        },
        resetColors() {
            Object.assign(this.s, cfg.templates[this.tpl].colors);
            this.queue('general', 200);
        },
        askReset() {
            this.ask('รีเซ็ตหน้าร้านทั้งหมดเป็นค่าเริ่มต้น? รูปปก สไลด์ แบนเนอร์ ข้อความ ลิงก์โซเชียล และ SEO จะถูกลบถาวร กู้คืนไม่ได้',
                () => this.resetAll(), { title: 'รีเซ็ตหน้าร้าน', ok: 'รีเซ็ตทั้งหมด' });
        },
        async resetAll() {
            try {
                await this.request(cfg.urls.reset, {});
                this.toast('รีเซ็ตแล้ว กำลังโหลดใหม่…');
                window.location.reload();
            } catch (e) { this.toast(e.message, 'error'); }
        },

        // ── รูปภาพ ──
        async upload(ev, kind, index = null) {
            const input = ev.target;
            const file = input.files && input.files[0];
            input.value = '';
            if (!file) return;
            if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) { this.toast('รองรับเฉพาะไฟล์ JPG, PNG, WEBP หรือ GIF', 'error'); return; }
            if (file.size > MAX_UPLOAD) { this.toast('ไฟล์ใหญ่เกิน 4 MB กรุณาย่อรูปก่อน', 'error'); return; }

            const url = { slide: cfg.urls.uploadSlide, header: cfg.urls.uploadHeader, promo: cfg.urls.uploadPromo }[kind];
            const fd = new FormData();
            fd.append('image', file);
            this.uploading = kind === 'slide' ? 'slide' + index : kind;
            try {
                const d = await this.request(url, fd);
                if (kind === 'slide') {
                    const slide = this.s.slider_images[index];
                    if (slide) { slide.image = d.path; slide.url = d.url; }
                    // รูปแรกที่อัปโหลด = เปิดสไลด์ให้เลย (ไม่งั้นผู้ขายงงว่าทำไมหน้าร้านไม่ขึ้นรูป)
                    if (!this.s.slider_enabled) this.s.slider_enabled = true;
                    this.queue('slider', 100);
                } else if (kind === 'header') {
                    this.s.header_image = d.path; this.s.header_image_url = d.url;
                    this.reloadFrame();
                } else {
                    this.s.promotion_image = d.path; this.s.promotion_image_url = d.url;
                    if (!this.s.show_promotion_banner) { this.s.show_promotion_banner = true; this.queue('promotion', 100); }
                    this.reloadFrame();
                }
                this.toast('อัปโหลดรูปแล้ว');
            } catch (e) {
                this.toast(e instanceof TypeError ? 'อัปโหลดไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' : e.message, 'error');
            }
            this.uploading = null;
        },
        async clearImage(kind) {
            try {
                if (kind === 'header') {
                    await this.request(cfg.urls.general, { clear_header_image: true });
                    this.s.header_image = null; this.s.header_image_url = null;
                } else {
                    await this.request(cfg.urls.promotion, { clear_promotion_image: true });
                    this.s.promotion_image = null; this.s.promotion_image_url = null;
                }
                this.toast('ลบรูปแล้ว');
                this.reloadFrame();
            } catch (e) { this.toast(e.message, 'error'); }
        },
        addSlide() {
            if (this.s.slider_images.length >= 8) return;
            this.s.slider_images.push({ image: '', url: null, title: '', subtitle: '', link: '' });
        },
        moveSlide(i, dir) {
            const j = i + dir;
            const list = this.s.slider_images;
            if (j < 0 || j >= list.length) return;
            [list[i], list[j]] = [list[j], list[i]];
            this.queue('slider', 300);
        },
        async removeSlide(i) {
            const slide = this.s.slider_images[i];
            if (!slide) return;
            this.s.slider_images.splice(i, 1);
            clearTimeout(this.timers.slider); delete this.timers.slider;
            await this.save('slider');
            if (this.status !== 'error' && slide.image && !/^https?:\/\//i.test(slide.image)) {
                // ลบไฟล์หลังบันทึกสำเร็จ (เซิร์ฟเวอร์ลบเฉพาะไฟล์ที่ร้านนี้อัปโหลดเอง)
                this.request(cfg.urls.deleteSlide, { path: slide.image }, 'DELETE').catch(() => {});
            }
        },
    };
}
</script>
@endpush
