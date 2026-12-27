{{-- เมนูย่อยศูนย์การตลาดของร้าน (ใช้ร่วม: marketing / coupons / store-rating / achievements) --}}
@php
    // โปรโมทสินค้าใหม่ / Official Shop / การแจ้งเตือน ผูกกับหน้าร้านทางการทั้งหมด — ร้านทางการยังไม่เปิดก็ไม่แสดง
    $mkOfficialOnly = ['seller.marketing.select-product', 'seller.marketing.promotion-history', 'seller.marketing.official-products', 'seller.marketing.warnings'];
    $mkOfficialOpen = \App\Models\Product::officialShopOpen();
    $mkItems = array_values(array_filter([
    ['label' => 'ภาพรวมการตลาด', 'route' => 'seller.marketing.index', 'icon' => '📢'],
    ['label' => 'คูปองร้าน', 'route' => 'seller.coupons.index', 'match' => 'seller.coupons.*', 'icon' => '🎟️'],
    ['label' => 'โปรโมทสินค้าใหม่', 'route' => 'seller.marketing.select-product', 'icon' => '🚀'],
    ['label' => 'ประวัติโปรโมท', 'route' => 'seller.marketing.promotion-history', 'icon' => '🕘'],
    ['label' => 'Official Shop', 'route' => 'seller.marketing.official-products', 'icon' => '🏅'],
    ['label' => 'การแจ้งเตือน', 'route' => 'seller.marketing.warnings', 'icon' => '⚠️'],
    ['label' => 'คะแนนร้าน', 'route' => 'seller.store-rating.index', 'match' => 'seller.store-rating.*', 'icon' => '⭐'],
    ['label' => 'รางวัลร้าน', 'route' => 'seller.achievements.index', 'match' => 'seller.achievements.*', 'icon' => '🏆'],
], fn (array $item) => $mkOfficialOpen || ! in_array($item['route'], $mkOfficialOnly, true)));
@endphp
<div data-tour="shop.marketing.nav">
<x-seller-kit.nav :items="$mkItems" />
</div>
