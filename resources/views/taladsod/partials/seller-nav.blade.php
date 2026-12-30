{{--
 | แถบเมนูร้านตลาดไทยพร้อม (หน้าผู้ขาย — ธีมโนวา layouts.user-nova)
 | ใช้: @include('taladsod.partials.seller-nav', ['seller' => $seller, 'active' => 'dashboard|orders|cases|calls|listings|earnings|riders|profile'])
 | ป้ายออเดอร์รอรับอัปเดตสดเมื่อมีอีเวนต์ ts-pending-count {count} (หน้าแดชบอร์ด/ออเดอร์ poll แล้วส่งมา)
 --}}
@php
    $snActive = $active ?? null;
    $snPending = 0;

    try {
        $snPending = (int) \App\Models\FreshMarketOrder::where('seller_id', $seller->id)->pending()->count();
    } catch (\Throwable $e) {
        $snPending = 0;
    }

    // ⚖️ (2026-12-23) ออเดอร์ที่จ่ายแล้วแต่ร้านปฏิเสธ/ไม่กดรับ และยังไม่เขียนเหตุผล
    $snCases = app(\App\Services\Shop\ShopOrderCaseService::class)->needsReasonCount((int) $seller->user_id);

    $snItems = [
        ['key' => 'dashboard', 'label' => 'หน้าร้านวันนี้', 'icon' => 'store', 'href' => route('taladsod.seller.dashboard')],
        ['key' => 'orders', 'label' => 'ออเดอร์', 'icon' => 'bag', 'href' => route('taladsod.seller.orders'), 'badge' => true],
        ['key' => 'cases', 'label' => 'ออเดอร์ที่ต้องชี้แจง', 'icon' => 'info', 'href' => route('taladsod.seller.order-cases'), 'count' => $snCases],
        // 📞 (2026-12-30) ลูกค้าโทรสอบถามร้าน: สายที่ไม่ได้รับ + บล็อกคนโทรก่อกวน
        ['key' => 'calls', 'label' => 'สายจากลูกค้า', 'icon' => 'bell', 'href' => route('taladsod.seller.calls')],
        ['key' => 'listings', 'label' => 'สินค้า/เมนู', 'icon' => 'basket', 'href' => route('taladsod.seller.listings')],
        ['key' => 'earnings', 'label' => 'รายได้', 'icon' => 'cash', 'href' => route('taladsod.seller.earnings')],
        // 🛵 (2026-12-20) ไรเดอร์คนโปรด/ที่แบนของร้าน (ใช้ตอนกดเรียกไรเดอร์)
        ['key' => 'riders', 'label' => 'ไรเดอร์ของร้าน', 'icon' => 'scooter', 'href' => route('taladsod.seller.riders')],
        ['key' => 'profile', 'label' => 'ตั้งค่าร้าน', 'icon' => 'gear', 'href' => route('taladsod.seller.profile')],
    ];
@endphp
<nav data-tour="market-shop.nav" class="nvm-tabs nvm-td-nav" aria-label="เมนูร้านตลาดไทยพร้อม" x-data="{ pending: {{ $snPending }} }" x-on:ts-pending-count.window="pending = Number($event.detail.count) || 0">
    @foreach($snItems as $item)
        <a href="{{ $item['href'] }}" class="{{ $snActive === $item['key'] ? 'is-on' : '' }}" @if($snActive === $item['key']) aria-current="page" @endif>
            <svg class="nvm-ico"><use href="#nvm-i-{{ $item['icon'] }}"/></svg>{{ $item['label'] }}
            @if(! empty($item['badge']))
                <span class="nvm-chip nvm-chip--warn" x-show="pending > 0" x-text="pending > 99 ? '99+' : pending" @if($snPending <= 0) x-cloak @endif>{{ $snPending }}</span>
            @elseif(($item['count'] ?? 0) > 0)
                <span class="nvm-chip nvm-chip--warn">{{ $item['count'] > 99 ? '99+' : $item['count'] }}</span>
            @endif
        </a>
    @endforeach
    <a href="{{ route('taladsod.seller', $seller->id) }}">
        <svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ดูหน้าร้าน
    </a>
</nav>
