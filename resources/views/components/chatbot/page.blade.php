{{--
 | โครงหน้าจัดการบอทของสมาชิก: พื้นหลัง หัวหน้า ปุ่มกลับ และเนื้อหา (หน้าตาเดียวกับ chatbot/create)
 |
 | <x-chatbot.page title="Analytics" icon="fas fa-chart-line" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
 |     <x-slot:actions>ปุ่มเพิ่มเติมข้างปุ่มกลับ</x-slot:actions>
 | </x-chatbot.page>
 --}}
@props(['title', 'back' => null, 'subtitle' => null, 'icon' => null, 'actions' => null])

<div {{ $attributes->class('min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:via-gray-900 dark:to-gray-800') }}>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 pb-28">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div class="min-w-0">
                <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white break-words">
                    @if($icon)<i class="{{ $icon }} mr-2 text-purple-600 dark:text-purple-400" aria-hidden="true"></i>@endif{{ $title }}
                </h1>
                <div class="text-gray-600 dark:text-gray-400 break-words">{{ $subtitle }}</div>
            </div>
            <div class="flex flex-wrap gap-3">
                {{ $actions }}
                @if($back)
                    <a href="{{ $back }}" class="inline-flex items-center justify-center px-5 py-3 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:shadow transition">
                        <i class="fas fa-arrow-left mr-2" aria-hidden="true"></i>กลับ
                    </a>
                @endif
            </div>
        </div>

        {{ $slot }}
    </div>
</div>
