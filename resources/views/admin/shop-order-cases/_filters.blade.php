{{-- ตัวกรองแถวเดียวเหนือตาราง (สถานะเลือกจากแท็บ) --}}
<x-royal.toolbar :action="route('admin.shop-order-cases.index')" search="q" placeholder="ค้นหาเลขออเดอร์ ชื่อร้าน ชื่อผู้ขาย ชื่อลูกค้า" :keep="['status']">
    <select name="kind" aria-label="เรื่อง" class="tr-select">
        <option value="">ทุกเรื่อง</option>
        @foreach(\App\Models\ShopOrderCase::KINDS as $socKind => $socLabel)
            <option value="{{ $socKind }}" @selected($filters['kind'] === $socKind)>{{ $socLabel }}</option>
        @endforeach
    </select>
    <select name="shop_type" aria-label="ประเภทร้าน" class="tr-select">
        <option value="">ทุกประเภทร้าน</option>
        <option value="{{ \App\Models\ShopOrderCase::SOURCE_ORDER }}" @selected($filters['shop_type'] === \App\Models\ShopOrderCase::SOURCE_ORDER)>ร้าน e-commerce</option>
        <option value="{{ \App\Models\ShopOrderCase::SOURCE_FRESH }}" @selected($filters['shop_type'] === \App\Models\ShopOrderCase::SOURCE_FRESH)>ตลาดไทยพร้อม</option>
    </select>
</x-royal.toolbar>
