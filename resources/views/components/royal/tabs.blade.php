{{--
 | แท็บสถานะ/หน้าย่อยพร้อมจำนวน (เป็นลิงก์) — วางเหนือตาราง ในการ์ดเดียวกับตาราง
 |
 | <x-royal.tabs label="สถานะคำขอ" :items="[
 |     ['label' => 'รออนุมัติ', 'href' => route('...'), 'active' => true, 'count' => 12, 'icon' => 'fa-clock', 'hot' => true],
 | ]" />
 | hot = จำนวนนี้คืองานค้าง (ป้ายแดงเมื่อมากกว่า 0) · count ไม่ใส่ = ไม่แสดงจำนวน
 --}}
@props(['items' => [], 'label' => 'แท็บ'])
<nav {{ $attributes->merge(['class' => 'tr-tabs']) }} aria-label="{{ $label }}"
     x-data="{ sync() { this.$el.toggleAttribute('data-more', this.$el.scrollWidth - this.$el.clientWidth - this.$el.scrollLeft > 4) } }"
     x-init="$nextTick(() => { const on = $el.querySelector('[aria-current]'); if (on) $el.scrollLeft = on.offsetLeft - $el.offsetLeft - 40; sync(); })"
     @scroll.passive="sync()" @resize.window="sync()">
    @foreach($items as $t)
        <a href="{{ $t['href'] }}" class="tr-tab" @if(! empty($t['active'])) aria-current="page" @endif>
            @if(! empty($t['icon']))<i class="fas {{ $t['icon'] }}" aria-hidden="true"></i>@endif
            {{ $t['label'] }}
            @isset($t['count'])<span class="tr-count{{ ! empty($t['hot']) && $t['count'] > 0 ? ' is-hot' : '' }}">{{ number_format($t['count']) }}</span>@endisset
        </a>
    @endforeach
</nav>
