{{-- ตัวเลขสรุป 1 ใบ · tone: gold (ค่าเริ่มต้น) | success | warning | danger | info · href = กดได้ทั้งใบ --}}
@props(['label', 'value', 'unit' => null, 'icon' => 'fa-chart-simple', 'note' => null, 'tone' => 'gold', 'href' => null])
@php($trTag = $href ? 'a' : 'div')
<{{ $trTag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'tr-card tr-kpi'.($tone !== 'gold' ? " is-{$tone}" : '')]) }}>
    <span class="tr-kpi-ic" aria-hidden="true"><i class="fas {{ $icon }}"></i></span>
    <span class="min-w-0 block">
        <span class="tr-kpi-label block">{{ $label }}</span>
        <span class="tr-kpi-value block">{{ $value }}@if($unit) <small>{{ $unit }}</small>@endif</span>
        @if($note)<span class="tr-kpi-note block">{{ $note }}</span>@endif
        {{ $slot }}
    </span>
</{{ $trTag }}>
