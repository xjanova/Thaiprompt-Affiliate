{{--
 | แถบล่างมือถือ (< 768px) — ซุ้มกนก + เหรียญตรากลาง ชุดเดียวกับแอป Thai Prompt
 | ปุ่มกลาง = สแกน QR (qr-barcode.scanner) — ยังไม่มีระบบ "สแกนจ่าย" จึงไม่ตั้งชื่อว่าจ่าย
 | ลิงก์ไหนไม่มี route ในระบบ จะไม่แสดงปุ่มนั้น
 | area = 'seller' → ปุ่มชุดร้านค้า (ชุดเดียวกับแถบล่างมือถือเดิมของร้าน: แดชบอร์ด/สินค้า/เพิ่มสินค้า/ออเดอร์ + กระเป๋า)
 | area = 'rider' → ปุ่มตามขั้นของการเป็นไรเดอร์ (App\Support\RiderPanel::tabs)
 | area = 'provider' → ปุ่มตามขั้นของใบสมัครผู้รับงาน (App\Support\ProviderPanel::tabs)
 --}}
@props(['area' => 'user'])
@php
    $nvmTabRoute = request()->route()?->getName() ?? '';
    $nvmTabs = collect(in_array($area, ['ceo', 'zone'], true) ? \App\Support\LeadershipPanel::tabs($area, auth()->user()) : (in_array($area, ['rider', 'provider'], true) ? ($area === 'rider' ? \App\Support\RiderPanel::tabs(auth()->user()) : \App\Support\ProviderPanel::tabs(auth()->user())) : ($area === 'seller' ? [
        ['route' => 'seller.dashboard', 'label' => 'แดชบอร์ด', 'icon' => 'grid', 'match' => ['seller.dashboard']],
        // ปุ่มกลางคือเพิ่มสินค้า จึงไม่ติด active ที่ปุ่มสินค้าตอนอยู่หน้าเพิ่มสินค้า
        ['route' => 'seller.products.index', 'label' => 'สินค้า', 'icon' => 'bag', 'match' => ['seller.products.index', 'seller.products.edit']],
        ['route' => 'seller.products.create', 'label' => 'เพิ่มสินค้า', 'icon' => 'plus', 'mid' => true, 'match' => ['seller.products.create']],
        ['route' => 'seller.orders.index', 'label' => 'ออเดอร์', 'icon' => 'basket', 'match' => ['seller.orders.']],
        ['route' => 'seller.wallet.index', 'label' => 'กระเป๋า', 'icon' => 'wallet', 'match' => ['seller.wallet.']],
    ] : [
        ['route' => 'user.home', 'label' => 'หน้าหลัก', 'icon' => 'home', 'match' => ['user.home']],
        ['route' => 'user.dashboard', 'label' => 'แดชบอร์ด', 'icon' => 'grid', 'match' => ['user.dashboard']],
        ['route' => 'qr-barcode.scanner', 'label' => 'สแกน', 'icon' => 'qr', 'mid' => true, 'match' => ['qr-barcode.scanner']],
        ['route' => 'user.wallet.index', 'label' => 'กระเป๋า', 'icon' => 'wallet', 'match' => ['user.wallet.']],
        ['route' => 'user.mlm.team', 'label' => 'ทีม', 'icon' => 'users', 'match' => ['user.mlm.team', 'user.mlm.genealogy']],
    ])))->filter(fn ($t) => \Illuminate\Support\Facades\Route::has($t['route']));

    // จุดชี้ของน้อง Eve โหมดสอน (data-tour) — ฝั่งร้านค้าใช้คีย์เดียวกับเมนูข้าง (จอไหนเห็นอันไหนก็ชี้อันนั้น)
    $nvmTabTour = $area === 'seller' ? [
        'seller.dashboard' => 'data-tour="shop.nav.dashboard"',
        'seller.products.index' => 'data-tour="shop.nav.products"',
        'seller.products.create' => 'data-tour="shop.nav.add-product"',
        'seller.orders.index' => 'data-tour="shop.nav.orders"',
        'seller.wallet.index' => 'data-tour="shop.nav.wallet"',
    ] : [];
@endphp

@if($nvmTabs->isNotEmpty())
<nav class="nvm-tabbar" aria-label="เมนูลัด">
    <img class="nvm-tabbar__arch" src="{{ asset('images/nova/brand/tabbar-kanok-arch.webp') }}" alt="" aria-hidden="true">
    <div class="nvm-tabbar__in" style="grid-template-columns:repeat({{ $nvmTabs->count() }},minmax(0,1fr))">
        @foreach($nvmTabs as $tab)
            @php
                $tabOn = collect($tab['match'])->contains(fn ($m) => str_ends_with($m, '.') ? str_starts_with($nvmTabRoute, $m) : $nvmTabRoute === $m);
            @endphp
            <a class="nvm-tab {{ ! empty($tab['mid']) ? 'nvm-tab--mid' : '' }} {{ $tabOn ? 'is-on' : '' }}" href="{{ route($tab['route']) }}" {!! $nvmTabTour[$tab['route']] ?? '' !!} @if($tabOn) aria-current="page" @endif>
                @if(! empty($tab['mid']))
                    <span class="nvm-tab__m"><img src="{{ asset('images/nova/brand/tabbar-kanok-medallion.webp') }}" alt=""><svg class="nvm-ico"><use href="#nvm-i-{{ $tab['icon'] }}"/></svg></span>
                @else
                    <svg class="nvm-ico"><use href="#nvm-i-{{ $tab['icon'] }}"/></svg>
                @endif
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>
</nav>
@endif
