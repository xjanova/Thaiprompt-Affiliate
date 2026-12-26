{{-- การ์ดเนื้อหาของหน้าจัดการบอท (คลาสชุดเดียวกับ chatbot/_form) · slot actions = ปุ่มมุมขวาบน --}}
@props(['title' => null, 'icon' => null, 'actions' => null])

<section {{ $attributes->class('min-w-0 bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 p-6') }}>
    @if($title)
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                @if($icon)<i class="{{ $icon }} mr-2 text-purple-600 dark:text-purple-400" aria-hidden="true"></i>@endif{{ $title }}
            </h2>
            {{ $actions }}
        </div>
    @endif

    {{ $slot }}
</section>
