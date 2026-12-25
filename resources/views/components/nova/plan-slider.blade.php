{{--
    แถบเลื่อน + ช่องพิมพ์ตัวเลข ของหน้าจำลองรายได้/ปันผล (Alpine: nvmPlanSlider ใน theme-nova/member/income-plan.js)
    model = ชื่อตัวแปรของตัวแม่ · unit = หน่วยท้ายช่อง · hint = คำอธิบายสั้นใต้แถบ
--}}
@props(['model', 'label', 'min' => 0, 'max' => 100, 'step' => 1, 'unit' => '', 'hint' => null])

@php($id = 'nvm-pl-'.str_replace('.', '-', $model))

<div {{ $attributes->class('nvm-pl-field') }} x-data="nvmPlanSlider({{ $min }}, {{ $max }})" x-modelable="value" x-model="{{ $model }}">
    <div class="nvm-pl-field__top">
        <label for="{{ $id }}">{{ $label }}</label>
        <span class="nvm-pl-num">
            <input id="{{ $id }}" type="number" inputmode="decimal" min="{{ $min }}" max="{{ $max }}" step="any" x-model.number="value" @change="clamp()">
            @if($unit !== '')<small>{{ $unit }}</small>@endif
        </span>
    </div>
    <input class="nvm-pl-range" type="range" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" x-model.number="value" :style="{ '--fill': fill }" aria-label="{{ $label }}{{ $unit !== '' ? ' ('.$unit.')' : '' }}">
    @if($hint)<p class="nvm-pl-field__hint">{{ $hint }}</p>@endif
</div>
