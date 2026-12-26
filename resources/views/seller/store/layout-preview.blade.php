{{--
 | ตัวอย่างหน้าร้าน (ผู้ขายดูก่อนเผยแพร่) — ใช้ตัววาดชุดเดียวกับหน้าร้านจริง (vendor-store.partials.storefront)
 | ข้อมูลจาก Seller\StoreLayoutController@preview: ข้อมูลจริงของร้าน · ร้านที่ยังไม่มีสินค้า/หมวด → ใช้ข้อมูลตัวอย่าง
 | ?embed=1 = เปิดในกรอบตัวอย่างของ Store Builder → ซ่อนแถบโหมดตัวอย่าง, คลิกส่วนไหนแจ้งหน้าแม่ให้เปิดแผงตั้งค่าส่วนนั้น
 --}}
@extends('layouts.frontend-v4')

@section('title', ($store->store_name ?? 'ตัวอย่างร้าน').' - ตัวอย่างหน้าร้าน')

@php
    $lpCss = \App\Support\Shop\StoreTheme::css($layoutSettings->custom_css ?? null);
    $lpEmbedded = (bool) ($embedded ?? false);

    // ── ข้อมูลตัวอย่าง ใช้เฉพาะเมื่อร้านยังไม่มีของจริง (ไม่ได้มาจากฐานข้อมูล) ──
    $lpNames = [
        'ชุดของขวัญพรีเมียม', 'กระเป๋าสาน Handmade', 'ชาอู่หลงคัดพิเศษ', 'เทียนหอมกลิ่นมะลิ',
        'ผ้าพันคอไหมไทย', 'น้ำผึ้งดอกลำไยแท้', 'แก้วเซรามิกเคลือบด้าน', 'สบู่สมุนไพรออร์แกนิก',
    ];
    $lpPrices = [1290, 890, 450, 390, 1590, 290, 350, 180];
    $lpDummy = collect();
    foreach ($lpNames as $i => $name) {
        $hasSale = $i % 3 === 0;
        $lpDummy->push((object) [
            'id' => 0,
            'name' => $name,
            'slug' => 'demo-product-'.($i + 1),
            'price' => $lpPrices[$i],
            'sale_price' => $hasSale ? (int) round($lpPrices[$i] * 0.8) : null,
            'discount_percent' => $hasSale ? 20 : 0,
            'primary_image_url' => null,
            'rating_average' => $i % 2 === 0 ? 4.8 : 0,
            'rating_count' => $i % 2 === 0 ? 12 + $i : 0,
            'sales_count' => 20 + $i * 13,
        ]);
    }
    $lpHasProducts = isset($products) && $products && $products->total() > 0;
    $lpProducts = $lpHasProducts ? $products : new \Illuminate\Pagination\LengthAwarePaginator($lpDummy, $lpDummy->count(), 12, 1);
    $lpFeatured = ($featuredProducts ?? collect())->isNotEmpty()
        ? $featuredProducts
        : $lpDummy->take(max(4, min(8, (int) ($layoutSettings->featured_products_count ?? 8))));
    $lpCategories = ($categories ?? collect())->isNotEmpty() ? $categories : collect([
        (object) ['name' => 'ของขวัญ', 'slug' => 'gift', 'icon' => 'fas fa-gift'],
        (object) ['name' => 'อาหาร & เครื่องดื่ม', 'slug' => 'food', 'icon' => 'fas fa-mug-hot'],
        (object) ['name' => 'ของใช้ในบ้าน', 'slug' => 'home', 'icon' => 'fas fa-couch'],
        (object) ['name' => 'แฟชั่น', 'slug' => 'fashion', 'icon' => 'fas fa-shirt'],
        (object) ['name' => 'ความงาม', 'slug' => 'beauty', 'icon' => 'fas fa-spa'],
    ]);
    $lpStats = ($stats ?? []) !== [] ? $stats : ['total_products' => 0, 'total_sales' => 0, 'rating' => 0, 'rating_count' => 0, 'followers' => 0];
    $lpUsingSample = ! $lpHasProducts;
@endphp

@section('content')
<x-theme-v4.shop-kit />

@if(! $lpEmbedded)
    <div style="position:sticky; top:0; z-index:40; display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:10px; padding:10px 16px; color:var(--on-accent, #fff); background:linear-gradient(135deg, var(--deep1), var(--deep2)); box-shadow:var(--card-shadow-sm); font-size:13px; font-weight:700;">
        <i class="fas fa-eye"></i> โหมดตัวอย่างหน้าร้าน{{ $lpUsingSample ? ' — สินค้าเป็นข้อมูลตัวอย่าง (ร้านยังไม่มีสินค้า)' : '' }}
        @if($layoutSettings->custom_js)
            <span style="font-weight:600; opacity:.92;">· โค้ด JavaScript เพิ่มเติมจะไม่ถูกรันบนหน้าร้านสาธารณะเพื่อความปลอดภัยของลูกค้า</span>
        @endif
    </div>
@endif

@if(! $store)
    <main style="flex:1; padding:24px 0 40px;">
        <section class="sf-wrap">
            <div class="tp-card" style="text-align:center; padding:36px 16px;">
                <div style="font-size:44px;" aria-hidden="true">🏪</div>
                <h1 style="margin:10px 0 6px; font-size:20px; font-weight:800; color:var(--ink);">ยังไม่มีร้านค้า</h1>
                <p class="tp-muted" style="margin:0;">สร้างร้านค้าก่อน แล้วกลับมาดูตัวอย่างหน้าร้านได้ที่นี่</p>
            </div>
        </section>
    </main>
@else
    @include('vendor-store.partials.storefront', [
        'store' => $store,
        'layoutSettings' => $layoutSettings,
        'products' => $lpProducts,
        'categories' => $lpCategories,
        'featuredProducts' => $lpFeatured,
        'stats' => $lpStats,
        'coupons' => $coupons ?? [],
        'reviews' => $reviews ?? null,
        'isFollowing' => false,
        'contact' => $contact ?? null,
        'isPreview' => true,
    ])
@endif

@if($lpCss !== '')
    @push('styles')
    <style>{!! $lpCss !!}</style>
    @endpush
@endif
@endsection
