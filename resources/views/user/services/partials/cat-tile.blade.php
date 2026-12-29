{{-- ช่องเลือกอาชีพ 1 ช่อง — ตัวแปร: $cat (ServiceCategory) · สีหมวดส่งเข้า CSS เฉพาะค่า hex --}}
@php
    $catArt = \App\Support\TradeArt::small($cat);
    $catHex = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $cat->color) ? $cat->color : null;
@endphp
<a class="nvm-sn-cat" href="{{ route('user.services.category', $cat) }}" @if($catHex) style="--c: {{ $catHex }}" @endif>
    <span class="nvm-sn-cat__ic {{ \App\Support\TradeArt::isArt($catArt) ? 'is-art' : '' }}">
        @if($catArt)
            <img src="{{ $catArt }}" alt="" width="64" height="64" loading="lazy">
        @else
            <svg class="nvm-ico"><use href="#nvm-i-store"/></svg>
        @endif
    </span>
    <b>{{ $cat->name }}</b>
</a>
