{{--
 | ตัวเลือกช่วงเวลา แถวเดียวเหนือทุกอย่างในหน้า (ตัวเลขทุกตัวใต้แถวนี้ใช้ช่วงเดียวกัน)
 | <x-analytics.period :period="$period" /> — $period = App\Support\Analytics\Period
 --}}
@props(['period', 'keep' => []])
@php
    $anKept = array_filter(request()->only($keep), 'is_scalar');
    $anUrl = fn (array $q) => url()->current().'?'.http_build_query($anKept + $q);
@endphp
<div {{ $attributes->merge(['class' => 'an-period']) }} x-data="{ open: @js($period->key === 'custom') }">
    <nav class="an-pills" aria-label="ช่วงเวลา" x-init="$nextTick(() => { const on = $el.querySelector('[aria-current]'); if (on) $el.scrollLeft = on.offsetLeft - $el.offsetLeft - 24; })">
        @foreach(\App\Support\Analytics\Period::PRESETS as $anKey => $anLabel)
            <a href="{{ $anUrl(['period' => $anKey]) }}" class="an-pill" @if($period->key === $anKey) aria-current="true" @endif>{{ $anLabel }}</a>
        @endforeach
        <button type="button" class="an-pill" @if($period->key === 'custom') aria-current="true" @endif :aria-expanded="open" @click="open = !open"><i class="fas fa-calendar-days mr-2" aria-hidden="true"></i>เลือกวันเอง</button>
    </nav>
    <span class="an-range"><b>{{ $period->rangeText() }}</b> {{ $period->compareLabel }} ({{ $period->previousRangeText() }})</span>
    <form method="GET" action="{{ url()->current() }}" class="an-custom" x-show="open" x-cloak>
        @foreach($anKept as $anK => $anV)<input type="hidden" name="{{ $anK }}" value="{{ $anV }}">@endforeach
        <input type="hidden" name="period" value="custom">
        <label>ตั้งแต่วันที่<input type="date" name="start_date" class="tr-input" required max="{{ today()->toDateString() }}" value="{{ $period->from->toDateString() }}"></label>
        <label>ถึงวันที่<input type="date" name="end_date" class="tr-input" required max="{{ today()->toDateString() }}" value="{{ $period->to->toDateString() }}"></label>
        <button type="submit" class="tr-btn tr-btn-primary">ดูช่วงนี้</button>
    </form>
</div>
