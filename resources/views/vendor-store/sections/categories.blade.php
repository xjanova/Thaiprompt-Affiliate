{{--
 | หมวดหมู่สินค้าของร้าน V5 — ไอคอนชุดของเทมเพลต (ภาพจาก ChatGPT ผ่าน CategoryIcons)
 |   Royal Night ไทล์มืดไอคอนทอง 3D · Fresh Cream วงกลมไอคอนดินปั้น · Gallery Minimal แท็บตัวอักษร + ไอคอนเส้นเล็ก
 | ตัวแปร: $store, $layoutSettings (show_categories, categories_title), $categories, $template, $isPreview
 --}}
@php
    $vcPreview = (bool) ($isPreview ?? false);
    $vcActive = is_scalar(request('category')) ? (string) request('category') : '';
    $vcTpl = (string) ($template['key'] ?? '');
    $vcGallery = $vcTpl === 'gallery_minimal';
    $vcUrl = fn (?string $slug) => $vcPreview ? '#' : route('store.show', array_filter(['slug' => $store->store_slug, 'category' => $slug])).'#all-products';
@endphp

@if($layoutSettings->show_categories && isset($categories) && $categories->count() > 0)
    <section class="sf-wrap sf-section">
        <div class="sf-section-h">
            <h2 class="sf-title"><img class="sf5-sec-ic" src="{{ \App\Support\Shop\CategoryIcons::section('categories', $template['key'] ?? null) }}" alt="" width="34" height="34" loading="lazy" decoding="async"> {{ $layoutSettings->categories_title ?: 'หมวดหมู่สินค้า' }}</h2>
        </div>
        <nav class="sf5-cats" aria-label="หมวดหมู่สินค้า" data-tour="order.store.categories">
            @if($vcGallery)
                <a href="{{ $vcUrl(null) }}" class="sf5-cat {{ $vcActive === '' ? 'is-on' : '' }}">
                    <span class="sf5-cat-ic"><img src="{{ \App\Support\Shop\CategoryIcons::url('all', $vcTpl) }}" alt="" width="96" height="96" loading="lazy" decoding="async"></span>
                    <span>ทั้งหมด</span>
                </a>
            @endif
            @foreach($categories as $category)
                <a href="{{ $vcUrl($category->slug) }}" class="sf5-cat {{ $vcActive === $category->slug ? 'is-on' : '' }}">
                    <span class="sf5-cat-ic"><img src="{{ \App\Support\Shop\CategoryIcons::forCategory($category, $vcTpl) }}" alt="" width="96" height="96" loading="lazy" decoding="async"></span>
                    <span>{{ $category->name }}</span>
                </a>
            @endforeach
        </nav>
    </section>
@endif
