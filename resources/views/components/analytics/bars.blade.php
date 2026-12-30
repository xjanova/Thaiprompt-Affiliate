{{-- รายการเรียงมากไปน้อยพร้อมแท่งสัดส่วน · items = [['label','value','share' => 0-100,'left','right','href']] · cost = แท่งสีของรายจ่าย --}}
@props(['items' => [], 'cost' => false])
<ul {{ $attributes->merge(['class' => 'an-bars']) }}>
    @foreach($items as $anB)
        @php($anTag = empty($anB['href']) ? 'div' : 'a')
        <li><{{ $anTag }} class="an-bar" @if(! empty($anB['href'])) href="{{ $anB['href'] }}" @endif>
            <span class="an-bar-l">{{ $anB['label'] }}</span><span class="an-bar-v">{{ $anB['value'] }}</span>
            @if($anB['share'] !== null)<span class="an-track{{ $cost ? ' is-cost' : '' }}" aria-hidden="true">@if($anB['share'] > 0)<i style="width:{{ min(100, $anB['share']) }}%"></i>@endif</span>@endif
            @if(! empty($anB['left']) || isset($anB['right']))<span class="an-bar-s">{{ $anB['left'] ?? '' }}</span><span class="an-bar-s">{{ $anB['right'] ?? '' }}</span>@endif
        </{{ $anTag }}></li>
    @endforeach
</ul>
