{{--
 | หมวดหมู่สินค้าของร้าน V5 — Royal Night ไทล์มืดไอคอนทอง · Fresh Cream วงกลมรูปภาพ · Gallery Minimal แท็บตัวอักษรขีดเส้นใต้
 | ตัวแปร: $store, $layoutSettings (show_categories, categories_title), $categories, $template, $isPreview
 --}}
@php
    $vcPreview = (bool) ($isPreview ?? false);
    $vcActive = is_scalar(request('category')) ? (string) request('category') : '';
    $vcGallery = ($template['key'] ?? '') === 'gallery_minimal';
    $vcIcon = function ($category) {
        $icon = trim((string) ($category->icon ?? ''));
        if ($icon === '') {
            return ['type' => 'fa', 'value' => 'fas fa-box-open'];
        }

        return str_starts_with($icon, 'fa') ? ['type' => 'fa', 'value' => $icon] : ['type' => 'text', 'value' => mb_substr($icon, 0, 4)];
    };
    $vcUrl = fn (?string $slug) => $vcPreview ? '#' : route('store.show', array_filter(['slug' => $store->store_slug, 'category' => $slug])).'#all-products';
@endphp

@if($layoutSettings->show_categories && isset($categories) && $categories->count() > 0)
    <section class="sf-wrap sf-section">
        <div class="sf-section-h">
            <h2 class="sf-title"><i class="fas fa-layer-group" style="color:var(--store-a);"></i> {{ $layoutSettings->categories_title ?: 'หมวดหมู่สินค้า' }}</h2>
        </div>
        <nav class="sf5-cats" aria-label="หมวดหมู่สินค้า">
            @if($vcGallery)
                <a href="{{ $vcUrl(null) }}" class="sf5-cat {{ $vcActive === '' ? 'is-on' : '' }}">ทั้งหมด</a>
            @endif
            @foreach($categories as $category)
                @php
                    $ic = $vcIcon($category);
                    $img = ($template['key'] ?? '') === 'fresh_cream' ? \App\Services\Shop\ShopPresenter::imageUrl($category->image_url ?? null) : null;
                @endphp
                <a href="{{ $vcUrl($category->slug) }}" class="sf5-cat {{ $vcActive === $category->slug ? 'is-on' : '' }}">
                    <span class="sf5-cat-ic">
                        @if($img)
                            <img src="{{ $img }}" alt="" loading="lazy">
                        @elseif($ic['type'] === 'fa')
                            <i class="{{ $ic['value'] }}"></i>
                        @else
                            {{ $ic['value'] }}
                        @endif
                    </span>
                    <span>{{ $category->name }}</span>
                </a>
            @endforeach
        </nav>
    </section>
@endif
