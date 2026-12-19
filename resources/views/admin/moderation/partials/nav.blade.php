{{-- แท็บของระบบรายงาน/บล็อก/แบนข้ามฝ่าย (แอดมิน) --}}
@php
    $modTabs = [
        ['route' => 'admin.moderation.reports.index', 'label' => '🚩 รายงาน'],
        ['route' => 'admin.moderation.bans.index', 'label' => '⛔ แบน'],
        ['route' => 'admin.moderation.blocks.index', 'label' => '🚫 การบล็อก'],
    ];
@endphp
<div class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
    <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white md:text-3xl">{{ $heading ?? 'รายงาน & แบน ข้ามฝ่าย' }}</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">ผู้ซื้อ · ร้าน · ไรเดอร์ รายงาน/บล็อกกันได้ แอดมินตัดสิน ปลดคะแนน และแบนรายบทบาท</p>
    </div>
    <nav class="flex flex-wrap gap-2">
        @foreach($modTabs as $modTab)
            <a href="{{ route($modTab['route']) }}"
               class="rounded-xl px-4 py-2 text-sm font-semibold transition {{ request()->routeIs(str_replace('.index', '.*', $modTab['route'])) ? 'bg-gradient-to-r from-indigo-600 to-purple-600 text-white shadow-lg' : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700 dark:hover:bg-gray-700' }}">
                {{ $modTab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
