{{--
 | ช่องกรอกหรือช่องเลือก (เมื่อใส่ options) พร้อมป้ายชื่อ
 | hide-label = ซ่อนป้ายชื่อจากจอ แต่โปรแกรมอ่านหน้าจอยังอ่านได้
 --}}
@props(['label', 'name', 'options' => null, 'value' => null, 'help' => null, 'hideLabel' => false])

@php
    $attributes = $attributes->merge(['id' => "field-$name", 'name' => $name])
        ->class(['w-full py-3 pl-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white dark:[color-scheme:dark]', $options === null ? 'pr-4' : 'pr-10']);
@endphp

<div class="min-w-0">
    <label for="field-{{ $name }}" class="{{ $hideLabel ? 'sr-only' : 'block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300' }}">
        {{ $label }}@if($attributes->has('required')) <span class="text-red-600 dark:text-red-400">*</span>@endif
    </label>
    @if($options === null)
        <input value="{{ $value }}" {{ $attributes->merge(['type' => 'text']) }}>
    @else
        <select {{ $attributes }}>
            @foreach($options as $key => $text)
                <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>
            @endforeach
        </select>
    @endif
    @if($help)<p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $help }}</p>@endif
</div>
