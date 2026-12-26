{{-- แท็บหน้าย่อยของ Official Shop (เมนูมีทางเข้าเดียว) · $current = คีย์แท็บที่เปิดอยู่ · $productTotal = จำนวนสินค้า (ไม่บังคับ) --}}
@php
    $trTabs = [];
    foreach ([
        'dashboard' => ['ภาพรวม', 'fa-gauge', 'admin.official-shop.dashboard'],
        'products' => ['สินค้า', 'fa-boxes-stacked', 'admin.official-shop.products.index'],
        'selection' => ['คัดเลือกสินค้า', 'fa-wand-magic-sparkles', 'admin.official-shop.selection.index'],
        'warnings' => ['คำเตือน', 'fa-triangle-exclamation', 'admin.official-shop.selection.warnings'],
        'new-promotions' => ['โปรสินค้าใหม่', 'fa-bullhorn', 'admin.official-shop.selection.new-promotions'],
        'best-sellers' => ['ขายดี', 'fa-fire', 'admin.official-shop.selection.best-sellers'],
        'settings' => ['ตั้งค่า', 'fa-gear', 'admin.official-shop.selection.settings'],
    ] as $key => [$label, $icon, $routeName]) {
        $trTabs[] = ['label' => $label, 'icon' => $icon, 'href' => route($routeName), 'active' => ($current ?? '') === $key]
            + ($key === 'products' && isset($productTotal) ? ['count' => (int) $productTotal] : []);
    }
@endphp
<x-royal.tabs label="หน้าย่อย Official Shop" :items="$trTabs" />
