{{-- ข้อความตอนยังไม่มีข้อมูล --}}
@props(['icon', 'title' => null, 'text' => null])

<div {{ $attributes->class('text-center py-8') }}>
    <i class="{{ $icon }} text-4xl text-gray-400 dark:text-gray-500 mb-4" aria-hidden="true"></i>
    @if($title)<p class="text-lg font-bold text-gray-900 dark:text-white">{{ $title }}</p>@endif
    @if($text)<p class="mt-1 text-gray-600 dark:text-gray-400">{{ $text }}</p>@endif
    {{ $slot }}
</div>
