{{--
 | แจ้งว่าร้านหน้าเว็บ / ตลาดไทยพร้อม / ฝากหิ้ว สั่งรวมกันไม่ได้ + ทางลัดไปตะกร้าอื่นที่มีของค้าง
 | current = shop | market | errand (หน้าที่อยู่ตอนนี้ ไม่ต้องลิงก์หาตัวเอง)
 --}}
@props(['current' => 'shop'])
@php
    $sonUser = auth()->id();
    $sonShop = $sonUser && $current !== 'shop' ? (int) \App\Models\ShoppingCart::forUser($sonUser)->sum('quantity') : 0;
    $sonMarket = $sonUser && $current !== 'market' ? (int) \App\Models\FreshMarketCartItem::where('user_id', $sonUser)->sum('quantity') : 0;
@endphp
<div {{ $attributes->merge(['class' => 'sf-note sf-note-info']) }} role="note" data-tour="order.separate-note">
    <i class="fas fa-circle-info" aria-hidden="true"></i>
    สินค้าร้านหน้าเว็บ ตลาดไทยพร้อม และฝากหิ้ว สั่งรวมกันไม่ได้ ต้องทำแยกคนละออเดอร์
    @if($sonShop > 0)
        · <a class="font-bold underline" href="{{ route('cart.index') }}">ตะกร้าร้านหน้าเว็บมี {{ number_format($sonShop) }} ชิ้น</a>
    @endif
    @if($sonMarket > 0)
        · <a class="font-bold underline" href="{{ route('taladsod.cart') }}">ตะกร้าตลาดไทยพร้อมมี {{ number_format($sonMarket) }} ชิ้น</a>
    @endif
</div>
