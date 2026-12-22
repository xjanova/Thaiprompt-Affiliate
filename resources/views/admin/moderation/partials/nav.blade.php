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
        <h1 class="text-2xl font-bold text-tr-ink">{{ $heading ?? 'รายงาน & แบน ข้ามฝ่าย' }}</h1>
        <p class="mt-1 text-sm text-tr-muted">ผู้ซื้อ · ร้าน · ไรเดอร์ รายงาน/บล็อกกันได้ แอดมินตัดสิน ปลดคะแนน และแบนรายบทบาท</p>
    </div>
    <nav class="flex flex-wrap gap-2">
        @foreach($modTabs as $modTab)
            <a href="{{ route($modTab['route']) }}"
               class="rounded-xl px-4 py-2 text-sm font-semibold transition {{ request()->routeIs(str_replace('.index', '.*', $modTab['route'])) ? 'text-white bg-tr-navy' : 'text-tr-ink ring-1 ring-tr-border hover:bg-tr-sunken bg-tr-surface' }}">
                {{ $modTab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
