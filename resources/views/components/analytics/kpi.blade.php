{{-- ตัวเลขสำคัญหนึ่งตัว · metric = ['label','value','previous','change','format' => baht|count|percent,'up_is_good','note'] · hero = ตัวใหญ่ของหน้า (มีได้ตัวเดียว) --}}
@props(['metric', 'hero' => false])
<div {{ $attributes->merge(['class' => 'an-kpi'.($hero ? ' is-hero' : '')]) }}>
    <span class="an-kpi-l">{{ $metric['label'] }}</span>
    <span class="an-kpi-v">@if($metric['value'] === null)อ่านไม่ได้@else{{ $metric['format'] === 'baht' ? ($metric['value'] < 0 ? '-' : '').'฿'.number_format(abs($metric['value'])) : number_format($metric['value'], $metric['format'] === 'percent' ? 1 : 0).($metric['format'] === 'percent' ? '%' : '') }}@endif</span>
    <x-analytics.delta :change="$metric['change']" :up-is-good="$metric['up_is_good']" :previous="$metric['previous']" />
    @if($metric['note'])<span class="an-kpi-n">{{ $metric['note'] }}</span>@endif
</div>
