{{-- 🎭 (2026-11-04) แท็บของระบบเสียงพากย์ตัวละคร — ตั้งค่า / ตัวละคร / คลังบทพูด / คลิปทั้งหมด --}}
@php
    $tabs = [
        'admin.fortune.character-voices.index' => ['fa-sliders', 'ตั้งค่า & เลือกเสียง'],
        'admin.fortune.character-voices.characters' => ['fa-masks-theater', 'ตัวละคร'],
        'admin.fortune.character-voices.library' => ['fa-folder-tree', 'คลังบทพูด & สร้างเสียง'],
        'admin.fortune.character-voices.clips.index' => ['fa-headphones', 'คลิปทั้งหมด'],
    ];
@endphp
<nav class="mb-5 -mx-1 flex gap-1 overflow-x-auto pb-1" aria-label="เมนูเสียงพากย์ตัวละคร">
    @foreach($tabs as $route => [$icon, $label])
        <a href="{{ route($route) }}"
           @class([
               'whitespace-nowrap px-4 py-2 rounded-lg text-sm font-semibold transition',
               'bg-tr-navy text-white' => request()->routeIs($route),
               'bg-tr-surface text-tr-ink border border-tr-border hover:bg-tr-sunken' => ! request()->routeIs($route),
           ])><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>
