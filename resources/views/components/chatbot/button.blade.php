{{-- ปุ่ม หรือลิงก์หน้าตาปุ่มเมื่อใส่ href · tone: primary | outline | success | danger --}}
@props(['tone' => 'primary', 'icon' => null, 'href' => null])

@php
    $attributes = $attributes->class(['inline-flex items-center justify-center min-h-[44px] px-5 py-3 rounded-xl font-bold transition disabled:opacity-60 disabled:cursor-wait', [
        'primary' => 'bg-gradient-to-r from-blue-500 to-purple-600 text-white hover:shadow-lg',
        'outline' => 'border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700',
        'success' => 'bg-green-700 hover:bg-green-800 text-white',
        'danger' => 'bg-red-600 hover:bg-red-700 text-white',
    ][$tone]]);
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes }}>@if($icon)<i class="{{ $icon }} mr-2" aria-hidden="true"></i>@endif{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button']) }}>@if($icon)<i class="{{ $icon }} mr-2" aria-hidden="true"></i>@endif{{ $slot }}</button>
@endif
